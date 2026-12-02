<?php

use App\Models\IamApiIntegration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = (new IamApiIntegration())->getTable();

        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            if (!Schema::hasColumn($tableName, 'required_permission')) {
                $table->string('required_permission', 100)->nullable()->after('key');
            }

            if (!Schema::hasColumn($tableName, 'sync_handler')) {
                $table->string('sync_handler', 100)->nullable()->after('required_permission');
            }
        });
    }

    public function down(): void
    {
        $tableName = (new IamApiIntegration())->getTable();

        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            $dropColumns = [];
            if (Schema::hasColumn($tableName, 'sync_handler')) {
                $dropColumns[] = 'sync_handler';
            }
            if (Schema::hasColumn($tableName, 'required_permission')) {
                $dropColumns[] = 'required_permission';
            }

            if ($dropColumns !== []) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
