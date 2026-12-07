<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sippm_master_tipe_mitra', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 50)->nullable()->unique();
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sippm_master_jenis_mitra', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 50)->nullable()->unique();
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sippm_master_kategori_luaran', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 50)->nullable()->unique();
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sippm_master_jenis_luaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kategori_luaran_id')
                ->constrained('sippm_master_kategori_luaran')
                ->cascadeOnDelete();
            $table->string('kode', 50)->nullable();
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['kategori_luaran_id', 'is_active']);
        });

        Schema::create('sippm_master_sumber_dana', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 50)->nullable()->unique();
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sippm_master_template_dokumen', function (Blueprint $table) {
            $table->id();
            $table->string('jenis_kegiatan', 30)->index(); // penelitian | pengabdian
            $table->string('tipe_dokumen', 30)->default('proposal')->index(); // proposal | laporan
            $table->string('nama', 150);
            $table->string('kategori', 100)->nullable();
            $table->string('file_path', 255);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sippm_master_template_dokumen');
        Schema::dropIfExists('sippm_master_sumber_dana');
        Schema::dropIfExists('sippm_master_jenis_luaran');
        Schema::dropIfExists('sippm_master_kategori_luaran');
        Schema::dropIfExists('sippm_master_jenis_mitra');
        Schema::dropIfExists('sippm_master_tipe_mitra');
    }
};
