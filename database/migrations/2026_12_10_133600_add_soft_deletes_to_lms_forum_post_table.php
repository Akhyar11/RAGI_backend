<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('lms_forum_post')) {
            return;
        }

        Schema::table('lms_forum_post', function (Blueprint $table) {
            if (!Schema::hasColumn('lms_forum_post', 'deleted_by')) {
                $table->foreignId('deleted_by')->nullable()->after('isi')->constrained('core_users')->nullOnDelete();
            }
            if (!Schema::hasColumn('lms_forum_post', 'deleted_by_name')) {
                $table->string('deleted_by_name', 100)->nullable()->after('deleted_by');
            }
            if (!Schema::hasColumn('lms_forum_post', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('lms_forum_post')) {
            return;
        }

        Schema::table('lms_forum_post', function (Blueprint $table) {
            if (Schema::hasColumn('lms_forum_post', 'deleted_by')) {
                $table->dropForeign(['deleted_by']);
                $table->dropColumn('deleted_by');
            }
            if (Schema::hasColumn('lms_forum_post', 'deleted_by_name')) {
                $table->dropColumn('deleted_by_name');
            }
            if (Schema::hasColumn('lms_forum_post', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
