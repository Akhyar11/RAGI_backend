<?php

namespace App\Services\Siakad;

use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Pertemuan;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

/**
 * Menyediakan monitoring dan rekap presensi yang tersimpan di RAG/SIAKAD.
 */
class LmsPresensiService
{
    public function __construct(
        protected ?FileStorageService $fileStorageService = null
    ) {}

    protected function files(): FileStorageService
    {
        return $this->fileStorageService ?? app(FileStorageService::class);
    }
    /* ---------------------------------------------------------------------
     | Daftar kelas
     | --------------------------------------------------------------------- */

    /**
     * Daftar kelas yang memiliki sesi presensi beserta ringkasan absensinya.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, object>
     */
    public function daftarKelas(array $filters, int $perPage, string $sortBy, string $sortOrder): LengthAwarePaginator
    {
        $tanggalAwal = ! empty($filters['tanggal_awal']) ? (string) $filters['tanggal_awal'] : null;
        $tanggalAkhir = ! empty($filters['tanggal_akhir']) ? (string) $filters['tanggal_akhir'] : null;

        $query = Kelas::query()
            ->with(['mataKuliah', 'programStudi'])
            ->whereHas('pertemuans', function ($pq) use ($tanggalAwal, $tanggalAkhir) {
                $pq->when($tanggalAwal, fn ($q) => $q->whereDate('tanggal', '>=', $tanggalAwal))
                    ->when($tanggalAkhir, fn ($q) => $q->whereDate('tanggal', '<=', $tanggalAkhir));
            })
            ->withCount([
                'pertemuans as jumlah_sesi' => function ($pq) use ($tanggalAwal, $tanggalAkhir) {
                    $pq->when($tanggalAwal, fn ($q) => $q->whereDate('tanggal', '>=', $tanggalAwal))
                        ->when($tanggalAkhir, fn ($q) => $q->whereDate('tanggal', '<=', $tanggalAkhir));
                },
            ])
            ->addSelect([
                'jumlah_rekap' => AbsensiMahasiswa::query()
                    ->selectRaw('COUNT(*)')
                    ->where('siakad_absensi_mahasiswa.is_submitted', true)
                    ->whereIn('siakad_absensi_mahasiswa.pertemuan_id', function ($sub) use ($tanggalAwal, $tanggalAkhir) {
                        $sub->select('id')
                            ->from('siakad_pertemuan')
                            ->whereColumn('siakad_pertemuan.kelas_id', 'siakad_jadwal_kelas.id')
                            ->when($tanggalAwal, fn ($q) => $q->whereDate('siakad_pertemuan.tanggal', '>=', $tanggalAwal))
                            ->when($tanggalAkhir, fn ($q) => $q->whereDate('siakad_pertemuan.tanggal', '<=', $tanggalAkhir));
                    }),
                'jumlah_hadir' => AbsensiMahasiswa::query()
                    ->selectRaw('COUNT(*)')
                    ->where('siakad_absensi_mahasiswa.is_submitted', true)
                    ->where('siakad_absensi_mahasiswa.status', AbsensiMahasiswa::STATUS_HADIR)
                    ->whereIn('siakad_absensi_mahasiswa.pertemuan_id', function ($sub) use ($tanggalAwal, $tanggalAkhir) {
                        $sub->select('id')
                            ->from('siakad_pertemuan')
                            ->whereColumn('siakad_pertemuan.kelas_id', 'siakad_jadwal_kelas.id')
                            ->when($tanggalAwal, fn ($q) => $q->whereDate('siakad_pertemuan.tanggal', '>=', $tanggalAwal))
                            ->when($tanggalAkhir, fn ($q) => $q->whereDate('siakad_pertemuan.tanggal', '<=', $tanggalAkhir));
                    }),
            ]);

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('kode_kelas', 'like', "%{$search}%")
                    ->orWhere('nama_kelas', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['program_studi_id'])) {
            $prodiId = (int) $filters['program_studi_id'];
            $query->where(function ($q) use ($prodiId) {
                $q->where('program_studi_id', $prodiId)
                    ->orWhereHas('programStudis', fn ($ps) => $ps->whereKey($prodiId));
            });
        }

        $tahunAkademikId = ! empty($filters['tahun_akademik_id'])
            ? (int) $filters['tahun_akademik_id']
            : \App\Models\Siakad\TahunAkademik::where('is_active', true)->value('id');
        if ($tahunAkademikId) {
            $query->where('tahun_akademik_id', (int) $tahunAkademikId);
        }

        $allowedSorts = ['kode_kelas', 'nama_kelas', 'jumlah_sesi', 'created_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'kode_kelas';
        $sortOrder = $sortOrder === 'asc' ? 'asc' : 'desc';

        return $query
            ->orderBy($sortBy, $sortOrder)
            ->orderBy('id', 'asc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /* ---------------------------------------------------------------------
     | Rekap kehadiran
     | --------------------------------------------------------------------- */

    /**
     * Rekap kehadiran (satu baris per mahasiswa per pertemuan).
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, object>
     */
    public function rekap(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->baseRekapQuery();

        $this->applyRekapFilters($query, $filters);

        return $query
            ->orderByDesc('siakad_pertemuan.tanggal')
            ->orderByDesc('siakad_pertemuan.pertemuan_ke')
            ->orderBy('siakad_mahasiswa.nim')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Baris rekap untuk keperluan export (tanpa pagination).
     *
     * @param  array<string, mixed>  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function barisRekap(array $filters): array
    {
        $query = $this->baseRekapQuery();
        $this->applyRekapFilters($query, $filters);

        $headers = [
            'Kode Kelas',
            'Nama Kelas',
            'Mata Kuliah',
            'Pertemuan Ke',
            'Tanggal',
            'Topik Pertemuan',
            'NIM',
            'Nama Mahasiswa',
            'Status Kehadiran',
            'Catatan',
        ];

        $rows = [];
        $query->orderBy('siakad_jadwal_kelas.kode_kelas')
            ->orderBy('siakad_pertemuan.pertemuan_ke')
            ->orderBy('siakad_mahasiswa.nim')
            ->chunk(500, function ($chunk) use (&$rows, $headers) {
                foreach ($chunk as $row) {
                    $rows[] = [
                        $row->kode_kelas ?? '-',
                        $row->nama_kelas ?? '-',
                        $row->nama_mk ?? '-',
                        $row->pertemuan_ke ?? '-',
                        $row->tanggal ? Carbon::parse($row->tanggal)->toDateString() : '-',
                        $row->materi ?? '-',
                        $row->nim ?? '-',
                        $row->nama_lengkap ?? '-',
                        $this->labelStatus((string) $row->status),
                        $row->catatan ?? '-',
                    ];
                }
            });

        return [
            'headers'  => $headers,
            'rows'     => $rows,
            'filename' => 'Rekap_Presensi_LMS_' . now()->format('Ymd_His'),
        ];
    }

    /**
     * Query dasar rekap absensi (join pertemuan, kelas, mahasiswa).
     */
    protected function baseRekapQuery()
    {
        return AbsensiMahasiswa::query()
            ->from('siakad_absensi_mahasiswa')
            ->join('siakad_pertemuan', 'siakad_pertemuan.id', '=', 'siakad_absensi_mahasiswa.pertemuan_id')
            ->join('siakad_jadwal_kelas', 'siakad_jadwal_kelas.id', '=', 'siakad_pertemuan.kelas_id')
            ->leftJoin('siakad_mata_kuliah', 'siakad_mata_kuliah.id', '=', 'siakad_jadwal_kelas.mata_kuliah_id')
            ->join('siakad_mahasiswa', 'siakad_mahasiswa.id', '=', 'siakad_absensi_mahasiswa.mahasiswa_id')
            ->whereNull('siakad_mahasiswa.deleted_at')
            ->where('siakad_absensi_mahasiswa.is_submitted', true)
            ->select([
                'siakad_absensi_mahasiswa.id',
                'siakad_absensi_mahasiswa.status',
                'siakad_absensi_mahasiswa.catatan',
                'siakad_pertemuan.id as pertemuan_id',
                'siakad_pertemuan.pertemuan_ke',
                'siakad_pertemuan.tanggal',
                'siakad_pertemuan.materi',
                'siakad_pertemuan.kelas_id',
                'siakad_jadwal_kelas.kode_kelas',
                'siakad_jadwal_kelas.nama_kelas',
                'siakad_mata_kuliah.nama as nama_mk',
                'siakad_mahasiswa.nim',
                'siakad_mahasiswa.nama_lengkap',
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function applyRekapFilters($query, array $filters): void
    {
        $tahunAkademikId = ! empty($filters['tahun_akademik_id'])
            ? (int) $filters['tahun_akademik_id']
            : (empty($filters['kelas_id']) ? \App\Models\Siakad\TahunAkademik::where('is_active', true)->value('id') : null);

        if ($tahunAkademikId) {
            $query->where('siakad_jadwal_kelas.tahun_akademik_id', (int) $tahunAkademikId);
        }

        if (! empty($filters['kelas_id'])) {
            $query->where('siakad_pertemuan.kelas_id', (int) $filters['kelas_id']);
        }

        if (! empty($filters['pertemuan_ke'])) {
            $query->where('siakad_pertemuan.pertemuan_ke', (int) $filters['pertemuan_ke']);
        }

        if (! empty($filters['status'])) {
            $query->where('siakad_absensi_mahasiswa.status', (string) $filters['status']);
        }

        if (! empty($filters['program_studi_id'])) {
            $query->where('siakad_jadwal_kelas.program_studi_id', (int) $filters['program_studi_id']);
        }

        if (! empty($filters['tanggal_awal'])) {
            $query->whereDate('siakad_pertemuan.tanggal', '>=', (string) $filters['tanggal_awal']);
        }

        if (! empty($filters['tanggal_akhir'])) {
            $query->whereDate('siakad_pertemuan.tanggal', '<=', (string) $filters['tanggal_akhir']);
        }

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('siakad_mahasiswa.nim', 'like', "%{$search}%")
                    ->orWhere('siakad_mahasiswa.nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('siakad_pertemuan.materi', 'like', "%{$search}%");
            });
        }
    }

    /* ---------------------------------------------------------------------
     | Monitoring & Rekap Keaktifan Mengajar Dosen
     | --------------------------------------------------------------------- */

    /**
     * Rekap keaktifan mengajar dosen per kelas, termasuk realisasi pertemuan dan status pengisian presensi.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, object>
     */
    public function monitoringKeaktifanDosen(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $tanggalAwal = ! empty($filters['tanggal_awal']) ? (string) $filters['tanggal_awal'] : null;
        $tanggalAkhir = ! empty($filters['tanggal_akhir']) ? (string) $filters['tanggal_akhir'] : null;
        $applyDateFilter = function ($q) use ($tanggalAwal, $tanggalAkhir) {
            $q->when($tanggalAwal, fn ($d) => $d->whereDate('tanggal', '>=', $tanggalAwal))
                ->when($tanggalAkhir, fn ($d) => $d->whereDate('tanggal', '<=', $tanggalAkhir));
        };

        $query = Kelas::query()
            ->with([
                'mataKuliah:id,kode_mk,nama',
                'programStudi:id,kode_prodi,nama',
                'tahunAkademik:id,kode,nama',
                'dosenPengampu.dosen' => fn ($q) => $q->select('id', 'nama_lengkap', 'nidn', 'nip'),
                'pertemuans' => fn ($q) => $q->select('id', 'kelas_id', 'pertemuan_ke', 'tanggal', 'status_pertemuan', 'materi')
                    ->when($tanggalAwal, fn ($d) => $d->whereDate('tanggal', '>=', $tanggalAwal))
                    ->when($tanggalAkhir, fn ($d) => $d->whereDate('tanggal', '<=', $tanggalAkhir))
                    ->withCount([
                        'absensi as absensi_count' => fn ($absensi) => $absensi
                            ->where('is_submitted', true)
                            ->whereHas('mahasiswa.krs.krsDetails', fn ($details) => $details
                                ->whereColumn('siakad_krs_detail.kelas_id', 'siakad_pertemuan.kelas_id')
                                ->whereHas('krs', fn ($krs) => $krs->whereIn('status', ['disetujui', 'diajukan']))),
                    ]),
            ])
            ->withCount([
                'pertemuans as total_pertemuan' => $applyDateFilter,
                'pertemuans as pertemuan_terisi' => function ($q) use ($applyDateFilter) {
                    $applyDateFilter($q);
                    $q->whereHas(
                        'absensi',
                        fn ($absensi) => $absensi->where('is_submitted', true)
                    );
                },
                'pertemuans as pertemuan_selesai' => function ($q) use ($applyDateFilter) {
                    $applyDateFilter($q);
                    $q->where('status_pertemuan', Pertemuan::STATUS_SELESAI);
                },
            ]);

        if ($tanggalAwal || $tanggalAkhir) {
            $query->whereHas('pertemuans', $applyDateFilter);
        }

        $tahunAkademikId = ! empty($filters['tahun_akademik_id'])
            ? (int) $filters['tahun_akademik_id']
            : \App\Models\Siakad\TahunAkademik::where('is_active', true)->value('id');
        if ($tahunAkademikId) {
            $query->where('tahun_akademik_id', (int) $tahunAkademikId);
        }

        if (! empty($filters['program_studi_id'])) {
            $query->where('program_studi_id', (int) $filters['program_studi_id']);
        }

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('kode_kelas', 'like', "%{$search}%")
                    ->orWhere('nama_kelas', 'like', "%{$search}%")
                    ->orWhereHas('mataKuliah', fn ($mq) => $mq->where('nama', 'like', "%{$search}%")->orWhere('kode_mk', 'like', "%{$search}%"))
                    ->orWhereHas('dosenPengampu.dosen', fn ($dq) => $dq->where('nama_lengkap', 'like', "%{$search}%")->orWhere('nidn', 'like', "%{$search}%"));
            });
        }

        return $query
            ->orderBy('kode_kelas')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Format data export keaktifan dosen mengajar.
     *
     * @param  array<string, mixed>  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function barisKeaktifanDosen(array $filters): array
    {
        $paginator = $this->monitoringKeaktifanDosen($filters, 1000);
        $headers = [
            'Kode Kelas',
            'Nama Kelas',
            'Program Studi',
            'Mata Kuliah',
            'Dosen Pengampu',
            'NIDN Dosen',
            'Rencana Pertemuan',
            'Realisasi Pertemuan',
            'Pertemuan Ada Presensi',
            'Pertemuan Selesai',
            '% Keaktifan Presensi',
            'Status Keaktifan',
        ];

        $rows = [];
        foreach ($paginator->items() as $k) {
            $dosenNames = [];
            $dosenNidns = [];
            foreach ($k->dosenPengampu as $dp) {
                if ($dp->dosen) {
                    $dosenNames[] = $dp->dosen->nama_lengkap;
                    if ($dp->dosen->nidn) {
                        $dosenNidns[] = $dp->dosen->nidn;
                    }
                }
            }

            $total = (int) ($k->total_pertemuan ?? 0);
            $terisi = (int) ($k->pertemuan_terisi ?? 0);
            $selesai = (int) ($k->pertemuan_selesai ?? 0);
            $persen = $total > 0 ? round(($terisi / $total) * 100, 1) : 0;
            $status = $persen >= 80 ? 'Sangat Aktif' : ($persen >= 50 ? 'Cukup Aktif' : ($terisi > 0 ? 'Perlu Perhatian' : 'Belum Ada Presensi'));

            $rows[] = [
                $k->kode_kelas ?? '-',
                $k->nama_kelas ?? '-',
                $k->programStudi?->nama ?? '-',
                $k->mataKuliah?->nama ?? '-',
                implode(', ', $dosenNames) ?: 'Belum diplot',
                implode(', ', $dosenNidns) ?: '-',
                16, // Standar semester
                $total,
                $terisi,
                $selesai,
                "{$persen}%",
                $status,
            ];
        }

        return [
            'headers'  => $headers,
            'rows'     => $rows,
            'filename' => 'Laporan_Keaktifan_Mengajar_Dosen_' . now()->format('Ymd_His'),
        ];
    }

    /* ---------------------------------------------------------------------
     | Monitoring Jurnal & Bukti Pembelajaran
     | --------------------------------------------------------------------- */

    /**
     * Daftar sesi pertemuan beserta jurnal, status bukti pembelajaran, dan signed URL.
     *
     * @param  array<string, mixed>  $filters
     */
    public function jurnalMonitoring(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->baseJurnalMonitoringQuery($filters);

        $paginator = $query
            ->orderByDesc('tanggal')
            ->orderBy('kelas_id')
            ->orderByDesc('pertemuan_ke')
            ->paginate($perPage)
            ->withQueryString();

        $paginator->getCollection()->transform(fn (Pertemuan $p) => $this->transformJurnalMonitoring($p));

        return $paginator;
    }

    /**
     * Format export monitoring jurnal & bukti pembelajaran (CSV/XLSX).
     *
     * @param  array<string, mixed>  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function barisJurnalMonitoring(array $filters): array
    {
        $rows = [];
        $this->baseJurnalMonitoringQuery($filters)
            ->orderByDesc('tanggal')
            ->orderBy('kelas_id')
            ->orderBy('pertemuan_ke')
            ->chunk(250, function ($chunk) use (&$rows) {
                foreach ($chunk as $p) {
                    $item = $this->transformJurnalMonitoring($p);
                    $rows[] = [
                        $item['tanggal'] ?? '-',
                        $item['kode_kelas'] ?? '-',
                        $item['nama_kelas'] ?? '-',
                        $item['program_studi'] ?? '-',
                        $item['mata_kuliah'] ?? '-',
                        $item['dosen_pengampu'] ?: '-',
                        $item['pertemuan_ke'],
                        $item['jenis_kegiatan'] ?? '-',
                        $item['mode_presensi'] ?? '-',
                        $item['ruangan'] ?? '-',
                        $item['materi'] ?: '-',
                        $item['hadir_count'],
                        $item['total_absen_count'],
                        $item['status_pertemuan'] ?? '-',
                        $item['has_bukti'] ? 'Ada Bukti' : 'Belum Upload',
                    ];
                }
            });

        return [
            'headers' => [
                'Tanggal', 'Kode Kelas', 'Nama Kelas', 'Program Studi', 'Mata Kuliah',
                'Dosen Pengampu', 'Pertemuan Ke', 'Jenis Kegiatan', 'Mode',
                'Ruangan', 'Pokok Bahasan / Materi', 'Mhs Hadir', 'Total Terabsen',
                'Status Sesi', 'Status Bukti Pembelajaran',
            ],
            'rows' => $rows,
            'filename' => 'Monitoring_Jurnal_Bukti_LMS_' . now()->format('Ymd_His'),
        ];
    }

    protected function baseJurnalMonitoringQuery(array $filters)
    {
        $tahunAkademikId = ! empty($filters['tahun_akademik_id'])
            ? (int) $filters['tahun_akademik_id']
            : \App\Models\Siakad\TahunAkademik::where('is_active', true)->value('id');

        $query = Pertemuan::query()
            ->with([
                'kelas.mataKuliah:id,kode_mk,nama',
                'kelas.programStudi:id,kode_prodi,nama',
                'kelas.dosenPengampu.dosen:id,nidn,nama_lengkap',
                'ruangan:id,kode,nama',
            ])
            ->withCount([
                'absensi as hadir_count' => fn ($q) => $q->where('is_submitted', true)->where('status', AbsensiMahasiswa::STATUS_HADIR),
                'absensi as total_absen_count' => fn ($q) => $q->where('is_submitted', true),
            ]);

        if ($tahunAkademikId) {
            $query->whereHas('kelas', fn ($kq) => $kq->where('tahun_akademik_id', $tahunAkademikId));
        }

        if (! empty($filters['program_studi_id'])) {
            $prodiId = (int) $filters['program_studi_id'];
            $query->whereHas('kelas', fn ($kq) => $kq->where('program_studi_id', $prodiId));
        }

        if (! empty($filters['kelas_id'])) {
            $query->where('kelas_id', (int) $filters['kelas_id']);
        }

        if (! empty($filters['tanggal_awal'])) {
            $query->whereDate('tanggal', '>=', (string) $filters['tanggal_awal']);
        }

        if (! empty($filters['tanggal_akhir'])) {
            $query->whereDate('tanggal', '<=', (string) $filters['tanggal_akhir']);
        }

        if (! empty($filters['status_pertemuan'])) {
            $query->where('status_pertemuan', (string) $filters['status_pertemuan']);
        }

        if (isset($filters['has_bukti']) && $filters['has_bukti'] !== '' && $filters['has_bukti'] !== null) {
            $wantBukti = filter_var($filters['has_bukti'], FILTER_VALIDATE_BOOLEAN);
            if ($wantBukti) {
                $query->whereNotNull('bukti_pembelajaran_path')->where('bukti_pembelajaran_path', '!=', '');
            } else {
                $query->where(fn ($q) => $q->whereNull('bukti_pembelajaran_path')->orWhere('bukti_pembelajaran_path', ''));
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('materi', 'like', "%{$search}%")
                    ->orWhereHas('kelas', fn ($kq) => $kq
                        ->where('kode_kelas', 'like', "%{$search}%")
                        ->orWhere('nama_kelas', 'like', "%{$search}%")
                        ->orWhereHas('mataKuliah', fn ($mk) => $mk->where('nama', 'like', "%{$search}%"))
                        ->orWhereHas('dosenPengampu.dosen', fn ($dq) => $dq->where('nama_lengkap', 'like', "%{$search}%")));
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    protected function transformJurnalMonitoring(Pertemuan $p): array
    {
        $hasBukti = ! empty($p->bukti_pembelajaran_path);
        $buktiUrl = null;
        if ($hasBukti) {
            try {
                $buktiUrl = $this->files()->signedUrl((string) $p->bukti_pembelajaran_path, 15);
            } catch (\Throwable $e) {
                Log::warning('Gagal membuat signed URL bukti pembelajaran: ' . $e->getMessage());
            }
        }

        $dosenNames = $p->kelas?->dosenPengampu
            ?->map(fn ($dp) => $dp->dosen?->nama_lengkap)
            ->filter()
            ->values()
            ->all() ?? [];

        return [
            'id' => (int) $p->id,
            'pertemuan_id' => (int) $p->id,
            'kelas_id' => (int) $p->kelas_id,
            'kode_kelas' => $p->kelas?->kode_kelas,
            'nama_kelas' => $p->kelas?->nama_kelas,
            'program_studi' => $p->kelas?->programStudi?->nama,
            'mata_kuliah' => $p->kelas?->mataKuliah?->nama,
            'dosen_pengampu' => implode(', ', $dosenNames),
            'pertemuan_ke' => (int) $p->pertemuan_ke,
            'tanggal' => $p->tanggal ? Carbon::parse($p->tanggal)->toDateString() : null,
            'jam_mulai' => $p->jam_mulai,
            'jam_selesai' => $p->jam_selesai,
            'materi' => $p->materi,
            'jenis_kegiatan' => $p->jenis_kegiatan,
            'mode_presensi' => $p->mode_presensi,
            'status_pertemuan' => $p->status_pertemuan,
            'ruangan' => $p->ruangan?->nama,
            'hadir_count' => (int) ($p->hadir_count ?? 0),
            'total_absen_count' => (int) ($p->total_absen_count ?? 0),
            'has_bukti' => $hasBukti,
            'bukti_pembelajaran_url' => $buktiUrl,
        ];
    }

    /* ---------------------------------------------------------------------
     | Label
     | --------------------------------------------------------------------- */

    protected function labelStatus(string $status): string
    {
        return match ($status) {
            AbsensiMahasiswa::STATUS_HADIR => 'Hadir',
            AbsensiMahasiswa::STATUS_SAKIT => 'Sakit',
            AbsensiMahasiswa::STATUS_IZIN  => 'Izin',
            AbsensiMahasiswa::STATUS_ALFA  => 'Alfa',
            default                        => $status === '' ? '-' : $status,
        };
    }

}
