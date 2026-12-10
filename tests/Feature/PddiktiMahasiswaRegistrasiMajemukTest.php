<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MahasiswaRegistrasi;
use App\Models\Siakad\ProgramStudi;
use App\Models\SystemSetting;
use App\Services\IAM\SiakadMahasiswaIntegrationSyncService;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Satu orang dengan beberapa registrasi Feeder (mutasi D3, alih bentuk D4, NIM sama): semua registrasi tersimpan,
 * data mahasiswa mengikuti registrasi terbaru, apa pun urutan baris dari Feeder.
 */
class PddiktiMahasiswaRegistrasiMajemukTest extends TestCase
{
    use RefreshDatabase;

    private const PERSON = '5aaf7ed8-74c9-46db-b9c3-13cafd5a2eab';
    private const REG_D3 = 'c1014466-6277-40f8-bb10-a4926f52c7c2';
    private const REG_D4 = '2b3e748a-cd21-472a-a787-c2cda13809fb';

    private ProgramStudi $d3;
    private ProgramStudi $d4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->d3 = $this->prodi('ccb3e926-3e3d-4541-8ff0-c82d16eed576', '57401', 'Sistem Informasi', 'D3');
        $this->d4 = $this->prodi('ed1245dd-0afa-4f4b-aff3-965b8a2626e7', '57402', 'Teknologi Rekayasa Perangkat Lunak', 'D4');
        config(['iam.sso.mahasiswa_default_password' => null]);
    }

    private function prodi(string $uuid, string $kode, string $nama, string $jenjang): ProgramStudi
    {
        return ProgramStudi::query()->create([
            'source_id' => $uuid, 'id_feeder' => $uuid, 'kode_prodi' => $kode, 'nama' => $nama, 'jenjang' => $jenjang, 'is_active' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function row(string $reg, string $prodiUuid, string $period, string $statusId, string $statusName): array
    {
        return [
            'id_mahasiswa' => self::PERSON, 'id_registrasi_mahasiswa' => $reg, 'id_prodi' => $prodiUuid, 'nim' => 'B22001',
            'nama_mahasiswa' => 'MAHASISWA DUA REGISTRASI', 'jenis_kelamin' => 'P', 'id_periode' => $period,
            'id_status_mahasiswa' => $statusId, 'nama_status_mahasiswa' => $statusName,
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function sync(array $rows): array
    {
        app(IamApiIntegrationSeeder::class)->run();
        $integration = IamApiIntegration::where('key', 'siakad_mahasiswa')->firstOrFail();
        $integration->update(['source_type' => 'pddikti', 'url_api' => null, 'token' => null]);
        SystemSetting::set('feeder_url', 'https://feeder.example.test/ws/live2.php');
        SystemSetting::set('feeder_username', 'kampus-test');
        SystemSetting::set('feeder_password', 'credential-is-stored-centrally');
        Http::fake([
            'https://feeder.example.test/ws/live2.php' => function (Request $request) use ($rows) {
                return match (json_decode($request->body(), true)['act'] ?? null) {
                    'GetToken' => Http::response(['error_code' => 0, 'data' => ['token' => 't']], 200),
                    'GetCountMahasiswa' => Http::response(['error_code' => 0, 'data' => count($rows)], 200),
                    'GetCountBiodataMahasiswa' => Http::response(['error_code' => 0, 'data' => 0], 200),
                    'GetListMahasiswa' => Http::response(['error_code' => 0, 'data' => $rows], 200),
                    default => Http::response(['error_code' => 0, 'data' => []], 200),
                };
            },
        ]);

        return app(SiakadMahasiswaIntegrationSyncService::class)->syncPddikti($integration);
    }

    private function assertBothRegistrationsStoredWithD4AsPrimary(array $result): void
    {
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(2, $result['registrations_synced']);
        $this->assertSame(1, Mahasiswa::query()->where('nim', 'B22001')->count());

        $student = Mahasiswa::query()->where('nim', 'B22001')->firstOrFail();
        $this->assertSame(self::REG_D4, $student->id_feeder_riwayat);
        $this->assertSame($this->d4->id, $student->program_studi_id);
        $this->assertSame(2023, $student->angkatan);

        $registrations = MahasiswaRegistrasi::query()->where('mahasiswa_id', $student->id)->get()->keyBy('id_registrasi_feeder');
        $this->assertCount(2, $registrations);
        $this->assertFalse($registrations[self::REG_D3]->is_utama);
        $this->assertTrue($registrations[self::REG_D4]->is_utama);
        $this->assertSame($this->d3->id, $registrations[self::REG_D3]->program_studi_id);
        $this->assertSame('20221', $registrations[self::REG_D3]->id_periode_masuk);
        $this->assertEqualsCanonicalizing(
            [self::REG_D3 => $student->id, self::REG_D4 => $student->id],
            MahasiswaRegistrasi::studentIdsByRegistration([self::REG_D3, self::REG_D4])
        );
    }

    public function test_old_registration_first_then_newer_registration_becomes_primary(): void
    {
        $result = $this->sync([
            $this->row(self::REG_D3, $this->d3->id_feeder, '20221', '2', 'Mutasi'),
            $this->row(self::REG_D4, $this->d4->id_feeder, '20231', '1', 'Lulus'),
        ]);

        $this->assertBothRegistrationsStoredWithD4AsPrimary($result);
    }

    public function test_registration_writes_are_audited_and_rerun_without_changes_adds_no_audit(): void
    {
        $rows = [
            $this->row(self::REG_D3, $this->d3->id_feeder, '20221', '2', 'Mutasi'),
            $this->row(self::REG_D4, $this->d4->id_feeder, '20231', '1', 'Lulus'),
        ];

        $this->sync($rows);
        $audited = DB::table('core_audit_logs')->where('table_name', 'siakad_mahasiswa_registrasi');
        $this->assertGreaterThanOrEqual(2, (clone $audited)->where('action', 'create')->count(), 'setiap registrasi baru dicatat');
        $afterFirst = (clone $audited)->count();

        $this->sync($rows);
        $this->assertSame($afterFirst, DB::table('core_audit_logs')->where('table_name', 'siakad_mahasiswa_registrasi')->count(), 'sync ulang tanpa perubahan tidak menambah audit');
    }

    public function test_result_does_not_depend_on_feeder_row_order(): void
    {
        $result = $this->sync([
            $this->row(self::REG_D4, $this->d4->id_feeder, '20231', '1', 'Lulus'),
            $this->row(self::REG_D3, $this->d3->id_feeder, '20221', '2', 'Mutasi'),
        ]);

        $this->assertBothRegistrationsStoredWithD4AsPrimary($result);
    }

    public function test_rerun_is_idempotent_and_the_same_registration_twice_is_still_a_duplicate(): void
    {
        $rows = [
            $this->row(self::REG_D3, $this->d3->id_feeder, '20221', '2', 'Mutasi'),
            $this->row(self::REG_D4, $this->d4->id_feeder, '20231', '1', 'Lulus'),
            $this->row(self::REG_D4, $this->d4->id_feeder, '20231', '1', 'Lulus'),
        ];

        $first = $this->sync($rows);
        $second = $this->sync($rows);

        $this->assertSame(1, $first['skipped']);
        $this->assertSame(1, $second['skipped']);
        $this->assertSame(2, MahasiswaRegistrasi::query()->count());
        $this->assertSame(1, Mahasiswa::query()->where('nim', 'B22001')->count());
        $this->assertSame(self::REG_D4, Mahasiswa::query()->where('nim', 'B22001')->value('id_feeder_riwayat'));
    }
}
