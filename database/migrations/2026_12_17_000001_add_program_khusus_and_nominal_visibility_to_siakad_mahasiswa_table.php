<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siakad_mahasiswa', function (Blueprint $table) {
            if (!Schema::hasColumn('siakad_mahasiswa', 'program_khusus_id')) {
                $table->foreignId('program_khusus_id')
                    ->nullable()
                    ->after('jenis_pendaftaran')
                    ->constrained('siakad_program_khusus')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('siakad_mahasiswa', 'is_nominal_hidden')) {
                $table->boolean('is_nominal_hidden')
                    ->default(false)
                    ->after('program_khusus_id')
                    ->comment('Sembunyikan nominal tagihan & riwayat pembayaran di portal mahasiswa');
            }
        });
    }

    public function down(): void
    {
        Schema::table('siakad_mahasiswa', function (Blueprint $table) {
            if (Schema::hasColumn('siakad_mahasiswa', 'is_nominal_hidden')) {
                $table->dropColumn('is_nominal_hidden');
            }
            if (Schema::hasColumn('siakad_mahasiswa', 'program_khusus_id')) {
                $table->dropConstrainedForeignId('program_khusus_id');
            }
        });
    }
};
