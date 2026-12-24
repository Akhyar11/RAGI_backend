<?php

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('core_roles')) {
            return;
        }

        $magangRole = Role::firstOrCreate(
            ['slug' => 'magang'],
            [
                'name' => 'Magang',
                'description' => 'Peserta magang (termasuk mahasiswa magang) dengan akses absensi tanpa masuk ke rekap bundle & payroll',
                'is_active' => true,
            ]
        );

        if (Schema::hasTable('core_permissions') && Schema::hasTable('core_role_permissions')) {
            $perms = Permission::whereIn('slug', [
                'simpeg.dashboard.read',
                'simpeg.presensi.read',
                'simpeg.presensi.create',
            ])->get();

            foreach ($perms as $perm) {
                RolePermission::firstOrCreate([
                    'role_id' => $magangRole->id,
                    'permission_id' => $perm->id,
                ]);
            }
        }

        if (Schema::hasTable('core_menus') && Schema::hasTable('core_menu_role')) {
            $menuIds = Menu::where('module', 'simpeg')
                ->whereIn('url', ['/simpeg', '#layanan_simpeg', '/simpeg/presensi'])
                ->pluck('id')
                ->all();

            $akunMenuIds = Menu::where('url', '#akun_keamanan')
                ->orWhere('url', 'like', '/profile%')
                ->orWhere('url', '/dashboard')
                ->pluck('id')
                ->all();

            $attachIds = array_values(array_unique(array_merge($menuIds, $akunMenuIds)));
            if ($attachIds !== []) {
                $magangRole->menus()->syncWithoutDetaching($attachIds);
            }
        }
    }

    public function down(): void
    {
        // Biarkan role magang tetap aman jika ada user tertaut; tidak dihapus paksa.
    }
};
