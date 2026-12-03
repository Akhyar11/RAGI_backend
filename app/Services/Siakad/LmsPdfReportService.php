<?php

namespace App\Services\Siakad;

use App\Models\Siakad\Kelas;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan cetak LMS dalam bentuk PDF (Dompdf).
 *
 * Terpisah dari `LmsExportService` yang hanya menangani CSV/XLSX: PDF memakai
 * route cetak tersendiri, di-inline ke browser (`Content-Disposition: inline`)
 * dan tidak dimasukkan ke `LmsExportService::FORMATS`.
 *
 * Otorisasi & scope diterapkan di sini lewat `resolveAccessibleKelasIds()`:
 * null = semua kelas (admin/kaprodi), array kosong = tanpa akses.
 */
class LmsPdfReportService
{
    private const STATUS_HADIR = 'hadir';

    public function __construct(protected LmsService $lmsService) {}

    /**
     * Cetak rekap kehadiran satu kelas (ringkasan mahasiswa + ringkasan pertemuan).
     *
     * @return array{pdf: string, filename: string, jumlah_baris: int}
     */
    public function cetakKehadiranKelas(int $kelasId): array
    {
        $kelas = Kelas::with(['mataKuliah', 'programStudi', 'tahunAkademik', 'pertemuans'])
            ->findOrFail($kelasId);

        $matrix = $this->lmsService->getRekapMatrix($kelasId);
        $rekapitulasi = $matrix['rekapitulasi'];
        $detail = $matrix['detail_pertemuan'] ?? [];

        $pertemuans = Collection::make($matrix['pertemuan_list'] ?? [])
            ->map(function (array $pertemuan) use ($detail): array {
                $statuses = Collection::make($detail)->pluck($pertemuan['pertemuan_ke']);

                return [
                    'pertemuan_ke' => $pertemuan['pertemuan_ke'],
                    'tanggal'      => $pertemuan['tanggal'],
                    'hadir'        => $statuses->filter(fn ($status) => $status === self::STATUS_HADIR)->count(),
                    'sakit'        => $statuses->filter(fn ($status) => $status === 'sakit')->count(),
                    'izin'         => $statuses->filter(fn ($status) => $status === 'izin')->count(),
                    'alfa'         => $statuses->filter(fn ($status) => $status === 'alfa')->count(),
                ];
            })
            ->values()
            ->all();

        $kodeKelas = (string) ($kelas->kode_kelas ?? $kelasId);

        return [
            'pdf' => $this->render('lms.pdf.kehadiran-kelas', [
                'judul'                => 'Rekapitulasi Kehadiran Kelas',
                'kelas'                => $kelas,
                'rekapitulasi'         => $rekapitulasi,
                'pertemuans'           => $pertemuans,
                'totalPertemuan'       => (int) $matrix['total_pertemuan'],
                'batasMinHadir'        => (float) $matrix['batas_min_hadir_persen'],
                'tanggalCetak'         => Carbon::now()->format('d-m-Y H:i'),
            ]),
            'filename'     => $this->filename('Kehadiran_Kelas_' . $kodeKelas),
            'jumlah_baris' => count($rekapitulasi),
        ];
    }

    /**
     * Cetak rekap kehadiran per program studi untuk satu tahun akademik.
     *
     * @return array{pdf: string, filename: string, jumlah_baris: int}
     */
    public function cetakRekapProdi(
        ?int $programStudiId,
        int $tahunAkademikId,
        int $userId
    ): array {
        $tahunAkademik = TahunAkademik::findOrFail($tahunAkademikId);
        $prodi = $programStudiId ? ProgramStudi::findOrFail($programStudiId) : null;

        $kelasQuery = Kelas::query()
            ->with(['mataKuliah', 'programStudi'])
            ->where('tahun_akademik_id', $tahunAkademikId)
            ->when($prodi, function ($query) use ($programStudiId): void {
                $query->where(function ($q) use ($programStudiId): void {
                    $q->where('program_studi_id', $programStudiId)
                        ->orWhereHas('programStudis', fn ($ps) => $ps->whereKey($programStudiId));
                });
            });

        $accessibleIds = $this->lmsService->resolveAccessibleKelasIds($userId);
        if ($accessibleIds === []) {
            $kelasList = collect();
        } elseif ($accessibleIds === null) {
            $kelasList = $kelasQuery->orderBy('kode_kelas')->get();
        } else {
            $kelasList = $kelasQuery->whereIn('id', $accessibleIds)->orderBy('kode_kelas')->get();
        }

        $grupProdi = [];
        $jumlahBaris = 0;

        foreach ($kelasList as $kelas) {
            $rekap = $this->lmsService->getRekapAbsensiKelas((int) $kelas->id);
            $baris = $rekap['rekapitulasi'];
            $jumlahBaris += count($baris);

            $prodiKelas = $kelas->programStudi;
            $prodiKunci = $prodiKelas ? (int) $prodiKelas->id : 0;

            if (! isset($grupProdi[$prodiKunci])) {
                $grupProdi[$prodiKunci] = [
                    'kode' => $prodiKelas?->kode_prodi ?? '-',
                    'nama' => $prodiKelas?->nama ?? 'Tanpa Program Studi',
                    'kelas' => [],
                ];
            }

            $persen = Collection::make($baris)->avg('persen_kehadiran') ?? 0;
            $grupProdi[$prodiKunci]['kelas'][] = [
                'kode_kelas'        => $kelas->kode_kelas,
                'nama_kelas'        => $kelas->nama_kelas,
                'mata_kuliah'       => $kelas->mataKuliah?->nama ?? '-',
                'total_pertemuan'   => (int) $rekap['total_pertemuan'],
                'total_mahasiswa'   => count($baris),
                'rata_persen'       => round((float) $persen, 1),
                'memenuhi'          => Collection::make($baris)->filter(fn ($item) => $item['memenuhi_syarat'])->count(),
                'tidak_memenuhi'    => Collection::make($baris)->reject(fn ($item) => $item['memenuhi_syarat'])->count(),
            ];
        }

        ksort($grupProdi);

        return [
            'pdf' => $this->render('lms.pdf.rekap-prodi', [
                'judul'         => 'Rekap Kehadiran per Program Studi',
                'prodi'         => $prodi,
                'tahunAkademik' => $tahunAkademik,
                'grupProdi'     => array_values($grupProdi),
                'jumlahKelas'   => $kelasList->count(),
                'jumlahBaris'   => $jumlahBaris,
                'tanggalCetak'  => Carbon::now()->format('d-m-Y H:i'),
            ]),
            'filename' => $this->filename(
                'Rekap_Kehadiran_Prodi_' . ($prodi?->kode_prodi ?? 'Semua')
            ),
            'jumlah_baris' => $jumlahBaris,
        ];
    }

    /**
     * Cetak PDF Berita Acara Perkuliahan / Jurnal Perkuliahan (P1–P16).
     *
     * @return array{pdf: string, filename: string, jumlah_baris: int}
     */
    public function cetakJurnalPerkuliahan(int $kelasId): array
    {
        $kelas = Kelas::with([
            'mataKuliah',
            'programStudi',
            'tahunAkademik',
            'ruangan',
            'dosenPengampu.dosen',
            'pertemuans' => function ($q) {
                $q->with('ruangan')
                    ->withCount([
                        'absensi as hadir_count' => fn ($a) => $a->where('is_submitted', true)->where('status', self::STATUS_HADIR),
                        'absensi as total_absen_count' => fn ($a) => $a->where('is_submitted', true),
                    ])
                    ->orderBy('pertemuan_ke');
            },
        ])->findOrFail($kelasId);

        $dosenNames = $kelas->dosenPengampu
            ->map(fn ($dp) => $dp->dosen?->nama_lengkap)
            ->filter()
            ->values();

        $pertemuans = $kelas->pertemuans->map(function ($p): array {
            $waktu = ($p->jam_mulai ? substr((string) $p->jam_mulai, 0, 5) : '-')
                . ($p->jam_selesai ? ' - ' . substr((string) $p->jam_selesai, 0, 5) : '');

            return [
                'pertemuan_ke' => (int) $p->pertemuan_ke,
                'tanggal' => $p->tanggal ? Carbon::parse($p->tanggal)->format('d-m-Y') : '-',
                'waktu' => $waktu,
                'materi' => $p->materi,
                'catatan' => $p->catatan_pertemuan,
                'jenis_kegiatan' => $p->jenis_kegiatan ?: 'kuliah',
                'mode_presensi' => $p->mode_presensi ?: 'online',
                'ruangan' => $p->ruangan?->nama ?? '-',
                'hadir_count' => (int) ($p->hadir_count ?? 0),
                'total_absen_count' => (int) ($p->total_absen_count ?? 0),
                'status_label' => match ($p->status_pertemuan) {
                    'selesai' => 'Selesai',
                    'berlangsung' => 'Berjalan',
                    default => 'Rencana',
                },
            ];
        })->values()->all();

        $kodeKelas = (string) ($kelas->kode_kelas ?? $kelasId);

        return [
            'pdf' => $this->render('lms.pdf.jurnal-perkuliahan', [
                'judul' => 'Jurnal & Berita Acara Perkuliahan',
                'kelas' => $kelas,
                'kelasGabungan' => $kelas->resolveKelasGabunganInfo(),
                'dosenPengampu' => $dosenNames->implode(', '),
                'dosenUtama' => $dosenNames->first(),
                'pertemuans' => $pertemuans,
                'tanggalCetak' => Carbon::now()->format('d-m-Y H:i'),
            ]),
            'filename' => $this->filename('Jurnal_Perkuliahan_' . $kodeKelas),
            'jumlah_baris' => count($pertemuans),
        ];
    }

    /**
     * Cetak PDF Matriks Kehadiran P1–P16 per Kelas (A4 Landscape).
     *
     * @return array{pdf: string, filename: string, jumlah_baris: int}
     */
    public function cetakMatriksKehadiran(int $kelasId): array
    {
        $kelas = Kelas::with(['mataKuliah', 'programStudi', 'tahunAkademik', 'dosenPengampu.dosen'])
            ->findOrFail($kelasId);

        $matrix = $this->lmsService->getRekapMatrix($kelasId);
        $pertemuanCols = Collection::make($matrix['pertemuan_list'] ?? [])
            ->pluck('pertemuan_ke')
            ->values()
            ->all();
        if ($pertemuanCols === []) {
            $pertemuanCols = range(1, 16);
        }

        $detail = $matrix['detail_pertemuan'] ?? [];
        $rows = Collection::make($matrix['rekapitulasi'] ?? [])->map(function (array $item) use ($detail, $pertemuanCols): array {
            $mhsDetail = $detail[$item['mahasiswa_id']] ?? [];
            $simbol = [];
            foreach ($pertemuanCols as $col) {
                $status = $mhsDetail[$col] ?? null;
                $simbol[$col] = match ($status) {
                    'hadir' => 'H',
                    'sakit' => 'S',
                    'izin' => 'I',
                    'alfa' => 'A',
                    default => '-',
                };
            }

            return array_merge($item, ['simbol' => $simbol]);
        })->values()->all();

        $dosenPengampu = $kelas->dosenPengampu
            ->map(fn ($dp) => $dp->dosen?->nama_lengkap)
            ->filter()
            ->implode(', ');

        $kodeKelas = (string) ($kelas->kode_kelas ?? $kelasId);

        return [
            'pdf' => $this->render('lms.pdf.matriks-kehadiran', [
                'judul' => 'Matriks Kehadiran Perkuliahan',
                'kelas' => $kelas,
                'kelasGabungan' => $kelas->resolveKelasGabunganInfo(),
                'dosenPengampu' => $dosenPengampu,
                'pertemuanCols' => $pertemuanCols,
                'rows' => $rows,
                'batasMinHadir' => (float) ($matrix['batas_min_hadir_persen'] ?? 75),
                'tanggalCetak' => Carbon::now()->format('d-m-Y H:i'),
            ], 'landscape'),
            'filename' => $this->filename('Matriks_Kehadiran_' . $kodeKelas),
            'jumlah_baris' => count($rows),
        ];
    }

    /**
     * Cetak PDF Rekap Kehadiran Lintas Mata Kuliah per Prodi & Tahun Akademik (A4 Landscape).
     *
     * @return array{pdf: string, filename: string, jumlah_baris: int}
     */
    public function cetakRekapLintasMk(
        ?int $programStudiId,
        int $tahunAkademikId,
        ?int $angkatan,
        int $userId
    ): array {
        $tahunAkademik = TahunAkademik::findOrFail($tahunAkademikId);
        $prodi = $programStudiId ? ProgramStudi::findOrFail($programStudiId) : null;

        $kelasQuery = Kelas::query()
            ->with(['mataKuliah', 'programStudi', 'lmsSetting', 'pertemuans'])
            ->where('tahun_akademik_id', $tahunAkademikId)
            ->when($programStudiId, function ($query) use ($programStudiId): void {
                $query->where(function ($q) use ($programStudiId): void {
                    $q->where('program_studi_id', $programStudiId)
                        ->orWhereHas('programStudis', fn ($ps) => $ps->whereKey($programStudiId));
                });
            });

        $accessibleIds = $this->lmsService->resolveAccessibleKelasIds($userId);
        if ($accessibleIds === []) {
            $kelasList = collect();
        } elseif ($accessibleIds === null) {
            $kelasList = $kelasQuery->orderBy('kode_kelas')->get();
        } else {
            $kelasList = $kelasQuery->whereIn('id', $accessibleIds)->orderBy('kode_kelas')->get();
        }

        $mkColumns = [];
        $studentMap = [];

        foreach ($kelasList->values() as $idx => $kelas) {
            $huruf = $this->columnLetter($idx);
            $rekap = $this->lmsService->getRekapAbsensiKelas((int) $kelas->id);
            $minPersen = (float) ($rekap['batas_min_hadir_persen'] ?? 75);

            $mkColumns[] = [
                'huruf' => $huruf,
                'kelas_id' => (int) $kelas->id,
                'kode_kelas' => $kelas->kode_kelas,
                'kode_mk' => $kelas->mataKuliah?->kode_mk ?? '-',
                'nama_mk' => $kelas->mataKuliah?->nama ?? $kelas->nama_kelas,
                'total_pertemuan' => (int) $rekap['total_pertemuan'],
            ];

            $mhsIds = Collection::make($rekap['rekapitulasi'])->pluck('mahasiswa_id')->all();
            $mhsModels = \App\Models\Siakad\Mahasiswa::with('dosenWali:id,nama_lengkap')
                ->whereIn('id', $mhsIds)
                ->when($angkatan, fn ($q) => $q->where('angkatan', $angkatan))
                ->get()
                ->keyBy('id');

            foreach ($rekap['rekapitulasi'] as $baris) {
                $mhsId = (int) $baris['mahasiswa_id'];
                $mhsModel = $mhsModels->get($mhsId);
                if (!$mhsModel) {
                    continue;
                }

                if (!isset($studentMap[$mhsId])) {
                    $studentMap[$mhsId] = [
                        'nim' => $mhsModel->nim,
                        'nama_lengkap' => $mhsModel->nama_lengkap,
                        'dosen_pa' => $mhsModel->dosenWali?->nama_lengkap,
                        'nilai_mk' => [],
                    ];
                }

                $persen = (float) $baris['persen_kehadiran'];
                $studentMap[$mhsId]['nilai_mk'][(int) $kelas->id] = [
                    'persen' => $persen,
                    'memenuhi' => $persen >= $minPersen,
                ];
            }
        }

        $rows = Collection::make($studentMap)->sortBy('nim')->values()->all();

        return [
            'pdf' => $this->render('lms.pdf.rekap-lintas-mk', [
                'judul' => 'Rekapitulasi Kehadiran Lintas Mata Kuliah',
                'prodi' => $prodi,
                'tahunAkademik' => $tahunAkademik,
                'angkatan' => $angkatan,
                'mkColumns' => $mkColumns,
                'rows' => $rows,
                'tanggalCetak' => Carbon::now()->format('d-m-Y H:i'),
            ], 'landscape'),
            'filename' => $this->filename('Rekap_Lintas_MK_' . ($prodi?->kode_prodi ?? 'Semua')),
            'jumlah_baris' => count($rows),
        ];
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    /**
     * Render Blade ke PDF A4 tanpa akses resource eksternal.
     */
    protected function render(string $view, array $data, string $orientation = 'portrait'): string
    {
        $html = view($view, $data)->render();

        $options = new Options();
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Nama berkas aman untuk header Content-Disposition.
     */
    protected function filename(string $base): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_-]+/', '_', $base) ?: 'Laporan';

        return $safe . '_' . now()->format('Ymd_His') . '.pdf';
    }
}
