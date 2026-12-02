<?php

namespace App\Services\Siakad;

use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Khs;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\NilaiMahasiswa;
use App\Services\AuditLogService;
use App\Services\Siakad\Concerns\FetchesLegacySiakadApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi data perkuliahan dari API SIAKAD Legacy / Migrator
 * (Kelas Kuliah + Jadwal + Dosen Pengampu, KRS, Nilai, dan KHS).
 */
class SiakadLegacyPerkuliahanSyncService
{
    use FetchesLegacySiakadApi;

    public const AUDIT_MODULE = 'SIAKAD';
    private const VALID_HARI = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
    // Enum Neo Feeder id_jenis_evaluasi (1=Evaluasi Akademik, 2=Partisipatif, 3=Proyek, 4=Kognitif); belum ada tabel master lokal.
    private const VALID_JENIS_EVALUASI_IDS = [1, 2, 3, 4];
    private const STATUS_KELAS_AKTIF = 'aktif';
    private const STATUS_KELAS_SELESAI = 'selesai';
    private const TIPE_SESI_DEFAULT = 'gabungan';
    private const KRS_STATUS_DISETUJUI = 'disetujui';
    private const KRS_STATUS_DIKUNCI = 'dikunci';
    private const KRS_DETAIL_STATUS_AKTIF = 'aktif';
    private const NILAI_TUNDA_HURUF = 'T';
    private const PERAN_UTAMA = 'pengampu_utama';
    private const PERAN_CO = 'co_pengampu';
    private const SYNC_STATUS_SYNCED = 'synced';
    private const DEFAULT_KAPASITAS_KELAS = 40;
    private const DEFAULT_RENCANA_PERTEMUAN = 16;

    public function __construct(private SiakadAkademikService $akademikService) {}

    private function isPreview(array $options): bool
    {
        return filter_var($options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function syncKelas(array $options = []): array
    {
        $preview = $this->isPreview($options);
        $summary = $this->initSummary((string) ($options['url'] ?? ''), $preview);

        $pageInfo = $this->fetchPaginatedFromLegacyApi($options, 'kelas siakad legacy', function (array $items) use (&$summary, $preview): void {
            $pageDelta = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'skip_reasons' => [], 'skipped_items' => []];
            DB::transaction(function () use ($items, &$pageDelta, $preview): void {
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        $this->recordSkip($pageDelta, 'invalid_row', 'Item kelas bukan object.');
                        continue;
                    }
                    $this->runIsolatedRow($pageDelta, function () use ($item, &$pageDelta, $preview): void {
                        $this->persistKelasItem($item, $pageDelta, $preview);
                    }, $item['source_id'] ?? null);
                }
            });
            $this->mergePageDelta($summary, $pageDelta);
        });

        $summary['fetched'] = $pageInfo['fetched'];
        $summary['pages'] = $pageInfo['pages'];

        return $summary;
    }

    public function syncKrs(array $options = []): array
    {
        $preview = $this->isPreview($options);
        $summary = $this->initSummary((string) ($options['url'] ?? ''), $preview);

        $pageInfo = $this->fetchPaginatedFromLegacyApi($options, 'krs siakad legacy', function (array $items) use (&$summary, $preview): void {
            $pageDelta = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'skip_reasons' => [], 'skipped_items' => []];
            DB::transaction(function () use ($items, &$pageDelta, $preview): void {
                $touchedKrsIds = [];
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        $this->recordSkip($pageDelta, 'invalid_row', 'Item KRS bukan object.');
                        continue;
                    }
                    $this->runIsolatedRow($pageDelta, function () use ($item, &$pageDelta, &$touchedKrsIds, $preview): void {
                        $this->persistKrsItem($item, $pageDelta, $touchedKrsIds, $preview);
                    }, $item['id_nilai'] ?? null);
                }
                if (!$preview) {
                    foreach (array_keys($touchedKrsIds) as $krsId) {
                        $this->recalculateTotalSksKrs((int) $krsId);
                    }
                }
            });
            $this->mergePageDelta($summary, $pageDelta);
        });

        $summary['fetched'] = $pageInfo['fetched'];
        $summary['pages'] = $pageInfo['pages'];

        return $summary;
    }

    public function syncNilai(array $options = []): array
    {
        $preview = $this->isPreview($options);
        $summary = $this->initSummary((string) ($options['url'] ?? ''), $preview);
        $touchedKhsPairs = [];

        $pageInfo = $this->fetchPaginatedFromLegacyApi($options, 'nilai siakad legacy', function (array $items) use (&$summary, &$touchedKhsPairs, $preview): void {
            $pageDelta = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'skip_reasons' => [], 'skipped_items' => []];
            DB::transaction(function () use ($items, &$pageDelta, &$touchedKhsPairs, $preview): void {
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        $this->recordSkip($pageDelta, 'invalid_row', 'Item nilai bukan object.');
                        continue;
                    }
                    $this->runIsolatedRow($pageDelta, function () use ($item, &$pageDelta, &$touchedKhsPairs, $preview): void {
                        $this->persistNilaiItem($item, $pageDelta, $touchedKhsPairs, $preview);
                    }, $item['id_nilai'] ?? null);
                }
            });
            $this->mergePageDelta($summary, $pageDelta);
        });

        $summary['khs_recalculated'] = 0;
        if (!$preview) {
            foreach ($touchedKhsPairs as $pair) {
                try {
                    DB::transaction(function () use ($pair): void {
                        $existingKhs = Khs::query()
                            ->where('mahasiswa_id', $pair['mahasiswa_id'])
                            ->where('tahun_akademik_id', $pair['tahun_akademik_id'])
                            ->lockForUpdate()
                            ->first();
                        $oldValues = $existingKhs?->getOriginal();
                        $recalculatedKhs = $this->akademikService->hitungKhsDanIpk($pair['mahasiswa_id'], $pair['tahun_akademik_id']);

                        if ($oldValues === null) {
                            $this->recordModelAudit('create', $recalculatedKhs, [], $recalculatedKhs->getAttributes());
                            return;
                        }

                        $changes = $recalculatedKhs->getChanges();
                        if ($changes !== []) {
                            $this->recordModelAudit('recalculate_khs', $recalculatedKhs, $oldValues, $changes);
                        }
                    });
                    $summary['khs_recalculated']++;
                } catch (\Throwable $e) {
                    $summary['failed']++;
                    $summary['skip_reasons']['khs_recalc_failed'] = ($summary['skip_reasons']['khs_recalc_failed'] ?? 0) + 1;
                    Log::warning('Rekalkulasi KHS gagal setelah nilai tersimpan', [
                        'mahasiswa_id' => $pair['mahasiswa_id'],
                        'tahun_akademik_id' => $pair['tahun_akademik_id'],
                        'error_class' => $e::class,
                    ]);
                }
            }
        }

        $summary['fetched'] = $pageInfo['fetched'];
        $summary['pages'] = $pageInfo['pages'];

        return $summary;
    }

    public function syncKhs(array $options = []): array
    {
        $preview = $this->isPreview($options);
        $summary = $this->initSummary((string) ($options['url'] ?? ''), $preview);

        $pageInfo = $this->fetchPaginatedFromLegacyApi($options, 'khs siakad legacy', function (array $items) use (&$summary, $preview): void {
            $pageDelta = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'skip_reasons' => [], 'skipped_items' => []];
            DB::transaction(function () use ($items, &$pageDelta, $preview): void {
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        $this->recordSkip($pageDelta, 'invalid_row', 'Item KHS bukan object.');
                        continue;
                    }
                    $this->runIsolatedRow($pageDelta, function () use ($item, &$pageDelta, $preview): void {
                        $this->persistKhsItem($item, $pageDelta, $preview);
                    }, $item['id_aktifitas'] ?? null);
                }
            });
            $this->mergePageDelta($summary, $pageDelta);
        });

        $summary['fetched'] = $pageInfo['fetched'];
        $summary['pages'] = $pageInfo['pages'];

        return $summary;
    }

    private function runIsolatedRow(array &$delta, callable $callback, mixed $ref): void
    {
        try {
            DB::transaction(function () use ($callback): void {
                $callback();
            });
        } catch (\Throwable $e) {
            $delta['failed']++;
            $delta['skip_reasons']['persist_error'] = ($delta['skip_reasons']['persist_error'] ?? 0) + 1;
            Log::warning('Gagal menyimpan baris sync SIAKAD Legacy', [
                'source_ref' => $ref !== null ? (string) $ref : null,
                'error_class' => $e::class,
                'error_code' => $e->getCode(),
            ]);
            if (count($delta['skipped_items']) < 100) {
                $delta['skipped_items'][] = [
                    'source_id' => $ref !== null ? (string) $ref : null,
                    'item_ref' => $ref !== null ? (string) $ref : null,
                    'reason' => 'Gagal menyimpan baris karena konflik integritas atau referensi.',
                ];
            }
        }
    }

    private function mergePageDelta(array &$summary, array $delta): void
    {
        $summary['created'] += $delta['created'];
        $summary['updated'] += $delta['updated'];
        $summary['skipped'] += $delta['skipped'];
        $summary['failed'] += $delta['failed'];
        foreach ($delta['skip_reasons'] as $key => $cnt) {
            $summary['skip_reasons'][$key] = ($summary['skip_reasons'][$key] ?? 0) + $cnt;
        }
        foreach ($delta['skipped_items'] as $item) {
            if (count($summary['skipped_items']) >= 100) {
                break;
            }
            $summary['skipped_items'][] = $item;
        }
    }

    private function persistKelasItem(array $item, array &$summary, bool $preview): void
    {
        $sourceId = $this->cleanString($item['source_id'] ?? $item['id_kelas_kuliah'] ?? null);
        if ($sourceId === null) {
            $this->recordSkip($summary, 'missing_source_id', 'ID kelas kuliah sumber kosong.');
            return;
        }

        $prodiId = $this->resolveProdiId($item['prodi_id_feeder'] ?? null, $item['kode_prodi'] ?? null);
        $ta = $this->resolveTahunAkademik($item['id_semester'] ?? null);
        $mk = $this->resolveMataKuliah(
            $item['mata_kuliah_id_feeder'] ?? null,
            $item['mata_kuliah_source_id'] ?? null,
            $item['kode_mk'] ?? null,
            $prodiId
        );

        if ($prodiId === null) {
            $this->recordSkip($summary, 'missing_prodi', 'Program studi tidak ditemukan di RAG.', $sourceId);
            return;
        }
        if ($ta === null) {
            $this->recordSkip($summary, 'missing_tahun_akademik', 'Tahun akademik/semester belum terdaftar.', $sourceId);
            return;
        }
        if ($mk === null) {
            $this->recordSkip($summary, 'missing_mata_kuliah', 'Mata kuliah belum dipetakan di RAG.', $sourceId);
            return;
        }

        $idFeeder = $this->cleanString($item['id_feeder'] ?? null);
        $namaKelas = $this->cleanString($item['nama_kelas'] ?? null);
        if ($namaKelas === null) {
            $this->recordSkip($summary, 'missing_nama_kelas', 'Nama kelas sumber kosong.', $sourceId);
            return;
        }
        $kodeFromSource = $this->cleanString($item['kode_kelas'] ?? null);
        $baseKode = $kodeFromSource !== null
            ? substr($kodeFromSource, 0, 20)
            : 'K-' . substr(sha1($sourceId), 0, 12);
        $jadwal = is_array($item['jadwal'] ?? null) ? $item['jadwal'] : [];
        $hari = $this->normalizeHari($jadwal['hari'] ?? null);
        $jamMulai = $this->cleanString($jadwal['jam_mulai'] ?? null);
        $jamSelesai = $this->cleanString($jadwal['jam_selesai'] ?? null);
        $ruanganId = $this->resolveRuanganId(
            isset($jadwal['ruangan_id']) && (int) $jadwal['ruangan_id'] > 0 ? (int) $jadwal['ruangan_id'] : null,
            $jadwal['ruangan_kode'] ?? $jadwal['kode_ruang'] ?? null
        );
        $statusKelas = $ta->is_active ? self::STATUS_KELAS_AKTIF : self::STATUS_KELAS_SELESAI;

        $kelas = Kelas::withTrashed()->where('source_id', $sourceId)->first();
        if (!$kelas && $idFeeder !== null) {
            $kelas = Kelas::withTrashed()->where('id_feeder', $idFeeder)->first();
        }

        $kodeKelas = $baseKode;
        if (!$kelas) {
            $collision = Kelas::withTrashed()
                ->where('mata_kuliah_id', $mk->id)
                ->where('tahun_akademik_id', $ta->id)
                ->where('kode_kelas', $kodeKelas)
                ->first();
            if ($collision) {
                if ($collision->source_id === null || $collision->source_id === $sourceId) {
                    $kelas = $collision;
                } else {
                    $suffix = '-' . substr(sha1($sourceId), 0, 4);
                    $kodeKelas = substr($baseKode, 0, 20 - strlen($suffix)) . $suffix;
                }
            }
        }

        $targetSourceId = $kelas?->source_id ?? $sourceId;
        $updatePayload = [
            'program_studi_id' => $prodiId,
            'ruangan_id' => $ruanganId ?? $kelas?->ruangan_id,
            'nama_kelas' => substr($namaKelas, 0, 255),
            'hari' => $hari ?? $kelas?->hari,
            'jam_mulai' => $jamMulai ?? $kelas?->jam_mulai,
            'jam_selesai' => $jamSelesai ?? $kelas?->jam_selesai,
            'status' => $statusKelas,
            'id_feeder' => $kelas?->id_feeder ?? $idFeeder,
        ];

        if ($preview) {
            if (!$kelas) {
                $summary['created']++;
                return;
            }
            $probe = clone $kelas;
            $probe->fill($updatePayload);
            if ($kelas->source_id === null && $targetSourceId !== null) {
                $probe->source_id = $targetSourceId;
            }
            if (!$probe->isDirty() && !$kelas->trashed()) {
                $this->recordSkip($summary, 'unchanged', 'Data kelas sudah sama dengan sumber.', $sourceId);
            } else {
                $summary['updated']++;
            }
            return;
        }

        $defaultCap = (int) config('siakad.default_kapasitas_kelas', self::DEFAULT_KAPASITAS_KELAS);

        if ($kelas) {
            $wasRestored = false;
            if ($kelas->trashed()) {
                $restoreOld = $kelas->getOriginal();
                $kelas->restore();
                $restoreChanges = $kelas->getChanges();
                if ($restoreChanges !== []) {
                    $this->recordModelAudit('restore', $kelas, $restoreOld, $restoreChanges);
                }
                $wasRestored = true;
            }
            $oldValues = $kelas->getOriginal();
            $kelas->fill($updatePayload);
            if ($kelas->source_id === null && $targetSourceId !== null) {
                $kelas->forceFill(['source_id' => $targetSourceId]);
            }
            if (!$kelas->isDirty() && !$wasRestored) {
                $this->recordSkip($summary, 'unchanged', 'Data kelas sudah sama dengan sumber.', $sourceId);
            } else {
                $kelas->save();
                $changes = $kelas->getChanges();
                if ($changes !== []) {
                    $this->recordModelAudit('update', $kelas, $oldValues, $changes);
                }
                $summary['updated']++;
            }
        } else {
            $kelas = new Kelas([
                'mata_kuliah_id' => $mk->id,
                'tahun_akademik_id' => $ta->id,
                'program_studi_id' => $prodiId,
                'ruangan_id' => $ruanganId,
                'kode_kelas' => $kodeKelas,
                'nama_kelas' => substr($namaKelas, 0, 255),
                'kapasitas' => $defaultCap,
                'kuota_krs' => $defaultCap,
                'hari' => $hari,
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'status' => $statusKelas,
                'is_gabungan' => false,
                'tipe_sesi' => self::TIPE_SESI_DEFAULT,
                'id_feeder' => $idFeeder,
            ]);
            $kelas->forceFill(['source_id' => $sourceId])->save();
            $this->recordModelAudit('create', $kelas, [], $kelas->getAttributes());
            $summary['created']++;
        }

        $tahunAngkatan = isset($item['tahun_angkatan']) && (int) $item['tahun_angkatan'] > 0
            ? (int) $item['tahun_angkatan']
            : null;
        $masterKelasIdParam = isset($item['master_kelas_id']) && (int) $item['master_kelas_id'] > 0
            ? (int) $item['master_kelas_id']
            : (isset($item['rombel_id']) && (int) $item['rombel_id'] > 0 ? (int) $item['rombel_id'] : null);
        $rombelId = $this->findMasterKelasId($prodiId, $masterKelasIdParam, $namaKelas, $tahunAngkatan);
        if ($rombelId !== null && !$kelas->rombels()->where('master_kelas_id', $rombelId)->exists()) {
            $kelas->rombels()->syncWithoutDetaching([$rombelId]);
            $this->recordModelAudit('attach_rombel', $kelas, [], ['master_kelas_id' => $rombelId]);
        }

        $dosenList = is_array($item['dosen_pengajar'] ?? null) ? $item['dosen_pengajar'] : [];
        foreach ($dosenList as $idx => $d) {
            if (!is_array($d)) {
                continue;
            }
            $dosenId = $this->resolveDosenId($d);
            if ($dosenId === null) {
                $this->recordSkip($summary, 'missing_dosen', 'Dosen pengajar tidak terpetakan berdasarkan feeder/source_id/NIDN.', $sourceId);
                continue;
            }
            $peran = $idx === 0 ? self::PERAN_UTAMA : self::PERAN_CO;
            $ajarFeeder = $this->cleanString($d['id_ajar_feeder'] ?? null);
            if ($ajarFeeder !== null && DosenPengampu::query()->where('id_feeder', $ajarFeeder)->where('kelas_id', '!=', $kelas->id)->exists()) {
                $ajarFeeder = null;
            }

            $existingPengampu = DosenPengampu::query()
                ->where('kelas_id', $kelas->id)
                ->where('dosen_id', $dosenId)
                ->first();

            $sksSubstansi = array_key_exists('sks_substansi_total', $d) && $d['sks_substansi_total'] !== null && $d['sks_substansi_total'] !== ''
                ? (float) $d['sks_substansi_total']
                : ($existingPengampu?->sks_substansi_total !== null
                    ? (float) $existingPengampu->sks_substansi_total
                    : ($mk->total_sks !== null ? (float) $mk->total_sks : null));
            if ($sksSubstansi === null) {
                $this->recordSkip($summary, 'missing_sks_mata_kuliah', 'SKS mata kuliah/pengampu belum tersedia.', $sourceId);
                continue;
            }

            $rencanaPertemuan = array_key_exists('rencana_minggu_pertemuan', $d) && $d['rencana_minggu_pertemuan'] !== null && $d['rencana_minggu_pertemuan'] !== ''
                ? max(1, (int) $d['rencana_minggu_pertemuan'])
                : ($existingPengampu?->rencana_minggu_pertemuan ?? self::DEFAULT_RENCANA_PERTEMUAN);

            $realisasiPertemuan = array_key_exists('realisasi_minggu_pertemuan', $d) && $d['realisasi_minggu_pertemuan'] !== null && $d['realisasi_minggu_pertemuan'] !== ''
                ? max(0, (int) $d['realisasi_minggu_pertemuan'])
                : ($existingPengampu?->realisasi_minggu_pertemuan ?? 0);

            $pengampuData = [
                'peran' => $peran,
                'sks_substansi_total' => $sksSubstansi,
                'rencana_minggu_pertemuan' => $rencanaPertemuan,
                'realisasi_minggu_pertemuan' => $realisasiPertemuan,
                'id_feeder' => $ajarFeeder ?? $existingPengampu?->id_feeder,
                'sync_status' => self::SYNC_STATUS_SYNCED,
            ];
            if (isset($d['jenis_evaluasi_id']) && $d['jenis_evaluasi_id'] !== '') {
                $evalId = (int) $d['jenis_evaluasi_id'];
                if (in_array($evalId, self::VALID_JENIS_EVALUASI_IDS, true)) {
                    $pengampuData['jenis_evaluasi_id'] = $evalId;
                } elseif ($existingPengampu !== null) {
                    $pengampuData['jenis_evaluasi_id'] = $existingPengampu->jenis_evaluasi_id;
                }
            }

            if ($existingPengampu) {
                $oldPengampu = $existingPengampu->getOriginal();
                $existingPengampu->fill($pengampuData);
                if ($existingPengampu->isDirty()) {
                    $existingPengampu->last_synced_at = now();
                    $existingPengampu->save();
                    $this->recordModelAudit('update', $existingPengampu, $oldPengampu, $existingPengampu->getChanges());
                }
            } else {
                $pengampu = DosenPengampu::create(array_merge([
                    'kelas_id' => $kelas->id,
                    'dosen_id' => $dosenId,
                    'last_synced_at' => now(),
                ], $pengampuData));
                $this->recordModelAudit('create', $pengampu, [], $pengampu->getAttributes());
            }
        }
    }

    private function persistKrsItem(array $item, array &$summary, array &$touchedKrsIds, bool $preview): void
    {
        $res = $this->upsertKrsAndDetail($item, $summary, $preview);
        if ($res === null) {
            return;
        }
        if ($preview) {
            if ($res['action'] === 'skipped') {
                $this->recordSkip($summary, 'unchanged', 'Data KRS sudah sama dengan sumber.', $item['id_nilai'] ?? $item['nim'] ?? null);
            } else {
                $summary[$res['action']]++;
            }
            return;
        }
        $touchedKrsIds[$res['krs']->id] = true;
        if ($res['changed']) {
            $summary[$res['action']]++;
        } else {
            $this->recordSkip($summary, 'unchanged', 'Data KRS sudah sama dengan sumber.', $item['id_nilai'] ?? $item['nim'] ?? null);
        }
    }

    private function persistNilaiItem(array $item, array &$summary, array &$touchedKhsPairs, bool $preview): void
    {
        $huruf = strtoupper((string) ($this->cleanString($item['nilai_huruf'] ?? null) ?? ''));
        if ($huruf === '' || $huruf === self::NILAI_TUNDA_HURUF || strlen($huruf) > 2) {
            $this->recordSkip($summary, 'not_final', 'Nilai huruf kosong/T belum final.', $item['id_nilai'] ?? null);
            return;
        }

        $res = $this->upsertKrsAndDetail($item, $summary, $preview);
        if ($res === null) {
            return;
        }

        $gradePayload = [
            'nilai_huruf' => $huruf,
            'is_final' => true,
            'sumber' => NilaiMahasiswa::SUMBER_LEGACY,
        ];
        foreach (['nilai_harian', 'nilai_uts', 'nilai_uas', 'nilai_akhir', 'bobot_mutu'] as $field) {
            if (array_key_exists($field, $item) && $item[$field] !== null && $item[$field] !== '') {
                $gradePayload[$field] = (float) $item[$field];
            }
        }

        if ($preview) {
            $detailId = $res['detail']?->id;
            $existing = $detailId ? NilaiMahasiswa::withTrashed()->where('krs_detail_id', $detailId)->first() : null;
            if (!$existing) {
                $summary['created']++;
                return;
            }
            if ($existing->trashed() || ($existing->sumber ?? NilaiMahasiswa::SUMBER_LOKAL) === NilaiMahasiswa::SUMBER_LOKAL) {
                $this->recordSkip($summary, 'local_grade_preserved', 'Nilai lokal dipertahankan.', $item['id_nilai'] ?? null);
                return;
            }
            $probe = clone $existing;
            $probe->fill($gradePayload);
            if (!$probe->isDirty()) {
                $this->recordSkip($summary, 'unchanged', 'Nilai sudah sama dengan sumber.', $item['id_nilai'] ?? null);
            } else {
                $summary['updated']++;
            }
            return;
        }

        $detail = $res['detail'];
        $existing = NilaiMahasiswa::withTrashed()->where('krs_detail_id', $detail->id)->first();
        if ($existing) {
            if ($existing->trashed()) {
                $this->recordSkip($summary, 'trashed', 'Nilai terhapus secara manual di lokal.', $item['id_nilai'] ?? null);
                return;
            }
            if (($existing->sumber ?? NilaiMahasiswa::SUMBER_LOKAL) === NilaiMahasiswa::SUMBER_LOKAL) {
                $this->recordSkip($summary, 'local_grade_preserved', 'Nilai lokal dipertahankan.', $item['id_nilai'] ?? null);
                return;
            }

            $oldValues = $existing->getOriginal();
            $existing->fill($gradePayload);
            if (!$existing->isDirty()) {
                $this->recordSkip($summary, 'unchanged', 'Nilai sudah sama dengan sumber.', $item['id_nilai'] ?? null);
                return;
            }
            $existing->synced_at = now();
            $existing->save();
            $this->recordModelAudit('update', $existing, $oldValues, $existing->getChanges());
            $summary['updated']++;
        } else {
            $gradeCreateDefaults = [
                'nilai_harian' => 0,
                'nilai_uts' => 0,
                'nilai_uas' => 0,
                'nilai_akhir' => 0,
                'bobot_mutu' => 0,
            ];
            $createdNilai = NilaiMahasiswa::create(array_merge(
                $gradeCreateDefaults,
                [
                    'krs_detail_id' => $detail->id,
                    'nilai_praktik' => 0,
                    'synced_at' => now(),
                ],
                $gradePayload
            ));
            $this->recordModelAudit('create', $createdNilai, [], $createdNilai->getAttributes());
            $summary['created']++;
        }

        $pairKey = $res['krs']->mahasiswa_id . ':' . $res['krs']->tahun_akademik_id;
        $touchedKhsPairs[$pairKey] = [
            'mahasiswa_id' => $res['krs']->mahasiswa_id,
            'tahun_akademik_id' => $res['krs']->tahun_akademik_id,
        ];
    }

    private function persistKhsItem(array $item, array &$summary, bool $preview): void
    {
        $mhsId = $this->resolveMahasiswaId($item['nim'] ?? null, $item['id_registrasi_mahasiswa'] ?? null);
        $ta = $this->resolveTahunAkademik($item['id_semester'] ?? null);

        if ($mhsId === null) {
            $this->recordSkip($summary, 'missing_mahasiswa', 'Mahasiswa tidak ditemukan.', $item['nim'] ?? $item['id_aktifitas'] ?? null);
            return;
        }
        if ($ta === null) {
            $this->recordSkip($summary, 'missing_tahun_akademik', 'Tahun akademik tidak ditemukan.', $item['id_semester'] ?? null);
            return;
        }

        $khs = Khs::withTrashed()
            ->where('mahasiswa_id', $mhsId)
            ->where('tahun_akademik_id', $ta->id)
            ->first();

        if ($khs && $khs->is_locked) {
            $this->recordSkip($summary, 'khs_locked', 'KHS sudah dikunci BAAK.', $item['id_aktifitas'] ?? null);
            return;
        }

        $payload = [];
        foreach (['ips', 'ipk'] as $field) {
            if (array_key_exists($field, $item) && $item[$field] !== null && $item[$field] !== '') {
                $payload[$field] = round((float) $item[$field], 2);
            }
        }
        foreach (['total_sks_semester', 'sks_kumulatif'] as $field) {
            if (array_key_exists($field, $item) && $item[$field] !== null && $item[$field] !== '') {
                $payload[$field] = (int) $item[$field];
            }
        }
        if ($payload === []) {
            $this->recordSkip($summary, 'empty_payload', 'Payload KHS tidak memuat field angka yang valid.', $item['id_aktifitas'] ?? null);
            return;
        }

        if ($preview) {
            if (!$khs) {
                $summary['created']++;
                return;
            }
            $probe = clone $khs;
            $probe->fill($payload);
            if (!$probe->isDirty() && !$khs->trashed()) {
                $this->recordSkip($summary, 'unchanged', 'Rekap KHS sudah sama dengan sumber.', $item['id_aktifitas'] ?? null);
            } else {
                $summary['updated']++;
            }
            return;
        }

        if ($khs) {
            $wasRestored = false;
            if ($khs->trashed()) {
                $restoreOld = $khs->getOriginal();
                $khs->restore();
                $restoreChanges = $khs->getChanges();
                if ($restoreChanges !== []) {
                    $this->recordModelAudit('restore', $khs, $restoreOld, $restoreChanges);
                }
                $wasRestored = true;
            }
            $oldValues = $khs->getOriginal();
            $khs->fill($payload);
            if (!$khs->isDirty() && !$wasRestored) {
                $this->recordSkip($summary, 'unchanged', 'Rekap KHS sudah sama dengan sumber.', $item['id_aktifitas'] ?? null);
            } else {
                $khs->save();
                $changes = $khs->getChanges();
                if ($changes !== []) {
                    $this->recordModelAudit('update', $khs, $oldValues, $changes);
                }
                $summary['updated']++;
            }
        } else {
            $khsCreateDefaults = [
                'ips' => 0,
                'total_sks_semester' => 0,
                'sks_kumulatif' => 0,
                'ipk' => 0,
            ];
            $createdKhs = Khs::create(array_merge(
                $khsCreateDefaults,
                [
                    'mahasiswa_id' => $mhsId,
                    'tahun_akademik_id' => $ta->id,
                    'is_locked' => !$ta->is_active,
                ],
                $payload
            ));
            $this->recordModelAudit('create', $createdKhs, [], $createdKhs->getAttributes());
            $summary['created']++;
        }
    }

    /**
     * @return array{krs: ?Krs, detail: ?KrsDetail, changed: bool, action: string}|null
     */
    private function upsertKrsAndDetail(array $item, array &$summary, bool $preview): ?array
    {
        $ref = $item['id_nilai'] ?? $item['nim'] ?? null;
        $mhsId = $this->resolveMahasiswaId($item['nim'] ?? null, $item['id_registrasi_mahasiswa'] ?? null);
        if ($mhsId === null) {
            $this->recordSkip($summary, 'missing_mahasiswa', 'Mahasiswa tidak ditemukan di siakad_mahasiswa.', $ref);
            return null;
        }
        $ta = $this->resolveTahunAkademik($item['id_semester'] ?? null);
        if ($ta === null) {
            $this->recordSkip($summary, 'missing_tahun_akademik', 'Tahun akademik/semester belum terdaftar.', $ref);
            return null;
        }
        $kelasId = $this->resolveKelasId($item['kelas_source_id'] ?? null, $item['kelas_id_feeder'] ?? null);
        $prodiId = $this->resolveProdiId($item['prodi_id_feeder'] ?? null, $item['kode_prodi'] ?? null);
        $hasMkIdentifier = $this->cleanString($item['mata_kuliah_id_feeder'] ?? null) !== null
            || $this->cleanString($item['mata_kuliah_source_id'] ?? null) !== null;

        if ($prodiId === null && $kelasId !== null) {
            $kelasRef = Kelas::with('mataKuliah.kurikulum')->find($kelasId);
            $prodiId = $kelasRef?->program_studi_id ?? $kelasRef?->mataKuliah?->kurikulum?->program_studi_id;
        }
        if ($prodiId === null && !$hasMkIdentifier) {
            $this->recordSkip($summary, 'missing_prodi', 'Prodi kelas tidak dapat dipetakan; pemetaan mata kuliah tidak boleh ditebak.', $ref);
            return null;
        }

        $mk = $this->resolveMataKuliah(
            $item['mata_kuliah_id_feeder'] ?? null,
            $item['mata_kuliah_source_id'] ?? null,
            $item['kode_mk'] ?? null,
            $prodiId
        );
        if ($mk === null) {
            $this->recordSkip($summary, 'missing_mata_kuliah', 'Mata kuliah tidak ditemukan di siakad_mata_kuliah.', $ref);
            return null;
        }
        $tahunAngkatan = isset($item['tahun_angkatan']) && (int) $item['tahun_angkatan'] > 0
            ? (int) $item['tahun_angkatan']
            : null;
        $masterKelasIdParam = isset($item['master_kelas_id']) && (int) $item['master_kelas_id'] > 0
            ? (int) $item['master_kelas_id']
            : (isset($item['rombel_id']) && (int) $item['rombel_id'] > 0 ? (int) $item['rombel_id'] : null);
        $rombelId = $prodiId !== null
            ? $this->findMasterKelasId($prodiId, $masterKelasIdParam, $item['nama_kelas'] ?? null, $tahunAngkatan)
            : null;

        if ($preview) {
            $krs = Krs::query()->where('mahasiswa_id', $mhsId)->where('tahun_akademik_id', $ta->id)->first();
            $detail = null;
            if ($krs) {
                if ($kelasId !== null) {
                    $detail = KrsDetail::query()->where('krs_id', $krs->id)->where('kelas_id', $kelasId)->first();
                }
                if ($detail === null) {
                    $detail = KrsDetail::query()->where('krs_id', $krs->id)->where('mata_kuliah_id', $mk->id)->first();
                }
            }
            $wouldChange = $detail === null
                || ($kelasId !== null && $detail->kelas_id === null)
                || ($rombelId !== null && $detail->master_kelas_id === null);

            return [
                'krs' => $krs,
                'detail' => $detail,
                'changed' => $wouldChange,
                'action' => $detail ? ($wouldChange ? 'updated' : 'skipped') : 'created',
            ];
        }

        $krs = Krs::query()->where('mahasiswa_id', $mhsId)->where('tahun_akademik_id', $ta->id)->first();
        if (!$krs) {
            $krs = Krs::create([
                'mahasiswa_id' => $mhsId,
                'tahun_akademik_id' => $ta->id,
                'total_sks_diambil' => 0,
                'status' => $ta->is_active ? self::KRS_STATUS_DISETUJUI : self::KRS_STATUS_DIKUNCI,
                'locked_by_keuangan' => false,
            ]);
            $this->recordModelAudit('create', $krs, [], $krs->getAttributes());
        }

        $detail = null;
        if ($kelasId !== null) {
            $detail = KrsDetail::query()->where('krs_id', $krs->id)->where('kelas_id', $kelasId)->first();
        }
        if ($detail === null) {
            $detail = KrsDetail::query()->where('krs_id', $krs->id)->where('mata_kuliah_id', $mk->id)->first();
        }

        if ($detail) {
            $changed = false;
            $oldValues = $detail->getOriginal();
            $updates = [];
            if ($kelasId !== null && $detail->kelas_id === null) {
                $updates['kelas_id'] = $kelasId;
            }
            if ($rombelId !== null && $detail->master_kelas_id === null) {
                $updates['master_kelas_id'] = $rombelId;
            }
            if ($updates !== []) {
                $detail->update($updates);
                $this->recordModelAudit('update', $detail, $oldValues, $detail->getChanges());
                $changed = true;
            }
            return ['krs' => $krs, 'detail' => $detail, 'changed' => $changed, 'action' => 'updated'];
        }

        $detail = KrsDetail::create([
            'krs_id' => $krs->id,
            'kelas_id' => $kelasId,
            'mata_kuliah_id' => $mk->id,
            'master_kelas_id' => $rombelId,
            'status' => self::KRS_DETAIL_STATUS_AKTIF,
        ]);
        $this->recordModelAudit('create', $detail, [], $detail->getAttributes());

        return ['krs' => $krs, 'detail' => $detail, 'changed' => true, 'action' => 'created'];
    }

    private function recalculateTotalSksKrs(int $krsId): void
    {
        $mkTable = (new MataKuliah())->getTable();
        $detailTable = (new KrsDetail())->getTable();

        $totalSks = (int) KrsDetail::query()
            ->where('krs_id', $krsId)
            ->where("{$detailTable}.status", self::KRS_DETAIL_STATUS_AKTIF)
            ->join("{$mkTable} as mk", 'mk.id', '=', "{$detailTable}.mata_kuliah_id")
            ->sum('mk.total_sks');

        $krs = Krs::query()->find($krsId);
        if ($krs === null || (int) $krs->total_sks_diambil === $totalSks) {
            return;
        }

        $oldValues = $krs->getOriginal();
        $krs->update(['total_sks_diambil' => $totalSks]);
        $changes = $krs->getChanges();
        if ($changes !== []) {
            $this->recordModelAudit('update', $krs, $oldValues, $changes);
        }
    }

    private function normalizeHari(?string $hari): ?string
    {
        $clean = strtolower(str_replace("'", '', trim((string) $hari)));
        return in_array($clean, self::VALID_HARI, true) ? $clean : null;
    }

    private function recordModelAudit(string $action, Model $model, array $oldValues, array $newValues): void
    {
        try {
            AuditLogService::record(
                module: self::AUDIT_MODULE,
                action: $action,
                tableName: $model->getTable(),
                recordId: $model->getKey(),
                oldValues: $oldValues,
                newValues: $newValues
            );
        } catch (\Throwable $e) {
            Log::warning('Audit log sync SIAKAD Legacy gagal', [
                'module' => self::AUDIT_MODULE,
                'action' => $action,
                'table' => $model->getTable(),
                'record_id' => $model->getKey(),
                'error_class' => $e::class,
                'error_code' => $e->getCode(),
            ]);
        }
    }
}
