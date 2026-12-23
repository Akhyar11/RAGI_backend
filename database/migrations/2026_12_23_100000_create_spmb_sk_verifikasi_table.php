<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spmb_sk_verifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pendaftaran_id')->constrained('spmb_pendaftaran_calon_mhs')->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->json('snapshot');
            $table->char('hash_isi', 64);
            $table->char('signature', 64);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['pendaftaran_id', 'hash_isi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spmb_sk_verifikasi');
    }
};
