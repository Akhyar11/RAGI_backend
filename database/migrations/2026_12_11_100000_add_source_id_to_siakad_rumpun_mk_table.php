<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('siakad_rumpun_mk') && !Schema::hasColumn('siakad_rumpun_mk', 'source_id')) {
            Schema::table('siakad_rumpun_mk', function (Blueprint $table) {
                // Identitas stabil dari sistem sumber (custom API sync OBE).
                $table->string('source_id', 100)->nullable()->unique()->after('kode_rumpun');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('siakad_rumpun_mk') && Schema::hasColumn('siakad_rumpun_mk', 'source_id')) {
            Schema::table('siakad_rumpun_mk', function (Blueprint $table) {
                $table->dropUnique(['source_id']);
                $table->dropColumn('source_id');
            });
        }
    }
};
