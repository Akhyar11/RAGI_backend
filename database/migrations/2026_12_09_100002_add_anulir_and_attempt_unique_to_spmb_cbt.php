<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gagal bila sudah ada attempt kembar: periksa dan bereskan datanya lebih dulu.
        Schema::table('spmb_cbt_attempt', function (Blueprint $table) {
            $table->unique(['cbt_ujian_id', 'pendaftaran_id', 'attempt_ke'], 'uq_cbt_attempt_ke');
        });

        Schema::table('spmb_cbt_ujian_soal', function (Blueprint $table) {
            $table->timestamp('dianulir_at')->nullable();
            $table->text('alasan_anulir')->nullable();
            $table->unsignedBigInteger('dianulir_oleh')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('spmb_cbt_ujian_soal', function (Blueprint $table) {
            $table->dropColumn(['dianulir_at', 'alasan_anulir', 'dianulir_oleh']);
        });

        Schema::table('spmb_cbt_attempt', function (Blueprint $table) {
            // Index biasa dipertahankan lebih dulu agar foreign key tetap punya index.
            $table->dropUnique('uq_cbt_attempt_ke');
        });
    }
};
