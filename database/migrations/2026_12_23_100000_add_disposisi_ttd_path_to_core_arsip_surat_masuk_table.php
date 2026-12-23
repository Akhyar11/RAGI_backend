<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk')) {
            return;
        }

        Schema::table('core_arsip_surat_masuk', function (Blueprint $table) {
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'disposisi_ttd_path')) {
                $table->string('disposisi_ttd_path')->nullable()->after('disposisi_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk')) {
            return;
        }

        Schema::table('core_arsip_surat_masuk', function (Blueprint $table) {
            if (Schema::hasColumn('core_arsip_surat_masuk', 'disposisi_ttd_path')) {
                $table->dropColumn('disposisi_ttd_path');
            }
        });
    }
};
