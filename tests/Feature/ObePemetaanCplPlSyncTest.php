<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\ProfilLulusan;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObePemetaanCplPlSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private ProfilLulusan $pl;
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

        $this->pl = ProfilLulusan::create(['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-01', 'source_id' => 'PL-S1', 'nama' => 'PL', 'deskripsi' => 'x']);
        $this->cpl = Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-01', 'source_id' => 'CPL-S1', 'kategori' => 'sikap', 'deskripsi' => 'x']);

        foreach (['sikap', 'pengetahuan', 'keterampilan_umum', 'keterampilan_khusus'] as $kode) {
            \Illuminate\Support\Facades\DB::table('spmb_master_referensi')->updateOrInsert(
                ['modul' => 'siakad', 'tipe' => 'kategori_cpl', 'kode' => $kode],
                ['nama' => $kode, 'is_active' => true]
            );
        }

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_pemetaan_cpl_pl')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/pemetaan-cpl-pl', 'token' => 'secret', 'auth_type' => 'header_key']);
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

    private function links(): int
    {
        return \Illuminate\Support\Facades\DB::table('siakad_profil_lulusan_cpl')->count();
    }

    public function test_terdaftar_dengan_prompt_di_seeder_tanpa_token(): void
    {
        $this->assertSame('syncPemetaanCplPl', $this->integration->sync_handler);
        $this->assertSame('siakad.kurikulum.manage', $this->integration->required_permission);
        $prompt = (string) $this->integration->source_prompt;
        $this->assertStringContainsString('SATU BARIS = SATU TAUTAN', $prompt);
        $this->assertStringContainsString('TIDAK dilepas', $prompt);
        $this->assertStringContainsString('Jangan mengisi kode_prodi dengan UUID', $prompt);

        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertSame($prompt, $res->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $res->getContent());
        $this->seed(IamApiIntegrationSeeder::class);
        $this->assertSame($prompt, $this->integration->fresh()->source_prompt);
    }

    public function test_tautan_lewat_source_id_kode_dan_fallback_feeder_lalu_idempoten(): void
    {
        $pl2 = ProfilLulusan::create(['program_studi_id' => $this->prodi->id, 'kode_pl' => 'PL-02', 'nama' => 'PL2', 'deskripsi' => 'x']);
        $cpl2 = Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-02', 'kategori' => 'sikap', 'deskripsi' => 'x']);
        $rows = [
            ['pl_source_id' => 'PL-S1', 'cpl_source_id' => 'CPL-S1'], // tanpa prodi: sama-sama source_id
            ['kode_pl' => 'PL-02', 'kode_cpl' => 'CPL-02', 'kode_prodi' => 'TI99'],
            ['kode_pl' => 'PL-01', 'cpl_source_id' => 'CPL-S1', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '928ebf72-1544-4df2-8751-dfa52c71c8af'],
        ];
        $this->fakeSource($rows);
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 2)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
        $this->assertSame(2, $this->links());
        $this->assertDatabaseHas('siakad_profil_lulusan_cpl', ['profil_lulusan_id' => $pl2->id, 'cpl_id' => $cpl2->id]);

        $this->fakeSource($rows);
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 3);
        $this->assertSame(2, $this->links());
    }

    public function test_tautan_lama_tidak_dilepas_bila_hilang_dari_sumber(): void
    {
        $this->pl->cpls()->attach($this->cpl->id);
        $this->fakeSource([]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 0);
        $this->assertSame(1, $this->links());
    }

    public function test_validasi_baris(): void
    {
        $prodi2 = ProgramStudi::create(['kode_prodi' => 'SI99', 'nama' => 'SI', 'jenjang' => 'S1', 'is_active' => true]);
        $cplLain = Cpl::create(['program_studi_id' => $prodi2->id, 'kode_cpl' => 'CPL-X', 'source_id' => 'CPL-SX', 'kategori' => 'sikap', 'deskripsi' => 'x']);
        $dihapus = Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-D', 'source_id' => 'CPL-SD', 'kategori' => 'sikap', 'deskripsi' => 'x']);
        $dihapus->delete();
        $this->fakeSource([
            ['cpl_source_id' => 'CPL-S1'],                                                          // pl identitas kosong
            ['pl_source_id' => 'PL-S1'],                                                            // cpl identitas kosong
            ['kode_pl' => 'PL-01', 'kode_cpl' => 'CPL-01'],                                         // prodi kosong
            ['kode_pl' => 'PL-01', 'kode_cpl' => 'CPL-01', 'kode_prodi' => 'X', 'id_feeder_prodi' => '0'], // prodi tidak ditemukan
            ['pl_source_id' => 'TIDAK-ADA', 'cpl_source_id' => 'CPL-S1'],                           // pl tidak ditemukan
            ['pl_source_id' => 'PL-S1', 'cpl_source_id' => 'CPL-SD'],                               // cpl dihapus = tidak ditemukan
            ['pl_source_id' => 'PL-S1', 'cpl_source_id' => 'CPL-SX'],                               // beda prodi
            ['pl_source_id' => 'PL-S1', 'cpl_source_id' => 'CPL-S1'],                               // valid
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.pl_identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.cpl_identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.pl_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.cpl_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.beda_prodi', 1);
        $this->assertSame(1, $this->links());
    }

    public function test_preview_tidak_menulis(): void
    {
        $this->fakeSource([['pl_source_id' => 'PL-S1', 'cpl_source_id' => 'CPL-S1']]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, $this->links());
    }

    public function test_token_kosong_400_upstream_gagal_tanpa_izin_403_dan_uji_koneksi_cek_field(): void
    {
        $this->integration->update(['token' => null]);
        $this->sync()->assertStatus(400);

        $this->integration->update(['token' => 'secret']);
        $this->fakeSource([['kode_pl' => 'PL-01', 'kode_cpl' => 'CPL-01', 'nama_salah' => 'x']]);
        $this->postJson("/api/admin/api-integrations/{$this->integration->id}/test")->assertStatus(200)
            ->assertJsonPath('data.field_check.status', 'sebagian')
            ->assertJsonPath('data.field_check.extra_fields', ['nama_salah']);

        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.status', 'failed');

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }
}
