<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('sippm_standar_iku5_prodi', function (Blueprint $table) use ($driver) {
            if ($driver !== 'sqlite') {
                $table->dropForeign(['unit_kerja_id']);
            }
            $table->dropUnique(['unit_kerja_id', 'tahun_akademik']);
        });

        Schema::table('sippm_standar_iku5_prodi', function (Blueprint $table) use ($driver) {
            $table->unsignedBigInteger('unit_kerja_id')->nullable()->change();
            if ($driver !== 'sqlite') {
                $table->foreign('unit_kerja_id')
                    ->references('id')
                    ->on('simpeg_unit_kerja')
                    ->onDelete('set null');
            }

            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'program_studi_id')) {
                $table->foreignId('program_studi_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('siakad_program_studi')
                    ->onDelete('cascade');
            }
            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'target_hibah_dikti')) {
                $table->integer('target_hibah_dikti')->default(0)->after('target_buku_isbn');
            }
            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'target_hibah_internal')) {
                $table->integer('target_hibah_internal')->default(0)->after('target_hibah_dikti');
            }
            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'min_capaian_iku')) {
                $table->integer('min_capaian_iku')->default(100)->after('target_hibah_internal');
            }
            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'updated_by')) {
                $table->foreignId('updated_by')
                    ->nullable()
                    ->after('min_capaian_iku')
                    ->constrained('core_users')
                    ->onDelete('set null');
            }

            $table->unique(['program_studi_id', 'tahun_akademik'], 'sippm_iku5_prodi_tahun_unique');
        });
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('sippm_standar_iku5_prodi', function (Blueprint $table) use ($driver) {
            $table->dropUnique('sippm_iku5_prodi_tahun_unique');
            if (Schema::hasColumn('sippm_standar_iku5_prodi', 'updated_by')) {
                if ($driver !== 'sqlite') {
                    $table->dropForeign(['updated_by']);
                }
                $table->dropColumn('updated_by');
            }
            foreach (['min_capaian_iku', 'target_hibah_internal', 'target_hibah_dikti'] as $col) {
                if (Schema::hasColumn('sippm_standar_iku5_prodi', $col)) {
                    $table->dropColumn($col);
                }
            }
            if (Schema::hasColumn('sippm_standar_iku5_prodi', 'program_studi_id')) {
                if ($driver !== 'sqlite') {
                    $table->dropForeign(['program_studi_id']);
                }
                $table->dropColumn('program_studi_id');
            }
        });
    }
};
