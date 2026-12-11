<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\User;
use App\Services\IAM\ApiIntegrationFieldChecker;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class IamApiIntegrationFieldCheckTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $khs;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\RoleSeeder']);
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\PermissionSeeder']);
        $this->seed(IamApiIntegrationSeeder::class);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach(\App\Models\Role::where('slug', 'superadmin')->first()->id);
        Passport::actingAs($admin);

        $this->khs = IamApiIntegration::where('key', 'siakad_khs')->firstOrFail();
        $this->khs->update(['url_api' => 'https://sumber.test/api/v1/siakad/khs', 'token' => 'secret']);
    }

    private function fake(array $rows): void
    {
        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response(['data' => $rows, 'pagination' => ['current_page' => 1, 'total_pages' => 1]])]);
    }

    private function testKoneksi()
    {
        return $this->postJson("/api/admin/api-integrations/{$this->khs->id}/test");
    }

    private function row(array $override = []): array
    {
        return array_merge([
            'id_aktifitas' => 'A1', 'nim' => '2101', 'id_semester' => '20261',
            'ips' => 3.5, 'total_sks_semester' => 20, 'ipk' => 3.6, 'sks_kumulatif' => 60,
        ], $override);
    }

    public function test_khs_field_cocok_dengan_kontrak(): void
    {
        $this->fake([$this->row()]);

        $this->testKoneksi()->assertStatus(200)
            ->assertJsonPath('data.is_success', true)
            ->assertJsonPath('data.field_check.status', 'cocok')
            ->assertJsonPath('data.field_check.missing_required', [])
            ->assertJsonPath('data.field_check.rows_checked', 1);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'per_page=5'));
    }

    public function test_khs_http_sukses_tetapi_field_wajib_hilang_dinyatakan_tidak_cocok(): void
    {
        $row = $this->row();
        unset($row['ipk'], $row['sks_kumulatif']);
        $row['indeks_prestasi'] = 3.6; // nama field salah
        $this->fake([$row]);

        $res = $this->testKoneksi()->assertStatus(200)
            ->assertJsonPath('data.is_success', true)
            ->assertJsonPath('data.field_check.status', 'tidak_cocok');
        $this->assertEqualsCanonicalizing(['ipk', 'sks_kumulatif'], $res->json('data.field_check.missing_required'));
        $this->assertContains('indeks_prestasi', $res->json('data.field_check.extra_fields'));
        $this->assertStringContainsString('ipk', $res->json('message'));
    }

    public function test_khs_tipe_data_salah_dan_field_opsional_hilang_sebagian(): void
    {
        $row = $this->row(['ips' => 'tiga koma lima']);
        unset($row['id_aktifitas']);
        $this->fake([$row]);

        $res = $this->testKoneksi()->assertStatus(200)->assertJsonPath('data.field_check.status', 'sebagian');
        $this->assertSame(['id_aktifitas'], $res->json('data.field_check.missing_optional'));
        $this->assertSame('ips', $res->json('data.field_check.type_mismatches.0.field'));
        $this->assertSame('number', $res->json('data.field_check.type_mismatches.0.expected'));
    }

    public function test_respons_kosong_dilaporkan_tidak_ada_data(): void
    {
        $this->fake([]);

        $this->testKoneksi()->assertStatus(200)->assertJsonPath('data.field_check.status', 'tidak_ada_data');
    }

    public function test_http_gagal_tidak_menjalankan_cek_field(): void
    {
        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('x', 500)]);

        $this->testKoneksi()->assertStatus(200)
            ->assertJsonPath('data.is_success', false)
            ->assertJsonPath('data.field_check', null);
    }

    public function test_semua_integrasi_custom_api_terdaftar_punya_kontrak_field_yang_bisa_diperiksa(): void
    {
        $checker = app(ApiIntegrationFieldChecker::class);
        foreach (IamApiIntegration::all() as $integration) {
            foreach ($integration->supported_sources ?? [] as $source) {
                $report = $checker->check($integration, $source, [], ['__x__']);
                $this->assertNotSame([], $report['expected_fields'], "{$integration->key} ({$source}) belum punya daftar field kontrak.");
            }
        }
    }

    public function test_pddikti_dan_sister_dicek_dari_nama_field_sampel(): void
    {
        $checker = app(ApiIntegrationFieldChecker::class);
        $ta = IamApiIntegration::where('key', 'siakad_tahun_akademik')->firstOrFail();

        $ok = $checker->check($ta, 'pddikti', [], ['id_semester', 'id_tahun_ajaran', 'nama_semester', 'semester', 'a_periode_aktif', 'tanggal_mulai', 'tanggal_selesai', 'extra']);
        $this->assertSame('cocok', $ok['status']);
        $this->assertSame(['extra'], $ok['extra_fields']);

        $partial = $checker->check($ta, 'pddikti', [], ['id_semester', 'nama_semester']);
        $this->assertSame('sebagian', $partial['status']);
        $this->assertContains('tanggal_mulai', $partial['missing_optional']);

        $none = $checker->check($ta, 'pddikti', [], ['foo', 'bar']);
        $this->assertSame('tidak_cocok', $none['status']);

        $sister = IamApiIntegration::where('key', 'simpeg_sister_sdm')->firstOrFail();
        $this->assertSame('sebagian', $checker->check($sister, 'sister', [], ['id_sdm', 'nama_sdm'])['status']);
    }

    public function test_extract_rows_dan_sample_fields(): void
    {
        $this->assertSame([['a' => 1]], ApiIntegrationFieldChecker::extractRows(['data' => [['a' => 1]]]));
        $this->assertSame([['a' => 1]], ApiIntegrationFieldChecker::extractRows([['a' => 1]]));
        $this->assertSame([['a' => 1]], ApiIntegrationFieldChecker::extractRows(['data' => ['data' => [['a' => 1]]]]));
        $this->assertSame([], ApiIntegrationFieldChecker::extractRows('html'));
        $this->assertSame(['a', 'b'], ApiIntegrationFieldChecker::sampleFields([['a' => 1, 'b' => 2]]));
        $this->assertSame(['a'], ApiIntegrationFieldChecker::sampleFields(['a' => 1]));
        $this->assertSame([], ApiIntegrationFieldChecker::sampleFields([]));
    }
}
