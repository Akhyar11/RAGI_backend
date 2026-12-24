<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siakad_feeder_kelas', function (Blueprint $table) {
            // { mahasiswa_id: id_registrasi_mahasiswa } yang sudah ada di kelas Feeder.
            $table->json('peserta_feeder')->nullable()->after('dosen_feeder');
            $table->timestamp('peserta_synced_at')->nullable()->after('peserta_feeder');
        });
    }

    public function down(): void
    {
        Schema::table('siakad_feeder_kelas', fn (Blueprint $table) => $table->dropColumn(['peserta_feeder', 'peserta_synced_at']));
    }
};
