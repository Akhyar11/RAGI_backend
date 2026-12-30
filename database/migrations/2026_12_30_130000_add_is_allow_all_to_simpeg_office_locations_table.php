<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('simpeg_office_locations')
            && ! Schema::hasColumn('simpeg_office_locations', 'is_allow_all')
        ) {
            Schema::table('simpeg_office_locations', function (Blueprint $table) {
                $table->boolean('is_allow_all')
                    ->default(true)
                    ->after('is_active')
                    ->comment('Jika true, semua pengguna/pegawai aktif boleh presensi di lokasi ini; jika false, hanya pegawai terpilih.');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('simpeg_office_locations')
            && Schema::hasColumn('simpeg_office_locations', 'is_allow_all')
        ) {
            Schema::table('simpeg_office_locations', function (Blueprint $table) {
                $table->dropColumn('is_allow_all');
            });
        }
    }
};
