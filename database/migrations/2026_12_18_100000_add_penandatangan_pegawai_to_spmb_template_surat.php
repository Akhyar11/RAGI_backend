<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penandatangan surat dipilih dari pegawai SIMPEG; nama, jabatan, dan NIP/NIDN diambil dari sana.
     * Kolom teks lama (nama/jabatan/nip_penandatangan) tetap sebagai cadangan untuk templat yang belum memilih pegawai.
     */
    public function up(): void
    {
        Schema::table('spmb_template_surat', function (Blueprint $table) {
            $table->foreignId('penandatangan_pegawai_id')->nullable()->after('catatan_kaki')
                ->constrained('simpeg_pegawai')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('spmb_template_surat', function (Blueprint $table) {
            $table->dropConstrainedForeignId('penandatangan_pegawai_id');
        });
    }
};
