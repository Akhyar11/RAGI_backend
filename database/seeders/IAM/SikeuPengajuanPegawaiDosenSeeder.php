<?php

namespace Database\Seeders\IAM;

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SikeuPengajuanPegawaiDosenSeeder extends Seeder
{
    private const TARGET_ROLE_SLUGS = ['dosen', 'tendik', 'admin_lppm'];

    private const TARGET_MENU_URL = '/sikeu/pengajuan';

    /**
     * Memberikan akses fitur Pengajuan Operasional SIKEU (`sikeu.pengajuan.read`,
     * `sikeu.pengajuan.create`, dan menu `/sikeu/pengajuan`) kepada role
     * Dosen (`dosen`), Pegawai/Tendik (`tendik`), dan Admin LPPM (`admin_lppm`).
     */
    public function run(): void
    {
        DB::transaction(function () {
            $permissions = [
                [
                    'slug' => 'sikeu.pengajuan.read',
                    'name' => 'Lihat Pengajuan Operasional',
                    'module' => 'sikeu',
                    'action' => 'read',
                    'description' => 'Melihat daftar & rincian pengajuan operasional',
                ],
                [
                    'slug' => 'sikeu.pengajuan.create',
                    'name' => 'Buat Pengajuan Operasional',
                    'module' => 'sikeu',
                    'action' => 'create',
                    'description' => 'Membuat pengajuan barang / non-barang baru',
                ],
            ];

            $permissionIds = [];
            foreach ($permissions as $permData) {
                $perm = Permission::updateOrCreate(
                    ['slug' => $permData['slug']],
                    [
                        'name' => $permData['name'],
                        'module' => $permData['module'],
                        'action' => $permData['action'],
                        'description' => $permData['description'],
                    ]
                );
                $permissionIds[] = $perm->id;
            }

            $menu = Menu::where('url', self::TARGET_MENU_URL)->first();
            if (! $menu) {
                throw new \RuntimeException('Menu '.self::TARGET_MENU_URL.' belum terdaftar; jalankan seeder menu terlebih dahulu.');
            }

            $targetRoles = Role::whereIn('slug', self::TARGET_ROLE_SLUGS)->get();
            if ($targetRoles->count() !== count(self::TARGET_ROLE_SLUGS)) {
                throw new \RuntimeException('Role master dosen/tendik/admin_lppm belum terdaftar.');
            }

            foreach ($targetRoles as $role) {
                foreach ($permissionIds as $permissionId) {
                    RolePermission::firstOrCreate([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                    ]);
                }

                $role->menus()->syncWithoutDetaching([$menu->id]);
            }
        });
    }
}
