<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\JenisCpl;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeJenisCplSyncTest extends TestCase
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

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_jenis_cpl')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/jenis-cpl', 'token' => 'secret', 'auth_type' => 'header_key']);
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

    public function test_terdaftar_sebagai_custom_api_dengan_handler_dan_permission_terkunci(): void
    {
        $this->assertSame('custom_api', $this->integration->source_type);
        $this->assertSame('syncJenisCpl', $this->integration->sync_handler);
        $this->assertSame('siakad.kurikulum.manage', $this->integration->required_permission);
    }

    public function test_prompt_api_sumber_ada_di_seeder_dan_tampil_di_api_tanpa_token(): void
    {
        $prompt = (string) $this->integration->source_prompt;
        $this->assertStringContainsString('SN-DIKTI', $prompt);
        $this->assertStringContainsString('keterampilan_khusus', $prompt);
        $this->assertStringContainsString('id_feeder_prodi', $prompt);
        $this->assertStringContainsString('Jangan mengisi kode_prodi dengan UUID', $prompt);

        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertSame($prompt, $res->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $res->getContent());

        $this->seed(IamApiIntegrationSeeder::class);
        $fresh = $this->integration->fresh();
        $this->assertSame($prompt, $fresh->source_prompt);
        $this->assertSame('https://sumber.test/api/obe/jenis-cpl', $fresh->url_api);
        // Prompt integrasi lain tidak ikut terisi dengan prompt ini.
        $this->assertNotSame($prompt, IamApiIntegration::where('key', 'siakad_obe_rumpun_mk')->first()->source_prompt);
    }

    public function test_sync_membuat_jenis_global_dan_per_prodi_dengan_fallback_feeder(): void
    {
        $this->fakeSource([
            ['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'Sikap & Tata Nilai (S)', 'urutan' => 1],
            ['source_id' => 'J-2', 'kode_jenis' => 'pengetahuan-ti', 'nama_jenis' => 'Pengetahuan TI', 'kode_prodi' => 'TI99', 'urutan' => 2],
            ['source_id' => 'J-3', 'kode_jenis' => 'ku-ti', 'nama_jenis' => 'Keterampilan Umum TI', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '928ebf72-1544-4df2-8751-dfa52c71c8af', 'urutan' => 3],
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 3)->assertJsonPath('data.result.failed', 0);
        $this->assertDatabaseHas('siakad_jenis_cpl', ['source_id' => 'J-1', 'program_studi_id' => null, 'urutan' => 1, 'is_active' => true]);
        $this->assertDatabaseHas('siakad_jenis_cpl', ['source_id' => 'J-2', 'program_studi_id' => $this->prodi->id]);
        $this->assertDatabaseHas('siakad_jenis_cpl', ['source_id' => 'J-3', 'program_studi_id' => $this->prodi->id]);
        Http::assertSent(fn ($r) => $r->hasHeader('X-API-KEY', 'secret'));
    }

    public function test_sync_ulang_update_berdasarkan_source_id_tanpa_duplikat(): void
    {
        $this->fakeSource([['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'Lama', 'urutan' => 1]]);
        $this->sync()->assertJsonPath('data.result.created', 1);

        $this->fakeSource([['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'Baru', 'urutan' => 5]]);
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.updated', 1);
        $this->assertSame(1, JenisCpl::count());
        $this->assertDatabaseHas('siakad_jenis_cpl', ['source_id' => 'J-1', 'nama_jenis' => 'Baru', 'urutan' => 5]);

        $this->fakeSource([['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'Baru', 'urutan' => 5]]);
        $this->sync()->assertJsonPath('data.result.updated', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
    }

    public function test_field_yang_tidak_dikirim_tidak_menimpa_data_lokal(): void
    {
        JenisCpl::create(['kode_jenis' => 'sikap', 'source_id' => 'J-1', 'nama_jenis' => 'Sikap', 'deskripsi' => 'Lokal', 'urutan' => 7, 'is_active' => false]);
        $this->fakeSource([['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'Sikap Baru']]);

        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertDatabaseHas('siakad_jenis_cpl', ['source_id' => 'J-1', 'nama_jenis' => 'Sikap Baru', 'deskripsi' => 'Lokal', 'urutan' => 7, 'is_active' => false]);
    }

    public function test_baris_manual_diadopsi_bentrok_dan_dihapus_lokal_dilewati(): void
    {
        JenisCpl::create(['kode_jenis' => 'sikap', 'nama_jenis' => 'Manual']);
        JenisCpl::create(['kode_jenis' => 'x', 'source_id' => 'LAIN', 'nama_jenis' => 'Milik Lain']);
        JenisCpl::create(['kode_jenis' => 'dihapus', 'source_id' => 'D-1', 'nama_jenis' => 'Dihapus'])->delete();
        $this->fakeSource([
            ['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'Dari Sumber'],
            ['source_id' => 'J-9', 'kode_jenis' => 'x', 'nama_jenis' => 'Bentrok'],
            ['source_id' => 'D-1', 'kode_jenis' => 'dihapus', 'nama_jenis' => 'Hidup lagi?'],
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.updated', 1)
            ->assertJsonPath('data.result.skip_reasons.kode_bentrok', 1)
            ->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
        $this->assertDatabaseHas('siakad_jenis_cpl', ['kode_jenis' => 'sikap', 'source_id' => 'J-1', 'nama_jenis' => 'Dari Sumber']);
        $this->assertDatabaseHas('siakad_jenis_cpl', ['kode_jenis' => 'x', 'nama_jenis' => 'Milik Lain']);
        $this->assertSame(0, JenisCpl::where('kode_jenis', 'dihapus')->count());
    }

    public function test_validasi_baris_urutan_prodi_nama_dan_identitas(): void
    {
        $this->fakeSource([
            ['source_id' => 'A', 'kode_jenis' => 'a', 'nama_jenis' => 'A', 'urutan' => 'abc'],
            ['source_id' => 'B', 'kode_jenis' => 'b', 'nama_jenis' => 'B', 'urutan' => -1],
            ['source_id' => 'C', 'kode_jenis' => 'c', 'nama_jenis' => 'C', 'kode_prodi' => 'TIDAKADA', 'id_feeder_prodi' => '00000000-0000-0000-0000-000000000000'],
            ['source_id' => 'D', 'kode_jenis' => 'd'],
            ['nama_jenis' => 'Tanpa identitas'],
            ['source_id' => 'E', 'nama_jenis' => 'Tanpa kode (baru)'],
            ['source_id' => 'F', 'kode_jenis' => 'f', 'nama_jenis' => 'Valid', 'urutan' => '2'],
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.urutan_tidak_valid', 2)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.nama_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.kode_kosong', 1);
        $this->assertSame(1, JenisCpl::count());
        $this->assertDatabaseHas('siakad_jenis_cpl', ['source_id' => 'F', 'urutan' => 2]);
    }

    public function test_preview_tidak_menulis_database(): void
    {
        $this->fakeSource([['source_id' => 'J-1', 'kode_jenis' => 'sikap', 'nama_jenis' => 'X']]);

        $this->sync(['preview' => true])->assertStatus(200)->assertJsonPath('data.result.preview', true)->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, JenisCpl::count());
    }

    public function test_token_kosong_ditolak_user_tanpa_izin_403_dan_error_sumber_gagal(): void
    {
        $this->integration->update(['token' => null]);
        $this->sync()->assertStatus(400);

        $this->integration->update(['token' => 'secret']);
        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.message', 'Sinkronisasi data OBE dari sumber gagal.');

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }
}
