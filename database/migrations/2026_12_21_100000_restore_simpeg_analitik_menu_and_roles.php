<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mengembalikan menu "Analitik Pegawai" (/simpeg/analitik) di bawah grup
 * MANAJEMEN KEPEGAWAIAN (#kepegawaian_simpeg) beserta relasi core_menu_role
 * pada instalasi berjalan tanpa melakukan truncate core_menus. Idempoten.
 */
return new class extends Migration
{
    private const URL = '/simpeg/analitik';
    private const PARENT_URL = '#kepegawaian_simpeg';
    private const PERMISSION_SLUG = 'simpeg.pegawai.read';

    /** Role pengelola SIMPEG & admin; dosen/tendik tetap tidak melihat Analitik Pegawai. */
    private const ROLE_SLUGS = ['superadmin', 'admin', 'admin_simpeg', 'operator_sdm'];

    public function up(): void
    {
        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role')) {
            return;
        }

        $parentId = DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where(function ($q) {
                $q->where('url', self::PARENT_URL)
                    ->orWhere('name', 'MANAJEMEN KEPEGAWAIAN');
            })
            ->value('id');

        if (! $parentId) {
            return;
        }

        $permissionId = Schema::hasTable('core_permissions')
            ? DB::table('core_permissions')->where('slug', self::PERMISSION_SLUG)->value('id')
            : null;

        $data = [
            'parent_id' => $parentId,
            'name' => 'Analitik Pegawai',
            'icon' => 'FaChartPie',
            'module' => 'simpeg',
            'permission_id' => $permissionId,
            'order_index' => 2,
            'is_active' => true,
            'updated_at' => now(),
        ];

        $menuId = DB::table('core_menus')
            ->where('url', self::URL)
            ->where('module', 'simpeg')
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
            ->where('module', 'simpeg')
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
