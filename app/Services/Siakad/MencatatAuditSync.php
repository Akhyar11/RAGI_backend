<?php

namespace App\Services\Siakad;

use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** Audit log untuk data yang dibuat/diubah oleh sync Neo Feeder. */
trait MencatatAuditSync
{
    /** Operator yang memicu sync; di worker tidak ada user login. */
    private ?int $actorId = null;

    /** Simpan model lalu catat perubahannya; kegagalan audit tidak membatalkan sync. */
    private function simpanDenganAudit(Model $model): void
    {
        $lama = $model->exists ? array_intersect_key($model->getRawOriginal(), $model->getDirty()) : null;
        $aksi = $model->exists ? 'update' : 'create';
        $model->save();
        $baru = $model->getChanges() ?: ($aksi === 'create' ? $model->getAttributes() : []);

        if ($baru === []) {
            return;
        }

        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: $aksi,
                tableName: $model->getTable(),
                recordId: $model->getKey(),
                oldValues: $lama,
                newValues: $baru,
                actorId: $this->actorId
            );
        } catch (\Throwable $e) {
            Log::warning('Audit sync Feeder gagal dicatat', ['error' => $e->getMessage()]);
        }
    }
}
