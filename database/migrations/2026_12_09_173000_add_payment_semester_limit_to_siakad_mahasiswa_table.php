<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siakad_mahasiswa', function (Blueprint $table) {
            if (! Schema::hasColumn('siakad_mahasiswa', 'batas_semester_bayar')) {
                $table->unsignedSmallInteger('batas_semester_bayar')
                    ->nullable()
                    ->after('kelompok_ukt')
                    ->comment('Batas maksimal semester yang diizinkan Keuangan untuk dibayar mandiri (null = ikuti semester berjalan)');
            }
            if (! Schema::hasColumn('siakad_mahasiswa', 'izinkan_bayar_mendatang')) {
                $table->boolean('izinkan_bayar_mendatang')
                    ->default(false)
                    ->after('batas_semester_bayar')
                    ->comment('Jika true, mahasiswa boleh melihat & membayar komponen semester mendatang lebih awal');
            }
        });
    }

    public function down(): void
    {
        Schema::table('siakad_mahasiswa', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('siakad_mahasiswa', 'izinkan_bayar_mendatang')) {
                $drop[] = 'izinkan_bayar_mendatang';
            }
            if (Schema::hasColumn('siakad_mahasiswa', 'batas_semester_bayar')) {
                $drop[] = 'batas_semester_bayar';
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
