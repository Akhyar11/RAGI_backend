<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SiakadGenerateNimMassalTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/siakad/mahasiswa/generate-missing-nims';

    private ProgramStudi $prodi;
    private ProgramStudi $tanpaPrefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $role = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Administrator', 'is_active' => true]);
        $permission = Permission::firstOrCreate(
            ['slug' => 'siakad.mahasiswa.manage'],
            ['name' => 'Kelola Data Mahasiswa & NIM', 'module' => 'siakad', 'action' => 'update']
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $admin = User::factory()->create();
        $admin->roles()->sync([$role->id]);
        Passport::actingAs($admin);

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'TRO', 'nama' => 'Teknologi Rekayasa Otomotif', 'jenjang' => 'D4', 'prefix_nim' => 'A']);
        $this->tanpaPrefix = ProgramStudi::create(['kode_prodi' => 'HTL', 'nama' => 'Perhotelan', 'jenjang' => 'D3']);
    }

    private function mahasiswa(string $nama, string $nim, ?ProgramStudi $prodi = null, int $angkatan = 2027): Mahasiswa
    {
        return Mahasiswa::create([
            'program_studi_id' => ($prodi ?? $this->prodi)->id,
            'nim' => $nim,
            'nama_lengkap' => $nama,
            'angkatan' => $angkatan,
        ]);
    }

    public function test_pratinjau_tidak_menyimpan_dan_nim_lama_dipertahankan_secara_bawaan(): void
    {
        $lama = $this->mahasiswa('Azis', '27030001');

        $this->postJson(self::URL, ['preview' => true])->assertOk()
            ->assertJsonPath('data.items.0.status', 'dipertahankan')
            ->assertJsonPath('data.bisa_diproses', false);
        $this->postJson(self::URL, ['preview' => true, 'ganti_nim_lama' => true])->assertOk()
            ->assertJsonPath('data.items.0.nim_baru', 'A27001');

        $this->assertSame('27030001', $lama->fresh()->nim);
    }

    public function test_ganti_nim_ikut_memperbarui_username_dan_melanjutkan_urutan(): void
    {
        $this->mahasiswa('Sudah Benar', 'A27001');
        $user = User::factory()->create(['username' => '27030001']);
        $lama = $this->mahasiswa('Azis', '27030001');
        $lama->update(['user_id' => $user->id]);

        $this->postJson(self::URL, ['ids' => [$lama->id], 'ganti_nim_lama' => true])->assertOk()
            ->assertJsonPath('data.generated_count', 1);

        $this->assertSame('A27002', $lama->fresh()->nim);
        $this->assertSame('A27002', $user->fresh()->username);
    }

    public function test_centang_diprioritaskan_daripada_filter(): void
    {
        $dicentang = $this->mahasiswa('Citra', '111');
        $lain = $this->mahasiswa('Budi', '222');

        $this->postJson(self::URL, ['ids' => [$dicentang->id], 'search' => 'Budi', 'ganti_nim_lama' => true])->assertOk();

        $this->assertSame('A27001', $dicentang->fresh()->nim);
        $this->assertSame('222', $lain->fresh()->nim);
    }

    public function test_tanpa_centang_memakai_filter(): void
    {
        $cocok = $this->mahasiswa('Budi', '222');
        $lain = $this->mahasiswa('Citra', '111');

        $this->postJson(self::URL, ['search' => 'Budi', 'ganti_nim_lama' => true])->assertOk();

        $this->assertSame('A27001', $cocok->fresh()->nim);
        $this->assertSame('111', $lain->fresh()->nim);
    }

    public function test_prodi_tanpa_prefix_menggagalkan_seluruh_generate(): void
    {
        $bisa = $this->mahasiswa('Budi', '111');
        $this->mahasiswa('Dewi', '222', $this->tanpaPrefix);

        $this->postJson(self::URL, ['ganti_nim_lama' => true])->assertStatus(400)
            ->assertJsonPath('errors.prodi_tanpa_prefix.0', 'Perhotelan');

        $this->assertSame('111', $bisa->fresh()->nim);
    }

    public function test_tanpa_izin_tidak_dapat_mengubah_nim(): void
    {
        $mhs = $this->mahasiswa('Budi', '111');
        Passport::actingAs(User::factory()->create());

        $this->postJson(self::URL, ['ganti_nim_lama' => true])->assertForbidden();
        $this->postJson('/api/v1/siakad/mahasiswa/generate-nim', [
            'id' => $mhs->id, 'program_studi_id' => $this->prodi->id, 'angkatan' => 2027,
            'nama_lengkap' => 'Budi', 'jenis_kelamin' => 'L', 'custom_nim' => 'X1',
        ])->assertForbidden();

        $this->assertSame('111', $mhs->fresh()->nim);
    }

    public function test_centang_tidak_melampaui_cakupan_bimbingan_dosen(): void
    {
        $role = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen', 'is_active' => true]);
        $role->permissions()->syncWithoutDetaching([Permission::where('slug', 'siakad.mahasiswa.manage')->value('id')]);
        $dosen = User::factory()->create();
        $dosen->roles()->sync([$role->id]);
        $lain = $this->mahasiswa('Bukan Bimbingan', '111');
        Passport::actingAs($dosen);

        $this->postJson(self::URL, ['ids' => [$lain->id], 'ganti_nim_lama' => true])->assertOk()
            ->assertJsonPath('data.total', 0);

        $this->assertSame('111', $lain->fresh()->nim);
    }

    public function test_dosen_tidak_dapat_membuka_detail_mahasiswa_di_luar_bimbingan(): void
    {
        $role = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen', 'is_active' => true]);
        $read = Permission::firstOrCreate(['slug' => 'siakad.mahasiswa.read'], ['name' => 'Lihat Mahasiswa Bimbingan', 'module' => 'siakad', 'action' => 'read']);
        $role->permissions()->syncWithoutDetaching([$read->id]);
        $dosen = User::factory()->create();
        $dosen->roles()->sync([$role->id]);
        $lain = $this->mahasiswa('Bukan Bimbingan', '111');

        $this->getJson("/api/v1/siakad/mahasiswa/{$lain->id}")->assertOk();
        Passport::actingAs($dosen);
        $this->getJson("/api/v1/siakad/mahasiswa/{$lain->id}")->assertNotFound();
    }

    public function test_detail_mahasiswa_hanya_untuk_staf_berizin_atau_pemilik(): void
    {
        $pemilik = User::factory()->create();
        $mhs = $this->mahasiswa('Azis', '111');
        $mhs->update(['user_id' => $pemilik->id]);

        Passport::actingAs($pemilik);
        $this->getJson("/api/v1/siakad/mahasiswa/{$mhs->id}")->assertOk();
        Passport::actingAs(User::factory()->create());
        $this->getJson("/api/v1/siakad/mahasiswa/{$mhs->id}")->assertForbidden();
    }
}
