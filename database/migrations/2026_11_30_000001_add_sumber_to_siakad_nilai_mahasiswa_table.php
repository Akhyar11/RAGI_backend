<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda asal nilai: 'lokal' (diinput di SIAKAD, termasuk semua baris lama) atau 'pddikti'
 * (ditarik dari Neo Feeder). Dipakai agar sync nilai tidak menimpa nilai lokal dan agar nilai impor
 * (tanpa komponen) tidak dihitung ulang dari komponen yang kosong. Aditif; baris lama otomatis 'lokal'.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('siakad_nilai_mahasiswa')) {
            return;
        }

        Schema::table('siakad_nilai_mahasiswa', function (Blueprint $table) {
            if (!Schema::hasColumn('siakad_nilai_mahasiswa', 'sumber')) {
                $table->string('sumber', 20)->default('lokal')->after('is_final')->index('siakad_nilai_sumber_idx');
            }
            if (!Schema::hasColumn('siakad_nilai_mahasiswa', 'synced_at')) {
                $table->timestamp('synced_at')->nullable()->after('sumber');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('siakad_nilai_mahasiswa')) {
            return;
        }

        Schema::table('siakad_nilai_mahasiswa', function (Blueprint $table) {
            if (Schema::hasColumn('siakad_nilai_mahasiswa', 'sumber')) {
                $table->dropIndex('siakad_nilai_sumber_idx');
                $table->dropColumn('sumber');
            }
            if (Schema::hasColumn('siakad_nilai_mahasiswa', 'synced_at')) {
                $table->dropColumn('synced_at');
            }
        });
    }
};
