<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\CpmkProdi;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeCpmkSyncTest extends TestCase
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

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_cpmk')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/cpmk', 'token' => 'secret', 'auth_type' => 'header_key']);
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
        return array_merge(['source_id' => 'M-1', 'kode_cpmk' => 'CPMK-01', 'deskripsi' => 'Mampu', 'cpl_source_id' => 'CPL-S1'], $o);
    }

    public function test_sync_membuat_cpmk_idempoten_lalu_update(): void
    {
        $this->fakeSource([$this->row()]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 1);
        $cpmk = CpmkProdi::firstOrFail();
        $this->assertSame($this->kurikulum->id, $cpmk->kurikulum_id);
        $this->assertSame($this->cpl->id, $cpmk->cpl_id);

        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
        $this->fakeSource([$this->row(['deskripsi' => 'Baru'])]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertSame('Baru', $cpmk->fresh()->deskripsi);
    }

    public function test_validasi_baris_dan_cpl_ganda(): void
    {
        Cpl::create(['program_studi_id' => $this->prodi->id, 'kurikulum_id' => $this->kurikulum->id, 'kode_cpl' => 'CPL-02', 'source_id' => 'CPL-S2', 'kategori' => 'sikap', 'deskripsi' => 'x']);
        Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-03', 'source_id' => 'CPL-S3', 'kategori' => 'sikap', 'deskripsi' => 'x']);
        $this->fakeSource([
            $this->row(),
            $this->row(['cpl_source_id' => 'CPL-S2']),                                    // CPMK sama, CPL lain
            $this->row(['source_id' => 'M-2', 'kode_cpmk' => 'B', 'cpl_source_id' => null]),
            $this->row(['source_id' => 'M-3', 'kode_cpmk' => 'C', 'cpl_source_id' => 'TIDAK']),
            $this->row(['source_id' => 'M-4', 'kode_cpmk' => 'D', 'cpl_source_id' => 'CPL-S3']), // tanpa kurikulum
            $this->row(['source_id' => 'M-5', 'kode_cpmk' => 'E', 'deskripsi' => null]),
            $this->row(['source_id' => 'M-6', 'kode_cpmk' => 'CPMK-01']),                  // kode dipakai sumber lain
        ]);
        $this->sync()->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.cpl_ganda', 1)
            ->assertJsonPath('data.result.skip_reasons.cpl_identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.cpl_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.kurikulum_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.deskripsi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.kode_bentrok', 1);
        $this->assertSame($this->cpl->id, CpmkProdi::firstOrFail()->cpl_id);
    }

    public function test_prasyarat_cpl_kosong_ditolak_preview_tidak_menulis_dan_tanpa_izin_403(): void
    {
        $this->fakeSource([$this->row()]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, CpmkProdi::count());

        $this->cpl->delete();
        $this->assertStringContainsString('CPL', $this->sync()->assertStatus(422)->json('message'));

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }

    public function test_prompt_dari_seeder_tanpa_token(): void
    {
        $show = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertStringContainsString('Rumusan CPMK', $show->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $show->getContent());
    }
}
