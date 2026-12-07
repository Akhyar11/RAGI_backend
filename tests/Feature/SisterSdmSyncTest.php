<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\IamApiIntegration;
use App\Models\Role;
use App\Models\Simpeg\Pegawai;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SisterSdmSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $regularUser;
    private IamApiIntegration $integration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        Cache::flush();

        $this->admin = User::create([
            'username' => 'admin_sister_test',
            'email' => 'admin.sister@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $adminRole = Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Admin', 'is_active' => true]
        );
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $this->regularUser = User::create([
            'username' => 'user_biasa_sister',
            'email' => 'user.sister@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);

        app(IamApiIntegrationSeeder::class)->run();
        $this->integration = IamApiIntegration::where('key', 'simpeg_sister_sdm')->firstOrFail();
    }

    public function test_unauthorized_user_cannot_configure_test_or_sync_sister(): void
    {
        $this->actingAs($this->regularUser, 'api')
            ->putJson("/api/admin/api-integrations/{$this->integration->id}", [
                'source_type' => 'sister',
                'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
                'auth_type' => 'bearer',
                'is_active' => true,
            ])
            ->assertStatus(403);

        $this->actingAs($this->regularUser, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/test", [])
            ->assertStatus(403);

        $this->actingAs($this->regularUser, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", [])
            ->assertStatus(403);
    }

    public function test_sister_credentials_are_encrypted_hidden_and_preserved_when_blank(): void
    {
        $saveRes = $this->actingAs($this->admin, 'api')
            ->putJson("/api/admin/api-integrations/{$this->integration->id}", [
                'source_type' => 'sister',
                'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
                'sister_id_pengguna' => 'uuid-pengguna-test',
                'sister_username' => 'user-ws-secret',
                'sister_password' => 'pass-ws-secret',
                'auth_type' => 'bearer',
                'is_active' => true,
            ]);

        $saveRes->assertOk()
            ->assertJsonPath('data.token_configured', true)
            ->assertJsonMissing(['token'])
            ->assertDontSee('pass-ws-secret')
            ->assertDontSee('user-ws-secret')
            ->assertDontSee('uuid-pengguna-test');

        $this->integration->refresh();
        $storedJson = json_decode($this->integration->getDecryptedToken(), true);
        $this->assertSame('uuid-pengguna-test', $storedJson['id_pengguna'] ?? null);

        // Saving with blank credential inputs must preserve saved token
        $preserveRes = $this->actingAs($this->admin, 'api')
            ->putJson("/api/admin/api-integrations/{$this->integration->id}", [
                'source_type' => 'sister',
                'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws-sandbox.php/1.0',
                'sister_id_pengguna' => '',
                'sister_username' => '',
                'sister_password' => '',
                'auth_type' => 'bearer',
                'is_active' => true,
            ]);

        $preserveRes->assertOk()->assertJsonPath('data.token_configured', true);
        $this->integration->refresh();
        $preservedJson = json_decode($this->integration->getDecryptedToken(), true);
        $this->assertSame('pass-ws-secret', $preservedJson['password'] ?? null);

        // Partial update must fail with 422
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/admin/api-integrations/{$this->integration->id}", [
                'source_type' => 'sister',
                'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
                'sister_id_pengguna' => 'only-id',
                'auth_type' => 'bearer',
                'is_active' => true,
            ])
            ->assertStatus(422);

        // Audit log must never expose secret
        $auditText = json_encode(AuditLog::query()->get()->toArray());
        $this->assertStringNotContainsString('pass-ws-secret', (string) $auditText);
        $this->assertStringNotContainsString('user-ws-secret', (string) $auditText);
    }

    public function test_test_connection_authorizes_and_reads_sister_metadata_without_writing_pegawai(): void
    {
        $this->integration->update([
            'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
            'token' => json_encode([
                'id_pengguna' => 'id-1',
                'username' => 'usr-1',
                'password' => 'pwd-1',
            ]),
            'is_active' => true,
        ]);

        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'token' => 'jwt-sister-sample',
                'role' => 'Admin PT',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/referensi/profil_pt' => Http::response([
                'kode_perguruan_tinggi' => '065013',
                'nama_perguruan_tinggi' => 'Politeknik Indonusa Surakarta',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/referensi/sdm' => Http::response([
                ['id_sdm' => 'sdm-1', 'nama_sdm' => 'RATNA SUSANTI'],
                ['id_sdm' => 'sdm-2', 'nama_sdm' => 'ANISTA YULIA RATNAWATI'],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/test", []);

        $response->assertOk()
            ->assertJsonPath('data.is_success', true)
            ->assertJsonPath('data.response_sample.kode_perguruan_tinggi', '065013')
            ->assertJsonPath('data.response_sample.sdm_count', 2)
            ->assertDontSee('pwd-1')
            ->assertDontSee('jwt-sister-sample');

        Http::assertSent(function (Request $req) {
            if (str_ends_with($req->url(), '/referensi/sdm')) {
                return $req->hasHeader('Authorization', 'Bearer jwt-sister-sample')
                    && $req->hasHeader('User-Agent');
            }

            return true;
        });

        $this->assertSame(0, Pegawai::count());
    }

    public function test_test_connection_maps_upstream_401_safely(): void
    {
        $this->integration->update([
            'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
            'token' => json_encode([
                'id_pengguna' => 'id-bad',
                'username' => 'usr-bad',
                'password' => 'pwd-bad',
            ]),
            'is_active' => true,
        ]);

        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'message' => 'Unauthorized',
            ], 401),
        ]);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/test", []);

        $response->assertStatus(401)
            ->assertDontSee('pwd-bad')
            ->assertDontSee('usr-bad');
    }

    public function test_sync_matches_strictly_supports_preview_and_is_idempotent(): void
    {
        $this->integration->update([
            'url_api' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
            'token' => json_encode([
                'id_pengguna' => 'id-1',
                'username' => 'usr-1',
                'password' => 'pwd-1',
            ]),
            'is_active' => true,
        ]);

        $dosenNidn = Pegawai::create([
            'nip' => null,
            'nidn' => '0617067301',
            'nuptk' => '2951751652230102',
            'nama_lengkap' => 'RATNA SUSANTI',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $dosenNuptk = Pegawai::create([
            'nip' => null,
            'nidn' => null,
            'nuptk' => '2453759660130202',
            'nama_lengkap' => 'ARIES WIDIYOKO',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $dosenKonflikNama = Pegawai::create([
            'nip' => 'NIP-KONFLIK-001',
            'nidn' => '0600000001',
            'nuptk' => '1111111111111111',
            'nama_lengkap' => 'NAMA BERBEDA TOTAL',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $dosenTest = Pegawai::create([
            'nip' => '123123',
            'nidn' => '234234',
            'nuptk' => '345345',
            'nama_lengkap' => 'Dosen Test',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        Http::fake([
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/authorize' => Http::response([
                'token' => 'jwt-sync-1',
                'role' => 'Admin PT',
            ], 200),
            'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0/referensi/sdm' => Http::response([
                [
                    'id_sdm' => 'uuid-ratna',
                    'nama_sdm' => 'RATNA SUSANTI',
                    'nidn' => '0617067301',
                    'nuptk' => '2951751652230102',
                ],
                [
                    'id_sdm' => 'uuid-aries',
                    'nama_sdm' => 'ARIES WIDIYOKO',
                    'nidn' => null,
                    'nuptk' => '2453759660130202',
                ],
                [
                    'id_sdm' => 'uuid-konflik',
                    'nama_sdm' => 'ORANG LAIN',
                    'nidn' => '0600000001',
                    'nuptk' => '1111111111111111',
                ],
                [
                    'id_sdm' => 'uuid-abi',
                    'nama_sdm' => 'ABI SETYAWAN',
                    'nidn' => '7700014336',
                    'nuptk' => null,
                ],
            ], 200),
        ]);

        // 1. Preview read-only
        $previewRes = $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", ['preview' => true]);

        $previewRes->assertOk()
            ->assertJsonPath('data.preview', true)
            ->assertJsonPath('data.source_total', 4)
            ->assertJsonPath('data.updated', 2)
            ->assertJsonPath('data.unmatched_or_conflicted', 2)
            ->assertJsonPath('data.simpeg_unlinked_count', 2);

        $this->assertNull($dosenNidn->fresh()->sister_id_sdm);

        // 2. Real sync
        $syncRes = $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", []);

        $syncRes->assertOk()
            ->assertJsonPath('data.preview', false)
            ->assertJsonPath('data.updated', 2)
            ->assertJsonPath('data.unchanged', 0)
            ->assertJsonPath('data.unmatched_or_conflicted', 2)
            ->assertJsonPath('data.simpeg_unlinked_count', 2);

        $this->assertSame('uuid-ratna', $dosenNidn->fresh()->sister_id_sdm);
        $this->assertSame('uuid-aries', $dosenNuptk->fresh()->sister_id_sdm);
        $this->assertNull($dosenKonflikNama->fresh()->sister_id_sdm);
        $this->assertNull($dosenTest->fresh()->sister_id_sdm);
        // Must not overwrite existing SIMPEG fields
        $this->assertSame('RATNA SUSANTI', $dosenNidn->fresh()->nama_lengkap);

        // 3. Repeat sync must be idempotent
        $repeatRes = $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", []);

        $repeatRes->assertOk()
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 2)
            ->assertJsonPath('data.unmatched_or_conflicted', 2);

        // 4. Artisan dry-run command
        $exitCode = Artisan::call('simpeg:sync-sister-sdm', ['--dry-run' => true]);
        $this->assertSame(0, $exitCode);
    }
}
