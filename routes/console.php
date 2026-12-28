<?php

use Illuminate\Support\Facades\Artisan;
use App\Console\Commands\InstallModuleCommand;
use App\Console\Commands\InstallDummyModuleCommand;
use App\Console\Commands\InstallProdModuleCommand;

use Illuminate\Support\Facades\Schedule;

$modules = ['sikeu', 'simpeg', 'sippm', 'spmb', 'iam', 'all'];

foreach ($modules as $mod) {
    // 1. php artisan install:{modul} (e.g. php artisan install:sikeu)
    Artisan::command("install:{$mod}", function () use ($mod) {
        $this->call(InstallModuleCommand::class, ['modul' => $mod]);
    })->purpose("Instalasi sekali jalan skema DB & master data modul {$mod}");

    // 2. php artisan install-dummy:{modul} (e.g. php artisan install-dummy:sikeu)
    Artisan::command("install-dummy:{$mod}", function () use ($mod) {
        $this->call(InstallDummyModuleCommand::class, ['modul' => $mod]);
    })->purpose("Instalasi sekali jalan DB, master data, dan sampel data DUMMY untuk modul {$mod}");

    // 3. php artisan install-prod:{modul} (e.g. php artisan install-prod:sikeu)
    Artisan::command("install-prod:{$mod}", function () use ($mod) {
        $this->call(InstallProdModuleCommand::class, ['modul' => $mod]);
    })->purpose("Instalasi sekali jalan DB & master data murni PRODUCTION untuk modul {$mod}");
}

// Flexible space-separated syntax: php artisan module:install {modul=all}
Artisan::command('module:install {modul=all}', function ($modul = 'all') {
    $this->call(InstallModuleCommand::class, ['modul' => $modul]);
})->purpose('Instalasi sekali jalan skema DB & master data modul');

Artisan::command('module:install-dummy {modul=all}', function ($modul = 'all') {
    $this->call(InstallDummyModuleCommand::class, ['modul' => $modul]);
})->purpose('Instalasi sekali jalan DB, master data, dan sampel data DUMMY');

Artisan::command('module:install-prod {modul=all}', function ($modul = 'all') {
    $this->call(InstallProdModuleCommand::class, ['modul' => $modul]);
})->purpose('Instalasi sekali jalan DB & master data murni PRODUCTION');

Schedule::command('sippm:sync-publikasi')->weekly()->onSuccess(function () {
    \Illuminate\Support\Facades\Log::info('Weekly SINTA & Scopus publication sync completed successfully.');
});

// Polling pembayaran H2H BTN Syariah yang terbayar di bridge Go
Schedule::command('sikeu:sync-h2h')->everyFiveMinutes()->withoutOverlapping();

// Tutup otomatis sesi presensi LMS yang jendela waktunya sudah lewat
Schedule::command('lms:tutup-presensi-otomatis')->everyFiveMinutes()->withoutOverlapping();

// Tutup dan nilai sesi CBT SPMB yang melewati batas waktu
Schedule::command('spmb:tutup-cbt-kadaluarsa')->everyFiveMinutes()->withoutOverlapping();

// Pengingat deadline tugas & kuis ke mahasiswa (notifikasi in-app LMS)
Schedule::command('lms:notifikasi-deadline')->dailyAt('07:00')->withoutOverlapping();

// Pengingat harian presensi dosen; berhenti setelah data presensi masuk atau cut-off.
Schedule::command('lms:reminder-presensi-pengajaran')->dailyAt('08:00')->withoutOverlapping();

// Sinkronisasi otomatis log presensi harian ke Rekap Bundle siklus 26 s/d 25
Schedule::call(function () {
    app(\App\Services\Simpeg\PresensiBundleService::class)->autoSyncBundlesFromRealtime();
})->dailyAt('00:05')->name('simpeg-auto-bundle-presensi')->withoutOverlapping();

Schedule::command('helpdesk:bersihkan-lampiran')->hourly()->withoutOverlapping();

// Audit log hanya disimpan sesuai masa retensi (default 7 hari).
Schedule::command('audit:bersihkan')->dailyAt('02:00')->withoutOverlapping();
