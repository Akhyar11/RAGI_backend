<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spmb_cbt_kategori')) {
            Schema::create('spmb_cbt_kategori', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 30)->nullable();
                $table->string('nama', 100);
                $table->text('deskripsi')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['is_active', 'nama']);
            });
        }

        if (! Schema::hasTable('spmb_cbt_soal')) {
            Schema::create('spmb_cbt_soal', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kategori_id')
                    ->nullable()
                    ->constrained('spmb_cbt_kategori')
                    ->nullOnDelete();
                $table->enum('tipe_soal', ['pilihan_ganda', 'isian_singkat', 'uraian'])->default('pilihan_ganda');
                $table->enum('tingkat_kesulitan', ['mudah', 'sedang', 'sukar'])->default('sedang');
                $table->decimal('bobot', 6, 2)->default(10);
                $table->text('pertanyaan');
                $table->string('gambar_path')->nullable();
                $table->text('kunci_jawaban')->nullable();
                $table->text('pembahasan')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('dibuat_oleh')
                    ->nullable()
                    ->constrained('core_users')
                    ->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['kategori_id', 'tipe_soal', 'is_active'], 'idx_cbt_soal_filter');
            });
        }

        if (! Schema::hasTable('spmb_cbt_soal_opsi')) {
            Schema::create('spmb_cbt_soal_opsi', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cbt_soal_id')
                    ->constrained('spmb_cbt_soal')
                    ->cascadeOnDelete();
                $table->text('teks');
                $table->string('gambar_path')->nullable();
                $table->boolean('is_benar')->default(false);
                $table->integer('urutan')->default(0);
                $table->timestamps();

                $table->index(['cbt_soal_id', 'urutan']);
            });
        }

        if (! Schema::hasTable('spmb_cbt_ujian')) {
            Schema::create('spmb_cbt_ujian', function (Blueprint $table) {
                $table->id();
                $table->string('kode_ujian', 60)->unique();
                $table->string('judul', 255);
                $table->text('deskripsi')->nullable();
                $table->foreignId('gelombang_id')
                    ->nullable()
                    ->constrained('spmb_gelombang_penerimaan')
                    ->nullOnDelete();
                $table->foreignId('jalur_masuk_id')
                    ->nullable()
                    ->constrained('spmb_jalur_masuk')
                    ->nullOnDelete();
                $table->foreignId('program_studi_id')
                    ->nullable()
                    ->constrained('siakad_program_studi')
                    ->nullOnDelete();
                $table->foreignId('tahun_akademik_id')
                    ->nullable()
                    ->constrained('siakad_tahun_akademik')
                    ->nullOnDelete();
                $table->timestamp('dibuka_at')->nullable();
                $table->timestamp('ditutup_at')->nullable();
                $table->integer('durasi_menit')->default(60);
                $table->integer('maks_percobaan')->default(1);
                $table->boolean('acak_soal')->default(true);
                $table->boolean('acak_opsi')->default(true);
                $table->boolean('tampilkan_hasil_ke_peserta')->default(false);
                $table->string('mode_peserta', 30)->default('semua_pendaftar');
                $table->string('syarat_status_pendaftaran', 40)->nullable();
                $table->boolean('wajib_lunas_pendaftaran')->default(false);
                $table->decimal('nilai_ambang_lulus', 6, 2)->nullable();
                $table->decimal('nilai_ambang_beasiswa', 6, 2)->nullable();
                $table->string('status', 20)->default('draft');
                $table->foreignId('dibuat_oleh')
                    ->nullable()
                    ->constrained('core_users')
                    ->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'gelombang_id', 'jalur_masuk_id'], 'idx_cbt_ujian_scope');
            });
        }

        if (! Schema::hasTable('spmb_cbt_ujian_soal')) {
            Schema::create('spmb_cbt_ujian_soal', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cbt_ujian_id')
                    ->constrained('spmb_cbt_ujian')
                    ->cascadeOnDelete();
                $table->foreignId('cbt_soal_id')
                    ->constrained('spmb_cbt_soal')
                    ->cascadeOnDelete();
                $table->integer('urutan')->default(0);
                $table->decimal('bobot_override', 6, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['cbt_ujian_id', 'cbt_soal_id'], 'uq_cbt_ujian_soal');
                $table->index(['cbt_ujian_id', 'is_active', 'urutan'], 'idx_cbt_ujian_soal_aktif');
            });
        }

        if (! Schema::hasTable('spmb_cbt_peserta')) {
            Schema::create('spmb_cbt_peserta', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cbt_ujian_id')
                    ->constrained('spmb_cbt_ujian')
                    ->cascadeOnDelete();
                $table->foreignId('pendaftaran_id')
                    ->constrained('spmb_pendaftaran_calon_mhs')
                    ->cascadeOnDelete();
                $table->string('status_undangan', 30)->default('diundang');
                $table->string('catatan', 255)->nullable();
                $table->foreignId('ditugaskan_oleh')
                    ->nullable()
                    ->constrained('core_users')
                    ->nullOnDelete();
                $table->timestamps();

                $table->unique(['cbt_ujian_id', 'pendaftaran_id'], 'uq_cbt_peserta');
            });
        }

        if (! Schema::hasTable('spmb_cbt_attempt')) {
            Schema::create('spmb_cbt_attempt', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cbt_ujian_id')
                    ->constrained('spmb_cbt_ujian')
                    ->cascadeOnDelete();
                $table->foreignId('pendaftaran_id')
                    ->constrained('spmb_pendaftaran_calon_mhs')
                    ->cascadeOnDelete();
                $table->foreignId('user_id')
                    ->constrained('core_users')
                    ->cascadeOnDelete();
                $table->integer('attempt_ke')->default(1);
                $table->timestamp('started_at');
                $table->timestamp('deadline_at')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->integer('durasi_detik')->default(0);
                $table->string('status', 20)->default('berlangsung');
                $table->json('urutan_soal_ids')->nullable();
                $table->integer('jumlah_benar')->default(0);
                $table->integer('jumlah_salah')->default(0);
                $table->decimal('nilai_akhir', 6, 2)->nullable();
                $table->json('skor_per_kategori')->nullable();
                $table->string('rekomendasi_hasil', 60)->nullable();
                $table->boolean('butuh_penilaian_manual')->default(false);
                $table->text('catatan_panitia')->nullable();
                $table->foreignId('dievaluasi_oleh')
                    ->nullable()
                    ->constrained('core_users')
                    ->nullOnDelete();
                $table->timestamp('dievaluasi_at')->nullable();
                $table->timestamps();

                $table->index(['cbt_ujian_id', 'pendaftaran_id'], 'idx_cbt_attempt_ujian_pendaftar');
                $table->index(['user_id', 'status'], 'idx_cbt_attempt_user_status');
            });
        }

        if (! Schema::hasTable('spmb_cbt_jawaban')) {
            Schema::create('spmb_cbt_jawaban', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attempt_id')
                    ->constrained('spmb_cbt_attempt')
                    ->cascadeOnDelete();
                $table->foreignId('cbt_ujian_soal_id')
                    ->nullable()
                    ->constrained('spmb_cbt_ujian_soal')
                    ->nullOnDelete();
                $table->foreignId('cbt_soal_id')
                    ->constrained('spmb_cbt_soal')
                    ->cascadeOnDelete();
                $table->foreignId('opsi_dipilih_id')
                    ->nullable()
                    ->constrained('spmb_cbt_soal_opsi')
                    ->nullOnDelete();
                $table->text('jawaban_teks')->nullable();
                $table->boolean('is_ragu')->default(false);
                $table->boolean('is_benar')->nullable();
                $table->decimal('skor_diperoleh', 6, 2)->default(0);
                $table->text('catatan_koreksi')->nullable();
                $table->timestamps();

                $table->unique(['attempt_id', 'cbt_soal_id'], 'uq_cbt_jawaban_attempt_soal');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('spmb_cbt_jawaban');
        Schema::dropIfExists('spmb_cbt_attempt');
        Schema::dropIfExists('spmb_cbt_peserta');
        Schema::dropIfExists('spmb_cbt_ujian_soal');
        Schema::dropIfExists('spmb_cbt_ujian');
        Schema::dropIfExists('spmb_cbt_soal_opsi');
        Schema::dropIfExists('spmb_cbt_soal');
        Schema::dropIfExists('spmb_cbt_kategori');
    }
};
