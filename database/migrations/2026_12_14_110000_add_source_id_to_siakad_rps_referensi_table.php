<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('siakad_rps_referensi') && !Schema::hasColumn('siakad_rps_referensi', 'source_id')) {
            Schema::table('siakad_rps_referensi', function (Blueprint $table) {
                $table->string('source_id', 100)->nullable()->after('kode');
                $table->unique(['tipe', 'source_id'], 'rps_ref_tipe_source_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('siakad_rps_referensi', 'source_id')) {
            Schema::table('siakad_rps_referensi', function (Blueprint $table) {
                $table->dropUnique('rps_ref_tipe_source_unique');
                $table->dropColumn('source_id');
            });
        }
    }
};
