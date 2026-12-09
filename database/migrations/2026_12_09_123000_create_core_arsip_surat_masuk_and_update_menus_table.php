<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        [
            'name' => 'Lihat Surat Masuk',
            'slug' => 'arsip.surat_masuk.read',
            'module' => 'arsip',
            'action' => 'read',
            'description' => 'Melihat daftar dan detail surat eksternal yang masuk ke kampus',
        ],
        [
            'name' => 'Tambah Surat Masuk',
            'slug' => 'arsip.surat_masuk.create',
            'module' => 'arsip',
            'action' => 'create',
            'description' => 'Mencatat surat eksternal baru ke dalam agenda surat masuk',
        ],
        [
            'name' => 'Ubah & Disposisi Surat Masuk',
            'slug' => 'arsip.surat_masuk.update',
            'module' => 'arsip',
            'action' => 'update',
            'description' => 'Mengubah data surat masuk dan menunjuk pegawai penerima disposisi',
        ],
        [
            'name' => 'Hapus Surat Masuk',
            'slug' => 'arsip.surat_masuk.delete',
            'module' => 'arsip',
            'action' => 'delete',
            'description' => 'Menghapus data surat masuk arsip',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('core_arsip_surat_masuk')) {
            Schema::create('core_arsip_surat_masuk', function (Blueprint $table) {
                $table->id();
                $table->string('nomor_agenda', 60)->unique();
                $table->string('nomor_surat_asal', 150);
                $table->string('asal_surat', 200);
                $table->date('tanggal_surat');
                $table->date('tanggal_terima');
                $table->string('perihal', 255);
                $table->string('sifat_surat', 30)->default('biasa'); // biasa, penting, segera, rahasia
                $table->text('isi_ringkas')->nullable();
                $table->string('file_surat_path')->nullable();

                // Disposisi / Penunjukan 1 Pegawai / Dosen
                $table->foreignId('disposisi_pegawai_id')->nullable()->constrained('simpeg_pegawai')->nullOnDelete();
                $table->foreignId('disposisi_by')->nullable()->constrained('core_users')->nullOnDelete();
                $table->timestamp('disposisi_at')->nullable();
                $table->text('disposisi_catatan')->nullable();
                $table->string('status_disposisi', 30)->default('belum_disposisi'); // belum_disposisi, didisposisikan, diproses, selesai
                $table->timestamp('pegawai_dibaca_at')->nullable();
                $table->text('catatan_tindak_lanjut')->nullable();
                $table->timestamp('tindak_lanjut_at')->nullable();

                $table->foreignId('created_by')->constrained('core_users')->onDelete('cascade');
                $table->timestamps();
                $table->softDeletes();

                $table->index(['tanggal_terima', 'status_disposisi'], 'arsip_sm_terima_status_idx');
                $table->index(['disposisi_pegawai_id', 'status_disposisi'], 'arsip_sm_pegawai_status_idx');
                $table->index('sifat_surat', 'arsip_sm_sifat_idx');
            });
        }

        $now = now();
        $readPermissionId = null;

        if (Schema::hasTable('core_permissions')) {
            $permIds = [];
            foreach (self::PERMISSIONS as $perm) {
                $existingId = DB::table('core_permissions')->where('slug', $perm['slug'])->value('id');
                if ($existingId) {
                    DB::table('core_permissions')->where('id', $existingId)->update([
                        'name' => $perm['name'],
                        'module' => $perm['module'],
                        'action' => $perm['action'],
                        'description' => $perm['description'],
                    ]);
                    $permId = $existingId;
                } else {
                    $permId = DB::table('core_permissions')->insertGetId($perm + [
                        'created_at' => $now,
                    ]);
                }

                $permIds[] = $permId;
                if ($perm['slug'] === 'arsip.surat_masuk.read') {
                    $readPermissionId = $permId;
                }
            }

            if (Schema::hasTable('core_roles') && Schema::hasTable('core_role_permissions')) {
                $roleIds = DB::table('core_roles')
                    ->whereIn('slug', ['superadmin', 'admin', 'admin_arsip'])
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    foreach ($permIds as $permId) {
                        DB::table('core_role_permissions')->updateOrInsert([
                            'role_id' => $roleId,
                            'permission_id' => $permId,
                        ]);
                    }
                }
            }
        }

        if (Schema::hasTable('core_menus')) {
            // 1. Ganti nama menu "Permohonan Masuk" -> "Surat Keluar"
            DB::table('core_menus')
                ->where('module', 'arsip')
                ->where('url', '/arsip/request-nomor')
                ->update([
                    'name' => 'Surat Keluar',
                    'updated_at' => $now,
                ]);

            // 2. Tambahkan menu "Surat Masuk" di bawah section PERSURATAN & ARSIP
            $parentId = DB::table('core_menus')
                ->where('module', 'arsip')
                ->where('url', '#persuratan_arsip')
                ->value('id');

            if ($parentId) {
                $menuData = [
                    'parent_id' => $parentId,
                    'name' => 'Surat Masuk',
                    'icon' => 'FaInbox',
                    'module' => 'arsip',
                    'permission_id' => $readPermissionId,
                    'order_index' => 3,
                    'is_active' => true,
                    'updated_at' => $now,
                ];

                $suratMasukMenuId = DB::table('core_menus')
                    ->where('module', 'arsip')
                    ->where('url', '/arsip/surat-masuk')
                    ->value('id');

                if ($suratMasukMenuId) {
                    DB::table('core_menus')->where('id', $suratMasukMenuId)->update($menuData);
                } else {
                    $suratMasukMenuId = DB::table('core_menus')->insertGetId($menuData + [
                        'url' => '/arsip/surat-masuk',
                        'created_at' => $now,
                    ]);
                }

                if (Schema::hasTable('core_menu_role')) {
                    $roleIds = collect();

                    $requestMenuId = DB::table('core_menus')
                        ->where('module', 'arsip')
                        ->where('url', '/arsip/request-nomor')
                        ->value('id');

                    if ($requestMenuId) {
                        $roleIds = $roleIds->merge(
                            DB::table('core_menu_role')->where('menu_id', $requestMenuId)->pluck('role_id')
                        );
                    }

                    if (Schema::hasTable('core_roles')) {
                        $coreRoleIds = DB::table('core_roles')
                            ->whereIn('slug', ['superadmin', 'admin', 'admin_arsip'])
                            ->pluck('id');
                        $roleIds = $roleIds->merge($coreRoleIds);
                    }

                    foreach ($roleIds->unique()->filter() as $roleId) {
                        DB::table('core_menu_role')->updateOrInsert([
                            'menu_id' => $suratMasukMenuId,
                            'role_id' => $roleId,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('core_menus')) {
            DB::table('core_menus')
                ->where('module', 'arsip')
                ->where('url', '/arsip/request-nomor')
                ->update([
                    'name' => 'Permohonan Masuk',
                    'updated_at' => now(),
                ]);

            $suratMasukMenuId = DB::table('core_menus')
                ->where('module', 'arsip')
                ->where('url', '/arsip/surat-masuk')
                ->value('id');

            if ($suratMasukMenuId) {
                if (Schema::hasTable('core_menu_role')) {
                    DB::table('core_menu_role')->where('menu_id', $suratMasukMenuId)->delete();
                }
                DB::table('core_menus')->where('id', $suratMasukMenuId)->delete();
            }
        }

        if (Schema::hasTable('core_permissions')) {
            $slugs = array_column(self::PERMISSIONS, 'slug');
            $permIds = DB::table('core_permissions')->whereIn('slug', $slugs)->pluck('id');
            if ($permIds->isNotEmpty() && Schema::hasTable('core_role_permissions')) {
                DB::table('core_role_permissions')->whereIn('permission_id', $permIds)->delete();
            }
            DB::table('core_permissions')->whereIn('slug', $slugs)->delete();
        }

        Schema::dropIfExists('core_arsip_surat_masuk');
    }
};
