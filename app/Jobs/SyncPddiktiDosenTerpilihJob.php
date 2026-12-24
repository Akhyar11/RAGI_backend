<?php

namespace App\Jobs;

use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\Siakad\FeederDosenSyncService;

class SyncPddiktiDosenTerpilihJob extends AbstractSyncPddiktiJob
{
    protected function service(): QueuedPddiktiSyncService
    {
        return app(FeederDosenSyncService::class);
    }
}
