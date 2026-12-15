<?php

namespace App\Observers\Sikeu;

use App\Models\Sikeu\PencocokanPembayaran;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Log;

class PencocokanPembayaranObserver
{
    private static array $oldValues = [];

    public function created(PencocokanPembayaran $pencocokan): void
    {
        $this->record('create', $pencocokan, null, $pencocokan->only([
            'pembayaran_id',
            'mahasiswa_id',
            'from_tagihan_id',
            'to_tagihan_id',
            'to_detail_tagihan_id',
            'alasan',
            'status',
            'diajukan_oleh',
        ]));
    }

    public function updating(PencocokanPembayaran $pencocokan): void
    {
        self::$oldValues[spl_object_id($pencocokan)] = $pencocokan->getOriginal();
    }

    public function updated(PencocokanPembayaran $pencocokan): void
    {
        $old = array_intersect_key(
            self::$oldValues[spl_object_id($pencocokan)] ?? [],
            $pencocokan->getChanges(),
        );
        unset(self::$oldValues[spl_object_id($pencocokan)]);

        $action = match ($pencocokan->status) {
            'approved' => 'approve',
            'rejected' => 'reject',
            default => 'update',
        };

        $this->record($action, $pencocokan, $old, $pencocokan->getChanges());
    }

    private function record(string $action, PencocokanPembayaran $pencocokan, ?array $old, ?array $new): void
    {
        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: $action,
                tableName: $pencocokan->getTable(),
                recordId: $pencocokan->id,
                oldValues: $old,
                newValues: $new,
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log pencocokan pembayaran: '.$e->getMessage());
        }
    }
}
