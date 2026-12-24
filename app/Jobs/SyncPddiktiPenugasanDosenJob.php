<?php

namespace App\Jobs;

use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\Siakad\FeederPenugasanSyncService;

class SyncPddiktiPenugasanDosenJob extends AbstractSyncPddiktiJob
{
    protected function service(): QueuedPddiktiSyncService
    {
        return app(FeederPenugasanSyncService::class);
    }
}
