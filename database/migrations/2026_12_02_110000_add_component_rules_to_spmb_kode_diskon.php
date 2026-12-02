<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aturan diskon per komponen biaya.
        Schema::create('spmb_kode_diskon_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kode_diskon_id')->constrained('spmb_kode_diskon')->cascadeOnDelete();
            $table->foreignId('komponen_biaya_id')->constrained('spmb_master_komponen_biaya')->cascadeOnDelete();
            $table->string('tipe_diskon', 20)->comment('persen, nominal, atau total_tetap');
            $table->decimal('nilai', 15, 2);
            $table->decimal('maksimum_potongan', 15, 2)->nullable();
            $table->timestamps();

            $table->unique(['kode_diskon_id', 'komponen_biaya_id'], 'spmb_kode_diskon_item_unique');
        });

        // Kolom nilai tunggal lama tidak dipakai lagi.
        Schema::table('spmb_kode_diskon', function (Blueprint $table) {
            $table->string('tipe_diskon', 20)->nullable()->change();
            $table->decimal('nilai', 15, 2)->nullable()->change();
        });

        // Salinan aturan saat diklaim, dipakai lagi ketika tagihan daftar ulang terbit.
        Schema::table('spmb_kode_diskon_penggunaan', function (Blueprint $table) {
            $table->json('aturan')->nullable()->after('nominal_diskon');
        });
    }

    public function down(): void
    {
        Schema::table('spmb_kode_diskon_penggunaan', function (Blueprint $table) {
            $table->dropColumn('aturan');
        });
        Schema::dropIfExists('spmb_kode_diskon_item');
    }
};
