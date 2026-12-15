<?php

namespace App\Console\Commands;

use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Console\Command;

class HelpdeskBersihkanLampiran extends Command
{
    protected $signature = 'helpdesk:bersihkan-lampiran';

    protected $description = 'Hapus lampiran chat pengaduan yang melewati masa simpan';

    public function handle(HelpdeskService $service): int
    {
        $this->info("{$service->bersihkanLampiran()} lampiran dihapus.");

        return self::SUCCESS;
    }
}
