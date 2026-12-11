<?php

namespace App\Jobs;

use App\Models\IamApiIntegration;
use App\Services\AuditLogService;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\IAM\ObeCustomApiIntegrationSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Job sync master OBE via custom API: impor berat dijalankan di worker (bukan di request HTTP),
 * memperbarui progres/status integrasi, dan melepas lock pada semua jalur terminal.
 */
class SyncObeCustomApiJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(
        public readonly int $integrationId,
        public readonly string $progressId,
        public readonly string $lockOwner,
        public readonly ?int $requestedBy = null,
        public readonly array $options = [],
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $service = app(ObeCustomApiIntegrationSyncService::class);
        $preview = filter_var($this->options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            $integration = IamApiIntegration::findOrFail($this->integrationId);
            $result = $service->processSync($integration, $this->options, $this->progressId, $this->requestedBy);
            $total = (int) ($result['created'] ?? 0) + (int) ($result['updated'] ?? 0) + (int) ($result['skipped'] ?? 0) + (int) ($result['failed'] ?? 0);
            $service->updateProgress($this->progressId, [
                'status' => 'completed',
                'phase' => 'completed',
                'progress' => 100,
                'processed' => $total,
                'total' => $total,
                'message' => $preview ? 'Pratinjau sinkronisasi OBE selesai.' : 'Sinkronisasi OBE selesai.',
                'result' => $result,
                'finished_at' => now()->toISOString(),
            ]);
            if (!$preview) {
                $this->updateIntegrationStatus($integration, 'success');
            }
        } catch (Throwable $exception) {
            Log::error("Background sync OBE gagal: {$exception->getMessage()}", [
                'integration_id' => $this->integrationId,
                'progress_id' => $this->progressId,
                'exception' => $exception,
            ]);
            $service->updateProgress($this->progressId, [
                'status' => 'failed',
                'phase' => 'failed',
                'progress' => null,
                'message' => $exception instanceof ApiIntegrationSyncException
                    ? $exception->getMessage()
                    : 'Sinkronisasi OBE gagal. Periksa log aplikasi untuk detail teknis.',
                'finished_at' => now()->toISOString(),
            ]);
            $integration = IamApiIntegration::find($this->integrationId);
            if ($integration && !$preview) {
                $this->updateIntegrationStatus($integration, 'failed');
            }
        } finally {
            Cache::restoreLock(ObeCustomApiIntegrationSyncService::lockKeyFor($this->integrationId), $this->lockOwner)->release();
        }
    }

    public function failed(Throwable $exception): void
    {
        $service = app(ObeCustomApiIntegrationSyncService::class);
        Log::error("Worker sync OBE gagal: {$exception->getMessage()}", [
            'integration_id' => $this->integrationId,
            'progress_id' => $this->progressId,
            'exception' => $exception,
        ]);
        $service->updateProgress($this->progressId, [
            'status' => 'failed',
            'phase' => 'failed',
            'progress' => null,
            'message' => 'Worker gagal menjalankan sinkronisasi OBE. Periksa konfigurasi queue worker.',
            'finished_at' => now()->toISOString(),
        ]);
        $integration = IamApiIntegration::find($this->integrationId);
        if ($integration && !filter_var($this->options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->updateIntegrationStatus($integration, 'failed');
        }
        Cache::restoreLock(ObeCustomApiIntegrationSyncService::lockKeyFor($this->integrationId), $this->lockOwner)->release();
    }

    private function updateIntegrationStatus(IamApiIntegration $integration, string $status): void
    {
        $oldValues = $integration->only(['last_synced_at', 'last_status']);
        $integration->update(['last_synced_at' => now(), 'last_status' => $status]);
        try {
            AuditLogService::record(
                module: 'IAM',
                action: 'sync_' . $status,
                tableName: 'iam_api_integrations',
                recordId: $integration->id,
                oldValues: $oldValues,
                newValues: $integration->getChanges(),
                actorId: $this->requestedBy,
            );
        } catch (Throwable) {
            Log::warning('Gagal mencatat audit perubahan status sync OBE.', ['integration_id' => $integration->id]);
        }
    }
}
