<?php

namespace App\Jobs;

use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\IAM\NilaiHistorisIntegrationSyncService;

class SyncPddiktiNilaiJob extends AbstractSyncPddiktiJob
{
    protected function service(): QueuedPddiktiSyncService
    {
        return app(NilaiHistorisIntegrationSyncService::class);
    }
}
