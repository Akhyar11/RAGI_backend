<?php

namespace Tests\Feature;

use App\Models\Siakad\Dosen;
use App\Models\Siakad\FeederMapping;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeederDosenSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        config(['queue.default' => 'database']);
        $this->seed(\Database\Seeders\IAM\IamApiIntegrationSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        SystemSetting::set('feeder_url', 'http://feeder.test/ws');
        SystemSetting::set('feeder_username', 'u');
        Cache::put('neo_feeder_token', 'T', 60);
    }

    private function login(?string $role = null): void
    {
        $user = User::factory()->create();
        if ($role) {
            DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => DB::table('core_roles')->where('slug', $role)->value('id')]);
        }
        Passport::actingAs($user);
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $this->login('mahasiswa');

        $this->getJson('/api/v1/siakad/feeder-sync/dosen/perlu-sync')->assertStatus(403);
        $this->postJson('/api/v1/siakad/feeder-sync/dosen/sync', ['dosen_ids' => [1]])->assertStatus(403);
        $this->postJson('/api/v1/siakad/feeder-sync/penugasan/sync', ['tahun' => 2026, 'ids' => ['x']])->assertStatus(403);
        foreach (['dosen/prerequisites', 'penugasan/prerequisites', 'penugasan/perlu-sync', 'progress/'.\Illuminate\Support\Str::uuid()] as $url) {
            $this->getJson("/api/v1/siakad/feeder-sync/{$url}")->assertStatus(403);
        }
    }

    public function test_mengisi_id_dari_nidn_dan_mencatat_alasan_gagal(): void
    {
        $this->login('admin_siakad');
        $ada = Dosen::create(['nidn' => '0001', 'nama_lengkap' => 'Ada', 'jenis_kelamin' => 'L']);
        $hilang = Dosen::create(['nidn' => '0002', 'nama_lengkap' => 'Hilang', 'jenis_kelamin' => 'P']);
        $sudah = Dosen::create(['nidn' => '0003', 'nama_lengkap' => 'Sudah', 'jenis_kelamin' => 'L', 'id_feeder' => 'x', 'feeder_raw' => ['nama_dosen' => 'Sudah']]);
        FeederMapping::create(['entity_type' => 'dosen', 'local_id' => $sudah->id, 'feeder_id' => 'x', 'sync_status' => 'synced', 'last_synced_at' => now()]);

        Http::fake(fn ($request) => Http::response(['error_code' => 0, 'data' => str_contains($request['filter'], '0001') ? [['id_dosen' => 'uuid-1', 'nama_dosen' => 'ADA', 'nidn' => '0001', 'jenis_kelamin' => 'L']] : []]));

        $this->getJson('/api/v1/siakad/feeder-sync/dosen/perlu-sync')->assertOk()->assertJsonPath('meta.total', 2);
        $progres = $this->sync([$ada->id, $hilang->id]);
        $this->assertSame(['completed', 1, 1, 100], [$progres['status'], $progres['result']['berhasil'], $progres['result']['gagal'], $progres['progress']]);
        Http::assertSent(fn ($r) => $r['act'] === 'GetListDosen' && $r['limit'] === 500);

        $this->assertSame('uuid-1', $ada->fresh()->id_feeder);
        $this->assertDatabaseHas('core_audit_logs', ['table_name' => 'siakad_dosen', 'record_id' => $ada->id]);
        $this->getJson('/api/v1/siakad/feeder-sync/dosen/perlu-sync')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.pesan', 'Dosen tidak ditemukan di Feeder.');

        $url = '/api/v1/siakad/feeder-sync/dosen/perlu-sync';
        $this->getJson("{$url}?search=ditemukan")->assertJsonPath('meta.total', 1);
        $this->getJson("{$url}?sync_dari=".now()->toDateString())->assertJsonPath('meta.total', 1);
        $this->getJson("{$url}?sync_sampai=2000-01-01")->assertJsonPath('meta.total', 0);
        $this->getJson("{$url}?sync_dari=bukan-tanggal")->assertStatus(422);

        // Diubah sesudah sync terakhir: muncul lagi beserta perbedaannya.
        $this->travel(1)->minutes();
        $sudah->update(['nama_lengkap' => 'Sudah Baru']);

        $this->getJson('/api/v1/siakad/feeder-sync/dosen/perlu-sync?search=Sudah')
            ->assertJsonPath('data.0.alasan', 'Data berubah')
            ->assertJsonPath('data.0.perubahan.0', ['field' => 'Nama', 'lokal' => 'Sudah Baru', 'feeder' => 'Sudah']);
    }

    public function test_dua_dosen_satu_batch_tidak_mendapat_id_yang_sama(): void
    {
        $this->login('admin_siakad');
        $a = Dosen::create(['nidn' => '0009', 'nama_lengkap' => 'A', 'jenis_kelamin' => 'L']);
        $b = Dosen::create(['nidn' => '0008', 'nama_lengkap' => 'B', 'jenis_kelamin' => 'L']);
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => [['id_dosen' => 'uuid-sama']]]));

        $this->assertSame(1, $this->sync([$a->id, $b->id])['result']['gagal']);
        $this->assertSame('uuid-sama', $a->fresh()->id_feeder);
        $this->assertNull($b->fresh()->id_feeder);
    }

    public function test_feeder_gagal_menandai_failed_dan_melepas_lock(): void
    {
        $this->login('admin_siakad');
        $a = Dosen::create(['nidn' => '0007', 'nama_lengkap' => 'A', 'jenis_kelamin' => 'L']);
        Http::fake(fn () => Http::response('rusak', 500));

        $this->assertSame('failed', $this->sync([$a->id])['status']);
        $this->assertTrue(Cache::lock('siakad-dosen-pddikti-sync:lock', 5)->get());
    }

    public function test_tarik_dosen_merinci_gagal_tanpa_membocorkan_sql_dan_menjelaskan_baris_ganda(): void
    {
        $this->login('admin_siakad');
        Http::fake(function ($r) {
            $baris = ['id_dosen' => 'uuid-9', 'nama_dosen' => 'Ganda', 'nidn' => '0009', 'jenis_kelamin' => 'L'];
            $rusak = ['id_dosen' => 'uuid-8', 'nama_dosen' => 'Rusak', 'nidn' => '0008', 'jenis_kelamin' => 'L'];

            return Http::response(['error_code' => 0, 'data' => match ($r['act']) {
                'GetCountDosen' => '3',
                'GetListDosen' => [$baris, $baris, $rusak],
                default => [],
            }]);
        });
        Dosen::creating(function (Dosen $dosen) {
            throw_if($dosen->nidn === '0008', new \PDOException('SQLSTATE rahasia'));
        });

        $data = $this->postJson('/api/v1/siakad/feeder-sync/trigger', ['entity_type' => 'pull_dosen'])->assertOk()->json('data');

        $this->assertStringNotContainsString('SQLSTATE', json_encode($data));
        $this->assertSame([['id' => 'Rusak', 'nama' => 'Rusak', 'status' => 'failed', 'pesan' => 'Gagal disimpan. Detail ada di log server.']], $data['rincian']);
        $this->assertSame('1 baris merujuk dosen yang sama dalam satu tarikan.', $data['alasan_skip'][0]['pesan']);
        $this->postJson('/api/v1/siakad/feeder-sync/trigger', ['entity_type' => 'asal'])->assertStatus(422);
    }

    /** Kirim sync, pastikan antre, lalu jalankan job-nya. */
    private function sync(array $ids): array
    {
        \Illuminate\Support\Facades\Queue::fake();
        $progressId = $this->postJson('/api/v1/siakad/feeder-sync/dosen/sync', ['dosen_ids' => $ids])
            ->assertStatus(202)->json('data.progress_id');
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SyncPddiktiDosenTerpilihJob::class, function ($job) {
            $job->handle();

            return true;
        });

        return $this->getJson("/api/v1/siakad/feeder-sync/progress/{$progressId}")->assertOk()->json('data');
    }
}
