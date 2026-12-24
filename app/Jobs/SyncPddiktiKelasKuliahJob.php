<?php

namespace App\Jobs;

use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\Siakad\FeederKelasSyncService;

class SyncPddiktiKelasKuliahJob extends AbstractSyncPddiktiJob
{
    protected function service(): QueuedPddiktiSyncService
    {
        return app(FeederKelasSyncService::class);
    }
}
