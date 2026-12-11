<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        $prodiMenuIds = DB::table('core_menus')
            ->where('module', 'sippm')
            ->where('url', '/sippm/prodi')
            ->pluck('id');

        if ($prodiMenuIds->isNotEmpty()) {
            if (Schema::hasTable('core_menu_role')) {
                DB::table('core_menu_role')->whereIn('menu_id', $prodiMenuIds)->delete();
            }
            DB::table('core_menus')->whereIn('id', $prodiMenuIds)->delete();
        }

        $groupIds = DB::table('core_menus')
            ->where('module', 'sippm')
            ->where('url', '#reviewer_sippm')
            ->pluck('id');

        foreach ($groupIds as $groupId) {
            $hasChildren = DB::table('core_menus')->where('parent_id', $groupId)->exists();
            if ($hasChildren) {
                continue;
            }

            if (Schema::hasTable('core_menu_role')) {
                DB::table('core_menu_role')->where('menu_id', $groupId)->delete();
            }
            DB::table('core_menus')->where('id', $groupId)->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        $groupId = DB::table('core_menus')
            ->where('module', 'sippm')
            ->where('url', '#reviewer_sippm')
            ->value('id');

        if (! $groupId) {
            $groupId = DB::table('core_menus')->insertGetId([
                'parent_id' => null,
                'name' => 'REVIEWER & PRODI',
                'url' => '#reviewer_sippm',
                'icon' => 'FaUsers',
                'module' => 'sippm',
                'permission_id' => null,
                'order_index' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $existsChild = DB::table('core_menus')
            ->where('module', 'sippm')
            ->where('url', '/sippm/prodi')
            ->exists();

        if (! $existsChild) {
            $permId = Schema::hasTable('core_permissions')
                ? DB::table('core_permissions')->where('slug', 'sippm.iku5.read')->value('id')
                : null;

            DB::table('core_menus')->insert([
                'parent_id' => $groupId,
                'name' => 'Laporan Prodi',
                'url' => '/sippm/prodi',
                'icon' => 'FaBuilding',
                'module' => 'sippm',
                'permission_id' => $permId,
                'order_index' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
