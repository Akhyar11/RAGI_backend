<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'sdg_goals')) {
                $table->json('sdg_goals')->nullable()->after('rumpun_ilmu');
            }
        });

        Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'status_verifikasi')) {
                $table->string('status_verifikasi', 20)->default('pending')->after('is_verified_lppm');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'catatan_verifikasi')) {
                $table->text('catatan_verifikasi')->nullable()->after('status_verifikasi');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'verified_by')) {
                $table->foreignId('verified_by')->nullable()->after('catatan_verifikasi')->constrained('core_users')->onDelete('set null');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'sdg_goals')) {
                $table->json('sdg_goals')->nullable()->after('keterangan');
            }
        });

        Schema::table('sippm_hki_dan_buku', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'status_verifikasi')) {
                $table->string('status_verifikasi', 20)->default('pending')->after('is_verified_lppm');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'catatan_verifikasi')) {
                $table->text('catatan_verifikasi')->nullable()->after('status_verifikasi');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'verified_by')) {
                $table->foreignId('verified_by')->nullable()->after('catatan_verifikasi')->constrained('core_users')->onDelete('set null');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'sdg_goals')) {
                $table->json('sdg_goals')->nullable()->after('keterangan');
            }
        });

        // Sinkronkan status_verifikasi awal dari kolom boolean is_verified_lppm
        DB::table('sippm_publikasi_ilmiah')
            ->where('is_verified_lppm', true)
            ->update(['status_verifikasi' => 'verified']);

        DB::table('sippm_hki_dan_buku')
            ->where('is_verified_lppm', true)
            ->update(['status_verifikasi' => 'verified']);
    }

    public function down(): void
    {
        Schema::table('sippm_hki_dan_buku', function (Blueprint $table) {
            if (Schema::hasColumn('sippm_hki_dan_buku', 'verified_by')) {
                $table->dropForeign(['verified_by']);
            }
            $cols = array_values(array_filter(
                ['status_verifikasi', 'catatan_verifikasi', 'verified_by', 'verified_at', 'sdg_goals'],
                fn ($c) => Schema::hasColumn('sippm_hki_dan_buku', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table) {
            if (Schema::hasColumn('sippm_publikasi_ilmiah', 'verified_by')) {
                $table->dropForeign(['verified_by']);
            }
            $cols = array_values(array_filter(
                ['status_verifikasi', 'catatan_verifikasi', 'verified_by', 'verified_at', 'sdg_goals'],
                fn ($c) => Schema::hasColumn('sippm_publikasi_ilmiah', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
            if (Schema::hasColumn('sippm_proposal_kegiatan', 'sdg_goals')) {
                $table->dropColumn('sdg_goals');
            }
        });
    }
};
