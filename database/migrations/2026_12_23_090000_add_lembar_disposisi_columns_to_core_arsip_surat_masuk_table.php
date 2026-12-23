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
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'disposisi_catatan_lain')) {
                $table->text('disposisi_catatan_lain')->nullable()->after('disposisi_catatan');
            }
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'lembar_disposisi_path')) {
                $table->string('lembar_disposisi_path')->nullable()->after('file_surat_path');
            }
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'lembar_disposisi_generated_at')) {
                $table->timestamp('lembar_disposisi_generated_at')->nullable()->after('lembar_disposisi_path');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk')) {
            return;
        }

        Schema::table('core_arsip_surat_masuk', function (Blueprint $table) {
            foreach (['lembar_disposisi_generated_at', 'lembar_disposisi_path', 'disposisi_catatan_lain'] as $col) {
                if (Schema::hasColumn('core_arsip_surat_masuk', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
