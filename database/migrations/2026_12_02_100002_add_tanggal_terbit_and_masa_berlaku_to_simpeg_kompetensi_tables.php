<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('simpeg_sertifikasi_dosen')) {
            Schema::table('simpeg_sertifikasi_dosen', function (Blueprint $table) {
                if (! Schema::hasColumn('simpeg_sertifikasi_dosen', 'tanggal_terbit')) {
                    $table->date('tanggal_terbit')->nullable()->after('tahun_sertifikasi');
                }
                if (! Schema::hasColumn('simpeg_sertifikasi_dosen', 'masa_berlaku')) {
                    $table->date('masa_berlaku')->nullable()->after('tanggal_terbit');
                }
            });
        }

        if (Schema::hasTable('simpeg_riwayat_tes')) {
            Schema::table('simpeg_riwayat_tes', function (Blueprint $table) {
                if (! Schema::hasColumn('simpeg_riwayat_tes', 'tanggal_terbit')) {
                    $table->date('tanggal_terbit')->nullable()->after('tahun');
                }
            });
        }

        if (Schema::hasTable('simpeg_riwayat_pelatihan')) {
            Schema::table('simpeg_riwayat_pelatihan', function (Blueprint $table) {
                if (! Schema::hasColumn('simpeg_riwayat_pelatihan', 'tanggal_terbit')) {
                    $table->date('tanggal_terbit')->nullable()->after('tanggal_selesai');
                }
                if (! Schema::hasColumn('simpeg_riwayat_pelatihan', 'masa_berlaku')) {
                    $table->date('masa_berlaku')->nullable()->after('tanggal_terbit');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('simpeg_sertifikasi_dosen')) {
            Schema::table('simpeg_sertifikasi_dosen', function (Blueprint $table) {
                if (Schema::hasColumn('simpeg_sertifikasi_dosen', 'masa_berlaku')) {
                    $table->dropColumn('masa_berlaku');
                }
                if (Schema::hasColumn('simpeg_sertifikasi_dosen', 'tanggal_terbit')) {
                    $table->dropColumn('tanggal_terbit');
                }
            });
        }

        if (Schema::hasTable('simpeg_riwayat_tes')) {
            Schema::table('simpeg_riwayat_tes', function (Blueprint $table) {
                if (Schema::hasColumn('simpeg_riwayat_tes', 'tanggal_terbit')) {
                    $table->dropColumn('tanggal_terbit');
                }
            });
        }

        if (Schema::hasTable('simpeg_riwayat_pelatihan')) {
            Schema::table('simpeg_riwayat_pelatihan', function (Blueprint $table) {
                if (Schema::hasColumn('simpeg_riwayat_pelatihan', 'masa_berlaku')) {
                    $table->dropColumn('masa_berlaku');
                }
                if (Schema::hasColumn('simpeg_riwayat_pelatihan', 'tanggal_terbit')) {
                    $table->dropColumn('tanggal_terbit');
                }
            });
        }
    }
};
