<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PRODI_GRANTED_SLUGS = [
        'sippm.dashboard.read',
        'sippm.proposal.read',
        'sippm.proposal.create',
        'sippm.proposal.update',
        'sippm.proposal.delete',
        'sippm.proposal.submit',
        'sippm.proposal.finalize',
        'sippm.proposal.assign_reviewer',
        'sippm.reviewer.read',
        'sippm.reviewer.evaluate',
        'sippm.periode.read',
        'sippm.skema.read',
        'sippm.rubrik.read',
        'sippm.luaran.read',
        'sippm.luaran.create',
        'sippm.iku5.read',
        'sippm.kontrak.read',
        'sippm.pengumuman.read',
    ];

    private const PRODI_MENU_URLS = [
        '/sippm',
        '#proposal_sippm',
        '/sippm/proposal',
        '/sippm/reviewer',
        '/sippm/pengumuman',
        '/sippm/kontrak',
        '/sippm/monev',
        '/sippm/laporan-akhir',
        '#luaran_sippm',
        '/sippm/luaran/publikasi',
        '/sippm/luaran/hki',
        '/sippm/iku5-standards',
        '#reviewer_sippm',
        '/sippm/prodi',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('core_roles') || ! Schema::hasTable('core_permissions') || ! Schema::hasTable('core_role_permissions')) {
            return;
        }

        $prodiRoleIds = DB::table('core_roles')
            ->whereIn('slug', ['admin_sippm_prodi', 'kaprodi', 'wakil_prodi'])
            ->pluck('id');

        if ($prodiRoleIds->isEmpty()) {
            return;
        }

        $permIds = DB::table('core_permissions')
            ->whereIn('slug', self::PRODI_GRANTED_SLUGS)
            ->pluck('id');

        foreach ($prodiRoleIds as $roleId) {
            foreach ($permIds as $permId) {
                DB::table('core_role_permissions')->updateOrInsert([
                    'role_id' => $roleId,
                    'permission_id' => $permId,
                ]);
            }
        }

        // Cabut sippm.master.read dari role prodi agar halaman master referensi tetap khusus Admin LPPM
        $masterReadPermId = DB::table('core_permissions')->where('slug', 'sippm.master.read')->value('id');
        if ($masterReadPermId) {
            DB::table('core_role_permissions')
                ->whereIn('role_id', $prodiRoleIds)
                ->where('permission_id', $masterReadPermId)
                ->delete();
        }

        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role')) {
            return;
        }

        // Pastikan menu /sippm/prodi memiliki permission_id = sippm.iku5.read agar tidak terbuka ke role tanpa izin IKU 5
        $iku5ReadPermId = DB::table('core_permissions')
            ->where('slug', 'sippm.iku5.read')
            ->value('id');

        if ($iku5ReadPermId) {
            DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '/sippm/prodi')
                ->whereNull('permission_id')
                ->update([
                    'permission_id' => $iku5ReadPermId,
                    'updated_at' => now(),
                ]);
        }

        $prodiMenuIds = DB::table('core_menus')
            ->where('module', 'sippm')
            ->whereIn('url', self::PRODI_MENU_URLS)
            ->pluck('id');

        foreach ($prodiRoleIds as $roleId) {
            foreach ($prodiMenuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert([
                    'menu_id' => $menuId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_roles') || ! Schema::hasTable('core_permissions')) {
            return;
        }

        $prodiRoleIds = DB::table('core_roles')
            ->whereIn('slug', ['admin_sippm_prodi', 'kaprodi', 'wakil_prodi'])
            ->pluck('id');

        $iku5ReadPermId = DB::table('core_permissions')->where('slug', 'sippm.iku5.read')->value('id');
        if ($iku5ReadPermId && Schema::hasTable('core_role_permissions')) {
            DB::table('core_role_permissions')
                ->whereIn('role_id', $prodiRoleIds)
                ->where('permission_id', $iku5ReadPermId)
                ->delete();
        }
    }
};
