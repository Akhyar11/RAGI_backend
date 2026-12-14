<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('siakad_cpmk_prodi') && !Schema::hasColumn('siakad_cpmk_prodi', 'source_id')) {
            Schema::table('siakad_cpmk_prodi', function (Blueprint $table) {
                $table->string('source_id', 100)->nullable()->unique()->after('kode_cpmk');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('siakad_cpmk_prodi', 'source_id')) {
            Schema::table('siakad_cpmk_prodi', function (Blueprint $table) {
                $table->dropUnique(['source_id']);
                $table->dropColumn('source_id');
            });
        }
    }
};
