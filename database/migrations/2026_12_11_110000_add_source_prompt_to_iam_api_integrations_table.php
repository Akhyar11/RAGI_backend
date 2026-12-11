<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('iam_api_integrations') && !Schema::hasColumn('iam_api_integrations', 'source_prompt')) {
            Schema::table('iam_api_integrations', function (Blueprint $table) {
                // Prompt serah-terima untuk tim sistem sumber; dimiliki sistem (diisi seeder), bukan input API.
                $table->text('source_prompt')->nullable()->after('expected_schema');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('iam_api_integrations') && Schema::hasColumn('iam_api_integrations', 'source_prompt')) {
            Schema::table('iam_api_integrations', function (Blueprint $table) {
                $table->dropColumn('source_prompt');
            });
        }
    }
};
