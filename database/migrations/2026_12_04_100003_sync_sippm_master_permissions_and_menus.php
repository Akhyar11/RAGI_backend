<?php

use Database\Seeders\SIPPM\SippmMasterSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MASTER_MENUS = [
        [
            'name' => 'Sumber Dana',
            'url' => '/sippm/master/sumber-dana',
            'icon' => 'FaCreditCard',
            'permission_slug' => 'sippm.master.read',
            'order_index' => 4,
        ],
        [
            'name' => 'Master Mitra',
            'url' => '/sippm/master/mitra',
            'icon' => 'FaUsers',
            'permission_slug' => 'sippm.master.read',
            'order_index' => 5,
        ],
        [
            'name' => 'Master Luaran',
            'url' => '/sippm/master/luaran',
            'icon' => 'FaAward',
            'permission_slug' => 'sippm.master.read',
            'order_index' => 6,
        ],
        [
            'name' => 'Template Dokumen',
            'url' => '/sippm/master/template-dokumen',
            'icon' => 'FaFileAlt',
            'permission_slug' => 'sippm.master.read',
            'order_index' => 7,
        ],
    ];

    public function up(): void
    {
        // 1. Seed default master data SIPPM
        if (Schema::hasTable('sippm_master_tipe_mitra')) {
            (new SippmMasterSeeder())->run();
        }

        // 2. Sync permissions baru SIPPM
        if (Schema::hasTable('core_permissions') && Schema::hasTable('core_roles') && Schema::hasTable('core_role_permissions')) {
            $newPerms = [
                ['name' => 'Lihat Master Referensi SIPPM', 'slug' => 'sippm.master.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat master referensi mitra, luaran, sumber dana, & template'],
                ['name' => 'Tambah Master Referensi SIPPM', 'slug' => 'sippm.master.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menambah master referensi mitra, luaran, sumber dana, & template'],
                ['name' => 'Ubah Master Referensi SIPPM', 'slug' => 'sippm.master.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah master referensi mitra, luaran, sumber dana, & template'],
                ['name' => 'Hapus Master Referensi SIPPM', 'slug' => 'sippm.master.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus master referensi mitra, luaran, sumber dana, & template'],
            ];

            foreach ($newPerms as $perm) {
                $existing = DB::table('core_permissions')->where('slug', $perm['slug'])->first();
                if ($existing) {
                    DB::table('core_permissions')->where('id', $existing->id)->update($perm);
                } else {
                    DB::table('core_permissions')->insert($perm + ['created_at' => now()]);
                }
            }

            $adminLppmId = DB::table('core_roles')->where('slug', 'admin_lppm')->value('id');
            if ($adminLppmId) {
                $allSippmPerms = DB::table('core_permissions')->where('module', 'sippm')->pluck('id');
                foreach ($allSippmPerms as $permId) {
                    DB::table('core_role_permissions')->updateOrInsert([
                        'role_id' => $adminLppmId,
                        'permission_id' => $permId,
                    ]);
                }
            }

            $dosenId = DB::table('core_roles')->where('slug', 'dosen')->value('id');
            if ($dosenId) {
                $dosenPerms = DB::table('core_permissions')
                    ->whereIn('slug', ['sippm.periode.read', 'sippm.skema.read', 'sippm.master.read', 'sippm.proposal.delete'])
                    ->pluck('id');
                foreach ($dosenPerms as $permId) {
                    DB::table('core_role_permissions')->updateOrInsert([
                        'role_id' => $dosenId,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }

        // 3. Sync menu master SIPPM ke core_menus & core_menu_role
        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role') || ! Schema::hasTable('core_roles')) {
            return;
        }

        $parentId = DB::table('core_menus')
            ->where('url', '#master_sippm')
            ->where('module', 'sippm')
            ->value('id');

        if (! $parentId) {
            return;
        }

        $roleIds = DB::table('core_roles')
            ->whereIn('slug', ['superadmin', 'admin', 'admin_lppm'])
            ->pluck('id');

        foreach (self::MASTER_MENUS as $menu) {
            $permId = DB::table('core_permissions')->where('slug', $menu['permission_slug'])->value('id');
            $data = [
                'parent_id' => $parentId,
                'name' => $menu['name'],
                'icon' => $menu['icon'],
                'module' => 'sippm',
                'permission_id' => $permId,
                'order_index' => $menu['order_index'],
                'is_active' => true,
                'updated_at' => now(),
            ];

            $menuId = DB::table('core_menus')
                ->where('url', $menu['url'])
                ->where('module', 'sippm')
                ->value('id');

            if ($menuId) {
                DB::table('core_menus')->where('id', $menuId)->update($data);
            } else {
                $menuId = DB::table('core_menus')->insertGetId($data + [
                    'url' => $menu['url'],
                    'created_at' => now(),
                ]);
            }

            foreach ($roleIds as $roleId) {
                DB::table('core_menu_role')->updateOrInsert([
                    'menu_id' => $menuId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('core_menus')) {
            $urls = array_column(self::MASTER_MENUS, 'url');
            $menuIds = DB::table('core_menus')
                ->where('module', 'sippm')
                ->whereIn('url', $urls)
                ->pluck('id');

            if ($menuIds->isNotEmpty() && Schema::hasTable('core_menu_role')) {
                DB::table('core_menu_role')->whereIn('menu_id', $menuIds)->delete();
            }
            if ($menuIds->isNotEmpty()) {
                DB::table('core_menus')->whereIn('id', $menuIds)->delete();
            }
        }
    }
};
