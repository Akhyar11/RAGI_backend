<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeederKelasSyncTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/siakad/feeder-sync/kelas';

    private Kelas $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'services.neo_feeder.push_kelas_enabled' => true]);
        $this->seed([RoleSeeder::class, PermissionSeeder::class, IamApiIntegrationSeeder::class]);
        DB::table('core_system_settings')->insert([
            ['key' => 'NEO_FEEDER_URL', 'value' => 'http://feeder.test/ws'],
            ['key' => 'NEO_FEEDER_USERNAME', 'value' => 'u'],
            ['key' => 'NEO_FEEDER_PASSWORD', 'value' => 'p'],
        ]);
        Cache::put('neo_feeder_token', 'token', 300);

        $prodi = ProgramStudi::create(['kode_prodi' => 'TRPL', 'nama' => 'TRPL', 'jenjang' => 'D4', 'id_feeder' => 'prodi-1']);
        $ta = TahunAkademik::create(['kode' => '20262', 'nama' => '2026/2027 Genap', 'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true, 'id_feeder' => '20262']);
        $kurikulum = Kurikulum::create(['kode' => 'K1', 'nama' => 'K1', 'program_studi_id' => $prodi->id, 'tahun_berlaku' => 2026]);
        $mk = MataKuliah::create(['kode_mk' => 'SO', 'nama' => 'Sistem Operasi', 'kurikulum_id' => $kurikulum->id, 'total_sks' => 3, 'sks_teori' => 3, 'sks_praktik' => 0, 'id_feeder' => 'mk-1']);
        $this->kelas = Kelas::create(['mata_kuliah_id' => $mk->id, 'tahun_akademik_id' => $ta->id, 'program_studi_id' => $prodi->id, 'kode_kelas' => 'SO-25A', 'nama_kelas' => 'SISTEM OPERASI 25A', 'kapasitas' => 30, 'status' => 'aktif']);

        $user = User::factory()->create();
        DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => DB::table('core_roles')->where('slug', 'admin_siakad')->value('id')]);
        Passport::actingAs($user);
    }

    public function test_kelas_baru_dikirim_sekali_lalu_hilang_dari_daftar(): void
    {
        Http::fake(fn ($r) => Http::response(['error_code' => 0, 'data' => $r['act'] === 'InsertKelasKuliah' ? ['id_kelas_kuliah' => 'kk-1'] : []]));

        $this->getJson(self::URL.'/perlu-sync')->assertOk()->assertJsonPath('data.0.nama_feeder', '25A')->assertJsonPath('data.0.alasan', 'baru');
        $hasil = $this->sync()['result'];

        $this->assertSame([1, 1, 0], [$hasil['created'], $hasil['berhasil'], $hasil['gagal']]);
        $this->assertSame('kk-1', $this->kelas->fresh()->id_feeder);
        Http::assertSent(fn ($r) => $r['act'] === 'InsertKelasKuliah' && $r['record']['id_matkul'] === 'mk-1' && $r['record']['nama_kelas_kuliah'] === '25A' && $r['record']['id_semester'] === '20262');
        Http::assertSent(fn ($r) => $r['act'] === 'GetListKelasKuliah' && $r['limit'] === 500);
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('meta.total', 0);

        $this->travel(1)->minutes();
        $this->kelas->fresh()->update(['kapasitas' => 35]);
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('data.0.alasan', 'berubah');
        $this->sync();
        Http::assertSent(fn ($r) => $r['act'] === 'UpdateKelasKuliah' && $r['key']['id_kelas_kuliah'] === 'kk-1');
    }

    public function test_kelas_yang_sudah_ada_ditautkan_tanpa_insert(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => [['id_kelas_kuliah' => 'kk-lama', 'id_prodi' => 'prodi-1', 'nama_kelas_kuliah' => '25A']]]));

        $this->assertSame(1, $this->sync()['result']['updated']);
        $this->assertSame('kk-lama', $this->kelas->fresh()->id_feeder);
        Http::assertNotSent(fn ($r) => $r['act'] === 'InsertKelasKuliah');
        Http::assertSent(fn ($r) => $r['act'] === 'UpdateKelasKuliah' && $r['record']['kapasitas'] === 30);
    }

    public function test_penolakan_feeder_dicatat_dan_lock_dilepas(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 5, 'error_desc' => 'Ditolak Feeder', 'data' => []]));

        $pesan = $this->sync()['result']['rincian'][0]['pesan'];
        $this->assertStringContainsString('(kode 5)', $pesan);
        $this->assertStringNotContainsString('Ditolak Feeder', $pesan);
        $this->assertNull($this->kelas->fresh()->id_feeder);
        $this->getJson(self::URL.'/perlu-sync?alasan=gagal')->assertJsonPath('meta.total', 1);
        $this->assertTrue(Cache::lock('siakad-kelas-kuliah-pddikti-push:lock', 5)->get());
    }

    public function test_koneksi_putus_pada_satu_kelas_tidak_menghentikan_yang_lain(): void
    {
        $kedua = $this->kelas->replicate()->fill(['kode_kelas' => 'SO-25B', 'nama_kelas' => 'SISTEM OPERASI 25B']);
        $kedua->save();
        Http::fake(function ($r) {
            if (($r['record']['nama_kelas_kuliah'] ?? null) === '25A') {
                throw new \Illuminate\Http\Client\ConnectionException('http://feeder.test rahasia');
            }

            return Http::response(['error_code' => 0, 'data' => $r['act'] === 'InsertKelasKuliah' ? ['id_kelas_kuliah' => 'kk-2'] : []]);
        });

        $hasil = $this->sync([$this->kelas->id, $kedua->id])['result'];

        $this->assertSame([1, 1], [$hasil['berhasil'], $hasil['gagal']]);
        $this->assertStringNotContainsString('rahasia', json_encode($hasil));
        $this->assertSame('kk-2', $kedua->fresh()->id_feeder);
        $this->assertDatabaseHas('siakad_feeder_sync_logs', ['entity_type' => 'kelas', 'status' => 'partial']);
    }

    public function test_saklar_mati_menolak_kirim_dan_uji_koneksi_hanya_membaca(): void
    {
        config(['services.neo_feeder.push_kelas_enabled' => false]);
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => []]));
        Queue::fake();

        $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => [$this->kelas->id]])->assertStatus(422)->assertJsonStructure(['errors' => ['prasyarat']]);
        Queue::assertNothingPushed();
        $this->expectExceptionMessage(\App\Services\Siakad\NeoFeederService::PESAN_PUSH_NONAKTIF);
        app(\App\Services\Siakad\FeederKelasSyncService::class)->testPddiktiConnection('GetListKelasKuliah');
        Http::assertSentCount(1);
        app(\App\Services\Siakad\NeoFeederService::class)->request('InsertKelasKuliah', []);
    }

    public function test_prasyarat_uji_koneksi_dan_tolak_sync_dari_pengaturan_api(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => []]));
        Queue::fake();
        DB::table('core_user_roles')->insert(['user_id' => auth()->id(), 'role_id' => DB::table('core_roles')->where('slug', 'superadmin')->value('id')]);
        $id = IamApiIntegration::where('key', 'siakad_push_kelas_kuliah')->value('id');

        $this->getJson(self::URL.'/prerequisites?semester=20262')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson("/api/admin/api-integrations/{$id}/prerequisites")->assertOk()->assertJsonCount(4, 'data');
        $this->postJson("/api/admin/api-integrations/{$id}/test")->assertOk();
        $this->postJson("/api/admin/api-integrations/{$id}/sync")->assertStatus(400);

        Queue::assertNothingPushed();
        Http::assertNotSent(fn ($r) => str_starts_with($r['act'], 'Insert') || str_starts_with($r['act'], 'Update'));
    }

    public function test_registry_aman_diseed_ulang(): void
    {
        $this->seed(IamApiIntegrationSeeder::class);

        $this->assertSame(1, IamApiIntegration::where('key', 'siakad_push_kelas_kuliah')->count());
    }

    /** Kirim, pastikan antre, lalu jalankan job seperti worker. */
    private function sync(?array $ids = null): array
    {
        Queue::fake();
        $id = $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => $ids ?? [$this->kelas->id]])->assertStatus(202)->json('data.progress_id');
        Queue::assertPushed(\App\Jobs\SyncPddiktiKelasKuliahJob::class, function ($job) {
            $job->handle();

            return true;
        });

        return $this->getJson("/api/v1/siakad/feeder-sync/progress/{$id}")->json('data');
    }
}
