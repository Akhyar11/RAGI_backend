<?php

namespace Tests\Feature;

use Database\Seeders\IAM\MenuSeeder;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Database\Seeders\IAM\SiakadMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Susunan sidebar SIAKAD per kelompok: baris lama dipindahkan (ID tetap), aman diulang.
 */
class SiakadMenuSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        // Migrasi lama sudah mengisi menu; tiap skenario mulai dari menu SIAKAD kosong.
        DB::table('core_menus')->where('module', 'siakad')->delete();
    }

    private function menu(string $url, ?int $parent = null, array $roles = []): int
    {
        $id = DB::table('core_menus')->insertGetId(['parent_id' => $parent, 'name' => $url, 'url' => $url, 'icon' => 'x', 'module' => 'siakad', 'order_index' => 1, 'is_active' => true]);
        foreach (DB::table('core_roles')->whereIn('slug', $roles)->pluck('id') as $roleId) {
            DB::table('core_menu_role')->insert(['menu_id' => $id, 'role_id' => $roleId]);
        }

        return $id;
    }

    private function snapshot(): array
    {
        return DB::table('core_menus')->orderBy('id')->get(['id', 'parent_id', 'name', 'section', 'order_index', 'is_active'])->map(fn ($r) => (array) $r)->all();
    }

    public function test_baris_lama_dipindahkan_tanpa_ganti_id_dan_idempoten(): void
    {
        $dash = $this->menu('#dashboard_siakad');
        $kuliah = $this->menu('#perkuliahan_siakad');
        $jadwal = $this->menu('/siakad/perkuliahan/kelas', $kuliah, ['dosen', 'admin_siakad']);
        $krs = $this->menu('#krs_obe');
        $paket = $this->menu('/siakad/obe/krs/paket', $krs, ['admin']);
        $master = $this->menu('#obe_siakad');
        $tambahan = $this->menu('/siakad/obe/cpmk', $master);
        $rps = $this->menu('/siakad/rps', $dash, ['dosen']);

        $this->seed(SiakadMenuSeeder::class);

        $row = fn (int $id) => DB::table('core_menus')->find($id);
        $this->assertSame([$kuliah, 'Perkuliahan', 'Akademik'], [$row($paket)->parent_id, $row($kuliah)->name, $row($kuliah)->section]);
        $this->assertSame([$dash, 'RPS Saya', 'Dosen'], [$row($rps)->parent_id, $row($rps)->name, $row($dash)->section]);
        $this->assertSame($master, $row($tambahan)->parent_id);
        $this->assertFalse((bool) $row($krs)->is_active);

        // Dosen melihat jadwal lewat salinan di kelompoknya, bukan dua kali.
        $dosenId = DB::table('core_roles')->where('slug', 'dosen')->value('id');
        $milikDosen = DB::table('core_menus')->whereIn('id', DB::table('core_menu_role')->where('role_id', $dosenId)->pluck('menu_id'))
            ->where('url', '/siakad/perkuliahan/kelas')->pluck('parent_id')->all();
        $this->assertSame([$dash], $milikDosen);
        $this->assertSame($kuliah, $row($jadwal)->parent_id);

        $sebelum = $this->snapshot();
        $this->seed(SiakadMenuSeeder::class);
        $this->assertSame($sebelum, $this->snapshot());
    }

    public function test_setiap_grup_siakad_punya_kelompok_resmi_dan_nama_unik(): void
    {
        $rentang = ['Mahasiswa' => [10, 19], 'Dosen' => [20, 29], 'OBE' => [30, 49], 'Akademik' => [50, 79], 'Lainnya' => [90, 999]];
        $grup = array_values(array_filter(\App\Support\MenuCatalog::definitions(), fn ($g) => $g['module'] === 'siakad'));

        foreach ($grup as $g) {
            $this->assertArrayHasKey($g['section'] ?? '', $rentang, "Grup {$g['name']} tanpa kelompok resmi");
            [$min, $max] = $rentang[$g['section']];
            $this->assertTrue($g['order_index'] >= $min && $g['order_index'] <= $max, "order_index {$g['name']} di luar rentang");
        }
        $this->assertSame(count($grup), count(array_unique(array_column($grup, 'name'))));
    }

    public function test_instalasi_baru_tidak_menghasilkan_menu_ganda(): void
    {
        $this->seed(MenuSeeder::class);
        $jumlah = DB::table('core_menus')->count();

        $this->seed(SiakadMenuSeeder::class);

        $this->assertSame($jumlah, DB::table('core_menus')->count());
        $this->assertSame(['Mahasiswa', 'Dosen', 'OBE', 'Akademik', 'Lainnya'], DB::table('core_menus')
            ->where('module', 'siakad')->whereNull('parent_id')->where('is_active', true)
            ->orderBy('order_index')->pluck('section')->unique()->values()->all());
    }

    public function test_menu_dosen_rps_dan_nilai_dipindah_ke_path_dosen_tanpa_ganti_id_dan_idempoten(): void
    {
        $dash = $this->menu('#dashboard_siakad');
        $rps = $this->menu('/siakad/rps', $dash, ['dosen']);
        $nilai = $this->menu('/siakad/nilai', $dash, ['dosen']);
        $dosenId = DB::table('core_roles')->where('slug', 'dosen')->value('id');

        $this->seed(SiakadMenuSeeder::class);
        $this->seed(SiakadMenuSeeder::class);

        $row = fn (int $id) => DB::table('core_menus')->find($id);
        $this->assertSame([$dash, '/siakad/dosen/rps'], [$row($rps)->parent_id, $row($rps)->url]);
        $this->assertSame([$dash, '/siakad/dosen/nilai'], [$row($nilai)->parent_id, $row($nilai)->url]);
        $this->assertSame(
            [$rps, $nilai],
            DB::table('core_menu_role')->where('role_id', $dosenId)->whereIn('menu_id', [$rps, $nilai])->orderBy('menu_id')->pluck('menu_id')->map(fn ($id) => (int) $id)->all()
        );

        // Tidak ada duplikat URL dosen di grup yang sama, dan URL lama tidak tersisa pada grup tersebut.
        $this->assertSame(1, DB::table('core_menus')->where('parent_id', $dash)->where('url', '/siakad/dosen/rps')->count());
        $this->assertSame(1, DB::table('core_menus')->where('parent_id', $dash)->where('url', '/siakad/dosen/nilai')->count());
        $this->assertSame(0, DB::table('core_menus')->where('parent_id', $dash)->whereIn('url', ['/siakad/rps', '/siakad/nilai'])->count());
    }

    public function test_baris_lama_disembunyikan_bila_url_dosen_sudah_ada_di_grup_yang_sama(): void
    {
        $dash = $this->menu('#dashboard_siakad');
        $lama = $this->menu('/siakad/rps', $dash, ['dosen']);
        $baru = $this->menu('/siakad/dosen/rps', $dash, ['dosen']);

        $this->seed(SiakadMenuSeeder::class);

        $this->assertSame('/siakad/rps', DB::table('core_menus')->find($lama)->url);
        $this->assertFalse((bool) DB::table('core_menus')->find($lama)->is_active);
        $this->assertTrue((bool) DB::table('core_menus')->find($baru)->is_active);
    }

    public function test_mahasiswa_hanya_dipetakan_ke_kelompoknya_dan_panduan(): void
    {
        $this->seed(MenuSeeder::class);

        $roleId = DB::table('core_roles')->where('slug', 'mahasiswa')->value('id');
        $grup = DB::table('core_menu_role as mr')
            ->join('core_menus as m', 'm.id', '=', 'mr.menu_id')
            ->leftJoin('core_menus as p', 'p.id', '=', 'm.parent_id')
            ->where('mr.role_id', $roleId)->where('m.module', 'siakad')
            ->selectRaw('coalesce(p.section, m.section) as kelompok, m.url')->get();

        $this->assertNotEmpty($grup->where('kelompok', 'Mahasiswa'));
        $this->assertSame([], $grup->whereNotIn('kelompok', ['Mahasiswa'])->where('url', '!=', '/siakad/panduan')->pluck('url')->all());
    }

    public function test_grup_sync_pddikti_hanya_untuk_admin_siakad_dan_aman_diulang(): void
    {
        $this->seed(MenuSeeder::class);
        $this->seed(SiakadMenuSeeder::class);
        $sebelum = $this->snapshot();
        $this->seed(SiakadMenuSeeder::class);
        $this->assertSame($sebelum, $this->snapshot());

        $grup = DB::table('core_menus')->where('url', '#sync_pddikti_siakad')->first();
        $this->assertSame(['SYNC PDDIKTI', 'Akademik'], [$grup->name, $grup->section]);
        $peran = DB::table('core_menu_role as mr')->join('core_roles as r', 'r.id', '=', 'mr.role_id')->where('mr.menu_id', $grup->id)->pluck('r.slug')->all();
        $this->assertContains('admin_siakad', $peran);
        $this->assertSame([], array_values(array_intersect($peran, ['dosen', 'mahasiswa'])));
        $urls = DB::table('core_menus')->where('parent_id', $grup->id)->pluck('url');
        $this->assertContains('/siakad/feeder-sync', $urls);
        $this->assertContains('/siakad/feeder-sync/penugasan', $urls);
        $this->assertContains('/siakad/feeder-sync/kelas', $urls);
        $this->assertContains('/siakad/feeder-sync/peserta', $urls);
        $urutan = DB::table('core_menus')->where('parent_id', $grup->id)->pluck('order_index')->all();
        $this->assertSame(array_unique($urutan), $urutan);
    }
}
