<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DOSEN_REVOKED_SLUGS = [
        'sippm.kontrak.update',
        'sippm.periode.read',
        'sippm.skema.read',
        'sippm.master.read',
    ];

    private const DOSEN_GRANTED_SLUGS = [
        'sippm.dashboard.read',
        'sippm.pengumuman.read',
        'sippm.proposal.read',
        'sippm.proposal.create',
        'sippm.proposal.update',
        'sippm.proposal.delete',
        'sippm.proposal.submit',
        'sippm.kontrak.read',
        'sippm.pencairan.read',
        'sippm.luaran.read',
        'sippm.luaran.create',
    ];

    private const TENDIK_GRANTED_SLUGS = [
        'sippm.dashboard.read',
        'sippm.pengumuman.read',
        'sippm.proposal.read',
        'sippm.kontrak.read',
        'sippm.pencairan.read',
        'sippm.luaran.read',
    ];

    private const MEMBER_MENU_URLS = [
        '/sippm',
        '#proposal_sippm',
        '/sippm/proposal',
        '/sippm/pengumuman',
        '/sippm/kontrak',
        '/sippm/pencairan',
        '/sippm/monev',
        '/sippm/laporan-akhir',
        '#luaran_sippm',
        '/sippm/luaran/publikasi',
        '/sippm/luaran/hki',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('core_roles') || ! Schema::hasTable('core_permissions') || ! Schema::hasTable('core_role_permissions')) {
            return;
        }

        $dosenId = DB::table('core_roles')->where('slug', 'dosen')->value('id');
        if ($dosenId) {
            $revokedIds = DB::table('core_permissions')
                ->whereIn('slug', self::DOSEN_REVOKED_SLUGS)
                ->pluck('id');
            if ($revokedIds->isNotEmpty()) {
                DB::table('core_role_permissions')
                    ->where('role_id', $dosenId)
                    ->whereIn('permission_id', $revokedIds)
                    ->delete();
            }

            $grantedIds = DB::table('core_permissions')
                ->whereIn('slug', self::DOSEN_GRANTED_SLUGS)
                ->pluck('id');
            foreach ($grantedIds as $permId) {
                DB::table('core_role_permissions')->updateOrInsert([
                    'role_id' => $dosenId,
                    'permission_id' => $permId,
                ]);
            }
        }

        $tendikId = DB::table('core_roles')->where('slug', 'tendik')->value('id');
        if ($tendikId) {
            $tendikPermIds = DB::table('core_permissions')
                ->whereIn('slug', self::TENDIK_GRANTED_SLUGS)
                ->pluck('id');
            foreach ($tendikPermIds as $permId) {
                DB::table('core_role_permissions')->updateOrInsert([
                    'role_id' => $tendikId,
                    'permission_id' => $permId,
                ]);
            }
        }

        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role')) {
            return;
        }

        $adminLppmId = DB::table('core_roles')->where('slug', 'admin_lppm')->value('id');
        if ($adminLppmId) {
            $allSippmMenuIds = DB::table('core_menus')->where('module', 'sippm')->pluck('id');
            foreach ($allSippmMenuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert([
                    'menu_id' => $menuId,
                    'role_id' => $adminLppmId,
                ]);
            }
        }

        $memberMenuIds = DB::table('core_menus')
            ->where('module', 'sippm')
            ->whereIn('url', self::MEMBER_MENU_URLS)
            ->pluck('id');

        $allSippmMenuIds = DB::table('core_menus')
            ->where('module', 'sippm')
            ->pluck('id');

        foreach (array_filter([$dosenId, $tendikId]) as $roleId) {
            // Pastikan menu non-member (Master, Reviewer, Laporan Prodi, IKU 5) tidak terpasang untuk dosen/tendik
            if ($allSippmMenuIds->isNotEmpty()) {
                $disallowedIds = $allSippmMenuIds->diff($memberMenuIds);
                if ($disallowedIds->isNotEmpty()) {
                    DB::table('core_menu_role')
                        ->where('role_id', $roleId)
                        ->whereIn('menu_id', $disallowedIds->all())
                        ->delete();
                }
            }

            foreach ($memberMenuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert([
                    'menu_id' => $menuId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Tidak mencabut ulang menu/permission untuk menjaga integritas operasional.
    }
};
