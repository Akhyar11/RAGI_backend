<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'file_form_penilaian_path')) {
                $table->string('file_form_penilaian_path', 255)->nullable()->after('file_proposal');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'penilai_lppm_user_id')) {
                $table->unsignedBigInteger('penilai_lppm_user_id')->nullable()->after('file_form_penilaian_path');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'penilai_lppm_nama')) {
                $table->string('penilai_lppm_nama', 150)->nullable()->after('penilai_lppm_user_id');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'tgl_penilaian_lppm')) {
                $table->date('tgl_penilaian_lppm')->nullable()->after('penilai_lppm_nama');
            }
        });

        Schema::table('sippm_pengumuman_hibah', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_pengumuman_hibah', 'jenis_pengumuman')) {
                $table->string('jenis_pengumuman', 50)->default('penerimaan')->after('periode_id');
            }
            if (! Schema::hasColumn('sippm_pengumuman_hibah', 'program_studi_id')) {
                $table->unsignedBigInteger('program_studi_id')->nullable()->after('jenis_pengumuman');
            }
            if (! Schema::hasColumn('sippm_pengumuman_hibah', 'jenis_kegiatan')) {
                $table->string('jenis_kegiatan', 50)->nullable()->after('program_studi_id');
            }
            if (! Schema::hasColumn('sippm_pengumuman_hibah', 'tgl_batas_revisi')) {
                $table->date('tgl_batas_revisi')->nullable()->after('tgl_tutup_proposal');
            }
            if (! Schema::hasColumn('sippm_pengumuman_hibah', 'lampiran_proposal_ids')) {
                $table->json('lampiran_proposal_ids')->nullable()->after('lampiran_jadwal');
            }
        });

        // Seed 6 kriteria standar Form Penilaian Usulan LPPM (skala skor 1-7) jika belum ada
        $hasAdminRubrik = DB::table('sippm_rubrik_indikator')
            ->where('tipe_reviewer', 'admin')
            ->whereNull('deleted_at')
            ->exists();

        if (! $hasAdminRubrik) {
            $now = now();
            $criteria = [
                ['nama_indikator' => 'Analisis Situasi dan Permasalahan', 'bobot' => 20, 'deskripsi' => 'Kejelasan identifikasi masalah mitra dan urgensi kegiatan.'],
                ['nama_indikator' => 'Solusi Permasalahan', 'bobot' => 15, 'deskripsi' => 'Ketepatan dan inovasi solusi yang ditawarkan terhadap persoalan.'],
                ['nama_indikator' => 'Metode Pelaksanaan', 'bobot' => 20, 'deskripsi' => 'Kejelasan tahapan, metode pendekatan, dan keterlibatan mitra.'],
                ['nama_indikator' => 'Luaran dan Target Capaian', 'bobot' => 15, 'deskripsi' => 'Kesesuaian rencana luaran wajib dan target capaian kegiatan.'],
                ['nama_indikator' => 'Justifikasi Anggaran', 'bobot' => 10, 'deskripsi' => 'Kewajaran rincian biaya dengan kebutuhan pelaksanaan kegiatan.'],
                ['nama_indikator' => 'Gambaran Iptek pada Mitra', 'bobot' => 20, 'deskripsi' => 'Dampak transfer teknologi/iptek dan keberlanjutan pada mitra.'],
            ];

            foreach ($criteria as $item) {
                DB::table('sippm_rubrik_indikator')->insert([
                    'tipe_reviewer' => 'admin',
                    'nama_indikator' => $item['nama_indikator'],
                    'deskripsi' => $item['deskripsi'],
                    'bobot' => $item['bobot'],
                    'skor_minimal_default' => 4,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
            foreach (['file_form_penilaian_path', 'penilai_lppm_user_id', 'penilai_lppm_nama', 'tgl_penilaian_lppm'] as $col) {
                if (Schema::hasColumn('sippm_proposal_kegiatan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sippm_pengumuman_hibah', function (Blueprint $table) {
            foreach (['jenis_pengumuman', 'program_studi_id', 'jenis_kegiatan', 'tgl_batas_revisi', 'lampiran_proposal_ids'] as $col) {
                if (Schema::hasColumn('sippm_pengumuman_hibah', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
