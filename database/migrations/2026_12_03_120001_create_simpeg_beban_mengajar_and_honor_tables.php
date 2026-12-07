<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simpeg_beban_mengajar_dosen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dosen_id')
                ->unique()
                ->constrained('siakad_dosen')
                ->cascadeOnDelete();
            $table->decimal('beban_sks_wajib', 4, 2)->default(12.00);
            $table->decimal('tarif_sks_pagi', 12, 2)->default(0);
            $table->decimal('tarif_sks_petang', 12, 2)->default(0);
            $table->decimal('tarif_sks_pagi_gabungan', 12, 2)->default(0);
            $table->decimal('tarif_sks_petang_gabungan', 12, 2)->default(0);
            $table->decimal('tarif_sks_praktikum', 12, 2)->default(0);
            $table->decimal('tarif_transport_harian', 12, 2)->default(0);
            $table->decimal('tunjangan_tambahan', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('core_users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('simpeg_pengajaran_pengecualian_cetak', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tahun_akademik_id')
                ->constrained('siakad_tahun_akademik')
                ->cascadeOnDelete();
            $table->foreignId('program_studi_id')
                ->nullable()
                ->constrained('siakad_program_studi')
                ->cascadeOnDelete();
            $table->foreignId('kelas_id')
                ->nullable()
                ->constrained('siakad_jadwal_kelas')
                ->cascadeOnDelete();
            $table->foreignId('mata_kuliah_id')
                ->nullable()
                ->constrained('siakad_mata_kuliah')
                ->cascadeOnDelete();
            $table->string('keterangan', 255);
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('core_users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['tahun_akademik_id', 'program_studi_id'], 'idx_simpeg_exc_ta_prodi');
        });

        if (Schema::hasTable('siakad_jadwal_kelas') && !Schema::hasColumn('siakad_jadwal_kelas', 'sesi_waktu')) {
            Schema::table('siakad_jadwal_kelas', function (Blueprint $table) {
                $table->string('sesi_waktu', 16)->nullable()->after('jam_selesai');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('siakad_jadwal_kelas') && Schema::hasColumn('siakad_jadwal_kelas', 'sesi_waktu')) {
            Schema::table('siakad_jadwal_kelas', function (Blueprint $table) {
                $table->dropColumn('sesi_waktu');
            });
        }

        Schema::dropIfExists('simpeg_pengajaran_pengecualian_cetak');
        Schema::dropIfExists('simpeg_beban_mengajar_dosen');
    }
};
