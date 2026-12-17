<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('spmb_keputusan_massal')) {
            return;
        }
        Schema::create('spmb_keputusan_massal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('core_users')->cascadeOnDelete();
            $table->string('aksi', 40);
            $table->text('catatan')->nullable();
            $table->string('status', 20)->default('menunggu')->index();
            $table->unsignedInteger('total');
            $table->unsignedInteger('diproses')->default(0);
            $table->unsignedInteger('berhasil')->default(0);
            $table->unsignedInteger('dilewati')->default(0);
            $table->unsignedInteger('gagal')->default(0);
            $table->json('pendaftaran_ids');
            $table->json('hasil')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spmb_keputusan_massal');
    }
};
