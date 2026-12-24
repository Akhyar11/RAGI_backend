<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPenugasan;
use App\Models\Siakad\FeederKelas;
use App\Models\Siakad\MasterKelas;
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

    private DistribusiMengajar $distribusi;

    private int $rombel;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'services.neo_feeder.push_kelas_enabled' => true, 'services.neo_feeder.push_pengajar_enabled' => true]);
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
        $this->rombel = MasterKelas::create(['program_studi_id' => $prodi->id, 'nama_kelas' => '25A', 'tahun_angkatan' => 2025])->id;
        $this->kelas->rombels()->sync([$this->rombel]);
        $dosen = Dosen::create(['nama_lengkap' => 'Dosen A', 'nidn' => '001', 'program_studi_id' => $prodi->id])->id;
        $this->distribusi = DistribusiMengajar::create(['program_studi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id, 'kurikulum_id' => $kurikulum->id, 'mata_kuliah_id' => $mk->id, 'semester' => 4, 'dosen_koordinator_id' => $dosen, 'dosen_anggota_ids' => [], 'kelas_ids' => [$this->rombel], 'is_active' => true]);
        DosenPenugasan::create(['dosen_id' => $dosen, 'program_studi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id, 'id_feeder' => 'reg-1']);

        $user = User::factory()->create();
        DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => DB::table('core_roles')->where('slug', 'admin_siakad')->value('id')]);
        Passport::actingAs($user);
    }

    public function test_kelas_dan_dosen_dikirim_sekali_lalu_hilang_dari_daftar(): void
    {
        $this->feeder();

        $this->getJson(self::URL.'/perlu-sync')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $this->kunci('25A'))
            ->assertJsonPath('data.0.nama_feeder', '25A')->assertJsonPath('data.0.alasan', 'baru')->assertJsonPath('data.0.dosen.0.penugasan', true);
        $hasil = $this->sync()['result'];

        $this->assertSame([1, 1, 0], [$hasil['created'], $hasil['berhasil'], $hasil['gagal']]);
        $this->assertDatabaseHas('siakad_feeder_kelas', ['id_feeder' => 'kk-25A']);
        Http::assertSent(fn ($r) => $r['act'] === 'InsertKelasKuliah' && $r['record']['id_matkul'] === 'mk-1' && $r['record']['id_semester'] === '20262');
        Http::assertSent(fn ($r) => $r['act'] === 'InsertDosenPengajarKelasKuliah' && $r['record']['id_kelas_kuliah'] === 'kk-25A' && $r['record']['id_registrasi_dosen'] === 'reg-1' && (float) $r['record']['sks_substansi_total'] === 3.0);
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('meta.total', 0);

        // Jadwal kelas hanya menambah kapasitas, dan perubahannya terbaca.
        $this->kelas->update(['kapasitas' => 35]);
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('data.0.alasan', 'berubah');
        $this->sync();
        Http::assertSent(fn ($r) => $r['act'] === 'UpdateKelasKuliah' && $r['key']['id_kelas_kuliah'] === 'kk-25A' && $r['record']['kapasitas'] === 35);
    }

    public function test_tiap_rombel_distribusi_menjadi_satu_kelas_tanpa_jadwal(): void
    {
        $this->feeder();
        $this->kelas->delete();
        $b = MasterKelas::create(['program_studi_id' => $this->kelas->program_studi_id, 'nama_kelas' => '25B', 'tahun_angkatan' => 2025])->id;
        $this->distribusi->update(['kelas_ids' => [$this->rombel, $b]]);

        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('meta.total', 2);
        $this->assertSame(2, $this->sync([$this->kunci('25A'), $this->kunci('25B')])['result']['berhasil']);
        $this->assertSame(['kk-25A', 'kk-25B'], FeederKelas::orderBy('id_feeder')->pluck('id_feeder')->all());
    }

    public function test_dosen_tanpa_penugasan_menyusul_tanpa_menggandakan_kelas(): void
    {
        $this->feeder();
        DosenPenugasan::query()->update(['id_feeder' => null]);

        $hasil = $this->sync()['result'];
        $this->assertSame([1, 0], [$hasil['berhasil'], $hasil['gagal']]);
        $this->assertStringContainsString('penugasan', $hasil['alasan_skip'][0]['pesan']);
        Http::assertNotSent(fn ($r) => $r['act'] === 'InsertDosenPengajarKelasKuliah');
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('data.0.alasan', 'dosen');

        DosenPenugasan::query()->update(['id_feeder' => 'reg-1']);
        $this->sync();
        Http::assertSent(fn ($r) => $r['act'] === 'InsertDosenPengajarKelasKuliah');
        $this->assertCount(1, Http::recorded(fn ($r) => $r['act'] === 'InsertKelasKuliah'));
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('meta.total', 0);
    }

    public function test_tarik_id_hanya_membaca_dan_jalan_saat_kirim_mati(): void
    {
        config(['services.neo_feeder.push_kelas_enabled' => false, 'services.neo_feeder.push_pengajar_enabled' => false]);
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => [['id_kelas_kuliah' => 'kk-9', 'id_prodi' => 'prodi-1', 'nama_kelas_kuliah' => '25A']]]));

        $this->assertSame(1, $this->sync(null, 'tarik')['result']['berhasil']);
        $this->assertDatabaseHas('siakad_feeder_kelas', ['id_feeder' => 'kk-9']);
        Http::assertNotSent(fn ($r) => str_starts_with($r['act'], 'Insert') || str_starts_with($r['act'], 'Update'));
        $this->getJson(self::URL.'/perlu-sync')->assertJsonPath('data.0.alasan', 'dosen');
        $this->assertSame(1, $this->sync(null, 'tarik')['result']['skipped']);
    }

    public function test_kelas_yang_sudah_ada_ditautkan_tanpa_insert(): void
    {
        Http::fake(fn ($r) => Http::response(['error_code' => 0, 'data' => match ($r['act']) {
            'GetListKelasKuliah' => [['id_kelas_kuliah' => 'kk-lama', 'id_prodi' => 'prodi-1', 'nama_kelas_kuliah' => '25A']],
            'GetDosenPengajarKelasKuliah' => [['id_aktivitas_mengajar' => 'ajar-9', 'id_registrasi_dosen' => 'reg-1']],
            default => [],
        }]));

        $this->assertSame(1, $this->sync()['result']['updated']);
        $this->assertDatabaseHas('siakad_feeder_kelas', ['id_feeder' => 'kk-lama']);
        Http::assertNotSent(fn ($r) => str_starts_with($r['act'], 'Insert'));
        Http::assertSent(fn ($r) => $r['act'] === 'UpdateDosenPengajarKelasKuliah' && $r['key']['id_aktivitas_mengajar'] === 'ajar-9');
    }

    public function test_penolakan_feeder_dicatat_dan_lock_dilepas(): void
    {
        Http::fake(fn () => Http::response(['error_code' => 5, 'error_desc' => 'Ditolak Feeder', 'data' => []]));

        $pesan = $this->sync()['result']['rincian'][0]['pesan'];
        $this->assertStringContainsString('(kode 5)', $pesan);
        $this->assertStringNotContainsString('Ditolak Feeder', $pesan);
        $this->assertNull(FeederKelas::first()->id_feeder);
        $this->getJson(self::URL.'/perlu-sync?alasan=gagal')->assertJsonPath('meta.total', 1);
        $this->assertTrue(Cache::lock('siakad-kelas-kuliah-pddikti-push:lock', 5)->get());
    }

    public function test_koneksi_putus_pada_satu_kelas_tidak_menghentikan_yang_lain(): void
    {
        $b = MasterKelas::create(['program_studi_id' => $this->kelas->program_studi_id, 'nama_kelas' => '25B', 'tahun_angkatan' => 2025])->id;
        $this->distribusi->update(['kelas_ids' => [$this->rombel, $b]]);
        Http::fake(function ($r) {
            if (($r['record']['nama_kelas_kuliah'] ?? null) === '25A') {
                throw new \Illuminate\Http\Client\ConnectionException('http://feeder.test rahasia');
            }

            return Http::response(['error_code' => 0, 'data' => match ($r['act']) {
                'InsertKelasKuliah' => ['id_kelas_kuliah' => 'kk-2'],
                'InsertDosenPengajarKelasKuliah' => ['id_aktivitas_mengajar' => 'ajar-2'],
                default => [],
            }]);
        });

        $hasil = $this->sync([$this->kunci('25A'), $this->kunci('25B')])['result'];

        $this->assertSame([1, 1], [$hasil['berhasil'], $hasil['gagal']]);
        $this->assertStringNotContainsString('rahasia', json_encode($hasil));
        $this->assertDatabaseHas('siakad_feeder_kelas', ['id_feeder' => 'kk-2']);
        $this->assertDatabaseHas('siakad_feeder_sync_logs', ['entity_type' => 'kelas', 'status' => 'partial']);
    }

    public function test_saklar_mati_menolak_kirim_dan_uji_koneksi_hanya_membaca(): void
    {
        config(['services.neo_feeder.push_kelas_enabled' => false]);
        Http::fake(fn () => Http::response(['error_code' => 0, 'data' => []]));
        Queue::fake();

        $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => [$this->kunci('25A')]])->assertStatus(422)->assertJsonStructure(['errors' => ['prasyarat']]);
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

        $this->getJson(self::URL.'/prerequisites?semester=20262')->assertOk()->assertJsonCount(7, 'data');
        $this->getJson("/api/admin/api-integrations/{$id}/prerequisites")->assertOk()->assertJsonCount(7, 'data');
        $this->postJson("/api/admin/api-integrations/{$id}/test")->assertOk();
        $this->postJson("/api/admin/api-integrations/{$id}/sync")->assertStatus(400);

        Queue::assertNothingPushed();
        Http::assertNotSent(fn ($r) => str_starts_with($r['act'], 'Insert') || str_starts_with($r['act'], 'Update'));
    }

    public function test_baris_pengajar_rusak_tidak_berujung_insert(): void
    {
        Http::fake(fn ($r) => Http::response(['error_code' => 0, 'data' => match ($r['act']) {
            'InsertKelasKuliah' => ['id_kelas_kuliah' => 'kk-1'],
            'GetDosenPengajarKelasKuliah' => [['id_registrasi_dosen' => 'reg-1', 'id_aktivitas_mengajar' => null]],
            default => [],
        }]));

        $this->assertSame(1, $this->sync()['result']['gagal']);
        Http::assertNotSent(fn ($r) => str_ends_with($r['act'], 'DosenPengajarKelasKuliah') && ! str_starts_with($r['act'], 'Get'));
    }

    public function test_tanpa_distribusi_aktif_ditolak_422(): void
    {
        $this->distribusi->update(['is_active' => false]);
        Queue::fake();

        $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => [$this->kunci('25A')]])
            ->assertStatus(422)->assertJsonPath('errors.prasyarat.0', 'Distribusi Mengajar aktif semester 20262');
        Queue::assertNothingPushed();
    }

    public function test_migrasi_memindahkan_id_gabungan_ke_mata_kuliah_prodi_rombel(): void
    {
        $lain = ProgramStudi::create(['kode_prodi' => 'TI', 'nama' => 'TI', 'jenjang' => 'D4', 'id_feeder' => 'prodi-2']);
        $kurikulum = Kurikulum::create(['kode' => 'K2', 'nama' => 'K2', 'program_studi_id' => $lain->id, 'tahun_berlaku' => 2026]);
        $mk = MataKuliah::create(['kode_mk' => 'SO2', 'nama' => 'Sistem Operasi', 'kurikulum_id' => $kurikulum->id, 'total_sks' => 3, 'sks_teori' => 3, 'sks_praktik' => 0]);
        $rombel = MasterKelas::create(['program_studi_id' => $lain->id, 'nama_kelas' => '24A', 'tahun_angkatan' => 2024])->id;
        DistribusiMengajar::create(['program_studi_id' => $lain->id, 'tahun_akademik_id' => $this->kelas->tahun_akademik_id, 'kurikulum_id' => $kurikulum->id, 'mata_kuliah_id' => $mk->id, 'semester' => 4, 'dosen_koordinator_id' => $this->distribusi->dosen_koordinator_id, 'dosen_anggota_ids' => [], 'kelas_ids' => [$rombel], 'is_active' => true]);
        $this->kelas->rombels()->sync([$this->rombel => ['id_feeder' => 'kk-a'], $rombel => ['id_feeder' => 'kk-b']]);
        $migrasi = require database_path('migrations/2026_12_24_160000_create_siakad_feeder_kelas_table.php');

        $migrasi->down();
        $migrasi->up();

        $this->assertDatabaseHas('siakad_feeder_kelas', ['master_kelas_id' => $this->rombel, 'mata_kuliah_id' => $this->kelas->mata_kuliah_id, 'id_feeder' => 'kk-a']);
        $this->assertDatabaseHas('siakad_feeder_kelas', ['master_kelas_id' => $rombel, 'mata_kuliah_id' => $mk->id, 'id_feeder' => 'kk-b']);
    }

    public function test_registry_aman_diseed_ulang(): void
    {
        $this->seed(IamApiIntegrationSeeder::class);

        $this->assertSame(1, IamApiIntegration::where('key', 'siakad_push_kelas_kuliah')->count());
    }

    private function kunci(string $rombel): string
    {
        return $this->distribusi->mata_kuliah_id.'-'.MasterKelas::where('nama_kelas', $rombel)->value('id');
    }

    private function feeder(): void
    {
        Http::fake(fn ($r) => Http::response(['error_code' => 0, 'data' => match ($r['act']) {
            'InsertKelasKuliah' => ['id_kelas_kuliah' => 'kk-'.$r['record']['nama_kelas_kuliah']],
            'InsertDosenPengajarKelasKuliah' => ['id_aktivitas_mengajar' => 'ajar-'.$r['record']['id_kelas_kuliah']],
            default => [],
        }]));
    }

    /** Kirim, pastikan antre, lalu jalankan job seperti worker. */
    private function sync(?array $ids = null, string $mode = 'kirim'): array
    {
        Queue::fake();
        $id = $this->postJson(self::URL.'/sync', ['semester' => '20262', 'ids' => $ids ?? [$this->kunci('25A')], 'mode' => $mode])->assertStatus(202)->json('data.progress_id');
        Queue::assertPushed(\App\Jobs\SyncPddiktiKelasKuliahJob::class, function ($job) {
            $job->handle();

            return true;
        });

        return $this->getJson("/api/v1/siakad/feeder-sync/progress/{$id}")->json('data');
    }
}
