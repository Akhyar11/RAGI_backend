<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REVIEWER_PERMISSIONS = [
        'sippm.dashboard.read',
        'sippm.proposal.read',
        'sippm.reviewer.read',
        'sippm.reviewer.evaluate',
        'sippm.periode.read',
        'sippm.skema.read',
        'sippm.rubrik.read',
        'sippm.pengumuman.read',
        'sippm.luaran.read',
    ];

    private const REVIEWER_MENU_URLS = [
        '/sippm',
        '#proposal_sippm',
        '/sippm/proposal',
        '/sippm/reviewer',
        '/sippm/pengumuman',
        '#luaran_sippm',
        '/sippm/luaran/publikasi',
        '/sippm/luaran/hki',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('core_roles')) {
            return;
        }

        $reviewerRoleId = DB::table('core_roles')->where('slug', 'reviewer_sippm')->value('id');
        if (! $reviewerRoleId) {
            DB::table('core_roles')->insert([
                'name' => 'Reviewer SIPPM',
                'slug' => 'reviewer_sippm',
                'description' => 'Tim penilai desk evaluation & verifikator kelayakan proposal riset serta luaran',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $reviewerRoleId = DB::table('core_roles')->where('slug', 'reviewer_sippm')->value('id');
        }

        if (! $reviewerRoleId) {
            return;
        }

        if (Schema::hasTable('core_permissions') && Schema::hasTable('core_role_permissions')) {
            $permIds = DB::table('core_permissions')
                ->whereIn('slug', self::REVIEWER_PERMISSIONS)
                ->pluck('id');

            foreach ($permIds as $permId) {
                DB::table('core_role_permissions')->updateOrInsert([
                    'role_id' => $reviewerRoleId,
                    'permission_id' => $permId,
                ]);
            }
        }

        if (Schema::hasTable('core_menus') && Schema::hasTable('core_menu_role')) {
            $menuIds = DB::table('core_menus')
                ->where('module', 'sippm')
                ->whereIn('url', self::REVIEWER_MENU_URLS)
                ->pluck('id');

            foreach ($menuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert([
                    'menu_id' => $menuId,
                    'role_id' => $reviewerRoleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Idempotent data sync migration; intentionally keep role permissions intact on rollback.
    }
};
