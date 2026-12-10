<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menu "Biodata Mahasiswa" (/siakad/profil) untuk instalasi yang sudah berjalan.
 *
 * Halaman biodata mahasiswa sudah ada di frontend tetapi belum punya menu
 * sehingga tidak muncul di sidebar. Definisi yang sama ada di
 * `menu_definitions.php` (dipakai MenuSeeder untuk instalasi baru); migrasi ini
 * memastikan menu + pemetaan role tersedia tanpa menjalankan seeder yang
 * melakukan truncate. Idempoten.
 */
return new class extends Migration
{
    private const URL = '/siakad/profil';
    private const PARENT_URL = '#perkuliahan_siakad';

    /** Role pengguna portal KRS; superadmin/admin tidak perlu menu ini. */
    private const ROLE_SLUGS = ['mahasiswa'];

    public function up(): void
    {
        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role')) {
            return;
        }

        $parentId = DB::table('core_menus')
            ->where('url', self::PARENT_URL)
            ->where('module', 'siakad')
            ->value('id');

        if (! $parentId) {
            // Instalasi baru: MenuSeeder membuat grup beserta menu ini.
            return;
        }

        $data = [
            'parent_id' => $parentId,
            'name' => 'Biodata Mahasiswa',
            'icon' => 'FaUser',
            'module' => 'siakad',
            'permission_id' => null,
            'order_index' => 0,
            'is_active' => true,
            'updated_at' => now(),
        ];

        $menuId = DB::table('core_menus')
            ->where('url', self::URL)
            ->where('module', 'siakad')
            ->value('id');

        if ($menuId) {
            DB::table('core_menus')->where('id', $menuId)->update($data);
        } else {
            $menuId = DB::table('core_menus')->insertGetId($data + [
                'url' => self::URL,
                'created_at' => now(),
            ]);
        }

        if (! Schema::hasTable('core_roles')) {
            return;
        }

        $roleIds = DB::table('core_roles')->whereIn('slug', self::ROLE_SLUGS)->pluck('id');
        foreach ($roleIds as $roleId) {
            DB::table('core_menu_role')->updateOrInsert([
                'menu_id' => $menuId,
                'role_id' => $roleId,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        $menuId = DB::table('core_menus')
            ->where('url', self::URL)
            ->where('module', 'siakad')
            ->value('id');

        if (! $menuId) {
            return;
        }

        if (Schema::hasTable('core_menu_role')) {
            DB::table('core_menu_role')->where('menu_id', $menuId)->delete();
        }

        DB::table('core_menus')->where('id', $menuId)->delete();
    }
};
