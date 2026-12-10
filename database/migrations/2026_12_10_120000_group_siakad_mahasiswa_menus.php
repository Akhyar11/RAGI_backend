<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sidebar SIAKAD mahasiswa dijadikan satu grup "AKADEMIK" (Dashboard, Biodata, Jadwal, KRS, Nilai).
 *
 * Menu lama (grup DASHBOARD AKADEMIK & PERKULIAHAN) tetap dipakai peran lain; mahasiswa hanya dilepas dari
 * pemetaan menu lama tersebut. Idempoten. Definisi yang sama ada di `menu_definitions.php` untuk instalasi baru.
 */
return new class extends Migration
{
    private const GROUP_URL = '#akademik_mahasiswa';

    /** Menu lama yang tidak lagi ditampilkan ke mahasiswa karena sudah digabung ke grup baru. */
    private const OLD_URLS = ['#dashboard_siakad', '#perkuliahan_siakad', '/siakad', '/siakad/nilai', '/siakad/perkuliahan/kelas'];

    public function up(): void
    {
        if (! Schema::hasTable('core_menus') || ! Schema::hasTable('core_menu_role') || ! Schema::hasTable('core_roles')) {
            return;
        }

        $roleId = DB::table('core_roles')->where('slug', 'mahasiswa')->value('id');
        if (! $roleId) {
            return;
        }

        $now = now();
        $permission = fn (string $slug) => Schema::hasTable('core_permissions')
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
            ['url' => '/siakad', 'name' => 'Dashboard', 'icon' => 'FaGraduationCap', 'perm' => 'siakad.dashboard.read', 'order' => 1],
            ['url' => '/siakad/profil', 'name' => 'Biodata Mahasiswa', 'icon' => 'FaUser', 'perm' => null, 'order' => 2],
            ['url' => '/siakad/perkuliahan/kelas', 'name' => 'Jadwal Perkuliahan', 'icon' => 'FaCalendarCheck', 'perm' => 'siakad.kelas.read', 'order' => 3],
            ['url' => '/siakad/krs', 'name' => 'KRS Mandiri', 'icon' => 'FaClipboardCheck', 'perm' => 'siakad.krs.read', 'order' => 4],
            ['url' => '/siakad/nilai', 'name' => 'Nilai', 'icon' => 'FaAward', 'perm' => 'siakad.nilai.read', 'order' => 5],
        ];

        $newMenuIds = [$groupId];
        foreach ($children as $child) {
            // Menu bawaan khusus mahasiswa (Biodata, KRS) dipindah ke grup baru; sisanya dibuat baris baru di grup ini
            // supaya peran lain tetap memakai grup lamanya.
            $reusable = in_array($child['url'], ['/siakad/profil', '/siakad/krs'], true)
                ? DB::table('core_menus')->where('url', $child['url'])->where('module', 'siakad')->value('id')
                : null;

            $match = $reusable
                ? ['id' => $reusable]
                : ['url' => $child['url'], 'module' => 'siakad', 'parent_id' => $groupId];

            $newMenuIds[] = $upsert($match, [
                'parent_id' => $groupId,
                'name' => $child['name'],
                'icon' => $child['icon'],
                'permission_id' => $child['perm'] ? $permission($child['perm']) : null,
                'order_index' => $child['order'],
                'is_active' => true,
            ]);
        }

        // Lepas mahasiswa dari menu lama yang sudah digabung.
        $oldIds = DB::table('core_menus')->where('module', 'siakad')->whereIn('url', self::OLD_URLS)
            ->whereNotIn('id', $newMenuIds)->pluck('id');
        DB::table('core_menu_role')->where('role_id', $roleId)->whereIn('menu_id', $oldIds)->delete();

        foreach ($newMenuIds as $menuId) {
            DB::table('core_menu_role')->updateOrInsert(['menu_id' => $menuId, 'role_id' => $roleId]);
        }
        // Menu baru tampil juga untuk admin/superadmin mengikuti aturan MenuSeeder (semua menu).
        $adminRoleIds = DB::table('core_roles')->whereIn('slug', ['superadmin', 'admin'])->pluck('id');
        foreach ($adminRoleIds as $adminRoleId) {
            foreach ($newMenuIds as $menuId) {
                DB::table('core_menu_role')->updateOrInsert(['menu_id' => $menuId, 'role_id' => $adminRoleId]);
            }
        }
    }

    public function down(): void
    {
        // Tidak dibalik otomatis: pemetaan menu lama per peran dibangun ulang oleh MenuSeeder bila diperlukan.
    }
};
