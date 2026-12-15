<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_helpdesk_pesan', function (Blueprint $table) {
            // Waktu aplikasi penerima mengambil pesan (centang dua), sebelum dibaca.
            $table->timestamp('diterima_at')->nullable()->after('lampiran_dihapus_at');
        });
    }

    public function down(): void
    {
        Schema::table('core_helpdesk_pesan', fn (Blueprint $table) => $table->dropColumn('diterima_at'));
    }
};
