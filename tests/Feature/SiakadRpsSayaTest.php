<?php

namespace Tests\Feature;

use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\Rps;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Halaman "RPS Saya": penyaringan dosen terjadi di server, sebelum paginasi.
 */
class SiakadRpsSayaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Dosen $dosen;
    private Dosen $lain;
    private TahunAkademik $ta;
    private ProgramStudi $prodiAsal;
    private ProgramStudi $prodiLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prodiAsal = ProgramStudi::create(['kode_prodi' => 'TI01', 'nama' => 'TI', 'jenjang' => 'D4', 'is_active' => true]);
        $this->prodiLain = ProgramStudi::create(['kode_prodi' => 'TO02', 'nama' => 'TO', 'jenjang' => 'D4', 'is_active' => true]);
        $this->ta = TahunAkademik::create(['kode' => '20261', 'nama' => '2026/2027 Ganjil', 'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true]);

        $this->user = User::factory()->create(['is_active' => true]);
        // Dosen lain dengan ID dosen sama dengan ID user: tidak boleh ikut dianggap milik user
        $this->lain = Dosen::create(['id' => $this->user->id, 'nidn' => '9999', 'nama_lengkap' => 'Dosen Lain']);
        $this->dosen = Dosen::create(['id' => $this->user->id + 100, 'user_id' => $this->user->id, 'nidn' => '1001', 'nama_lengkap' => 'Dosen Saya']);
        DB::table('siakad_admin_prodi')->insert(['user_id' => $this->user->id, 'program_studi_id' => $this->prodiAsal->id, 'jabatan' => 'Dosen', 'is_active' => true]);
        Passport::actingAs($this->user);
    }

    private function penugasan(string $kode, ProgramStudi $prodi, Dosen $dosen): MataKuliah
    {
        $kurikulum = Kurikulum::firstOrCreate(
            ['program_studi_id' => $prodi->id, 'kode' => 'K-' . $prodi->kode_prodi],
            ['nama' => 'Kurikulum', 'tahun_berlaku' => 2026, 'is_active' => true]
        );
        $mk = MataKuliah::create(['kurikulum_id' => $kurikulum->id, 'kode_mk' => $kode, 'nama' => $kode, 'sks_teori' => 2, 'sks_praktik' => 0, 'total_sks' => 2, 'semester_anjuran' => 1, 'is_active' => true]);
        DistribusiMengajar::create(['mata_kuliah_id' => $mk->id, 'program_studi_id' => $prodi->id, 'kurikulum_id' => $kurikulum->id, 'tahun_akademik_id' => $this->ta->id, 'semester' => 1, 'dosen_anggota_ids' => [$dosen->id]]);

        return $mk;
    }

    public function test_saya_disaring_sebelum_paginasi_dan_lintas_prodi(): void
    {
        $this->penugasan('MILIK-1', $this->prodiAsal, $this->dosen);
        $this->penugasan('ORANG-1', $this->prodiAsal, $this->lain);
        $this->penugasan('ORANG-2', $this->prodiAsal, $this->lain);
        $this->penugasan('MILIK-2', $this->prodiLain, $this->dosen);

        $res = $this->getJson('/api/v1/siakad/obe/rps?saya=1&per_page=2&sort_by=id&sort_order=asc')->assertOk();

        $res->assertJsonPath('meta.total', 2);
        $this->assertSame(['MILIK-1', 'MILIK-2'], array_column(array_column($res->json('data'), 'mata_kuliah'), 'kode_mk'));
    }

    public function test_saya_menampilkan_tim_rps_sesuai_urutan(): void
    {
        $mk = $this->penugasan('TIM-1', $this->prodiAsal, $this->lain);
        $this->penugasan('TANPA-TIM', $this->prodiAsal, $this->dosen);
        Rps::create(['mata_kuliah_id' => $mk->id, 'tahun_ajaran' => '2026/2027', 'status' => 'draft', 'dosen_anggota_ids' => [$this->lain->id, $this->dosen->id]]);

        $rows = collect($this->getJson('/api/v1/siakad/obe/rps?saya=1')->assertOk()->json('data'))->keyBy('mata_kuliah.kode_mk');

        $this->assertSame([$this->lain->id, $this->dosen->id], array_column($rows['TIM-1']['tim_rps'], 'id'));
        $this->assertSame([], $rows['TANPA-TIM']['tim_rps']);
    }

    public function test_saya_diurutkan_per_prodi(): void
    {
        $this->penugasan('A-1', $this->prodiAsal, $this->dosen);
        $this->penugasan('B-1', $this->prodiLain, $this->dosen);
        $this->penugasan('A-2', $this->prodiAsal, $this->dosen);

        $res = $this->getJson('/api/v1/siakad/obe/rps?saya=1&sort_by=id&sort_order=desc')->assertOk();

        $this->assertSame(['A-2', 'A-1', 'B-1'], array_column(array_column($res->json('data'), 'mata_kuliah'), 'kode_mk'));
    }

    public function test_saya_memakai_rps_tahun_ajaran_yang_sama(): void
    {
        $lama = $this->penugasan('MK-LAMA', $this->prodiAsal, $this->dosen);
        $kini = $this->penugasan('MK-KINI', $this->prodiAsal, $this->dosen);
        Rps::create(['mata_kuliah_id' => $lama->id, 'tahun_ajaran' => '2025/2026', 'status' => 'disetujui']);
        $rps = Rps::create(['mata_kuliah_id' => $kini->id, 'tahun_ajaran' => '2026/2027', 'status' => 'draft']);
        Rps::create(['mata_kuliah_id' => $kini->id, 'tahun_ajaran' => '2025/2026', 'status' => 'disetujui']);

        $rows = collect($this->getJson('/api/v1/siakad/obe/rps?saya=1')->assertOk()->json('data'))->keyBy('mata_kuliah_id');

        $this->assertFalse($rows[$lama->id]['has_rps']);
        $this->assertSame($rps->id, $rows[$kini->id]['id']);
    }

    public function test_saya_kosong_untuk_akun_tanpa_data_dosen(): void
    {
        $this->penugasan('MILIK-1', $this->prodiAsal, $this->dosen);
        Passport::actingAs(User::factory()->create(['is_active' => true]));

        $this->getJson('/api/v1/siakad/obe/rps?saya=1')->assertOk()->assertJsonPath('data', []);
    }
}
