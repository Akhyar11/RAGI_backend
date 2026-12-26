<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sikeu_h2h_request_logs')) {
            return;
        }

        Schema::create('sikeu_h2h_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 30)->nullable()->index();
            $table->string('kode_bank', 20)->nullable();
            $table->string('kode_biller', 20)->nullable();
            $table->string('kode_channel', 50)->nullable();
            $table->string('kode_terminal', 50)->nullable();
            $table->string('nomor_pembayaran', 60)->nullable()->index();
            $table->string('id_tagihan', 40)->nullable()->index();
            $table->string('id_transaksi', 100)->nullable()->index();
            $table->string('nomor_jurnal_pembukuan', 100)->nullable();
            $table->unsignedBigInteger('tagihan_id')->nullable()->index();
            $table->unsignedSmallInteger('http_status')->default(200);
            $table->string('rc', 10)->nullable()->index();
            $table->string('msg', 255)->nullable();
            $table->string('outcome', 30)->default('success')->index();
            $table->string('ip_address', 45)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sikeu_h2h_request_logs');
    }
};
