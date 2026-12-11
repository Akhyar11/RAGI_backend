<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\ProfesiKarir;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeProfesiKarirSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;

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

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_profesi_karir')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/profesi-karir', 'token' => 'secret', 'auth_type' => 'header_key']);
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

    public function test_terdaftar_dengan_prompt_di_seeder_tanpa_token(): void
    {
        $this->assertSame('syncProfesiKarir', $this->integration->sync_handler);
        $this->assertSame('siakad.kurikulum.manage', $this->integration->required_permission);
        $prompt = (string) $this->integration->source_prompt;
        $this->assertStringContainsString('Profesi / Prospek Karir', $prompt);
        $this->assertStringContainsString('TIDAK memiliki kode', $prompt);
        $this->assertStringContainsString('Jangan mengisi kode_prodi dengan UUID', $prompt);

        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertSame($prompt, $res->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $res->getContent());

        $this->seed(IamApiIntegrationSeeder::class);
        $this->assertSame($prompt, $this->integration->fresh()->source_prompt);
        $this->assertSame('https://sumber.test/api/obe/profesi-karir', $this->integration->fresh()->url_api);
    }

    public function test_sync_membuat_global_per_prodi_dan_fallback_feeder_lalu_idempoten(): void
    {
        $rows = [
            ['source_id' => 'R-1', 'nama' => 'Analis Sistem'],
            ['source_id' => 'R-2', 'nama' => 'Programmer', 'kode_prodi' => 'TI99', 'sumber' => 'Tracer 2025', 'is_active' => false],
            ['source_id' => 'R-3', 'nama' => 'Data Engineer', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '928ebf72-1544-4df2-8751-dfa52c71c8af'],
        ];
        $this->fakeSource($rows);
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 3)->assertJsonPath('data.result.failed', 0);
        $this->assertDatabaseHas('siakad_profesi_karir', ['source_id' => 'R-1', 'program_studi_id' => null, 'is_active' => true]);
        $this->assertDatabaseHas('siakad_profesi_karir', ['source_id' => 'R-2', 'program_studi_id' => $this->prodi->id, 'sumber' => 'Tracer 2025', 'is_active' => false]);
        $this->assertDatabaseHas('siakad_profesi_karir', ['source_id' => 'R-3', 'program_studi_id' => $this->prodi->id]);

        $this->fakeSource($rows);
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 3);
        $this->assertSame(3, ProfesiKarir::count());
    }

    public function test_nama_boleh_berubah_selama_source_id_sama(): void
    {
        $this->fakeSource([['source_id' => 'R-1', 'nama' => 'Lama']]);
        $this->sync()->assertJsonPath('data.result.created', 1);
        $this->fakeSource([['source_id' => 'R-1', 'nama' => 'Baru']]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertSame(1, ProfesiKarir::count());
        $this->assertDatabaseHas('siakad_profesi_karir', ['source_id' => 'R-1', 'nama' => 'Baru']);
    }

    public function test_tanpa_source_id_dicocokkan_lewat_nama_pada_prodi_sama_dan_baris_manual_diadopsi(): void
    {
        ProfesiKarir::create(['program_studi_id' => $this->prodi->id, 'nama' => 'Programmer', 'is_active' => true]);
        $this->fakeSource([
            ['nama' => 'PROGRAMMER', 'kode_prodi' => 'TI99', 'sumber' => 'X'],
            ['nama' => 'Programmer'], // global: bukan baris prodi di atas
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.created', 1);
        $this->assertSame(2, ProfesiKarir::count());
        $this->assertDatabaseHas('siakad_profesi_karir', ['nama' => 'PROGRAMMER', 'program_studi_id' => $this->prodi->id, 'sumber' => 'X']);
    }

    public function test_adopsi_nama_manual_dengan_source_id_baru_dan_nama_ambigu_dilewati(): void
    {
        ProfesiKarir::create(['program_studi_id' => $this->prodi->id, 'nama' => 'Analis', 'is_active' => true]);
        ProfesiKarir::create(['program_studi_id' => $this->prodi->id, 'nama' => 'Kembar']);
        ProfesiKarir::create(['program_studi_id' => $this->prodi->id, 'nama' => 'kembar']);
        $this->fakeSource([
            ['source_id' => 'R-9', 'nama' => 'Analis', 'kode_prodi' => 'TI99'],
            ['source_id' => 'R-8', 'nama' => 'Kembar', 'kode_prodi' => 'TI99'],
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.skip_reasons.nama_ambigu', 1);
        $this->assertDatabaseHas('siakad_profesi_karir', ['nama' => 'Analis', 'source_id' => 'R-9']);
    }

    public function test_nama_bentrok_dan_dihapus_lokal_dilewati(): void
    {
        ProfesiKarir::create(['program_studi_id' => $this->prodi->id, 'nama' => 'Milik Lain', 'source_id' => 'LAIN']);
        ProfesiKarir::create(['program_studi_id' => $this->prodi->id, 'nama' => 'Dihapus', 'source_id' => 'D-1'])->delete();
        $this->fakeSource([
            ['source_id' => 'R-7', 'nama' => 'Milik Lain', 'kode_prodi' => 'TI99'],
            ['source_id' => 'D-1', 'nama' => 'Dihapus', 'kode_prodi' => 'TI99'],
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.skip_reasons.nama_bentrok', 1)->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
        $this->assertSame(0, ProfesiKarir::where('source_id', 'R-7')->count());
    }

    public function test_validasi_nama_panjang_prodi_dan_preview(): void
    {
        $this->fakeSource([
            ['source_id' => 'A'],
            ['source_id' => 'B', 'nama' => str_repeat('x', 256)],
            ['source_id' => 'C', 'nama' => 'C', 'kode_prodi' => 'TIDAKADA', 'id_feeder_prodi' => '00000000-0000-0000-0000-000000000000'],
            ['source_id' => 'D', 'nama' => 'Valid'],
        ]);
        $this->sync(['preview' => true])->assertStatus(200)
            ->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.nama_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.terlalu_panjang', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1);
        $this->assertSame(0, ProfesiKarir::count());
    }

    public function test_token_kosong_400_upstream_gagal_tanpa_izin_403_dan_uji_koneksi_cek_field(): void
    {
        $this->integration->update(['token' => null]);
        $this->sync()->assertStatus(400);

        $this->integration->update(['token' => 'secret']);
        $this->fakeSource([['source_id' => 'R-1', 'sumber' => 'x']]); // nama (wajib) hilang
        $this->postJson("/api/admin/api-integrations/{$this->integration->id}/test")->assertStatus(200)
            ->assertJsonPath('data.field_check.status', 'tidak_cocok')
            ->assertJsonPath('data.field_check.missing_required', ['nama']);

        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.status', 'failed');

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }
}
