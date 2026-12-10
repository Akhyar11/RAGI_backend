<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk')) {
            return;
        }

        Schema::table('core_arsip_surat_masuk', function (Blueprint $table) {
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'nama_acara')) {
                $table->string('nama_acara', 255)->nullable()->after('perihal');
            }
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'tanggal_acara')) {
                $table->date('tanggal_acara')->nullable()->after('nama_acara');
            }
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'jam_mulai_acara')) {
                $table->time('jam_mulai_acara')->nullable()->after('tanggal_acara');
            }
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'jam_selesai_acara')) {
                $table->time('jam_selesai_acara')->nullable()->after('jam_mulai_acara');
            }
            if (! Schema::hasColumn('core_arsip_surat_masuk', 'lokasi_acara')) {
                $table->string('lokasi_acara', 255)->nullable()->after('jam_selesai_acara');
            }

            $table->index(
                ['disposisi_pegawai_id', 'tanggal_acara', 'status_disposisi'],
                'arsip_sm_pegawai_acara_idx'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk')) {
            return;
        }

        Schema::table('core_arsip_surat_masuk', function (Blueprint $table) {
            try {
                $table->dropIndex('arsip_sm_pegawai_acara_idx');
            } catch (\Throwable) {
                // Index mungkin belum ada
            }

            foreach (['lokasi_acara', 'jam_selesai_acara', 'jam_mulai_acara', 'tanggal_acara', 'nama_acara'] as $col) {
                if (Schema::hasColumn('core_arsip_surat_masuk', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
