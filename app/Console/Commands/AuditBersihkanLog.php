<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\AuditLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AuditBersihkanLog extends Command
{
    protected $signature = 'audit:bersihkan';

    protected $description = 'Hapus permanen audit log yang lebih tua dari masa simpan (config audit.retention_days).';

    public function handle(): int
    {
        $days = (int) config('audit.retention_days');
        if ($days < 1) {
            $this->info('Retensi audit log nonaktif; tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $batas = now()->subDays($days);
        $total = 0;
        // Bertahap agar tabel tidak terkunci lama saat pembersihan pertama.
        do {
            $ids = AuditLog::query()->where('created_at', '<', $batas)->orderBy('id')->limit(1000)->pluck('id');
            $total += AuditLog::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        // Penghapusan log sendiri wajib berjejak: satu entri ringkasan per pembersihan.
        if ($total > 0) {
            $ringkasan = ['jumlah_dihapus' => $total, 'batas_waktu' => $batas->toDateTimeString(), 'retensi_hari' => $days];
            try {
                AuditLogService::record(module: 'IAM', action: 'delete', tableName: (new AuditLog)->getTable(), newValues: $ringkasan);
            } catch (\Throwable $exception) {
                Log::warning('Gagal mencatat audit pembersihan log: '.$exception->getMessage(), $ringkasan);
            }
        }
        Log::info("Audit log dibersihkan: {$total} baris lebih tua dari {$days} hari dihapus.");
        $this->info("{$total} audit log dihapus.");

        return self::SUCCESS;
    }
}
