<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Urutkan menu di bawah Manajemen Proposal (#proposal_sippm):
        //    1. Daftar Proposal
        //    2. Evaluasi Reviewer
        //    3. Pengumuman Hibah
        //    4. Kontrak Penelitian
        //    5. Pencairan Dana
        $proposalParent = DB::table('core_menus')->where('url', '#proposal_sippm')->first();
        if ($proposalParent) {
            $orderMap = [
                '/sippm/proposal' => 1,
                '/sippm/reviewer' => 2,
                '/sippm/pengumuman' => 3,
                '/sippm/kontrak' => 4,
                '/sippm/pencairan' => 5,
            ];

            foreach ($orderMap as $url => $orderIndex) {
                DB::table('core_menus')
                    ->where('url', $url)
                    ->update([
                        'parent_id' => $proposalParent->id,
                        'order_index' => $orderIndex,
                        'updated_at' => now(),
                    ]);
            }
        }

        // 2. Kolom tambahan pada sippm_kontrak_kegiatan untuk metadata kontrak & scan upload
        Schema::table('sippm_kontrak_kegiatan', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_kontrak_kegiatan', 'pihak_pertama_nama')) {
                $table->string('pihak_pertama_nama', 150)->nullable()->after('file_kontrak');
            }
            if (! Schema::hasColumn('sippm_kontrak_kegiatan', 'pihak_pertama_nidn')) {
                $table->string('pihak_pertama_nidn', 50)->nullable()->after('pihak_pertama_nama');
            }
            if (! Schema::hasColumn('sippm_kontrak_kegiatan', 'direktur_nama')) {
                $table->string('direktur_nama', 150)->nullable()->after('pihak_pertama_nidn');
            }
            if (! Schema::hasColumn('sippm_kontrak_kegiatan', 'direktur_nidn')) {
                $table->string('direktur_nidn', 50)->nullable()->after('direktur_nama');
            }
            if (! Schema::hasColumn('sippm_kontrak_kegiatan', 'tgl_kontrak')) {
                $table->date('tgl_kontrak')->nullable()->after('direktur_nidn');
            }
            if (! Schema::hasColumn('sippm_kontrak_kegiatan', 'tgl_upload_scan')) {
                $table->timestamp('tgl_upload_scan')->nullable()->after('status_spk');
            }
        });
    }

    public function down(): void
    {
        $proposalParent = DB::table('core_menus')->where('url', '#proposal_sippm')->first();
        if ($proposalParent) {
            $orderMap = [
                '/sippm/proposal' => 1,
                '/sippm/reviewer' => 2,
                '/sippm/kontrak' => 3,
                '/sippm/pencairan' => 4,
                '/sippm/pengumuman' => 5,
            ];

            foreach ($orderMap as $url => $orderIndex) {
                DB::table('core_menus')
                    ->where('url', $url)
                    ->update(['parent_id' => $proposalParent->id, 'order_index' => $orderIndex]);
            }
        }

        Schema::table('sippm_kontrak_kegiatan', function (Blueprint $table) {
            foreach ([
                'pihak_pertama_nama',
                'pihak_pertama_nidn',
                'direktur_nama',
                'direktur_nidn',
                'tgl_kontrak',
                'tgl_upload_scan',
            ] as $col) {
                if (Schema::hasColumn('sippm_kontrak_kegiatan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
