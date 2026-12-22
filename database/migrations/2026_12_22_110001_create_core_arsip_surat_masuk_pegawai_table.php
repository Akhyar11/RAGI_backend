<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk_pegawai')) {
            Schema::create('core_arsip_surat_masuk_pegawai', function (Blueprint $table) {
                $table->id();
                $table->foreignId('surat_masuk_id')
                    ->constrained('core_arsip_surat_masuk')
                    ->onDelete('cascade');
                $table->foreignId('pegawai_id')
                    ->constrained('simpeg_pegawai')
                    ->onDelete('cascade');
                $table->timestamp('dibaca_at')->nullable();
                $table->timestamps();

                $table->unique(['surat_masuk_id', 'pegawai_id'], 'arsip_sm_pegawai_unique');
                $table->index('pegawai_id', 'arsip_sm_pegawai_pegawai_idx');
            });
        }

        // Backfill data disposisi lama (single pegawai) ke tabel pivot
        if (Schema::hasTable('core_arsip_surat_masuk') && Schema::hasTable('core_arsip_surat_masuk_pegawai')) {
            $now = now();
            $existingRows = DB::table('core_arsip_surat_masuk')
                ->whereNotNull('disposisi_pegawai_id')
                ->get(['id', 'disposisi_pegawai_id', 'pegawai_dibaca_at']);

            foreach ($existingRows as $row) {
                DB::table('core_arsip_surat_masuk_pegawai')->updateOrInsert(
                    [
                        'surat_masuk_id' => $row->id,
                        'pegawai_id' => $row->disposisi_pegawai_id,
                    ],
                    [
                        'dibaca_at' => $row->pegawai_dibaca_at,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('core_arsip_surat_masuk_pegawai');
    }
};
