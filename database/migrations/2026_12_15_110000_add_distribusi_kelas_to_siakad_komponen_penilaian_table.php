<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Komponen penilaian bisa melekat pada (distribusi mengajar, kelas) tanpa jadwal kuliah,
     * satu baris per aktivitas mingguan RPS.
     */
    public function up(): void
    {
        Schema::table('siakad_komponen_penilaian', function (Blueprint $table) {
            $table->unsignedBigInteger('kelas_id')->nullable()->change();
            $table->unsignedBigInteger('distribusi_mengajar_id')->nullable()->after('kelas_id');
            $table->unsignedBigInteger('master_kelas_id')->nullable()->after('distribusi_mengajar_id');
            $table->unsignedBigInteger('rps_mingguan_id')->nullable()->after('sub_cpmk_id');
            $table->text('uraian_penilaian')->nullable()->after('teknik_penilaian');
            $table->index(['distribusi_mengajar_id', 'master_kelas_id'], 'komponen_distribusi_kelas_index');
        });
    }

    public function down(): void
    {
        Schema::table('siakad_komponen_penilaian', function (Blueprint $table) {
            $table->dropIndex('komponen_distribusi_kelas_index');
            $table->dropColumn(['distribusi_mengajar_id', 'master_kelas_id', 'rps_mingguan_id', 'uraian_penilaian']);
        });
    }
};
