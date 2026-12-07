<?php

namespace App\Console\Commands;

use App\Services\AuditLogService;
use App\Services\IAM\ApiIntegrationService;
use App\Services\IAM\SisterSdmIntegrationSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncSisterSdmCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simpeg:sync-sister-sdm {--dry-run : Pratinjau pencocokan tanpa menulis ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi ID SISTER (sister_id_sdm) dari /referensi/sdm ke tabel simpeg_pegawai';

    /**
     * Execute the console command.
     */
    public function handle(SisterSdmIntegrationSyncService $syncService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $integration = ApiIntegrationService::get(SisterSdmIntegrationSyncService::INTEGRATION_KEY);

        if (! $integration) {
            $this->error("Integrasi '" . SisterSdmIntegrationSyncService::INTEGRATION_KEY . "' belum terdaftar. Jalankan IamApiIntegrationSeeder terlebih dahulu.");

            return self::FAILURE;
        }

        $this->info($dryRun
            ? '🔍 Menjalankan pratinjau sinkronisasi ID SDM SISTER (dry-run)...'
            : '🚀 Memulai sinkronisasi ID SDM SISTER ke simpeg_pegawai...');

        try {
            $result = $syncService->sync($integration, preview: $dryRun);
        } catch (Throwable $e) {
            $this->error('❌ Sinkronisasi gagal: ' . $e->getMessage());

            return self::FAILURE;
        }

        if (! $dryRun) {
            $integration->update([
                'last_synced_at' => now(),
                'last_status' => 'success',
            ]);

            try {
                AuditLogService::record(
                    module: 'SIMPEG',
                    action: 'SYNC_SISTER_SDM',
                    tableName: 'simpeg_pegawai',
                    recordId: null,
                    oldValues: null,
                    newValues: [
                        'source_total' => $result['source_total'],
                        'updated' => $result['updated'],
                        'unchanged' => $result['unchanged'],
                        'unmatched_or_conflicted' => $result['unmatched_or_conflicted'],
                        'simpeg_unlinked_count' => $result['simpeg_unlinked_count'],
                    ]
                );
            } catch (Throwable $e) {
                Log::warning('Gagal mencatat audit log simpeg:sync-sister-sdm: ' . $e->getMessage());
            }
        }

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Mode', $dryRun ? 'Dry-Run (Pratinjau)' : 'Terapkan ke Database'],
                ['Total SDM SISTER Dibaca', $result['source_total']],
                [$dryRun ? 'Kandidat Diperbarui' : 'Pegawai Diperbarui', $result['updated']],
                ['Sudah Sinkron (Unchanged)', $result['unchanged']],
                ['Dilewati (Tidak Cocok / Konflik)', $result['unmatched_or_conflicted']],
                ['Pegawai SIMPEG Belum Tertaut SISTER', $result['simpeg_unlinked_count']],
            ]
        );

        return self::SUCCESS;
    }
}
