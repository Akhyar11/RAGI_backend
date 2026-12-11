<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\JenisCpl;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeCplSyncTest extends TestCase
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

        foreach (['sikap', 'pengetahuan', 'keterampilan_umum', 'keterampilan_khusus'] as $kode) {
            \Illuminate\Support\Facades\DB::table('spmb_master_referensi')->updateOrInsert(
                ['modul' => 'siakad', 'tipe' => 'kategori_cpl', 'kode' => $kode],
                ['nama' => $kode, 'is_active' => true]
            );
        }

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_cpl')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/cpl', 'token' => 'secret', 'auth_type' => 'header_key']);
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
        return array_merge(['source_id' => 'C-1', 'kode_cpl' => 'CPL-01', 'kode_prodi' => 'TI99', 'kategori' => 'sikap', 'deskripsi' => 'Bertakwa'], $o);
    }

    public function test_terdaftar_dengan_prompt_di_seeder_tanpa_token(): void
    {
        $this->assertSame('syncCpl', $this->integration->sync_handler);
        $this->assertSame('siakad.kurikulum.manage', $this->integration->required_permission);
        $prompt = (string) $this->integration->source_prompt;
        $this->assertStringContainsString('Perumusan CPL', $prompt);
        $this->assertStringContainsString('keterampilan_khusus', $prompt);
        $this->assertStringContainsString('id_feeder_kurikulum', $prompt);
        $this->assertStringContainsString('Jangan mengisi kode_prodi dengan UUID', $prompt);

        $res = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertSame($prompt, $res->json('data.source_prompt'));
        $this->assertStringNotContainsString('secret', $res->getContent());

        $this->seed(IamApiIntegrationSeeder::class);
        $this->assertSame($prompt, $this->integration->fresh()->source_prompt);
    }

    public function test_sync_membuat_cpl_lengkap_dengan_kurikulum_jenis_dan_fallback_feeder(): void
    {
        JenisCpl::create(['kode_jenis' => 'sikap', 'nama_jenis' => 'Sikap']);
        $this->fakeSource([
            $this->row(['kode_kurikulum' => 'K2024', 'kode_jenis' => 'sikap', 'jenis_list' => ['a', 'b']]),
            $this->row(['source_id' => 'C-2', 'kode_cpl' => 'CPL-02', 'kode_prodi' => 'SALAH', 'id_feeder_prodi' => '928ebf72-1544-4df2-8751-dfa52c71c8af', 'kategori' => 'pengetahuan', 'kode_kurikulum' => 'SALAH', 'id_feeder_kurikulum' => 'uuid-kur-2024', 'is_active' => false]),
        ]);

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 2)->assertJsonPath('data.result.failed', 0);
        $c1 = Cpl::where('source_id', 'C-1')->firstOrFail();
        $this->assertSame($this->prodi->id, $c1->program_studi_id);
        $this->assertSame($this->kurikulum->id, $c1->kurikulum_id);
        $this->assertSame(JenisCpl::where('kode_jenis', 'sikap')->value('id'), $c1->jenis_cpl_id);
        $this->assertSame(['a', 'b'], $c1->jenis_list);
        $this->assertTrue($c1->is_active);
        $c2 = Cpl::where('source_id', 'C-2')->firstOrFail();
        $this->assertSame($this->kurikulum->id, $c2->kurikulum_id);
        $this->assertFalse($c2->is_active);
        Http::assertSent(fn ($r) => $r->hasHeader('X-API-KEY', 'secret'));
    }

    public function test_idempoten_update_via_source_id_dan_field_tidak_dikirim_tidak_menimpa(): void
    {
        $this->fakeSource([$this->row(['jenis_list' => ['x']])]);
        $this->sync()->assertJsonPath('data.result.created', 1);

        $this->fakeSource([$this->row(['jenis_list' => ['x']])]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);

        // Hanya deskripsi dikirim: kategori, jenis_list, kurikulum tidak berubah.
        $this->fakeSource([['source_id' => 'C-1', 'kode_prodi' => 'TI99', 'deskripsi' => 'Baru']]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $c = Cpl::where('source_id', 'C-1')->firstOrFail();
        $this->assertSame('Baru', $c->deskripsi);
        $this->assertSame('sikap', $c->kategori);
        $this->assertSame(['x'], $c->jenis_list);
        $this->assertSame(1, Cpl::count());
    }

    public function test_kode_sama_di_prodi_berbeda_ok_adopsi_manual_bentrok_dan_dihapus_lokal(): void
    {
        $prodi2 = ProgramStudi::create(['kode_prodi' => 'SI99', 'nama' => 'SI', 'jenjang' => 'S1', 'is_active' => true]);
        Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-01', 'kategori' => 'sikap', 'deskripsi' => 'Manual']);
        Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-09', 'source_id' => 'LAIN', 'kategori' => 'sikap', 'deskripsi' => 'Lain']);
        Cpl::create(['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-DEL', 'source_id' => 'D-1', 'kategori' => 'sikap', 'deskripsi' => 'Del'])->delete();
        $this->fakeSource([
            $this->row(),
            $this->row(['source_id' => 'C-2', 'kode_prodi' => 'SI99']),
            $this->row(['source_id' => 'C-9', 'kode_cpl' => 'CPL-09']),
            $this->row(['source_id' => 'D-1', 'kode_cpl' => 'CPL-DEL']),
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.kode_bentrok', 1)
            ->assertJsonPath('data.result.skip_reasons.dihapus_lokal', 1);
        $this->assertDatabaseHas('siakad_cpl', ['program_studi_id' => $this->prodi->id, 'kode_cpl' => 'CPL-01', 'source_id' => 'C-1', 'deskripsi' => 'Bertakwa']);
        $this->assertDatabaseHas('siakad_cpl', ['program_studi_id' => $prodi2->id, 'kode_cpl' => 'CPL-01', 'source_id' => 'C-2']);
    }

    public function test_validasi_baris(): void
    {
        $this->fakeSource([
            $this->row(['source_id' => 'A', 'kode_cpl' => 'a', 'kode_prodi' => null]),
            $this->row(['source_id' => 'B', 'kode_cpl' => 'b', 'kode_prodi' => 'X', 'id_feeder_prodi' => '0']),
            $this->row(['source_id' => 'C', 'kode_cpl' => 'c', 'kategori' => 'bukan_aspek']),
            $this->row(['source_id' => 'D', 'kode_cpl' => 'd', 'kode_kurikulum' => 'XXX']),
            $this->row(['source_id' => 'E', 'kode_cpl' => 'e', 'kode_jenis' => 'tidak-ada']),
            $this->row(['source_id' => 'F', 'kode_cpl' => 'f', 'jenis_list' => 'bukan-array']),
            $this->row(['source_id' => 'G', 'kode_cpl' => 'g', 'deskripsi' => '  ']),
            ['source_id' => 'H', 'kode_cpl' => 'h', 'kode_prodi' => 'TI99', 'deskripsi' => 'tanpa kategori'],
            ['kode_prodi' => 'TI99', 'kategori' => 'sikap', 'deskripsi' => 'tanpa identitas'],
            $this->row(['source_id' => 'I', 'kode_cpl' => 'i']),
        ]);

        $this->sync()->assertStatus(200)
            ->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.prodi_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.kategori_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.kurikulum_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.jenis_cpl_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.jenis_list_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.deskripsi_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.kategori_kosong', 1)
            ->assertJsonPath('data.result.skip_reasons.identitas_kosong', 1);
        $this->assertSame(1, Cpl::count());
    }

    public function test_preview_tidak_menulis(): void
    {
        $this->fakeSource([$this->row()]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, Cpl::count());
    }

    public function test_token_kosong_400_upstream_gagal_tanpa_izin_403_dan_uji_koneksi_cek_field(): void
    {
        $this->integration->update(['token' => null]);
        $this->sync()->assertStatus(400);

        $this->integration->update(['token' => 'secret']);
        $this->fakeSource([['source_id' => 'C-1', 'kode_cpl' => 'CPL-01']]); // kategori & deskripsi (wajib) hilang
        $res = $this->postJson("/api/admin/api-integrations/{$this->integration->id}/test")->assertStatus(200)
            ->assertJsonPath('data.field_check.status', 'tidak_cocok');
        $this->assertEqualsCanonicalizing(['kategori', 'deskripsi'], $res->json('data.field_check.missing_required'));

        Http::swap(new Factory());
        Http::fake(['sumber.test/*' => Http::response('boom', 500)]);
        $this->sync()->assertStatus(200)->assertJsonPath('data.status', 'failed');

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }
}
