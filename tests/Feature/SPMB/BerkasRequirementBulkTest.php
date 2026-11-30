<?php

namespace Tests\Feature\SPMB;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Spmb\BerkasRequirement;
use App\Models\Spmb\JalurMasuk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BerkasRequirementBulkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private JalurMasuk $jalurA;

    private JalurMasuk $jalurB;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate');
        $this->setUpPassport();

        $role = Role::firstOrCreate(['slug' => 'admin_spmb'], ['name' => 'Admin SPMB', 'is_active' => true]);
        $permission = Permission::firstOrCreate(
            ['slug' => 'spmb.manage'],
            ['name' => 'Kelola Admin SPMB', 'module' => 'spmb', 'action' => 'update'],
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $this->admin = User::create([
            'username' => 'admin_berkas', 'email' => 'admin_berkas@test.com',
            'password' => bcrypt('password'), 'is_active' => true, 'is_verified' => true,
        ]);
        $this->admin->roles()->syncWithoutDetaching([$role->id]);

        $this->jalurA = JalurMasuk::create(['kode' => 'JA', 'nama' => 'Jalur A', 'is_active' => true]);
        $this->jalurB = JalurMasuk::create(['kode' => 'JB', 'nama' => 'Jalur B', 'is_active' => true]);
    }

    private function kirim(array $data)
    {
        return $this->actingAs($this->admin, 'api')->postJson('/api/spmb/master/berkas-requirement', $data);
    }

    public function test_creates_one_row_per_jalur_and_label_with_sequential_order(): void
    {
        $this->kirim([
            'jalur_masuk_ids' => [$this->jalurA->id, $this->jalurB->id],
            'items' => [
                ['label' => 'Ijazah SMA', 'wajib' => true],
                ['label' => 'Rapor Semester 1', 'wajib' => false],
            ],
            'is_active' => true,
        ])->assertStatus(201)
            ->assertJsonPath('data.ringkasan', ['total' => 4, 'dibuat' => 4, 'dilewati' => 0]);

        $this->assertDatabaseCount('spmb_berkas_requirement', 4);
        $rapor = BerkasRequirement::where('jalur_masuk_id', $this->jalurB->id)->where('jenis_dokumen', 'rapor-semester-1')->first();
        $this->assertFalse($rapor->wajib);
        $this->assertSame(2, $rapor->urutan);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'berkas_requirement_dibuat_massal']);
    }

    public function test_skips_existing_trashed_and_duplicate_input(): void
    {
        BerkasRequirement::create(['jalur_masuk_id' => $this->jalurA->id, 'jenis_dokumen' => 'ktp', 'label' => 'KTP', 'wajib' => true, 'urutan' => 1, 'is_active' => true]);
        $t = BerkasRequirement::create(['jalur_masuk_id' => $this->jalurA->id, 'jenis_dokumen' => 'kk-lengkap', 'label' => 'KK Lengkap', 'wajib' => true, 'urutan' => 2, 'is_active' => true]);
        $t->delete();

        $res = $this->kirim([
            'jalur_masuk_ids' => [$this->jalurA->id],
            'items' => [
                ['label' => 'KTP', 'wajib' => true],
                ['label' => 'KK Lengkap', 'wajib' => true],
                ['label' => 'Paspor', 'wajib' => true],
                ['label' => 'paspor', 'wajib' => true],
            ],
            'is_active' => true,
        ])->assertStatus(201)
            ->assertJsonPath('data.ringkasan', ['total' => 4, 'dibuat' => 1, 'dilewati' => 3]);

        $this->assertEqualsCanonicalizing(['sudah_ada', 'terhapus', 'duplikat_input'], collect($res->json('data.dilewati'))->pluck('alasan')->all());
        $this->assertSame(2, BerkasRequirement::where('jalur_masuk_id', $this->jalurA->id)->where('jenis_dokumen', 'paspor')->first()->urutan);
    }

    public function test_returns_422_when_everything_is_skipped(): void
    {
        BerkasRequirement::create(['jalur_masuk_id' => $this->jalurA->id, 'jenis_dokumen' => 'ktp', 'label' => 'KTP', 'wajib' => true, 'urutan' => 1, 'is_active' => true]);

        $this->kirim([
            'jalur_masuk_ids' => [$this->jalurA->id],
            'items' => [['label' => 'KTP', 'wajib' => true]],
            'is_active' => true,
        ])->assertStatus(422);
    }

    public function test_single_mode_still_works(): void
    {
        $this->kirim([
            'jalur_masuk_id' => $this->jalurA->id, 'label' => 'Akta Lahir', 'wajib' => true, 'is_active' => true,
        ])->assertStatus(201)->assertJsonPath('data.jenis_dokumen', 'akta-lahir');
    }

    public function test_forbids_users_without_spmb_manage(): void
    {
        $user = User::create([
            'username' => 'calon_x', 'email' => 'calon_x@test.com',
            'password' => bcrypt('password'), 'is_active' => true, 'is_verified' => true,
        ]);

        $this->actingAs($user, 'api')->postJson('/api/spmb/master/berkas-requirement', [
            'jalur_masuk_ids' => [$this->jalurA->id],
            'items' => [['label' => 'KTP Asli', 'wajib' => true]],
            'is_active' => true,
        ])->assertStatus(403);

        $this->assertDatabaseCount('spmb_berkas_requirement', 0);
    }

    public function test_validates_multi_payload(): void
    {
        $this->kirim(['jalur_masuk_ids' => [], 'items' => [], 'is_active' => true])->assertStatus(422);
    }
}
