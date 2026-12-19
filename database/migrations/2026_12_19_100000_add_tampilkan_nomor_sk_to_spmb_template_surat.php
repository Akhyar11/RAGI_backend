<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Templat dapat menyembunyikan nomor SK: SK terbit tanpa permohonan nomor ke Arsip dan baris nomor tidak dicetak.
     * Default true agar perilaku templat yang sudah ada tidak berubah.
     */
    public function up(): void
    {
        Schema::table('spmb_template_surat', function (Blueprint $table) {
            $table->boolean('tampilkan_nomor_sk')->default(true)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('spmb_template_surat', function (Blueprint $table) {
            $table->dropColumn('tampilkan_nomor_sk');
        });
    }
};
