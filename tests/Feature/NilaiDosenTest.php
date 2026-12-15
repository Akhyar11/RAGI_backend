<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Siakad\Cpmk;
use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\Rps;
use App\Models\Siakad\RpsMingguan;
use App\Models\Siakad\SubCpmk;
use App\Models\Siakad\TahunAkademik;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Passport\Passport;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class NilaiDosenTest extends TestCase
{
    use RefreshDatabase;

    private DistribusiMengajar $distribusi;

    private MasterKelas $kelasA;

    private MasterKelas $kelasB;

    private KrsDetail $peserta;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $baca = Permission::firstOrCreate(['slug' => 'siakad.nilai.read'], ['name' => 'Lihat Nilai', 'module' => 'siakad', 'action' => 'read']);
        Role::whereIn('slug', ['dosen', 'mahasiswa'])->get()->each(fn ($r) => $r->permissions()->syncWithoutDetaching([$baca->id]));

        $prodi = ProgramStudi::create(['kode_prodi' => 'MI', 'nama' => 'RMIK', 'jenjang' => 'D4', 'is_active' => true]);
        $kurikulum = Kurikulum::create(['program_studi_id' => $prodi->id, 'kode' => 'K26', 'nama' => 'K26', 'tahun_berlaku' => 2026, 'is_active' => true]);
        $ta = TahunAkademik::create(['kode' => '20261', 'nama' => '2026/2027 Ganjil', 'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true, 'mode_penilaian' => 'persentase']);
        $mk = MataKuliah::create(['kurikulum_id' => $kurikulum->id, 'kode_mk' => 'MIK34203', 'nama' => 'Keamanan Data', 'total_sks' => 2, 'sks_teori' => 1, 'sks_praktik' => 1, 'semester_anjuran' => 1]);

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::where('slug', 'dosen')->firstOrFail()->id);
        $dosen = Dosen::create(['user_id' => $user->id, 'program_studi_id' => $prodi->id, 'nama_lengkap' => 'Dosen Anggota', 'nidn' => '0600000001']);
        $lain = Dosen::create(['program_studi_id' => $prodi->id, 'nama_lengkap' => 'Koordinator', 'nidn' => '0600000002']);

        $this->kelasA = MasterKelas::create(['program_studi_id' => $prodi->id, 'nama_kelas' => '26A', 'tahun_angkatan' => 2026]);
        $this->kelasB = MasterKelas::create(['program_studi_id' => $prodi->id, 'nama_kelas' => '26B', 'tahun_angkatan' => 2026]);
        $this->distribusi = DistribusiMengajar::create([
            'program_studi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id, 'kurikulum_id' => $kurikulum->id,
            'mata_kuliah_id' => $mk->id, 'semester' => 1, 'dosen_koordinator_id' => $lain->id,
            'dosen_anggota_ids' => [$dosen->id], 'kelas_ids' => [$this->kelasA->id, $this->kelasB->id],
            'dosen_anggota_details' => [['dosen_id' => $dosen->id, 'kelas_ids' => [$this->kelasA->id]]],
        ]);

        $cpmk = Cpmk::create(['mata_kuliah_id' => $mk->id, 'kode_cpmk' => 'CPMK042', 'deskripsi' => 'x', 'bobot_persentase' => 100]);
        $sub = SubCpmk::create(['cpmk_id' => $cpmk->id, 'kode_sub_cpmk' => 'S1', 'deskripsi' => 'x']);
        $rps = Rps::create(['mata_kuliah_id' => $mk->id, 'tahun_ajaran' => '2026/2027', 'semester' => 1]);
        foreach ([1 => 40, 2 => 60, 3 => 0] as $minggu => $bobot) {
            RpsMingguan::create(['rps_id' => $rps->id, 'sub_cpmk_id' => $sub->id, 'minggu_ke' => $minggu, 'kemampuan_akhir' => 'x', 'bahan_kajian' => 'x', 'bentuk_metode' => 'x', 'estimasi_waktu' => '100', 'teknik_penilaian' => "Teknik {$minggu}", 'bobot_penilaian' => $bobot]);
        }

        $mhs = Mahasiswa::create(['program_studi_id' => $prodi->id, 'nim' => 'M001', 'angkatan' => 2026, 'nama_lengkap' => '=1+1']);
        $krs = Krs::create(['mahasiswa_id' => $mhs->id, 'tahun_akademik_id' => $ta->id, 'status' => 'disetujui']);
        $this->peserta = KrsDetail::create(['krs_id' => $krs->id, 'mata_kuliah_id' => $mk->id, 'master_kelas_id' => $this->kelasA->id, 'status' => 'aktif']);

        Passport::actingAs($user);
        $this->url = "/api/v1/siakad/obe/nilai-dosen/{$this->distribusi->id}/kelas";
    }

    private function simpan(array $skor, bool $final = false)
    {
        return $this->putJson("{$this->url}/{$this->kelasA->id}", [
            'is_final' => $final,
            'grades' => [['krs_detail_id' => $this->peserta->id, 'scores' => $skor]],
        ]);
    }

    public function test_dosen_anggota_hanya_melihat_kelasnya(): void
    {
        $this->getJson($this->url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.jumlah_peserta', 1);
        $this->getJson("{$this->url}/{$this->kelasB->id}")->assertForbidden();
    }

    public function test_anggota_tim_rps_boleh_menilai_semua_kelas_tahun_itu(): void
    {
        $dosenId = Dosen::where('nidn', '0600000001')->value('id');
        $rps = Rps::where('mata_kuliah_id', $this->distribusi->mata_kuliah_id)->firstOrFail();
        $rps->update(['dosen_anggota_ids' => [$dosenId]]);

        $this->getJson($this->url)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("{$this->url}/{$this->kelasB->id}")->assertOk();

        // Tim RPS tahun ajaran lain tidak memberi hak.
        $rps->update(['tahun_ajaran' => '2025/2026']);
        $this->getJson("{$this->url}/{$this->kelasB->id}")->assertForbidden();
    }

    public function test_kolom_mengikuti_rps_dan_nilai_akhir_dihitung(): void
    {
        $data = $this->getJson("{$this->url}/{$this->kelasA->id}")->assertOk()->json('data');
        $this->assertTrue($data['bobot_lengkap']);
        $this->assertCount(3, $data['komponen']);
        [$satu, $dua] = array_column($data['komponen'], 'id');

        $this->simpan([$satu => 80, $dua => 90])->assertOk();
        $this->assertDatabaseHas('siakad_nilai_mahasiswa', ['krs_detail_id' => $this->peserta->id, 'nilai_akhir' => 86, 'is_final' => 0]);

        // Sel yang dikosongkan dihapus, sel lain tetap.
        $this->simpan([$dua => null])->assertOk();
        $this->assertDatabaseHas('siakad_nilai_mahasiswa', ['krs_detail_id' => $this->peserta->id, 'nilai_akhir' => 32]);
        $this->simpan([$satu => 101])->assertUnprocessable();
    }

    public function test_final_tidak_bisa_diubah_atau_dikosongkan(): void
    {
        $kolom = $this->getJson("{$this->url}/{$this->kelasA->id}")->json('data.komponen.0.id');
        $this->simpan([$kolom => 80], true)->assertOk();
        $this->simpan([$kolom => 10])->assertOk();
        $this->deleteJson("{$this->url}/{$this->kelasA->id}")->assertOk();
        $this->assertDatabaseHas('siakad_nilai_komponen_mhs', ['nilai_angka' => 80]);
        $this->assertDatabaseHas('siakad_nilai_mahasiswa', ['nilai_akhir' => 32, 'is_final' => 1]);
    }

    public function test_publikasi_tidak_menghapus_nilai_dari_sumber_lain(): void
    {
        NilaiMahasiswa::create(['krs_detail_id' => $this->peserta->id, 'nilai_akhir' => 77, 'sumber' => 'lokal']);

        $this->simpan([], true)->assertOk();

        $this->assertDatabaseHas('siakad_nilai_mahasiswa', ['krs_detail_id' => $this->peserta->id, 'nilai_akhir' => 77, 'is_final' => 0]);
    }

    public function test_mahasiswa_melihat_rincian_indikator_miliknya_setelah_final(): void
    {
        $kolom = $this->getJson("{$this->url}/{$this->kelasA->id}")->json('data.komponen.0.id');
        $this->simpan([$kolom => 80])->assertOk();

        $pemilik = User::factory()->create(['is_active' => true]);
        $pemilik->roles()->attach(Role::where('slug', 'mahasiswa')->firstOrFail()->id);
        $this->peserta->krs->mahasiswa->update(['user_id' => $pemilik->id]);
        $alamat = "/api/v1/siakad/perkuliahan/transkrip/detail/{$this->peserta->id}";

        Passport::actingAs($pemilik);
        $this->getJson($alamat)->assertOk()
            ->assertJsonPath('data.final', false)
            ->assertJsonPath('data.nilai_huruf', null)
            ->assertJsonPath('data.rincian.0.nilai', 80);
        $this->getJson('/api/v1/siakad/perkuliahan/transkrip')->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.berlangsung.0.krs_detail_id', $this->peserta->id)
            ->assertJsonPath('data.berlangsung.0.ada_nilai', true);

        NilaiMahasiswa::where('krs_detail_id', $this->peserta->id)->update(['is_final' => true]);
        $this->getJson($alamat)->assertOk()
            ->assertJsonCount(3, 'data.rincian')
            ->assertJsonPath('data.rincian.0.nilai', 80)
            ->assertJsonPath('data.rincian.0.teknik', 'Teknik 1');

        $lain = User::factory()->create(['is_active' => true]);
        $lain->roles()->attach(Role::where('slug', 'mahasiswa')->firstOrFail()->id);
        Passport::actingAs($lain);
        $this->getJson($alamat)->assertNotFound();
        // Mahasiswa punya izin baca, tetapi tidak mengampu kelas.
        $this->getJson("{$this->url}/{$this->kelasA->id}")->assertForbidden();

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->getJson($alamat)->assertForbidden();
    }

    public function test_krs_tanpa_kelas_tetap_menampilkan_mata_kuliah_dan_dosen(): void
    {
        $this->distribusi->update(['dosen_anggota_details' => [['dosen_id' => 1, 'dosen_nama' => 'Dosen Pengampu A', 'kelas_ids' => [$this->kelasA->id]]]]);
        $pemilik = User::factory()->create(['is_active' => true]);
        $this->peserta->krs->mahasiswa->update(['user_id' => $pemilik->id]);
        Passport::actingAs($pemilik);

        $this->getJson('/api/v1/siakad/perkuliahan/krs/active')->assertOk()
            ->assertJsonPath('data.krs.krs_details.0.mata_kuliah.kode_mk', 'MIK34203')
            ->assertJsonPath('data.krs.krs_details.0.master_kelas.nama_kelas', '26A')
            ->assertJsonPath('data.krs.krs_details.0.dosen_nama', 'Dosen Pengampu A');
    }

    public function test_template_diisi_lalu_diupload_dan_dikosongkan(): void
    {
        $isi = $this->get("{$this->url}/{$this->kelasA->id}/template")->assertOk()->streamedContent();
        $berkas = tempnam(sys_get_temp_dir(), 'nilai').'.xlsx';
        file_put_contents($berkas, $isi);
        $buku = IOFactory::load($berkas);
        $lembar = $buku->getActiveSheet();
        $this->assertSame('M001', (string) $lembar->getCell('A11')->getValue());
        $this->assertSame('s', $lembar->getCell('B11')->getDataType());
        $this->assertNull($lembar->getCell('C1')->getValue());
        $lembar->setCellValue('C11', 100)->setCellValue('D11', '75,5');
        $akhir = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($lembar->getHighestColumn()) - 1);
        $this->assertStringStartsWith('=0+N(C11)*(N(C10)/100)', (string) $lembar->getCell($akhir.'11')->getValue());
        IOFactory::createWriter($buku, 'Xlsx')->save($berkas);

        $this->post("{$this->url}/{$this->kelasA->id}/upload", ['file' => new UploadedFile($berkas, 'n.xlsx', null, null, true)], ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseHas('siakad_nilai_mahasiswa', ['krs_detail_id' => $this->peserta->id, 'nilai_akhir' => 85.3]);
        $this->get("{$this->url}/{$this->kelasA->id}/export")->assertOk();

        $this->deleteJson("{$this->url}/{$this->kelasA->id}")->assertOk();
        $this->assertDatabaseCount('siakad_nilai_komponen_mhs', 0);
        $this->assertDatabaseMissing('siakad_nilai_mahasiswa', ['krs_detail_id' => $this->peserta->id]);
        unlink($berkas);
    }
}
