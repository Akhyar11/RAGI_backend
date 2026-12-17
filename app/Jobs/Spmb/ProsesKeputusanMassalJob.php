<?php

namespace App\Jobs\Spmb;

use App\Models\Spmb\KeputusanMassal;
use App\Services\Spmb\SpmbKeputusanMassalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use App\Services\AuditLogService;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProsesKeputusanMassalJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 3600;

    public function __construct(public int $paketId)
    {
        $this->onQueue('spmb');
    }

    public function handle(SpmbKeputusanMassalService $service): void
    {
        $paket = KeputusanMassal::find($this->paketId);
        // Hanya paket yang belum dijalankan; mencegah pemrosesan ganda bila job terkirim dua kali.
        if (! $paket || $paket->status !== KeputusanMassal::STATUS_MENUNGGU) {
            return;
        }
        $service->jalankan($paket);
    }

    public function failed(\Throwable $e): void
    {
        // Rincian teknis hanya ke log server; klien menerima pesan umum.
        Log::error("Keputusan massal SPMB (paket {$this->paketId}) gagal: {$e->getMessage()}");
        $paket = KeputusanMassal::find($this->paketId);
        if (! $paket) {
            return;
        }
        $lama = $paket->getOriginal();
        $paket->update([
            'status' => KeputusanMassal::STATUS_GAGAL,
            'error' => 'Terjadi kesalahan saat memproses paket. Hubungi admin sistem.',
            'selesai_at' => now(),
        ]);
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'update',
                tableName: $paket->getTable(),
                recordId: $paket->id,
                oldValues: $lama,
                newValues: $paket->getChanges(),
                actorId: (int) $paket->user_id
            );
        } catch (\Throwable $audit) {
            Log::warning('Gagal mencatat audit log kegagalan keputusan massal: ' . $audit->getMessage());
        }
    }
}
