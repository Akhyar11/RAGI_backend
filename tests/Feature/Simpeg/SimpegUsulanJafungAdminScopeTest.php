<?php

namespace Tests\Feature\Simpeg;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\JabatanFungsionalAkademik;
use App\Models\Simpeg\MasterGolonganPangkat;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UnitKerja;
use App\Models\Simpeg\UsulanJafung;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegUsulanJafungAdminScopeTest extends TestCase
{
    use RefreshDatabase;

    protected UnitKerja $unitKerja;
    protected JabatanFungsionalAkademik $jafungLektor;
    protected JabatanFungsionalAkademik $jafungAsistenAhli;
    protected Pegawai $adminPegawai;
    protected Pegawai $targetDosen;
    protected User $userAdminSimpeg;
    protected User $userCustomAdminPerm;
    protected Pegawai $customAdminPegawai;
    protected User $userRegularDosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->unitKerja = UnitKerja::create([
            'kode' => 'FT',
            'nama' => 'Fakultas Teknik',
            'tipe' => 'fakultas',
            'is_active' => true,
        ]);

        $gp = MasterGolonganPangkat::firstOrCreate(
            ['kode' => 'lektor'],
            ['nama' => 'Lektor / III-c', 'urutan' => 1, 'is_active' => true]
        );

        $this->jafungAsistenAhli = JabatanFungsionalAkademik::create([
            'nama' => 'Asisten Ahli',
            'angka_kredit_min' => 150,
            'angka_kredit_max' => 150,
            'golongan' => 'III/b',
            'golongan_pangkat_id' => $gp->id,
            'urutan' => 1,
        ]);

        $this->jafungLektor = JabatanFungsionalAkademik::create([
            'nama' => 'Lektor',
            'angka_kredit_min' => 200,
            'angka_kredit_max' => 300,
            'golongan' => 'III/c',
            'golongan_pangkat_id' => $gp->id,
            'urutan' => 2,
        ]);

        $permRead = Permission::firstOrCreate(
            ['slug' => 'simpeg.usulan_jafung.read'],
            ['name' => 'Lihat JAD', 'module' => 'simpeg', 'action' => 'read']
        );
        $permCreate = Permission::firstOrCreate(
            ['slug' => 'simpeg.usulan_jafung.create'],
            ['name' => 'Tambah JAD', 'module' => 'simpeg', 'action' => 'create']
        );
        $permUpdate = Permission::firstOrCreate(
            ['slug' => 'simpeg.usulan_jafung.update'],
            ['name' => 'Ubah JAD', 'module' => 'simpeg', 'action' => 'update']
        );
        $permDelete = Permission::firstOrCreate(
            ['slug' => 'simpeg.usulan_jafung.delete'],
            ['name' => 'Hapus JAD', 'module' => 'simpeg', 'action' => 'delete']
        );

        $roleAdminSimpeg = Role::firstOrCreate(['slug' => 'admin_simpeg'], ['name' => 'Admin SIMPEG', 'is_active' => true]);
        $roleAdminSimpeg->permissions()->syncWithoutDetaching([$permRead->id, $permCreate->id, $permUpdate->id, $permDelete->id]);

        $roleCustomManager = Role::firstOrCreate(['slug' => 'staf_jad_khusus'], ['name' => 'Staf JAD Khusus', 'is_active' => true]);
        $roleCustomManager->permissions()->syncWithoutDetaching([$permRead->id, $permCreate->id, $permUpdate->id]);

        $roleDosen = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen', 'is_active' => true]);
        $roleDosen->permissions()->syncWithoutDetaching([$permRead->id, $permCreate->id]);

        $this->userAdminSimpeg = User::factory()->create([
            'username' => 'pegawai.admin.simpeg',
            'email' => 'pegawai.admin.simpeg@campus.ac.id',
        ]);
        $this->userAdminSimpeg->roles()->attach([$roleAdminSimpeg->id, $roleDosen->id]);

        $this->adminPegawai = Pegawai::create([
            'user_id' => $this->userAdminSimpeg->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nip' => '198801012015011001',
            'nama_lengkap' => 'PEGAWAI ADMIN SIMPEG',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->userCustomAdminPerm = User::factory()->create([
            'username' => 'pegawai.custom.jad',
            'email' => 'pegawai.custom.jad@campus.ac.id',
        ]);
        $this->userCustomAdminPerm->roles()->attach([$roleCustomManager->id, $roleDosen->id]);

        $this->customAdminPegawai = Pegawai::create([
            'user_id' => $this->userCustomAdminPerm->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nip' => '198901012016011002',
            'nama_lengkap' => 'PEGAWAI CUSTOM ADMIN JAD',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->userRegularDosen = User::factory()->create([
            'username' => 'dosen.biasa',
            'email' => 'dosen.biasa@campus.ac.id',
        ]);
        $this->userRegularDosen->roles()->attach([$roleDosen->id]);

        $this->targetDosen = Pegawai::create([
            'user_id' => $this->userRegularDosen->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nip' => '199102022019021003',
            'nama_lengkap' => 'DOSEN TUJUAN JAD',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);
    }

    public function test_pegawai_with_admin_simpeg_role_can_store_jad_for_another_dosen(): void
    {
        $response = $this->actingAs($this->userAdminSimpeg, 'api')
            ->postJson('/api/simpeg/usulan-jafung', [
                'pegawai_id' => $this->targetDosen->id,
                'jafung_tujuan_id' => $this->jafungLektor->id,
                'nomor_sk' => 'SK-JAD-001/2026',
                'tanggal_mulai_berlaku' => '2026-09-01',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pegawai_id', $this->targetDosen->id);

        $this->assertDatabaseHas('simpeg_usulan_jafung', [
            'pegawai_id' => $this->targetDosen->id,
            'jafung_tujuan_id' => $this->jafungLektor->id,
            'nomor_sk' => 'SK-JAD-001/2026',
        ]);

        $this->assertDatabaseMissing('simpeg_usulan_jafung', [
            'pegawai_id' => $this->adminPegawai->id,
            'nomor_sk' => 'SK-JAD-001/2026',
        ]);

        $this->assertSame($this->jafungLektor->id, $this->targetDosen->fresh()->jabatan_fungsional_id);
        $this->assertNull($this->adminPegawai->fresh()->jabatan_fungsional_id);

        $listRes = $this->actingAs($this->userAdminSimpeg, 'api')
            ->getJson("/api/simpeg/usulan-jafung?pegawai_id={$this->targetDosen->id}");
        $listRes->assertStatus(200);
        $this->assertCount(1, $listRes->json('data'));
        $this->assertSame($this->targetDosen->id, $listRes->json('data.0.pegawai_id'));
    }

    public function test_pegawai_with_jad_update_permission_can_store_and_update_jad_for_another_dosen(): void
    {
        $storeRes = $this->actingAs($this->userCustomAdminPerm, 'api')
            ->postJson('/api/simpeg/usulan-jafung', [
                'pegawai_id' => $this->targetDosen->id,
                'jafung_tujuan_id' => $this->jafungAsistenAhli->id,
                'nomor_sk' => 'SK-JAD-002/2026',
                'tanggal_mulai_berlaku' => '2026-08-01',
            ]);

        $storeRes->assertStatus(201)
            ->assertJsonPath('data.pegawai_id', $this->targetDosen->id);

        $usulanId = $storeRes->json('data.id');

        $updateRes = $this->actingAs($this->userCustomAdminPerm, 'api')
            ->putJson("/api/simpeg/usulan-jafung/{$usulanId}", [
                'pegawai_id' => $this->targetDosen->id,
                'jafung_tujuan_id' => $this->jafungAsistenAhli->id,
                'nomor_sk' => 'SK-JAD-002-REV/2026',
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.pegawai_id', $this->targetDosen->id)
            ->assertJsonPath('data.nomor_sk', 'SK-JAD-002-REV/2026');
    }

    public function test_regular_dosen_cannot_store_jad_for_another_pegawai(): void
    {
        $response = $this->actingAs($this->userRegularDosen, 'api')
            ->postJson('/api/simpeg/usulan-jafung', [
                'pegawai_id' => $this->adminPegawai->id,
                'jafung_tujuan_id' => $this->jafungAsistenAhli->id,
                'nomor_sk' => 'SK-SELF-001/2026',
                'tanggal_mulai_berlaku' => '2026-10-01',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.pegawai_id', $this->targetDosen->id);

        $this->assertSame(1, UsulanJafung::where('pegawai_id', $this->targetDosen->id)->count());
        $this->assertSame(0, UsulanJafung::where('pegawai_id', $this->adminPegawai->id)->count());
    }

    public function test_active_jad_always_follows_latest_tanggal_mulai_berlaku_not_upload_order(): void
    {
        // 1. Upload JAD Lektor (TMT 2025-05-01) terlebih dahulu -> aktif: Lektor
        $lektorRes = $this->actingAs($this->userAdminSimpeg, 'api')
            ->postJson('/api/simpeg/usulan-jafung', [
                'pegawai_id' => $this->targetDosen->id,
                'jafung_tujuan_id' => $this->jafungLektor->id,
                'nomor_sk' => 'SK-LEKTOR-2025',
                'tanggal_mulai_berlaku' => '2025-05-01',
            ]);
        $lektorRes->assertStatus(201);

        $this->assertSame($this->jafungLektor->id, $this->targetDosen->fresh()->jabatan_fungsional_id);

        // 2. Upload SK lama Asisten Ahli (TMT 2021-02-01) belakangan -> JAD aktif tetap Lektor (TMT terbaru)
        $asistenRes = $this->actingAs($this->userAdminSimpeg, 'api')
            ->postJson('/api/simpeg/usulan-jafung', [
                'pegawai_id' => $this->targetDosen->id,
                'jafung_tujuan_id' => $this->jafungAsistenAhli->id,
                'nomor_sk' => 'SK-AA-2021',
                'tanggal_mulai_berlaku' => '2021-02-01',
            ]);
        $asistenRes->assertStatus(201);
        $asistenUsulanId = $asistenRes->json('data.id');

        $this->assertSame($this->jafungLektor->id, $this->targetDosen->fresh()->jabatan_fungsional_id);
        $this->assertDatabaseHas('simpeg_riwayat_jabatan', [
            'pegawai_id' => $this->targetDosen->id,
            'jabatan_fungsional_id' => $this->jafungLektor->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('simpeg_riwayat_jabatan', [
            'pegawai_id' => $this->targetDosen->id,
            'jabatan_fungsional_id' => $this->jafungAsistenAhli->id,
            'is_active' => false,
        ]);

        // 3. Perbarui TMT SK kedua menjadi lebih baru (2026-06-01) -> JAD aktif pindah mengikuti TMT terbaru
        $this->actingAs($this->userAdminSimpeg, 'api')
            ->putJson("/api/simpeg/usulan-jafung/{$asistenUsulanId}", [
                'tanggal_mulai_berlaku' => '2026-06-01',
            ])
            ->assertStatus(200);

        $this->assertSame($this->jafungAsistenAhli->id, $this->targetDosen->fresh()->jabatan_fungsional_id);

        // 4. Hapus SK TMT 2026-06-01 -> JAD aktif kembali ke Lektor (2025-05-01)
        $this->actingAs($this->userAdminSimpeg, 'api')
            ->deleteJson("/api/simpeg/usulan-jafung/{$asistenUsulanId}")
            ->assertStatus(200);

        $this->assertSame($this->jafungLektor->id, $this->targetDosen->fresh()->jabatan_fungsional_id);
        $this->assertDatabaseHas('simpeg_riwayat_jabatan', [
            'pegawai_id' => $this->targetDosen->id,
            'jabatan_fungsional_id' => $this->jafungLektor->id,
            'is_active' => true,
        ]);
    }
}
