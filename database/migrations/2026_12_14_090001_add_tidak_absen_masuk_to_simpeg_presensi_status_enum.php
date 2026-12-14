<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(
            "ALTER TABLE simpeg_presensi_pegawai MODIFY status_kehadiran " .
            "ENUM('hadir','terlambat','menunggu_approval','ditolak','izin','sakit','dinas','alfa','tidak_absen_masuk') " .
            "NOT NULL DEFAULT 'hadir'"
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(
            "ALTER TABLE simpeg_presensi_pegawai MODIFY status_kehadiran " .
            "ENUM('hadir','terlambat','menunggu_approval','ditolak','izin','sakit','dinas','alfa') " .
            "NOT NULL DEFAULT 'hadir'"
        );
    }
};
