<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\KelasGabunganGroup;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * GAP Phase 4 — Kelas Gabungan Operasional (CRUD grup, konflik grup, sinkronisasi sesi/QR/jurnal, anti double-count).
 */
class SiakadKelasGabunganTest extends TestCase
{
    use RefreshDatabase;

    protected User $userAdmin;
    protected User $userKaprodi;
    protected User $userDosen;
    protected User $userMhsA;
    protected User $userMhsB;
    protected ProgramStudi $prodiIf;
    protected ProgramStudi $prodiSi;
    protected TahunAkademik $ta;
    protected Kelas $kelasA;
    protected Kelas $kelasB;
    protected Kelas $kelasC;
    protected Mahasiswa $mhsA;
    protected Mahasiswa $mhsB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->userAdmin = User::factory()->create(['username' => 'admin.gab', 'email' => 'admin.gab@test.ac.id']);
        $this->userKaprodi = User::factory()->create(['username' => 'kaprodi.gab', 'email' => 'kaprodi.gab@test.ac.id']);
        $this->userDosen = User::factory()->create(['username' => 'dosen.gab', 'email' => 'dosen.gab@test.ac.id']);
        $this->userMhsA = User::factory()->create(['username' => 'mhs.gab.a', 'email' => 'mhs.gab.a@test.ac.id']);
        $this->userMhsB = User::factory()->create(['username' => 'mhs.gab.b', 'email' => 'mhs.gab.b@test.ac.id']);

        $this->prodiIf = ProgramStudi::create(['kode_prodi' => 'IF-G4', 'nama' => 'Informatika Gab', 'jenjang' => 'S1']);
        $this->prodiSi = ProgramStudi::create(['kode_prodi' => 'SI-G4', 'nama' => 'Sistem Informasi Gab', 'jenjang' => 'S1']);

        $this->ta = TahunAkademik::create([
            'kode' => '20264', 'nama' => '2026/2027 Ganjil', 'semester' => 'ganjil',
            'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true, 'is_aktif' => true,
        ]);

        $kurikulumIf = Kurikulum::create([
            'program_studi_id' => $this->prodiIf->id, 'kode' => 'KUR-G4-IF',
            'nama' => 'Kurikulum IF Gab', 'tahun_berlaku' => 2026, 'is_active' => true,
        ]);
        $kurikulumSi = Kurikulum::create([
            'program_studi_id' => $this->prodiSi->id, 'kode' => 'KUR-G4-SI',
            'nama' => 'Kurikulum SI Gab', 'tahun_berlaku' => 2026, 'is_active' => true,
        ]);

        $mkIf = MataKuliah::create([
            'kurikulum_id' => $kurikulumIf->id, 'kode_mk' => 'IF401', 'nama' => 'Basis Data Terpadu',
            'sks_teori' => 2, 'sks_praktik' => 1, 'total_sks' => 3, 'semester_anjuran' => 2, 'is_active' => true,
        ]);
        $mkSi = MataKuliah::create([
            'kurikulum_id' => $kurikulumSi->id, 'kode_mk' => 'SI401', 'nama' => 'Basis Data SI',
            'sks_teori' => 2, 'sks_praktik' => 1, 'total_sks' => 3, 'semester_anjuran' => 2, 'is_active' => true,
        ]);

        $dosen = Dosen::create([
            'user_id' => $this->userDosen->id, 'program_studi_id' => $this->prodiIf->id,
            'nidn' => '0044004401', 'nama_lengkap' => 'Dosen Gabungan', 'status_aktif' => 'aktif',
        ]);
        $dosenKaprodi = Dosen::create([
            'user_id' => $this->userKaprodi->id, 'program_studi_id' => $this->prodiIf->id,
            'nidn' => '0044004402', 'nama_lengkap' => 'Kaprodi IF', 'status_aktif' => 'aktif',
        ]);

        $this->prodiIf->update(['kaprodi_id' => $dosenKaprodi->id]);

        $this->kelasA = Kelas::create([
            'program_studi_id' => $this->prodiIf->id, 'mata_kuliah_id' => $mkIf->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-2A', 'nama_kelas' => 'IF 2A', 'kapasitas' => 40,
        ]);
        $this->kelasB = Kelas::create([
            'program_studi_id' => $this->prodiIf->id, 'mata_kuliah_id' => $mkIf->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-2B', 'nama_kelas' => 'IF 2B', 'kapasitas' => 40,
        ]);
        $this->kelasC = Kelas::create([
            'program_studi_id' => $this->prodiSi->id, 'mata_kuliah_id' => $mkSi->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'SI-2A', 'nama_kelas' => 'SI 2A', 'kapasitas' => 40,
        ]);

        DosenPengampu::create(['kelas_id' => $this->kelasA->id, 'dosen_id' => $dosen->id, 'peran' => 'pengampu_utama']);
        DosenPengampu::create(['kelas_id' => $this->kelasB->id, 'dosen_id' => $dosen->id, 'peran' => 'pengampu_utama']);

        $this->mhsA = Mahasiswa::create([
            'user_id' => $this->userMhsA->id, 'program_studi_id' => $this->prodiIf->id,
            'nim' => '2026004001', 'nama_lengkap' => 'Mahasiswa Kelas A', 'angkatan' => 2026, 'status_akademik' => 'aktif',
        ]);
        $this->mhsB = Mahasiswa::create([
            'user_id' => $this->userMhsB->id, 'program_studi_id' => $this->prodiIf->id,
            'nim' => '2026004002', 'nama_lengkap' => 'Mahasiswa Kelas B', 'angkatan' => 2026, 'status_akademik' => 'aktif',
        ]);

        $krsA = Krs::create(['mahasiswa_id' => $this->mhsA->id, 'tahun_akademik_id' => $this->ta->id, 'status' => 'disetujui', 'total_sks' => 3]);
        KrsDetail::create(['krs_id' => $krsA->id, 'kelas_id' => $this->kelasA->id, 'status' => 'aktif']);

        $krsB = Krs::create(['mahasiswa_id' => $this->mhsB->id, 'tahun_akademik_id' => $this->ta->id, 'status' => 'disetujui', 'total_sks' => 3]);
        KrsDetail::create(['krs_id' => $krsB->id, 'kelas_id' => $this->kelasB->id, 'status' => 'aktif']);

        $permRead = Permission::firstOrCreate(['slug' => 'siakad.kelas.read'], ['name' => 'Baca Kelas', 'module' => 'siakad', 'action' => 'read']);
        $permManage = Permission::firstOrCreate(['slug' => 'siakad.kelas.manage'], ['name' => 'Kelola Kelas', 'module' => 'siakad', 'action' => 'update']);

        $roleAdmin = Role::firstOrCreate(['slug' => 'admin_akademik'], ['name' => 'Admin Akademik']);
        $roleAdmin->permissions()->syncWithoutDetaching([$permRead->id, $permManage->id]);
        $this->userAdmin->roles()->attach($roleAdmin->id);

        $roleDosen = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);
        $roleDosen->permissions()->syncWithoutDetaching([$permRead->id, $permManage->id]);
        $this->userDosen->roles()->attach($roleDosen->id);
        $this->userKaprodi->roles()->attach($roleDosen->id);

        $permPresensiMhs = Permission::firstOrCreate(['slug' => 'lms.presensi.create'], ['name' => 'Presensi Mandiri LMS', 'module' => 'lms', 'action' => 'create']);
        $roleMhs = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa']);
        $roleMhs->permissions()->syncWithoutDetaching([$permRead->id, $permPresensiMhs->id]);
        $this->userMhsA->roles()->attach($roleMhs->id);
        $this->userMhsB->roles()->attach($roleMhs->id);
    }

    public function test_admin_buat_grup_gabungan_dan_menolak_bentrok_antar_grup(): void
    {
        Passport::actingAs($this->userAdmin);

        $res = $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-BD-01',
            'nama_grup' => 'Gabungan Basis Data A & B',
            'kelas_ids' => [$this->kelasA->id, $this->kelasB->id],
            'primary_kelas_id' => $this->kelasA->id,
        ])->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.kode_grup', 'GAB-BD-01');

        $groupId = (int) $res->json('data.id');
        $this->assertDatabaseHas('siakad_kelas_gabungan_items', ['group_id' => $groupId, 'kelas_id' => $this->kelasA->id, 'is_primary' => true]);
        $this->assertDatabaseHas('siakad_kelas_gabungan_items', ['group_id' => $groupId, 'kelas_id' => $this->kelasB->id, 'is_primary' => false]);

        // Bentrok: mencoba memasukkan kelasA ke grup lain -> 422
        $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-BD-02',
            'nama_grup' => 'Grup Bentrok',
            'kelas_ids' => [$this->kelasA->id, $this->kelasC->id],
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['kelas_ids']]);
    }

    public function test_kaprodi_dan_rbac_scoping_pada_kelas_gabungan(): void
    {
        // Mahasiswa -> 403
        Passport::actingAs($this->userMhsA);
        $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-MHS',
            'nama_grup' => 'Tidak Boleh',
            'kelas_ids' => [$this->kelasA->id, $this->kelasB->id],
        ])->assertStatus(403);

        // Dosen pengajar biasa (bukan kaprodi & bukan admin) -> 403
        Passport::actingAs($this->userDosen);
        $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-DSN',
            'nama_grup' => 'Tidak Boleh',
            'kelas_ids' => [$this->kelasA->id, $this->kelasB->id],
        ])->assertStatus(403);

        // Kaprodi IF mencoba menggabungkan kelas prodi SI -> 403
        Passport::actingAs($this->userKaprodi);
        $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-CROSS',
            'nama_grup' => 'Lintas Prodi',
            'kelas_ids' => [$this->kelasA->id, $this->kelasC->id],
        ])->assertStatus(403);

        // Kaprodi IF menggabungkan kelas prodi IF (IF-2A & IF-2B) -> 201
        $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-IF',
            'nama_grup' => 'Gabungan IF',
            'kelas_ids' => [$this->kelasA->id, $this->kelasB->id],
        ])->assertStatus(201);
    }

    public function test_buka_sesi_jurnal_dan_scan_qr_gabungan_mencatat_kehadiran_di_kelas_masing_masing(): void
    {
        // 1. Admin bentuk grup IF-2A + IF-2B
        Passport::actingAs($this->userAdmin);
        $this->postJson('/api/v1/siakad/perkuliahan/kelas-gabungan', [
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-SYNC',
            'nama_grup' => 'Gabungan Sync Operasional',
            'kelas_ids' => [$this->kelasA->id, $this->kelasB->id],
            'primary_kelas_id' => $this->kelasA->id,
        ])->assertStatus(201);

        // Buat pertemuan ke-1 di kelasA saja (kelasB belum dibuat — harus otomatis terbuat & sinkron!)
        $pertemuanA = Pertemuan::create([
            'kelas_id' => $this->kelasA->id,
            'pertemuan_ke' => 1,
            'tanggal' => now()->toDateString(),
            'materi' => 'Normalisasi Basis Data',
            'status_pertemuan' => 'belum_terlaksana',
        ]);

        // 2. Dosen buka sesi di kelasA
        Passport::actingAs($this->userDosen);
        $openRes = $this->postJson("/api/v1/lms/pertemuan/{$pertemuanA->id}/buka-sesi", [
            'materi' => 'Normalisasi Basis Data 1NF-3NF',
            'mode_presensi' => 'online',
            'window_menit' => 45,
        ])->assertStatus(200);

        $token = $openRes->json('data.token');
        $qrPayload = $openRes->json('data.qr_payload');
        $this->assertNotEmpty($token);

        // Verifikasi Pertemuan ke-1 di kelasB otomatis terbentuk & tersinkron token & materi-nya
        $pertemuanB = Pertemuan::where('kelas_id', $this->kelasB->id)->where('pertemuan_ke', 1)->firstOrFail();
        $this->assertSame('Normalisasi Basis Data 1NF-3NF', $pertemuanB->materi);
        $this->assertSame($token, $pertemuanB->token_absensi);
        $this->assertSame('berlangsung', $pertemuanB->status_pertemuan);

        // Overview kelasB harus membawa metadata kelas_gabungan
        $this->getJson("/api/v1/lms/kelas/{$this->kelasB->id}/overview")
            ->assertStatus(200)
            ->assertJsonPath('data.kelas_gabungan.kode_grup', 'GAB-SYNC');

        // 3. Mahasiswa Kelas B melihat sesi aktif pada kelasnya sendiri DAN dapat scan QR kelasA
        Passport::actingAs($this->userMhsB);
        $aktifB = $this->getJson('/api/v1/lms/presensi/sesi-aktif')->assertStatus(200);
        $aktifB->assertJsonPath('data.0.kelas_id', $this->kelasB->id);

        $scanRes = $this->postJson('/api/v1/lms/presensi/scan', [
            'qr_payload' => $qrPayload,
        ])->assertStatus(200);

        // Kehadiran tercatat pada pertemuan kelasB milik mahasiswa B, TIDAK di kelasA (no double-count)
        $scanRes->assertJsonPath('data.kelas_id', $this->kelasB->id)
            ->assertJsonPath('data.pertemuan_id', $pertemuanB->id)
            ->assertJsonPath('data.status', 'hadir');

        $this->assertDatabaseHas('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $pertemuanB->id,
            'mahasiswa_id' => $this->mhsB->id,
            'status' => 'hadir',
            'is_submitted' => true,
        ]);
        $this->assertDatabaseMissing('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $pertemuanA->id,
            'mahasiswa_id' => $this->mhsB->id,
        ]);
        $this->assertSame(1, AbsensiMahasiswa::where('mahasiswa_id', $this->mhsB->id)->where('is_submitted', true)->count());

        // 4. Dosen menutup sesi di kelasA -> kelasB otomatis ikut ditutup
        Passport::actingAs($this->userDosen);
        $this->postJson("/api/v1/lms/pertemuan/{$pertemuanA->id}/tutup-presensi")->assertStatus(200);

        $pertemuanB->refresh();
        $this->assertSame('selesai', $pertemuanB->status_pertemuan);
        $this->assertNotNull($pertemuanB->presensi_closed_at);
        $this->assertNull($pertemuanB->token_absensi);
    }
}
