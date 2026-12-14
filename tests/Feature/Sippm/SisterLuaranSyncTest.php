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

    public function test_resolves_sinta_rank_and_string_quartile_when_sister_label_is_generic(): void
    {
        $sintaSearchHtml = <<<'HTML'
<div class="ar-list-item mb-5">
  <div class="ar-content">
    <div class="ar-title"><a href="/journals/profile/123">Jurnal Informatika Nusantara</a></div>
    <div class="ar-meta">P-ISSN : 2088-1234 | E-ISSN : 2549-5678</div>
    <div class="ar-accreditation">S2 Accredited Garuda Indexed</div>
  </div>
</div>
HTML;

        $sintaFromDoiHtml = <<<'HTML'
<div class="ar-list-item mb-5">
  <div class="ar-content">
    <div class="ar-title"><a href="/journals/profile/456">Jurnal Sistem Cerdas Indonesia</a></div>
    <div class="ar-meta">P-ISSN : 1978-9999 | E-ISSN : 2615-8888</div>
    <div class="ar-accreditation">S4 Accredited Garuda Indexed</div>
  </div>
</div>
HTML;

        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'token' => 'jwt-luaran-resolve',
                'role' => 'Admin PT',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi?id_sdm=sdm-sister-ratna-001' => Http::response([
                [
                    'id' => 'pub-generic-sinta-issn',
                    'judul' => 'Implementasi Rekam Medis Terintegrasi',
                    'jenis_publikasi' => 'Jurnal nasional terakreditasi',
                    'tanggal' => '2025-09-01',
                ],
                [
                    'id' => 'pub-string-quartile',
                    'judul' => 'Deep Learning for Radiology',
                    'jenis_publikasi' => 'Jurnal internasional bereputasi',
                    'quartile' => 'Q3',
                    'tanggal' => '2025-11-01',
                ],
                [
                    'id' => 'pub-doi-openalex-sinta',
                    'judul' => 'Optimasi Antrian Pelayanan Rawat Jalan',
                    'jenis_publikasi' => 'Jurnal nasional terakreditasi',
                    'tanggal' => '2025-12-01',
                ],
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi/pub-generic-sinta-issn' => Http::response([
                'id' => 'pub-generic-sinta-issn',
                'judul' => 'Implementasi Rekam Medis Terintegrasi',
                'nama_jurnal' => 'Jurnal Informatika Nusantara',
                'issn' => '2088-1234',
                'e_issn' => '2549-5678',
                'jenis_publikasi' => '', // kosong di detail -> tidak boleh menimpa summary!
                'tanggal' => '2025-09-01',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi/pub-string-quartile' => Http::response([
                'id' => 'pub-string-quartile',
                'judul' => 'Deep Learning for Radiology',
                'nama_jurnal' => 'Computers in Biology and Medicine',
                'quartile' => 'Q3',
                'jenis_publikasi' => 'Jurnal internasional bereputasi',
                'tanggal' => '2025-11-01',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi/pub-doi-openalex-sinta' => Http::response([
                'id' => 'pub-doi-openalex-sinta',
                'judul' => 'Optimasi Antrian Pelayanan Rawat Jalan',
                'nama_jurnal' => 'Publikasi SISTER',
                'doi' => '10.9999/jsci.2025.001',
                'jenis_publikasi' => 'Jurnal nasional terakreditasi',
                'tanggal' => '2025-12-01',
            ], 200),
            'https://sinta.kemdiktisaintek.go.id/journals?q=2549-5678' => Http::response($sintaSearchHtml, 200),
            'https://sinta.kemdiktisaintek.go.id/journals?q=Jurnal*' => Http::response($sintaSearchHtml, 200),
            'https://api.openalex.org/works/https://doi.org/10.9999%2Fjsci.2025.001' => Http::response([
                'id' => 'https://openalex.org/W123456789',
                'cited_by_count' => 7,
                'primary_location' => [
                    'source' => [
                        'type' => 'journal',
                        'host_organization_name' => 'Asosiasi Sistem Cerdas',
                        'issn' => ['1978-9999', '2615-8888'],
                        'issn_l' => '1978-9999',
                    ],
                ],
            ], 200),
            'https://sinta.kemdiktisaintek.go.id/journals?q=1978-9999' => Http::response($sintaFromDoiHtml, 200),
        ]);

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.created', 3);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-generic-sinta-issn',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'indexing' => 'sinta_2',
        ]);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-string-quartile',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'indexing' => 'scopus_q3',
        ]);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-doi-openalex-sinta',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'indexing' => 'sinta_4',
            'publisher' => 'Asosiasi Sistem Cerdas',
            'citation_count' => 7,
        ]);

        // Uji juga command sippm:resolve-publikasi-index pada baris lama yang masih 'lainnya'
        $legacyPub = PublikasiIlmiah::create([
            'pegawai_id' => $this->dosenSister->id,
            'judul_artikel' => 'Artikel Lama Tanpa Index',
            'jenis_publikasi' => 'jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Informatika Nusantara',
            'indexing' => 'lainnya',
            'volume_issue_tahun' => 'Tahun 2024',
            'doi' => null,
        ]);

        $this->artisan('sippm:resolve-publikasi-index')
            ->assertSuccessful();

        $this->assertSame('sinta_2', $legacyPub->fresh()->indexing);
        $this->assertSame('jurnal_nasional_terakreditasi', $legacyPub->fresh()->jenis_publikasi);
    }

    public function test_parses_sinta_v3_list_item_and_embedded_issn_and_scopus_badge(): void
    {
        $sintaV3Html = <<<'HTML'
<div class="list-item row mb-4">
  <div class="col-lg-10">
    <div class="affil-name"><a href="/journals/profile/999">Jurnal Kesehatan Rekam Medis Indonesia</a></div>
    <div class="affil-loc"><a href="/affiliations/profile/77">Politeknik Indonusa Surakarta</a></div>
    <div class="affil-abbrev">P-ISSN : 2088-7766 | E-ISSN : 2620-3344</div>
    <span class="num-stat">S1 Accredited</span>
    <span class="badge">Scopus Indexed</span>
  </div>
</div>
HTML;

        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'token' => 'jwt-v3',
                'role' => 'Admin PT',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi?id_sdm=sdm-sister-ratna-001' => Http::response([
                [
                    'id' => 'pub-embedded-issn',
                    'judul' => 'Audit Mutu Rekam Medis Digital',
                    'jenis_publikasi' => 'Jurnal ilmiah',
                    'tanggal' => '2025-10-12',
                ],
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/publikasi/pub-embedded-issn' => Http::response([
                'id' => 'pub-embedded-issn',
                'judul' => 'Audit Mutu Rekam Medis Digital',
                // ISSN hanya terselip di nama jurnal
                'nama_jurnal' => 'Jurnal Kesehatan Rekam Medis Indonesia (e-ISSN: 2620-3344)',
                'tanggal' => '2025-10-12',
            ], 200),
            'https://sinta.kemdiktisaintek.go.id/journals?q=2620-3344' => Http::response($sintaV3Html, 200),
        ]);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 1);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-embedded-issn',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'indexing' => 'sinta_1',
            'publisher' => 'Politeknik Indonusa Surakarta',
        ]);
    }

    public function test_transient_sinta_error_is_not_negative_cached_and_crossref_resolves_when_openalex_misses(): void
    {
        $sintaRank3Html = <<<'HTML'
<div class="list-item mb-4">
  <div class="affil-name"><a href="/journals/profile/555">Jurnal Sistem Informasi Kesehatan</a></div>
  <div class="affil-abbrev">P-ISSN : 2442-1111 | E-ISSN : 2580-2222</div>
  <span class="num-stat">S3 Accredited</span>
</div>
HTML;

        $phase = 1;

        Http::fake(function ($request) use (&$phase, $sintaRank3Html) {
            $url = $request->url();

            if (str_ends_with($url, '/authorize')) {
                return Http::response([
                    'token' => "jwt-transient-{$phase}",
                    'role' => 'Admin PT',
                ], 200);
            }

            if (str_contains($url, '/publikasi?id_sdm=')) {
                return Http::response([
                    [
                        'id' => 'pub-transient-retry',
                        'judul' => 'Evaluasi Sistem Informasi Klinik',
                        'jenis_publikasi' => 'Jurnal nasional terakreditasi',
                        'tanggal' => '2025-07-01',
                    ],
                ], 200);
            }

            if (str_contains($url, '/publikasi/pub-transient-retry')) {
                return Http::response([
                    'id' => 'pub-transient-retry',
                    'judul' => 'Evaluasi Sistem Informasi Klinik',
                    'nama_jurnal' => 'Jurnal Sistem Informasi Kesehatan',
                    'doi' => '10.5555/jsik.2025.10',
                    'tanggal' => '2025-07-01',
                ], 200);
            }

            if (str_contains($url, 'api.openalex.org')) {
                return Http::response([], 404);
            }

            if ($phase === 1) {
                return Http::response('Service Unavailable', 503);
            }

            if (str_contains($url, 'api.crossref.org/works/10.5555')) {
                return Http::response([
                    'message' => [
                        'DOI' => '10.5555/jsik.2025.10',
                        'type' => 'journal-article',
                        'ISSN' => ['2442-1111', '2580-2222'],
                        'container-title' => ['Jurnal Sistem Informasi Kesehatan'],
                        'publisher' => 'LPPM Nusantara',
                        'is-referenced-by-count' => 12,
                    ],
                ], 200);
            }

            if (str_contains($url, 'sinta.kemdiktisaintek.go.id/journals?q=2442-1111')) {
                return Http::response($sintaRank3Html, 200);
            }

            return Http::response('Temporary error', 500);
        });

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 1);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-transient-retry',
            'indexing' => 'lainnya',
        ]);

        // Sesi 2: Portal SINTA (untuk ISSN) & Crossref pulih tanpa menunggu 24 jam
        $phase = 2;

        // Gunakan fresh instance resolver lewat container baru agar in-memory cache sesi 1 bersih
        app()->forgetInstance(\App\Services\Sippm\JournalIndexResolverService::class);
        app()->forgetInstance(\App\Services\Sippm\SisterLuaranSyncService::class);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-transient-retry',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'indexing' => 'sinta_3',
            'publisher' => 'LPPM Nusantara',
            'citation_count' => 12,
        ]);
    }

    public function test_openalex_source_search_resolves_journal_without_doi_or_issn_and_preserves_existing_index(): void
    {
        $sintaRank2Html = <<<'HTML'
<div class="list-item mb-4">
  <div class="affil-name"><a href="/journals/profile/888">Jurnal Teknologi Informasi Medis</a></div>
  <div class="affil-abbrev">P-ISSN : 2302-4444 | E-ISSN : 2715-5555</div>
  <span class="num-stat">S2 Accredited</span>
</div>
HTML;

        $phase = 1;

        Http::fake(function ($request) use (&$phase, $sintaRank2Html) {
            $url = $request->url();

            if (str_ends_with($url, '/authorize')) {
                return Http::response([
                    'token' => "jwt-oa-search-{$phase}",
                    'role' => 'Admin PT',
                ], 200);
            }

            if (str_contains($url, '/publikasi?id_sdm=')) {
                return Http::response([
                    [
                        'id' => 'pub-no-doi-no-issn',
                        'judul' => 'Integrasi Data Pasien Rawat Inap',
                        'jenis_publikasi' => 'Jurnal ilmiah',
                        'tanggal' => '2025-05-01',
                    ],
                ], 200);
            }

            if (str_contains($url, '/publikasi/pub-no-doi-no-issn')) {
                return Http::response([
                    'id' => 'pub-no-doi-no-issn',
                    'judul' => 'Integrasi Data Pasien Rawat Inap',
                    'nama_jurnal' => 'Jurnal Teknologi Informasi Medis',
                    'tanggal' => '2025-05-01',
                ], 200);
            }

            if ($phase === 2) {
                return Http::response('Error', 500);
            }

            if (str_contains($url, 'api.openalex.org/sources')) {
                return Http::response([
                    'results' => [
                        [
                            'id' => 'https://openalex.org/S123',
                            'display_name' => 'Jurnal Teknologi Informasi Medis',
                            'type' => 'journal',
                            'host_organization_name' => 'APTIKOM',
                            'issn' => ['2302-4444', '2715-5555'],
                            'issn_l' => '2302-4444',
                        ],
                    ],
                ], 200);
            }

            if (str_contains($url, 'sinta.kemdiktisaintek.go.id/journals?q=2302-4444')) {
                return Http::response($sintaRank2Html, 200);
            }

            if (str_contains($url, 'sinta.kemdik')) {
                return Http::response('<html><body></body></html>', 200);
            }

            return Http::response([], 404);
        });

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 1);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-no-doi-no-issn',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'indexing' => 'sinta_2',
            'publisher' => 'APTIKOM',
        ]);

        // Jika sinkronisasi berikutnya mengalami gangguan eksternal, indexing 'sinta_2' yang sudah ada TIDAK boleh turun ke 'lainnya'
        Cache::flush();
        $phase = 2;
        app()->forgetInstance(\App\Services\Sippm\JournalIndexResolverService::class);
        app()->forgetInstance(\App\Services\Sippm\SisterLuaranSyncService::class);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.unchanged', 1);

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'sister_id' => 'pub-no-doi-no-issn',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'indexing' => 'sinta_2',
        ]);
    }

    public function test_publication_dates_are_parsed_across_formats_and_backfilled_from_external_sources(): void
    {
        // Buat 1 entri SISTER lama yang belum memiliki tgl_terbit
        PublikasiIlmiah::create([
            'pegawai_id' => $this->dosenSister->id,
            'sister_id' => 'pub-legacy-null-date',
            'judul_artikel' => 'Sistem Monitoring Klinik Terpadu',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Kesehatan Digital',
            'indexing' => 'sinta_3',
            'volume_issue_tahun' => 'Tahun 2025',
            'tgl_terbit' => null,
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
        ]);

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_ends_with($url, '/authorize')) {
                return Http::response([
                    'token' => 'jwt-date-parse',
                    'role' => 'Admin PT',
                ], 200);
            }

            if (str_contains($url, '/publikasi?id_sdm=')) {
                return Http::response([
                    [
                        'id' => 'pub-legacy-null-date',
                        'judul' => 'Sistem Monitoring Klinik Terpadu',
                        'jenis_publikasi' => 'Jurnal nasional terakreditasi SINTA 3',
                        'tanggal' => '21-11-2025',
                    ],
                    [
                        'id' => 'pub-indo-date-wrapped',
                        'judul' => 'Audit Rekam Medis Berbasis Standar',
                        'jenis_publikasi' => 'Jurnal nasional terakreditasi SINTA 2',
                    ],
                    [
                        'id' => 'pub-no-sister-date-with-doi',
                        'judul' => 'Deteksi Dini Infeksi Nosokomial',
                        'jenis_publikasi' => 'Jurnal internasional bereputasi',
                        'quartile' => 2,
                        'doi' => '10.1000/jmi.2025.99',
                    ],
                ], 200);
            }

            if (str_contains($url, '/publikasi/pub-legacy-null-date')) {
                return Http::response([
                    'id' => 'pub-legacy-null-date',
                    'judul' => 'Sistem Monitoring Klinik Terpadu',
                    'nama_jurnal' => 'Jurnal Kesehatan Digital',
                    'tanggal' => '21-11-2025',
                    'jenis_publikasi' => 'Jurnal nasional terakreditasi SINTA 3',
                ], 200);
            }

            if (str_contains($url, '/publikasi/pub-indo-date-wrapped')) {
                return Http::response([
                    'data' => [
                        'id' => 'pub-indo-date-wrapped',
                        'judul' => 'Audit Rekam Medis Berbasis Standar',
                        'nama_jurnal' => 'Jurnal Rekam Medis Indonesia',
                        'tanggal_terbit' => '15 Agu 2025',
                        'jenis_publikasi' => 'Jurnal nasional terakreditasi SINTA 2',
                    ],
                ], 200);
            }

            if (str_contains($url, '/publikasi/pub-no-sister-date-with-doi')) {
                return Http::response([
                    'id' => 'pub-no-sister-date-with-doi',
                    'judul' => 'Deteksi Dini Infeksi Nosokomial',
                    'nama_jurnal' => 'International Journal of Medical Informatics',
                    'quartile' => 2,
                    'doi' => '10.1000/jmi.2025.99',
                    'tanggal' => '',
                ], 200);
            }

            if (str_contains($url, 'api.openalex.org/works/')) {
                return Http::response([
                    'id' => 'https://openalex.org/W999',
                    'publication_date' => '2025-09-05',
                    'publication_year' => 2025,
                    'cited_by_count' => 7,
                    'primary_location' => [
                        'source' => [
                            'display_name' => 'International Journal of Medical Informatics',
                            'type' => 'journal',
                            'host_organization_name' => 'Elsevier',
                        ],
                    ],
                ], 200);
            }

            return Http::response([], 404);
        });

        app()->forgetInstance(\App\Services\Sippm\JournalIndexResolverService::class);
        app()->forgetInstance(\App\Services\Sippm\SisterLuaranSyncService::class);

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.updated', 1);

        $this->assertSame(
            '2025-11-21',
            PublikasiIlmiah::where('sister_id', 'pub-legacy-null-date')->firstOrFail()->tgl_terbit?->format('Y-m-d')
        );
        $this->assertSame(
            '2025-08-15',
            PublikasiIlmiah::where('sister_id', 'pub-indo-date-wrapped')->firstOrFail()->tgl_terbit?->format('Y-m-d')
        );
        $this->assertSame(
            '2025-09-05',
            PublikasiIlmiah::where('sister_id', 'pub-no-sister-date-with-doi')->firstOrFail()->tgl_terbit?->format('Y-m-d')
        );
    }

    public function test_undated_and_year_only_sister_publications_never_fabricate_current_year_or_jan_first(): void
    {
        $currentYear = date('Y');
        $fakeCurrentYearLabel = "Tahun {$currentYear}";

        // Legacy rows dari sync lama yang terlanjur memakai fallback tahun berjalan & tanggal palsu 01 Jan
        PublikasiIlmiah::create([
            'pegawai_id' => $this->dosenSister->id,
            'sister_id' => 'pub-legacy-fake-2026-with-journal-year',
            'judul_artikel' => 'Artikel Lama Tanpa Tanggal Dengan Tahun di Jurnal',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Universitas Islam Indonesia, 2019',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => $fakeCurrentYearLabel,
            'tgl_terbit' => null,
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
        ]);

        PublikasiIlmiah::create([
            'pegawai_id' => $this->dosenSister->id,
            'sister_id' => 'pub-legacy-year-only-jan1',
            'judul_artikel' => 'Artikel Tahun Saja Yang Sebelumnya Terisi 01 Jan',
            'jenis_publikasi' => 'jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Arsitektur Sistem',
            'indexing' => 'lainnya',
            'volume_issue_tahun' => 'Tahun 2022',
            'tgl_terbit' => '2022-01-01',
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
        ]);

        // Row legacy lain yang hanya akan dibersihkan lewat artisan command sippm:resolve-publikasi-index
        $cliWithJournalYear = PublikasiIlmiah::create([
            'pegawai_id' => $this->dosenSister->id,
            'sister_id' => 'pub-cli-journal-year',
            'judul_artikel' => 'Artikel CLI Ekstrak Tahun Jurnal',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Sainstech 1 (3), 1-8, 2015',
            'indexing' => 'sinta_4',
            'volume_issue_tahun' => "Vol. 1 No. 3 ({$currentYear})",
            'tgl_terbit' => null,
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
        ]);

        $cliTrulyUnknown = PublikasiIlmiah::create([
            'pegawai_id' => $this->dosenSister->id,
            'sister_id' => 'pub-cli-unknown-year',
            'judul_artikel' => 'Artikel CLI Tanpa Tahun Sama Sekali',
            'jenis_publikasi' => 'jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'Buletin Kampus ISSN 2025-1234',
            'doi' => '10.2025/kampus-tanpa-tahun',
            'indexing' => 'lainnya',
            'volume_issue_tahun' => $fakeCurrentYearLabel,
            'tgl_terbit' => null,
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
        ]);

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_ends_with($url, '/authorize')) {
                return Http::response([
                    'token' => 'tok-undated',
                    'role' => 'Admin PT',
                ], 200);
            }

            if (str_contains($url, '/publikasi?id_sdm=')) {
                return Http::response([
                    [
                        'id' => 'pub-legacy-fake-2026-with-journal-year',
                        'judul' => 'Artikel Lama Tanpa Tanggal Dengan Tahun di Jurnal',
                        'nama_jurnal' => 'Universitas Islam Indonesia, 2019',
                        'jenis_publikasi' => 'Jurnal Nasional Terakreditasi',
                    ],
                    [
                        'id' => 'pub-legacy-year-only-jan1',
                        'judul' => 'Artikel Tahun Saja Yang Sebelumnya Terisi 01 Jan',
                        'nama_jurnal' => 'Jurnal Arsitektur Sistem',
                        'tahun' => '2022',
                    ],
                    [
                        'id' => 'pub-new-year-only-external',
                        'judul' => 'Artikel Year Only Dari Crossref',
                        'nama_jurnal' => 'Jurnal Teknik Informatika',
                        'doi' => '10.9999/jti.year.only',
                    ],
                    [
                        'id' => 'pub-new-doi-suffix-year',
                        'judul' => 'Artikel Tahun Dari DOI Suffix',
                        'nama_jurnal' => 'Prosiding Kampus ISSN 2025-567X',
                        'doi' => '10.1234/prosiding.2018.v2',
                    ],
                    [
                        'id' => 'pub-new-unknown-no-year',
                        'judul' => 'Artikel Tanpa Tanggal Dan Tahun Sama Sekali',
                        'nama_jurnal' => 'Majalah Kampus',
                        'volume' => '4',
                    ],
                ], 200);
            }

            if (str_contains($url, 'api.crossref.org/works/10.9999')) {
                return Http::response([
                    'message' => [
                        'DOI' => '10.9999/jti.year.only',
                        'type' => 'journal-article',
                        'container-title' => ['Jurnal Teknik Informatika'],
                        'published-print' => ['date-parts' => [[2021]]],
                    ],
                ], 200);
            }

            if (str_contains($url, 'api.crossref.org/works')) {
                return Http::response(['message' => ['items' => []]], 200);
            }

            if (str_contains($url, 'api.openalex.org/sources')) {
                return Http::response(['results' => []], 200);
            }

            return Http::response([], 404);
        });

        app()->forgetInstance(\App\Services\Sippm\JournalIndexResolverService::class);
        app()->forgetInstance(\App\Services\Sippm\SisterLuaranSyncService::class);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->dosenSister->id,
            ])
            ->assertOk();

        // 1. Legacy "Tahun 2026" terbersihkan menjadi "Tahun 2019" dari nama jurnal dan tgl_terbit tetap null
        $p1 = PublikasiIlmiah::where('sister_id', 'pub-legacy-fake-2026-with-journal-year')->firstOrFail();
        $this->assertSame('Tahun 2019', $p1->volume_issue_tahun);
        $this->assertNull($p1->tgl_terbit);

        // 2. Year-only SISTER menyimpan Tahun 2022 di volume_issue_tahun & menghapus tgl_terbit palsu 2022-01-01
        $p2 = PublikasiIlmiah::where('sister_id', 'pub-legacy-year-only-jan1')->firstOrFail();
        $this->assertSame('Tahun 2022', $p2->volume_issue_tahun);
        $this->assertNull($p2->tgl_terbit);

        // 3. Crossref year-only [2021] menyimpan Tahun 2021 tanpa memalsukan 2021-01-01
        $p3 = PublikasiIlmiah::where('sister_id', 'pub-new-year-only-external')->firstOrFail();
        $this->assertSame('Tahun 2021', $p3->volume_issue_tahun);
        $this->assertNull($p3->tgl_terbit);

        // 4. DOI suffix 2018 diekstrak; ISSN 2025-567X diabaikan
        $p4 = PublikasiIlmiah::where('sister_id', 'pub-new-doi-suffix-year')->firstOrFail();
        $this->assertSame('Tahun 2018', $p4->volume_issue_tahun);
        $this->assertNull($p4->tgl_terbit);

        // 5. Benar-benar tanpa tahun -> Vol. 4 (tanpa fallback tahun berjalan) & tgl_terbit null
        $p5 = PublikasiIlmiah::where('sister_id', 'pub-new-unknown-no-year')->firstOrFail();
        $this->assertSame('Vol. 4', $p5->volume_issue_tahun);
        $this->assertNull($p5->tgl_terbit);

        // 6. Jalankan artisan cleanup untuk membersihkan row legacy tanpa re-sync penuh SISTER
        $this->artisan('sippm:resolve-publikasi-index')->assertExitCode(0);

        $cliWithJournalYear->refresh();
        $this->assertSame('Vol. 1 No. 3 (2015)', $cliWithJournalYear->volume_issue_tahun);
        $this->assertNull($cliWithJournalYear->tgl_terbit);

        $cliTrulyUnknown->refresh();
        $this->assertSame('Tahun Tidak Diketahui', $cliTrulyUnknown->volume_issue_tahun);
        $this->assertNull($cliTrulyUnknown->tgl_terbit);
    }
}
