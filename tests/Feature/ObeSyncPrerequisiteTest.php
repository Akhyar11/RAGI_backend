<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\BahanKajian;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeSyncPrerequisiteTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private BahanKajian $pl;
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

        $this->bk = BahanKajian::create(['program_studi_id' => $this->prodi->id, 'kode_bk' => 'BK-01', 'source_id' => 'BK-S1', 'nama_bk' => 'BK']);
        $this->cpl = Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-01', 'source_id' => 'CPL-S1', 'kategori' => 'sikap', 'deskripsi' => 'x']);

        foreach (['sikap', 'pengetahuan', 'keterampilan_umum', 'keterampilan_khusus'] as $kode) {
            \Illuminate\Support\Facades\DB::table('spmb_master_referensi')->updateOrInsert(
                ['modul' => 'siakad', 'tipe' => 'kategori_cpl', 'kode' => $kode],
                ['nama' => $kode, 'is_active' => true]
            );
        }

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_pemetaan_cpl_bk')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/pemetaan-cpl-bk', 'token' => 'secret', 'auth_type' => 'header_key']);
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

    private function prerequisites(): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/api/admin/api-integrations/{$this->integration->id}/prerequisites")->assertStatus(200);
    }

    /** Penjaga: sync baru wajib menyatakan data wajib/disarankan (atau array kosong). */
    public function test_setiap_handler_sync_menyatakan_prasyaratnya(): void
    {
        foreach (array_keys(\App\Services\IAM\ObeCustomApiIntegrationSyncService::HANDLER_PERMISSIONS) as $handler) {
            $this->assertTrue(
                \App\Services\IAM\ObeSyncPrerequisites::declares($handler),
                "Handler {$handler} belum dideklarasikan di ObeSyncPrerequisites::RULES."
            );
        }
        foreach (\App\Services\IAM\ObeSyncPrerequisites::referencedKeys() as $key) {
            $this->assertTrue(IamApiIntegration::where('key', $key)->exists(), "Prasyarat {$key} tidak terdaftar di seeder.");
        }
    }

    public function test_prasyarat_terpenuhi_membolehkan_sync(): void
    {
        $this->prerequisites()
            ->assertJsonPath('data.0.key', 'siakad_obe_cpl')->assertJsonPath('data.0.required', true)->assertJsonPath('data.0.ready', true)
            ->assertJsonPath('data.1.key', 'siakad_obe_bahan_kajian')->assertJsonPath('data.1.data_count', 1);
        $this->fakeSource([]);
        $this->sync()->assertStatus(200);
    }

    public function test_prasyarat_wajib_kosong_menolak_422_tanpa_antrean_dan_pratinjau_tetap_boleh(): void
    {
        BahanKajian::query()->delete();
        $this->fakeSource([]);
        $res = $this->sync()->assertStatus(422);
        $this->assertStringContainsString('Bahan Kajian', $res->json('message'));
        $this->assertStringContainsString('data masih kosong', $res->json('message'));
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
        $this->prerequisites()->assertJsonPath('data.1.ready', false);

        $this->sync(['preview' => true])->assertStatus(200);
    }

    public function test_prasyarat_sedang_berjalan_memblokir_tetapi_status_macet_tidak(): void
    {
        $cpl = IamApiIntegration::where('key', 'siakad_obe_cpl')->firstOrFail();
        $cpl->update(['last_status' => 'processing', 'last_synced_at' => now()]);
        $this->fakeSource([]);
        $this->assertStringContainsString('sedang berjalan', $this->sync()->assertStatus(422)->json('message'));

        $cpl->update(['last_synced_at' => now()->subHours(2)]);
        $this->sync()->assertStatus(200);
    }

    public function test_anjuran_tidak_memblokir_dan_izin_diperiksa(): void
    {
        $this->integration = IamApiIntegration::where('key', 'siakad_obe_cpl')->firstOrFail();
        $data = collect($this->prerequisites()->json('data'))->keyBy('key');
        $this->assertTrue($data['siakad_program_studi']['required']);
        $this->assertFalse($data['siakad_obe_jenis_cpl']['required']);
        $this->assertFalse($data['siakad_obe_jenis_cpl']['ready']);

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->getJson("/api/admin/api-integrations/{$this->integration->id}/prerequisites")->assertStatus(403);
    }
}
