<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sippm_pencairan_dana_hibah', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_pencairan_dana_hibah', 'periode_id')) {
                $table->unsignedBigInteger('periode_id')->nullable()->after('kontrak_id');
            }
            if (! Schema::hasColumn('sippm_pencairan_dana_hibah', 'sikeu_pengajuan_id')) {
                $table->unsignedBigInteger('sikeu_pengajuan_id')->nullable()->after('periode_id');
            }
            if (! Schema::hasColumn('sippm_pencairan_dana_hibah', 'catatan_pengajuan')) {
                $table->text('catatan_pengajuan')->nullable()->after('catatan_verifikasi');
            }
        });

        if (! Schema::hasTable('sippm_monev_hibah')) {
            Schema::create('sippm_monev_hibah', function (Blueprint $table) {
                $table->id();
                $table->foreignId('proposal_id')->constrained('sippm_proposal_kegiatan')->cascadeOnDelete();
                $table->foreignId('kontrak_id')->constrained('sippm_kontrak_kegiatan')->cascadeOnDelete();
                $table->date('tanggal_pelaksanaan')->nullable();
                $table->string('bidang_keahlian', 255)->nullable();
                $table->string('lokasi_jenis', 30)->default('lapangan'); // laboratorium | lapangan | lainnya
                $table->string('lokasi_lainnya', 255)->nullable();
                $table->text('nama_alamat_lokasi')->nullable();
                $table->string('cara_pemantauan', 40)->default('wawancara'); // kunjungan_laboratorium | peninjauan_lapangan | wawancara | lainnya
                $table->string('cara_pemantauan_lainnya', 255)->nullable();
                $table->string('capaian_tahapan', 40)->default('pelaksanaan'); // persiapan | pelaksanaan | pengolahan_data | penulisan_laporan
                $table->unsignedTinyInteger('persentase_capaian')->default(0);
                $table->boolean('kesesuaian_waktu')->default(true);
                $table->string('alasan_tidak_sesuai', 50)->nullable(); // pencairan_terlambat | pemesanan_lama | sumber_data | lainnya
                $table->text('alasan_lainnya')->nullable();
                $table->boolean('publikasi_ada')->default(false);
                $table->text('judul_artikel')->nullable();
                $table->string('nama_jurnal', 255)->nullable();
                $table->string('nama_prosiding', 255)->nullable();
                $table->date('tanggal_publikasi')->nullable();
                $table->string('potensi_hki', 30)->nullable(); // hak_cipta | hak_paten | tidak_ada
                $table->string('status_bahan_ajar', 30)->default('direncanakan'); // direncanakan | digunakan | tidak_ada
                $table->text('penilaian_umum')->nullable();
                $table->unsignedBigInteger('pemonev_user_id')->nullable();
                $table->string('pemonev_nama', 150)->nullable();
                $table->date('tanggal_monev')->nullable();
                $table->string('file_monev_pdf_path', 255)->nullable();
                $table->timestamps();

                $table->unique('kontrak_id');
            });
        }

        // Tambah menu Monev Hibah (/sippm/monev) di bawah Pencairan Dana
        $proposalParent = DB::table('core_menus')->where('url', '#proposal_sippm')->first();
        if ($proposalParent) {
            $perm = DB::table('core_permissions')->where('slug', 'sippm.kontrak.read')->first();
            $exists = DB::table('core_menus')->where('url', '/sippm/monev')->exists();
            if (! $exists) {
                $menuId = DB::table('core_menus')->insertGetId([
                    'parent_id' => $proposalParent->id,
                    'name' => 'Monev Hibah',
                    'url' => '/sippm/monev',
                    'icon' => 'FaCheckSquare',
                    'module' => 'sippm',
                    'permission_id' => $perm?->id,
                    'order_index' => 6,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $roleIds = DB::table('core_roles')
                    ->whereIn('slug', ['superadmin', 'admin', 'admin_lppm', 'admin_sippm_prodi', 'dosen'])
                    ->pluck('id');
                foreach ($roleIds as $rid) {
                    $hasPivot = DB::table('core_menu_role')
                        ->where('menu_id', $menuId)
                        ->where('role_id', $rid)
                        ->exists();
                    if (! $hasPivot) {
                        DB::table('core_menu_role')->insert([
                            'menu_id' => $menuId,
                            'role_id' => $rid,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        $menu = DB::table('core_menus')->where('url', '/sippm/monev')->first();
        if ($menu) {
            DB::table('core_menu_role')->where('menu_id', $menu->id)->delete();
            DB::table('core_menus')->where('id', $menu->id)->delete();
        }

        Schema::dropIfExists('sippm_monev_hibah');

        Schema::table('sippm_pencairan_dana_hibah', function (Blueprint $table) {
            foreach (['periode_id', 'sikeu_pengajuan_id', 'catatan_pengajuan'] as $col) {
                if (Schema::hasColumn('sippm_pencairan_dana_hibah', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
