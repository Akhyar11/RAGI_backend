<?php

namespace App\Services\IAM;

use App\Models\IamApiIntegration;
use App\Services\AuditLogService;
use App\Services\Siakad\SiakadLegacyPerkuliahanSyncService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Adapter IAM Integration untuk sinkronisasi SIAKAD Legacy (mode custom_api)
 * dari endpoint sikeu-migrator (/api/v1/siakad/*).
 */
class SiakadLegacyIntegrationSyncService
{
    private const MODULE_SIAKAD = 'siakad';
    private const SOURCE_CUSTOM_API = 'custom_api';
    private const HANDLER_PERMISSIONS = [
        'syncKelas' => 'siakad.feeder.manage',
        'syncKrs'   => 'siakad.feeder.manage',
        'syncNilai' => 'siakad.feeder.manage',
        'syncKhs'   => 'siakad.feeder.manage',
    ];

    public function __construct(private SiakadLegacyPerkuliahanSyncService $syncService) {}

    public function supports(IamApiIntegration $integration): bool
    {
        return $integration->module === self::MODULE_SIAKAD
            && $integration->source_type === self::SOURCE_CUSTOM_API
            && filled($integration->sync_handler)
            && !array_key_exists((string) $integration->sync_handler, ObeCustomApiIntegrationSyncService::HANDLER_PERMISSIONS)
            && filled($integration->required_permission);
    }

    public function requiredPermission(IamApiIntegration $integration): string
    {
        $handler = (string) ($integration->sync_handler ?? '');
        $expected = self::HANDLER_PERMISSIONS[$handler] ?? '';
        if ($expected === '' || $expected !== (string) ($integration->required_permission ?? '')) {
            return '';
        }

        return $expected;
    }

    public function sync(IamApiIntegration $integration, array $options = []): array
    {
        if (!$this->supports($integration)) {
            throw new ApiIntegrationSyncException("Aksi sync SIAKAD Legacy belum didukung untuk key '{$integration->key}'.", 400);
        }

        if (!$integration->is_active) {
            throw new ApiIntegrationSyncException('Integrasi sedang dinonaktifkan.', 400);
        }

        if (empty($integration->url_api)) {
            throw new ApiIntegrationSyncException('URL API belum dikonfigurasi di pengaturan integrasi.', 400);
        }

        $apiToken = $integration->getDecryptedToken();
        if (!is_string($apiToken) || $apiToken === '') {
            throw new ApiIntegrationSyncException('Token API belum dikonfigurasi di pengaturan integrasi.', 400);
        }

        $authScheme = strtolower((string) $integration->auth_type);
        if (!in_array($authScheme, SiakadLegacyPerkuliahanSyncService::AUTH_SCHEMES, true)) {
            throw new ApiIntegrationSyncException("Skema autentikasi '{$authScheme}' tidak didukung.", 400);
        }

        $preview = filter_var($options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $oldValues = $integration->only(['last_synced_at', 'last_status']);

        $params = array_merge($options, [
            'url' => $integration->url_api,
            'token' => $apiToken,
            'auth_scheme' => $authScheme,
            'preview' => $preview,
        ]);

        try {
            $ability = $this->requiredPermission($integration);
            $handler = (string) ($integration->sync_handler ?? '');
            if ($ability === '' || $handler === '' || !method_exists($this->syncService, $handler)) {
                throw new ApiIntegrationSyncException("Konfigurasi sync handler/permission tidak sah untuk key '{$integration->key}'.", 400);
            }
            Gate::authorize($ability);

            $res = $this->syncService->{$handler}($params);

            $safeSkippedItems = array_map(
                static fn (array $item): array => ['reason' => (string) ($item['reason'] ?? '')],
                $res['skipped_items'] ?? []
            );

            $summary = [
                'preview'          => (bool) ($res['preview'] ?? false),
                'read_only'        => (bool) ($res['read_only'] ?? false),
                'source_total'     => $res['fetched'] ?? 0,
                'created'          => $res['created'] ?? 0,
                'updated'          => $res['updated'] ?? 0,
                'skipped'          => $res['skipped'] ?? 0,
                'failed'           => $res['failed'] ?? 0,
                'khs_recalculated' => $res['khs_recalculated'] ?? 0,
                'pages'            => $res['pages'] ?? 0,
                'skip_reasons'     => $res['skip_reasons'] ?? [],
                'skipped_items'    => $safeSkippedItems,
            ];

            if (!$summary['preview'] && $summary['created'] === 0 && $summary['updated'] === 0
                && $summary['failed'] > 0 && $summary['source_total'] > 0) {
                throw new ApiIntegrationSyncException(
                    'Sinkronisasi gagal: seluruh baris sumber tidak dapat disimpan ke database.',
                    500
                );
            }

            $this->recordSummaryAudit($integration, $summary, $oldValues);

            return $summary;
        } catch (ApiIntegrationSyncException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->recordSummaryAudit($integration, [
                'preview' => $preview,
                'source_total' => 0,
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'failed' => 1,
                'pages' => 0,
                'khs_recalculated' => 0,
                'skip_reasons' => ['sync_failed' => 1],
                'skipped_items' => [],
            ], $oldValues, 'sync_failed');
            Log::error('Sinkronisasi SIAKAD Legacy via IAM gagal', [
                'integration_id' => $integration->id,
                'key' => $integration->key,
                'error_class' => $e::class,
            ]);

            $statusCode = match ((int) $e->getCode()) {
                400 => 400,
                404 => 404,
                500 => 500,
                default => 502,
            };
            throw new ApiIntegrationSyncException(
                'Sinkronisasi data dari SIAKAD Legacy gagal.',
                $statusCode,
                $e
            );
        }
    }

    private function recordSummaryAudit(IamApiIntegration $integration, array $summary, array $oldValues, ?string $actionOverride = null): void
    {
        try {
            AuditLogService::record(
                module: SiakadLegacyPerkuliahanSyncService::AUDIT_MODULE,
                action: $actionOverride ?? ($summary['preview'] ? 'sync_preview' : 'sync_summary'),
                tableName: $integration->getTable(),
                recordId: $integration->id,
                oldValues: $oldValues,
                newValues: [
                    'key' => $integration->key,
                    'source_total' => $summary['source_total'],
                    'created' => $summary['created'],
                    'updated' => $summary['updated'],
                    'skipped' => $summary['skipped'],
                    'failed' => $summary['failed'],
                    'pages' => $summary['pages'],
                    'khs_recalculated' => $summary['khs_recalculated'],
                    'skip_reasons' => $summary['skip_reasons'],
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Audit log ringkasan sync SIAKAD Legacy gagal', [
                'integration_id' => $integration->id,
                'key' => $integration->key,
                'error_class' => $e::class,
                'error_code' => $e->getCode(),
            ]);
        }
    }
}
