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
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'jenis_kegiatan')) {
                $table->string('jenis_kegiatan', 30)->default('penelitian')->after('kode_proposal')->index();
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'program_studi_id')) {
                $table->unsignedBigInteger('program_studi_id')->nullable()->after('ketua_pegawai_id')->index();
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'tgl_mulai')) {
                $table->date('tgl_mulai')->nullable()->after('anggaran_disetujui');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'tgl_selesai')) {
                $table->date('tgl_selesai')->nullable()->after('tgl_mulai');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'tempat_pengabdian')) {
                $table->string('tempat_pengabdian', 255)->nullable()->after('tgl_selesai');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'alamat_pengabdian')) {
                $table->text('alamat_pengabdian')->nullable()->after('tempat_pengabdian');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'provinsi')) {
                $table->string('provinsi', 120)->nullable()->after('alamat_pengabdian');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'kabupaten_kota')) {
                $table->string('kabupaten_kota', 120)->nullable()->after('provinsi');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'kecamatan')) {
                $table->string('kecamatan', 120)->nullable()->after('kabupaten_kota');
            }
            if (! Schema::hasColumn('sippm_proposal_kegiatan', 'kelurahan_desa')) {
                $table->string('kelurahan_desa', 120)->nullable()->after('kecamatan');
            }

            $table->unsignedBigInteger('skema_id')->nullable()->change();
            $table->string('rumpun_ilmu', 150)->nullable()->change();
            $table->string('file_proposal', 255)->nullable()->change();
        });

        // Backfill jenis_kegiatan dari skema terkait jika sudah ada data
        if (Schema::hasTable('sippm_skema_kegiatan')) {
            $proposals = DB::table('sippm_proposal_kegiatan')
                ->whereNotNull('skema_id')
                ->select('id', 'skema_id')
                ->get();

            $skemaTipeMap = DB::table('sippm_skema_kegiatan')->pluck('tipe', 'id');

            foreach ($proposals as $row) {
                $tipe = $skemaTipeMap[$row->skema_id] ?? null;
                if (in_array($tipe, ['penelitian', 'pengabdian'], true)) {
                    DB::table('sippm_proposal_kegiatan')
                        ->where('id', $row->id)
                        ->update(['jenis_kegiatan' => $tipe]);
                }
            }
        }

        Schema::table('sippm_anggota_kegiatan', function (Blueprint $table) {
            $table->string('jenis_tim', 50)->default('dosen')->change();

            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'nim_mahasiswa')) {
                $table->string('nim_mahasiswa', 50)->nullable()->after('mahasiswa_id');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'nama_mahasiswa')) {
                $table->string('nama_mahasiswa', 255)->nullable()->after('nim_mahasiswa');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'program_studi_id')) {
                $table->unsignedBigInteger('program_studi_id')->nullable()->after('nama_mahasiswa');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'nik_eksternal')) {
                $table->string('nik_eksternal', 50)->nullable()->after('nidn_eksternal');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'alamat_eksternal')) {
                $table->text('alamat_eksternal')->nullable()->after('instansi_eksternal');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'email_eksternal')) {
                $table->string('email_eksternal', 150)->nullable()->after('alamat_eksternal');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'telepon_eksternal')) {
                $table->string('telepon_eksternal', 30)->nullable()->after('email_eksternal');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'whatsapp_eksternal')) {
                $table->string('whatsapp_eksternal', 30)->nullable()->after('telepon_eksternal');
            }
            if (! Schema::hasColumn('sippm_anggota_kegiatan', 'file_ktm_path')) {
                $table->string('file_ktm_path', 255)->nullable()->after('whatsapp_eksternal');
            }
        });

        Schema::create('sippm_proposal_mitra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('sippm_proposal_kegiatan')->cascadeOnDelete();
            $table->foreignId('tipe_mitra_id')->nullable()->constrained('sippm_master_tipe_mitra')->nullOnDelete();
            $table->foreignId('jenis_mitra_id')->nullable()->constrained('sippm_master_jenis_mitra')->nullOnDelete();
            $table->string('nama_mitra', 255);
            $table->string('nama_pimpinan', 255)->nullable();
            $table->string('jabatan_pimpinan', 150)->nullable();
            $table->text('alamat_mitra')->nullable();
            $table->decimal('jarak_mitra_pt', 8, 2)->nullable();
            $table->string('kontribusi_pendanaan', 255)->nullable();
            $table->text('bidang_masalah')->nullable();
            $table->string('file_surat_permintaan_path', 255)->nullable();
            $table->string('file_surat_pernyataan_path', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('sippm_proposal_luaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('sippm_proposal_kegiatan')->cascadeOnDelete();
            $table->foreignId('kategori_luaran_id')->nullable()->constrained('sippm_master_kategori_luaran')->nullOnDelete();
            $table->foreignId('jenis_luaran_id')->nullable()->constrained('sippm_master_jenis_luaran')->nullOnDelete();
            $table->text('deskripsi');
            $table->string('link_luaran', 255)->nullable();
            $table->string('file_luaran_path', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('sippm_proposal_dana', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('sippm_proposal_kegiatan')->cascadeOnDelete();
            $table->foreignId('sumber_dana_id')->nullable()->constrained('sippm_master_sumber_dana')->nullOnDelete();
            $table->decimal('jumlah', 15, 2)->default(0);
            $table->string('keterangan', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('sippm_proposal_mata_kuliah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('sippm_proposal_kegiatan')->cascadeOnDelete();
            $table->unsignedBigInteger('mata_kuliah_id')->nullable()->index();
            $table->unsignedBigInteger('program_studi_id')->nullable()->index();
            $table->string('kode_mata_kuliah', 50)->nullable();
            $table->string('nama_mata_kuliah', 255)->nullable();
            $table->text('deskripsi')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sippm_proposal_mata_kuliah');
        Schema::dropIfExists('sippm_proposal_dana');
        Schema::dropIfExists('sippm_proposal_luaran');
        Schema::dropIfExists('sippm_proposal_mitra');

        Schema::table('sippm_anggota_kegiatan', function (Blueprint $table) {
            $cols = [
                'nim_mahasiswa',
                'nama_mahasiswa',
                'program_studi_id',
                'nik_eksternal',
                'alamat_eksternal',
                'email_eksternal',
                'telepon_eksternal',
                'whatsapp_eksternal',
                'file_ktm_path',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('sippm_anggota_kegiatan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
            $cols = [
                'jenis_kegiatan',
                'program_studi_id',
                'tgl_mulai',
                'tgl_selesai',
                'tempat_pengabdian',
                'alamat_pengabdian',
                'provinsi',
                'kabupaten_kota',
                'kecamatan',
                'kelurahan_desa',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('sippm_proposal_kegiatan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
