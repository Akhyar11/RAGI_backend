<?php

namespace Tests\Feature;

use App\Models\Siakad\FeederKelas;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MasterKelas;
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

class FeederPesertaSyncTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/siakad/feeder-sync/peserta';

    private string $kunci;

    private int $krs;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'services.neo_feeder.push_enabled' => false, 'services.neo_feeder.push_peserta_enabled' => true]);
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
        $rombel = MasterKelas::create(['program_studi_id' => $prodi->id, 'nama_kelas' => '25A', 'tahun_angkatan' => 2025])->id;
        $mhs = Mahasiswa::create(['program_studi_id' => $prodi->id, 'nim' => 'B25001', 'nama_lengkap' => 'Mhs A', 'kelas' => '25A', 'angkatan' => 2025, 'id_feeder_riwayat' => 'reg-1']);
        $this->krs = DB::table('siakad_krs')->insertGetId(['mahasiswa_id' => $mhs->id, 'tahun_akademik_id' => $ta->id, 'status' => 'disetujui', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('siakad_krs_detail')->insert(['krs_id' => $this->krs, 'mata_kuliah_id' => $mk->id, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        FeederKelas::create(['tahun_akademik_id' => $ta->id, 'mata_kuliah_id' => $mk->id, 'master_kelas_id' => $rombel, 'id_feeder' => 'kk-1']);
        $this->kunci = "{$mk->id}-{$rombel}";

        $user = User::factory()->create();
        DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => DB::table('core_roles')->where('slug', 'admin_siakad')->value('id')]);
        Passport::actingAs($user);
    }

    private function sync(): array
    {
        Queue::fake();
        $id = $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => [$this->kunci]])->assertStatus(202)->json('data.progress_id');
        Queue::assertPushed(\App\Jobs\SyncPddiktiPesertaKelasJob::class, function ($job) {
            $job->handle();

            return true;
        });

        return $this->getJson("/api/v1/siakad/feeder-sync/progress/{$id}")->assertOk()->json('data');
    }

    public function test_peserta_dikirim_sekali_lalu_hilang_dari_daftar(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => []]));

        $this->getJson(self::URL.'/perlu-sync')->assertOk()->assertJsonPath('data.0.id', $this->kunci)->assertJsonPath('data.0.jumlah_kirim', 1)
            ->assertJsonPath('data.0.halangan', null)->assertJsonMissingPath('data.0.kirim');
        $this->getJson(self::URL.'/perlu-sync?peserta_dari=2')->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL.'/perlu-sync?peserta_sampai=1')->assertJsonPath('meta.total', 1);
        $this->getJson(self::URL.'/perlu-sync?sync_dari=2026-01-01')->assertJsonPath('meta.total', 0);
        $this->assertSame(1, $this->sync()['result']['created']);

        Http::assertSent(fn ($r) => $r['act'] === 'InsertPesertaKelasKuliah' && $r['record']['id_kelas_kuliah'] === 'kk-1' && $r['record']['id_registrasi_mahasiswa'] === 'reg-1');
        $this->getJson(self::URL.'/perlu-sync')->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertDatabaseHas('siakad_feeder_sync_logs', ['entity_type' => 'peserta_kelas', 'status' => 'success']);
    }

    public function test_peserta_yang_sudah_ada_tidak_dikirim_ulang(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => [['id_registrasi_mahasiswa' => 'reg-1']]]));

        $hasil = $this->sync()['result'];

        $this->assertSame([0, 1, 1], [$hasil['created'], $hasil['skipped'], $hasil['berhasil']]);
        Http::assertNotSent(fn ($r) => $r['act'] === 'InsertPesertaKelasKuliah');
    }

    public function test_mahasiswa_tanpa_id_registrasi_dilaporkan_dilewati(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => []]));
        $lain = Mahasiswa::create(['program_studi_id' => Mahasiswa::first()->program_studi_id, 'nim' => 'B25002', 'nama_lengkap' => 'Mhs B', 'kelas' => '25A', 'angkatan' => 2025]);
        $krs = DB::table('siakad_krs')->insertGetId(['mahasiswa_id' => $lain->id, 'tahun_akademik_id' => TahunAkademik::value('id'), 'status' => 'disetujui', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('siakad_krs_detail')->insert(['krs_id' => $krs, 'mata_kuliah_id' => MataKuliah::value('id'), 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);

        $hasil = $this->sync()['result'];

        $this->assertSame([1, 1], [$hasil['created'], $hasil['skipped']]);
        $this->assertStringContainsString('1 mahasiswa dilewati', $hasil['alasan_skip'][0]['pesan']);
    }

    public function test_penolakan_feeder_tetap_di_daftar_dengan_pesan_aman(): void
    {
        Http::fake(fn ($r) => Http::response($r['act'] === 'InsertPesertaKelasKuliah' ? ['error_code' => 7, 'error_desc' => 'rahasia'] : ['error_code' => 0, 'data' => []]));

        $hasil = $this->sync()['result'];

        $this->assertSame([0, 1], [$hasil['created'], $hasil['gagal']]);
        $this->assertStringContainsString('(kode 7)', $hasil['rincian'][0]['pesan']);
        $this->assertStringNotContainsString('rahasia', json_encode($hasil));
        $this->getJson(self::URL.'/perlu-sync?alasan=gagal')->assertJsonPath('meta.total', 1);
    }

    public function test_peserta_yang_keluar_dari_krs_dilaporkan_sekali_tanpa_dihapus(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => []]));
        FeederKelas::first()->update(['peserta_feeder' => [999 => 'reg-lama'], 'peserta_synced_at' => now()]);

        $this->assertStringContainsString('tidak ada di KRS', $this->getJson(self::URL.'/perlu-sync')->json('data.0.pesan'));
        $hasil = $this->sync()['result'];

        $this->assertStringContainsString('1 peserta sudah tidak ada di KRS', $hasil['alasan_skip'][0]['pesan']);
        Http::assertNotSent(fn ($r) => str_starts_with($r['act'], 'Delete'));
        $this->getJson(self::URL.'/perlu-sync')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_respons_tanpa_data_tidak_berujung_insert_dan_tercatat_gagal(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 0]));

        $this->assertSame(1, $this->sync()['result']['gagal']);
        Http::assertNotSent(fn ($r) => $r['act'] === 'InsertPesertaKelasKuliah');
        $this->getJson(self::URL.'/perlu-sync?alasan=gagal')->assertJsonPath('meta.total', 1);
    }

    public function test_krs_draft_tidak_ikut_dan_ditolak_422(): void
    {
        DB::table('siakad_krs')->where('id', $this->krs)->update(['status' => 'draft']);
        Queue::fake();

        $this->getJson(self::URL.'/perlu-sync')->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => [$this->kunci]])
            ->assertStatus(422)->assertJsonPath('errors.prasyarat.0', 'KRS disetujui semester 20262');
        Queue::assertNothingPushed();
    }

    public function test_kelas_tanpa_id_feeder_tertahan(): void
    {
        FeederKelas::query()->update(['id_feeder' => null]);

        $this->assertStringContainsString('Sync Kelas Kuliah', $this->getJson(self::URL.'/perlu-sync')->json('data.0.halangan'));
    }
}
