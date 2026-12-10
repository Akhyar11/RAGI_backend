<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom dokumen pelengkap (proposal, laporan, pendukung) dan keterangan
     * pada tabel sippm_publikasi_ilmiah dan sippm_hki_dan_buku.
     */
    public function up(): void
    {
        Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'file_proposal_path')) {
                $table->string('file_proposal_path', 255)->nullable()->after('file_artikel');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'file_laporan_path')) {
                $table->string('file_laporan_path', 255)->nullable()->after('file_proposal_path');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'file_pendukung_path')) {
                $table->string('file_pendukung_path', 255)->nullable()->after('file_laporan_path');
            }
            if (! Schema::hasColumn('sippm_publikasi_ilmiah', 'keterangan')) {
                $table->text('keterangan')->nullable()->after('file_pendukung_path');
            }
        });

        Schema::table('sippm_hki_dan_buku', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'file_proposal_path')) {
                $table->string('file_proposal_path', 255)->nullable()->after('file_sertifikat_buku');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'file_laporan_path')) {
                $table->string('file_laporan_path', 255)->nullable()->after('file_proposal_path');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'file_pendukung_path')) {
                $table->string('file_pendukung_path', 255)->nullable()->after('file_laporan_path');
            }
            if (! Schema::hasColumn('sippm_hki_dan_buku', 'keterangan')) {
                $table->text('keterangan')->nullable()->after('file_pendukung_path');
            }
        });
    }

    /**
     * Rollback penambahan kolom dokumen pelengkap pada tabel luaran.
     */
    public function down(): void
    {
        Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table) {
            foreach (['file_proposal_path', 'file_laporan_path', 'file_pendukung_path', 'keterangan'] as $col) {
                if (Schema::hasColumn('sippm_publikasi_ilmiah', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sippm_hki_dan_buku', function (Blueprint $table) {
            foreach (['file_proposal_path', 'file_laporan_path', 'file_pendukung_path', 'keterangan'] as $col) {
                if (Schema::hasColumn('sippm_hki_dan_buku', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
