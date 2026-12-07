<?php

namespace App\Services\Simpeg;

use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Pertemuan;
use App\Models\Simpeg\BebanMengajarDosen;
use App\Models\Simpeg\PengajaranPengecualianCetak;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class HonorariumPengajaranService
{
    /* ---------------------------------------------------------------------
     | CRUD Konfigurasi Beban Mengajar & Tarif Dosen
     | --------------------------------------------------------------------- */

    public function paginateBeban(array $filters): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = BebanMengajarDosen::query()
            ->with(['dosen:id,pegawai_id,program_studi_id,nidn,nip,nama_lengkap,gelar_depan,gelar_belakang', 'dosen.programStudi:id,kode_prodi,nama']);

        if ($search !== '') {
            $query->whereHas('dosen', function ($dq) use ($search) {
                $dq->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nidn', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderByDesc('updated_at')->paginate($perPage);
    }

    public function upsertBeban(array $data, int $actorId, ?int $id = null): BebanMengajarDosen
    {
        $dosenId = (int) ($data['dosen_id'] ?? 0);
        if ($id) {
            $existing = BebanMengajarDosen::findOrFail($id);
            $oldValues = $existing->toArray();
            $existing->update([
                'beban_sks_wajib' => (float) ($data['beban_sks_wajib'] ?? $existing->beban_sks_wajib),
                'tarif_sks_pagi' => (float) ($data['tarif_sks_pagi'] ?? $existing->tarif_sks_pagi),
                'tarif_sks_petang' => (float) ($data['tarif_sks_petang'] ?? $existing->tarif_sks_petang),
                'tarif_sks_pagi_gabungan' => (float) ($data['tarif_sks_pagi_gabungan'] ?? $existing->tarif_sks_pagi_gabungan),
                'tarif_sks_petang_gabungan' => (float) ($data['tarif_sks_petang_gabungan'] ?? $existing->tarif_sks_petang_gabungan),
                'tarif_sks_praktikum' => (float) ($data['tarif_sks_praktikum'] ?? $existing->tarif_sks_praktikum),
                'tarif_transport_harian' => (float) ($data['tarif_transport_harian'] ?? $existing->tarif_transport_harian),
                'tunjangan_tambahan' => (float) ($data['tunjangan_tambahan'] ?? $existing->tunjangan_tambahan),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $existing->is_active,
                'catatan' => $data['catatan'] ?? $existing->catatan,
            ]);
            $this->audit('update', 'simpeg_beban_mengajar_dosen', $existing->id, $oldValues, $existing->toArray(), $actorId);

            return $existing->fresh(['dosen.programStudi']);
        }

        $record = BebanMengajarDosen::withTrashed()->firstOrNew(['dosen_id' => $dosenId]);
        $isNew = !$record->exists;
        $oldValues = $record->exists ? $record->toArray() : null;

        $record->fill([
            'beban_sks_wajib' => (float) ($data['beban_sks_wajib'] ?? 12.0),
            'tarif_sks_pagi' => (float) ($data['tarif_sks_pagi'] ?? 0),
            'tarif_sks_petang' => (float) ($data['tarif_sks_petang'] ?? 0),
            'tarif_sks_pagi_gabungan' => (float) ($data['tarif_sks_pagi_gabungan'] ?? 0),
            'tarif_sks_petang_gabungan' => (float) ($data['tarif_sks_petang_gabungan'] ?? 0),
            'tarif_sks_praktikum' => (float) ($data['tarif_sks_praktikum'] ?? 0),
            'tarif_transport_harian' => (float) ($data['tarif_transport_harian'] ?? 0),
            'tunjangan_tambahan' => (float) ($data['tunjangan_tambahan'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'catatan' => $data['catatan'] ?? null,
            'created_by' => $record->created_by ?? $actorId,
            'deleted_at' => null,
        ])->save();

        $this->audit($isNew ? 'create' : 'update', 'simpeg_beban_mengajar_dosen', $record->id, $oldValues, $record->toArray(), $actorId);

        return $record->fresh(['dosen.programStudi']);
    }

    public function deleteBeban(int $id, int $actorId): void
    {
        $record = BebanMengajarDosen::findOrFail($id);
        $old = $record->toArray();
        $record->delete();
        $this->audit('delete', 'simpeg_beban_mengajar_dosen', $id, $old, null, $actorId);
    }

    /* ---------------------------------------------------------------------
     | CRUD Pengecualian Kelas / MK Tidak Cetak & Non-Honorarium
     | --------------------------------------------------------------------- */

    public function paginatePengecualian(array $filters): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $query = PengajaranPengecualianCetak::query()
            ->with([
                'tahunAkademik:id,kode,nama,is_active',
                'programStudi:id,kode_prodi,nama',
                'kelas:id,kode_kelas,nama_kelas,mata_kuliah_id',
                'kelas.mataKuliah:id,kode_mk,nama',
                'mataKuliah:id,kode_mk,nama',
            ]);

        if (!empty($filters['tahun_akademik_id'])) {
            $query->where('tahun_akademik_id', (int) $filters['tahun_akademik_id']);
        }
        if (!empty($filters['program_studi_id'])) {
            $query->where('program_studi_id', (int) $filters['program_studi_id']);
        }
        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('keterangan', 'like', "%{$search}%")
                    ->orWhereHas('kelas', fn ($kq) => $kq->where('kode_kelas', 'like', "%{$search}%")->orWhere('nama_kelas', 'like', "%{$search}%"))
                    ->orWhereHas('mataKuliah', fn ($mq) => $mq->where('nama', 'like', "%{$search}%")->orWhere('kode_mk', 'like', "%{$search}%"));
            });
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    public function createPengecualian(array $data, int $actorId): PengajaranPengecualianCetak
    {
        if (empty($data['program_studi_id']) && empty($data['kelas_id']) && empty($data['mata_kuliah_id'])) {
            throw ValidationException::withMessages([
                'kelas_id' => ['Pilih minimal salah satu target pengecualian: Program Studi, Kelas, atau Mata Kuliah.'],
            ]);
        }

        $record = PengajaranPengecualianCetak::create([
            'tahun_akademik_id' => (int) $data['tahun_akademik_id'],
            'program_studi_id' => !empty($data['program_studi_id']) ? (int) $data['program_studi_id'] : null,
            'kelas_id' => !empty($data['kelas_id']) ? (int) $data['kelas_id'] : null,
            'mata_kuliah_id' => !empty($data['mata_kuliah_id']) ? (int) $data['mata_kuliah_id'] : null,
            'keterangan' => trim((string) $data['keterangan']),
            'created_by' => $actorId,
        ]);

        $this->audit('create', 'simpeg_pengajaran_pengecualian_cetak', $record->id, null, $record->toArray(), $actorId);

        return $record->load(['tahunAkademik', 'programStudi', 'kelas.mataKuliah', 'mataKuliah']);
    }

    public function deletePengecualian(int $id, int $actorId): void
    {
        $record = PengajaranPengecualianCetak::findOrFail($id);
        $old = $record->toArray();
        $record->delete();
        $this->audit('delete', 'simpeg_pengajaran_pengecualian_cetak', $id, $old, null, $actorId);
    }

    /* ---------------------------------------------------------------------
     | Kalkulasi Honorarium SKS & Transport Mengajar Dosen
     | --------------------------------------------------------------------- */

    /**
     * Hitung rekap honorarium seluruh dosen yang memiliki konfigurasi aktif dalam rentang tanggal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function hitungRekap(
        string $tanggalAwal,
        string $tanggalAkhir,
        ?int $dosenId = null,
        ?string $search = null
    ): array {
        $start = Carbon::parse($tanggalAwal)->toDateString();
        $end = Carbon::parse($tanggalAkhir)->toDateString();

        $configs = BebanMengajarDosen::query()
            ->with(['dosen:id,pegawai_id,program_studi_id,nidn,nip,nama_lengkap,gelar_depan,gelar_belakang', 'dosen.programStudi:id,kode_prodi,nama'])
            ->where('is_active', true)
            ->when($dosenId, fn ($q) => $q->where('dosen_id', $dosenId))
            ->when($search, function ($q) use ($search) {
                $q->whereHas('dosen', fn ($dq) => $dq->where('nama_lengkap', 'like', "%{$search}%")->orWhere('nidn', 'like', "%{$search}%"));
            })
            ->get();

        if ($configs->isEmpty()) {
            return [];
        }

        $dosenIds = $configs->pluck('dosen_id')->all();

        // Ambil kelas yang diampu dosen terkait
        $pengampuMap = DosenPengampu::query()
            ->whereIn('dosen_id', $dosenIds)
            ->get(['kelas_id', 'dosen_id'])
            ->groupBy('dosen_id');

        $allKelasIds = $pengampuMap->flatten()->pluck('kelas_id')->unique()->values()->all();

        // Pertemuan terlaksana dalam rentang tanggal
        $pertemuanByKelas = collect();
        $pengecualianRules = collect();
        $kelasGabunganMap = [];

        if ($allKelasIds !== []) {
            $meetings = Pertemuan::query()
                ->with([
                    'kelas.mataKuliah:id,kode_mk,nama,sks_teori,sks_praktik,total_sks',
                    'kelas.programStudi:id,kode_prodi,nama',
                    'kelas.gabunganItem.group',
                ])
                ->whereIn('kelas_id', $allKelasIds)
                ->whereBetween('tanggal', [$start, $end])
                ->where(function ($q) {
                    $q->where('status_pertemuan', Pertemuan::STATUS_SELESAI)
                        ->orWhereHas('absensi', fn ($a) => $a->where('is_submitted', true));
                })
                ->orderBy('tanggal')
                ->orderBy('pertemuan_ke')
                ->get();

            $pertemuanByKelas = $meetings->groupBy('kelas_id');

            $tahunAkademikIds = $meetings->pluck('kelas.tahun_akademik_id')->filter()->unique()->values()->all();
            if ($tahunAkademikIds !== []) {
                $pengecualianRules = PengajaranPengecualianCetak::whereIn('tahun_akademik_id', $tahunAkademikIds)->get();
            }

            foreach ($meetings as $m) {
                if ($m->kelas?->gabunganItem?->group) {
                    $kelasGabunganMap[(int) $m->kelas_id] = [
                        'group_id' => (int) $m->kelas->gabunganItem->group_id,
                        'is_primary' => (bool) $m->kelas->gabunganItem->is_primary,
                    ];
                }
            }
        }

        $results = [];
        foreach ($configs as $config) {
            if (!$config->dosen) {
                continue;
            }
            $assignedKelasIds = $pengampuMap->get($config->dosen_id, collect())
                ->pluck('kelas_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();

            $results[] = $this->calculateForDosenConfig(
                config: $config,
                assignedKelasIds: $assignedKelasIds,
                pertemuanByKelas: $pertemuanByKelas,
                pengecualianRules: $pengecualianRules,
                kelasGabunganMap: $kelasGabunganMap
            );
        }

        return $results;
    }

    /**
     * Hitung honorarium khusus 1 dosen (digunakan juga oleh `PresensiController::processPayroll`).
     *
     * @return array<string, mixed>|null
     */
    public function hitungUntukDosen(Dosen $dosen, string $tanggalAwal, string $tanggalAkhir): ?array
    {
        $rows = $this->hitungRekap($tanggalAwal, $tanggalAkhir, $dosen->id);

        return $rows[0] ?? null;
    }

    /**
     * @param  array<int, int>  $assignedKelasIds
     * @param  array<int, array{group_id: int, is_primary: bool}>  $kelasGabunganMap
     * @return array<string, mixed>
     */
    protected function calculateForDosenConfig(
        BebanMengajarDosen $config,
        array $assignedKelasIds,
        Collection $pertemuanByKelas,
        Collection $pengecualianRules,
        array $kelasGabunganMap
    ): array {
        $seenCombinedSessions = [];
        $seenCombinedClassesForSks = [];
        $distinctClasses = [];
        $distinctDates = [];
        $excludedCount = 0;

        $pagiCount = 0;
        $petangCount = 0;
        $gabunganCount = 0;
        $praktikumCount = 0;
        $grossHonorSks = 0.0;
        $rincianSesi = [];

        foreach ($assignedKelasIds as $kelasId) {
            /** @var Collection<int, Pertemuan> $meetings */
            $meetings = $pertemuanByKelas->get($kelasId, collect())
                ->filter(fn (Pertemuan $m): bool => $m->dosen_pengajar_id === null || (int) $m->dosen_pengajar_id === (int) $config->dosen_id)
                ->values();
            if ($meetings->isEmpty()) {
                continue;
            }

            /** @var Kelas $kelas */
            $kelas = $meetings->first()->kelas;
            if (!$kelas) {
                continue;
            }

            if ($this->isExcluded($kelas, $pengecualianRules)) {
                $excludedCount++;
                continue;
            }

            $mk = $kelas->mataKuliah;
            $sksKelas = max(1.0, (float) ($mk?->total_sks ?? 2));

            // Hitung SKS diampu unik (kelas gabungan dalam 1 grup dihitung 1x beban)
            $gabInfo = $kelasGabunganMap[$kelasId] ?? null;
            if ($gabInfo) {
                $gId = $gabInfo['group_id'];
                if (!isset($seenCombinedClassesForSks[$gId])) {
                    $seenCombinedClassesForSks[$gId] = $sksKelas;
                    $distinctClasses["gab:{$gId}"] = $sksKelas;
                } else {
                    $distinctClasses["gab:{$gId}"] = max($seenCombinedClassesForSks[$gId], $sksKelas);
                }
            } else {
                $distinctClasses["k:{$kelasId}"] = $sksKelas;
            }

            foreach ($meetings as $pertemuan) {
                $tanggal = $pertemuan->tanggal ? Carbon::parse($pertemuan->tanggal)->toDateString() : null;

                // Konsolidasi sesi Kelas Gabungan: 1 sesi pertemuan ke-N pada tanggal sama dihitung sekali!
                $isGabungan = $gabInfo !== null;
                if ($isGabungan) {
                    $gabKey = $gabInfo['group_id'] . '|' . $pertemuan->pertemuan_ke . '|' . ($tanggal ?? '');
                    if (isset($seenCombinedSessions[$gabKey])) {
                        continue;
                    }
                    $seenCombinedSessions[$gabKey] = true;
                }

                if ($tanggal) {
                    $distinctDates[$tanggal] = true;
                }

                $sesiWaktu = $this->resolveSesiWaktu($kelas);
                $isPraktikum = ($kelas->tipe_sesi === 'praktik')
                    || ($pertemuan->jenis_kegiatan === 'praktikum')
                    || ($mk && (int) $mk->sks_praktik > 0 && (int) $mk->sks_teori === 0);

                if ($isPraktikum && $config->tarif_sks_praktikum > 0) {
                    $tarif = (float) $config->tarif_sks_praktikum;
                    $kategoriTarif = 'praktikum';
                    $praktikumCount++;
                } elseif ($isGabungan) {
                    $tarifGab = $sesiWaktu === 'petang'
                        ? (float) $config->tarif_sks_petang_gabungan
                        : (float) $config->tarif_sks_pagi_gabungan;
                    $tarifFallback = $sesiWaktu === 'petang'
                        ? (float) $config->tarif_sks_petang
                        : (float) $config->tarif_sks_pagi;
                    $tarif = $tarifGab > 0 ? $tarifGab : $tarifFallback;
                    $kategoriTarif = "gabungan_{$sesiWaktu}";
                    $gabunganCount++;
                    if ($sesiWaktu === 'petang') {
                        $petangCount++;
                    } else {
                        $pagiCount++;
                    }
                } else {
                    $tarif = $sesiWaktu === 'petang'
                        ? (float) $config->tarif_sks_petang
                        : (float) $config->tarif_sks_pagi;
                    $kategoriTarif = $sesiWaktu;
                    if ($sesiWaktu === 'petang') {
                        $petangCount++;
                    } else {
                        $pagiCount++;
                    }
                }

                $honorSesi = round($sksKelas * $tarif, 2);
                $grossHonorSks += $honorSesi;

                $rincianSesi[] = [
                    'pertemuan_id' => (int) $pertemuan->id,
                    'kelas_id' => $kelasId,
                    'kode_kelas' => $kelas->kode_kelas,
                    'mata_kuliah' => $mk?->nama,
                    'sks' => $sksKelas,
                    'pertemuan_ke' => (int) $pertemuan->pertemuan_ke,
                    'tanggal' => $tanggal,
                    'sesi_waktu' => $sesiWaktu,
                    'kategori_tarif' => $kategoriTarif,
                    'is_gabungan' => $isGabungan,
                    'tarif_sks' => $tarif,
                    'honor_sesi_bruto' => $honorSesi,
                ];
            }
        }

        $totalSksDiampu = round(array_sum($distinctClasses), 2);
        $bebanWajib = (float) $config->beban_sks_wajib;
        $sksDibayar = round(max(0.0, $totalSksDiampu - $bebanWajib), 2);
        $ratioBayar = $totalSksDiampu > 0 ? min(1.0, $sksDibayar / $totalSksDiampu) : 0.0;

        $totalHonorSks = round($grossHonorSks * $ratioBayar, 2);
        $jumlahHariMengajar = count($distinctDates);
        $totalTransport = round($jumlahHariMengajar * (float) $config->tarif_transport_harian, 2);
        $tunjanganTambahan = round((float) $config->tunjangan_tambahan, 2);
        $totalHonorBersih = round($totalHonorSks + $totalTransport + $tunjanganTambahan, 2);

        return [
            'dosen_id' => (int) $config->dosen->id,
            'pegawai_id' => $config->dosen->pegawai_id ? (int) $config->dosen->pegawai_id : null,
            'nidn' => $config->dosen->nidn,
            'nama_lengkap' => $config->dosen->nama_lengkap,
            'program_studi' => $config->dosen->programStudi?->nama,
            'beban_sks_wajib' => $bebanWajib,
            'total_sks_diampu' => $totalSksDiampu,
            'sks_dibayar' => $sksDibayar,
            'total_pertemuan' => count($rincianSesi),
            'pertemuan_pagi' => $pagiCount,
            'pertemuan_petang' => $petangCount,
            'pertemuan_gabungan' => $gabunganCount,
            'pertemuan_praktikum' => $praktikumCount,
            'jumlah_hari_mengajar' => $jumlahHariMengajar,
            'total_honor_sks_bruto' => round($grossHonorSks, 2),
            'total_honor_sks' => $totalHonorSks,
            'tarif_transport_harian' => (float) $config->tarif_transport_harian,
            'total_transport' => $totalTransport,
            'tunjangan_tambahan' => $tunjanganTambahan,
            'total_honor_bersih' => $totalHonorBersih,
            'excluded_kelas_count' => $excludedCount,
            'rincian_sesi' => $rincianSesi,
        ];
    }

    protected function isExcluded(Kelas $kelas, Collection $rules): bool
    {
        return $rules->contains(function (PengajaranPengecualianCetak $rule) use ($kelas) {
            if ((int) $rule->tahun_akademik_id !== (int) $kelas->tahun_akademik_id) {
                return false;
            }
            if ($rule->kelas_id !== null && (int) $rule->kelas_id === (int) $kelas->id) {
                return true;
            }
            if ($rule->mata_kuliah_id !== null && (int) $rule->mata_kuliah_id === (int) $kelas->mata_kuliah_id) {
                return true;
            }
            if (
                $rule->program_studi_id !== null
                && $rule->kelas_id === null
                && $rule->mata_kuliah_id === null
                && (int) $rule->program_studi_id === (int) $kelas->program_studi_id
            ) {
                return true;
            }

            return false;
        });
    }

    protected function resolveSesiWaktu(Kelas $kelas): string
    {
        if (in_array($kelas->sesi_waktu, ['pagi', 'petang'], true)) {
            return (string) $kelas->sesi_waktu;
        }

        $jam = $kelas->jam_mulai ? substr((string) $kelas->jam_mulai, 0, 2) : null;
        if ($jam !== null && is_numeric($jam) && (int) $jam >= 17) {
            return 'petang';
        }

        return 'pagi';
    }

    /**
     * Buat file XLSX berformula (setara rekap honorarium presensi dosen legacy).
     *
     * @return array{path: string, filename: string, total_rows: int}
     */
    public function buildHonorariumXlsx(
        string $tanggalAwal,
        string $tanggalAkhir,
        ?int $dosenId = null,
        ?string $search = null
    ): array {
        $rows = $this->hitungRekap($tanggalAwal, $tanggalAkhir, $dosenId, $search);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Honorarium Mengajar');

        $sheet->setCellValue('A1', "REKAP HONORARIUM MENGAJAR DOSEN ({$tanggalAwal} s.d. {$tanggalAkhir})");
        $sheet->mergeCells('A1:N1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $headers = [
            'No', 'NIDN', 'Nama Dosen', 'Program Studi', 'SKS Diampu', 'Beban Wajib',
            'SKS Dibayar', 'Total Sesi', 'Pagi', 'Petang', 'Gabungan',
            'Honor SKS (Rp)', 'Hari Hadir', 'Transport (Rp)', 'Tunjangan Tambahan (Rp)', 'Total Diterima (Rp)',
        ];
        $sheet->fromArray([$headers], null, 'A3');
        $sheet->getStyle('A3:P3')->getFont()->setBold(true);

        $rowNum = 4;
        foreach ($rows as $idx => $item) {
            $sheet->fromArray([[
                $idx + 1,
                $item['nidn'] ?: '-',
                $item['nama_lengkap'],
                $item['program_studi'] ?: '-',
                $item['total_sks_diampu'],
                $item['beban_sks_wajib'],
                "=MAX(0, E{$rowNum}-F{$rowNum})",
                $item['total_pertemuan'],
                $item['pertemuan_pagi'],
                $item['pertemuan_petang'],
                $item['pertemuan_gabungan'],
                $item['total_honor_sks'],
                $item['jumlah_hari_mengajar'],
                $item['total_transport'],
                $item['tunjangan_tambahan'],
                "=L{$rowNum}+N{$rowNum}+O{$rowNum}",
            ]], null, "A{$rowNum}");
            $rowNum++;
        }

        if (count($rows) > 0) {
            $last = $rowNum - 1;
            $sheet->setCellValue("C{$rowNum}", 'TOTAL');
            $sheet->setCellValue("L{$rowNum}", "=SUM(L4:L{$last})");
            $sheet->setCellValue("N{$rowNum}", "=SUM(N4:N{$last})");
            $sheet->setCellValue("O{$rowNum}", "=SUM(O4:O{$last})");
            $sheet->setCellValue("P{$rowNum}", "=SUM(P4:P{$last})");
            $sheet->getStyle("A{$rowNum}:P{$rowNum}")->getFont()->setBold(true);
        }

        foreach (range('A', 'P') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'honor_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        return [
            'path' => $tmp,
            'filename' => "Rekap_Honorarium_Mengajar_{$tanggalAwal}_{$tanggalAkhir}.xlsx",
            'total_rows' => count($rows),
        ];
    }

    private function audit(string $action, string $table, int $id, ?array $old, ?array $new, int $actorId): void
    {
        try {
            AuditLogService::record(
                module: 'simpeg',
                action: $action,
                tableName: $table,
                recordId: $id,
                oldValues: $old,
                newValues: $new,
                actorId: $actorId
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log {$table}: " . $e->getMessage());
        }
    }
}
