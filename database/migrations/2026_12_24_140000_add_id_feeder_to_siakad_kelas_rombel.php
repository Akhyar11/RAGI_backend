<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Satu jadwal gabungan menjadi satu kelas Feeder per rombel; ID tiap kelas disimpan di sini. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('siakad_kelas_rombel', 'id_feeder')) {
            Schema::table('siakad_kelas_rombel', fn (Blueprint $t) => $t->string('id_feeder', 100)->nullable()->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('siakad_kelas_rombel', 'id_feeder')) {
            Schema::table('siakad_kelas_rombel', fn (Blueprint $t) => $t->dropColumn('id_feeder'));
        }
    }
};
