<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Siakad\NeoFeederService;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeederPushNonaktifTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        Http::fake();
    }

    private function login(string $role): void
    {
        $user = User::factory()->create();
        DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => DB::table('core_roles')->where('slug', $role)->value('id')]);
        Passport::actingAs($user);
    }

    public function test_tanpa_izin_feeder_sync_ditolak(): void
    {
        $this->login('mahasiswa');

        $this->getJson('/api/v1/siakad/feeder-sync/config')->assertStatus(403);
        $this->postJson('/api/v1/siakad/feeder-sync/config', ['url' => 'http://x.test', 'username' => 'x'])->assertStatus(403);
        $this->postJson('/api/v1/siakad/feeder-sync/trigger', ['entity_type' => 'biodata_mahasiswa'])->assertStatus(403);
    }

    public function test_semua_jalur_push_ditolak_tanpa_menghubungi_feeder(): void
    {
        $this->login('admin_siakad');

        foreach (['mahasiswa', 'biodata_mahasiswa', 'riwayat_pendidikan_mahasiswa', 'mata_kuliah', 'ajar_dosen'] as $entity) {
            $this->postJson('/api/v1/siakad/feeder-sync/trigger', ['entity_type' => $entity])->assertStatus(400);
        }
        // Kirim kelas lama sudah dihapus; diganti Sync Kelas Kuliah.
        $this->postJson('/api/v1/siakad/feeder-sync/trigger', ['entity_type' => 'kelas'])->assertStatus(422);
        $this->postJson('/api/v1/siakad/mahasiswa/profil/sync-feeder')->assertStatus(400);

        foreach (['InsertBiodataMahasiswa', 'UpdateRiwayatPendidikanMahasiswa', 'DeleteKelasKuliah'] as $act) {
            try {
                app(NeoFeederService::class)->request($act);
                $this->fail("{$act} seharusnya ditolak");
            } catch (\RuntimeException $e) {
                $this->assertSame(NeoFeederService::PESAN_PUSH_NONAKTIF, $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }
}
