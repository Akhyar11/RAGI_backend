<?php

namespace Database\Seeders\Simpeg;

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class SimpegAnalitikSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Ambil permission resmi simpeg.pegawai.read
        $readPerm = Permission::where('slug', 'simpeg.pegawai.read')->first();

        // 2. Daftarkan Menu "Analitik Pegawai" di bawah MANAJEMEN KEPEGAWAIAN
        $parentMenu = Menu::where('module', 'simpeg')
            ->where(function ($q) {
                $q->where('url', '#kepegawaian_simpeg')
                    ->orWhere('name', 'MANAJEMEN KEPEGAWAIAN');
            })
            ->first();

        $parentId = $parentMenu ? $parentMenu->id : null;

        $menu = Menu::updateOrCreate(
            [
                'module' => 'simpeg',
                'url' => '/simpeg/analitik',
            ],
            [
                'parent_id' => $parentId,
                'name' => 'Analitik Pegawai',
                'icon' => 'FaChartPie',
                'permission_id' => $readPerm?->id,
                'order_index' => 2,
                'is_active' => true,
            ]
        );

        // 3. Pastikan role pengelola SDM & admin tetap terhubung ke menu Analitik Pegawai
        $roleIds = Role::whereIn('slug', ['superadmin', 'admin', 'admin_simpeg', 'operator_sdm'])
            ->pluck('id')
            ->all();

        if (! empty($roleIds)) {
            $menu->roles()->syncWithoutDetaching($roleIds);
        }
    }
}
