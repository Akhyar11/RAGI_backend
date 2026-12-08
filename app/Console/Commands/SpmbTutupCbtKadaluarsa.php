<?php

namespace App\Console\Commands;

use App\Services\Spmb\SpmbCbtRunnerService;
use Illuminate\Console\Command;

class SpmbTutupCbtKadaluarsa extends Command
{
    protected $signature = 'spmb:tutup-cbt-kadaluarsa';

    protected $description = 'Menutup dan menilai sesi ujian CBT SPMB yang melewati batas waktu';

    public function handle(SpmbCbtRunnerService $runner): int
    {
        $this->info("{$runner->tutupAttemptKadaluarsa()} sesi CBT kedaluwarsa ditutup.");

        return self::SUCCESS;
    }
}
