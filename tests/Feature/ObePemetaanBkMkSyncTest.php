<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\BahanKajian;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObePemetaanBkMkSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private Kurikulum $kurikulum;
    private BahanKajian $bk;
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

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'TI99', 'nama' => 'Teknik Informatika', 'jenjang' => 'S1', 'is_active' => true]);
        $this->kurikulum = Kurikulum::create(['program_studi_id' => $this->prodi->id, 'kode' => 'K2024', 'nama' => 'K', 'tahun_berlaku' => 2024, 'is_active' => true]);
        $this->bk = BahanKajian::create(['program_studi_id' => $this->prodi->id, 'kurikulum_id' => $this->kurikulum->id, 'kode_bk' => 'BK-01', 'source_id' => 'BK-S1', 'nama_bk' => 'BK']);
        $this->mk = $this->matkul($this->kurikulum->id, 'MK01', 'feeder-mk-1');

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_pemetaan_bk_mk')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/pemetaan-bk-mk', 'token' => 'secret', 'auth_type' => 'header_key']);
    }

    private function matkul(int $kurikulumId, string $kode, string $feeder): MataKuliah
    {
        return MataKuliah::create(['kurikulum_id' => $kurikulumId, 'kode_mk' => $kode, 'id_feeder' => $feeder, 'nama' => $kode, 'total_sks' => 2, 'sks_teori' => 2, 'sks_praktik' => 0, 'semester_anjuran' => 1, 'is_active' => true]);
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
        return \Illuminate\Support\Facades\DB::table('siakad_mata_kuliah_bahan_kajian')->count();
    }

    public function test_terdaftar_dengan_prompt_tanpa_token(): void
    {
        $this->assertSame('syncPemetaanBkMk', $this->integration->sync_handler);
        $prompt = (string) $this->integration->source_prompt;
        $this->assertStringContainsString('SATU BARIS = SATU TAUTAN', $prompt);
        $this->assertStringContainsString('id_feeder_mk', $prompt);
        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertStringNotContainsString('secret', $res->getContent());
    }

    public function test_tautan_lewat_feeder_atau_kode_dalam_kurikulum_bk_lalu_idempoten(): void
    {
        $mk2 = $this->matkul($this->kurikulum->id, 'MK02', 'feeder-mk-2');
        $rows = [
            ['bk_source_id' => 'BK-S1', 'id_feeder_mk' => 'feeder-mk-1'],
            ['kode_bk' => 'BK-01', 'kode_mk' => 'MK02', 'kode_prodi' => 'TI99'],
        ];
        $this->fakeSource($rows);
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 2);
        $this->assertDatabaseHas('siakad_mata_kuliah_bahan_kajian', ['bahan_kajian_id' => $this->bk->id, 'mata_kuliah_id' => $mk2->id]);

        $this->fakeSource($rows);
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 2);
        $this->fakeSource([]);
        $this->sync();
        $this->assertSame(2, $this->links()); // tidak pernah melepas
    }

    public function test_validasi_baris(): void
    {
        $kurikulumLain = Kurikulum::create(['program_studi_id' => $this->prodi->id, 'kode' => 'K2020', 'nama' => 'L', 'tahun_berlaku' => 2020, 'is_active' => true]);
        $this->matkul($kurikulumLain->id, 'MK01', 'feeder-lain');
        $prodi2 = ProgramStudi::create(['kode_prodi' => 'SI99', 'nama' => 'SI', 'jenjang' => 'S1', 'is_active' => true]);
        $kur2 = Kurikulum::create(['program_studi_id' => $prodi2->id, 'kode' => 'S2024', 'nama' => 'S', 'tahun_berlaku' => 2024, 'is_active' => true]);
        $this->matkul($kur2->id, 'SI01', 'feeder-si');

        $this->fakeSource([
            ['id_feeder_mk' => 'feeder-mk-1'],
            ['bk_source_id' => 'BK-S1'],
            ['kode_bk' => 'BK-01', 'kode_mk' => 'MK01'],
            ['bk_source_id' => 'TIDAK-ADA', 'id_feeder_mk' => 'feeder-mk-1'],
            ['bk_source_id' => 'BK-S1', 'id_feeder_mk' => 'tidak-ada', 'kode_mk' => 'MK01'],
            ['bk_source_id' => 'BK-S1', 'id_feeder_mk' => 'feeder-si'],
            ['bk_source_id' => 'BK-S1', 'id_feeder_mk' => 'feeder-lain'],
            ['bk_source_id' => 'BK-S1', 'kode_mk' => 'MK01'], // kode sama di 2 kurikulum: dipakai kurikulum BK
        ]);
        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.bk_identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.mk_identitas_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.bk_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.mk_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.beda_prodi', 1)
            ->assertJsonPath('data.result.skip_reasons.beda_kurikulum', 1);
        $this->assertDatabaseHas('siakad_mata_kuliah_bahan_kajian', ['mata_kuliah_id' => $this->mk->id]);
    }

    public function test_preview_tidak_menulis_dan_tanpa_izin_403(): void
    {
        $this->fakeSource([['bk_source_id' => 'BK-S1', 'id_feeder_mk' => 'feeder-mk-1']]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, $this->links());

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }
}
