<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', '/simpeg/cuti')
            ->update([
                'name' => 'Pengajuan Izin Kerja',
                'updated_at' => now(),
            ]);

        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', '/simpeg/presensi')
            ->update([
                'name' => 'Presensi Pegawai',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', '/simpeg/cuti')
            ->update([
                'name' => 'Cuti & Izin Kerja',
                'updated_at' => now(),
            ]);

        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', '/simpeg/presensi')
            ->update([
                'name' => 'Presensi & Absensi',
                'updated_at' => now(),
            ]);
    }
};
