<?php

namespace Tests\Feature;

use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPenugasan;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use App\Jobs\SyncPddiktiPenugasanDosenJob;
use App\Models\IamApiIntegration;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeederPenugasanSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_baru_disimpan_lalu_muncul_lagi_hanya_bila_berubah(): void
    {
        $this->siapkan();

        $nomor = 'ST-1';
        Http::fake(function ($request) use (&$nomor) {
            if ($request['act'] === 'GetCountPenugasanSemuaDosen') {
                return Http::response(['error_code' => 0, 'data' => '4']);
            }

            return Http::response(['error_code' => 0, 'data' => [
                ['id_registrasi_dosen' => 'reg-0', 'id_dosen' => 'dosen-1', 'id_prodi' => 'prodi-1', 'nama_dosen' => 'Lama', 'id_jns_keluar' => '1'],
                ['id_registrasi_dosen' => 'reg-1', 'id_dosen' => 'dosen-1', 'id_prodi' => 'prodi-1', 'nama_dosen' => 'Ada', 'nomor_surat_tugas' => $nomor, 'tanggal_surat_tugas' => '25-05-2026', 'mulai_surat_tugas' => '25-05-2026', 'a_sp_homebase' => '1'],
                ['id_registrasi_dosen' => 'reg-2', 'id_dosen' => 'asing', 'id_prodi' => 'prodi-1', 'nama_dosen' => 'Zed'],
                ['id_registrasi_dosen' => 'reg-3', 'id_dosen' => 'dosen-1', 'id_prodi' => 'prodi-1', 'nama_dosen' => 'Berakhir', 'id_jns_keluar' => '1'],
            ]]);
        });

        $url = '/api/v1/siakad/feeder-sync/penugasan';
        $this->getJson("{$url}/perlu-sync")->assertOk()->assertJsonPath('meta.tahun', 2026)->assertJsonPath('meta.total', 4);

        $progressId = $this->postJson("{$url}/sync", ['tahun' => 2026, 'ids' => ['reg-1', 'reg-2', 'reg-3']])
            ->assertStatus(202)->json('data.progress_id');
        $this->assertDatabaseCount('siakad_dosen_penugasan', 0);
        // Lock menahan sync kedua selama yang pertama belum selesai.
        $this->postJson("{$url}/sync", ['tahun' => 2026, 'ids' => ['reg-1']])->assertStatus(409);
        $this->jalankanJob();

        $this->getJson("/api/v1/siakad/feeder-sync/progress/{$progressId}")->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.result.berhasil', 1)->assertJsonPath('data.result.gagal', 2)
            // fetched = created + updated + skipped
            ->assertJsonPath('data.result.fetched', 4)->assertJsonPath('data.result.created', 1)->assertJsonPath('data.result.skipped', 3);
        Http::assertSent(fn ($r) => $r['act'] === 'GetListPenugasanDosen' && $r['limit'] === 500 && $r['offset'] === 0);
        $this->assertSame(['ST-1', '2026-05-25'], [DosenPenugasan::first()->nomor_surat_tugas, DosenPenugasan::first()->tanggal_surat_tugas->format('Y-m-d')]);
        $this->assertDatabaseHas('core_audit_logs', ['table_name' => 'siakad_dosen_penugasan']);
        $this->getJson("{$url}/perlu-sync")->assertJsonPath('meta.total', 3);

        $nomor = 'ST-2';
        Cache::forget('feeder_penugasan_2026_1');
        $this->getJson("{$url}/perlu-sync?search=Ada")
            ->assertJsonPath('data.0.alasan', 'Berubah')
            ->assertJsonPath('data.0.perubahan.0', ['field' => 'No. surat', 'lokal' => 'ST-1', 'feeder' => 'ST-2']);

        // Sync ulang data yang sama tidak membuat baris baru.
        Queue::fake();
        $this->postJson("{$url}/sync", ['tahun' => 2026, 'ids' => ['reg-1']])->assertStatus(202);
        $this->jalankanJob();
        $this->assertDatabaseCount('siakad_dosen_penugasan', 1);

        // Gangguan Feeder: progres gagal dan lock dilepas.
        Queue::fake();
        Cache::forget('neo_feeder_token');
        $progressId = $this->postJson("{$url}/sync", ['tahun' => 2026, 'ids' => ['reg-1']])->assertStatus(202)->json('data.progress_id');
        SystemSetting::set('feeder_username', '');
        $this->jalankanJob();
        $this->getJson("/api/v1/siakad/feeder-sync/progress/{$progressId}")->assertJsonPath('data.status', 'failed');
        $this->assertTrue(Cache::lock('siakad-penugasan-pddikti-sync:lock', 5)->get());

        // Tanpa semester Ganjil: ditolak sebelum antre.
        $this->postJson("{$url}/sync", ['tahun' => 2019, 'ids' => ['reg-1']])
            ->assertStatus(422)->assertJsonPath('errors.prasyarat.0', 'Semester Ganjil 2019');
        $this->getJson("{$url}/prerequisites?tahun=2019")->assertOk()->assertJsonPath('data.0.ready', false);
    }

    public function test_registry_idempoten_dan_uji_koneksi_tidak_menulis(): void
    {
        $this->seed(IamApiIntegrationSeeder::class);
        IamApiIntegration::where('key', 'siakad_penugasan_dosen')->update(['is_active' => false]);
        $this->seed(IamApiIntegrationSeeder::class);

        $this->assertSame(1, IamApiIntegration::where('key', 'siakad_penugasan_dosen')->count());
        $this->assertFalse((bool) IamApiIntegration::where('key', 'siakad_penugasan_dosen')->value('is_active'));

        SystemSetting::set('feeder_url', 'http://feeder.test/ws');
        SystemSetting::set('feeder_username', 'u');
        Cache::put('neo_feeder_token', 'T', 60);
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => [['id_registrasi_dosen' => 'r']]]));

        $hasil = app(\App\Services\Siakad\FeederPenugasanSyncService::class)->testPddiktiConnection('GetListPenugasanDosen');

        $this->assertTrue($hasil['read_only']);
        $this->assertDatabaseCount('siakad_dosen_penugasan', 0);
    }

    public function test_tiap_batch_disimpan_sebelum_batch_berikutnya(): void
    {
        $this->siapkan();
        $penuh = array_fill(0, 499, ['bukan' => 'penugasan']);
        $penuh[] = ['id_registrasi_dosen' => 'reg-1', 'id_dosen' => 'dosen-1', 'id_prodi' => 'prodi-1', 'nama_dosen' => 'Ada'];
        $tersimpan = null;
        $progres = null;
        $progressId = (string) \Illuminate\Support\Str::uuid();
        $key = 'siakad-penugasan-pddikti-sync:'.$progressId;
        Cache::put($key, ['progress_id' => $progressId, 'options' => ['tahun' => 2026]], 600);
        Http::fake(function ($request) use ($penuh, $key, &$tersimpan, &$progres) {
            if ($request['act'] === 'GetCountPenugasanSemuaDosen') {
                return Http::response(['error_code' => 0, 'data' => '501']);
            }
            if ($request['offset'] === 500) {
                $tersimpan = DosenPenugasan::count();
                $progres = Cache::get($key)['processed'] ?? null;

                return Http::response(['error_code' => 0, 'data' => [['bukan' => 'penugasan']]]);
            }

            return Http::response(['error_code' => 0, 'data' => $penuh]);
        });

        $hasil = $this->proses($progressId);

        $this->assertSame([1, 500], [$tersimpan, $progres]);
        $this->assertSame([501, 1, 500], [$hasil['fetched'], $hasil['created'], $hasil['skipped']]);
    }

    public function test_batas_halaman_menggagalkan_sync(): void
    {
        $this->siapkan();
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => array_fill(0, 500, ['bukan' => 'penugasan'])]));

        $this->expectException(\App\Services\Siakad\FeederException::class);
        $this->proses();
    }

    public function test_jalur_iam_menegakkan_prasyarat(): void
    {
        $this->siapkan();
        DB::table('core_user_roles')->insert(['user_id' => auth()->id() ?? User::latest('id')->value('id'), 'role_id' => DB::table('core_roles')->where('slug', 'superadmin')->value('id')]);
        DB::table('siakad_dosen')->update(['id_feeder' => null]);
        $id = IamApiIntegration::where('key', 'siakad_penugasan_dosen')->value('id');

        $this->postJson("/api/admin/api-integrations/{$id}/sync")->assertStatus(422)->assertJsonPath('errors.prasyarat.0', 'Dosen ber-ID Feeder');
        $this->getJson("/api/admin/api-integrations/{$id}/prerequisites")->assertOk()->assertJsonPath('data.1.ready', false);
        Queue::assertNothingPushed();
    }

    private function proses(?string $progressId = null): array
    {
        return app(\App\Services\Siakad\FeederPenugasanSyncService::class)
            ->processPddikti(IamApiIntegration::where('key', 'siakad_penugasan_dosen')->firstOrFail(), $progressId);
    }

    private function siapkan(): void
    {
        $this->setUpPassport();
        config(['queue.default' => 'database']);
        Queue::fake();
        $this->seed(IamApiIntegrationSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        SystemSetting::set('feeder_url', 'http://feeder.test/ws');
        SystemSetting::set('feeder_username', 'u');
        Cache::put('neo_feeder_token', 'T', 600);

        $user = User::factory()->create();
        DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => DB::table('core_roles')->where('slug', 'admin_siakad')->value('id')]);
        Passport::actingAs($user);

        $prodiId = DB::table('siakad_program_studi')->value('id');
        if (! $prodiId) {
            $fakultas = \App\Models\Siakad\Fakultas::create(['kode' => 'F', 'nama' => 'F']);
            $prodiId = \App\Models\Siakad\ProgramStudi::create(['fakultas_id' => $fakultas->id, 'kode' => 'P', 'kode_prodi' => 'P', 'nama' => 'P', 'jenjang' => 'D3'])->id;
        }
        DB::table('siakad_program_studi')->where('id', $prodiId)->update(['id_feeder' => 'prodi-1']);
        \App\Models\Siakad\TahunAkademik::query()->update(['is_active' => false]);
        \App\Models\Siakad\TahunAkademik::updateOrCreate(['id_feeder' => '20261'], [
            'kode' => '20261', 'nama' => '2026/2027 Ganjil', 'semester' => 'ganjil', 'tahun_mulai' => 2026, 'tahun_selesai' => 2027,
            'tanggal_mulai' => '2026-09-01', 'tanggal_selesai' => '2027-01-31', 'is_active' => true,
        ]);
        Dosen::create(['nidn' => '0001', 'nama_lengkap' => 'Ada', 'jenis_kelamin' => 'L', 'id_feeder' => 'dosen-1']);
    }

    private function jalankanJob(): void
    {
        Queue::assertPushed(SyncPddiktiPenugasanDosenJob::class, function ($job) {
            $job->handle();

            return true;
        });
    }
}
