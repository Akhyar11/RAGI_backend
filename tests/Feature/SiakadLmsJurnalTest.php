<?php

namespace Tests\Feature;

use App\Models\Gedung;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Jurnal presensi lokal: satu sumber data pada `siakad_pertemuan`,
 * bukti privat via FileStorageService, dan RBAC per kelas.
 *
 * Jurnal/presensi boleh ditulis oleh Dosen Pengampu kelasnya atau Super Admin.
 * Pengelola non-pengampu, mahasiswa, dan dosen non-pengampu hanya memantau;
 * mutasi perkuliahan lainnya tetap dibatasi Gate `lms.manage-perkuliahan`.
 */
class SiakadLmsJurnalTest extends TestCase
{
    use RefreshDatabase;

    protected User $userAdmin;
    protected User $superAdmin;
    protected User $userDosen;
    protected User $userMhs;
    protected User $userDosenLain;
    protected Kelas $kelas;
    protected Kelas $kelasLain;
    protected Pertemuan $pertemuan;
    protected Ruangan $ruangan;
    protected string $privateDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        Storage::fake('public');
        $this->privateDisk = (string) config('filesystems.private_disk', 'public');

        $this->userAdmin = User::factory()->create(['username' => 'admin.jurnal', 'email' => 'admin.jurnal@test.ac.id']);
        $this->superAdmin = User::factory()->create(['username' => 'superadmin.jurnal', 'email' => 'superadmin.jurnal@test.ac.id']);
        $this->userDosen = User::factory()->create(['username' => 'dosen.jurnal', 'email' => 'dosen.jurnal@test.ac.id']);
        $this->userMhs = User::factory()->create(['username' => 'mhs.jurnal', 'email' => 'mhs.jurnal@test.ac.id']);
        $this->userDosenLain = User::factory()->create(['username' => 'dosen.lain', 'email' => 'dosen.lain@test.ac.id']);

        $prodi = ProgramStudi::create([
            'kode_prodi' => 'IF-JUR',
            'nama' => 'Informatika Jurnal',
            'jenjang' => 'S1',
        ]);
        $ta = TahunAkademik::create([
            'kode' => '20263',
            'nama' => '2026/2027 Ganjil',
            'semester' => 'ganjil',
            'tahun_mulai' => 2026,
            'tahun_selesai' => 2027,
            'is_aktif' => true,
        ]);
        $kurikulum = Kurikulum::create([
            'program_studi_id' => $prodi->id,
            'kode' => 'KUR-JUR',
            'nama' => 'Kurikulum Jurnal 2026',
            'tahun_berlaku' => 2026,
            'is_active' => true,
        ]);
        $mataKuliah = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id,
            'kode_mk' => 'IF501',
            'nama' => 'Jurnal Presensi',
            'sks_teori' => 2,
            'sks_praktik' => 1,
            'total_sks' => 3,
            'semester_anjuran' => 7,
            'is_active' => true,
        ]);

        $dosen = Dosen::create([
            'user_id' => $this->userDosen->id,
            'program_studi_id' => $prodi->id,
            'nidn' => '0011223344',
            'nama_lengkap' => 'Dosen Jurnal',
            'status_aktif' => 'aktif',
        ]);
        $dosenLain = Dosen::create([
            'user_id' => $this->userDosenLain->id,
            'program_studi_id' => $prodi->id,
            'nidn' => '0011223355',
            'nama_lengkap' => 'Dosen Bukan Pengampu',
            'status_aktif' => 'aktif',
        ]);

        $mahasiswa = Mahasiswa::create([
            'user_id' => $this->userMhs->id,
            'program_studi_id' => $prodi->id,
            'nim' => '2026005001',
            'nama_lengkap' => 'Mahasiswa Jurnal',
            'angkatan' => 2026,
            'status_akademik' => 'aktif',
        ]);

        $gedung = Gedung::create([
            'kode' => 'G-JUR',
            'nama' => 'Gedung Jurnal',
            'jumlah_lantai' => 2,
            'status' => 'aktif',
        ]);
        $this->ruangan = Ruangan::create([
            'gedung_id' => $gedung->id,
            'kode' => 'R-JUR-01',
            'nama' => 'Ruang Jurnal A',
            'status' => 'aktif',
        ]);

        $this->kelas = Kelas::create([
            'program_studi_id' => $prodi->id,
            'mata_kuliah_id' => $mataKuliah->id,
            'tahun_akademik_id' => $ta->id,
            'kode_kelas' => 'IF-JUR-A',
            'nama_kelas' => 'Kelas Jurnal A',
            'kapasitas' => 30,
            'hari' => 'senin',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '10:30:00',
            'ruangan_id' => $this->ruangan->id,
        ]);
        $this->kelasLain = Kelas::create([
            'program_studi_id' => $prodi->id,
            'mata_kuliah_id' => $mataKuliah->id,
            'tahun_akademik_id' => $ta->id,
            'kode_kelas' => 'IF-JUR-B',
            'nama_kelas' => 'Kelas Jurnal B',
            'kapasitas' => 30,
        ]);

        DosenPengampu::create([
            'kelas_id' => $this->kelas->id,
            'dosen_id' => $dosen->id,
            'peran' => 'pengampu_utama',
        ]);
        DosenPengampu::create([
            'kelas_id' => $this->kelasLain->id,
            'dosen_id' => $dosenLain->id,
            'peran' => 'pengampu_utama',
        ]);

        $this->pertemuan = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-11-02',
            'materi' => 'Pengantar Jurnal',
            'status_pertemuan' => Pertemuan::STATUS_BELUM,
            'token_absensi' => 'ABC123',
            'token_expired_at' => now()->addMinutes(15),
        ]);

        $krs = Krs::create([
            'mahasiswa_id' => $mahasiswa->id,
            'tahun_akademik_id' => $ta->id,
            'status' => 'disetujui',
            'total_sks' => 3,
        ]);
        KrsDetail::create([
            'krs_id' => $krs->id,
            'kelas_id' => $this->kelas->id,
            'status' => 'aktif',
        ]);
        AbsensiMahasiswa::create([
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'status' => AbsensiMahasiswa::STATUS_HADIR,
            'is_submitted' => true,
        ]);

        // ── RBAC ──────────────────────────────────────────────────────
        $roleSuperAdmin = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);
        $roleAdmin = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $roleMhs = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa']);
        $roleDosen = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);

        $permKelasRead = Permission::firstOrCreate(['slug' => 'siakad.kelas.read'], ['name' => 'Lihat Kelas', 'module' => 'siakad', 'action' => 'read']);
        $permKelasManage = Permission::firstOrCreate(['slug' => 'siakad.kelas.manage'], ['name' => 'Kelola Kelas', 'module' => 'siakad', 'action' => 'update']);

        $roleAdmin->permissions()->syncWithoutDetaching([$permKelasRead->id, $permKelasManage->id]);
        $roleDosen->permissions()->syncWithoutDetaching([$permKelasRead->id, $permKelasManage->id]);
        $roleMhs->permissions()->syncWithoutDetaching([$permKelasRead->id]);

        $this->superAdmin->roles()->attach($roleSuperAdmin->id);
        $this->userAdmin->roles()->attach($roleAdmin->id);
        $this->userDosen->roles()->attach($roleDosen->id);
        $this->userDosenLain->roles()->attach($roleDosen->id);
        $this->userMhs->roles()->attach($roleMhs->id);
    }

    protected function jurnalUrl(?int $kelasId = null, ?int $pertemuanId = null): string
    {
        return sprintf(
            '/api/v1/lms/kelas/%d/pertemuan/%d/jurnal',
            $kelasId ?? $this->kelas->id,
            $pertemuanId ?? $this->pertemuan->id
        );
    }

    protected function validPayload(array $overrides = []): array
    {
        return array_merge([
            'pertemuan_ke' => 1,
            'tanggal' => '2026-11-02',
            'materi' => 'Jurnal: Sistem Terdistribusi',
            'catatan_pertemuan' => 'Materi tersampaikan, mahasiswa aktif bertanya.',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:30',
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
            'jenis_kegiatan' => Pertemuan::JENIS_KEGIATAN_PRAKTIKUM,
            'ruangan_id' => $this->ruangan->id,
        ], $overrides);
    }

    public function test_superadmin_dapat_menyimpan_jurnal_dengan_bukti_privat(): void
    {
        // Super Admin boleh menulis jurnal kelas mana pun.
        Passport::actingAs($this->superAdmin);

        $get = $this->getJson($this->jurnalUrl())->assertStatus(200)->assertJsonStructure([
            'status',
            'data' => [
                'jurnal' => ['pertemuan_id', 'kelas_id', 'jenis_kegiatan', 'ruangan_id', 'bukti_pembelajaran_url'],
                'can_edit',
                'plotting' => [
                    'hari',
                    'jam_mulai',
                    'jam_selesai',
                    'ruangan_id',
                    'ruangan_nama',
                    'ruangan_kode',
                    'tanggal_default',
                    'jenis_kegiatan_default',
                ],
                'jenis_kegiatan_options',
            ],
        ]);
        $this->assertTrue($get->json('data.can_edit'));
        $this->assertSame('senin', $get->json('data.plotting.hari'));
        $this->assertSame('08:00', $get->json('data.plotting.jam_mulai'));
        $this->assertSame('10:30', $get->json('data.plotting.jam_selesai'));
        $this->assertSame($this->ruangan->id, $get->json('data.plotting.ruangan_id'));
        $this->assertSame('R-JUR-01', $get->json('data.plotting.ruangan_kode'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $get->json('data.plotting.tanggal_default'));
        $this->assertSame(Pertemuan::JENIS_KEGIATAN_TEORI, $get->json('data.plotting.jenis_kegiatan_default'));

        $response = $this->put($this->jurnalUrl(), array_merge($this->validPayload(), [
            'bukti_pembelajaran' => UploadedFile::fake()->create('bukti-jurnal.pdf', 120, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertStatus(200)->assertJsonPath('status', 'success');

        $path = $response->json('data.jurnal.bukti_pembelajaran_path');
        $this->assertNotNull($path);
        $this->assertStringStartsWith('lms/bukti_pembelajaran/', $path);
        $this->assertMatchesRegularExpression('/\/[0-9a-f-]{36}\.pdf$/', $path);
        $this->assertStringNotContainsString('http', $path);
        Storage::disk('public')->assertExists($path);

        $url = $response->json('data.jurnal.bukti_pembelajaran_url');
        $this->assertStringContainsString('/api/files/view?', $url);
        $this->assertStringContainsString('path=', $url);
        $this->assertStringContainsString('signature=', $url);

        $this->assertDatabaseHas('siakad_pertemuan', [
            'id' => $this->pertemuan->id,
            'jenis_kegiatan' => Pertemuan::JENIS_KEGIATAN_PRAKTIKUM,
            'ruangan_id' => $this->ruangan->id,
            'bukti_pembelajaran_disk' => $this->privateDisk,
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
        ]);

        $audit = $this->assertDatabaseHas('core_audit_logs', [
            'module' => 'LMS',
            'action' => 'update',
            'table_name' => 'siakad_pertemuan',
            'record_id' => $this->pertemuan->id,
        ]);
        $record = \App\Models\AuditLog::where('record_id', $this->pertemuan->id)->latest('id')->first();
        $this->assertNotNull($record);
        $this->assertArrayNotHasKey('token_absensi', $record->old_values ?? []);
        $this->assertArrayNotHasKey('token_absensi', $record->new_values ?? []);
    }

    public function test_dosen_pengampu_dapat_membaca_dan_menulis_jurnal_kelasnya(): void
    {
        // Siapkan bukti oleh Super Admin, lalu verifikasi dosen pengampu tetap
        // bisa membacanya dan kini memiliki hak mutasi jurnal kelasnya sendiri.
        Passport::actingAs($this->superAdmin);
        $this->put($this->jurnalUrl(), array_merge($this->validPayload(), [
            'bukti_pembelajaran' => UploadedFile::fake()->create('bukti-baca.pdf', 80, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertStatus(200);

        Passport::actingAs($this->userDosen);

        $response = $this->getJson($this->jurnalUrl())->assertStatus(200);
        $this->assertTrue($response->json('data.can_edit'));
        $this->assertNotNull($response->json('data.jurnal.bukti_pembelajaran_url'));
        $this->assertSame($this->ruangan->id, $response->json('data.plotting.ruangan_id'));

        $this->put($this->jurnalUrl(), $this->validPayload(), ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('siakad_pertemuan', [
            'id' => $this->pertemuan->id,
            'jenis_kegiatan' => Pertemuan::JENIS_KEGIATAN_PRAKTIKUM,
            'ruangan_id' => $this->ruangan->id,
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
        ]);
    }

    public function test_mahasiswa_melihat_ringkasan_tanpa_bukti_dan_tidak_bisa_menulis(): void
    {
        Passport::actingAs($this->userMhs);

        $response = $this->getJson($this->jurnalUrl())->assertStatus(200);
        $this->assertFalse($response->json('data.can_edit'));
        $this->assertNull($response->json('data.jurnal.bukti_pembelajaran_path'));
        $this->assertNull($response->json('data.jurnal.bukti_pembelajaran_url'));
        $this->assertSame('Pengantar Jurnal', $response->json('data.jurnal.materi'));

        $this->put($this->jurnalUrl(), $this->validPayload(), ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_admin_pengelola_dapat_memantau_namun_tidak_bisa_menulis_jurnal(): void
    {
        Passport::actingAs($this->userAdmin);

        $response = $this->getJson($this->jurnalUrl())->assertStatus(200);
        $this->assertFalse($response->json('data.can_edit'));

        // Lolos permission `siakad.kelas.manage`, tetapi ditolak karena bukan
        // dosen pengampu kelas ini dan bukan Super Admin.
        $this->put($this->jurnalUrl(), $this->validPayload(), ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_dosen_pengampu_kelas_lain_tidak_bisa_menulis_jurnal(): void
    {
        Passport::actingAs($this->userDosenLain);

        $this->put($this->jurnalUrl(), $this->validPayload(), ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_pertemuan_dari_kelas_lain_ditolak(): void
    {
        Passport::actingAs($this->superAdmin);
        $pertemuanLain = Pertemuan::create([
            'kelas_id' => $this->kelasLain->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2026-11-03',
            'materi' => 'Pertemuan kelas lain',
        ]);

        $this->getJson($this->jurnalUrl(null, $pertemuanLain->id))->assertStatus(404);
        $this->put(
            $this->jurnalUrl(null, $pertemuanLain->id),
            $this->validPayload(['pertemuan_ke' => 2]),
            ['Accept' => 'application/json']
        )->assertStatus(404);
    }

    public function test_validasi_menolak_jenis_kegiatan_dan_ruangan_tidak_valid(): void
    {
        Passport::actingAs($this->superAdmin);

        $this->put($this->jurnalUrl(), $this->validPayload([
            'jenis_kegiatan' => 'tidak-terdaftar',
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jenis_kegiatan');

        $this->put($this->jurnalUrl(), $this->validPayload([
            'ruangan_id' => 999999,
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ruangan_id');
    }

    public function test_upload_bukti_baru_menghapus_bukti_lama(): void
    {
        Passport::actingAs($this->superAdmin);

        $first = $this->put($this->jurnalUrl(), array_merge($this->validPayload(), [
            'bukti_pembelajaran' => UploadedFile::fake()->create('bukti-pertama.pdf', 80, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertStatus(200);
        $oldPath = $first->json('data.jurnal.bukti_pembelajaran_path');
        Storage::disk('public')->assertExists($oldPath);

        $second = $this->put($this->jurnalUrl(), array_merge($this->validPayload(), [
            'bukti_pembelajaran' => UploadedFile::fake()->create('bukti-kedua.pdf', 90, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertStatus(200);
        $newPath = $second->json('data.jurnal.bukti_pembelajaran_path');

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_upload_bukti_jpg_dengan_post_method_spoofing_put(): void
    {
        Passport::actingAs($this->userDosen);

        $response = $this->post($this->jurnalUrl(), array_merge($this->validPayload(), [
            '_method' => 'PUT',
            'bukti_pembelajaran' => UploadedFile::fake()->image('bukti-kelas.jpg', 640, 480),
        ]), ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $path = $response->json('data.jurnal.bukti_pembelajaran_path');
        $this->assertNotNull($path);
        $this->assertMatchesRegularExpression('/\/[0-9a-f-]{36}\.jpg$/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_dosen_pengampu_dapat_menghapus_jurnal_dan_berkas_bukti_tanpa_menghapus_pertemuan(): void
    {
        Passport::actingAs($this->userDosen);

        $saved = $this->post($this->jurnalUrl(), array_merge($this->validPayload(), [
            '_method' => 'PUT',
            'bukti_pembelajaran' => UploadedFile::fake()->image('bukti-hapus.jpg', 640, 480),
        ]), ['Accept' => 'application/json'])->assertStatus(200);
        $path = $saved->json('data.jurnal.bukti_pembelajaran_path');
        Storage::disk('public')->assertExists($path);

        // Mahasiswa, admin non-pengampu, dan dosen lain ditolak 403
        Passport::actingAs($this->userMhs);
        $this->deleteJson($this->jurnalUrl())->assertStatus(403);
        Passport::actingAs($this->userAdmin);
        $this->deleteJson($this->jurnalUrl())->assertStatus(403);
        Passport::actingAs($this->userDosenLain);
        $this->deleteJson($this->jurnalUrl())->assertStatus(403);

        // Dosen pengampu menghapus jurnal
        Passport::actingAs($this->userDosen);
        $this->deleteJson($this->jurnalUrl())
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data', null);

        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('siakad_pertemuan', [
            'id' => $this->pertemuan->id,
            'materi' => null,
            'catatan_pertemuan' => null,
            'jenis_kegiatan' => null,
            'ruangan_id' => null,
            'bukti_pembelajaran_path' => null,
            'bukti_pembelajaran_disk' => null,
        ]);
        // Rekap absensi tetap utuh
        $this->assertDatabaseHas('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan->id,
        ]);

        // Menghapus ulang jurnal yang sudah kosong ditolak 400
        $this->deleteJson($this->jurnalUrl())->assertStatus(400);
    }
}
