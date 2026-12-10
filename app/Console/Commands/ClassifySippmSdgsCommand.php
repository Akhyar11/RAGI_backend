<?php

namespace App\Console\Commands;

use App\Services\Sippm\SdgClassifierService;
use Illuminate\Console\Command;

class ClassifySippmSdgsCommand extends Command
{
    protected $signature = 'sippm:classify-sdgs {--force : Hitung ulang seluruh record meskipun sdg_goals sudah terisi}';

    protected $description = 'Menjalankan klasifikasi otomatis awal SDGs (1-17) pada Proposal, Publikasi Ilmiah, dan HKI/Paten SIPPM.';

    public function handle(SdgClassifierService $classifier): int
    {
        $force = (bool) $this->option('force');
        $stats = $classifier->backfillMissing($force);

        $this->info(sprintf(
            'Klasifikasi SDGs selesai: %d proposal, %d publikasi, %d HKI/buku diperbarui.',
            $stats['proposal_updated'],
            $stats['publikasi_updated'],
            $stats['hki_updated']
        ));

        return self::SUCCESS;
    }
}
