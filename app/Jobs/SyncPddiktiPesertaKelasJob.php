<?php

namespace App\Jobs;

use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\Siakad\FeederPesertaSyncService;

class SyncPddiktiPesertaKelasJob extends AbstractSyncPddiktiJob
{
    protected function service(): QueuedPddiktiSyncService
    {
        return app(FeederPesertaSyncService::class);
    }
}
