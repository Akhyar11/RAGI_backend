<?php

namespace Tests\Feature\Simpeg;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\Jabatan;
use App\Models\Simpeg\MasterJenisCuti;
use App\Models\Simpeg\MasterJenisPelatihan;
use App\Models\Simpeg\MasterJenisSertifikasi;
use App\Models\Simpeg\MasterJenisTes;
use App\Models\Simpeg\MasterPeranPelatihan;
use App\Models\Simpeg\MasterTingkatKegiatan;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\RiwayatPelatihan;
use App\Models\Simpeg\RiwayatTes;
use App\Models\Simpeg\SertifikasiDosen;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegDropdownUrutanDanShowKompetensiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $dosenUser;
    protected User $otherDosenUser;
    protected Pegawai $dosenPegawai;
    protected Pegawai $otherPegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $roleSuper = Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Administrator', 'is_active' => true]
        );
        $roleDosen = Role::firstOrCreate(
            ['slug' => 'dosen'],
            ['name' => 'Dosen', 'is_active' => true]
        );

        $permReadKomp = Permission::firstOrCreate(
            ['slug' => 'simpeg.kompetensi.read'],
            ['name' => 'Lihat Kompetensi', 'module' => 'simpeg', 'action' => 'read']
        );
        $roleDosen->permissions()->syncWithoutDetaching([$permReadKomp->id]);

        $this->admin = User::factory()->create([
            'id' => 1,
            'username' => 'superadmin',
            'email' => 'admin@campus.ac.id',
        ]);
        $this->admin->roles()->attach($roleSuper->id);

        $this->dosenUser = User::factory()->create([
            'username' => 'dosen1',
            'email' => 'dosen1@campus.ac.id',
        ]);
        $this->dosenUser->roles()->attach($roleDosen->id);

        $this->otherDosenUser = User::factory()->create([
            'username' => 'dosen2',
            'email' => 'dosen2@campus.ac.id',
        ]);
        $this->otherDosenUser->roles()->attach($roleDosen->id);

        $this->dosenPegawai = Pegawai::create([
            'user_id' => $this->dosenUser->id,
            'nip' => 'PEG-KOMP-D1',
            'nama_lengkap' => 'Dosen Satu',
            'is_active' => true,
        ]);

        $this->otherPegawai = Pegawai::create([
            'user_id' => $this->otherDosenUser->id,
            'nip' => 'PEG-KOMP-D2',
            'nama_lengkap' => 'Dosen Dua',
            'is_active' => true,
        ]);
    }

    public function test_master_kompetensi_urutan_mengatur_urutan_dropdown_masters(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/master/jenis-sertifikasi', [
                'nama' => 'Sertifikasi B Kedua',
                'kode' => 'SERT_B',
                'urutan' => 2,
                'is_active' => true,
            ])
            ->assertStatus(201);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/master/jenis-sertifikasi', [
                'nama' => 'Sertifikasi Z Pertama',
                'kode' => 'SERT_Z',
                'urutan' => 1,
                'is_active' => true,
            ])
            ->assertStatus(201);

        MasterJenisTes::create(['nama' => 'Tes Kedua', 'kode' => 'TES2', 'kategori' => 'bahasa', 'skor_min' => 0, 'skor_max' => 100, 'urutan' => 2, 'is_active' => true]);
        MasterJenisTes::create(['nama' => 'Tes Pertama', 'kode' => 'TES1', 'kategori' => 'bahasa', 'skor_min' => 0, 'skor_max' => 100, 'urutan' => 1, 'is_active' => true]);

        MasterJenisPelatihan::create(['nama' => 'Pelatihan B', 'urutan' => 3, 'is_active' => true]);
        MasterJenisPelatihan::create(['nama' => 'Pelatihan A', 'urutan' => 1, 'is_active' => true]);

        MasterPeranPelatihan::create(['nama' => 'Moderator', 'urutan' => 5, 'is_active' => true]);
        MasterPeranPelatihan::create(['nama' => 'Narasumber', 'urutan' => 1, 'is_active' => true]);

        MasterTingkatKegiatan::create(['nama' => 'Lokal', 'urutan' => 4, 'is_active' => true]);
        MasterTingkatKegiatan::create(['nama' => 'Internasional', 'urutan' => 1, 'is_active' => true]);

        $res = $this->actingAs($this->dosenUser, 'api')
            ->getJson('/api/simpeg/kompetensi/masters')
            ->assertStatus(200);

        $this->assertSame(['SERT_Z', 'SERT_B'], array_column($res->json('data.jenis_sertifikasi'), 'kode'));
        $this->assertSame(['TES1', 'TES2'], array_column($res->json('data.jenis_tes'), 'kode'));
        $this->assertSame(['Pelatihan A', 'Pelatihan B'], array_column($res->json('data.jenis_pelatihan'), 'nama'));
        $this->assertSame(['Narasumber', 'Moderator'], array_column($res->json('data.peran_pelatihan'), 'nama'));
        $this->assertSame(['Internasional', 'Lokal'], array_column($res->json('data.tingkat_kegiatan'), 'nama'));
    }

    public function test_master_jenis_cuti_jabatan_dan_unit_kerja_diurutkan_berdasarkan_urutan(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/master-jenis-cuti', [
                'nama' => 'Cuti Kedua',
                'kode' => 'CT2',
                'tipe_durasi' => 'fleksibel',
                'urutan' => 2,
                'is_active' => true,
            ])
            ->assertStatus(201);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/master-jenis-cuti', [
                'nama' => 'Cuti Pertama',
                'kode' => 'CT1',
                'tipe_durasi' => 'ditetapkan',
                'durasi_hari' => 12,
                'urutan' => 1,
                'is_active' => true,
            ])
            ->assertStatus(201);

        $cutiRes = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/master-jenis-cuti?is_active=1&all=1')
            ->assertStatus(200);
        $this->assertSame(['CT1', 'CT2'], array_column($cutiRes->json('data'), 'kode'));

        UnitKerja::create(['kode' => 'U2', 'nama' => 'Unit Urut 2', 'tipe' => 'unit', 'urutan' => 2, 'is_active' => true]);
        UnitKerja::create(['kode' => 'U1', 'nama' => 'Unit Urut 1', 'tipe' => 'rektorat', 'urutan' => 1, 'is_active' => true]);

        $unitRes = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/unit-kerja')
            ->assertStatus(200);
        $this->assertSame(['U1', 'U2'], array_column($unitRes->json('data'), 'kode'));

        Jabatan::create(['nama' => 'Jabatan Urut 2', 'tipe' => 'struktural', 'level_jabatan' => 2, 'urutan' => 2, 'is_active' => true]);
        Jabatan::create(['nama' => 'Jabatan Urut 1', 'tipe' => 'struktural', 'level_jabatan' => 1, 'urutan' => 1, 'is_active' => true]);

        $jabRes = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/jabatan')
            ->assertStatus(200);
        $this->assertSame(['Jabatan Urut 1', 'Jabatan Urut 2'], array_column($jabRes->json('data'), 'nama'));
    }

    public function test_show_detail_kompetensi_mematuhi_ownership_dan_admin(): void
    {
        $jenisSert = MasterJenisSertifikasi::create(['nama' => 'Serdos', 'kode' => 'SERDOS', 'urutan' => 1, 'is_active' => true]);
        $jenisTes = MasterJenisTes::create(['nama' => 'TOEFL', 'kode' => 'TOEFL', 'kategori' => 'bahasa', 'skor_min' => 300, 'skor_max' => 677, 'urutan' => 1, 'is_active' => true]);
        $peran = MasterPeranPelatihan::create(['nama' => 'Peserta', 'urutan' => 1, 'is_active' => true]);

        $sert = SertifikasiDosen::create([
            'pegawai_id' => $this->dosenPegawai->id,
            'jenis_sertifikasi_id' => $jenisSert->id,
            'nama_sertifikat' => 'Serdos Saya',
            'bidang_studi' => 'Informatika',
            'tahun_sertifikasi' => 2026,
            'tanggal_terbit' => '2026-01-01',
            'masa_berlaku' => '2030-01-01',
            'penyelenggara' => 'Kemendikbud',
        ]);

        $tes = RiwayatTes::create([
            'pegawai_id' => $this->dosenPegawai->id,
            'jenis_tes_id' => $jenisTes->id,
            'nama_tes' => 'TOEFL ITP',
            'penyelenggara' => 'IIEF',
            'tahun' => 2026,
            'skor' => 550,
            'tanggal_terbit' => '2026-01-01',
            'masa_berlaku' => '2028-01-01',
        ]);

        $pelatihan = RiwayatPelatihan::create([
            'pegawai_id' => $this->dosenPegawai->id,
            'nama_kegiatan' => 'Workshop PEKERTI',
            'peran_id' => $peran->id,
            'tanggal_mulai' => '2026-01-10',
            'tanggal_terbit' => '2026-01-15',
            'masa_berlaku' => '2029-01-15',
            'penyelenggara' => 'LP3M',
        ]);

        // Owner dapat melihat
        $this->actingAs($this->dosenUser, 'api')
            ->getJson("/api/simpeg/kompetensi/sertifikasi/{$sert->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $sert->id);

        $this->actingAs($this->dosenUser, 'api')
            ->getJson("/api/simpeg/kompetensi/tes/{$tes->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $tes->id);

        $this->actingAs($this->dosenUser, 'api')
            ->getJson("/api/simpeg/kompetensi/pelatihan/{$pelatihan->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $pelatihan->id);

        // Pegawai lain tanpa izin manage ditolak (403)
        $this->actingAs($this->otherDosenUser, 'api')
            ->getJson("/api/simpeg/kompetensi/sertifikasi/{$sert->id}")
            ->assertStatus(403);

        // Admin dapat melihat milik siapa saja
        $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/kompetensi/sertifikasi/{$sert->id}")
            ->assertStatus(200);
    }
}
