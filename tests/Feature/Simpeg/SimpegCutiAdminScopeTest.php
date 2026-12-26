<?php

namespace Tests\Feature\Simpeg;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\MasterJenisCuti;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PengajuanCuti;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SimpegCutiAdminScopeTest extends TestCase
{
    use RefreshDatabase;

    protected UnitKerja $unitKerja;
    protected MasterJenisCuti $jenisCuti;
    protected MasterJenisCuti $jenisCutiTetapWajibLampiran;
    protected User $userAdminSimpeg;
    protected Pegawai $adminPegawai;
    protected User $userTendik;
    protected Pegawai $tendikPegawai;
    protected User $userDosen;
    protected Pegawai $dosenPegawai;
    protected User $userPimpinan;
    protected User $userMahasiswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->unitKerja = UnitKerja::create([
            'kode' => 'SDM',
            'nama' => 'Biro SDM',
            'tipe' => 'unit',
            'is_active' => true,
        ]);

        $this->jenisCuti = MasterJenisCuti::create([
            'nama' => 'Cuti Tahunan',
            'kode' => 'CUTI_TAHUNAN',
            'tipe_durasi' => 'fleksibel',
            'durasi_hari' => 0,
            'satuan' => 'hari',
            'lampiran_wajib' => false,
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->jenisCutiTetapWajibLampiran = MasterJenisCuti::create([
            'nama' => 'Cuti Melahirkan',
            'kode' => 'CUTI_MELAHIRKAN',
            'tipe_durasi' => 'ditetapkan',
            'durasi_hari' => 5,
            'satuan' => 'hari',
            'lampiran_wajib' => true,
            'urutan' => 2,
            'is_active' => true,
        ]);

        $roleAdminSimpeg = Role::where('slug', 'admin_simpeg')->firstOrFail();
        $roleTendik = Role::where('slug', 'tendik')->firstOrFail();
        $roleDosen = Role::where('slug', 'dosen')->firstOrFail();
        $rolePimpinan = Role::where('slug', 'pimpinan')->firstOrFail();
        $roleMahasiswa = Role::where('slug', 'mahasiswa')->firstOrFail();

        // Kasus persis seperti akun Bintang: kombinasi role admin_simpeg + tendik tanpa cuti pribadi
        $this->userAdminSimpeg = User::factory()->create([
            'username' => 'bintang.admin.simpeg',
            'email' => 'bintang@campus.ac.id',
        ]);
        $this->userAdminSimpeg->roles()->sync([$roleAdminSimpeg->id, $roleTendik->id]);

        $this->adminPegawai = Pegawai::create([
            'user_id' => $this->userAdminSimpeg->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nip' => '199001012020012001',
            'nama_lengkap' => 'Bintang Admin SIMPEG',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->userTendik = User::factory()->create([
            'username' => 'pegawai.tendik',
            'email' => 'tendik@campus.ac.id',
        ]);
        $this->userTendik->roles()->sync([$roleTendik->id]);

        $this->tendikPegawai = Pegawai::create([
            'user_id' => $this->userTendik->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nip' => '199102022021011002',
            'nama_lengkap' => 'Pegawai Tendik Biasa',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->userDosen = User::factory()->create([
            'username' => 'pegawai.dosen',
            'email' => 'dosen@campus.ac.id',
        ]);
        $this->userDosen->roles()->sync([$roleDosen->id]);

        $this->dosenPegawai = Pegawai::create([
            'user_id' => $this->userDosen->id,
            'unit_kerja_id' => $this->unitKerja->id,
            'nip' => '198803032018011003',
            'nama_lengkap' => 'Pegawai Dosen Biasa',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->userPimpinan = User::factory()->create([
            'username' => 'pimpinan.kampus',
            'email' => 'pimpinan@campus.ac.id',
        ]);
        $this->userPimpinan->roles()->sync([$rolePimpinan->id]);

        $this->userMahasiswa = User::factory()->create([
            'username' => 'mhs.biasa',
            'email' => 'mhs@campus.ac.id',
        ]);
        $this->userMahasiswa->roles()->sync([$roleMahasiswa->id]);
    }

    public function test_permission_seeder_registers_cuti_approve_and_manage_for_admin_roles(): void
    {
        $this->assertTrue(Permission::where('slug', 'simpeg.cuti.approve')->exists());
        $this->assertTrue(Permission::where('slug', 'simpeg.cuti.manage')->exists());

        $this->assertTrue($this->userAdminSimpeg->hasPermission('simpeg.cuti.approve'));
        $this->assertTrue($this->userAdminSimpeg->hasPermission('simpeg.cuti.manage'));
        $this->assertTrue($this->userPimpinan->hasPermission('simpeg.cuti.approve'));
        $this->assertFalse($this->userTendik->hasPermission('simpeg.cuti.approve'));
        $this->assertFalse($this->userTendik->hasPermission('simpeg.cuti.manage'));
    }

    public function test_admin_simpeg_without_own_cuti_can_view_and_filter_all_employee_leave_requests(): void
    {
        PengajuanCuti::create([
            'pegawai_id' => $this->tendikPegawai->id,
            'master_jenis_cuti_id' => $this->jenisCuti->id,
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-02',
            'jumlah_hari' => 2,
            'alasan' => 'Keperluan keluarga tendik',
            'status_approval' => 'pending',
        ]);

        PengajuanCuti::create([
            'pegawai_id' => $this->dosenPegawai->id,
            'master_jenis_cuti_id' => $this->jenisCuti->id,
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-10-05',
            'tanggal_selesai' => '2026-10-06',
            'jumlah_hari' => 2,
            'alasan' => 'Keperluan keluarga dosen',
            'status_approval' => 'approved',
        ]);

        // Admin SIMPEG (meskipun 0 pengajuan cuti pribadi) harus melihat semua (2 baris)
        $adminResponse = $this->actingAs($this->userAdminSimpeg, 'api')
            ->getJson('/api/simpeg/cuti');

        $adminResponse->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        // Filter pegawai_id & status alias Indonesia ('menunggu' -> 'pending')
        $filteredAdminResponse = $this->actingAs($this->userAdminSimpeg, 'api')
            ->getJson("/api/simpeg/cuti?pegawai_id={$this->tendikPegawai->id}&status_approval=menunggu&search=tendik");

        $filteredAdminResponse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pegawai_id', $this->tendikPegawai->id);

        // Pimpinan (non-isAdmin tapi punya simpeg.cuti.approve) juga melihat semua
        $pimpinanResponse = $this->actingAs($this->userPimpinan, 'api')
            ->getJson('/api/simpeg/cuti');

        $pimpinanResponse->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Pegawai biasa hanya melihat pengajuan miliknya sendiri
        $tendikResponse = $this->actingAs($this->userTendik, 'api')
            ->getJson('/api/simpeg/cuti');

        $tendikResponse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pegawai_id', $this->tendikPegawai->id);

        // Role tanpa akses cuti (mahasiswa) ditolak 403
        $this->actingAs($this->userMahasiswa, 'api')
            ->getJson('/api/simpeg/cuti')
            ->assertStatus(403);
    }

    public function test_admin_simpeg_can_create_cuti_for_other_pegawai_and_own_fallback_while_regular_user_cannot(): void
    {
        // Admin menginputkan cuti atas nama dosen
        $adminCreate = $this->actingAs($this->userAdminSimpeg, 'api')
            ->postJson('/api/simpeg/cuti', [
                'pegawai_id' => $this->dosenPegawai->id,
                'master_jenis_cuti_id' => $this->jenisCuti->id,
                'tanggal_mulai' => '2026-11-02',
                'tanggal_selesai' => '2026-11-03',
                'alasan' => 'Diinputkan oleh Admin SIMPEG untuk dosen',
            ]);

        $adminCreate->assertStatus(201)
            ->assertJsonPath('data.pegawai_id', $this->dosenPegawai->id)
            ->assertJsonPath('data.jumlah_hari', 2);

        // Admin menginputkan cuti tanpa pegawai_id -> fallback ke pegawai milik admin sendiri
        $adminSelfCreate = $this->actingAs($this->userAdminSimpeg, 'api')
            ->postJson('/api/simpeg/cuti', [
                'master_jenis_cuti_id' => $this->jenisCuti->id,
                'tanggal_mulai' => '2026-11-10',
                'tanggal_selesai' => '2026-11-10',
                'alasan' => 'Cuti pribadi admin',
            ]);

        $adminSelfCreate->assertStatus(201)
            ->assertJsonPath('data.pegawai_id', $this->adminPegawai->id);

        // Tendik biasa yang mengirim pegawai_id orang lain tetap dipaksa menjadi miliknya sendiri
        $tendikCreate = $this->actingAs($this->userTendik, 'api')
            ->postJson('/api/simpeg/cuti', [
                'pegawai_id' => $this->dosenPegawai->id,
                'master_jenis_cuti_id' => $this->jenisCuti->id,
                'tanggal_mulai' => '2026-11-04',
                'tanggal_selesai' => '2026-11-04',
                'alasan' => 'Mencoba kirim atas nama orang lain',
            ]);

        $tendikCreate->assertStatus(201)
            ->assertJsonPath('data.pegawai_id', $this->tendikPegawai->id);

        // Mahasiswa tanpa akses ditolak 403
        $this->actingAs($this->userMahasiswa, 'api')
            ->postJson('/api/simpeg/cuti', [
                'master_jenis_cuti_id' => $this->jenisCuti->id,
                'tanggal_mulai' => '2026-11-04',
                'tanggal_selesai' => '2026-11-04',
                'alasan' => 'Tidak punya izin',
            ])
            ->assertStatus(403);
    }

    public function test_fixed_duration_leave_attachment_validation_and_signed_file_view(): void
    {
        Storage::fake('local');

        // Wajib lampiran namun tidak mengirim file -> 422
        $missingFile = $this->actingAs($this->userAdminSimpeg, 'api')
            ->postJson('/api/simpeg/cuti', [
                'pegawai_id' => $this->tendikPegawai->id,
                'master_jenis_cuti_id' => $this->jenisCutiTetapWajibLampiran->id,
                'tanggal_mulai' => '2026-11-16',
                'alasan' => 'Persalinan',
            ]);

        $missingFile->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // Dengan lampiran & durasi ditetapkan (5 hari) -> tanggal_selesai & jumlah_hari terhitung otomatis
        $file = UploadedFile::fake()->create('surat_dokter.pdf', 120, 'application/pdf');
        $created = $this->actingAs($this->userAdminSimpeg, 'api')
            ->post('/api/simpeg/cuti', [
                'pegawai_id' => $this->tendikPegawai->id,
                'master_jenis_cuti_id' => $this->jenisCutiTetapWajibLampiran->id,
                'tanggal_mulai' => '2026-11-16',
                'alasan' => 'Persalinan',
                'file' => $file,
            ], ['Accept' => 'application/json']);

        $created->assertStatus(201)
            ->assertJsonPath('data.jumlah_hari', 5)
            ->assertJsonPath('data.tanggal_selesai', '2026-11-20');

        $cutiId = $created->json('data.id');
        $signedUrl = URL::temporarySignedRoute('simpeg.cuti.file', now()->addMinutes(15), ['id' => $cutiId]);
        $this->get($signedUrl)->assertStatus(200);
    }

    public function test_admin_simpeg_and_pimpinan_can_update_cuti_status_while_regular_user_cannot(): void
    {
        $cuti1 = PengajuanCuti::create([
            'pegawai_id' => $this->tendikPegawai->id,
            'master_jenis_cuti_id' => $this->jenisCuti->id,
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-02',
            'jumlah_hari' => 2,
            'alasan' => 'Cuti tahunan',
            'status_approval' => 'pending',
        ]);

        $cuti2 = PengajuanCuti::create([
            'pegawai_id' => $this->dosenPegawai->id,
            'master_jenis_cuti_id' => $this->jenisCuti->id,
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-03',
            'tanggal_selesai' => '2026-12-04',
            'jumlah_hari' => 2,
            'alasan' => 'Cuti dosen',
            'status_approval' => 'pending',
        ]);

        // Tendik biasa ditolak 403 saat mencoba approve/reject
        $this->actingAs($this->userTendik, 'api')
            ->patchJson("/api/simpeg/cuti/{$cuti1->id}/status", [
                'status_approval' => 'approved',
            ])
            ->assertStatus(403);

        // Admin SIMPEG dapat approve
        $this->actingAs($this->userAdminSimpeg, 'api')
            ->patchJson("/api/simpeg/cuti/{$cuti1->id}/status", [
                'status_approval' => 'approved',
                'catatan_approval' => 'Disetujui Admin SIMPEG',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_approval', 'approved');

        // Pimpinan dapat reject
        $this->actingAs($this->userPimpinan, 'api')
            ->patchJson("/api/simpeg/cuti/{$cuti2->id}/status", [
                'status_approval' => 'rejected',
                'catatan_approval' => 'Jadwal bentrok ujian',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_approval', 'rejected');
    }
}
