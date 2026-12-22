<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tanda tangan digambar (coret) pada templat surat, disimpan sebagai data-URI PNG.
     * Nullable: templat lama tetap mencetak ruang tanda tangan kosong.
     */
    public function up(): void
    {
        Schema::table('spmb_template_surat', function (Blueprint $table) {
            $table->longText('tanda_tangan_gambar')->nullable()->after('nip_penandatangan');
        });
    }

    public function down(): void
    {
        Schema::table('spmb_template_surat', function (Blueprint $table) {
            $table->dropColumn('tanda_tangan_gambar');
        });
    }
};
