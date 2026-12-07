<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $proposalParent = DB::table('core_menus')->where('url', '#proposal_sippm')->first();
        if ($proposalParent) {
            $perm = DB::table('core_permissions')->where('slug', 'sippm.kontrak.read')->first();
            $exists = DB::table('core_menus')->where('url', '/sippm/laporan-akhir')->exists();

            if (! $exists) {
                $menuId = DB::table('core_menus')->insertGetId([
                    'parent_id' => $proposalParent->id,
                    'name' => 'Laporan Akhir',
                    'url' => '/sippm/laporan-akhir',
                    'icon' => 'FaFileAlt',
                    'module' => 'sippm',
                    'permission_id' => $perm?->id,
                    'order_index' => 7,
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
        $menu = DB::table('core_menus')->where('url', '/sippm/laporan-akhir')->first();
        if ($menu) {
            DB::table('core_menu_role')->where('menu_id', $menu->id)->delete();
            DB::table('core_menus')->where('id', $menu->id)->delete();
        }
    }
};
