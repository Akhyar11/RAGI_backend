<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\ProfilLulusan;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeProfilLulusanSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private Kurikulum $kurikulum;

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

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_profil_lulusan')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/profil-lulusan', 'token' => 'secret', 'auth_type' => 'header_key']);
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

    public function test_terdaftar_dengan_handler_permission_dan_prompt_di_seeder_tanpa_token(): void
    {
        $this->assertSame('syncProfilLulusan', $this->integration->sync_handler);
        $this->assertSame('siakad.kurikulum.manage', $this->integration->required_permission);

        $prompt = (string) $this->integration->source_prompt;
        $this->assertStringContainsString('Profil Lulusan', $prompt);
        $this->assertStringContainsString('id_feeder_prodi', $prompt);
        $this->assertStringContainsString('Jangan mengisi kode_prodi dengan UUID', $prompt);

        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertSame($prompt, $res->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $res->getContent());

        $this->seed(IamApiIntegrationSeeder::class);
        $this->assertSame($prompt, $this->integration->fresh()->source_prompt);
        $this->assertSame('https://sumber.test/api/obe/profil-lulusan', $this->integration->fresh()->url_api);
    }

    public function test_sync_membuat_pl_dengan_prodi_kode_dan_fallback_feeder_serta_kurikulum(): void
    {
        $this->fakeSource([
            ['source_id' => 'P-1', 'kode_pl' => 'PL-01', 'nama' => 'Pengembang', 'kode_prodi' => 'TI99', 'kode_kurikulum' => 'K2024', 'deskripsi' => 'Desk', 'urutan' => 1],
            ['source_id' => 'P-2', 'kode_pl' => 'PL-02', 'nama' => 'Analis', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '928ebf72-1544-4df2-8751-dfa52c71c8af'],
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 2)->assertJsonPath('data.result.failed', 0);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['source_id' => 'P-1', 'program_studi_id' => $this->prodi->id, 'kurikulum_id' => $this->kurikulum->id, 'deskripsi' => 'Desk', 'urutan' => 1]);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['source_id' => 'P-2', 'program_studi_id' => $this->prodi->id, 'kurikulum_id' => null, 'deskripsi' => '', 'urutan' => 1]);
        Http::assertSent(fn ($r) => $r->hasHeader('X-API-KEY', 'secret'));
    }

    public function test_sync_ulang_update_berdasarkan_source_id_dan_idempoten(): void
    {
        $row = ['source_id' => 'P-1', 'kode_pl' => 'PL-01', 'nama' => 'Lama', 'kode_prodi' => 'TI99'];
        $this->fakeSource([$row]);
        $this->sync()->assertJsonPath('data.result.created', 1);

        $this->fakeSource([array_merge($row, ['nama' => 'Baru', 'urutan' => 4])]);
        $this->sync()->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.created', 0);
        $this->assertSame(1, ProfilLulusan::count());
        $this->assertDatabaseHas('siakad_profil_lulusan', ['source_id' => 'P-1', 'nama' => 'Baru', 'urutan' => 4]);

        $this->fakeSource([array_merge($row, ['nama' => 'Baru', 'urutan' => 4])]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
    }

    public function test_kode_pl_sama_di_prodi_berbeda_bukan_bentrok_dan_baris_manual_diadopsi(): void
    {
        $prodi2 = ProgramStudi::create(['kode_prodi' => 'SI99', 'nama' => 'Sistem Informasi', 'jenjang' => 'S1', 'is_active' => true]);
        ProfilLulusan::create(['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-01', 'nama' => 'Manual', 'deskripsi' => 'x']);
        $this->fakeSource([
            ['source_id' => 'P-1', 'kode_pl' => 'PL-01', 'nama' => 'TI', 'kode_prodi' => 'TI99'],
            ['source_id' => 'P-2', 'kode_pl' => 'PL-01', 'nama' => 'SI', 'kode_prodi' => 'SI99'],
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.created', 1);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-01', 'source_id' => 'P-1', 'nama' => 'TI', 'deskripsi' => 'x']);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['program_studi_id' => $prodi2->id, 'kode_pl' => 'PL-01', 'source_id' => 'P-2']);
    }

    public function test_kode_bentrok_dan_dihapus_lokal_dilewati(): void
    {
        ProfilLulusan::create(['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-09', 'source_id' => 'LAIN', 'nama' => 'Milik Lain', 'deskripsi' => 'x']);
        ProfilLulusan::create(['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-DEL', 'source_id' => 'D-1', 'nama' => 'Dihapus', 'deskripsi' => 'x'])->delete();
        $this->fakeSource([
            ['source_id' => 'P-9', 'kode_pl' => 'PL-09', 'nama' => 'Bentrok', 'kode_prodi' => 'TI99'],
            ['source_id' => 'D-1', 'kode_pl' => 'PL-DEL', 'nama' => 'Hidup?', 'kode_prodi' => 'TI99'],
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.skip_reasons.kode_bentrok', 1)
            ->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['kode_pl' => 'PL-09', 'nama' => 'Milik Lain']);
    }

    public function test_validasi_prodi_wajib_kurikulum_urutan_nama_dan_identitas(): void
    {
        $this->fakeSource([
            ['source_id' => 'A', 'kode_pl' => 'a', 'nama' => 'A'],
            ['source_id' => 'B', 'kode_pl' => 'b', 'nama' => 'B', 'kode_prodi' => 'TIDAKADA', 'id_feeder_prodi' => '00000000-0000-0000-0000-000000000000'],
            ['source_id' => 'C', 'kode_pl' => 'c', 'nama' => 'C', 'kode_prodi' => 'TI99', 'kode_kurikulum' => 'XXX'],
            ['source_id' => 'D', 'kode_pl' => 'd', 'nama' => 'D', 'kode_prodi' => 'TI99', 'urutan' => 'abc'],
            ['source_id' => 'E', 'kode_pl' => 'e', 'kode_prodi' => 'TI99'],
            ['nama' => 'Tanpa identitas', 'kode_prodi' => 'TI99'],
            ['source_id' => 'F', 'nama' => 'Tanpa kode', 'kode_prodi' => 'TI99'],
            ['source_id' => 'G', 'kode_pl' => 'g', 'nama' => 'Valid', 'kode_prodi' => 'TI99', 'urutan' => '3'],
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.kurikulum_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.urutan_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.nama_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.kode_kosong', 1);
        $this->assertSame(1, ProfilLulusan::count());
    }

    public function test_field_tidak_dikirim_tidak_menimpa_dan_preview_tidak_menulis(): void
    {
        ProfilLulusan::create(['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-01', 'source_id' => 'P-1', 'nama' => 'Lama', 'deskripsi' => 'Lokal', 'urutan' => 7, 'kurikulum_id' => $this->kurikulum->id]);
        $this->fakeSource([['source_id' => 'P-1', 'kode_pl' => 'PL-01', 'nama' => 'Baru', 'kode_prodi' => 'TI99']]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.updated', 1);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['source_id' => 'P-1', 'nama' => 'Lama']);

        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['source_id' => 'P-1', 'nama' => 'Baru', 'deskripsi' => 'Lokal', 'urutan' => 7, 'kurikulum_id' => $this->kurikulum->id]);
    }

    public function test_kurikulum_fallback_id_feeder_kurikulum(): void
    {
        $this->fakeSource([['source_id' => 'P-1', 'kode_pl' => 'PL-01', 'nama' => 'A', 'kode_prodi' => 'TI99', 'kode_kurikulum' => 'SALAH', 'id_feeder_kurikulum' => 'uuid-kur-2024']]);
        $this->sync()->assertJsonPath('data.result.created', 1);
        $this->assertDatabaseHas('siakad_profil_lulusan', ['source_id' => 'P-1', 'kurikulum_id' => $this->kurikulum->id]);
    }

    public function test_token_kosong_400_upstream_gagal_dan_tanpa_izin_403(): void
    {
        $this->integration->update(['token' => null]);
        $this->sync()->assertStatus(400);

        $this->integration->update(['token' => 'secret']);
        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.status', 'failed');

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }

    public function test_uji_koneksi_memeriksa_kecocokan_field(): void
    {
        $this->fakeSource([['kode_pl' => 'PL-01', 'kode_prodi' => 'TI99']]); // nama (wajib) tidak dikirim
        $this->postJson("/api/admin/api-integrations/{$this->integration->id}/test")->assertStatus(200)
            ->assertJsonPath('data.field_check.status', 'tidak_cocok')
            ->assertJsonPath('data.field_check.missing_required', ['nama']);
    }
}
