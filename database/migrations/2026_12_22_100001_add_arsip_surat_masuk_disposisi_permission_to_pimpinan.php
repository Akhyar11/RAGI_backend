<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_permissions') || ! Schema::hasTable('core_roles')) {
            return;
        }

        $now = now();

        $disposisiPermId = DB::table('core_permissions')
            ->where('slug', 'arsip.surat_masuk.disposisi')
            ->value('id');

        if (! $disposisiPermId) {
            $disposisiPermId = DB::table('core_permissions')->insertGetId([
                'name' => 'Disposisi Surat Masuk',
                'slug' => 'arsip.surat_masuk.disposisi',
                'module' => 'arsip',
                'action' => 'update',
                'description' => 'Menunjuk pegawai dan memberikan instruksi disposisi surat masuk (khusus Pimpinan)',
                'created_at' => $now,
            ]);
        }

        if (Schema::hasTable('core_role_permissions')) {
            $pimpinanRoleId = DB::table('core_roles')->where('slug', 'pimpinan')->value('id');
            if ($pimpinanRoleId) {
                $pimpinanPermIds = DB::table('core_permissions')
                    ->whereIn('slug', [
                        'arsip.dashboard.read',
                        'arsip.surat_masuk.read',
                        'arsip.surat_masuk.disposisi',
                    ])
                    ->pluck('id');

                foreach ($pimpinanPermIds as $permId) {
                    DB::table('core_role_permissions')->updateOrInsert([
                        'role_id' => $pimpinanRoleId,
                        'permission_id' => $permId,
                    ]);
                }
            }

            $adminRoleIds = DB::table('core_roles')->whereIn('slug', ['superadmin', 'admin'])->pluck('id');
            foreach ($adminRoleIds as $adminRoleId) {
                DB::table('core_role_permissions')->updateOrInsert([
                    'role_id' => $adminRoleId,
                    'permission_id' => $disposisiPermId,
                ]);
            }

            $adminArsipRoleId = DB::table('core_roles')->where('slug', 'admin_arsip')->value('id');
            if ($adminArsipRoleId) {
                DB::table('core_role_permissions')
                    ->where('role_id', $adminArsipRoleId)
                    ->where('permission_id', $disposisiPermId)
                    ->delete();
            }
        }

        if (Schema::hasTable('core_menus') && Schema::hasTable('core_role_menus')) {
            $pimpinanRoleId = DB::table('core_roles')->where('slug', 'pimpinan')->value('id');
            if ($pimpinanRoleId) {
                $arsipMenuIds = DB::table('core_menus')
                    ->where('module', 'arsip')
                    ->whereIn('url', ['/arsip', '#persuratan_arsip', '/arsip/surat-masuk'])
                    ->pluck('id');

                foreach ($arsipMenuIds as $menuId) {
                    DB::table('core_role_menus')->updateOrInsert([
                        'role_id' => $pimpinanRoleId,
                        'menu_id' => $menuId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('core_permissions') && Schema::hasTable('core_roles') && Schema::hasTable('core_role_permissions')) {
            $disposisiPermId = DB::table('core_permissions')->where('slug', 'arsip.surat_masuk.disposisi')->value('id');
            if ($disposisiPermId) {
                DB::table('core_role_permissions')->where('permission_id', $disposisiPermId)->delete();
            }
        }
    }
};
