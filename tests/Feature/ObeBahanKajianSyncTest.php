<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\BahanKajian;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeBahanKajianSyncTest extends TestCase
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

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_bahan_kajian')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/bahan-kajian', 'token' => 'secret', 'auth_type' => 'header_key']);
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
        return array_merge(['source_id' => 'B-1', 'kode_bk' => 'BK-01', 'nama_bk' => 'Rekayasa Perangkat Lunak', 'kode_prodi' => 'TI99'], $o);
    }

    public function test_sync_membuat_bahan_kajian_lalu_idempoten_dan_update(): void
    {
        $this->fakeSource([$this->row(['kode_kurikulum' => 'K2024', 'deskripsi' => 'Uraian'])]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 1);
        $bk = BahanKajian::firstOrFail();
        $this->assertSame('B-1', $bk->source_id);
        $this->assertSame($this->prodi->id, $bk->program_studi_id);
        $this->assertSame($this->kurikulum->id, $bk->kurikulum_id);

        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);

        $this->fakeSource([$this->row(['nama_bk' => 'Nama Baru'])]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertSame('Nama Baru', $bk->fresh()->nama_bk);
        $this->assertSame($this->kurikulum->id, $bk->fresh()->kurikulum_id); // field tak dikirim tidak berubah
    }

    public function test_koordinator_dipetakan_dan_nidn_tak_dikenal_hanya_peringatan(): void
    {
        $dosen = Dosen::create(['nama_lengkap' => 'Dosen BK', 'nidn' => '0011223344', 'program_studi_id' => $this->prodi->id]);
        $this->fakeSource([
            $this->row(['nidn_koordinator' => '0011223344']),
            $this->row(['source_id' => 'B-2', 'kode_bk' => 'BK-02', 'nidn_koordinator' => '9999999999']),
        ]);
        $this->sync()->assertJsonPath('data.result.created', 2)
            ->assertJsonPath('data.result.skip_reasons.peringatan_koordinator_tidak_ditemukan', 1);
        $this->assertSame($dosen->id, BahanKajian::where('source_id', 'B-1')->value('koordinator_id'));
        $this->assertNull(BahanKajian::where('source_id', 'B-2')->value('koordinator_id'));

        // NIDN tidak dikenal tidak menghapus koordinator yang sudah ada; null eksplisit mengosongkan.
        $this->fakeSource([$this->row(['nidn_koordinator' => '9999999999'])]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.peringatan_koordinator_tidak_ditemukan', 1);
        $this->assertSame($dosen->id, BahanKajian::where('source_id', 'B-1')->value('koordinator_id'));

        $this->fakeSource([$this->row(['nidn_koordinator' => null])]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertNull(BahanKajian::where('source_id', 'B-1')->value('koordinator_id'));
    }

    public function test_baris_tanpa_prodi_atau_referensi_tidak_ditemukan_dilewati_dan_manual_diadopsi(): void
    {
        $manual = BahanKajian::create(['program_studi_id' => $this->prodi->id, 'kode_bk' => 'BK-09', 'nama_bk' => 'Manual']);
        $this->fakeSource([
            $this->row(['kode_prodi' => null]),
            $this->row(['source_id' => 'B-2', 'kode_prodi' => 'XX']),
            $this->row(['source_id' => 'B-3', 'kode_kurikulum' => 'TIDAKADA']),
            $this->row(['source_id' => 'B-4', 'nama_bk' => null]),
            $this->row(['source_id' => 'B-9', 'kode_bk' => 'BK-09']),
        ]);
        $this->sync()->assertJsonPath('data.result.created', 0)->assertJsonPath('data.result.updated', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.kurikulum_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.nama_kosong', 1);
        $this->assertSame('B-9', $manual->fresh()->source_id);
    }

    public function test_preview_tidak_menulis_dan_bk_terhapus_tidak_dipulihkan(): void
    {
        $this->fakeSource([$this->row()]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, BahanKajian::count());

        $this->sync();
        BahanKajian::firstOrFail()->delete();
        $this->sync()->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
        $this->assertSame(0, BahanKajian::count());
    }

    public function test_upstream_gagal_tanpa_izin_403_dan_prompt_dari_seeder_tanpa_token(): void
    {
        $show = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertStringContainsString('Perumusan Bahan Kajian', $show->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $show->getContent());

        $this->seed(IamApiIntegrationSeeder::class);
        $this->assertSame('https://sumber.test/api/obe/bahan-kajian', $this->integration->fresh()->url_api);
        $this->assertSame('secret', $this->integration->fresh()->getDecryptedToken());

        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertJsonPath('data.status', 'failed');

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }
}
