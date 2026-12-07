<?php

namespace Tests\Feature\Sippm;

use App\Jobs\SyncSisterLuaranJob;
use App\Models\IamApiIntegration;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SisterLuaranSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $viewerOnly;
    private Pegawai $dosenSister;
    private Pegawai $dosenTanpaSister;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        Cache::flush();

        $this->admin = User::create([
            'username' => 'admin_lppm_sister',
            'email' => 'admin.lppm@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $superAdminRole = Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Admin', 'is_active' => true]
        );
        $this->admin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $readPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.luaran.read'],
            ['name' => 'Lihat Portofolio Luaran', 'module' => 'sippm', 'action' => 'read']
        );
        $viewerRole = Role::firstOrCreate(
            ['slug' => 'viewer-luaran'],
            ['name' => 'Viewer Luaran', 'is_active' => true]
        );
        $viewerRole->permissions()->syncWithoutDetaching([$readPerm->id]);

        $this->viewerOnly = User::create([
            'username' => 'viewer_luaran',
            'email' => 'viewer.luaran@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->viewerOnly->roles()->syncWithoutDetaching([$viewerRole->id]);

        $this->dosenSister = Pegawai::create([
            'nip' => '198001012010011001',
            'nidn' => '0617067301',
            'nuptk' => '2951751652230102',
            'nama_lengkap' => 'RATNA SUSANTI',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'sister_id_sdm' => 'sdm-sister-ratna-001',
        ]);

        $this->dosenTanpaSister = Pegawai::create([
            'nip' => '199001012020011002',
            'nidn' => '0600000099',
            'nuptk' => '9999999999999999',
            'nama_lengkap' => 'DOSEN TANPA SISTER',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'sister_id_sdm' => null,
        ]);

        app(IamApiIntegrationSeeder::class)->run();
        $integration = IamApiIntegration::where('key', 'simpeg_sister_sdm')->firstOrFail();
        $integration->update([
            'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
            'token' => json_encode([
                'id_pengguna' => 'sister-user-uuid',
                'username' => 'sister-user',
                'password' => 'sister-pass',
            ]),
            'is_active' => true,
        ]);
    }

    public function test_authorization_and_sister_dosen_options(): void
    {
        $this->actingAs($this->viewerOnly, 'api')
            ->getJson('/api/sippm/luaran/sister/dosen-options')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->dosenSister->id);

        $this->actingAs($this->viewerOnly, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertStatus(403);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenTanpaSister->id,
            ])
            ->assertStatus(422);
    }

    public function test_single_lecturer_publikasi_sync_maps_and_is_idempotent(): void
    {
        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'token' => 'jwt-luaran-1',
                'role' => 'Admin PT',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi?id_sdm=sdm-sister-ratna-001' => Http::response([
                [
                    'id' => 'pub-sister-uuid-1',
                    'judul' => 'Analisis Rekam Medis Elektronik',
                    'jenis_publikasi' => 'Jurnal nasional terakreditasi SINTA 2',
                    'tanggal' => '2025-08-10',
                    'asal_data' => 'SINTA',
                ],
                [
                    'id' => 'pub-sister-uuid-2',
                    'judul' => 'Intelligent Hospital Triage',
                    'jenis_publikasi' => 'Jurnal internasional bereputasi',
                    'quartile' => 2,
                    'tanggal' => '2026-01-15',
                ],
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi/pub-sister-uuid-1' => Http::response([
                'id' => 'pub-sister-uuid-1',
                'judul' => 'Analisis Rekam Medis Elektronik',
                'judul_artikel' => null,
                'nama_jurnal' => 'Jurnal Manajemen Informasi Kesehatan Indonesia',
                'volume' => 13,
                'nomor' => 2,
                'tanggal' => '2025-08-10',
                'doi' => '10.33560/jmiki.v13i2.999',
                'penerbit' => 'APTIRMIKI',
                'jenis_publikasi' => 'Jurnal nasional terakreditasi SINTA 2',
                'asal_data' => 'SINTA',
                'penulis' => [
                    ['id_sdm' => 'sdm-sister-ratna-001', 'urutan' => 1],
                ],
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi/pub-sister-uuid-2' => Http::response([
                'id' => 'pub-sister-uuid-2',
                'judul' => 'Intelligent Hospital Triage',
                'nama_jurnal' => 'IEEE Access',
                'volume' => 14,
                'nomor' => 1,
                'tanggal' => '2026-01-15',
                'quartile' => 2,
                'doi' => '10.1109/ACCESS.2026.10001',
                'tautan' => 'https://ieeexplore.ieee.org/document/10001',
                'jenis_publikasi' => 'Jurnal internasional bereputasi',
            ], 200),
        ]);

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.type', 'publikasi')
            ->assertJsonPath('data.mode', 'single')
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.updated', 0);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-sister-uuid-1',
            'pegawai_id' => $this->dosenSister->id,
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'indexing' => 'sinta_2',
            'sumber_sinkronisasi' => 'sister',
        ]);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-sister-uuid-2',
            'indexing' => 'scopus_q2',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
        ]);

        // Tandai terverifikasi LPPM, lalu sync ulang harus tetap terverifikasi & idempoten
        $pub1 = PublikasiIlmiah::where('sister_id', 'pub-sister-uuid-1')->firstOrFail();
        $pub1->update(['is_verified_lppm' => true]);

        $repeat = $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ]);

        $repeat->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 2);

        $this->assertTrue($pub1->fresh()->is_verified_lppm);

        // Server-side search endpoint test
        $this->actingAs($this->admin, 'api')
            ->getJson('/api/sippm/luaran/publikasi?search=Triage')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_single_lecturer_hki_sync_maps_patent_and_hak_cipta_idempotently(): void
    {
        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'token' => 'jwt-hki-1',
                'role' => 'Admin PT',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/kekayaan_intelektual?id_sdm=sdm-sister-ratna-001' => Http::response([
                [
                    'id' => 'hki-sister-uuid-1',
                    'judul' => 'Aplikasi Rekam Medis Pintar',
                    'jenis_publikasi' => 'Hak Cipta',
                    'tanggal' => '2025-11-20',
                ],
                [
                    'id' => 'hki-sister-uuid-2',
                    'judul' => 'Alat Sterilisasi Berkas Medis',
                    'jenis_publikasi' => 'Paten sederhana',
                    'tanggal' => '2024-05-02',
                ],
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/kekayaan_intelektual/hki-sister-uuid-1' => Http::response([
                'id' => 'hki-sister-uuid-1',
                'judul' => 'Aplikasi Rekam Medis Pintar',
                'jenis_publikasi' => 'Hak Cipta',
                'tanggal' => '2025-11-20',
                'nomor_paten' => null,
                'pemberi_paten' => null,
                'penerbit' => 'DJKI Kemenkumham',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/kekayaan_intelektual/hki-sister-uuid-2' => Http::response([
                'id' => 'hki-sister-uuid-2',
                'judul' => 'Alat Sterilisasi Berkas Medis',
                'jenis_publikasi' => 'Paten sederhana',
                'tanggal' => '2024-05-02',
                'nomor_paten' => 'IDS000012345',
                'pemberi_paten' => 'Direktorat Jenderal Kekayaan Intelektual',
            ], 200),
        ]);

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'hki',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.type', 'hki')
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.updated', 0);

        $this->assertDatabaseHas('sippm_hki_dan_buku', [
            'sister_id' => 'hki-sister-uuid-1',
            'jenis_luaran' => 'hak_cipta',
            'sumber_sinkronisasi' => 'sister',
        ]);

        $this->assertDatabaseHas('sippm_hki_dan_buku', [
            'sister_id' => 'hki-sister-uuid-2',
            'jenis_luaran' => 'paten',
            'nomor_pencatatan_isbn' => 'IDS000012345',
        ]);

        // Repeat sync must be idempotent
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'hki',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.unchanged', 2);

        $this->assertSame(2, HkiDanBuku::count());
    }

    public function test_batch_all_lecturers_dispatches_job_and_exposes_owner_scoped_progress(): void
    {
        Queue::fake();

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'hki',
                'mode' => 'all',
            ]);

        $res->assertOk()
            ->assertJsonPath('data.mode', 'all')
            ->assertJsonPath('data.type', 'hki')
            ->assertJsonPath('data.dosen_total', 1);

        $progressId = $res->json('data.progress_id');
        $this->assertNotEmpty($progressId);

        Queue::assertPushed(SyncSisterLuaranJob::class, function (SyncSisterLuaranJob $job) use ($progressId) {
            return $job->progressId === $progressId && $job->type === 'hki';
        });

        $this->actingAs($this->admin, 'api')
            ->getJson("/api/sippm/luaran/sister/progress/{$progressId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'queued');

        // User lain berizin create tidak boleh mengintip progress milik admin lain
        $createPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.luaran.create'],
            ['name' => 'Registrasi Luaran Baru', 'module' => 'sippm', 'action' => 'create']
        );
        $otherCreatorRole = Role::firstOrCreate(['slug' => 'creator-other'], ['name' => 'Creator', 'is_active' => true]);
        $otherCreatorRole->permissions()->syncWithoutDetaching([$createPerm->id]);
        $otherCreator = User::create([
            'username' => 'other_creator',
            'email' => 'other.creator@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $otherCreator->roles()->syncWithoutDetaching([$otherCreatorRole->id]);

        $this->actingAs($otherCreator, 'api')
            ->getJson("/api/sippm/luaran/sister/progress/{$progressId}")
            ->assertStatus(403);
    }
}
