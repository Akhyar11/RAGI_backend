<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sikeu_pencocokan_pembayaran', function (Blueprint $table) {
            // Calon mahasiswa belum punya baris di siakad_mahasiswa.
            $table->unsignedBigInteger('mahasiswa_id')->nullable()->change();
            $table->foreignId('calon_mahasiswa_id')->nullable()->after('mahasiswa_id')
                ->constrained('spmb_pendaftaran_calon_mhs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sikeu_pencocokan_pembayaran', function (Blueprint $table) {
            // mahasiswa_id dibiarkan nullable agar data calon tidak menggagalkan rollback.
            $table->dropConstrainedForeignId('calon_mahasiswa_id');
        });
    }
};
