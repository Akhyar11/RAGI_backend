<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\RumpunMataKuliah;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeRumpunMkSyncTest extends TestCase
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

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'TI99', 'nama' => 'Teknik Informatika', 'jenjang' => 'S1', 'is_active' => true]);

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_rumpun_mk')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/rumpun-mk', 'token' => 'secret', 'auth_type' => 'bearer']);
    }

    private function fakeSource(array $rows): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory()); // reset stub sebelumnya (first-match-wins)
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

    private function queueRequest(array $body = []): \Illuminate\Testing\TestResponse
    {
        config(['queue.default' => 'database']);
        \Illuminate\Support\Facades\Queue::fake();

        return $this->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", $body);
    }

    public function test_sync_hanya_mengantrekan_dan_tidak_menulis_di_request(): void
    {
        $this->fakeSource([['source_id' => 'R-1', 'kode_rumpun' => 'R1', 'nama_rumpun' => 'A']]);

        $res = $this->queueRequest()->assertStatus(202)->assertJsonStructure(['data' => ['progress_id']]);
        \Illuminate\Support\Facades\Queue::assertPushedOn('default', \App\Jobs\SyncObeCustomApiJob::class);
        $this->assertSame(0, RumpunMataKuliah::count());
        $this->assertSame('processing', $this->integration->fresh()->last_status);
        Http::assertNothingSent();

        $progress = $this->getJson('/api/admin/api-integrations/student-sync-progress/' . $res->json('data.progress_id'))
            ->assertStatus(200)->assertJsonPath('data.status', 'queued');
        $this->assertStringNotContainsString('secret', $progress->getContent());
    }

    public function test_job_menyelesaikan_progres_status_sukses_dan_melepas_lock(): void
    {
        $this->fakeSource([['source_id' => 'R-1', 'kode_rumpun' => 'R1', 'nama_rumpun' => 'A']]);
        $res = $this->queueRequest()->assertStatus(202);
        // Lock tertahan selama job belum jalan: permintaan kedua ditolak.
        $this->postJson("/api/admin/api-integrations/{$this->integration->id}/sync")->assertStatus(409);

        \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\SyncObeCustomApiJob::class)->first()->handle();

        $this->getJson('/api/admin/api-integrations/student-sync-progress/' . $res->json('data.progress_id'))
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.result.created', 1);
        $this->assertSame('success', $this->integration->fresh()->last_status);
        $this->assertSame(1, RumpunMataKuliah::count());
        $this->queueRequest()->assertStatus(202); // lock sudah dilepas
    }

    public function test_job_gagal_menandai_failed_dan_melepas_lock(): void
    {
        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $res = $this->queueRequest()->assertStatus(202);
        \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\SyncObeCustomApiJob::class)->first()->handle();

        $this->getJson('/api/admin/api-integrations/student-sync-progress/' . $res->json('data.progress_id'))
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.message', 'Sinkronisasi data OBE dari sumber gagal.');
        $this->assertSame('failed', $this->integration->fresh()->last_status);
        $this->queueRequest()->assertStatus(202);
    }

    public function test_preview_lewat_queue_tidak_mengubah_status_integrasi_dan_tidak_menulis(): void
    {
        $this->integration->update(['last_status' => 'failed']);
        $this->fakeSource([['source_id' => 'R-1', 'kode_rumpun' => 'R1', 'nama_rumpun' => 'A']]);

        $this->sync(['preview' => true])->assertJsonPath('data.status', 'completed')->assertJsonPath('data.result.preview', true);
        $this->assertSame(0, RumpunMataKuliah::count());
        $this->assertSame('failed', $this->integration->fresh()->last_status);
    }

    public function test_queue_sync_driver_ditolak_503(): void
    {
        config(['queue.default' => 'sync']);
        $this->postJson("/api/admin/api-integrations/{$this->integration->id}/sync")->assertStatus(503);
    }

    public function test_integrasi_obe_menandai_display_module_obe_dan_modul_terdaftar(): void
    {
        $obe = IamApiIntegration::where('key', 'like', 'siakad_obe_%')->get();
        $this->assertGreaterThanOrEqual(6, $obe->count());
        $this->assertSame([], $obe->filter(fn ($i) => $i->display_module !== 'obe')->pluck('key')->all());
        $this->assertSame(0, IamApiIntegration::where('key', 'not like', 'siakad_obe_%')->whereNotNull('display_module')->count());

        $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200)->assertJsonPath('data.display_module', 'obe');

        $this->seed(\Database\Seeders\IAM\ModuleSeeder::class);
        $this->assertNotNull(\App\Models\Module::where('code', 'obe')->value('primary_color'));
    }

    public function test_prompt_api_sumber_ada_di_seeder_dan_tampil_di_api_tanpa_token(): void
    {
        $this->assertStringContainsString('id_feeder_prodi', (string) $this->integration->source_prompt);
        $this->assertStringContainsString('Jangan mengisi kode_prodi dengan UUID', (string) $this->integration->source_prompt);
        $this->assertStringContainsString('"required"', (string) $this->integration->source_prompt); // skema ter-embed

        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertSame($this->integration->source_prompt, $res->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $res->getContent());

        // Seed ulang idempoten: prompt tetap ada dan koneksi yang diatur admin tidak tertimpa.
        $this->seed(IamApiIntegrationSeeder::class);
        $fresh = $this->integration->fresh();
        $this->assertNotEmpty($fresh->source_prompt);
        $this->assertSame('https://sumber.test/api/obe/rumpun-mk', $fresh->url_api);
    }

    public function test_integrasi_terdaftar_sebagai_custom_api_dengan_handler_terkunci(): void
    {
        $this->assertSame('custom_api', $this->integration->source_type);
        $this->assertSame('syncRumpunMk', $this->integration->sync_handler);
        $this->assertSame('siakad.kurikulum.manage', $this->integration->required_permission);
    }

    public function test_sync_membuat_rumpun_dan_menautkan_prodi_serta_koordinator(): void
    {
        $dosen = Dosen::create(['nidn' => '0011223344', 'nama_lengkap' => 'Dr. Koordinator']);
        $this->fakeSource([
            ['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'Rekayasa Perangkat Lunak', 'kode_prodi' => 'TI99', 'nidn_koordinator' => '0011223344', 'deskripsi' => 'Desk', 'is_active' => true],
            ['source_id' => 'S-2', 'kode_rumpun' => 'RMK-UM', 'nama_rumpun' => 'Umum'],
        ]);

        $res = $this->sync();
        $res->assertStatus(200)->assertJsonPath('data.result.created', 2)->assertJsonPath('data.result.updated', 0);

        $this->assertDatabaseHas('siakad_rumpun_mk', [
            'source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE',
            'program_studi_id' => $this->prodi->id, 'dosen_koordinator_id' => $dosen->id,
        ]);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['source_id' => 'S-2', 'program_studi_id' => null]);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer secret'));
    }

    public function test_sync_kedua_mengupdate_berdasarkan_source_id_tanpa_duplikat(): void
    {
        $this->fakeSource([['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'Lama']]);
        $this->sync()->assertJsonPath('data.result.created', 1);

        $this->fakeSource([['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'Baru']]);
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.updated', 1);

        $this->assertSame(1, RumpunMataKuliah::count());
        $this->assertDatabaseHas('siakad_rumpun_mk', ['source_id' => 'S-1', 'nama_rumpun' => 'Baru']);

        $this->fakeSource([['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'Baru']]);
        $this->sync()->assertJsonPath('data.result.updated', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
    }

    public function test_baris_manual_dengan_kode_sama_diadopsi_dan_bentrok_sumber_lain_dilewati(): void
    {
        RumpunMataKuliah::create(['kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'Manual']);
        RumpunMataKuliah::create(['kode_rumpun' => 'RMK-X', 'source_id' => 'LAIN', 'nama_rumpun' => 'Milik Lain']);
        $this->fakeSource([
            ['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'Dari Sumber'],
            ['source_id' => 'S-9', 'kode_rumpun' => 'RMK-X', 'nama_rumpun' => 'Bentrok'],
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.skip_reasons.kode_bentrok', 1);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['kode_rumpun' => 'RMK-SE', 'source_id' => 'S-1', 'nama_rumpun' => 'Dari Sumber']);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['kode_rumpun' => 'RMK-X', 'nama_rumpun' => 'Milik Lain']);
    }

    public function test_prodi_tidak_ditemukan_dilewati_dan_koordinator_tidak_ditemukan_hanya_peringatan(): void
    {
        $this->fakeSource([
            ['source_id' => 'A', 'kode_rumpun' => 'R-A', 'nama_rumpun' => 'A', 'kode_prodi' => 'TIDAKADA'],
            ['source_id' => 'B', 'kode_rumpun' => 'R-B', 'nama_rumpun' => 'B', 'nidn_koordinator' => '9999999999'],
            ['source_id' => 'C', 'kode_rumpun' => 'R-C'],
        ]);

        $res = $this->sync()->assertStatus(200);
        $res->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.nama_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_koordinator_tidak_ditemukan', 1);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['source_id' => 'B', 'dosen_koordinator_id' => null]);
        $this->assertDatabaseMissing('siakad_rumpun_mk', ['source_id' => 'A']);
    }

    public function test_prodi_fallback_ke_id_feeder_saat_kode_tidak_ditemukan_atau_ambigu(): void
    {
        $this->prodi->update(['id_feeder' => '928ebf72-1544-4df2-8751-dfa52c71c8af']);
        // Dua prodi berbagi kode_prodi_dikti yang sama => kode ambigu.
        $kembar1 = ProgramStudi::create(['kode_prodi' => '21403', 'kode_prodi_dikti' => '21403', 'nama' => 'Mesin Otomotif', 'jenjang' => 'D3', 'is_active' => true, 'id_feeder' => 'e3716bd2-b075-4c79-9c15-70dfc895da70']);
        $kembar2 = ProgramStudi::create(['kode_prodi' => '21403-67c27953', 'kode_prodi_dikti' => '21403', 'nama' => 'Teknologi Otomotif', 'jenjang' => 'D3', 'is_active' => true, 'id_feeder' => '67c27953-b91c-401c-9cd6-00a21d5c1524']);

        $this->fakeSource([
            ['source_id' => 'F-1', 'kode_rumpun' => 'R-F1', 'nama_rumpun' => 'Kode salah, feeder benar', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '928ebf72-1544-4df2-8751-dfa52c71c8af'],
            ['source_id' => 'F-2', 'kode_rumpun' => 'R-F2', 'nama_rumpun' => 'Kode ambigu, feeder memilih', 'kode_prodi' => '21403', 'id_feeder_prodi' => '67c27953-b91c-401c-9cd6-00a21d5c1524'],
            ['source_id' => 'F-3', 'kode_rumpun' => 'R-F3', 'nama_rumpun' => 'Hanya feeder', 'id_feeder_prodi' => 'e3716bd2-b075-4c79-9c15-70dfc895da70'],
            ['source_id' => 'F-4', 'kode_rumpun' => 'R-F4', 'nama_rumpun' => 'Kode ambigu tanpa feeder', 'kode_prodi' => '21403'],
            ['source_id' => 'F-5', 'kode_rumpun' => 'R-F5', 'nama_rumpun' => 'Keduanya tidak cocok', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '00000000-0000-0000-0000-000000000000'],
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.created', 3)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 2);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['source_id' => 'F-1', 'program_studi_id' => $this->prodi->id]);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['source_id' => 'F-2', 'program_studi_id' => $kembar2->id]);
        $this->assertDatabaseHas('siakad_rumpun_mk', ['source_id' => 'F-3', 'program_studi_id' => $kembar1->id]);
        $this->assertDatabaseMissing('siakad_rumpun_mk', ['source_id' => 'F-4']);
        $this->assertDatabaseMissing('siakad_rumpun_mk', ['source_id' => 'F-5']);
    }

    public function test_preview_tidak_menulis_database(): void
    {
        $this->fakeSource([['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'X']]);

        $this->sync(['preview' => true])->assertStatus(200)
            ->assertJsonPath('data.result.preview', true)->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, RumpunMataKuliah::count());
    }

    public function test_rumpun_yang_dihapus_lokal_tidak_dipulihkan(): void
    {
        $r = RumpunMataKuliah::create(['kode_rumpun' => 'RMK-SE', 'source_id' => 'S-1', 'nama_rumpun' => 'X']);
        $r->delete();
        $this->fakeSource([['source_id' => 'S-1', 'kode_rumpun' => 'RMK-SE', 'nama_rumpun' => 'X']]);

        $this->sync()->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
        $this->assertSame(0, RumpunMataKuliah::count());
    }

    public function test_gagal_bila_token_belum_dikonfigurasi_dan_user_tanpa_izin_ditolak(): void
    {
        $this->integration->update(['token' => null]);
        $this->sync()->assertStatus(400);

        $this->integration->update(['token' => 'secret']);
        $biasa = User::factory()->create(['is_active' => true]);
        Passport::actingAs($biasa);
        $this->sync()->assertStatus(403);
    }

    public function test_error_sumber_dilaporkan_gagal_tanpa_bocor_detail(): void
    {
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.message', 'Sinkronisasi data OBE dari sumber gagal.');
    }
}
