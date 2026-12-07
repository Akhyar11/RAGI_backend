<?php

namespace Tests\Feature;

use App\Models\Lms\LmsSetting;
use App\Models\Lms\LmsTranslation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Siakad\LmsModuleSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * GAP Phase 3 — Translasi Multi-Bahasa LMS (`lms_translations` + provider Google/Gemini/DeepL/LibreTranslate).
 */
class GapPhase3TranslationTest extends TestCase
{
    use RefreshDatabase;

    protected User $userAdminManage;
    protected User $userAdminRead;
    protected User $userMahasiswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        app(LmsModuleSettingService::class)->flushCache();

        $this->userAdminManage = User::factory()->create(['username' => 'admin.trans', 'email' => 'admin.trans@test.ac.id']);
        $this->userAdminRead = User::factory()->create(['username' => 'viewer.trans', 'email' => 'viewer.trans@test.ac.id']);
        $this->userMahasiswa = User::factory()->create(['username' => 'mhs.trans', 'email' => 'mhs.trans@test.ac.id']);

        $permRead = Permission::firstOrCreate(
            ['slug' => 'lms.pengaturan.read'],
            ['name' => 'Baca Pengaturan LMS', 'module' => 'lms', 'action' => 'read']
        );
        $permManage = Permission::firstOrCreate(
            ['slug' => 'lms.pengaturan.manage'],
            ['name' => 'Kelola Pengaturan LMS', 'module' => 'lms', 'action' => 'update']
        );

        $permKelasRead = Permission::firstOrCreate(
            ['slug' => 'siakad.kelas.read'],
            ['name' => 'Baca Kelas', 'module' => 'siakad', 'action' => 'read']
        );

        $roleManage = Role::firstOrCreate(['slug' => 'admin_trans'], ['name' => 'Admin Translasi']);
        $roleManage->permissions()->syncWithoutDetaching([$permRead->id, $permManage->id, $permKelasRead->id]);
        $this->userAdminManage->roles()->attach($roleManage->id);

        $roleRead = Role::firstOrCreate(['slug' => 'viewer_trans'], ['name' => 'Viewer Translasi']);
        $roleRead->permissions()->syncWithoutDetaching([$permRead->id, $permKelasRead->id]);
        $this->userAdminRead->roles()->attach($roleRead->id);

        $roleMhs = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa']);
        $roleMhs->permissions()->syncWithoutDetaching([$permKelasRead->id]);
        $this->userMahasiswa->roles()->attach($roleMhs->id);
    }

    public function test_public_config_mengembalikan_setting_tanpa_membocorkan_secret(): void
    {
        Passport::actingAs($this->userAdminManage);
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_TRANSLATION_PROVIDER => 'gemini',
            LmsSetting::KEY_TRANSLATION_GEMINI_KEY => 'AIzaSuperSecret123',
            LmsSetting::KEY_TRANSLATION_DEFAULT_LANG => 'en',
        ])->assertStatus(200);

        $res = $this->getJson('/api/v1/lms/translation/config')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.default_lang', 'en')
            ->assertJsonPath('data.provider', 'gemini');

        $this->assertStringNotContainsString('AIzaSuperSecret123', $res->getContent());
    }

    public function test_translate_google_menyimpan_cache_db_dan_melakukan_cache_hit(): void
    {
        Http::fake([
            'translate.googleapis.com/*' => Http::response([
                [['Welcome to the Integrated Campus LMS', 'Selamat datang di LMS Kampus Terintegrasi']],
            ], 200),
        ]);

        Passport::actingAs($this->userMahasiswa);

        $first = $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Selamat datang di LMS Kampus Terintegrasi',
            'target_lang' => 'en',
            'source_lang' => 'id',
            'context' => 'material',
        ])->assertStatus(200)
            ->assertJsonPath('data.translated_text', 'Welcome to the Integrated Campus LMS')
            ->assertJsonPath('data.cached', false)
            ->assertJsonPath('data.provider', 'google')
            ->assertJsonPath('data.fallback', false);

        $this->assertDatabaseHas('lms_translations', [
            'source_lang' => 'id',
            'target_lang' => 'en',
            'context' => 'material',
            'provider' => 'google',
            'requested_by' => $this->userMahasiswa->id,
        ]);

        // Request kedua identik harus hit cache database tanpa panggilan HTTP eksternal kedua.
        $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Selamat datang di LMS Kampus Terintegrasi',
            'target_lang' => 'en',
            'source_lang' => 'id',
            'context' => 'material',
        ])->assertStatus(200)
            ->assertJsonPath('data.translated_text', 'Welcome to the Integrated Campus LMS')
            ->assertJsonPath('data.cached', true);

        Http::assertSentCount(1);
    }

    public function test_translate_mendukung_gemini_deepl_dan_libretranslate(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Gemini Academic Output']]]]],
            ], 200),
            'api-free.deepl.com/*' => Http::response([
                'translations' => [['text' => 'DeepL Formal Output']],
            ], 200),
            'localhost:5000/translate' => Http::response([
                'translatedText' => 'Libre Selfhosted Output',
            ], 200),
        ]);

        Passport::actingAs($this->userAdminManage);

        // 1. Gemini
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_TRANSLATION_PROVIDER => 'gemini',
            LmsSetting::KEY_TRANSLATION_GEMINI_KEY => 'key-gemini-test',
        ])->assertStatus(200);

        $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Pengantar Algoritma',
            'target_lang' => 'en',
            'source_lang' => 'id',
        ])->assertStatus(200)
            ->assertJsonPath('data.provider', 'gemini')
            ->assertJsonPath('data.translated_text', 'Gemini Academic Output');

        // 2. DeepL Free
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_TRANSLATION_PROVIDER => 'deepl',
            LmsSetting::KEY_TRANSLATION_DEEPL_KEY => 'deepl-key:fx',
        ])->assertStatus(200);

        $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Struktur Data Lanjut',
            'target_lang' => 'en',
            'source_lang' => 'id',
        ])->assertStatus(200)
            ->assertJsonPath('data.provider', 'deepl')
            ->assertJsonPath('data.translated_text', 'DeepL Formal Output');

        // 3. LibreTranslate
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_TRANSLATION_PROVIDER => 'libretranslate',
            LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_URL => 'http://localhost:5000',
        ])->assertStatus(200);

        $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Basis Data Relasional',
            'target_lang' => 'en',
            'source_lang' => 'id',
        ])->assertStatus(200)
            ->assertJsonPath('data.provider', 'libretranslate')
            ->assertJsonPath('data.translated_text', 'Libre Selfhosted Output');
    }

    public function test_translate_fallback_saat_provider_gagal_dan_403_saat_fitur_nonaktif(): void
    {
        Http::fake([
            'translate.googleapis.com/*' => Http::response('Server Error', 503),
        ]);

        Passport::actingAs($this->userMahasiswa);

        $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Materi Kuliah Jaringan',
            'target_lang' => 'en',
            'source_lang' => 'id',
        ])->assertStatus(200)
            ->assertJsonPath('data.translated_text', 'Materi Kuliah Jaringan')
            ->assertJsonPath('data.fallback', true);

        $this->assertSame(0, LmsTranslation::count());

        // Nonaktifkan fitur translasi via DB settings
        Passport::actingAs($this->userAdminManage);
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_TRANSLATION_ENABLED => false,
        ])->assertStatus(200);

        Passport::actingAs($this->userMahasiswa);
        $this->postJson('/api/v1/lms/translation/translate', [
            'text' => 'Materi Kuliah Jaringan',
            'target_lang' => 'en',
        ])->assertStatus(403);
    }

    public function test_uji_koneksi_hanya_admin_manage_dan_read_only_admin_disensor(): void
    {
        Http::fake([
            'translate.googleapis.com/*' => Http::response([
                [['Welcome to the Integrated Campus Learning Management System.']],
            ], 200),
        ]);

        Passport::actingAs($this->userAdminManage);
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_TRANSLATION_GEMINI_KEY => 'SecretKeyXYZ',
        ])->assertStatus(200);

        // Seluruh peran termasuk admin tidak menerima raw secret key; hanya status boolean configured_secrets
        Passport::actingAs($this->userAdminRead);
        $this->getJson('/api/v1/lms/pengaturan/modul')
            ->assertStatus(200)
            ->assertJsonMissingPath('data.values.lms_translation_gemini_key')
            ->assertJsonPath('data.configured_secrets.lms_translation_gemini_key_configured', true);

        $this->postJson('/api/v1/lms/translation/test')->assertStatus(403);

        Passport::actingAs($this->userMahasiswa);
        $this->postJson('/api/v1/lms/translation/test')->assertStatus(403);

        // Admin manage berhasil uji koneksi dan tercatat di core_audit_logs
        Passport::actingAs($this->userAdminManage);
        $this->postJson('/api/v1/lms/translation/test')
            ->assertStatus(200)
            ->assertJsonPath('data.provider', 'google')
            ->assertJsonPath('data.translated_text', 'Welcome to the Integrated Campus Learning Management System.');

        $this->assertDatabaseHas('core_audit_logs', [
            'module' => 'LMS',
            'action' => 'test',
            'table_name' => 'core_system_settings',
        ]);
    }
}
