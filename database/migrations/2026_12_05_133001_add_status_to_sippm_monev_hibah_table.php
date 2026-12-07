<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sippm_monev_hibah', function (Blueprint $table): void {
            if (! Schema::hasColumn('sippm_monev_hibah', 'status_monev')) {
                $table->string('status_monev', 30)->default('draft')->after('tanggal_monev');
            }
            if (! Schema::hasColumn('sippm_monev_hibah', 'monev_completed_at')) {
                $table->timestamp('monev_completed_at')->nullable()->after('status_monev');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sippm_monev_hibah', function (Blueprint $table): void {
            if (Schema::hasColumn('sippm_monev_hibah', 'monev_completed_at')) {
                $table->dropColumn('monev_completed_at');
            }
            if (Schema::hasColumn('sippm_monev_hibah', 'status_monev')) {
                $table->dropColumn('status_monev');
            }
        });
    }
};
