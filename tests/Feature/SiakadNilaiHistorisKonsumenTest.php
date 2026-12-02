<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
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
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Pembaca nilai harus benar untuk baris KRS historis (kelas_id NULL, mata_kuliah_id terisi)
 * dan nilai impor PDDikti (sumber = 'pddikti', tanpa komponen) tidak boleh dihitung ulang dari komponen kosong.
 */
class SiakadNilaiHistorisKonsumenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Mahasiswa $mahasiswa;
    private MataKuliah $mataKuliah;
    private TahunAkademik $semester1;
    private TahunAkademik $semester2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $role = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);
        $this->admin = User::factory()->create(['username' => 'hist.admin', 'email' => 'hist.admin@test.ac.id']);
        $this->admin->roles()->sync([$role->id]);

        $prodi = ProgramStudi::create(['kode_prodi' => 'IF-HIST', 'nama' => 'Informatika Historis', 'jenjang' => 'S1', 'is_active' => true]);
        $kurikulum = Kurikulum::create(['program_studi_id' => $prodi->id, 'kode' => 'KUR-HIST', 'nama' => 'Kurikulum Historis', 'tahun_berlaku' => 2024, 'is_active' => true]);
        // total_sks 4 (bukan 3) agar pembacaan SKS dari mata kuliah terbukti, bukan dari nilai bawaan.
        $this->mataKuliah = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'HIS-101', 'nama' => 'Algoritma Historis',
            'sks_teori' => 4, 'sks_praktik' => 0, 'total_sks' => 4, 'semester_anjuran' => 1, 'is_active' => true,
        ]);
        $this->semester1 = TahunAkademik::create(['kode' => '20241', 'nama' => '2024/2025 Ganjil', 'tahun_mulai' => 2024, 'tahun_selesai' => 2025, 'semester' => 'ganjil', 'is_active' => false, 'mode_penilaian' => 'konvensional']);
        $this->semester2 = TahunAkademik::create(['kode' => '20251', 'nama' => '2025/2026 Ganjil', 'tahun_mulai' => 2025, 'tahun_selesai' => 2026, 'semester' => 'ganjil', 'is_active' => false, 'mode_penilaian' => 'konvensional']);
        $this->mahasiswa = Mahasiswa::create([
            'program_studi_id' => $prodi->id, 'nim' => '2024009001', 'nama_lengkap' => 'Mahasiswa Historis',
            'angkatan' => 2024, 'status_akademik' => 'aktif',
        ]);
    }

    private function historicalGrade(TahunAkademik $semester, string $huruf, float $mutu, float $akhir, string $sumber = 'pddikti'): NilaiMahasiswa
    {
        $krs = Krs::firstOrCreate(
            ['mahasiswa_id' => $this->mahasiswa->id, 'tahun_akademik_id' => $semester->id],
            ['status' => 'dikunci', 'total_sks_diambil' => 4],
        );
        $detail = KrsDetail::create(['krs_id' => $krs->id, 'kelas_id' => null, 'mata_kuliah_id' => $this->mataKuliah->id, 'status' => 'aktif']);

        return NilaiMahasiswa::create([
            'krs_detail_id' => $detail->id, 'nilai_akhir' => $akhir, 'nilai_huruf' => $huruf,
            'bobot_mutu' => $mutu, 'is_final' => true, 'sumber' => $sumber,
        ]);
    }

    public function test_transkrip_membaca_mata_kuliah_historis_dan_memakai_nilai_terbaik_saat_mengulang(): void
    {
        $this->historicalGrade($this->semester1, 'E', 0.0, 20);
        $this->historicalGrade($this->semester2, 'A', 4.0, 90);

        Passport::actingAs($this->admin);
        $response = $this->getJson('/api/v1/siakad/perkuliahan/transkrip?mahasiswa_id=' . $this->mahasiswa->id)->assertOk();

        $response->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.mahasiswa.program_studi.nama', 'Informatika Historis')
            ->assertJsonPath('data.items.0.kode_mk', 'HIS-101')
            ->assertJsonPath('data.items.0.nama_mk', 'Algoritma Historis')
            ->assertJsonPath('data.items.0.semester', 1)
            ->assertJsonPath('data.items.0.sks', 4)
            ->assertJsonPath('data.items.0.nilai_huruf', 'A')
            ->assertJsonPath('data.ringkasan.total_sks', 4);
        $this->assertSame(4.0, (float) $response->json('data.ringkasan.ipk'));
    }

    public function test_daftar_nilai_dapat_dicari_lewat_mata_kuliah_historis(): void
    {
        $this->historicalGrade($this->semester1, 'B', 3.0, 75);

        Passport::actingAs($this->admin);
        $this->getJson('/api/v1/siakad/perkuliahan/nilai?search=Algoritma&mahasiswa_id=' . $this->mahasiswa->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.krs_detail.mata_kuliah.kode_mk', 'HIS-101');

        $this->getJson('/api/v1/siakad/perkuliahan/nilai?search=TidakAda&mahasiswa_id=' . $this->mahasiswa->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_nilai_pddikti_tidak_dapat_diubah_lewat_update_nilai(): void
    {
        $nilai = $this->historicalGrade($this->semester1, 'B', 3.0, 75);

        Passport::actingAs($this->admin);
        $this->putJson('/api/v1/siakad/perkuliahan/nilai/' . $nilai->id, ['nilai_harian' => 10, 'nilai_uts' => 10, 'nilai_uas' => 10, 'nilai_praktik' => 10])
            ->assertStatus(422);

        $this->assertDatabaseHas('siakad_nilai_mahasiswa', ['id' => $nilai->id, 'nilai_huruf' => 'B', 'nilai_akhir' => 75, 'sumber' => 'pddikti']);
    }

    public function test_nilai_lokal_tetap_dapat_diubah_lewat_update_nilai(): void
    {
        $nilai = $this->historicalGrade($this->semester1, 'B', 3.0, 75, 'lokal');

        Passport::actingAs($this->admin);
        $this->putJson('/api/v1/siakad/perkuliahan/nilai/' . $nilai->id, ['nilai_harian' => 90, 'nilai_uts' => 90, 'nilai_uas' => 90, 'nilai_praktik' => 90])
            ->assertOk();

        $this->assertSame(90.0, (float) $nilai->fresh()->nilai_akhir);
    }

    public function test_koreksi_nilai_pddikti_ditolak_dengan_pesan_yang_jelas(): void
    {
        $nilai = $this->historicalGrade($this->semester1, 'B', 3.0, 75);
        $permission = Permission::firstOrCreate(['slug' => 'siakad.nilai.koreksi.create'], ['name' => 'Ajukan Koreksi Nilai', 'module' => 'siakad', 'action' => 'create']);
        $this->admin->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);

        Passport::actingAs($this->admin);
        $this->postJson('/api/v1/siakad/perkuliahan/nilai-koreksi', [
            'jenis_nilai' => 'konvensional',
            'nilai_mahasiswa_id' => $nilai->id,
            'nilai_baru' => ['nilai_uas' => 90],
            'alasan_koreksi' => 'Percobaan koreksi nilai impor.',
        ])->assertStatus(422)->assertJsonValidationErrors(['nilai_mahasiswa_id']);
    }

    public function test_nilai_tanpa_sumber_eksplisit_default_lokal(): void
    {
        $krs = Krs::create(['mahasiswa_id' => $this->mahasiswa->id, 'tahun_akademik_id' => $this->semester1->id, 'status' => 'dikunci', 'total_sks_diambil' => 4]);
        $detail = KrsDetail::create(['krs_id' => $krs->id, 'kelas_id' => null, 'mata_kuliah_id' => $this->mataKuliah->id, 'status' => 'aktif']);
        $nilai = NilaiMahasiswa::create(['krs_detail_id' => $detail->id, 'nilai_akhir' => 70, 'nilai_huruf' => 'B', 'bobot_mutu' => 3, 'is_final' => true]);

        $this->assertSame('lokal', $nilai->fresh()->sumber);
        $this->assertNull($nilai->fresh()->synced_at);
    }
}
