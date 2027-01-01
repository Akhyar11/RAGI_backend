<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Khs;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SiakadMahasiswaScopeTest extends TestCase
{
    use RefreshDatabase;

    protected User $dualRoleMhsUser;
    protected User $otherMhsUser;
    protected User $dosenUser;
    protected User $adminSiakadUser;
    protected User $superadminUser;

    protected Mahasiswa $dualRoleMhs;
    protected Mahasiswa $otherMhs;
    protected Dosen $dosen;

    protected TahunAkademik $taLama;
    protected TahunAkademik $taAngkatan;
    protected TahunAkademik $taAktif;

    protected Krs $krsMilikSendiri;
    protected Krs $krsMahasiswaLain;
    protected NilaiMahasiswa $nilaiMilikSendiri;
    protected NilaiMahasiswa $nilaiMahasiswaLain;
    protected Khs $khsMilikSendiri;
    protected Khs $khsMahasiswaLain;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\RoleSeeder']);
        Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\PermissionSeeder']);

        $roleMhs = Role::where('slug', 'mahasiswa')->firstOrFail();
        $roleMagang = Role::where('slug', 'magang')->firstOrFail();
        $roleAdminLppm = Role::where('slug', 'admin_lppm')->firstOrFail();
        $roleDosen = Role::where('slug', 'dosen')->firstOrFail();
        $roleAdminSiakad = Role::where('slug', 'admin_siakad')->firstOrFail();
        $roleSuperadmin = Role::where('slug', 'superadmin')->firstOrFail();

        $this->dualRoleMhsUser = User::factory()->create(['is_active' => true]);
        $this->dualRoleMhsUser->roles()->attach([
            $roleMhs->id,
            $roleMagang->id,
            $roleAdminLppm->id,
        ]);

        $this->otherMhsUser = User::factory()->create(['is_active' => true]);
        $this->otherMhsUser->roles()->attach($roleMhs->id);

        $this->dosenUser = User::factory()->create(['is_active' => true]);
        $this->dosenUser->roles()->attach($roleDosen->id);

        $this->adminSiakadUser = User::factory()->create(['is_active' => true]);
        $this->adminSiakadUser->roles()->attach($roleAdminSiakad->id);

        $this->superadminUser = User::factory()->create(['is_active' => true]);
        $this->superadminUser->roles()->attach($roleSuperadmin->id);

        $prodi = ProgramStudi::create([
            'kode' => 'TI-SCOPE',
            'kode_prodi' => 'TI-SCOPE',
            'nama' => 'Teknik Informatika',
            'jenjang' => 'S1',
            'is_active' => true,
        ]);

        $this->taLama = TahunAkademik::create([
            'kode' => '20201',
            'nama' => '2020/2021 Ganjil',
            'semester' => 'ganjil',
            'tahun_mulai' => 2020,
            'tahun_selesai' => 2021,
            'is_active' => false,
            'mode_penilaian' => 'semi_obe',
        ]);

        $this->taAngkatan = TahunAkademik::create([
            'kode' => '20231',
            'nama' => '2023/2024 Ganjil',
            'semester' => 'ganjil',
            'tahun_mulai' => 2023,
            'tahun_selesai' => 2024,
            'is_active' => false,
            'mode_penilaian' => 'semi_obe',
        ]);

        $this->taAktif = TahunAkademik::create([
            'kode' => '20261',
            'nama' => '2026/2027 Ganjil',
            'semester' => 'ganjil',
            'tahun_mulai' => 2026,
            'tahun_selesai' => 2027,
            'is_active' => true,
            'mode_penilaian' => 'semi_obe',
        ]);

        $this->dosen = Dosen::create([
            'user_id' => $this->dosenUser->id,
            'program_studi_id' => $prodi->id,
            'nidn' => '0099112233',
            'nama_lengkap' => 'Dosen Wali Uji',
            'is_active' => true,
        ]);

        $this->dualRoleMhs = Mahasiswa::create([
            'user_id' => $this->dualRoleMhsUser->id,
            'program_studi_id' => $prodi->id,
            'dosen_wali_id' => $this->dosen->id,
            'nim' => 'B23058',
            'nama_lengkap' => 'Mahasiswa Dual Role LPPM',
            'angkatan' => 2023,
            'status' => 'A',
        ]);

        $this->otherMhs = Mahasiswa::create([
            'user_id' => $this->otherMhsUser->id,
            'program_studi_id' => $prodi->id,
            'nim' => 'B20001',
            'nama_lengkap' => 'Mahasiswa Lain',
            'angkatan' => 2020,
            'status' => 'A',
        ]);

        $kurikulum = Kurikulum::create([
            'program_studi_id' => $prodi->id,
            'kode' => 'KUR-SCOPE-23',
            'nama' => 'Kurikulum Scope 2023',
            'tahun_berlaku' => 2023,
            'is_active' => true,
        ]);

        $mkA = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id,
            'kode_mk' => 'SCP101',
            'nama' => 'Algoritma Uji',
            'sks_teori' => 3,
            'sks_praktik' => 0,
            'total_sks' => 3,
            'semester' => 1,
            'is_active' => true,
        ]);

        $mkB = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id,
            'kode_mk' => 'SCP102',
            'nama' => 'Basis Data Uji',
            'sks_teori' => 3,
            'sks_praktik' => 0,
            'total_sks' => 3,
            'semester' => 1,
            'is_active' => true,
        ]);

        $kelasAjar = Kelas::create([
            'mata_kuliah_id' => $mkA->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'program_studi_id' => $prodi->id,
            'kode_kelas' => 'SCP101-A',
            'nama_kelas' => 'Kelas Ajar Dosen',
            'kapasitas' => 40,
            'kuota_krs' => 40,
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:30',
            'status' => 'aktif',
            'tipe_sesi' => 'gabungan',
        ]);

        DosenPengampu::create([
            'kelas_id' => $kelasAjar->id,
            'dosen_id' => $this->dosen->id,
            'is_koordinator' => true,
        ]);

        $kelasLain = Kelas::create([
            'mata_kuliah_id' => $mkB->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'program_studi_id' => $prodi->id,
            'kode_kelas' => 'SCP102-A',
            'nama_kelas' => 'Kelas Dosen Lain',
            'kapasitas' => 40,
            'kuota_krs' => 40,
            'hari' => 'Selasa',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:30',
            'status' => 'aktif',
            'tipe_sesi' => 'gabungan',
        ]);

        $this->krsMilikSendiri = Krs::create([
            'mahasiswa_id' => $this->dualRoleMhs->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'total_sks_diambil' => 3,
            'status' => 'disetujui',
        ]);

        $this->krsMahasiswaLain = Krs::create([
            'mahasiswa_id' => $this->otherMhs->id,
            'tahun_akademik_id' => $this->taLama->id,
            'total_sks_diambil' => 3,
            'status' => 'disetujui',
        ]);

        $detailMilikSendiri = KrsDetail::create([
            'krs_id' => $this->krsMilikSendiri->id,
            'kelas_id' => $kelasAjar->id,
            'status' => 'aktif',
        ]);

        $detailMahasiswaLain = KrsDetail::create([
            'krs_id' => $this->krsMahasiswaLain->id,
            'kelas_id' => $kelasLain->id,
            'status' => 'aktif',
        ]);

        $this->nilaiMilikSendiri = NilaiMahasiswa::create([
            'krs_detail_id' => $detailMilikSendiri->id,
            'nilai_akhir' => 88.00,
            'nilai_huruf' => 'A',
            'bobot_mutu' => 4.00,
            'is_final' => true,
            'sumber' => 'lokal',
        ]);

        $this->nilaiMahasiswaLain = NilaiMahasiswa::create([
            'krs_detail_id' => $detailMahasiswaLain->id,
            'nilai_akhir' => 70.00,
            'nilai_huruf' => 'B',
            'bobot_mutu' => 3.00,
            'is_final' => true,
            'sumber' => 'lokal',
        ]);

        $this->khsMilikSendiri = Khs::create([
            'mahasiswa_id' => $this->dualRoleMhs->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'ips' => 4.00,
            'total_sks_semester' => 3,
            'sks_kumulatif' => 3,
            'ipk' => 4.00,
        ]);

        $this->khsMahasiswaLain = Khs::create([
            'mahasiswa_id' => $this->otherMhs->id,
            'tahun_akademik_id' => $this->taLama->id,
            'ips' => 3.00,
            'total_sks_semester' => 3,
            'sks_kumulatif' => 3,
            'ipk' => 3.00,
        ]);
    }

    public function test_mahasiswa_dual_role_admin_lppm_tetap_terscope_pada_data_sendiri(): void
    {
        $this->assertTrue($this->dualRoleMhsUser->isAdmin());
        $this->assertFalse($this->dualRoleMhsUser->hasPermission('siakad.mahasiswa.manage'));

        Passport::actingAs($this->dualRoleMhsUser);

        // 1. KRS hanya milik sendiri, termasuk saat mencoba override mahasiswa_id atau advisees_only
        $krsRes = $this->getJson('/api/v1/siakad/perkuliahan/krs');
        $krsRes->assertStatus(200)
            ->assertJsonStructure(['status', 'data', 'meta'])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->krsMilikSendiri->id);

        $krsOverrideRes = $this->getJson("/api/v1/siakad/perkuliahan/krs?mahasiswa_id={$this->otherMhs->id}&advisees_only=1");
        $krsOverrideRes->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->krsMilikSendiri->id);

        // 2. Nilai hanya milik sendiri, termasuk saat mencoba override mahasiswa_id
        $nilaiRes = $this->getJson('/api/v1/siakad/perkuliahan/nilai');
        $nilaiRes->assertStatus(200)
            ->assertJsonStructure(['status', 'data', 'meta', 'summary'])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->nilaiMilikSendiri->id)
            ->assertJsonPath('summary.mahasiswa.id', $this->dualRoleMhs->id);

        $nilaiOverrideRes = $this->getJson("/api/v1/siakad/perkuliahan/nilai?mahasiswa_id={$this->otherMhs->id}");
        $nilaiOverrideRes->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->nilaiMilikSendiri->id)
            ->assertJsonPath('summary.mahasiswa.id', $this->dualRoleMhs->id);

        // 3. Tahun akademik terfilter ke angkatan (>= 2023) / periode KRS miliknya
        $taRes = $this->getJson('/api/v1/siakad/akademik/tahun-akademik');
        $taRes->assertStatus(200)->assertJsonStructure(['status', 'data']);
        $taIds = collect($taRes->json('data'))->pluck('id')->all();
        $this->assertContains($this->taAngkatan->id, $taIds);
        $this->assertContains($this->taAktif->id, $taIds);
        $this->assertNotContains($this->taLama->id, $taIds);

        $taOverrideRes = $this->getJson("/api/v1/siakad/akademik/tahun-akademik?mahasiswa_id={$this->otherMhs->id}");
        $taOverrideRes->assertStatus(200);
        $this->assertNotContains($this->taLama->id, collect($taOverrideRes->json('data'))->pluck('id')->all());

        // 4. KHS hanya milik sendiri, termasuk saat mencoba override mahasiswa_id
        $khsRes = $this->getJson('/api/v1/siakad/perkuliahan/khs');
        $khsRes->assertStatus(200)
            ->assertJsonStructure(['status', 'data', 'meta'])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->khsMilikSendiri->id);

        $khsOverrideRes = $this->getJson("/api/v1/siakad/perkuliahan/khs?mahasiswa_id={$this->otherMhs->id}");
        $khsOverrideRes->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->khsMilikSendiri->id);
    }

    public function test_superadmin_dan_admin_siakad_tetap_melihat_seluruh_data(): void
    {
        foreach ([$this->superadminUser, $this->adminSiakadUser] as $privilegedUser) {
            Passport::actingAs($privilegedUser);

            $this->getJson('/api/v1/siakad/perkuliahan/krs')
                ->assertStatus(200)
                ->assertJsonPath('meta.total', 2);

            $this->getJson('/api/v1/siakad/perkuliahan/nilai')
                ->assertStatus(200)
                ->assertJsonPath('meta.total', 2);

            $taIds = collect($this->getJson('/api/v1/siakad/akademik/tahun-akademik')->assertStatus(200)->json('data'))
                ->pluck('id')
                ->all();
            $this->assertContains($this->taLama->id, $taIds);
            $this->assertContains($this->taAngkatan->id, $taIds);
            $this->assertContains($this->taAktif->id, $taIds);

            $this->getJson('/api/v1/siakad/perkuliahan/khs')
                ->assertStatus(200)
                ->assertJsonPath('meta.total', 2);

            $this->getJson("/api/v1/siakad/perkuliahan/khs?mahasiswa_id={$this->otherMhs->id}")
                ->assertStatus(200)
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $this->khsMahasiswaLain->id);
        }
    }

    public function test_dosen_tetap_dapat_mengakses_data_sesuai_kewenangannya(): void
    {
        Passport::actingAs($this->dosenUser);

        // Dosen wali melihat KRS bimbingannya dengan advisees_only=1
        $this->getJson('/api/v1/siakad/perkuliahan/krs?advisees_only=1')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->krsMilikSendiri->id);

        // Dosen pengampu melihat nilai pada kelas yang diampunya saja
        $this->getJson('/api/v1/siakad/perkuliahan/nilai')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->nilaiMilikSendiri->id);

        // Dosen tanpa parameter mahasiswa_id tetap melihat seluruh periode tahun akademik
        $taIds = collect($this->getJson('/api/v1/siakad/akademik/tahun-akademik')->assertStatus(200)->json('data'))
            ->pluck('id')
            ->all();
        $this->assertContains($this->taLama->id, $taIds);
        $this->assertContains($this->taAngkatan->id, $taIds);
        $this->assertContains($this->taAktif->id, $taIds);

        // Dosen tetap dapat mengakses endpoint KHS
        $this->getJson("/api/v1/siakad/perkuliahan/khs?mahasiswa_id={$this->dualRoleMhs->id}")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->khsMilikSendiri->id);
    }
}
