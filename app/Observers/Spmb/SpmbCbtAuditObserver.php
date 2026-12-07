<?php

namespace App\Observers\Spmb;

use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class SpmbCbtAuditObserver
{
    public function created(Model $model): void
    {
        $this->record('create', $model, null, $model->toArray());
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);
        if ($changes === []) {
            return;
        }
        $oldValues = array_intersect_key($model->getRawOriginal(), $changes);
        $this->record('update', $model, $oldValues, $changes);
    }

    public function deleting(Model $model): void
    {
        $this->record('delete', $model, $model->getRawOriginal(), null);
    }

    private function record(string $action, Model $model, ?array $oldValues, ?array $newValues): void
    {
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: $action,
                tableName: $model->getTable(),
                recordId: (int) $model->getKey(),
                oldValues: $oldValues,
                newValues: $newValues,
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log CBT SPMB: '.$e->getMessage());
        }
    }
}
