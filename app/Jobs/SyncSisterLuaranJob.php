<?php

namespace App\Jobs;

use App\Models\IamApiIntegration;
use App\Services\Sippm\SisterLuaranSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncSisterLuaranJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 3600;

    public function __construct(
        public readonly int $integrationId,
        public readonly string $type,
        public readonly string $progressId,
        public readonly string $lockOwner,
        public readonly ?int $requestedBy = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(SisterLuaranSyncService $syncService): void
    {
        $progressKey = $syncService->progressKey($this->progressId);
        $label = $this->type === SisterLuaranSyncService::TYPE_PUBLIKASI ? 'Publikasi Ilmiah' : 'HKI & Paten';

        try {
            $integration = IamApiIntegration::findOrFail($this->integrationId);
            $this->updateProgress($progressKey, [
                'status' => 'running',
                'phase' => 'starting',
                'message' => "Worker mulai menarik data {$label} SISTER.",
            ]);

            $result = $syncService->runBatchSync(
                $integration,
                $this->type,
                $this->progressId,
                $this->requestedBy
            );

            $this->updateProgress($progressKey, [
                'status' => 'completed',
                'phase' => 'completed',
                'progress' => 100,
                'processed' => $result['dosen_processed'],
                'total' => $result['dosen_total'],
                'message' => "Sinkronisasi {$label} SISTER selesai ({$result['created']} dibuat, {$result['updated']} diperbarui).",
                'result' => $result,
                'finished_at' => now()->toISOString(),
            ]);
        } catch (Throwable $exception) {
            Log::error("Background sync {$this->type} SISTER gagal.", [
                'integration_id' => $this->integrationId,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            $this->updateProgress($progressKey, [
                'status' => 'failed',
                'phase' => 'failed',
                'message' => "Sinkronisasi {$label} SISTER gagal: " . $exception->getMessage(),
                'finished_at' => now()->toISOString(),
            ]);
        } finally {
            Cache::restoreLock($syncService->lockKey($this->type), $this->lockOwner)->release();
        }
    }

    public function failed(Throwable $exception): void
    {
        $syncService = app(SisterLuaranSyncService::class);
        $this->updateProgress($syncService->progressKey($this->progressId), [
            'status' => 'failed',
            'phase' => 'failed',
            'message' => 'Worker gagal menjalankan sinkronisasi SISTER. Periksa konfigurasi queue worker.',
            'finished_at' => now()->toISOString(),
        ]);

        Cache::restoreLock($syncService->lockKey($this->type), $this->lockOwner)->release();
    }

    private function updateProgress(string $progressKey, array $patch): void
    {
        $existing = Cache::get($progressKey, []);
        Cache::put($progressKey, array_merge(is_array($existing) ? $existing : [], $patch), now()->addHours(2));
    }
}
