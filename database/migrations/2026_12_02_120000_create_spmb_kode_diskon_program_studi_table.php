<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tanpa baris = kode berlaku untuk semua prodi.
        Schema::create('spmb_kode_diskon_program_studi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kode_diskon_id')->constrained('spmb_kode_diskon')->cascadeOnDelete();
            $table->foreignId('program_studi_id')->constrained('siakad_program_studi')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['kode_diskon_id', 'program_studi_id'], 'spmb_kode_diskon_prodi_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spmb_kode_diskon_program_studi');
    }
};
