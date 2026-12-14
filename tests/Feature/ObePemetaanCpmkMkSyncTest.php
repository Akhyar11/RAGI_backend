<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\CpmkProdi;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObePemetaanCpmkMkSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private Kurikulum $kurikulum;
    private Cpl $cpl;
    private CpmkProdi $cpmk;
    private MataKuliah $mk;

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

        $this->cpmk = CpmkProdi::create(['kurikulum_id' => $this->kurikulum->id, 'cpl_id' => $this->cpl->id, 'kode_cpmk' => 'CPMK-01', 'source_id' => 'M-1', 'deskripsi' => 'x']);
        $this->mk = MataKuliah::create(['kurikulum_id' => $this->kurikulum->id, 'kode_mk' => 'TI101', 'nama' => 'Algoritma', 'total_sks' => 2, 'sks_teori' => 2, 'sks_praktik' => 0, 'semester_anjuran' => 1, 'is_active' => true]);

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_pemetaan_cpmk_mk')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/cpmk_mk', 'token' => 'secret', 'auth_type' => 'header_key']);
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
        return array_merge(['cpmk_source_id' => 'M-1', 'kode_mk' => 'TI101'], $o);
    }

    private function links(): int
    {
        return \Illuminate\Support\Facades\DB::table('siakad_cpmk_prodi_mata_kuliah')->count();
    }

    public function test_menautkan_idempoten_lewat_source_id_dan_kode(): void
    {
        $this->fakeSource([$this->row()]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, $this->links());
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 1);
        $this->sync()->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
        $this->assertSame(1, $this->links());

        $this->cpmk->mataKuliahs()->detach();
        $this->fakeSource([['kode_cpmk' => 'CPMK-01', 'id_feeder_mk' => null, 'kode_mk' => 'TI101', 'kode_prodi' => $this->prodi->kode_prodi]]);
        $this->sync()->assertJsonPath('data.result.created', 1);
    }

    public function test_baris_tidak_valid_dilewati(): void
    {
        $this->fakeSource([
            $this->row(['cpmk_source_id' => 'TIDAK']),
            $this->row(['cpl_source_id' => 'CPL-LAIN']),
            $this->row(['kode_mk' => 'XX999']),
            $this->row(['kode_mk' => null]),
            $this->row(['cpmk_source_id' => null]),
        ]);
        $this->sync()->assertJsonPath('data.result.created', 0)
            ->assertJsonPath('data.result.skip_reasons.cpmk_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.cpl_tidak_sesuai', 1)
            ->assertJsonPath('data.result.skip_reasons.mk_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.mk_identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.cpmk_identitas_kosong', 1);
        $this->assertSame(0, $this->links());
    }

    public function test_prasyarat_cpmk_kosong_ditolak_dan_tanpa_izin_403(): void
    {
        $this->fakeSource([$this->row()]);
        $this->cpmk->delete();
        $this->assertStringContainsString('CPMK', $this->sync()->assertStatus(422)->json('message'));

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }

    public function test_prompt_dari_seeder_tanpa_token(): void
    {
        $show = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertStringContainsString('CPL-CPMK-MK', $show->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $show->getContent());
    }
}
