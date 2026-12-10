<?php

namespace App\Services\IAM;

use App\Jobs\SyncPddiktiNilaiJob;
use App\Models\IamApiIntegration;
use App\Models\Siakad\Khs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MahasiswaRegistrasi;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\SkalaNilai;
use App\Models\Siakad\TahunAkademik;
use App\Services\AuditLogService;
use App\Services\IAM\Concerns\QueuesPddiktiSync;
use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\Siakad\NeoFeederService;
use App\Services\Siakad\SiakadAkademikService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi nilai historis dari Neo Feeder (GetDetailNilaiPerkuliahanKelas) ke siakad_nilai_mahasiswa.
 *
 * Nilai menempel pada siakad_krs_detail historis yang sudah ditarik sync KRS (mahasiswa x periode x mata kuliah); sync ini
 * tidak membuat KRS/detail. Feeder adalah sumber kebenaran nilai historis: baris sumber 'pddikti' diperbarui bila berubah,
 * nilai lokal (sumber 'lokal') tidak pernah ditimpa dan dilaporkan sebagai konflik. Penulisan memakai query builder sehingga
 * observer audit per baris tidak berjalan; satu audit ringkasan dicatat di akhir. KHS pasangan yang tersentuh dihitung ulang.
 */
class NilaiHistorisIntegrationSyncService implements QueuedPddiktiSyncService
{
    use QueuesPddiktiSync {
        queuePddikti as protected queueBase;
    }

    public const SOURCE_PDDIKTI = 'pddikti';
    public const SOURCE_LOCAL = 'lokal';

    private const ACTION = 'GetDetailNilaiPerkuliahanKelas';
    private const PDDIKTI_BATCH_SIZE = 500;
    private const MAX_PAGES_PER_PERIOD = 200;
    private const PROGRESS_PREFIX = 'siakad-nilai-pddikti-sync:';
    private const KRS_LOCK_KEY = 'siakad-krs-pddikti-sync:lock';
    private const MAX_DETAIL_ITEMS = 100;
    private const KHS_CHUNK = 100;
    private const ORDER = 'id_registrasi_mahasiswa,id_matkul,id_kelas_kuliah';
    private const REASON_STUDENT_UNMAPPED = 'Registrasi mahasiswa Feeder belum dipetakan ke siakad_mahasiswa_registrasi (jalankan sync mahasiswa).';
    private const REASON_COURSE_UNMAPPED = 'Mata kuliah Feeder belum dipetakan ke siakad_mata_kuliah.id_feeder.';
    private const REASON_NO_KRS = 'KRS historis belum ditarik untuk mahasiswa/periode/mata kuliah ini.';
    private const REASON_NOT_FINAL = 'Nilai belum final di Feeder.';
    private const REASON_INVALID = 'Nilai angka atau indeks tidak valid atau di luar rentang.';
    private const REASON_LOCAL = 'Nilai lokal sudah ada; tidak ditimpa.';
    private const REASON_TRASHED = 'Nilai lokal terhapus; tidak dihidupkan otomatis.';

    /** @var array<int|string, array<int, array{huruf: string, bobot: float}>> skala nilai per prodi (0 = standar) */
    private array $scaleCache = [];

    /** @var array<int, array<int, true>> mahasiswa_id => [tahun_akademik_id => true] pasangan KHS yang tersentuh */
    private array $touched = [];

    private bool $preview = false;

    public function __construct(private NeoFeederService $neoFeeder) {}

    public function progressPrefix(): string
    {
        return self::PROGRESS_PREFIX;
    }

    public function syncLabel(): string
    {
        return 'nilai historis';
    }

    protected function jobClass(): string
    {
        return SyncPddiktiNilaiJob::class;
    }

    /**
     * Antrean sync nilai: ditolak 409 bila sync KRS sedang berjalan (nilai bergantung pada detail KRS yang sedang ditulis).
     *
     * @param array{preview?: bool, id_periode?: string|null} $options
     */
    public function queuePddikti(IamApiIntegration $integration, ?int $requestedBy = null, array $options = []): array
    {
        $krsLock = Cache::lock(self::KRS_LOCK_KEY, 5);
        if (!$krsLock->get()) {
            throw new ApiIntegrationSyncException('Sinkronisasi KRS historis PDDIKTI sedang berjalan. Tunggu hingga selesai.', 409);
        }
        $krsLock->release();

        return $this->queueBase($integration, $requestedBy, [
            'preview' => (bool) ($options['preview'] ?? false),
            'id_periode' => isset($options['id_periode']) && $options['id_periode'] !== '' ? (string) $options['id_periode'] : null,
        ]);
    }

    /** Uji Koneksi: read-only, satu sampel, tidak menulis target. */
    public function testPddiktiConnection(string $action): array
    {
        if ($action !== self::ACTION) {
            throw new ApiIntegrationSyncException('Action tes koneksi nilai PDDIKTI tidak valid.');
        }

        try {
            $response = $this->neoFeeder->request($action, ['filter' => '', 'order' => self::ORDER, 'limit' => 1, 'offset' => 0]);
        } catch (\Throwable) {
            throw new ApiIntegrationSyncException('Koneksi Neo Feeder gagal. Periksa konfigurasi dan hak akses ' . self::ACTION . '.', 502);
        }
        if ((int) ($response['error_code'] ?? -1) !== 0) {
            throw new ApiIntegrationSyncException('Neo Feeder menolak permintaan ' . self::ACTION . '. Periksa hak akses akun Feeder.', 502);
        }
        $rows = $response['data'] ?? null;
        if (!is_array($rows)) {
            throw new ApiIntegrationSyncException('Respons ' . self::ACTION . ' dari Neo Feeder tidak valid.', 502);
        }

        return [
            'action' => $action,
            'data_count' => count($rows),
            'sample_fields' => isset($rows[0]) && is_array($rows[0]) ? array_keys($rows[0]) : [],
            'read_only' => true,
        ];
    }

    /**
     * Dijalankan worker queue. GetCount timeout pada Feeder kampus: progres indeterminate pada jumlah baris selama membaca,
     * lalu determinate pada fase perhitungan ulang KHS (jumlah pasangan diketahui).
     */
    public function processPddikti(IamApiIntegration $integration, ?string $progressId = null): array
    {
        if (!in_array('pddikti', $integration->supported_sources ?? [], true)) {
            throw new ApiIntegrationSyncException('Integrasi nilai tidak mendukung sumber PDDIKTI.');
        }

        $progress = $progressId !== null ? (array) Cache::get(self::PROGRESS_PREFIX . $progressId, []) : [];
        $options = (array) ($progress['options'] ?? []);
        $this->preview = (bool) ($options['preview'] ?? false);
        $onlyPeriod = isset($options['id_periode']) && $options['id_periode'] !== null ? (string) $options['id_periode'] : null;
        $requestedBy = isset($progress['requested_by']) ? (int) $progress['requested_by'] : null;

        $periods = TahunAkademik::query()->whereNotNull('id_feeder')
            ->when($onlyPeriod !== null, fn ($query) => $query->where('id_feeder', $onlyPeriod))
            ->orderBy('id_feeder')->get(['id', 'id_feeder', 'is_active'])
            ->filter(fn (TahunAkademik $period): bool => preg_match('/^[A-Za-z0-9_-]{1,20}$/', (string) $period->id_feeder) === 1)
            ->values();
        if ($periods->isEmpty()) {
            throw new ApiIntegrationSyncException($onlyPeriod !== null
                ? 'Periode yang diminta tidak ditemukan pada tahun akademik yang dipetakan ke ID Feeder.'
                : 'Belum ada tahun akademik yang dipetakan ke ID Feeder; jalankan sinkronisasi tahun akademik terlebih dahulu.', 422);
        }

        $this->scaleCache = [];
        $this->touched = [];
        $result = [
            'preview' => $this->preview,
            'source_total' => 0,
            'processed' => 0,
            'periods_total' => $periods->count(),
            'periods_done' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'collapsed' => 0,
            'angka_kosong' => 0,
            'synced' => 0,
            'skipped' => 0,
            'failed' => 0,
            'skala_berbeda' => 0,
            'would_create' => 0,
            'would_update' => 0,
            'khs_recalculated' => 0,
            'khs_terkunci' => 0,
            'pages' => 0,
            'expected_total' => null,
            'skipped_by_reason' => [],
            'skipped_items' => [],
            'conflicts' => [],
        ];
        $mode = $this->preview ? 'Pratinjau' : 'Sinkronisasi';
        $this->updatePddiktiProgress($progressId, [
            'status' => 'running', 'phase' => 'reading', 'progress' => null, 'processed' => 0, 'total' => null,
            'result' => $result, 'message' => "{$mode}: membaca nilai dari PDDIKTI per periode ({$periods->count()} periode); total baris belum diketahui.",
        ]);

        foreach ($periods as $position => $period) {
            $this->importPeriod($period, $position + 1, $periods->count(), $result, $progressId);
        }

        if (!$this->preview) {
            $this->recalculateKhs($result, $progressId);
        }
        $result['synced'] = $result['created'] + $result['updated'] + $result['unchanged'];

        if (!$this->preview) {
            $this->recordSummaryAudit($integration, $result, $onlyPeriod, $requestedBy);
        }

        return $result;
    }

    /** @var array<string, float> bobot tertinggi per kunci registrasi|mata kuliah pada periode berjalan, lintas batch. */
    private array $periodBest = [];

    private function importPeriod(TahunAkademik $period, int $position, int $periodTotal, array &$result, ?string $progressId): void
    {
        $offset = 0;
        $ended = false;
        $this->periodBest = [];
        for ($page = 0; $page < self::MAX_PAGES_PER_PERIOD; $page++) {
            $batch = $this->fetchBatch((string) $period->id_feeder, $offset);
            DB::transaction(function () use ($batch, $offset, $period, &$result): void {
                $this->persistBatch($batch, $offset, $period, $result);
            });

            $count = count($batch);
            $result['processed'] += $count;
            $result['source_total'] = $result['processed'];
            $result['synced'] = $result['created'] + $result['updated'] + $result['unchanged'];
            if ($count > 0) {
                $result['pages']++;
            }
            $this->updatePddiktiProgress($progressId, [
                'status' => 'running', 'phase' => 'saving', 'progress' => null, 'processed' => $result['processed'], 'total' => null,
                'result' => $result,
                'message' => "Periode {$period->id_feeder} ({$position} dari {$periodTotal}): {$result['processed']} baris nilai diproses.",
            ]);
            unset($batch);
            if ($count < self::PDDIKTI_BATCH_SIZE) {
                $ended = true;
                break;
            }
            $offset += self::PDDIKTI_BATCH_SIZE;
        }
        if (!$ended) {
            throw new ApiIntegrationSyncException("Data nilai periode {$period->id_feeder} mencapai batas " . self::MAX_PAGES_PER_PERIOD . ' batch tanpa penanda akhir; sinkronisasi tidak dinyatakan selesai.', 422);
        }
        $result['periods_done']++;
        $this->updatePddiktiProgress($progressId, [
            'status' => 'running', 'phase' => 'saving', 'progress' => null, 'processed' => $result['processed'], 'total' => null,
            'result' => $result,
            'message' => "Periode {$period->id_feeder} ({$position} dari {$periodTotal}) selesai: {$result['processed']} baris nilai diproses.",
        ]);
    }

    /** Satu batch dalam satu transaksi: validasi, ringkas duplikat kunci, petakan ke detail KRS, buat/perbarui nilai. */
    private function persistBatch(array $batch, int $offset, TahunAkademik $period, array &$result): void
    {
        // 1. Validasi dan ringkas baris dengan kunci sama (kelas teori/praktik): indeks tertinggi menang.
        $candidates = [];
        foreach ($batch as $index => $row) {
            $parsed = $this->parseRow($row, (string) $period->id_feeder);
            if (is_string($parsed)) {
                $this->skip($result, $offset + $index, $row, $parsed);
                continue;
            }
            $key = $parsed['reg'] . '|' . $parsed['matkul'];
            // Kunci yang sama pada batch sebelumnya (kelas teori/praktik terpotong batas halaman): bobot tertinggi menang.
            // Baris bobot lebih rendah yang sudah tersimpan di batch sebelumnya direkonsiliasi lewat jalur update di bawah
            // (nilai pddikti berubah -> diperbarui), jadi hasil akhir tetap bobot tertinggi tanpa menahan seluruh periode di memori.
            if (isset($this->periodBest[$key]) && $parsed['bobot'] <= $this->periodBest[$key] && !isset($candidates[$key])) {
                $result['collapsed']++;
                continue;
            }
            if (isset($candidates[$key])) {
                $result['collapsed']++;
                if ($parsed['bobot'] <= $candidates[$key]['bobot']) {
                    continue;
                }
            }
            $candidates[$key] = $parsed + ['index' => $offset + $index, 'row' => $row];
            $this->periodBest[$key] = max($this->periodBest[$key] ?? $parsed['bobot'], $parsed['bobot']);
        }
        if ($candidates === []) {
            return;
        }

        // 2. Pemetaan mahasiswa, mata kuliah, KRS, dan detail (whereIn per batch).
        $studentIdByReg = MahasiswaRegistrasi::studentIdsByRegistration(array_column($candidates, 'reg'));
        $studentRows = Mahasiswa::query()->whereIn('id', array_unique(array_values($studentIdByReg)))
            ->get(['id', 'program_studi_id'])->keyBy('id');
        // Prodi diambil dari registrasi yang bersangkutan (bukan prodi registrasi utama) agar sesuai mata kuliah pada registrasi itu.
        $registrationProdi = MahasiswaRegistrasi::query()->whereIn('id_registrasi_feeder', array_keys($studentIdByReg))
            ->pluck('program_studi_id', 'id_registrasi_feeder')->all();
        $students = collect();
        foreach ($studentIdByReg as $reg => $studentId) {
            if ($studentRows->has($studentId)) {
                $row = clone $studentRows->get($studentId);
                if (!empty($registrationProdi[$reg])) {
                    $row->program_studi_id = (int) $registrationProdi[$reg];
                }
                $students->put((string) $reg, $row);
            }
        }
        $courses = MataKuliah::query()->whereIn('id_feeder', array_unique(array_column($candidates, 'matkul')))
            ->pluck('id', 'id_feeder')->all();

        $krsRows = DB::table('siakad_krs')->where('tahun_akademik_id', $period->id)
            ->whereIn('mahasiswa_id', $students->pluck('id')->all())->orderBy('id')->get(['id', 'mahasiswa_id']);
        $krsByStudent = [];
        foreach ($krsRows as $krs) {
            $krsByStudent[$krs->mahasiswa_id][] = $krs->id;
        }
        $details = $krsRows->isEmpty() ? collect() : KrsDetail::query()->whereIn('krs_id', $krsRows->pluck('id')->all())
            ->whereNotNull('mata_kuliah_id')->orderBy('id')->get(['id', 'krs_id', 'mata_kuliah_id']);
        $detailByKey = [];
        foreach ($details as $detail) {
            $detailByKey[$detail->krs_id . '|' . $detail->mata_kuliah_id] ??= (int) $detail->id;
        }

        $targets = [];
        foreach ($candidates as $candidate) {
            $student = $students->get($candidate['reg']);
            if ($student === null) {
                $this->skip($result, $candidate['index'], $candidate['row'], self::REASON_STUDENT_UNMAPPED);
                continue;
            }
            $courseId = $courses[$candidate['matkul']] ?? null;
            if ($courseId === null) {
                $this->skip($result, $candidate['index'], $candidate['row'], self::REASON_COURSE_UNMAPPED);
                continue;
            }
            $detailId = null;
            foreach ($krsByStudent[$student->id] ?? [] as $krsId) {
                $detailId = $detailByKey[$krsId . '|' . $courseId] ?? null;
                if ($detailId !== null) {
                    break;
                }
            }
            if ($detailId === null) {
                $this->skip($result, $candidate['index'], $candidate['row'], self::REASON_NO_KRS);
                continue;
            }
            if ($candidate['angka_kosong']) {
                $result['angka_kosong']++;
            }
            $targets[$detailId] = $candidate + ['detail' => $detailId, 'student_id' => (int) $student->id, 'prodi_id' => $student->program_studi_id];
        }
        if ($targets === []) {
            return;
        }

        // 3. Bandingkan dengan nilai yang ada, lalu tulis (bulk, tanpa observer).
        $existing = DB::table('siakad_nilai_mahasiswa')->whereIn('krs_detail_id', array_keys($targets))
            ->orderBy('id')->get(['id', 'krs_detail_id', 'nilai_akhir', 'nilai_huruf', 'bobot_mutu', 'sumber', 'deleted_at'])
            ->groupBy('krs_detail_id');

        $insert = [];
        $now = now();
        foreach ($targets as $detailId => $target) {
            if ($this->isScaleDifferent($target['prodi_id'], $target['huruf'], $target['bobot'])) {
                $result['skala_berbeda']++;
            }
            $rows = $existing->get($detailId);
            $active = $rows?->first(fn ($row) => $row->deleted_at === null);
            if ($active === null && $rows !== null && $rows->isNotEmpty()) {
                $this->skip($result, $target['index'], $target['row'], self::REASON_TRASHED);
                continue;
            }
            if ($active === null) {
                if ($this->preview) {
                    $result['would_create']++;
                } else {
                    $insert[] = [
                        'krs_detail_id' => $detailId,
                        'nilai_harian' => 0, 'nilai_uts' => 0, 'nilai_uas' => 0, 'nilai_praktik' => 0,
                        'nilai_akhir' => $target['angka'], 'nilai_huruf' => $target['huruf'], 'bobot_mutu' => $target['bobot'],
                        'is_final' => true, 'sumber' => self::SOURCE_PDDIKTI, 'synced_at' => $now, 'diinput_oleh' => null,
                        'created_at' => $now, 'updated_at' => $now,
                    ];
                    $this->touch($target['student_id'], (int) $period->id);
                }
                $result['created'] += $this->preview ? 0 : 1;
                continue;
            }

            if ($active->sumber !== self::SOURCE_PDDIKTI) {
                $this->skip($result, $target['index'], $target['row'], self::REASON_LOCAL);
                if (count($result['conflicts']) < self::MAX_DETAIL_ITEMS) {
                    $result['conflicts'][] = [
                        'nilai_mahasiswa_id' => (int) $active->id,
                        'krs_detail_id' => $detailId,
                        'lokal' => ['nilai_huruf' => $active->nilai_huruf, 'bobot_mutu' => (float) $active->bobot_mutu],
                        'feeder' => ['nilai_huruf' => $target['huruf'], 'bobot_mutu' => $target['bobot']],
                    ];
                }
                continue;
            }

            $same = abs((float) $active->nilai_akhir - $target['angka']) < 0.005
                && $active->nilai_huruf === $target['huruf']
                && abs((float) $active->bobot_mutu - $target['bobot']) < 0.005;
            if ($same) {
                $result['unchanged']++;
                continue;
            }
            if ($this->preview) {
                $result['would_update']++;
                continue;
            }
            DB::table('siakad_nilai_mahasiswa')->where('id', $active->id)->update([
                'nilai_akhir' => $target['angka'], 'nilai_huruf' => $target['huruf'], 'bobot_mutu' => $target['bobot'],
                'is_final' => true, 'synced_at' => $now, 'updated_at' => $now,
            ]);
            $result['updated']++;
            $this->touch($target['student_id'], (int) $period->id);
        }

        foreach (array_chunk($insert, 200) as $chunk) {
            DB::table('siakad_nilai_mahasiswa')->insert($chunk);
        }
    }

    /**
     * @return array{reg: string, matkul: string, angka: float, huruf: string, bobot: float, angka_kosong: bool}|string alasan skip bila string
     */
    private function parseRow(mixed $row, string $periodId): array|string
    {
        if (!is_array($row)) {
            return 'Item nilai Neo Feeder bukan object data.';
        }
        foreach (['id_registrasi_mahasiswa', 'id_semester', 'id_matkul'] as $field) {
            if (!isset($row[$field]) || !is_string($row[$field]) || trim($row[$field]) === '') {
                return "Field {$field} wajib tersedia dari " . self::ACTION . '.';
            }
        }
        if (trim($row['id_semester']) !== $periodId) {
            return 'Periode baris nilai tidak sesuai dengan periode yang diminta.';
        }

        $huruf = mb_strtoupper(trim((string) ($row['nilai_huruf'] ?? '')));
        $indeks = $row['nilai_indeks'] ?? null;
        $angka = $row['nilai_angka'] ?? null;
        if ($huruf === '' || $huruf === 'T' || $indeks === null || trim((string) $indeks) === '') {
            return self::REASON_NOT_FINAL;
        }
        // Periode lama Feeder sering hanya punya huruf+indeks (nilai_angka NULL). Itu nilai sah: IPS/IPK memakai bobot_mutu.
        $angkaKosong = $angka === null || (is_string($angka) && trim($angka) === '');
        if (!is_numeric($indeks) || (!$angkaKosong && !is_numeric($angka)) || mb_strlen($huruf) > 2) {
            return self::REASON_INVALID;
        }
        $bobot = (float) $indeks;
        $angka = $angkaKosong ? 0.0 : (float) $angka;
        if ($bobot < 0 || $bobot > 4 || $angka < 0 || $angka > 100) {
            return self::REASON_INVALID;
        }

        return [
            'reg' => trim($row['id_registrasi_mahasiswa']),
            'matkul' => trim($row['id_matkul']),
            'angka' => round($angka, 2),
            'huruf' => $huruf,
            'bobot' => round($bobot, 2),
            'angka_kosong' => $angkaKosong,
        ];
    }

    /** Huruf/indeks Feeder tidak ada pada skala lokal prodi (atau standar). Hanya dilaporkan; nilai Feeder tetap dipakai. */
    private function isScaleDifferent(?int $prodiId, string $huruf, float $bobot): bool
    {
        $key = $prodiId ?? 0;
        if (!isset($this->scaleCache[$key])) {
            $this->scaleCache[$key] = SkalaNilai::aktifUntukProdi($prodiId)
                ->map(fn (SkalaNilai $scale): array => ['huruf' => mb_strtoupper((string) $scale->nilai_huruf), 'bobot' => (float) $scale->bobot_indeks])
                ->all();
        }
        foreach ($this->scaleCache[$key] as $scale) {
            if ($scale['huruf'] === $huruf && abs($scale['bobot'] - $bobot) < 0.005) {
                return false;
            }
        }

        return true;
    }

    private function touch(int $studentId, int $periodId): void
    {
        $this->touched[$studentId][$periodId] = true;
    }

    /**
     * Fase terpisah (progres determinate): hitung ulang KHS pasangan mahasiswa x periode yang tersentuh, per mahasiswa.
     * KHS terkunci tidak diubah service; dilaporkan sebagai khs_terkunci, bukan kegagalan.
     */
    private function recalculateKhs(array &$result, ?string $progressId): void
    {
        $total = 0;
        foreach ($this->touched as $periodIds) {
            $total += count($periodIds);
        }
        if ($total === 0) {
            return;
        }

        $service = app(SiakadAkademikService::class);
        $done = 0;
        $this->updatePddiktiProgress($progressId, [
            'status' => 'running', 'phase' => 'recalculating', 'progress' => 0, 'processed' => 0, 'total' => $total,
            'result' => $result, 'message' => "Menghitung ulang KHS ({$total} pasangan mahasiswa dan periode).",
        ]);

        foreach (array_chunk(array_keys($this->touched), self::KHS_CHUNK) as $studentIds) {
            $locked = Khs::query()->whereIn('mahasiswa_id', $studentIds)->where('is_locked', true)
                ->get(['mahasiswa_id', 'tahun_akademik_id'])
                ->mapWithKeys(fn (Khs $khs): array => [$khs->mahasiswa_id . '|' . $khs->tahun_akademik_id => true])->all();

            foreach ($studentIds as $studentId) {
                foreach (array_keys($this->touched[$studentId]) as $periodId) {
                    $done++;
                    if (isset($locked[$studentId . '|' . $periodId])) {
                        $result['khs_terkunci']++;
                        continue;
                    }
                    try {
                        $service->hitungKhsDanIpk($studentId, $periodId);
                        $result['khs_recalculated']++;
                    } catch (\Throwable) {
                        $result['failed']++;
                    }
                }
            }
            $this->updatePddiktiProgress($progressId, [
                'status' => 'running', 'phase' => 'recalculating', 'progress' => (int) floor($done / $total * 100),
                'processed' => $done, 'total' => $total, 'result' => $result,
                'message' => "Menghitung ulang KHS: {$done} dari {$total} pasangan.",
            ]);
        }
    }

    private function recordSummaryAudit(IamApiIntegration $integration, array $result, ?string $onlyPeriod, ?int $requestedBy): void
    {
        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: 'nilai_historis_pddikti_disinkronkan',
                tableName: 'siakad_nilai_mahasiswa',
                recordId: null,
                oldValues: null,
                newValues: [
                    'integration_id' => $integration->id,
                    'id_periode' => $onlyPeriod,
                    'processed' => $result['processed'],
                    'created' => $result['created'],
                    'updated' => $result['updated'],
                    'unchanged' => $result['unchanged'],
                    'skipped' => $result['skipped'],
                    'khs_recalculated' => $result['khs_recalculated'],
                    'khs_terkunci' => $result['khs_terkunci'],
                ],
                actorId: $requestedBy,
            );
        } catch (\Throwable) {
            // Audit tidak boleh membatalkan hasil impor.
        }
    }

    private function fetchBatch(string $periodId, int $offset): array
    {
        try {
            $response = $this->requestPddiktiWithRetry(self::ACTION, [
                'filter' => "id_semester='{$periodId}'",
                'order' => self::ORDER,
                'limit' => self::PDDIKTI_BATCH_SIZE,
                'offset' => $offset,
            ]);
        } catch (\Throwable $exception) {
            throw new ApiIntegrationSyncException('Gagal mengambil data nilai dari Neo Feeder PDDIKTI: ' . $exception->getMessage(), 502);
        }
        if ((int) ($response['error_code'] ?? -1) !== 0) {
            throw new ApiIntegrationSyncException('Neo Feeder PDDIKTI menolak permintaan ' . self::ACTION . '.', 502);
        }
        $batch = $response['data'] ?? [];
        if (!is_array($batch)) {
            throw new ApiIntegrationSyncException('Respons ' . self::ACTION . ' dari Neo Feeder tidak valid.', 502);
        }
        if ($batch !== [] && !array_is_list($batch)) {
            $batch = [$batch];
        }
        if (count($batch) > self::PDDIKTI_BATCH_SIZE) {
            throw new ApiIntegrationSyncException(self::ACTION . ' mengembalikan lebih dari ' . self::PDDIKTI_BATCH_SIZE . ' record dalam satu batch.', 502);
        }

        return $batch;
    }

    private function skip(array &$result, int $index, mixed $row, string $reason): void
    {
        $result['skipped']++;
        $result['skipped_by_reason'][$reason] = ($result['skipped_by_reason'][$reason] ?? 0) + 1;
        if (count($result['skipped_items']) < self::MAX_DETAIL_ITEMS) {
            $result['skipped_items'][] = [
                'source_id' => is_array($row) ? ($row['id_registrasi_mahasiswa'] ?? null) : null,
                'item_ref' => is_array($row) ? ($row['kode_mata_kuliah'] ?? null) : null,
                'row' => $index + 1,
                'reason' => $reason,
            ];
        }
    }
}
