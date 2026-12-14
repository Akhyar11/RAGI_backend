<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\RpsReferensi;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeRpsReferensiSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private Kurikulum $kurikulum;
    private Cpl $cpl;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\RoleSeeder']);
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\PermissionSeeder']);
        $this->seed(IamApiIntegrationSeeder::class);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach(\App\Models\Role::where('slug', 'superadmin')->first()->id);
        Passport::actingAs($admin);

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'TI99', 'nama' => 'Teknik Informatika', 'jenjang' => 'S1', 'is_active' => true, 'id_feeder' => '928ebf72-1544-4df2-8751-dfa52c71c8af']);

        $this->kurikulum = Kurikulum::create(['program_studi_id' => $this->prodi->id, 'kode' => 'K2024', 'id_feeder' => 'uuid-kur-2024', 'nama' => 'Kurikulum 2024', 'tahun_berlaku' => 2024, 'is_active' => true]);

        $this->cpl = Cpl::create(['program_studi_id' => $this->prodi->id, 'kurikulum_id' => $this->kurikulum->id, 'kode_cpl' => 'CPL-01', 'source_id' => 'CPL-S1', 'kategori' => 'sikap', 'deskripsi' => 'x']);

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_rps_bentuk')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/rps', 'token' => 'secret', 'auth_type' => 'header_key']);
    }

    private function fakeSource(array $rows): void
    {
        Http::swap(new Factory()); // reset stub sebelumnya (first-match-wins)
        Http::fake(['sumber.test/*' => Http::response([
            'data' => $rows,
            'pagination' => ['current_page' => 1, 'total_pages' => 1],
        ])]);
    }

    private function sync(array $body = []): \Illuminate\Testing\TestResponse
    {
        // Sync berjalan di queue worker: request mengantrekan (202), job dijalankan manual, lalu progres dibaca.
        config(['queue.default' => 'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $res = $this->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", $body);
        if ($res->status() !== 202) {
            return $res;
        }
        $jobs = \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\SyncObeCustomApiJob::class);
        $this->assertCount(1, $jobs);
        $jobs->first()->handle();

        return $this->getJson('/api/admin/api-integrations/student-sync-progress/' . $res->json('data.progress_id'));
    }

    private function row(array $o = []): array
    {
        return array_merge(['source_id' => 'R-1', 'kode' => 'K1', 'nama' => 'Kuliah'], $o);
    }

    public function test_kelima_referensi_menulis_tipe_masing_masing(): void
    {
        foreach (['jenis_pembelajaran', 'bentuk', 'metode', 'kriteria', 'komponen'] as $tipe) {
            $this->integration = IamApiIntegration::where('key', "siakad_obe_rps_{$tipe}")->firstOrFail();
            $this->integration->update(['url_api' => "https://sumber.test/{$tipe}", 'token' => 'secret', 'auth_type' => 'bearer']);
            $this->fakeSource([$this->row()]);
            $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 1);
            $this->assertSame(1, RpsReferensi::where('tipe', $tipe)->whereNull('program_studi_id')->count());
            $this->assertStringContainsString('RPS', $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->json('data.source_prompt'));
        }
    }

    public function test_idempoten_adopsi_manual_prodi_dan_validasi(): void
    {
        $manual = RpsReferensi::create(['tipe' => 'bentuk', 'nama' => 'Praktikum']);
        $this->fakeSource([
            $this->row(),
            $this->row(['source_id' => 'R-2', 'kode' => null, 'nama' => 'Praktikum']),
            $this->row(['source_id' => 'R-3', 'kode' => 'K3', 'nama' => 'Seminar', 'kode_prodi' => $this->prodi->kode_prodi]),
            $this->row(['source_id' => 'R-4', 'kode' => 'K4', 'nama' => null]),
            $this->row(['source_id' => 'R-5', 'kode' => 'K5', 'nama' => 'X', 'kode_prodi' => 'ZZZ']),
            $this->row(['source_id' => 'R-6']),
        ]);
        // Pratinjau tidak menulis, jadi duplikat dalam satu kiriman (R-6) masih terhitung baru.
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 3);
        $this->assertSame(1, RpsReferensi::count());

        $this->sync()->assertJsonPath('data.result.created', 2)->assertJsonPath('data.result.updated', 1)
            ->assertJsonPath('data.result.skip_reasons.nama_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.kode_bentrok', 1);
        $this->assertSame('R-2', $manual->fresh()->source_id);
        $this->assertSame($this->prodi->id, (int) RpsReferensi::where('source_id', 'R-3')->value('program_studi_id'));
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.updated', 0);

        RpsReferensi::where('source_id', 'R-1')->first()->delete();
        $this->sync()->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
    }

    public function test_nonaktif_baru_tidak_diimpor_tetapi_menonaktifkan_yang_sudah_ada(): void
    {
        $this->fakeSource([$this->row(['is_active' => false])]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.nonaktif_baru', 1);
        $this->assertSame(0, RpsReferensi::count());

        $this->fakeSource([$this->row()]);
        $this->sync()->assertJsonPath('data.result.created', 1);
        $this->fakeSource([$this->row(['is_active' => false])]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertFalse(RpsReferensi::firstOrFail()->is_active);
    }

    public function test_kode_menentukan_identitas_bukan_nama(): void
    {
        $lain = RpsReferensi::create(['tipe' => 'bentuk', 'kode' => 'LAMA', 'nama' => 'Kuliah']);
        $this->fakeSource([$this->row()]);
        $this->sync()->assertJsonPath('data.result.created', 1);
        $this->assertNull($lain->fresh()->source_id);
        $this->assertSame(2, RpsReferensi::where('nama', 'Kuliah')->count());
    }

    public function test_tanpa_izin_403(): void
    {
        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->fakeSource([$this->row()]);
        $this->sync()->assertStatus(403);
    }
}
