<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        [
            'name' => 'Lihat Hibah Publikasi',
            'slug' => 'sippm.hibah_publikasi.read',
            'module' => 'sippm',
            'action' => 'read',
            'description' => 'Melihat daftar dan detail pengajuan hibah publikasi (Syarat LK/GB & Kewajiban LK)',
        ],
        [
            'name' => 'Ajukan Hibah Publikasi',
            'slug' => 'sippm.hibah_publikasi.create',
            'module' => 'sippm',
            'action' => 'create',
            'description' => 'Mengajukan hibah publikasi ilmiah bagi dosen yang memenuhi syarat jabatan fungsional',
        ],
        [
            'name' => 'Verifikasi Hibah Publikasi',
            'slug' => 'sippm.hibah_publikasi.verify',
            'module' => 'sippm',
            'action' => 'update',
            'description' => 'Memverifikasi dokumen dan menetapkan nominal hibah publikasi yang disetujui untuk diteruskan ke SIKEU',
        ],
    ];

    public function up(): void
    {
        $now = now();
        $readPermId = null;

        if (Schema::hasTable('core_permissions')) {
            $permIdsBySlug = [];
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
                $permIdsBySlug[$perm['slug']] = $permId;
            }

            $readPermId = $permIdsBySlug['sippm.hibah_publikasi.read'] ?? null;

            if (Schema::hasTable('core_roles') && Schema::hasTable('core_role_permissions')) {
                $adminRoles = DB::table('core_roles')
                    ->whereIn('slug', ['superadmin', 'admin', 'admin_lppm'])
                    ->pluck('id');

                foreach ($adminRoles as $roleId) {
                    foreach ($permIdsBySlug as $permId) {
                        DB::table('core_role_permissions')->updateOrInsert([
                            'role_id' => $roleId,
                            'permission_id' => $permId,
                        ]);
                    }
                }

                $dosenRoleId = DB::table('core_roles')->where('slug', 'dosen')->value('id');
                if ($dosenRoleId) {
                    foreach (['sippm.hibah_publikasi.read', 'sippm.hibah_publikasi.create'] as $slug) {
                        if (! empty($permIdsBySlug[$slug])) {
                            DB::table('core_role_permissions')->updateOrInsert([
                                'role_id' => $dosenRoleId,
                                'permission_id' => $permIdsBySlug[$slug],
                            ]);
                        }
                    }
                }
            }
        }

        if (Schema::hasTable('core_menus')) {
            // 1. Ubah nama grup MANAJEMEN PROPOSAL -> HIBAH PROPOSAL
            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#proposal_sippm')
                ->update([
                    'name' => 'HIBAH PROPOSAL',
                    'order_index' => 2,
                    'updated_at' => $now,
                ]);

            // 2. Geser LUARAN & STANDAR IKU -> order_index 4 dan MASTER DATA SIPPM -> order_index 5
            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#luaran_sippm')
                ->update(['order_index' => 4, 'updated_at' => $now]);

            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#master_sippm')
                ->update(['order_index' => 5, 'updated_at' => $now]);

            // 3. Tambahkan grup HIBAH PUBLIKASI di order_index 3
            $parentId = DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#hibah_publikasi_sippm')
                ->value('id');

            $parentData = [
                'parent_id' => null,
                'name' => 'HIBAH PUBLIKASI',
                'icon' => 'FaBookOpen',
                'module' => 'sippm',
                'permission_id' => null,
                'order_index' => 3,
                'is_active' => true,
                'updated_at' => $now,
            ];

            if ($parentId) {
                DB::table('core_menus')->where('id', $parentId)->update($parentData);
            } else {
                $parentId = DB::table('core_menus')->insertGetId($parentData + [
                    'url' => '#hibah_publikasi_sippm',
                    'created_at' => $now,
                ]);
            }

            $children = [
                [
                    'name' => 'Publikasi Syarat LK/GB',
                    'url' => '/sippm/hibah-publikasi/syarat-lk-gb',
                    'icon' => 'FaAward',
                    'order_index' => 1,
                ],
                [
                    'name' => 'Publikasi Kewajiban LK',
                    'url' => '/sippm/hibah-publikasi/kewajiban-lk',
                    'icon' => 'FaBookOpen',
                    'order_index' => 2,
                ],
            ];

            $menuIds = [$parentId];
            foreach ($children as $child) {
                $existingChildId = DB::table('core_menus')
                    ->where('module', 'sippm')
                    ->where('url', $child['url'])
                    ->value('id');

                $childData = [
                    'parent_id' => $parentId,
                    'name' => $child['name'],
                    'icon' => $child['icon'],
                    'module' => 'sippm',
                    'permission_id' => $readPermId,
                    'order_index' => $child['order_index'],
                    'is_active' => true,
                    'updated_at' => $now,
                ];

                if ($existingChildId) {
                    DB::table('core_menus')->where('id', $existingChildId)->update($childData);
                    $menuIds[] = $existingChildId;
                } else {
                    $menuIds[] = DB::table('core_menus')->insertGetId($childData + [
                        'url' => $child['url'],
                        'created_at' => $now,
                    ]);
                }
            }

            $roleMenuTable = Schema::hasTable('core_menu_role')
                ? 'core_menu_role'
                : (Schema::hasTable('core_role_menus') ? 'core_role_menus' : null);

            if ($roleMenuTable && Schema::hasTable('core_roles')) {
                $targetRoleIds = DB::table('core_roles')
                    ->whereIn('slug', ['superadmin', 'admin', 'admin_lppm', 'dosen'])
                    ->pluck('id');

                foreach ($targetRoleIds as $roleId) {
                    foreach ($menuIds as $menuId) {
                        DB::table($roleMenuTable)->updateOrInsert([
                            'menu_id' => $menuId,
                            'role_id' => $roleId,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        $now = now();

        if (Schema::hasTable('core_menus')) {
            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#proposal_sippm')
                ->update(['name' => 'MANAJEMEN PROPOSAL', 'order_index' => 2, 'updated_at' => $now]);

            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#luaran_sippm')
                ->update(['order_index' => 3, 'updated_at' => $now]);

            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#master_sippm')
                ->update(['order_index' => 4, 'updated_at' => $now]);

            $menuIds = DB::table('core_menus')
                ->where('module', 'sippm')
                ->whereIn('url', [
                    '#hibah_publikasi_sippm',
                    '/sippm/hibah-publikasi/syarat-lk-gb',
                    '/sippm/hibah-publikasi/kewajiban-lk',
                ])
                ->pluck('id');

            if ($menuIds->isNotEmpty()) {
                $roleMenuTable = Schema::hasTable('core_menu_role')
                    ? 'core_menu_role'
                    : (Schema::hasTable('core_role_menus') ? 'core_role_menus' : null);

                if ($roleMenuTable) {
                    DB::table($roleMenuTable)->whereIn('menu_id', $menuIds)->delete();
                }
                DB::table('core_menus')->whereIn('id', $menuIds)->delete();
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
    }
};
