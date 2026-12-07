<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siakad_pertemuan', function (Blueprint $table) {
            if (!Schema::hasColumn('siakad_pertemuan', 'dosen_pengajar_id')) {
                $table->foreignId('dosen_pengajar_id')
                    ->nullable()
                    ->after('kelas_id')
                    ->constrained('siakad_dosen')
                    ->nullOnDelete();
                $table->index(['kelas_id', 'dosen_pengajar_id'], 'idx_pertemuan_kelas_dosen_pengajar');
            }
        });
    }

    public function down(): void
    {
        Schema::table('siakad_pertemuan', function (Blueprint $table) {
            if (Schema::hasColumn('siakad_pertemuan', 'dosen_pengajar_id')) {
                $table->dropIndex('idx_pertemuan_kelas_dosen_pengajar');
                $table->dropConstrainedForeignId('dosen_pengajar_id');
            }
        });
    }
};
