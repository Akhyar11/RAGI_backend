<?php

use App\Models\Siakad\Kelas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = (new Kelas())->getTable();
        if (!Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName) {
            if (!Schema::hasColumn($tableName, 'source_id')) {
                $table->string('source_id', 100)->nullable()->unique("{$tableName}_source_id_unique")->after('id_feeder');
            }
        });
    }

    public function down(): void
    {
        $tableName = (new Kelas())->getTable();
        if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'source_id')) {
            return;
        }

        $indexName = "{$tableName}_source_id_unique";
        if (Schema::hasIndex($tableName, $indexName)) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->dropUnique($indexName);
            });
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->dropColumn('source_id');
        });
    }
};
