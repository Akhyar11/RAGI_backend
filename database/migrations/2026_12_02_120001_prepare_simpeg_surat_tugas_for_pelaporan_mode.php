<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('simpeg_surat_tugas')) {
            return;
        }

        Schema::table('simpeg_surat_tugas', function (Blueprint $table) {
            if (! Schema::hasColumn('simpeg_surat_tugas', 'mode')) {
                $table->string('mode', 20)->default('pengajuan')->after('id')->index();
            }

            // Relaksasi kolom logistik perjalanan agar mode pelaporan mandiri tidak wajib mengisi detail keberangkatan/armada
            $table->unsignedBigInteger('jenis_transportasi_id')->nullable()->change();
            $table->string('tempat_berangkat', 255)->nullable()->default('Kampus')->change();
            $table->date('tanggal_berangkat')->nullable()->change();
            $table->date('tanggal_kembali')->nullable()->change();
            $table->text('maksud_tujuan')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('simpeg_surat_tugas')) {
            return;
        }

        Schema::table('simpeg_surat_tugas', function (Blueprint $table) {
            if (Schema::hasColumn('simpeg_surat_tugas', 'mode')) {
                $table->dropIndex(['mode']);
                $table->dropColumn('mode');
            }
        });
    }
};
