<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('siakad_mahasiswa') && ! Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar')) {
            Schema::table('siakad_mahasiswa', function (Blueprint $table) {
                $table->string('h2h_kode_bayar', 30)
                    ->nullable()
                    ->unique()
                    ->after('nim')
                    ->comment('Nomor pendaftaran / kode bayar numerik untuk H2H BTN Syariah (tanpa prefix 13)');
            });
        }

        if (Schema::hasTable('spmb_pendaftaran_calon_mhs') && ! Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar')) {
            Schema::table('spmb_pendaftaran_calon_mhs', function (Blueprint $table) {
                $table->string('h2h_kode_bayar', 30)
                    ->nullable()
                    ->unique()
                    ->after('no_pendaftaran')
                    ->comment('Kode bayar numerik untuk H2H BTN Syariah (tanpa prefix 01/13)');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('spmb_pendaftaran_calon_mhs') && Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar')) {
            Schema::table('spmb_pendaftaran_calon_mhs', function (Blueprint $table) {
                $table->dropUnique(['h2h_kode_bayar']);
                $table->dropColumn('h2h_kode_bayar');
            });
        }

        if (Schema::hasTable('siakad_mahasiswa') && Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar')) {
            Schema::table('siakad_mahasiswa', function (Blueprint $table) {
                $table->dropUnique(['h2h_kode_bayar']);
                $table->dropColumn('h2h_kode_bayar');
            });
        }
    }
};
