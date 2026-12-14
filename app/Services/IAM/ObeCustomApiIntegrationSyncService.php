<?php

namespace App\Services\IAM;

use App\Models\IamApiIntegration;
use App\Jobs\SyncObeCustomApiJob;
use App\Services\AuditLogService;
use App\Services\Siakad\ObeCustomApiSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Adapter IAM Integration untuk sync master OBE via custom API.
 * Kontrak payload ditetapkan sistem ini; lihat docs/api/IAM/IamApiIntegrationController.md.
 */
class ObeCustomApiIntegrationSyncService
{
    public const PROGRESS_PREFIX = 'obe-custom-api-sync:';

    /** handler => permission wajib. Nilai di DB harus persis sama (tidak bisa diubah lewat request API). */
    public const HANDLER_PERMISSIONS = [
        'syncRumpunMk' => 'siakad.kurikulum.manage',
        'syncJenisCpl' => 'siakad.kurikulum.manage',
        'syncProfilLulusan' => 'siakad.kurikulum.manage',
        'syncProfesiKarir' => 'siakad.kurikulum.manage',
        'syncCpl' => 'siakad.kurikulum.manage',
        'syncPemetaanCplPl' => 'siakad.kurikulum.manage',
        'syncBahanKajian' => 'siakad.kurikulum.manage',
        'syncPemetaanCplBk' => 'siakad.kurikulum.manage',
        'syncPemetaanBkMk' => 'siakad.kurikulum.manage',
        'syncPemetaanCplMk' => 'siakad.kurikulum.manage',
        'syncCpmkProdi' => 'siakad.kurikulum.manage',
        'syncPemetaanCpmkMk' => 'siakad.kurikulum.manage',
        'syncRpsDokumen' => 'siakad.kurikulum.manage',
        'syncRpsJenisPembelajaran' => 'siakad.kurikulum.manage',
        'syncRpsBentuk' => 'siakad.kurikulum.manage',
        'syncRpsMetode' => 'siakad.kurikulum.manage',
        'syncRpsKriteria' => 'siakad.kurikulum.manage',
        'syncRpsKomponen' => 'siakad.kurikulum.manage',
    ];

    public function __construct(
        private ObeCustomApiSyncService $syncService,
        private ObeSyncPrerequisites $prerequisites,
    ) {}

    public function supports(IamApiIntegration $integration): bool
    {
        return $integration->module === 'siakad'
            && $integration->source_type === 'custom_api'
            && array_key_exists((string) $integration->sync_handler, self::HANDLER_PERMISSIONS);
    }

    public function requiredPermission(IamApiIntegration $integration): string
    {
        $expected = self::HANDLER_PERMISSIONS[(string) $integration->sync_handler] ?? '';
        return $expected !== '' && $expected === (string) $integration->required_permission ? $expected : '';
    }

    public static function lockKeyFor(int $integrationId): string
    {
        return self::PROGRESS_PREFIX . 'lock:' . $integrationId;
    }

    /**
     * Validasi kesiapan integrasi (tanpa Gate). Mengembalikan [token, skema auth].
     *
     * @return array{0: string, 1: string}
     */
    private function assertReady(IamApiIntegration $integration): array
    {
        if (!$this->supports($integration)) {
            throw new ApiIntegrationSyncException("Aksi sync OBE belum didukung untuk key '{$integration->key}'.", 400);
        }
        if (!$integration->is_active) {
            throw new ApiIntegrationSyncException('Integrasi sedang dinonaktifkan.', 400);
        }
        if (empty($integration->url_api)) {
            throw new ApiIntegrationSyncException('URL API belum dikonfigurasi di pengaturan integrasi.', 400);
        }
        $apiToken = $integration->getDecryptedToken();
        if ($apiToken === '') {
            throw new ApiIntegrationSyncException('Token API belum dikonfigurasi di pengaturan integrasi.', 400);
        }
        $authScheme = strtolower((string) $integration->auth_type);
        if (!in_array($authScheme, ObeCustomApiSyncService::AUTH_SCHEMES, true)) {
            throw new ApiIntegrationSyncException("Skema autentikasi '{$authScheme}' tidak didukung.", 400);
        }
        if ($this->requiredPermission($integration) === '') {
            throw new ApiIntegrationSyncException("Konfigurasi sync handler/permission tidak sah untuk key '{$integration->key}'.", 400);
        }

        return [$apiToken, $authScheme];
    }

    /**
     * Masuk antrean: validasi + otorisasi (konteks request), lock per integrasi, progres "queued",
     * dispatch setelah commit. Impor berat berjalan di worker (processSync), bukan di request HTTP.
     *
     * @return array{progress_id: string}
     */
    public function queueSync(IamApiIntegration $integration, ?int $requestedBy, array $options = []): array
    {
        $this->assertReady($integration);
        Gate::authorize($this->requiredPermission($integration));

        // Pratinjau tidak menulis apa pun, jadi tetap boleh dipakai untuk memeriksa data sumber.
        if (!filter_var($options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->prerequisites->assertMet($integration);
        }

        if (config('queue.default') === 'sync') {
            throw new ApiIntegrationSyncException('Sinkronisasi OBE memerlukan queue worker. Atur QUEUE_CONNECTION ke database dan jalankan worker queue default.', 503);
        }

        $lock = Cache::lock(self::lockKeyFor($integration->id), 3600);
        if (!$lock->get()) {
            throw new ApiIntegrationSyncException('Sinkronisasi integrasi ini sedang berjalan. Tunggu hingga selesai.', 409);
        }

        $preview = filter_var($options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $progressId = (string) Str::uuid();
        $progressKey = self::PROGRESS_PREFIX . $progressId;
        Cache::put($progressKey, [
            'progress_id' => $progressId,
            'integration_id' => $integration->id,
            'requested_by' => $requestedBy,
            'status' => 'queued',
            'phase' => 'queued',
            'progress' => null,
            'processed' => 0,
            'total' => null,
            'message' => ($preview ? 'Pratinjau' : 'Sinkronisasi') . ' OBE masuk antrean, menunggu worker.',
            'started_at' => now()->toISOString(),
            'options' => ['preview' => $preview, 'per_page' => $options['per_page'] ?? null, 'max_pages' => $options['max_pages'] ?? null],
            'result' => [],
        ], now()->addHours(2));

        try {
            if (!$preview) {
                $integration->update(['last_synced_at' => now(), 'last_status' => 'processing']);
            }
            SyncObeCustomApiJob::dispatch($integration->id, $progressId, $lock->owner(), $requestedBy, $options)->afterCommit();
        } catch (\Throwable) {
            Cache::forget($progressKey);
            $lock->release();
            if (!$preview) {
                $integration->update(['last_synced_at' => now(), 'last_status' => 'failed']);
            }
            throw new ApiIntegrationSyncException('Tidak dapat menjadwalkan sinkronisasi OBE. Periksa queue worker dan coba lagi.', 503);
        }

        return ['progress_id' => $progressId];
    }

    /** Perbarui progres di cache (dipanggil job & callback per halaman). */
    public function updateProgress(string $progressId, array $updates): void
    {
        $key = self::PROGRESS_PREFIX . $progressId;
        Cache::put($key, array_merge(Cache::get($key, []), $updates), now()->addHours(2));
    }

    /**
     * Dijalankan worker (tanpa konteks user; otorisasi sudah diperiksa saat queueSync).
     *
     * @return array<string, mixed> ringkasan hasil
     */
    public function processSync(IamApiIntegration $integration, array $options, string $progressId, ?int $requestedBy = null): array
    {
        [$apiToken, $authScheme] = $this->assertReady($integration);

        $preview = filter_var($options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $oldValues = $integration->only(['last_synced_at', 'last_status']);
        $handler = (string) $integration->sync_handler;

        $this->updateProgress($progressId, [
            'status' => 'processing',
            'phase' => 'importing',
            'message' => 'Mengambil dan menyimpan data dari sumber.',
        ]);

        try {
            $res = $this->syncService->{$handler}(array_merge($options, [
                'url' => $integration->url_api,
                'token' => $apiToken,
                'auth_scheme' => $authScheme,
                'preview' => $preview,
                // Total tidak diketahui di muka (paginasi sumber): progres indeterminate, hanya jumlah baris terbaca.
                'on_progress' => function (array $partial) use ($progressId): void {
                    $this->updateProgress($progressId, [
                        'processed' => (int) ($partial['created'] ?? 0) + (int) ($partial['updated'] ?? 0)
                            + (int) ($partial['skipped'] ?? 0) + (int) ($partial['failed'] ?? 0),
                        'message' => 'Memproses halaman data dari sumber.',
                    ]);
                },
            ]));
        } catch (\Throwable $e) {
            $this->audit($integration, ['preview' => $preview, 'failed' => 1, 'skip_reasons' => ['sync_failed' => 1]], $oldValues, 'sync_failed', $requestedBy);
            Log::error('Sinkronisasi OBE custom API gagal', ['integration_id' => $integration->id, 'key' => $integration->key, 'error_class' => $e::class]);
            throw new ApiIntegrationSyncException('Sinkronisasi data OBE dari sumber gagal.', 502, $e);
        }

        $summary = [
            'preview' => (bool) ($res['preview'] ?? false),
            'read_only' => (bool) ($res['read_only'] ?? false),
            'source_total' => $res['fetched'] ?? 0,
            'created' => $res['created'] ?? 0,
            // Hanya diisi sync dokumen RPS (jumlah rencana pertemuan).
            // Isi yang ikut dibuat/diperbarui dari dokumen RPS (CPMK, Sub-CPMK, rubrik, referensi).
            'rincian' => $res['rincian'] ?? [],
            'mingguan_created' => $res['mingguan_created'] ?? 0,
            'mingguan_updated' => $res['mingguan_updated'] ?? 0,
            'updated' => $res['updated'] ?? 0,
            'skipped' => $res['skipped'] ?? 0,
            'failed' => $res['failed'] ?? 0,
            'pages' => $res['pages'] ?? 0,
            'skip_reasons' => $res['skip_reasons'] ?? [],
            // Hanya alasan; ref/detail baris sumber tidak dikembalikan ke klien.
            'skipped_items' => array_map(
                static fn (array $i): array => ['reason' => (string) ($i['reason'] ?? '')],
                $res['skipped_items'] ?? []
            ),
        ];

        if (!$summary['preview'] && $summary['created'] === 0 && $summary['updated'] === 0
            && $summary['failed'] > 0 && $summary['source_total'] > 0) {
            $this->audit($integration, $summary, $oldValues, 'sync_failed', $requestedBy);
            throw new ApiIntegrationSyncException('Sinkronisasi gagal: seluruh baris sumber tidak dapat disimpan ke database.', 500);
        }

        $this->audit($integration, $summary, $oldValues, null, $requestedBy);

        return $summary;
    }

    private function audit(IamApiIntegration $integration, array $summary, array $oldValues, ?string $override = null, ?int $actorId = null): void
    {
        try {
            AuditLogService::record(
                module: ObeCustomApiSyncService::AUDIT_MODULE,
                action: $override ?? (($summary['preview'] ?? false) ? 'sync_preview' : 'sync_summary'),
                tableName: $integration->getTable(),
                recordId: $integration->id,
                oldValues: $oldValues,
                newValues: [
                    'key' => $integration->key,
                    'source_total' => $summary['source_total'] ?? 0,
                    'created' => $summary['created'] ?? 0,
                    'updated' => $summary['updated'] ?? 0,
                    'skipped' => $summary['skipped'] ?? 0,
                    'failed' => $summary['failed'] ?? 0,
                    'pages' => $summary['pages'] ?? 0,
                    'skip_reasons' => $summary['skip_reasons'] ?? [],
                ],
                actorId: $actorId
            );
        } catch (\Throwable $e) {
            Log::warning('Audit log sync OBE gagal', ['integration_id' => $integration->id, 'error_class' => $e::class]);
        }
    }
}
