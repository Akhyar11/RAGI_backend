<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sikeu_pencocokan_pembayaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_id')->constrained('sikeu_pembayaran')->restrictOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('siakad_mahasiswa')->restrictOnDelete();
            $table->foreignId('from_tagihan_id')->constrained('sikeu_tagihan_mahasiswa')->restrictOnDelete();
            $table->foreignId('to_tagihan_id')->constrained('sikeu_tagihan_mahasiswa')->restrictOnDelete();
            $table->foreignId('to_detail_tagihan_id')->constrained('sikeu_detail_tagihan')->restrictOnDelete();
            $table->text('alasan');
            $table->string('status', 20)->default('pending');
            $table->foreignId('diajukan_oleh')->constrained('core_users')->restrictOnDelete();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('core_users')->nullOnDelete();
            $table->text('catatan_keputusan')->nullable();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'sikeu_pencocokan_status_created_idx');
            $table->index(['mahasiswa_id', 'created_at'], 'sikeu_pencocokan_mahasiswa_created_idx');
            $table->index(['pembayaran_id', 'status'], 'sikeu_pencocokan_pembayaran_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sikeu_pencocokan_pembayaran');
    }
};
