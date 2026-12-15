<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Cpmk;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MahasiswaStatus;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\Rps;
use App\Models\Siakad\RpsMingguan;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RPS hanya-baca untuk mahasiswa: mata kuliah dari KRS sendiri + RPS berstatus disetujui.
 */
class SiakadRpsMahasiswaTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $userB;

    private TahunAkademik $ta1;

    private TahunAkademik $ta2;

    private MataKuliah $mkDenganRps;

    private MataKuliah $mkTanpaRps;

    private MataKuliah $mkMilikLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $prodi = ProgramStudi::query()->create(['source_id' => 'p-1', 'id_feeder' => 'p-1', 'kode_prodi' => '57402', 'nama' => 'TRPL', 'jenjang' => 'D4', 'is_active' => true]);
        $kurikulum = Kurikulum::create(['program_studi_id' => $prodi->id, 'kode' => 'K1', 'nama' => 'Kurikulum', 'tahun_berlaku' => 2023, 'is_active' => true]);
        $mk = fn (string $kode, string $nama) => MataKuliah::create(['kurikulum_id' => $kurikulum->id, 'kode_mk' => $kode, 'nama' => $nama, 'sks_teori' => 2, 'sks_praktik' => 1, 'total_sks' => 3, 'semester_anjuran' => 1, 'is_active' => true]);
        $this->mkDenganRps = $mk('IF101', 'Algoritma');
        $this->mkTanpaRps = $mk('IF102', 'Basis Data');
        $this->mkMilikLain = $mk('IF103', 'Jaringan');
        $this->ta1 = TahunAkademik::create(['kode' => '20231', 'nama' => '2023/2024 Ganjil', 'semester' => 'ganjil', 'tahun_mulai' => 2023, 'tahun_selesai' => 2024, 'is_active' => false]);
        $this->ta2 = TahunAkademik::create(['kode' => '20232', 'nama' => '2023/2024 Genap', 'semester' => 'genap', 'tahun_mulai' => 2023, 'tahun_selesai' => 2024, 'is_active' => true]);

        $role = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa', 'is_active' => true]);
        $izin = Permission::firstOrCreate(['slug' => 'siakad.krs.read'], ['name' => 'siakad.krs.read', 'module' => 'siakad', 'action' => 'read']);
        $role->permissions()->syncWithoutDetaching([$izin->id]);
        $make = function (string $nim) use ($prodi, $role): array {
            $user = User::create(['username' => $nim, 'email' => "{$nim}@example.test", 'password' => bcrypt('rahasia-123'), 'is_active' => true, 'is_verified' => true]);
            $user->roles()->syncWithoutDetaching([$role->id]);
            $mhs = Mahasiswa::query()->create(['user_id' => $user->id, 'program_studi_id' => $prodi->id, 'nim' => $nim, 'nama_lengkap' => "Mhs {$nim}", 'angkatan' => 2023, 'status' => MahasiswaStatus::AKTIF, 'id_feeder' => "f-{$nim}"]);

            return [$user, $mhs];
        };
        [$this->userA, $mhsA] = $make('B22001');
        [$this->userB, $mhsB] = $make('B22002');

        // Mahasiswa A: dua semester; baris KRS historis tanpa kelas (berbasis mata kuliah).
        $krs1 = Krs::create(['mahasiswa_id' => $mhsA->id, 'tahun_akademik_id' => $this->ta1->id, 'status' => 'dikunci', 'total_sks' => 3]);
        $krs2 = Krs::create(['mahasiswa_id' => $mhsA->id, 'tahun_akademik_id' => $this->ta2->id, 'status' => 'dikunci', 'total_sks' => 3]);
        KrsDetail::create(['krs_id' => $krs1->id, 'mata_kuliah_id' => $this->mkDenganRps->id, 'status' => 'aktif']);
        KrsDetail::create(['krs_id' => $krs2->id, 'mata_kuliah_id' => $this->mkTanpaRps->id, 'status' => 'aktif']);
        // Mahasiswa B mengambil mata kuliah lain.
        $krsB = Krs::create(['mahasiswa_id' => $mhsB->id, 'tahun_akademik_id' => $this->ta1->id, 'status' => 'dikunci', 'total_sks' => 3]);
        KrsDetail::create(['krs_id' => $krsB->id, 'mata_kuliah_id' => $this->mkMilikLain->id, 'status' => 'aktif']);

        Cpmk::query()->create(['mata_kuliah_id' => $this->mkDenganRps->id, 'kode_cpmk' => 'CPMK-1', 'deskripsi' => 'Memahami algoritma dasar']);
        $this->buatRps($this->mkDenganRps, 'disetujui');
        $this->buatRps($this->mkMilikLain, 'disetujui');
    }

    private function buatRps(MataKuliah $mk, string $status): Rps
    {
        $rps = Rps::create(['mata_kuliah_id' => $mk->id, 'kode_rps' => "RPS-{$mk->kode_mk}", 'tahun_ajaran' => '2023/2024', 'semester' => 1, 'deskripsi_singkat' => "Deskripsi {$mk->nama}", 'status' => $status]);
        RpsMingguan::create(['rps_id' => $rps->id, 'minggu_ke' => 2, 'kemampuan_akhir' => 'Mampu membuat percabangan', 'bahan_kajian' => 'Logika', 'topik_materi' => 'Percabangan']);
        RpsMingguan::create(['rps_id' => $rps->id, 'minggu_ke' => 1, 'kemampuan_akhir' => 'Mampu menjelaskan algoritma', 'bahan_kajian' => 'Logika', 'topik_materi' => 'Pengantar']);

        return $rps;
    }

    public function test_student_sees_only_courses_from_own_krs_with_rps_state(): void
    {
        $response = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya')->assertOk();

        // Hanya KRS semester aktif.
        $this->assertSame(['IF102'], collect($response->json('data'))->pluck('mata_kuliah.kode_mk')->all());
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertNull($response->json('data.0.rps'));
        $this->assertSame('TRPL', $response->json('data.0.program_studi_nama'));
        $this->assertSame($this->ta2->id, $response->json('data.0.tahun_akademik_id'));
    }

    public function test_semester_and_search_filters_narrow_the_list(): void
    {
        $semester = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya?tahun_akademik_id='.$this->ta1->id)->assertOk();
        $this->assertSame(['IF101'], collect($semester->json('data'))->pluck('mata_kuliah.kode_mk')->all());
        $this->assertSame('RPS-IF101', $semester->json('data.0.rps.kode_rps'));

        $cari = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya?search=basis')->assertOk();
        $this->assertSame(['IF102'], collect($cari->json('data'))->pluck('mata_kuliah.kode_mk')->all());
    }

    public function test_status_and_sort_filters_work(): void
    {
        $krs = Krs::where('tahun_akademik_id', $this->ta2->id)->firstOrFail();
        KrsDetail::create(['krs_id' => $krs->id, 'mata_kuliah_id' => $this->mkDenganRps->id, 'status' => 'aktif']);

        $tersedia = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya?status_rps=tersedia')->assertOk();
        $this->assertSame(['IF101'], collect($tersedia->json('data'))->pluck('mata_kuliah.kode_mk')->all());

        $urut = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya?sort_by=kode&sort_order=asc')->assertOk();
        $this->assertSame(['IF101', 'IF102'], collect($urut->json('data'))->pluck('mata_kuliah.kode_mk')->all());
    }

    public function test_detail_returns_approved_rps_ordered_by_week_and_is_read_only(): void
    {
        $response = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya/'.$this->mkDenganRps->id)->assertOk();

        $response->assertJsonPath('data.rps.deskripsi_singkat', 'Deskripsi Algoritma')
            ->assertJsonPath('data.cpmk.0.kode_cpmk', 'CPMK-1');
        $this->assertSame([1, 2], collect($response->json('data.mingguan'))->pluck('minggu_ke')->all());
        $this->actingAs($this->userA, 'api')->putJson('/api/v1/siakad/perkuliahan/rps-saya/'.$this->mkDenganRps->id, [])->assertStatus(405);
    }

    public function test_detail_is_denied_for_course_not_in_own_krs(): void
    {
        // Mata kuliah milik mahasiswa B.
        $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya/'.$this->mkMilikLain->id)->assertNotFound();
    }

    public function test_detail_opens_even_when_rps_is_missing_or_draft(): void
    {
        $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya/'.$this->mkTanpaRps->id)
            ->assertOk()->assertJsonPath('data.mata_kuliah.kode_mk', 'IF102')->assertJsonPath('data.rps', null)->assertJsonPath('data.mingguan', []);

        Rps::where('mata_kuliah_id', $this->mkDenganRps->id)->first()->update(['status' => 'draft']);
        $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya/'.$this->mkDenganRps->id)
            ->assertOk()->assertJsonPath('data.rps.status', 'draft');
    }

    public function test_user_without_student_record_gets_not_found(): void
    {
        $other = User::create(['username' => 'staf1', 'email' => 's@example.test', 'password' => bcrypt('rahasia-123'), 'is_active' => true, 'is_verified' => true]);
        $role = Role::firstOrCreate(['slug' => 'mahasiswa']);
        $other->roles()->syncWithoutDetaching([$role->id]);

        $this->actingAs($other, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya')->assertNotFound();
    }

    public function test_user_without_krs_permission_is_forbidden(): void
    {
        $tanpaIzin = User::create(['username' => 'tamu1', 'email' => 't@example.test', 'password' => bcrypt('rahasia-123'), 'is_active' => true, 'is_verified' => true]);
        $peran = Role::firstOrCreate(['slug' => 'tamu'], ['name' => 'Tamu', 'is_active' => true]);
        $tanpaIzin->roles()->syncWithoutDetaching([$peran->id]);

        $this->actingAs($tanpaIzin, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya')->assertForbidden();
        $this->actingAs($tanpaIzin, 'api')->getJson('/api/v1/siakad/perkuliahan/rps-saya/'.$this->mkDenganRps->id)->assertForbidden();
    }
}
