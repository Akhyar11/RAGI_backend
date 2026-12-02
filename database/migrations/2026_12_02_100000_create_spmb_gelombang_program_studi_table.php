<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu gelombang dapat dipetakan ke banyak prodi; tanpa baris = berlaku untuk semua prodi.
        Schema::create('spmb_gelombang_program_studi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gelombang_id')->constrained('spmb_gelombang_penerimaan')->cascadeOnDelete();
            $table->foreignId('program_studi_id')->constrained('siakad_program_studi')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['gelombang_id', 'program_studi_id'], 'spmb_gelombang_prodi_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spmb_gelombang_program_studi');
    }
};
