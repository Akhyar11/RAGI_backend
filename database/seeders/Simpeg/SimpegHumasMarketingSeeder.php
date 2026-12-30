<?php

namespace Database\Seeders\Simpeg;

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Simpeg\MasterJenisIzinJamKerja;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class SimpegHumasMarketingSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Master jenis izin parsial "Presentasi Humas" (idempoten)
        if (Schema::hasTable('simpeg_master_jenis_izin_jam_kerja')) {
            $kodeSeed = 'IZIN_PRESENTASI_HUMAS';
            $nextUrutan = max(5, (int) (MasterJenisIzinJamKerja::max('urutan') ?? 0) + 1);

            MasterJenisIzinJamKerja::updateOrCreate(
                ['kode' => $kodeSeed],
                [
                    'nama' => 'Presentasi Humas',
                    'tipe_potongan' => MasterJenisIzinJamKerja::TIPE_TIDAK_POTONG,
                    'is_exempt_app_attendance' => true,
                    'deskripsi' => 'Izin parsial kegiatan presentasi humas/marketing di luar kampus. Bila disetujui, pegawai tidak diwajibkan melakukan absensi masuk/pulang menggunakan aplikasi.',
                    'urutan' => MasterJenisIzinJamKerja::where('kode', $kodeSeed)->value('urutan') ?? $nextUrutan,
                    'is_active' => true,
                ]
            );
        }

        // 2. Pastikan role Humas / Marketing terpasang dengan permission & menu terpusat
        if (! Schema::hasTable('core_roles')) {
            return;
        }

        $humasRole = Role::firstOrCreate(
            ['slug' => RoleSeeder::HUMAS_MARKETING],
            [
                'name' => 'Humas / Marketing',
                'description' => 'Staf Humas dan Marketing dengan akses portal mandiri pegawai, pengajuan izin parsial (termasuk Presentasi Humas), dan presensi.',
                'is_active' => true,
            ]
        );

        if (Schema::hasTable('core_permissions') && Schema::hasTable('core_role_permissions')) {
            $perms = Permission::whereIn('slug', PermissionSeeder::HUMAS_MARKETING_PERMISSIONS)->get();
            foreach ($perms as $perm) {
                RolePermission::firstOrCreate([
                    'role_id' => $humasRole->id,
                    'permission_id' => $perm->id,
                ]);
            }
        }

        // Sinkronkan menu self-service mengikuti mapping menu role tendik yang aktif di DB (tanpa hardcode URL)
        if (Schema::hasTable('core_menus') && Schema::hasTable('core_menu_role')) {
            $referenceRole = Role::where('slug', 'tendik')->first();
            if ($referenceRole) {
                $menuIds = $referenceRole->menus()->pluck('core_menus.id')->all();
                if ($menuIds !== []) {
                    $humasRole->menus()->syncWithoutDetaching($menuIds);
                }
            }
        }
    }
}
