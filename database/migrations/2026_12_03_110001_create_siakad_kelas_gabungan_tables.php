<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('siakad_kelas_gabungan_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tahun_akademik_id')
                ->constrained('siakad_tahun_akademik')
                ->cascadeOnDelete();
            $table->string('kode_grup', 40);
            $table->string('nama_grup', 120);
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('core_users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tahun_akademik_id', 'kode_grup'], 'idx_gabungan_ta_kode');
        });

        Schema::create('siakad_kelas_gabungan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')
                ->constrained('siakad_kelas_gabungan_groups')
                ->cascadeOnDelete();
            $table->foreignId('kelas_id')
                ->constrained('siakad_jadwal_kelas')
                ->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['group_id', 'kelas_id'], 'uq_gabungan_group_kelas');
            $table->index('kelas_id', 'idx_gabungan_item_kelas');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('siakad_kelas_gabungan_items');
        Schema::dropIfExists('siakad_kelas_gabungan_groups');
    }
};
