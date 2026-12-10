<?php

namespace Database\Seeders\IAM;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sidebar SIAKAD mahasiswa: satu grup "AKADEMIK" berisi Dashboard, Biodata Mahasiswa, Jadwal Perkuliahan,
 * Kartu Rencana Studi, Kartu Hasil Studi, dan Rencana Pembelajaran Semester.
 *
 * Berbeda dari MenuSeeder (yang mengosongkan seluruh tabel menu), seeder ini idempoten dan hanya menyentuh
 * menu SIAKAD mahasiswa, sehingga aman dijalankan di server berjalan:
 *   php artisan db:seed --class="Database\Seeders\IAM\SiakadMahasiswaMenuSeeder" --force
 * Definisi yang sama ada di `menu_definitions.php` untuk instalasi baru.
 */
class SiakadMahasiswaMenuSeeder extends Seeder
{
    private const GROUP_URL = '#akademik_mahasiswa';

    /** Menu lama (grup Dashboard Akademik & Perkuliahan) yang tidak lagi ditampilkan ke mahasiswa. */
    private const OLD_URLS = ['#dashboard_siakad', '#perkuliahan_siakad', '/siakad', '/siakad/nilai', '/siakad/perkuliahan/kelas'];

    /** Menu bawaan khusus mahasiswa yang dipindahkan (bukan dibuat ulang) ke grup baru. */
    private const REUSED_URLS = ['/siakad/profil', '/siakad/krs'];

    public function run(): void
    {
        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role') || ! Schema::hasTable('core_roles')) {
            return;
        }

        $roleId = DB::table('core_roles')->where('slug', 'mahasiswa')->value('id');
        if (! $roleId) {
            return;
        }

        $now = now();
        $permissionId = fn (?string $slug) => $slug && Schema::hasTable('core_permissions')
            ? DB::table('core_permissions')->where('slug', $slug)->value('id')
            : null;

        $upsert = function (array $match, array $data) use ($now): int {
            $id = DB::table('core_menus')->where($match)->value('id');
            if ($id) {
                DB::table('core_menus')->where('id', $id)->update($data + ['updated_at' => $now]);

                return (int) $id;
            }

            return (int) DB::table('core_menus')->insertGetId($data + $match + ['created_at' => $now, 'updated_at' => $now]);
        };

        $groupId = $upsert(
            ['url' => self::GROUP_URL, 'module' => 'siakad'],
            ['parent_id' => null, 'name' => 'AKADEMIK', 'icon' => 'FaGraduationCap', 'permission_id' => null, 'order_index' => 1, 'is_active' => true]
        );

        $children = [
            ['url' => '/siakad', 'name' => 'Dashboard', 'icon' => 'FaGraduationCap', 'permission' => 'siakad.dashboard.read', 'order' => 1],
            ['url' => '/siakad/profil', 'name' => 'Biodata Mahasiswa', 'icon' => 'FaUser', 'permission' => null, 'order' => 2],
            ['url' => '/siakad/perkuliahan/kelas', 'name' => 'Jadwal Perkuliahan', 'icon' => 'FaCalendarCheck', 'permission' => 'siakad.kelas.read', 'order' => 3],
            ['url' => '/siakad/krs', 'name' => 'Kartu Rencana Studi', 'icon' => 'FaClipboardCheck', 'permission' => 'siakad.krs.read', 'order' => 4],
            ['url' => '/siakad/nilai', 'name' => 'Kartu Hasil Studi', 'icon' => 'FaAward', 'permission' => 'siakad.nilai.read', 'order' => 5],
            ['url' => '/siakad/rps', 'name' => 'Rencana Pembelajaran Semester', 'icon' => 'FaFileSignature', 'permission' => null, 'order' => 6],
        ];

        $menuIds = [$groupId];
        foreach ($children as $child) {
            // Baris bawaan khusus mahasiswa dipindah ke grup baru; sisanya dibuat di grup ini supaya
            // peran lain tetap memakai grup lamanya.
            $reusable = in_array($child['url'], self::REUSED_URLS, true)
                ? DB::table('core_menus')->where('url', $child['url'])->where('module', 'siakad')->value('id')
                : null;
            $match = $reusable
                ? ['id' => $reusable]
                : ['url' => $child['url'], 'module' => 'siakad', 'parent_id' => $groupId];

            $menuIds[] = $upsert($match, [
                'parent_id' => $groupId,
                'name' => $child['name'],
                'icon' => $child['icon'],
                'permission_id' => $permissionId($child['permission']),
                'order_index' => $child['order'],
                'is_active' => true,
            ]);
        }

        // Lepas mahasiswa dari menu lama yang sudah digabung.
        $oldIds = DB::table('core_menus')->where('module', 'siakad')->whereIn('url', self::OLD_URLS)
            ->whereNotIn('id', $menuIds)->pluck('id');
        DB::table('core_menu_role')->where('role_id', $roleId)->whereIn('menu_id', $oldIds)->delete();

        $roleIds = DB::table('core_roles')->whereIn('slug', ['mahasiswa', 'superadmin', 'admin'])->pluck('id');
        foreach ($roleIds as $id) {
            foreach ($menuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert(['menu_id' => $menuId, 'role_id' => $id]);
            }
        }
    }
}
