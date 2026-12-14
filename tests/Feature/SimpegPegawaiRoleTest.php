<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegPegawaiRoleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected UnitKerja $unitKerja;
    protected Role $roleDosen;
    protected Role $roleKaprodi;
    protected Role $roleTendik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->admin = User::factory()->create([
            'id' => 1,
            'username' => 'superadmin',
            'email' => 'admin@campus.ac.id',
        ]);

        $this->unitKerja = UnitKerja::create([
            'nama' => 'Fakultas Teknik',
            'kode' => 'FT',
            'tipe' => 'fakultas',
            'is_active' => true,
        ]);

        $this->roleDosen = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen Pengajar', 'is_active' => true]);
        $this->roleKaprodi = Role::firstOrCreate(['slug' => 'kaprodi'], ['name' => 'Ketua Program Studi', 'is_active' => true]);
        $this->roleTendik = Role::firstOrCreate(['slug' => 'tendik'], ['name' => 'Tenaga Kependidikan', 'is_active' => true]);
    }

    public function test_can_get_available_roles()
    {
        $response = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/pegawai/roles');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertNotEmpty($response->json('data'));
    }

    public function test_can_create_pegawai_with_multiple_roles()
    {
        $payload = [
            'nama_lengkap' => 'Dr. Bambang Sutrisno, M.T.',
            'nip' => '198501012010121001',
            'nik' => '3271010101850001',
            'email' => 'bambang.sutrisno@campus.ac.id',
            'unit_kerja_id' => $this->unitKerja->id,
            'role_ids' => [$this->roleDosen->id, $this->roleKaprodi->id],
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_kelamin' => 'L',
        ];

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $pegawai = Pegawai::where('nip', '198501012010121001')->first();
        $this->assertNotNull($pegawai);
        $this->assertCount(2, $pegawai->roles);
        $this->assertTrue($pegawai->roles->contains($this->roleDosen));
        $this->assertTrue($pegawai->roles->contains($this->roleKaprodi));

        // SSO User sync check
        $user = User::where('username', '198501012010121001')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->roles->contains($this->roleDosen));
        $this->assertTrue($user->roles->contains($this->roleKaprodi));
    }

    public function test_can_update_pegawai_roles_and_sync()
    {
        $pegawai = Pegawai::create([
            'nama_lengkap' => 'Siti Nurhaliza, S.E.',
            'nip' => '199202022019022002',
            'jenis_kelamin' => 'P',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_pegawai' => 'dosen',
        ]);
        $pegawai->roles()->attach([$this->roleDosen->id]);

        $updatePayload = [
            'nama_lengkap' => 'Siti Nurhaliza, S.E., M.M.',
            'role_ids' => [$this->roleDosen->id, $this->roleKaprodi->id, $this->roleTendik->id],
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_kelamin' => 'P',
        ];

        $response = $this->actingAs($this->admin, 'api')
            ->putJson("/api/simpeg/pegawai/{$pegawai->id}", $updatePayload);

        $response->assertStatus(200);

        $pegawai->refresh();
        $this->assertCount(3, $pegawai->roles);
        $this->assertTrue($pegawai->roles->contains($this->roleTendik));
    }

    public function test_can_filter_pegawai_by_role_id()
    {
        $pegawai1 = Pegawai::create([
            'nama_lengkap' => 'Dosen Satu',
            'nip' => '1111111111',
            'jenis_kelamin' => 'L',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_pegawai' => 'dosen',
        ]);
        $pegawai1->roles()->attach([$this->roleDosen->id]);

        $pegawai2 = Pegawai::create([
            'nama_lengkap' => 'Tendik Satu',
            'nip' => '2222222222',
            'jenis_kelamin' => 'P',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_pegawai' => 'tendik',
        ]);
        $pegawai2->roles()->attach([$this->roleTendik->id]);

        $response = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/pegawai?role_id={$this->roleDosen->id}");

        $response->assertStatus(200);
        $items = $response->json('data.data');
        $this->assertCount(1, $items);
        $this->assertEquals('Dosen Satu', $items[0]['nama_lengkap']);
    }

    public function test_creating_pegawai_with_dosen_status_automatically_syncs_to_siakad_dosen()
    {
        $payload = [
            'nama_lengkap' => 'Prof. Dr. Hendra Gunawan, M.Sc.',
            'nip' => '197508102000031001',
            'nik' => '3271011008750001',
            'nidn' => '0410087501',
            'jenis_kelamin' => 'L',
            'role_ids' => [$this->roleDosen->id],
            'unit_kerja_id' => $this->unitKerja->id,
            'status' => 'aktif',
        ];

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai', $payload);

        $response->assertStatus(201);
        $pegawaiId = $response->json('data.id');

        // Pastikan otomatis tercatat di tabel siakad_dosen
        $this->assertDatabaseHas('siakad_dosen', [
            'pegawai_id' => $pegawaiId,
            'nidn' => '0410087501',
            'nama_lengkap' => 'Prof. Dr. Hendra Gunawan, M.Sc.',
            'is_active' => true,
        ]);
    }

    public function test_sso_username_priority_scales_nidn_nuptk_nip()
    {
        // 1. Dosen dengan 3 data (NIDN, NUPTK, NIP) -> Username WAJIB NIDN
        $resA = $this->actingAs($this->admin, 'api')->postJson('/api/simpeg/pegawai', [
            'nama_lengkap' => 'Dosen Tiga Identitas',
            'nidn' => '0401019001',
            'nuptk' => '8888777766665555',
            'nip' => '199001012015011001',
            'jenis_kelamin' => 'L',
            'role_ids' => [$this->roleDosen->id],
        ]);
        $resA->assertStatus(201);
        $userA = User::find($resA->json('data.user_id'));
        $this->assertNotNull($userA);
        $this->assertEquals('0401019001', $userA->username); // Prioritas 1: NIDN

        // 2. Dosen dengan NUPTK dan NIP (tanpa NIDN) -> Username WAJIB NUPTK
        $resB = $this->actingAs($this->admin, 'api')->postJson('/api/simpeg/pegawai', [
            'nama_lengkap' => 'Dosen Dua Identitas',
            'nuptk' => '9999888877776666',
            'nip' => '199202022018021002',
            'jenis_kelamin' => 'P',
            'role_ids' => [$this->roleDosen->id],
        ]);
        $resB->assertStatus(201);
        $userB = User::find($resB->json('data.user_id'));
        $this->assertNotNull($userB);
        $this->assertEquals('9999888877776666', $userB->username); // Prioritas 2: NUPTK

        // 3. Pegawai/Dosen hanya dengan NIP -> Username WAJIB NIP
        $resC = $this->actingAs($this->admin, 'api')->postJson('/api/simpeg/pegawai', [
            'nama_lengkap' => 'Pegawai Satu Identitas',
            'nip' => '199505052020011003',
            'jenis_kelamin' => 'L',
            'role_ids' => [$this->roleTendik->id],
        ]);
        $resC->assertStatus(201);
        $userC = User::find($resC->json('data.user_id'));
        $this->assertNotNull($userC);
        $this->assertEquals('199505052020011003', $userC->username); // Prioritas 3: NIP
    }

    public function test_sso_username_preserves_leading_zeroes_from_pddikti_identifiers(): void
    {
        $pegawai = \App\Models\Simpeg\Pegawai::create([
            'nama_lengkap' => 'Dosen Identifier Padded',
            'nidn' => '000401019001',
            'nuptk' => '0008888777766665555',
            'nip' => '00199001012015011001',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $user = app(\App\Services\Simpeg\PegawaiService::class)->ensureSsoUserForPegawai($pegawai);

        $this->assertSame('000401019001', $user->username);

        $pegawaiNuptk = Pegawai::create([
            'nama_lengkap' => 'Dosen NUPTK Padded',
            'nuptk' => '0007777666655554444',
            'nip' => '00199001012015011003',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);
        $userNuptk = app(\App\Services\Simpeg\PegawaiService::class)->ensureSsoUserForPegawai($pegawaiNuptk);
        $this->assertSame('0007777666655554444', $userNuptk->username);

        $pegawaiNip = Pegawai::create([
            'nama_lengkap' => 'Pegawai NIP Padded',
            'nip' => '00199001012015011002',
            'jenis_pegawai' => 'tendik',
            'status' => 'aktif',
        ]);
        $userNip = app(\App\Services\Simpeg\PegawaiService::class)->ensureSsoUserForPegawai($pegawaiNip);
        $this->assertSame('00199001012015011002', $userNip->username);
    }

    public function test_sso_updates_linked_legacy_username_to_exact_pddikti_identifier(): void
    {
        $user = User::factory()->create(['username' => '401019001']);
        $pegawai = \App\Models\Simpeg\Pegawai::create([
            'user_id' => $user->id,
            'nama_lengkap' => 'Dosen Existing SSO',
            'nidn' => '000401019001',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $syncedUser = app(\App\Services\Simpeg\PegawaiService::class)->ensureSsoUserForPegawai($pegawai);

        $this->assertSame($user->id, $syncedUser->id);
        $this->assertSame('000401019001', $syncedUser->fresh()->username);
        $this->assertSame(1, User::where('username', '000401019001')->count());
    }

    public function test_sso_updates_account_linked_only_from_siakad_dosen(): void
    {
        $user = User::factory()->create(['username' => '401019001']);
        $pegawai = Pegawai::create([
            'nama_lengkap' => 'Dosen Link SIAKAD Lama',
            'nidn' => '000401019001',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);
        $dosen = Dosen::create([
            'pegawai_id' => $pegawai->id,
            'user_id' => $user->id,
            'nama_lengkap' => 'Dosen Link SIAKAD Lama',
            'nidn' => '000401019001',
            'is_active' => true,
        ]);

        $syncedUser = app(\App\Services\Simpeg\PegawaiService::class)->ensureSsoUserForPegawai($pegawai);

        $this->assertSame($user->id, $syncedUser->id);
        $this->assertSame('000401019001', $syncedUser->fresh()->username);
        $this->assertSame($user->id, $pegawai->fresh()->user_id);
        $this->assertSame($user->id, $dosen->fresh()->user_id);
        $this->assertSame(1, User::where('username', '000401019001')->count());
    }

    public function test_sso_username_conflict_does_not_add_suffix_to_pddikti_identifier(): void
    {
        $existingUser = User::factory()->create(['username' => '000401019001']);
        Pegawai::create([
            'user_id' => $existingUser->id,
            'nama_lengkap' => 'Pegawai Pemilik Identifier',
            'nidn' => '009900110022',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);
        $userCount = User::count();
        $pegawai = \App\Models\Simpeg\Pegawai::create([
            'nama_lengkap' => 'Dosen Identifier Conflict',
            'nidn' => '000401019001',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        try {
            app(\App\Services\Simpeg\PegawaiService::class)->ensureSsoUserForPegawai($pegawai);
            $this->fail('Username conflict harus menghentikan pembuatan akun SSO.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('username', $exception->errors());
        }

        $this->assertSame($userCount, User::count());
    }

    public function test_non_admin_pegawai_can_self_update_uppercase_name_gelar_and_tanggal_masuk(): void
    {
        $selfUser = User::factory()->create([
            'name' => 'BUDI SANTOSO',
            'username' => '199001012020011001',
            'email' => 'budi.mandiri@campus.ac.id',
        ]);

        $pegawai = Pegawai::create([
            'user_id' => $selfUser->id,
            'nama_lengkap' => 'BUDI SANTOSO',
            'nip' => '199001012020011001',
            'jenis_kelamin' => 'L',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_pegawai' => 'tendik',
            'tanggal_masuk' => '2020-01-15',
        ]);

        $invalidRes = $this->actingAs($selfUser, 'api')
            ->putJson("/api/simpeg/pegawai/{$pegawai->id}", [
                'nama_lengkap' => 'Budi Santoso',
                'gelar_depan' => 'Dr.',
                'gelar_belakang' => 'S.Kom., M.T.',
                'tanggal_masuk' => '2021-03-01',
            ]);

        $invalidRes->assertStatus(422)
            ->assertJsonValidationErrors(['nama_lengkap']);

        $validRes = $this->actingAs($selfUser, 'api')
            ->putJson("/api/simpeg/pegawai/{$pegawai->id}", [
                'nama_lengkap' => 'BUDI SANTOSO PUTRA',
                'gelar_depan' => 'Dr.',
                'gelar_belakang' => 'S.Kom., M.T.',
                'tanggal_masuk' => '2021-03-01',
            ]);

        $validRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $pegawai->refresh();
        $this->assertSame('BUDI SANTOSO PUTRA', $pegawai->nama_lengkap);
        $this->assertSame('Dr.', $pegawai->gelar_depan);
        $this->assertSame('S.Kom., M.T.', $pegawai->gelar_belakang);
        $this->assertSame('2021-03-01', $pegawai->tanggal_masuk?->format('Y-m-d'));
        $this->assertSame('BUDI SANTOSO PUTRA', $selfUser->fresh()->name);
    }

    public function test_can_update_dosen_program_studi_on_pegawai_edit_for_admin_and_self_dosen(): void
    {
        $prodiAwal = \App\Models\Siakad\ProgramStudi::create([
            'kode_prodi' => 'MI',
            'nama' => 'Manajemen Informatika',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);

        $prodiBaru = \App\Models\Siakad\ProgramStudi::create([
            'kode_prodi' => 'TI',
            'nama' => 'Teknik Informatika',
            'jenjang' => 'D4',
            'is_active' => true,
        ]);

        $permPegawaiRead = \App\Models\Permission::firstOrCreate(
            ['slug' => 'simpeg.pegawai.read'],
            ['name' => 'Lihat Pegawai', 'module' => 'simpeg', 'action' => 'read']
        );
        $this->roleDosen->permissions()->syncWithoutDetaching([$permPegawaiRead->id]);

        $dosenUser = User::factory()->create([
            'name' => 'DOSEN UJI PRODI',
            'username' => '0610109001',
            'email' => 'dosen.prodi@campus.ac.id',
        ]);
        $dosenUser->roles()->attach([$this->roleDosen->id]);

        $pegawai = Pegawai::create([
            'user_id' => $dosenUser->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nama_lengkap' => 'DOSEN UJI PRODI',
            'nip' => '199101012020011009',
            'nidn' => '0610109001',
            'jenis_kelamin' => 'L',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'jenis_pegawai' => 'Dosen Pengajar',
        ]);
        $pegawai->roles()->attach([$this->roleDosen->id]);

        Dosen::create([
            'pegawai_id' => $pegawai->id,
            'user_id' => $dosenUser->id,
            'program_studi_id' => $prodiAwal->id,
            'nama_lengkap' => 'DOSEN UJI PRODI',
            'nidn' => '0610109001',
            'is_active' => true,
        ]);

        // 1. Opsi program studi dapat diakses oleh dosen
        $listRes = $this->actingAs($dosenUser, 'api')
            ->getJson('/api/simpeg/pegawai/program-studi?search=Informatika');
        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertCount(2, $listRes->json('data'));

        // 2. Dosen edit mandiri mengubah program studi homebase
        $selfUpdateRes = $this->actingAs($dosenUser, 'api')
            ->putJson("/api/simpeg/pegawai/{$pegawai->id}", [
                'nama_lengkap' => 'DOSEN UJI PRODI',
                'program_studi_id' => $prodiBaru->id,
            ]);
        $selfUpdateRes->assertStatus(200)
            ->assertJsonPath('data.dosen.program_studi_id', $prodiBaru->id)
            ->assertJsonPath('data.dosen.program_studi.id', $prodiBaru->id);

        $this->assertDatabaseHas('siakad_dosen', [
            'pegawai_id' => $pegawai->id,
            'program_studi_id' => $prodiBaru->id,
        ]);

        // 3. Admin dapat mengembalikan/mengubah program studi pegawai dosen
        $adminUpdateRes = $this->actingAs($this->admin, 'api')
            ->putJson("/api/simpeg/pegawai/{$pegawai->id}", [
                'program_studi_id' => $prodiAwal->id,
            ]);
        $adminUpdateRes->assertStatus(200)
            ->assertJsonPath('data.dosen.program_studi_id', $prodiAwal->id);

        $this->assertDatabaseHas('siakad_dosen', [
            'pegawai_id' => $pegawai->id,
            'program_studi_id' => $prodiAwal->id,
        ]);
    }
}
