<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom sinkronisasi SISTER pada tabel luaran publikasi dan HKI/buku.
     */
    public function up(): void
    {
        Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'sister_id')) {
                $after = Schema::hasColumn('sippm_publikasi_ilmiah', 'sinta_article_id') ? 'sinta_article_id' : 'doi';
                $table->string('sister_id', 64)->nullable()->unique()->after($after);
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'sumber_sinkronisasi')) {
                $afterSync = Schema::hasColumn('sippm_publikasi_ilmiah', 'synced_at') ? 'synced_at' : 'is_verified_lppm';
                $table->string('sumber_sinkronisasi', 30)->nullable()->after($afterSync);
            }
        });

        Schema::table('sippm_hki_dan_buku', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'sister_id')) {
                $table->string('sister_id', 64)->nullable()->unique()->after('is_verified_lppm');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'sumber_sinkronisasi')) {
                $table->string('sumber_sinkronisasi', 30)->nullable()->after('sister_id');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'synced_at')) {
                $table->timestamp('synced_at')->nullable()->after('sumber_sinkronisasi');
            }
        });
    }

    /**
     * Rollback penambahan kolom SISTER pada tabel luaran.
     */
    public function down(): void
    {
        Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table) {
            if (Schema::hasColumn('sippm_publikasi_ilmiah', 'sister_id')) {
                $table->dropUnique(['sister_id']);
                $table->dropColumn('sister_id');
            }
            if (Schema::hasColumn('sippm_publikasi_ilmiah', 'sumber_sinkronisasi')) {
                $table->dropColumn('sumber_sinkronisasi');
            }
        });

        Schema::table('sippm_hki_dan_buku', function (Blueprint $table) {
            if (Schema::hasColumn('sippm_hki_dan_buku', 'sister_id')) {
                $table->dropUnique(['sister_id']);
                $table->dropColumn('sister_id');
            }
            foreach (['sumber_sinkronisasi', 'synced_at'] as $col) {
                if (Schema::hasColumn('sippm_hki_dan_buku', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
