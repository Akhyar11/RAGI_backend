<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('simpeg_master_jenis_izin_jam_kerja')
            && ! Schema::hasColumn('simpeg_master_jenis_izin_jam_kerja', 'is_exempt_app_attendance')
        ) {
            Schema::table('simpeg_master_jenis_izin_jam_kerja', function (Blueprint $table) {
                $table->boolean('is_exempt_app_attendance')
                    ->default(false)
                    ->after('tipe_potongan')
                    ->comment('Jika true, izin yang disetujui membebaskan pegawai dari kewajiban absen masuk/pulang via aplikasi.');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('simpeg_master_jenis_izin_jam_kerja')
            && Schema::hasColumn('simpeg_master_jenis_izin_jam_kerja', 'is_exempt_app_attendance')
        ) {
            Schema::table('simpeg_master_jenis_izin_jam_kerja', function (Blueprint $table) {
                $table->dropColumn('is_exempt_app_attendance');
            });
        }
    }
};
