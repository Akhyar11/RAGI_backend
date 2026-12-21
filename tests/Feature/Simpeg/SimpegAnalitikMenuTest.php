<?php

namespace Tests\Feature\Simpeg;

use App\Models\Menu;
use Database\Seeders\IAM\MenuSeeder;
use Database\Seeders\IAM\ModuleSeeder;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Database\Seeders\Simpeg\SimpegAnalitikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SimpegAnalitikMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(ModuleSeeder::class);
    }

    public function test_menu_seeder_includes_analitik_pegawai_for_sdm_and_admin_roles(): void
    {
        $this->seed(MenuSeeder::class);

        $parent = Menu::where('module', 'simpeg')
            ->where('url', '#kepegawaian_simpeg')
            ->firstOrFail();

        $analitik = Menu::where('module', 'simpeg')
            ->where('url', '/simpeg/analitik')
            ->first();

        $this->assertNotNull($analitik);
        $this->assertSame($parent->id, $analitik->parent_id);
        $this->assertSame('Analitik Pegawai', $analitik->name);
        $this->assertTrue((bool) $analitik->is_active);
        $this->assertSame('simpeg.pegawai.read', $analitik->permission?->slug);

        $attachedRoles = $analitik->roles()->pluck('slug')->all();
        foreach (['superadmin', 'admin', 'admin_simpeg', 'operator_sdm'] as $expectedRole) {
            $this->assertContains($expectedRole, $attachedRoles);
        }
        $this->assertNotContains('dosen', $attachedRoles);
        $this->assertNotContains('tendik', $attachedRoles);
    }

    public function test_migration_and_seeder_restore_analitik_menu_idempotently(): void
    {
        $this->seed(MenuSeeder::class);

        // Simulasikan instalasi berjalan yang kehilangan menu Analitik Pegawai
        Menu::where('module', 'simpeg')
            ->where('url', '/simpeg/analitik')
            ->delete();

        $migration = require database_path('migrations/2026_12_21_100000_restore_simpeg_analitik_menu_and_roles.php');
        $migration->up();
        $migration->up();

        $analitik = Menu::where('module', 'simpeg')
            ->where('url', '/simpeg/analitik')
            ->firstOrFail();

        $this->assertCount(1, Menu::where('module', 'simpeg')->where('url', '/simpeg/analitik')->get());
        $this->assertEqualsCanonicalizing(
            ['superadmin', 'admin', 'admin_simpeg', 'operator_sdm'],
            $analitik->roles()->pluck('slug')->all()
        );

        // Simulasikan pemanggilan SimpegAnalitikSeeder ulang
        DB::table('core_menu_role')->where('menu_id', $analitik->id)->delete();
        $this->seed(SimpegAnalitikSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['superadmin', 'admin', 'admin_simpeg', 'operator_sdm'],
            $analitik->fresh()->roles()->pluck('slug')->all()
        );
    }
}
