<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sikeu_setting_tarif')) {
            return;
        }

        if (! Schema::hasColumn('sikeu_setting_tarif', 'jalur_kelas_id')) {
            Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
                $table->foreignId('jalur_kelas_id')
                    ->nullable()
                    ->after('jalur_kelas')
                    ->constrained('sikeu_jalur_kelas')
                    ->nullOnDelete();
            });
        }

        $indexes = collect(Schema::getIndexes('sikeu_setting_tarif'))
            ->pluck('name')
            ->all();

        if (in_array('setting_tarif_unique_combo', $indexes, true)) {
            Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
                $table->dropUnique('setting_tarif_unique_combo');
            });
        }

        if (! in_array('setting_tarif_unique_combo_pk', $indexes, true)) {
            Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
                $table->unique(
                    ['master_biaya_id', 'tahun_angkatan', 'program_studi_id', 'semester', 'jalur_kelas_id', 'program_khusus_id'],
                    'setting_tarif_unique_combo_pk'
                );
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sikeu_setting_tarif')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('sikeu_setting_tarif'))
            ->pluck('name')
            ->all();

        if (in_array('setting_tarif_unique_combo_pk', $indexes, true)) {
            Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
                $table->dropUnique('setting_tarif_unique_combo_pk');
            });
        }

        if (! in_array('setting_tarif_unique_combo', $indexes, true)) {
            Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
                $table->unique(
                    ['master_biaya_id', 'tahun_angkatan', 'program_studi_id', 'semester', 'jalur_kelas'],
                    'setting_tarif_unique_combo'
                );
            });
        }

        if (Schema::hasColumn('sikeu_setting_tarif', 'jalur_kelas_id')) {
            Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
                $table->dropConstrainedForeignId('jalur_kelas_id');
            });
        }
    }
};
