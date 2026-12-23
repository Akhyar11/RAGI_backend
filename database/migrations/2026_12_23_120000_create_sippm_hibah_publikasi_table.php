<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sippm_hibah_publikasi')) {
            Schema::create('sippm_hibah_publikasi', function (Blueprint $table) {
                $table->id();
                $table->string('kode_pengajuan', 60)->unique();
                $table->string('jenis_hibah', 30); // syarat_lk_gb | kewajiban_lk
                $table->foreignId('pegawai_id')->constrained('simpeg_pegawai')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('core_users')->onDelete('cascade');
                $table->foreignId('publikasi_id')->constrained('sippm_publikasi_ilmiah')->onDelete('restrict');

                $table->string('judul_publikasi_snapshot', 500);
                $table->string('indexing_snapshot', 50);
                $table->string('jabatan_fungsional_snapshot', 100);

                $table->string('dokumen_pendukung_path')->nullable();
                $table->string('dokumen_pendukung_nama', 255)->nullable();
                $table->text('catatan_pengusul')->nullable();

                $table->string('status', 30)->default('menunggu_verifikasi'); // menunggu_verifikasi | disetujui | ditolak | cair
                $table->decimal('nominal_disetujui', 15, 2)->nullable();
                $table->text('catatan_verifikasi')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('core_users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->unsignedSmallInteger('tahun_disetujui')->nullable();

                $table->foreignId('sikeu_pengajuan_id')->nullable()->constrained('sikeu_pengajuan_pencairan_kas')->nullOnDelete();
                $table->date('tgl_cair')->nullable();
                $table->string('bukti_transfer_path')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index(['pegawai_id', 'jenis_hibah', 'status'], 'sippm_hp_pegawai_jenis_status_idx');
                $table->index(['publikasi_id', 'status'], 'sippm_hp_pub_status_idx');
                $table->index(['jenis_hibah', 'status', 'created_at'], 'sippm_hp_jenis_status_created_idx');
                $table->index(['pegawai_id', 'jenis_hibah', 'tahun_disetujui'], 'sippm_hp_cooldown_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sippm_hibah_publikasi');
    }
};
