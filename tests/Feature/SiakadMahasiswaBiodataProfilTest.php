<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MahasiswaStatus;
use App\Models\Siakad\ProgramStudi;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\IAM\SiakadMahasiswaIntegrationSyncService;
use App\Services\Spmb\SpmbKonversiService;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Database\Seeders\SiakadRefBiodataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Biodata mahasiswa lengkap (keluarga, KPS, kebutuhan khusus): profil mandiri, referensi, sync Feeder, data SPMB.
 */
class SiakadMahasiswaBiodataProfilTest extends TestCase
{
    use RefreshDatabase;

    private ProgramStudi $prodi;
    private User $userA;
    private User $userB;
    private Mahasiswa $mhsA;
    private Mahasiswa $mhsB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        $this->seed(SiakadRefBiodataSeeder::class);
        $this->prodi = ProgramStudi::query()->create([
            'source_id' => 'ed1245dd-0afa-4f4b-aff3-965b8a2626e7', 'id_feeder' => 'ed1245dd-0afa-4f4b-aff3-965b8a2626e7',
            'kode_prodi' => '57402', 'nama' => 'Teknologi Rekayasa Perangkat Lunak', 'jenjang' => 'D4', 'is_active' => true,
        ]);
        [$this->userA, $this->mhsA] = $this->student('B22001', 'a@example.test');
        [$this->userB, $this->mhsB] = $this->student('B22002', 'b@example.test');
    }

    /** @return array{0: User, 1: Mahasiswa} */
    private function student(string $nim, string $email): array
    {
        $user = User::create(['username' => $nim, 'email' => $email, 'password' => bcrypt('rahasia-123'), 'is_active' => true, 'is_verified' => true]);
        // Mahasiswa sungguhan selalu punya role; tanpa role, pengguna ber-ID 1 dianggap superadmin (fallback bootstrap).
        $user->roles()->syncWithoutDetaching([Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa', 'is_active' => true])->id]);
        $mhs = Mahasiswa::query()->create([
            'user_id' => $user->id, 'program_studi_id' => $this->prodi->id, 'nim' => $nim, 'nama_lengkap' => "Mahasiswa {$nim}",
            'angkatan' => 2023, 'status' => MahasiswaStatus::AKTIF, 'id_feeder' => 'feeder-' . $nim,
        ]);

        return [$user, $mhs];
    }

    public function test_student_reads_own_profile_with_new_fields_and_a_reference_list(): void
    {
        $this->mhsA->update(['nomor_kk' => '3309170804110075', 'pekerjaan_ayah' => 'Petani', 'kebutuhan_khusus_ayah' => 32]);

        $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/mahasiswa/profil')
            ->assertOk()
            ->assertJsonPath('data.nim', 'B22001')
            ->assertJsonPath('data.nomor_kk', '3309170804110075')
            ->assertJsonPath('data.pekerjaan_ayah', 'Petani')
            ->assertJsonPath('data.kebutuhan_khusus_ayah', 32)
            ->assertJsonPath('data.penerima_kps', false);

        $ref = $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/mahasiswa/profil/referensi')->assertOk();
        foreach (['pendidikan', 'pekerjaan', 'penghasilan', 'kebutuhan_khusus', 'jenis_tinggal', 'alat_transportasi', 'agama'] as $tipe) {
            $this->assertNotEmpty($ref->json("data.{$tipe}"), "referensi {$tipe} harus terisi");
        }
        $this->assertSame(16, count($ref->json('data.kebutuhan_khusus')));
        $this->assertSame(1, $ref->json('data.kebutuhan_khusus.0.nilai'));
    }

    public function test_student_cannot_read_or_change_another_students_profile_via_mahasiswa_id(): void
    {
        $this->actingAs($this->userA, 'api')->getJson('/api/v1/siakad/mahasiswa/profil?mahasiswa_id=' . $this->mhsB->id)->assertForbidden();
        $this->actingAs($this->userA, 'api')->putJson('/api/v1/siakad/mahasiswa/profil', ['mahasiswa_id' => $this->mhsB->id, 'nomor_kk' => '999'])->assertForbidden();

        $this->assertNull($this->mhsB->fresh()->nomor_kk);
    }

    public function test_manager_with_permission_can_open_another_students_profile(): void
    {
        $admin = User::create(['username' => 'admin_akademik', 'email' => 'adm@example.test', 'password' => bcrypt('rahasia-123'), 'is_active' => true, 'is_verified' => true]);
        $admin->roles()->syncWithoutDetaching([Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin', 'is_active' => true])->id]);

        $this->actingAs($admin, 'api')->getJson('/api/v1/siakad/mahasiswa/profil?mahasiswa_id=' . $this->mhsB->id)
            ->assertOk()->assertJsonPath('data.nim', 'B22002');
    }

    public function test_student_updates_family_data_and_the_change_is_audited(): void
    {
        $this->actingAs($this->userA, 'api')->putJson('/api/v1/siakad/mahasiswa/profil', [
            'nomor_kk' => '3309170804110075',
            'handphone' => '085865833448',
            'penerima_kps' => true,
            'nomor_kps' => 'KPS-001',
            'tanggal_lahir_ayah' => '1999-11-30',
            'pendidikan_ayah' => 'SMA / sederajat',
            'pekerjaan_ayah' => 'Petani',
            'penghasilan_ayah' => 'Rp. 1,000,000 - Rp. 1,999,999',
            'nama_wali' => 'HADI SUYAMTO',
            'pekerjaan_wali' => 'Petani',
            'kebutuhan_khusus_mahasiswa' => 2304, // H + K
        ])->assertOk();

        $fresh = $this->mhsA->fresh();
        $this->assertSame('3309170804110075', $fresh->nomor_kk);
        $this->assertTrue($fresh->penerima_kps);
        $this->assertSame('1999-11-30', $fresh->tanggal_lahir_ayah->toDateString());
        $this->assertSame('SMA / sederajat', $fresh->pendidikan_ayah);
        $this->assertSame(2304, $fresh->kebutuhan_khusus_mahasiswa);
        $this->assertGreaterThanOrEqual(1, DB::table('core_audit_logs')->where('table_name', 'siakad_mahasiswa')->where('record_id', $this->mhsA->id)->where('action', 'update')->count());
    }

    public function test_unknown_special_need_bit_and_invalid_values_are_rejected(): void
    {
        $this->actingAs($this->userA, 'api')->putJson('/api/v1/siakad/mahasiswa/profil', ['kebutuhan_khusus_ibu' => 65536])
            ->assertStatus(422)->assertJsonValidationErrors(['kebutuhan_khusus_ibu']);
        $this->actingAs($this->userA, 'api')->putJson('/api/v1/siakad/mahasiswa/profil', ['kebutuhan_khusus_ayah' => -1, 'tanggal_lahir_ibu' => 'bukan-tanggal'])
            ->assertStatus(422)->assertJsonValidationErrors(['kebutuhan_khusus_ayah', 'tanggal_lahir_ibu']);
    }

    public function test_feeder_biodata_sync_fills_family_fields_without_overwriting_with_blanks(): void
    {
        $this->mhsA->update(['pekerjaan_ibu' => 'Karyawan Swasta', 'nomor_kps' => 'LAMA-1']);
        app(IamApiIntegrationSeeder::class)->run();
        $integration = IamApiIntegration::where('key', 'siakad_mahasiswa')->firstOrFail();
        $integration->update(['source_type' => 'pddikti', 'url_api' => null, 'token' => null]);
        SystemSetting::set('feeder_url', 'https://feeder.example.test/ws/live2.php');
        SystemSetting::set('feeder_username', 'kampus-test');
        SystemSetting::set('feeder_password', 'credential-is-stored-centrally');
        config(['iam.sso.mahasiswa_default_password' => null]);

        $list = ['id_mahasiswa' => 'feeder-B22001', 'id_registrasi_mahasiswa' => '2b3e748a-cd21-472a-a787-c2cda13809fb', 'id_prodi' => $this->prodi->id_feeder,
            'nim' => 'B22001', 'nama_mahasiswa' => 'Mahasiswa B22001', 'id_periode' => '20231', 'id_status_mahasiswa' => 'A', 'nama_status_mahasiswa' => 'Aktif'];
        $bio = ['id_mahasiswa' => '5aaf7ed8-74c9-46db-b9c3-13cafd5a2eab', 'handphone' => '085865833448', 'penerima_kps' => '1', 'nomor_kps' => '',
            'nama_ayah' => 'HADI SUYAMTO', 'tanggal_lahir_ayah' => '1999-11-30', 'nama_pendidikan_ayah' => 'SMA / sederajat',
            'nama_pekerjaan_ayah' => 'Petani', 'nama_penghasilan_ayah' => 'Rp. 1,000,000 - Rp. 1,999,999',
            'nama_pekerjaan_ibu' => '', 'nama_pendidikan_wali' => 'SMP / sederajat',
            'id_kebutuhan_khusus_mahasiswa' => 0, 'id_kebutuhan_khusus_ayah' => 32, 'id_kebutuhan_khusus_ibu' => 2304];
        $this->mhsA->update(['id_feeder' => $bio['id_mahasiswa'], 'id_feeder_biodata' => $bio['id_mahasiswa']]);
        $list['id_mahasiswa'] = $bio['id_mahasiswa'];
        Http::fake([
            'https://feeder.example.test/ws/live2.php' => function (Request $request) use ($list, $bio) {
                return match (json_decode($request->body(), true)['act'] ?? null) {
                    'GetToken' => Http::response(['error_code' => 0, 'data' => ['token' => 't']], 200),
                    'GetCountMahasiswa' => Http::response(['error_code' => 0, 'data' => 1], 200),
                    'GetCountBiodataMahasiswa' => Http::response(['error_code' => 0, 'data' => 1], 200),
                    'GetListMahasiswa' => Http::response(['error_code' => 0, 'data' => [$list]], 200),
                    'GetBiodataMahasiswa' => Http::response(['error_code' => 0, 'data' => [$bio]], 200),
                    default => Http::response(['error_code' => 0, 'data' => []], 200),
                };
            },
        ]);

        app(SiakadMahasiswaIntegrationSyncService::class)->syncPddikti($integration);

        $m = $this->mhsA->fresh();
        $this->assertSame('085865833448', $m->handphone);
        $this->assertTrue($m->penerima_kps);
        $this->assertSame('LAMA-1', $m->nomor_kps, 'nomor KPS kosong dari Feeder tidak menimpa data lokal');
        $this->assertSame('Karyawan Swasta', $m->pekerjaan_ibu, 'pekerjaan kosong dari Feeder tidak menimpa data lokal');
        $this->assertSame('HADI SUYAMTO', $m->nama_ayah);
        $this->assertSame('1999-11-30', $m->tanggal_lahir_ayah->toDateString());
        $this->assertSame('SMA / sederajat', $m->pendidikan_ayah);
        $this->assertSame('Petani', $m->pekerjaan_ayah);
        $this->assertSame('SMP / sederajat', $m->pendidikan_wali);
        $this->assertSame(0, $m->kebutuhan_khusus_mahasiswa);
        $this->assertSame(32, $m->kebutuhan_khusus_ayah);
        $this->assertSame(2304, $m->kebutuhan_khusus_ibu);
    }

    public function test_spmb_biodata_is_copied_only_into_empty_fields(): void
    {
        $pendaftaran = (new PendaftaranCalonMhs())->forceFill([
            'agama' => 'Islam', 'no_hp' => '0812', 'provinsi' => 'Jawa Tengah', 'kota_kabupaten' => 'Boyolali', 'kecamatan' => 'Kemusu',
            'nama_ayah' => 'HADI', 'pekerjaan_ayah' => 'Petani', 'penghasilan_ortu' => 'Rp. 1,000,000 - Rp. 1,999,999',
            'nama_ibu' => 'MARSINI', 'pekerjaan_ibu' => '  ', 'nama_wali' => null,
        ]);
        $helper = new \ReflectionMethod(SpmbKonversiService::class, 'biodataDariPendaftaran');
        $helper->setAccessible(true);

        $data = $helper->invoke(app(SpmbKonversiService::class), $pendaftaran);

        $this->assertSame('HADI', $data['nama_ayah']);
        $this->assertSame('Petani', $data['pekerjaan_ayah']);
        $this->assertSame('MARSINI', $data['nama_ibu_kandung']);
        $this->assertSame('Boyolali', $data['kota']);
        $this->assertSame('Rp. 1,000,000 - Rp. 1,999,999', $data['penghasilan_ayah']);
        $this->assertArrayNotHasKey('pekerjaan_ibu', $data, 'teks kosong dibuang');
        $this->assertArrayNotHasKey('nama_wali', $data);
    }

    public function test_student_downloads_own_transcript_pdf_and_it_is_audited(): void
    {
        $response = $this->actingAs($this->userA, 'api')->get('/api/v1/siakad/perkuliahan/transkrip/pdf');

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Transkrip_B22001.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(1, DB::table('core_audit_logs')->where('table_name', 'siakad_mahasiswa')->where('record_id', $this->mhsA->id)->where('action', 'export')->count());
    }

    public function test_profile_reference_list_requires_own_profile_or_manage_permission(): void
    {
        $outsider = User::create(['username' => 'bukan_mhs', 'email' => 'x@example.test', 'password' => bcrypt('rahasia-123'), 'is_active' => true, 'is_verified' => true]);
        $outsider->roles()->syncWithoutDetaching([Role::firstOrCreate(['slug' => 'tamu'], ['name' => 'Tamu', 'is_active' => true])->id]);

        $this->actingAs($outsider, 'api')->getJson('/api/v1/siakad/mahasiswa/profil/referensi')->assertForbidden();
    }
}
