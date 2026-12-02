<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('simpeg_jabatan_fungsional_akademik')) {
            return;
        }

        if (! Schema::hasColumn('simpeg_jabatan_fungsional_akademik', 'urutan')) {
            Schema::table('simpeg_jabatan_fungsional_akademik', function (Blueprint $table) {
                $table->unsignedInteger('urutan')->default(0)->after('golongan_pangkat_id')->index();
            });

            // Inisialisasi urutan awal berdasarkan angka_kredit_min & id agar data eksisting langsung rapi
            $ids = DB::table('simpeg_jabatan_fungsional_akademik')
                ->orderByRaw('COALESCE(angka_kredit_min, 0) asc')
                ->orderBy('id', 'asc')
                ->pluck('id');

            foreach ($ids as $index => $id) {
                DB::table('simpeg_jabatan_fungsional_akademik')
                    ->where('id', $id)
                    ->update(['urutan' => $index + 1]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('simpeg_jabatan_fungsional_akademik')) {
            return;
        }

        if (Schema::hasColumn('simpeg_jabatan_fungsional_akademik', 'urutan')) {
            Schema::table('simpeg_jabatan_fungsional_akademik', function (Blueprint $table) {
                $table->dropIndex(['urutan']);
                $table->dropColumn('urutan');
            });
        }
    }
};
