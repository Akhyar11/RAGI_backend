<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
            if (!Schema::hasColumn('sikeu_setting_tarif', 'program_khusus_id')) {
                $table->foreignId('program_khusus_id')
                    ->nullable()
                    ->after('jalur_kelas')
                    ->constrained('siakad_program_khusus')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sikeu_setting_tarif', function (Blueprint $table) {
            if (Schema::hasColumn('sikeu_setting_tarif', 'program_khusus_id')) {
                $table->dropConstrainedForeignId('program_khusus_id');
            }
        });
    }
};
