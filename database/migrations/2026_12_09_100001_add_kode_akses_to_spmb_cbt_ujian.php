<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('spmb_cbt_ujian', 'kode_akses')) {
            return;
        }

        Schema::table('spmb_cbt_ujian', function (Blueprint $table) {
            $table->string('kode_akses', 12)->nullable()->unique()->after('kode_ujian');
        });

        foreach (DB::table('spmb_cbt_ujian')->pluck('id') as $id) {
            DB::table('spmb_cbt_ujian')->where('id', $id)->update(['kode_akses' => Str::upper(Str::random(6))]);
        }
    }

    public function down(): void
    {
        Schema::table('spmb_cbt_ujian', function (Blueprint $table) {
            $table->dropUnique(['kode_akses']);
            $table->dropColumn('kode_akses');
        });
    }
};
