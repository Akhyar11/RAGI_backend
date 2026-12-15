<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\IAM\SikeuPengajuanPegawaiDosenSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SikeuPengajuanVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_only_lists_and_opens_own_operational_requests(): void
    {
        $employee = $this->userWithPermissions([
            'sikeu.pengajuan.read',
            'sikeu.pengajuan.approve',
            'sikeu.dashboard.read',
        ]);
        $otherEmployee = User::factory()->create();
        $ownId = $this->createRequest($employee);
        $otherId = $this->createRequest($otherEmployee);

        $this->actingAs($employee, 'api')
            ->getJson('/api/v1/sikeu/pengajuan-operasional?tab=operasional')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownId);

        $this->actingAs($employee, 'api')
            ->getJson("/api/v1/sikeu/pengajuan-operasional/{$ownId}")
            ->assertOk()
            ->assertJsonPath('data.id', $ownId);

        $this->actingAs($employee, 'api')
            ->getJson("/api/v1/sikeu/pengajuan-operasional/{$otherId}")
            ->assertNotFound();
    }

    public function test_only_finance_dashboard_permission_can_read_financial_dashboard(): void
    {
        $employee = $this->userWithPermissions(['sikeu.dashboard.read']);

        $this->actingAs($employee, 'api')
            ->getJson('/api/v1/sikeu/dashboard-summary')
            ->assertForbidden();

        $financeUser = $this->userWithPermissions(['sikeu.dashboard.finance.read']);

        $dashboard = $this->actingAs($financeUser, 'api')
            ->getJson('/api/v1/sikeu/dashboard-summary');
        $dashboard->assertOk();
    }

    public function test_finance_permission_can_view_all_operational_requests(): void
    {
        $financeUser = $this->userWithPermissions([
            'sikeu.pengajuan.read',
            'sikeu.pengajuan.finance.read',
        ]);
        $firstOwner = User::factory()->create();
        $secondOwner = User::factory()->create();
        $firstId = $this->createRequest($firstOwner);
        $secondId = $this->createRequest($secondOwner);

        $response = $this->actingAs($financeUser, 'api')
            ->getJson('/api/v1/sikeu/pengajuan-operasional?tab=operasional')
            ->assertOk();
        $response
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nominal_diajukan', '10000.00');
        $response->assertJsonFragment(['id' => $firstId])
            ->assertJsonFragment(['id' => $secondId]);
    }

    public function test_admin_lppm_gets_owner_scoped_operational_request_access_only(): void
    {
        $roles = collect(['dosen', 'tendik', 'admin_lppm'])->mapWithKeys(
            fn (string $slug) => [$slug => Role::create(['name' => $slug, 'slug' => $slug])]
        );
        Menu::create([
            'name' => 'Pengajuan Operasional',
            'url' => '/sikeu/pengajuan',
            'module' => 'sikeu',
        ]);

        app(SikeuPengajuanPegawaiDosenSeeder::class)->run();

        $adminLppm = $roles['admin_lppm']->fresh();
        $this->assertTrue($adminLppm->permissions()->where('slug', 'sikeu.pengajuan.read')->exists());
        $this->assertTrue($adminLppm->permissions()->where('slug', 'sikeu.pengajuan.create')->exists());
        $this->assertFalse($adminLppm->permissions()->where('slug', 'sikeu.pengajuan.finance.read')->exists());
        $this->assertTrue($adminLppm->menus()->where('url', '/sikeu/pengajuan')->exists());

        $mahasiswa = Role::create(['name' => 'Mahasiswa', 'slug' => 'mahasiswa']);
        $user = User::factory()->create();
        $user->roles()->attach([$adminLppm->id, $mahasiswa->id]);
        $ownId = $this->createRequest($user);
        $this->createRequest(User::factory()->create());

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/sikeu/pengajuan-operasional?tab=operasional')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownId);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/sikeu/dashboard-summary')
            ->assertForbidden();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::create([
            'name' => 'Test '.uniqid(),
            'slug' => 'test_'.uniqid(),
        ]);
        $permissionIds = [];
        foreach ($permissions as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => 'sikeu', 'action' => 'read']
            );
            $permissionIds[] = $permission->id;
        }
        $role->permissions()->sync($permissionIds);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);
        foreach (['/sikeu/pengajuan-operasional', '/sikeu/dashboard-summary'] as $url) {
            $menu = Menu::create([
                'name' => 'SIKEU '.uniqid(),
                'url' => $url,
                'module' => 'sikeu',
            ]);
            $role->menus()->attach($menu->id);
        }

        return $user;
    }

    private function createRequest(User $owner): int
    {
        return DB::table('sikeu_pengajuan_pencairan_kas')->insertGetId([
            'nomor_pengajuan' => 'TEST-'.uniqid(),
            'unit_kas_id' => null,
            'pemohon_id' => $owner->id,
            'judul_pengajuan' => 'Test operasional',
            'deskripsi' => 'Pengajuan test untuk uji akses',
            'nominal_diajukan' => 10000,
            'nominal_disetujui' => 0,
            'jenis_pengajuan' => 'operasional',
            'status' => 'pending_keuangan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
