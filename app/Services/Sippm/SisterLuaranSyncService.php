<?php

namespace App\Services\Sippm;

use App\Jobs\SyncSisterLuaranJob;
use App\Models\IamApiIntegration;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\PublikasiIlmiah;
use App\Services\AuditLogService;
use App\Services\IAM\ApiIntegrationService;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\IAM\SisterSdmIntegrationSyncService;
use App\Services\Sister\SisterApiClientService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Layanan sinkronisasi luaran Publikasi Ilmiah & HKI/Paten dari Web Service SISTER 1.0
 * ke tabel sippm_publikasi_ilmiah dan sippm_hki_dan_buku secara idempoten.
 */
class SisterLuaranSyncService
{
    public const TYPE_PUBLIKASI = 'publikasi';
    public const TYPE_HKI = 'hki';
    private const MAX_SKIPPED_DETAILS = 100;
    private const THROTTLE_MICROSECONDS = 120_000; // 120ms jeda aman untuk rate-limit SISTER

    public function __construct(
        private SisterApiClientService $sisterClient,
        private ?JournalIndexResolverService $indexResolver = null,
        private ?SdgClassifierService $sdgClassifier = null,
    ) {
        $this->indexResolver ??= app(JournalIndexResolverService::class);
        $this->sdgClassifier ??= app(SdgClassifierService::class);
    }

    /**
     * Memastikan konfigurasi integrasi SISTER aktif dan siap dipakai.
     */
    public function resolveIntegration(): IamApiIntegration
    {
        $integration = ApiIntegrationService::get(SisterSdmIntegrationSyncService::INTEGRATION_KEY);

        if (! $integration) {
            throw new ApiIntegrationSyncException(
                'Integrasi SISTER belum terdaftar pada Pengaturan API (simpeg_sister_sdm).',
                422
            );
        }

        if (! $integration->is_active) {
            throw new ApiIntegrationSyncException(
                'Integrasi SISTER sedang dinonaktifkan di Pengaturan API.',
                422
            );
        }

        // Validasi URL & kredensial sebelum memproses atau masuk antrean
        $this->sisterClient->resolveConfig($integration);

        return $integration;
    }

    /**
     * Sinkronisasi sinkron untuk 1 dosen tertentu berdasarkan sister_id_sdm.
     */
    public function syncForPegawai(
        Pegawai $pegawai,
        string $type,
        ?IamApiIntegration $integration = null,
        ?int $actorUserId = null
    ): array {
        $this->assertValidType($type);
        $integration ??= $this->resolveIntegration();

        $idSdm = trim((string) ($pegawai->sister_id_sdm ?? ''));
        if ($idSdm === '') {
            throw new ApiIntegrationSyncException(
                "Pegawai {$pegawai->nama_lengkap} belum memiliki ID SISTER (sister_id_sdm). Jalankan Sinkronisasi SDM SISTER terlebih dahulu.",
                422
            );
        }

        $stats = $this->pullSingleLecturer($integration, $pegawai, $type);

        $result = [
            'type' => $type,
            'mode' => 'single',
            'dosen_total' => 1,
            'dosen_processed' => 1,
            'source_total' => $stats['source_total'],
            'created' => $stats['created'],
            'updated' => $stats['updated'],
            'unchanged' => $stats['unchanged'],
            'skipped' => $stats['skipped'],
            'failed' => $stats['failed'],
            'skipped_items' => array_slice($stats['skipped_items'], 0, self::MAX_SKIPPED_DETAILS),
        ];

        $this->recordAudit($type, 'single', $result, $actorUserId);

        return $result;
    }

    /**
     * Memulai sinkronisasi massal seluruh dosen bertaut SISTER lewat Queue Job.
     */
    public function startBatchSync(string $type, ?int $requestedBy = null): array
    {
        $this->assertValidType($type);
        $integration = $this->resolveIntegration();

        $dosenIds = Pegawai::query()
            ->whereNotNull('sister_id_sdm')
            ->where('sister_id_sdm', '!=', '')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($dosenIds === []) {
            throw new ApiIntegrationSyncException(
                'Belum ada pegawai/dosen dengan ID SISTER (sister_id_sdm). Jalankan Sinkronisasi SDM SISTER terlebih dahulu.',
                422
            );
        }

        $lockKey = $this->lockKey($type);
        $lock = Cache::lock($lockKey, 3600);
        if (! $lock->get()) {
            throw new ApiIntegrationSyncException(
                "Sinkronisasi {$type} SISTER untuk semua dosen sedang berjalan. Tunggu hingga selesai.",
                409
            );
        }

        $progressId = (string) Str::uuid();
        $progressKey = $this->progressKey($progressId);
        $label = $type === self::TYPE_PUBLIKASI ? 'Publikasi Ilmiah' : 'HKI & Paten';

        Cache::put($progressKey, [
            'progress_id' => $progressId,
            'type' => $type,
            'requested_by' => $requestedBy,
            'status' => 'queued',
            'phase' => 'queued',
            'progress' => 0,
            'processed' => 0,
            'total' => count($dosenIds),
            'message' => "Sinkronisasi {$label} SISTER masuk antrean (" . count($dosenIds) . ' dosen).',
            'started_at' => now()->toISOString(),
            'finished_at' => null,
            'result' => null,
        ], now()->addHours(2));

        try {
            SyncSisterLuaranJob::dispatch(
                $integration->id,
                $type,
                $progressId,
                $lock->owner(),
                $requestedBy
            )->afterCommit();
        } catch (Throwable $e) {
            Cache::forget($progressKey);
            $lock->release();
            throw new ApiIntegrationSyncException(
                'Gagal menjadwalkan job sinkronisasi SISTER. Periksa konfigurasi queue worker.',
                503
            );
        }

        return [
            'progress_id' => $progressId,
            'type' => $type,
            'mode' => 'all',
            'dosen_total' => count($dosenIds),
        ];
    }

    /**
     * Eksekusi batch sinkronisasi seluruh dosen (dipanggil dari SyncSisterLuaranJob).
     */
    public function runBatchSync(
        IamApiIntegration $integration,
        string $type,
        string $progressId,
        ?int $requestedBy = null
    ): array {
        if (! app()->runningUnitTests()) {
            @set_time_limit(0);
        }

        $this->assertValidType($type);
        $progressKey = $this->progressKey($progressId);

        $lecturers = Pegawai::query()
            ->whereNotNull('sister_id_sdm')
            ->where('sister_id_sdm', '!=', '')
            ->orderBy('id')
            ->get(['id', 'nip', 'nidn', 'nama_lengkap', 'sister_id_sdm']);

        $totalLecturers = $lecturers->count();
        $totals = [
            'type' => $type,
            'mode' => 'all',
            'dosen_total' => $totalLecturers,
            'dosen_processed' => 0,
            'source_total' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'skipped_items' => [],
        ];

        $label = $type === self::TYPE_PUBLIKASI ? 'Publikasi Ilmiah' : 'HKI & Paten';

        foreach ($lecturers as $index => $lecturer) {
            $currentNum = $index + 1;
            $this->updateProgressCache($progressKey, [
                'status' => 'running',
                'phase' => 'reading',
                'processed' => $index,
                'total' => $totalLecturers,
                'progress' => $totalLecturers > 0 ? (int) floor(($index / $totalLecturers) * 100) : 0,
                'message' => "Menarik {$label} SISTER: {$lecturer->nama_lengkap} ({$currentNum}/{$totalLecturers})",
            ]);

            try {
                $stats = $this->pullSingleLecturer($integration, $lecturer, $type);
                $totals['source_total'] += $stats['source_total'];
                $totals['created'] += $stats['created'];
                $totals['updated'] += $stats['updated'];
                $totals['unchanged'] += $stats['unchanged'];
                $totals['skipped'] += $stats['skipped'];
                $totals['failed'] += $stats['failed'];

                foreach ($stats['skipped_items'] as $skipItem) {
                    if (count($totals['skipped_items']) < self::MAX_SKIPPED_DETAILS) {
                        $totals['skipped_items'][] = $skipItem;
                    }
                }
            } catch (Throwable $e) {
                $totals['failed']++;
                if (count($totals['skipped_items']) < self::MAX_SKIPPED_DETAILS) {
                    $totals['skipped_items'][] = [
                        'source_id' => $lecturer->sister_id_sdm,
                        'item_ref' => $lecturer->nama_lengkap,
                        'reason' => $e->getMessage(),
                    ];
                }
            }

            $totals['dosen_processed'] = $currentNum;
            $this->throttlePause();
        }

        $this->recordAudit($type, 'all', $totals, $requestedBy);

        return $totals;
    }

    public function getProgress(string $progressId): ?array
    {
        $data = Cache::get($this->progressKey($progressId));

        return is_array($data) ? $data : null;
    }

    public function progressKey(string $progressId): string
    {
        return 'sippm-sister-luaran-sync:' . $progressId;
    }

    public function lockKey(string $type): string
    {
        return "sippm-sister-luaran-sync:{$type}:lock";
    }

    private function updateProgressCache(string $progressKey, array $patch): void
    {
        $existing = Cache::get($progressKey, []);
        Cache::put($progressKey, array_merge(is_array($existing) ? $existing : [], $patch), now()->addHours(2));
    }

    /**
     * Menarik dan menyimpan data publikasi atau HKI untuk 1 dosen.
     */
    private function pullSingleLecturer(IamApiIntegration $integration, Pegawai $pegawai, string $type): array
    {
        $endpoint = $type === self::TYPE_PUBLIKASI ? '/publikasi' : '/kekayaan_intelektual';
        $rawList = $this->sisterClient->get($integration, $endpoint, [
            'id_sdm' => $pegawai->sister_id_sdm,
        ]);

        // Dukung format array langsung maupun wrapper {data: [...]}
        $items = array_is_list($rawList)
            ? $rawList
            : (isset($rawList['data']) && is_array($rawList['data']) ? $rawList['data'] : []);

        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $skipped = 0;
        $failed = 0;
        $skippedItems = [];

        $preparedPayloads = [];

        foreach ($items as $idx => $summary) {
            if (! is_array($summary)) {
                $skipped++;
                continue;
            }

            $sisterId = trim((string) ($summary['id'] ?? ''));
            if ($sisterId === '') {
                $skipped++;
                $skippedItems[] = [
                    'source_id' => null,
                    'item_ref' => (string) ($summary['judul'] ?? "Baris #{$idx}"),
                    'reason' => 'Item SISTER tidak memiliki ID UUID.',
                ];
                continue;
            }

            $detail = null;
            try {
                $this->throttlePause();
                $rawDetail = $this->sisterClient->get($integration, "{$endpoint}/{$sisterId}");
                $detail = (isset($rawDetail['data']) && is_array($rawDetail['data']) && ! array_is_list($rawDetail['data']))
                    ? $rawDetail['data']
                    : $rawDetail;
            } catch (Throwable $e) {
                // Fallback memakai summary jika endpoint detail gagal sementara
                Log::warning("Gagal mengambil detail SISTER {$endpoint}/{$sisterId}: " . $e->getMessage());
            }

            $mapped = $type === self::TYPE_PUBLIKASI
                ? $this->mapPublikasi($sisterId, $summary, $detail, $pegawai)
                : $this->mapHki($sisterId, $summary, $detail, $pegawai);

            if ($mapped === null) {
                $skipped++;
                $skippedItems[] = [
                    'source_id' => $sisterId,
                    'item_ref' => "{$pegawai->nama_lengkap} · " . ($summary['judul'] ?? $sisterId),
                    'reason' => 'Judul karya kosong pada respons SISTER.',
                ];
                continue;
            }

            $preparedPayloads[] = $mapped;
        }

        if ($preparedPayloads !== []) {
            DB::transaction(function () use (
                $type,
                $preparedPayloads,
                &$created,
                &$updated,
                &$unchanged,
                &$skipped,
                &$failed,
                &$skippedItems
            ) {
                foreach ($preparedPayloads as $payload) {
                    try {
                        $outcome = $type === self::TYPE_PUBLIKASI
                            ? $this->persistPublikasi($payload)
                            : $this->persistHki($payload);

                        if ($outcome === 'created') {
                            $created++;
                        } elseif ($outcome === 'updated') {
                            $updated++;
                        } elseif ($outcome === 'unchanged') {
                            $unchanged++;
                            $skipped++;
                        } elseif ($outcome === 'soft_deleted') {
                            $skipped++;
                            $skippedItems[] = [
                                'source_id' => $payload['sister_id'],
                                'item_ref' => $payload['judul_artikel'] ?? $payload['judul'] ?? $payload['sister_id'],
                                'reason' => 'Data sudah dihapus (soft-delete) pada SIPPM dan tidak dibuat ulang.',
                            ];
                        }
                    } catch (Throwable $e) {
                        $failed++;
                        $skippedItems[] = [
                            'source_id' => $payload['sister_id'] ?? null,
                            'item_ref' => $payload['judul_artikel'] ?? $payload['judul'] ?? 'Item SISTER',
                            'reason' => 'Gagal menyimpan ke database: ' . $e->getMessage(),
                        ];
                    }
                }
            });
        }

        return [
            'source_total' => count($items),
            'created' => $created,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skipped,
            'failed' => $failed,
            'skipped_items' => $skippedItems,
        ];
    }

    private function persistPublikasi(array $payload): string
    {
        $existing = PublikasiIlmiah::withTrashed()
            ->where('sister_id', $payload['sister_id'])
            ->first();

        if (! $existing && ! empty($payload['doi'])) {
            $existing = PublikasiIlmiah::withTrashed()
                ->where('doi', $payload['doi'])
                ->first();
        }

        if ($existing) {
            if ($existing->trashed()) {
                return 'soft_deleted';
            }

            $nextIndexing = $payload['indexing'];
            $nextJenis = $payload['jenis_publikasi'];
            if ($nextIndexing === 'lainnya' && ! empty($existing->indexing) && $existing->indexing !== 'lainnya') {
                $nextIndexing = $existing->indexing;
                if (! empty($existing->jenis_publikasi) && $existing->jenis_publikasi !== 'jurnal_non_akreditasi') {
                    $nextJenis = $existing->jenis_publikasi;
                }
            }

            $nextJournalName = $payload['nama_jurnal_prosiding'];
            if (strtolower($nextJournalName) === 'publikasi sister'
                && ! empty($existing->nama_jurnal_prosiding)
                && strtolower($existing->nama_jurnal_prosiding) !== 'publikasi sister') {
                $nextJournalName = $existing->nama_jurnal_prosiding;
            }

            $existingTglTerbit = $existing->tgl_terbit?->format('Y-m-d');
            $nextTglTerbit = $payload['tgl_terbit'] ?? $existingTglTerbit;
            if ($existingTglTerbit !== null
                && $payload['tgl_terbit'] === null
                && str_ends_with($existingTglTerbit, '-01-01')) {
                // Bersihkan tanggal fabrikasi YYYY-01-01 dari sync lama bila SISTER/OpenAlex/Crossref hanya punya tahun atau tanpa tanggal
                $nextTglTerbit = null;
            } elseif ($existingTglTerbit !== null
                && $payload['tgl_terbit'] !== null
                && str_ends_with($payload['tgl_terbit'], '-01-01')
                && ! str_ends_with($existingTglTerbit, '-01-01')
                && substr($existingTglTerbit, 0, 4) === substr($payload['tgl_terbit'], 0, 4)) {
                $nextTglTerbit = $existingTglTerbit;
            }

            $updatable = [
                'sister_id' => $payload['sister_id'],
                'judul_artikel' => $payload['judul_artikel'],
                'jenis_publikasi' => $nextJenis,
                'nama_jurnal_prosiding' => $nextJournalName,
                'indexing' => $nextIndexing,
                'volume_issue_tahun' => $payload['volume_issue_tahun'],
                'doi' => $payload['doi'] ?: $existing->doi,
                'url_artikel' => $payload['url_artikel'] ?: $existing->url_artikel,
                'publisher' => $payload['publisher'] ?: $existing->publisher,
                'sumber_sinkronisasi' => 'sister',
            ];

            if ($nextTglTerbit !== $existingTglTerbit) {
                $updatable['tgl_terbit'] = $nextTglTerbit;
            }

            if (empty($existing->sdg_goals) && ! empty($payload['sdg_goals'])) {
                $updatable['sdg_goals'] = $payload['sdg_goals'];
            }

            if (($payload['citation_count'] ?? 0) > (int) $existing->citation_count) {
                $updatable['citation_count'] = (int) $payload['citation_count'];
            }

            $existing->fill($updatable);
            if (! $existing->isDirty()) {
                return 'unchanged';
            }

            $existing->synced_at = now();
            $existing->save();

            return 'updated';
        }

        PublikasiIlmiah::create(array_merge($payload, [
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
            'synced_at' => now(),
        ]));

        return 'created';
    }

    private function persistHki(array $payload): string
    {
        $existing = HkiDanBuku::withTrashed()
            ->where('sister_id', $payload['sister_id'])
            ->first();

        if (! $existing) {
            $existing = HkiDanBuku::withTrashed()
                ->where('nomor_pencatatan_isbn', $payload['nomor_pencatatan_isbn'])
                ->first();
        }

        if ($existing) {
            if ($existing->trashed()) {
                return 'soft_deleted';
            }

            $updatable = [
                'sister_id' => $payload['sister_id'],
                'jenis_luaran' => $payload['jenis_luaran'],
                'judul' => $payload['judul'],
                'nomor_pencatatan_isbn' => $payload['nomor_pencatatan_isbn'],
                'penerbit_lembaga' => $payload['penerbit_lembaga'],
                'tgl_terbit_catat' => $payload['tgl_terbit_catat'],
                'sumber_sinkronisasi' => 'sister',
            ];

            if (empty($existing->sdg_goals) && ! empty($payload['sdg_goals'])) {
                $updatable['sdg_goals'] = $payload['sdg_goals'];
            }

            $existing->fill($updatable);
            if (! $existing->isDirty()) {
                return 'unchanged';
            }

            $existing->synced_at = now();
            $existing->save();

            return 'updated';
        }

        HkiDanBuku::create(array_merge($payload, [
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
            'synced_at' => now(),
        ]));

        return 'created';
    }

    private function mapPublikasi(string $sisterId, array $summary, ?array $detail, Pegawai $pegawai): ?array
    {
        $src = $this->mergeSisterSummaryAndDetail($summary, $detail);

        $title = trim((string) ($src['judul_artikel'] ?? ''));
        if ($title === '') {
            $title = trim((string) ($src['judul'] ?? ''));
        }
        if ($title === '') {
            return null;
        }

        $namaJurnal = trim((string) ($src['nama_jurnal'] ?? ''));
        if ($namaJurnal === '') {
            $namaJurnal = trim((string) ($src['penerbit'] ?? ''));
        }
        if ($namaJurnal === '') {
            $namaJurnal = trim((string) ($src['kategori_kegiatan'] ?? ''));
        }
        if ($namaJurnal === '') {
            $namaJurnal = 'Publikasi SISTER';
        }

        $resolved = $this->indexResolver->resolve($src);
        $jenisPublikasi = $resolved['jenis_publikasi'];
        $indexing = $resolved['indexing'];

        $dateInfo = $this->parsePublicationDateInfo($src);
        $tglTerbit = $dateInfo['precision'] === 'year' ? null : $dateInfo['date'];
        $year = $dateInfo['year'];

        // Jika SISTER tidak menyediakan tanggal lengkap (kosong/hanya bulan/hanya tahun), lengkapi dari OpenAlex/Crossref
        if ($dateInfo['precision'] !== 'exact') {
            $externalDate = $resolved['tgl_terbit'] ?? null;
            $externalYear = $resolved['publication_year'] ?? ($externalDate !== null ? substr($externalDate, 0, 4) : null);

            if ($externalDate === null) {
                $lookedUpMeta = $this->indexResolver->resolvePublicationMeta($src);
                if ($lookedUpMeta['tgl_terbit'] !== null) {
                    $externalDate = $lookedUpMeta['tgl_terbit'];
                }
                $externalYear ??= $lookedUpMeta['year'];
            }

            if ($externalDate !== null) {
                if ($tglTerbit === null || ! str_ends_with($externalDate, '-01-01')) {
                    $tglTerbit = $externalDate;
                }
                $year ??= substr($externalDate, 0, 4);
            } elseif ($externalYear !== null && $year === null) {
                $year = $externalYear;
            }
        }

        if ($year === null) {
            $year = $this->indexResolver->extractYearFromMetadata($src);
        }

        $parts = [];
        if (! empty($src['volume'])) {
            $parts[] = 'Vol. ' . $src['volume'];
        }
        if (! empty($src['nomor'])) {
            $parts[] = 'No. ' . $src['nomor'];
        }
        if ($year !== null) {
            $volumeIssueTahun = $parts !== []
                ? implode(' ', $parts) . " ({$year})"
                : "Tahun {$year}";
        } else {
            $volumeIssueTahun = $parts !== []
                ? implode(' ', $parts)
                : JournalIndexResolverService::UNKNOWN_YEAR_LABEL;
        }

        $doi = trim((string) ($src['doi'] ?? ''));
        $doi = $doi !== '' ? Str::limit($doi, 150, '') : null;

        $tautan = trim((string) ($src['tautan'] ?? ''));
        if ($tautan === '' && $doi !== null) {
            $tautan = str_starts_with($doi, 'http') ? $doi : "https://doi.org/{$doi}";
        }
        $tautan = $tautan !== '' ? Str::limit($tautan, 255, '') : null;

        $publisher = trim((string) ($src['penerbit'] ?? ($resolved['publisher'] ?? '')));
        $publisher = $publisher !== '' ? Str::limit($publisher, 255, '') : null;

        return [
            'pegawai_id' => $this->resolvePrimaryPegawaiId($src, $pegawai),
            'sister_id' => $sisterId,
            'judul_artikel' => $title,
            'jenis_publikasi' => $jenisPublikasi,
            'nama_jurnal_prosiding' => Str::limit($namaJurnal, 255, ''),
            'indexing' => $indexing,
            'volume_issue_tahun' => Str::limit($volumeIssueTahun, 100, ''),
            'tgl_terbit' => $tglTerbit,
            'doi' => $doi,
            'url_artikel' => $tautan,
            'publisher' => $publisher,
            'citation_count' => (int) ($resolved['citation_count'] ?? 0),
            'sdg_goals' => $this->sdgClassifier->classify($title, $namaJurnal, $publisher, $src['keterangan'] ?? null),
        ];
    }

    /**
     * Menggabungkan ringkasan & detail SISTER tanpa menimpa field ringkasan dengan null/string kosong dari detail.
     *
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>|null  $detail
     * @return array<string, mixed>
     */
    private function mergeSisterSummaryAndDetail(array $summary, ?array $detail): array
    {
        if (! is_array($detail)) {
            return $summary;
        }

        $nonEmptyDetail = array_filter(
            $detail,
            static fn ($val) => $val !== null && $val !== ''
        );

        return array_merge($summary, $nonEmptyDetail);
    }

    private function mapHki(string $sisterId, array $summary, ?array $detail, Pegawai $pegawai): ?array
    {
        $src = $this->mergeSisterSummaryAndDetail($summary, $detail);

        $judul = trim((string) ($src['judul'] ?? ''));
        if ($judul === '') {
            return null;
        }

        $rawJenis = strtolower(trim((string) ($src['jenis_publikasi'] ?? $src['kategori_kegiatan'] ?? '')));
        $jenisLuaran = match (true) {
            str_contains($rawJenis, 'paten') => 'paten',
            str_contains($rawJenis, 'desain industri') => 'desain_industri',
            str_contains($rawJenis, 'rahasia dagang') => 'rahasia_dagang',
            str_contains($rawJenis, 'monograf') => 'buku_monograf',
            str_contains($rawJenis, 'chapter'), str_contains($rawJenis, 'bunga rampai'), str_contains($rawJenis, 'bagian buku') => 'book_chapter',
            str_contains($rawJenis, 'buku') => 'buku_ajar',
            default => 'hak_cipta',
        };

        $nomor = trim((string) ($src['nomor_paten'] ?? ''));
        if ($nomor === '') {
            $nomor = trim((string) ($src['isbn'] ?? ''));
        }
        if ($nomor === '') {
            $nomor = 'SISTER-' . strtoupper(substr(str_replace('-', '', $sisterId), 0, 12));
        }

        $penerbit = trim((string) ($src['pemberi_paten'] ?? ''));
        if ($penerbit === '') {
            $penerbit = trim((string) ($src['penerbit'] ?? ''));
        }
        if ($penerbit === '') {
            $penerbit = 'DJKI / SISTER Kemdiktisaintek';
        }

        $hkiDateInfo = $this->parsePublicationDateInfo($src);
        $tglCatat = $hkiDateInfo['date']
            ?? ($hkiDateInfo['year'] !== null ? "{$hkiDateInfo['year']}-01-01" : now()->toDateString());

        return [
            'pegawai_id' => $this->resolvePrimaryPegawaiId($src, $pegawai),
            'sister_id' => $sisterId,
            'jenis_luaran' => $jenisLuaran,
            'judul' => $judul,
            'nomor_pencatatan_isbn' => Str::limit($nomor, 100, ''),
            'penerbit_lembaga' => Str::limit($penerbit, 255, ''),
            'tgl_terbit_catat' => $tglCatat,
            'sdg_goals' => $this->sdgClassifier->classify($judul, $jenisLuaran, $penerbit, $src['keterangan'] ?? null),
        ];
    }

    /**
     * Menguraikan tanggal publikasi/luaran dari berbagai kemungkinan field dan format SISTER.
     *
     * @param  array<string, mixed>  $src
     * @return array{date: ?string, precision: 'exact'|'month'|'year'|'none', year: ?string}
     */
    private function parsePublicationDateInfo(array $src): array
    {
        $candidateKeys = [
            'tanggal',
            'tanggal_terbit',
            'tgl_terbit',
            'tanggal_publikasi',
            'tgl_publikasi',
            'waktu_terbit',
            'tanggal_pencatatan',
            'tgl_pencatatan',
            'tgl_terbit_catat',
            'published_at',
            'date',
        ];

        $bestFallback = null;
        foreach ($candidateKeys as $key) {
            $parsed = $this->parseDateString($src[$key] ?? null);
            if ($parsed['precision'] === 'exact') {
                return $parsed;
            }
            if ($bestFallback === null && $parsed['precision'] !== 'none') {
                $bestFallback = $parsed;
            }
        }

        if ($bestFallback !== null) {
            return $bestFallback;
        }

        foreach (['tahun', 'tahun_terbit', 'year'] as $yearKey) {
            $rawYear = trim((string) ($src[$yearKey] ?? ''));
            if (preg_match('/^((?:19|20)\d{2})$/', $rawYear, $ym)) {
                return [
                    'date' => null,
                    'precision' => 'year',
                    'year' => $ym[1],
                ];
            }
        }

        return ['date' => null, 'precision' => 'none', 'year' => null];
    }

    /**
     * @return array{date: ?string, precision: 'exact'|'month'|'year'|'none', year: ?string}
     */
    private function parseDateString(mixed $raw): array
    {
        $text = trim((string) ($raw ?? ''));
        if ($text === '' || $text === '-') {
            return ['date' => null, 'precision' => 'none', 'year' => null];
        }

        // 1. YYYY-MM-DD / YYYY/MM/DD / YYYY.MM.DD (termasuk ISO timestamp)
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:\D|$)/', $text, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if ($y >= 1900 && $y <= 2100 && checkdate($mo, $d, $y)) {
                return [
                    'date' => sprintf('%04d-%02d-%02d', $y, $mo, $d),
                    'precision' => 'exact',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }

        // 2. DD-MM-YYYY / DD/MM/YYYY / DD.MM.YYYY
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})(?:\D|$)/', $text, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y >= 1900 && $y <= 2100 && checkdate($mo, $d, $y)) {
                return [
                    'date' => sprintf('%04d-%02d-%02d', $y, $mo, $d),
                    'precision' => 'exact',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }

        $months = [
            'jan' => 1, 'januari' => 1, 'january' => 1,
            'feb' => 2, 'februari' => 2, 'february' => 2, 'peb' => 2, 'pebruari' => 2,
            'mar' => 3, 'maret' => 3, 'march' => 3,
            'apr' => 4, 'april' => 4,
            'mei' => 5, 'may' => 5,
            'jun' => 6, 'juni' => 6, 'june' => 6,
            'jul' => 7, 'juli' => 7, 'july' => 7,
            'agu' => 8, 'ags' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
            'sep' => 9, 'sept' => 9, 'september' => 9,
            'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
            'nov' => 11, 'nop' => 11, 'november' => 11, 'nopember' => 11,
            'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
        ];

        // 3. "21 Nov 2025" / "21 November 2025"
        if (preg_match('/^(\d{1,2})\s+([A-Za-z]+)\.?,?\s+(\d{4})$/u', $text, $m)) {
            $mo = $months[strtolower($m[2])] ?? null;
            $d = (int) $m[1];
            $y = (int) $m[3];
            if ($mo !== null && $y >= 1900 && $y <= 2100 && checkdate($mo, $d, $y)) {
                return [
                    'date' => sprintf('%04d-%02d-%02d', $y, $mo, $d),
                    'precision' => 'exact',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }

        // 4. "Nov 21, 2025" / "November 21, 2025"
        if (preg_match('/^([A-Za-z]+)\.?\s+(\d{1,2}),?\s+(\d{4})$/u', $text, $m)) {
            $mo = $months[strtolower($m[1])] ?? null;
            $d = (int) $m[2];
            $y = (int) $m[3];
            if ($mo !== null && $y >= 1900 && $y <= 2100 && checkdate($mo, $d, $y)) {
                return [
                    'date' => sprintf('%04d-%02d-%02d', $y, $mo, $d),
                    'precision' => 'exact',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }

        // 5. YYYY-MM atau MM-YYYY atau "Nov 2025"
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})$/', $text, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            if ($y >= 1900 && $y <= 2100 && checkdate($mo, 1, $y)) {
                return [
                    'date' => sprintf('%04d-%02d-01', $y, $mo),
                    'precision' => 'month',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }
        if (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $text, $m)) {
            $mo = (int) $m[1];
            $y = (int) $m[2];
            if ($y >= 1900 && $y <= 2100 && checkdate($mo, 1, $y)) {
                return [
                    'date' => sprintf('%04d-%02d-01', $y, $mo),
                    'precision' => 'month',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }
        if (preg_match('/^([A-Za-z]+)\.?\s+(\d{4})$/u', $text, $m)) {
            $mo = $months[strtolower($m[1])] ?? null;
            $y = (int) $m[2];
            if ($mo !== null && $y >= 1900 && $y <= 2100) {
                return [
                    'date' => sprintf('%04d-%02d-01', $y, $mo),
                    'precision' => 'month',
                    'year' => sprintf('%04d', $y),
                ];
            }
        }

        // 6. Tahun saja (YYYY) — simpan tahun tanpa memalsukan tanggal terbit YYYY-01-01
        if (preg_match('/^((?:19|20)\d{2})$/', $text, $m)) {
            return [
                'date' => null,
                'precision' => 'year',
                'year' => $m[1],
            ];
        }

        return ['date' => null, 'precision' => 'none', 'year' => null];
    }

    /**
     * Memilih pegawai penulis utama bila daftar penulis SISTER memuat id_sdm urutan pertama yang ada di SIMPEG.
     */
    private function resolvePrimaryPegawaiId(array $src, Pegawai $fallback): int
    {
        $authors = $src['penulis'] ?? null;
        if (! is_array($authors) || $authors === []) {
            return $fallback->id;
        }

        usort($authors, fn ($a, $b) => ((int) ($a['urutan'] ?? 999)) <=> ((int) ($b['urutan'] ?? 999)));

        foreach ($authors as $author) {
            if (! is_array($author)) {
                continue;
            }
            $authorSdmId = trim((string) ($author['id_sdm'] ?? ''));
            if ($authorSdmId === '') {
                continue;
            }
            if ($authorSdmId === trim((string) $fallback->sister_id_sdm)) {
                return $fallback->id;
            }
            $matched = Pegawai::where('sister_id_sdm', $authorSdmId)->value('id');
            if ($matched) {
                return (int) $matched;
            }
        }

        return $fallback->id;
    }

    private function assertValidType(string $type): void
    {
        if (! in_array($type, [self::TYPE_PUBLIKASI, self::TYPE_HKI], true)) {
            throw new ApiIntegrationSyncException("Tipe luaran SISTER '{$type}' tidak valid.", 422);
        }
    }

    private function throttlePause(): void
    {
        if (! app()->runningUnitTests()) {
            usleep(self::THROTTLE_MICROSECONDS);
        }
    }

    private function recordAudit(string $type, string $mode, array $summary, ?int $userId): void
    {
        $table = $type === self::TYPE_PUBLIKASI ? 'sippm_publikasi_ilmiah' : 'sippm_hki_dan_buku';

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: "sync_sister_{$type}",
                tableName: $table,
                recordId: null,
                oldValues: null,
                newValues: [
                    'mode' => $mode,
                    'actor_user_id' => $userId,
                    'dosen_processed' => $summary['dosen_processed'] ?? 0,
                    'source_total' => $summary['source_total'] ?? 0,
                    'created' => $summary['created'] ?? 0,
                    'updated' => $summary['updated'] ?? 0,
                    'unchanged' => $summary['unchanged'] ?? 0,
                    'skipped' => $summary['skipped'] ?? 0,
                    'failed' => $summary['failed'] ?? 0,
                ]
            );
        } catch (Throwable $e) {
            Log::warning("Gagal mencatat audit log sync_sister_{$type}: " . $e->getMessage());
        }
    }
}
