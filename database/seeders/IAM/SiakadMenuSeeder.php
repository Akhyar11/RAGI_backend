<?php

namespace Database\Seeders\IAM;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyusun ulang sidebar SIAKAD per kelompok pengguna (lihat `menus/siakad/*.php`).
 *
 * Berbeda dari MenuSeeder yang mengosongkan seluruh tabel menu, seeder ini idempoten dan hanya menyentuh
 * menu SIAKAD. Baris lama DIPINDAHKAN (ID tetap), sehingga mapping role dan plotting Admin OBE tidak hilang.
 * Menu yang tidak ada di definisi dibiarkan di grupnya.
 *   php artisan db:seed --class="Database\Seeders\IAM\SiakadMenuSeeder" --force
 */
class SiakadMenuSeeder extends Seeder
{
    private const FILES = ['mahasiswa', 'dosen', 'obe', 'akademik'];

    /** @var array<int, true> baris menu yang sudah dipakai satu definisi */
    private array $claimed = [];

    public function run(): void
    {
        if (! Schema::hasTable('core_menus') || ! Schema::hasColumn('core_menus', 'section')) {
            return;
        }

        $this->claimed = [];
        $groups = [];
        foreach (self::FILES as $file) {
            $groups = array_merge($groups, require __DIR__ . "/menus/siakad/{$file}.php");
        }

        DB::transaction(function () use ($groups): void {
            // RPS & Input Nilai dosen punya alamat sendiri (/siakad/dosen/*), terpisah dari milik mahasiswa.
            // Baris lama di grup Dashboard Akademik hanya di-rename (ID tetap) agar mapping role tidak hilang.
            $dashboardId = $this->find('#dashboard_siakad', null);
            if ($dashboardId) {
                foreach (['/siakad/rps' => '/siakad/dosen/rps', '/siakad/nilai' => '/siakad/dosen/nilai'] as $lama => $baru) {
                    $lamaRow = DB::table('core_menus')->where('module', 'siakad')->where('parent_id', $dashboardId)->where('url', $lama);
                    if (! DB::table('core_menus')->where('module', 'siakad')->where('parent_id', $dashboardId)->where('url', $baru)->exists()) {
                        $lamaRow->update(['url' => $baru, 'updated_at' => now()]);
                    } else {
                        // URL baru sudah ada di grup yang sama: baris lama disembunyikan agar tidak muncul ganda.
                        $lamaRow->update(['is_active' => false, 'updated_at' => now()]);
                    }
                }
            }

            $targets = array_column($groups, 'url');
            $ids = [];

            foreach ($groups as $group) {
                $groupId = $this->upsert($group, $this->find($group['url'], null));
                foreach ($group['children'] ?? [] as $child) {
                    $ids[$group['url']][$child['url']] = $this->upsert($child, $this->findChild($child, $groupId, $targets), $groupId);
                }
            }

            // Menu yang punya salinan khusus: peran dipindah supaya tidak melihatnya dua kali.
            $this->moveRole('dosen', $this->menuId('/siakad/perkuliahan/kelas', '#perkuliahan_siakad'), $ids['#dashboard_siakad']['/siakad/perkuliahan/kelas'] ?? null);
            $this->moveRole('admin_siakad', $ids['#dashboard_siakad']['/siakad'] ?? null, $ids['#status_siakad']['/siakad'] ?? null);
            $this->moveRole('admin_siakad', $ids['#akademik_mahasiswa']['/siakad/krs'] ?? null, $ids['#perkuliahan_siakad']['/siakad/krs'] ?? null);

            // Grup lama yang sudah kosong disembunyikan.
            foreach (['#ta_siakad', '#krs_obe', '#settings_obe'] as $url) {
                $id = $this->find($url, null);
                if ($id && ! DB::table('core_menus')->where('parent_id', $id)->exists()) {
                    DB::table('core_menus')->where('id', $id)->update(['is_active' => false, 'updated_at' => now()]);
                }
            }
        });
    }

    private function find(string $url, ?int $parentId): ?int
    {
        $query = DB::table('core_menus')->where('module', 'siakad')->where('url', $url);
        $parentId ? $query->where('parent_id', $parentId) : $query->whereNull('parent_id');

        return $query->value('id');
    }

    /** Cari di grup tujuan, lalu grup asal (`dari`), lalu di grup lama mana pun. */
    private function findChild(array $child, int $groupId, array $targets): ?int
    {
        $free = fn () => DB::table('core_menus')->where('module', 'siakad')->where('url', $child['url'])
            ->whereNotNull('parent_id')->whereNotIn('id', array_keys($this->claimed));

        $id = $free()->where('parent_id', $groupId)->value('id');
        if ($id || empty($child['dari'])) {
            return $id;
        }

        $from = $this->find($child['dari'], null);
        $id = $from ? $free()->where('parent_id', $from)->value('id') : null;

        return $id ?? $free()->whereNotIn('parent_id', DB::table('core_menus')->where('module', 'siakad')
            ->whereNull('parent_id')->whereIn('url', $targets)->pluck('id'))->value('id');
    }

    private function menuId(string $url, string $groupUrl): ?int
    {
        $groupId = $this->find($groupUrl, null);

        return $groupId ? $this->find($url, $groupId) : null;
    }

    private function upsert(array $menu, ?int $id, ?int $parentId = null): int
    {
        $data = [
            'parent_id' => $parentId,
            'name' => $menu['name'],
            'icon' => $menu['icon'],
            'order_index' => $menu['order_index'],
            'section' => $parentId ? null : ($menu['section'] ?? null),
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('core_menus')->where('id', $id)->update($data);
        } else {
            $permissionId = isset($menu['permission_slug'])
                ? DB::table('core_permissions')->where('slug', $menu['permission_slug'])->value('id')
                : null;
            $id = (int) DB::table('core_menus')->insertGetId($data + [
                'url' => $menu['url'], 'module' => 'siakad', 'permission_id' => $permissionId,
                'is_active' => true, 'created_at' => now(),
            ]);

            $roles = array_merge($menu['role_slugs'] ?? [], ['superadmin', 'admin']);
            foreach (DB::table('core_roles')->whereIn('slug', $roles)->pluck('id') as $roleId) {
                DB::table('core_menu_role')->updateOrInsert(['menu_id' => $id, 'role_id' => $roleId]);
            }
        }

        $this->claimed[$id] = true;

        return (int) $id;
    }

    private function moveRole(string $slug, ?int $from, ?int $to): void
    {
        $roleId = DB::table('core_roles')->where('slug', $slug)->value('id');
        if (! $roleId || ! $from || ! $to || $from === $to) {
            return;
        }

        foreach (['core_menu_role', 'siakad_admin_obe_role_menus'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->where('role_id', $roleId)->where('menu_id', $from);
            $old = $rows->first();
            if (! $old) {
                continue;
            }
            $new = (array) $old;
            unset($new['id']);
            $new['menu_id'] = $to;
            if (! DB::table($table)->where('role_id', $roleId)->where('menu_id', $to)->exists()) {
                DB::table($table)->insert($new);
            }
            $rows->delete();
        }
    }
}
