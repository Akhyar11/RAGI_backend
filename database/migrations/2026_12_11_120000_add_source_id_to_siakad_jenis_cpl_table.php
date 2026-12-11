<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('siakad_jenis_cpl') && !Schema::hasColumn('siakad_jenis_cpl', 'source_id')) {
            Schema::table('siakad_jenis_cpl', function (Blueprint $table) {
                // Identitas stabil dari sistem sumber (custom API sync OBE).
                $table->string('source_id', 100)->nullable()->unique()->after('kode_jenis');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('siakad_jenis_cpl') && Schema::hasColumn('siakad_jenis_cpl', 'source_id')) {
            Schema::table('siakad_jenis_cpl', function (Blueprint $table) {
                $table->dropUnique(['source_id']);
                $table->dropColumn('source_id');
            });
        }
    }
};
