<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('iam_api_integrations') && !Schema::hasColumn('iam_api_integrations', 'display_module')) {
            Schema::table('iam_api_integrations', function (Blueprint $table) {
                // Kode modul (core_modules.code) untuk badge di UI bila berbeda dari modul induk integrasi.
                $table->string('display_module', 50)->nullable()->after('module');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('iam_api_integrations', 'display_module')) {
            Schema::table('iam_api_integrations', function (Blueprint $table) {
                $table->dropColumn('display_module');
            });
        }
    }
};
