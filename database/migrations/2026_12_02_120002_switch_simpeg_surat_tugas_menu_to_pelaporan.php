<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sembunyikan menu "Surat Tugas & LPJ" (/simpeg/surat-tugas) untuk sementara
 * dan tampilkan menu "Pelaporan Surat Tugas" (/simpeg/pelaporan-surat-tugas).
 * Idempoten.
 */
return new class extends Migration
{
    private const OLD_URL = '/simpeg/surat-tugas';
    private const NEW_URL = '/simpeg/pelaporan-surat-tugas';
    private const PARENT_URL = '#layanan_simpeg';
    private const PERMISSION_SLUG = 'simpeg.surat_tugas.read';

    public function up(): void
    {
        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role')) {
            return;
        }

        $oldMenu = DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', self::OLD_URL)
            ->first();

        // Nonaktifkan menu pengajuan lama tanpa menghapus relasi role-nya
        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', self::OLD_URL)
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

        $parentId = DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', self::PARENT_URL)
            ->value('id');

        if (! $parentId) {
            return;
        }

        $permissionId = Schema::hasTable('core_permissions')
            ? DB::table('core_permissions')->where('slug', self::PERMISSION_SLUG)->value('id')
            : null;

        $data = [
            'parent_id' => $parentId,
            'name' => 'Pelaporan Surat Tugas',
            'icon' => 'FaClipboardCheck',
            'module' => 'simpeg',
            'permission_id' => $permissionId,
            'order_index' => 7,
            'is_active' => true,
            'updated_at' => now(),
        ];

        $newMenuId = DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', self::NEW_URL)
            ->value('id');

        if ($newMenuId) {
            DB::table('core_menus')->where('id', $newMenuId)->update($data);
        } else {
            $newMenuId = DB::table('core_menus')->insertGetId($data + [
                'url' => self::NEW_URL,
                'created_at' => now(),
            ]);
        }

        // Salin akses role dari menu lama + pastikan role inti SIMPEG mendapat akses
        $roleIds = collect();
        if ($oldMenu) {
            $roleIds = $roleIds->merge(
                DB::table('core_menu_role')->where('menu_id', $oldMenu->id)->pluck('role_id')
            );
        }

        if (Schema::hasTable('core_roles')) {
            $coreRoleIds = DB::table('core_roles')
                ->whereIn('slug', ['superadmin', 'admin', 'admin_simpeg', 'dosen', 'tendik', 'pimpinan'])
                ->pluck('id');
            $roleIds = $roleIds->merge($coreRoleIds);
        }

        foreach ($roleIds->unique()->filter() as $roleId) {
            DB::table('core_menu_role')->updateOrInsert([
                'menu_id' => $newMenuId,
                'role_id' => $roleId,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', self::NEW_URL)
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

        DB::table('core_menus')
            ->where('module', 'simpeg')
            ->where('url', self::OLD_URL)
            ->update([
                'is_active' => true,
                'updated_at' => now(),
            ]);
    }
};
