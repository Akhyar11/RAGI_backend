<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EXTERNAL_REVIEWER_PERMISSIONS = [
        'sippm.reviewer.read',
        'sippm.reviewer.evaluate',
        'sippm.rubrik.read',
        'sippm.periode.read',
        'sippm.skema.read',
    ];

    private const EXTERNAL_REVIEWER_MENU_URLS = [
        '#proposal_sippm',
        '/sippm/reviewer',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('sippm_reviewer_eksternal')) {
            Schema::create('sippm_reviewer_eksternal', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('core_users')->cascadeOnDelete();
                $table->string('nama_lengkap', 150);
                $table->string('email', 150);
                $table->string('nidn_nuptk', 50)->nullable();
                $table->string('institusi_asal', 200);
                $table->string('kelompok_ilmu', 20)->index(); // sains | soshum
                $table->string('bidang_keahlian', 200)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('assigned_by')->nullable()->constrained('core_users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('sippm_proposal_kegiatan')) {
            Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
                if (! Schema::hasColumn('sippm_proposal_kegiatan', 'kelompok_ilmu')) {
                    $table->string('kelompok_ilmu', 20)->nullable()->after('rumpun_ilmu')->index();
                }
                if (! Schema::hasColumn('sippm_proposal_kegiatan', 'revisi_dari_stage')) {
                    $table->string('revisi_dari_stage', 20)->nullable()->after('status');
                }
                if (! Schema::hasColumn('sippm_proposal_kegiatan', 'reviewer_eksternal_id')) {
                    $table->foreignId('reviewer_eksternal_id')
                        ->nullable()
                        ->after('penilai_lppm_user_id')
                        ->constrained('sippm_reviewer_eksternal')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('sippm_proposal_kegiatan', 'tgl_plot_eksternal')) {
                    $table->timestamp('tgl_plot_eksternal')->nullable()->after('reviewer_eksternal_id');
                }
            });
        }

        // Perluas tipe_reviewer menjadi kaprodi, admin, eksternal (kompatibel MySQL & SQLite)
        foreach (['sippm_rubrik_indikator', 'sippm_penilaian_rubrik_detail'] as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'tipe_reviewer')) {
                continue;
            }
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE {$tableName} MODIFY COLUMN tipe_reviewer ENUM('kaprodi', 'admin', 'eksternal') NOT NULL");
            } else {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('tipe_reviewer', 30)->change();
                });
            }
        }

        if (Schema::hasTable('sippm_penilaian_rubrik_detail') && ! Schema::hasColumn('sippm_penilaian_rubrik_detail', 'reviewer_user_id')) {
            Schema::table('sippm_penilaian_rubrik_detail', function (Blueprint $table) {
                $table->unsignedBigInteger('reviewer_user_id')->nullable()->after('reviewer_pegawai_id')->index();
            });
        }

        // Seed default rubrik eksternal (Tahap 3 - substansi isi proposal, skala 1-7) bila belum ada
        if (Schema::hasTable('sippm_rubrik_indikator')) {
            $hasExternalRubrik = DB::table('sippm_rubrik_indikator')
                ->where('tipe_reviewer', 'eksternal')
                ->whereNull('deleted_at')
                ->exists();

            if (! $hasExternalRubrik) {
                $now = now();
                $criteria = [
                    ['nama_indikator' => 'Analisis Situasi dan Permasalahan', 'bobot' => 20, 'deskripsi' => 'Ketajaman perumusan masalah, urgensi riset/pengabdian, dan kesesuaian tujuan.'],
                    ['nama_indikator' => 'Solusi dan Kebaruan Ilmiah', 'bobot' => 15, 'deskripsi' => 'Ketepatan serta kebaruan solusi dan pendekatan yang ditawarkan.'],
                    ['nama_indikator' => 'Metode Pelaksanaan', 'bobot' => 20, 'deskripsi' => 'Kejelasan desain penelitian/pengabdian, tahapan pelaksanaan, dan instrumen analisis.'],
                    ['nama_indikator' => 'Luaran dan Target Capaian', 'bobot' => 15, 'deskripsi' => 'Kewajaran dan kelayakan target luaran publikasi, HKI, maupun capaian IKU.'],
                    ['nama_indikator' => 'Kelayakan dan Justifikasi Anggaran', 'bobot' => 10, 'deskripsi' => 'Kewajaran rincian Rencana Anggaran Biaya terhadap lingkup kegiatan.'],
                    ['nama_indikator' => 'Dampak Iptek dan Keberlanjutan', 'bobot' => 20, 'deskripsi' => 'Potensi kontribusi iptek, mitra, dan keberlanjutan manfaat kegiatan.'],
                ];

                foreach ($criteria as $item) {
                    DB::table('sippm_rubrik_indikator')->insert([
                        'tipe_reviewer' => 'eksternal',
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

        // Seed role reviewer_eksternal_sippm + permissions + menu terisolasi (/sippm/reviewer)
        if (! Schema::hasTable('core_roles')) {
            return;
        }

        $roleId = DB::table('core_roles')->where('slug', 'reviewer_eksternal_sippm')->value('id');
        if (! $roleId) {
            $roleId = DB::table('core_roles')->insertGetId([
                'name' => 'Reviewer Eksternal SIPPM',
                'slug' => 'reviewer_eksternal_sippm',
                'description' => 'Reviewer eksternal dari perguruan tinggi luar (Sains / Soshum) untuk evaluasi isi proposal Tahap 3',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if ($roleId && Schema::hasTable('core_permissions') && Schema::hasTable('core_role_permissions')) {
            $permIds = DB::table('core_permissions')
                ->whereIn('slug', self::EXTERNAL_REVIEWER_PERMISSIONS)
                ->pluck('id');

            foreach ($permIds as $permId) {
                DB::table('core_role_permissions')->updateOrInsert([
                    'role_id' => $roleId,
                    'permission_id' => $permId,
                ]);
            }
        }

        if ($roleId && Schema::hasTable('core_menus') && Schema::hasTable('core_menu_role')) {
            $menuIds = DB::table('core_menus')
                ->where('module', 'sippm')
                ->whereIn('url', self::EXTERNAL_REVIEWER_MENU_URLS)
                ->pluck('id');

            foreach ($menuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert([
                    'menu_id' => $menuId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sippm_proposal_kegiatan')) {
            Schema::table('sippm_proposal_kegiatan', function (Blueprint $table) {
                if (Schema::hasColumn('sippm_proposal_kegiatan', 'reviewer_eksternal_id')) {
                    $table->dropConstrainedForeignId('reviewer_eksternal_id');
                }
                foreach (['kelompok_ilmu', 'revisi_dari_stage', 'tgl_plot_eksternal'] as $col) {
                    if (Schema::hasColumn('sippm_proposal_kegiatan', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('sippm_penilaian_rubrik_detail') && Schema::hasColumn('sippm_penilaian_rubrik_detail', 'reviewer_user_id')) {
            Schema::table('sippm_penilaian_rubrik_detail', function (Blueprint $table) {
                $table->dropColumn('reviewer_user_id');
            });
        }

        Schema::dropIfExists('sippm_reviewer_eksternal');
    }
};
