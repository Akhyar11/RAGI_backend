<?php

namespace App\Http\Controllers\IAM;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SystemSetting;
use App\Services\IAM\RestrictedRoleService;
use App\Services\IAM\SpmbAdminRecipientService;
use App\Http\Requests\IAM\SpmbAdminOptionsRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\IAM\UpdateSystemSettingRequest;
use App\Http\Requests\IAM\TestSmtpSettingRequest;
use App\Http\Requests\IAM\TestR2SettingRequest;
use App\Services\Storage\StorageSettingsService;

class SystemSettingController extends Controller
{
    public function index(SpmbAdminRecipientService $spmbRecipients): JsonResponse
    {
        Gate::authorize('iam.settings.update');
        $settings = SystemSetting::all()->keyBy('key')->toArray();
        $settings[SpmbAdminRecipientService::SETTING_KEY] = $spmbRecipients->setting();

        $defaultSmtp = [
            'mail_mailer'       => config('mail.default', 'smtp'),
            'mail_host'         => config('mail.mailers.smtp.host', 'smtp.gmail.com'),
            'mail_port'         => config('mail.mailers.smtp.port', 465),
            'mail_scheme'       => config('mail.mailers.smtp.scheme') ?? 'smtps',
            'mail_username'     => config('mail.mailers.smtp.username', ''),
            'mail_password'     => config('mail.mailers.smtp.password', ''),
            'mail_from_address' => config('mail.from.address', ''),
            'mail_from_name'    => config('mail.from.name', 'Sistem Terintegrasi Kampus'),
        ];

        foreach ($defaultSmtp as $key => $val) {
            if (!isset($settings[$key])) {
                $settings[$key] = [
                    'id'          => null,
                    'key'         => $key,
                    'value'       => (string) $val,
                    'description' => 'Konfigurasi SMTP default dari sistem',
                ];
            }
        }

        if (!isset($settings['third_party_registration_role'])) {
            $settings['third_party_registration_role'] = [
                'id' => null,
                'key' => 'third_party_registration_role',
                'value' => '',
                'description' => 'Slug role otomatis untuk akun pihak ketiga SPMB',
            ];
        }

        if (!isset($settings[RestrictedRoleService::SETTING_KEY])) {
            $settings[RestrictedRoleService::SETTING_KEY] = [
                'id'          => null,
                'key'         => RestrictedRoleService::SETTING_KEY,
                'value'       => '[]',
                'description' => 'Daftar ID role (JSON array) yang disembunyikan dari daftar roles untuk non-pengelola IAM',
            ];
        }

        $defaultFeeder = [
            'feeder_url'      => 'http://localhost:8100/ws/live2.php',
            'feeder_username' => 'admin_siakad',
            'feeder_password' => '',
        ];

        foreach ($defaultFeeder as $key => $val) {
            if (!isset($settings[$key])) {
                $settings[$key] = [
                    'id'          => null,
                    'key'         => $key,
                    'value'       => (string) $val,
                    'description' => 'Kredensial Neo Feeder PDDikti default (diubah via IAM → Pengaturan Sistem)',
                ];
            }
        }

        $defaultR2 = [
            'filesystem_disk'            => (string) config('filesystems.default', 'local'),
            'filesystem_public_disk'     => (string) config('filesystems.public_disk', 'public'),
            'filesystem_private_disk'    => (string) config('filesystems.private_disk', 'public'),
            'r2_access_key_id'           => (string) (config('filesystems.disks.r2.key') ?? ''),
            'r2_secret_access_key'       => (string) (config('filesystems.disks.r2.secret') ?? ''),
            'r2_default_region'          => (string) (config('filesystems.disks.r2.region') ?? 'auto'),
            'r2_bucket'                  => (string) (config('filesystems.disks.r2.bucket') ?? ''),
            'r2_private_bucket'          => (string) (config('filesystems.disks.r2-private.bucket') ?? ''),
            'r2_url'                     => (string) (config('filesystems.disks.r2.url') ?? ''),
            'r2_private_url'             => (string) (config('filesystems.disks.r2-private.url') ?? ''),
            'r2_endpoint'                => (string) (config('filesystems.disks.r2.endpoint') ?? ''),
            'r2_use_path_style_endpoint' => config('filesystems.disks.r2.use_path_style_endpoint') ? 'true' : 'false',
        ];

        foreach ($defaultR2 as $key => $val) {
            if (!isset($settings[$key])) {
                $settings[$key] = [
                    'id'          => null,
                    'key'         => $key,
                    'value'       => (string) $val,
                    'description' => 'Konfigurasi Cloudflare R2 / Object Storage',
                ];
            }
        }

        $defaultLms = [
            'lms_storage_disk'          => (string) SystemSetting::get('lms_storage_disk', 'r2'),
            'lms_max_file_materi_mb'    => (string) SystemSetting::get('lms_max_file_materi_mb', '50'),
            'lms_max_video_mb'          => (string) SystemSetting::get('lms_max_video_mb', '500'),
            'lms_max_file_tugas_mb'     => (string) SystemSetting::get('lms_max_file_tugas_mb', '50'),
            'lms_allow_token_absensi'   => (string) SystemSetting::get('lms_allow_token_absensi', 'true'),
            'lms_token_ttl_minutes'     => (string) SystemSetting::get('lms_token_ttl_minutes', '15'),
            'lms_token_rotate_seconds'  => (string) SystemSetting::get('lms_token_rotate_seconds', '30'),
            'lms_presensi_window_menit' => (string) SystemSetting::get('lms_presensi_window_menit', '30'),
            // Geofence mahasiswa bersifat opsional. Default false karena ada
            // pertemuan online/Zoom; aktif hanya untuk sesi tatap muka.
            'lms_presensi_geofence_wajib' => (string) SystemSetting::get('lms_presensi_geofence_wajib', 'false'),
            'lms_quiz_batch_size'       => (string) SystemSetting::get('lms_quiz_batch_size', '10'),
        ];

        foreach ($defaultLms as $key => $val) {
            if (!isset($settings[$key])) {
                $settings[$key] = [
                    'id'          => null,
                    'key'         => $key,
                    'value'       => (string) $val,
                    'description' => 'Konfigurasi LMS & Absensi Perkuliahan',
                ];
            }
        }

        $defaultBranding = [
            'system_title'          => (string) SystemSetting::get('system_title', 'SSO Campus'),
            'system_logo_url'       => $this->freshBrandingUrl('system_logo_url', 'system_logo_path'),
            'login_banner_url'      => $this->freshBrandingUrl('login_banner_url'),
            'login_banner_title'    => (string) SystemSetting::get('login_banner_title', 'SSO Campus'),
            'login_banner_subtitle' => (string) SystemSetting::get('login_banner_subtitle', 'Enterprise Identity Platform'),
        ];

        foreach ($defaultBranding as $key => $val) {
            if (!isset($settings[$key])) {
                $settings[$key] = [
                    'id'          => null,
                    'key'         => $key,
                    'value'       => (string) $val,
                    'description' => $key === 'system_title'
                        ? 'Nama website yang ditampilkan sebagai identitas sistem'
                        : 'Konfigurasi visual & banner foto halaman autentikasi/login',
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'data'   => $settings,
        ]);
    }

    public function update(
        UpdateSystemSettingRequest $request,
        RestrictedRoleService $restrictedRoles,
        StorageSettingsService $storageSettings,
        SpmbAdminRecipientService $spmbRecipients,
    ) {
        $feederChanged = false;
        $storageChanged = false;

        foreach ($request->settings as $setting) {
            if ($setting['key'] === SpmbAdminRecipientService::SETTING_KEY) {
                $spmbRecipients->save($setting['value'] ?? null);
                continue;
            }
            $value = $setting['value'];

            if ($setting['key'] === RestrictedRoleService::SETTING_KEY) {
                $decoded = json_decode((string) $value, true);

                if (!is_array($decoded)) {
                    return response()->json([
                        'status'  => 'error',
                        'message' => 'Format restricted_role_ids tidak valid. Gunakan JSON array dari ID role, contoh: "[1,2]".',
                    ], 422);
                }

                // Hanya ID role yang benar-benar ada yang disimpan.
                $value = json_encode($restrictedRoles->sanitizeIds($decoded));
            }

            if ($setting['key'] === 'third_party_registration_role' && !\App\Models\Role::query()->where('slug', $value)->where('is_active', true)->exists()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Role pihak ketiga tidak ditemukan atau tidak aktif.',
                    'errors' => ['value' => ['Role pihak ketiga tidak ditemukan atau tidak aktif.']],
                ], 422);
            }

            $settingModel = SystemSetting::firstOrNew(['key' => $setting['key']]);
            $oldValues = ['value' => $settingModel->value];
            $settingModel->value = $value;
            $settingModel->save();

            if ($setting['key'] === 'third_party_registration_role') {
                try {
                    \App\Services\AuditLogService::record(
                        module: 'IAM',
                        action: 'update_system_setting',
                        tableName: $settingModel->getTable(),
                        recordId: $settingModel->id,
                        oldValues: $oldValues,
                        newValues: ['value' => $value],
                        request: $request,
                    );
                } catch (\Throwable $exception) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log pengaturan role pihak ketiga: '.$exception->getMessage());
                }
            }

            if (in_array($setting['key'], ['feeder_url', 'feeder_username', 'feeder_password'], true)) {
                $feederChanged = true;
            }

            if (in_array($setting['key'], [
                'filesystem_disk',
                'filesystem_public_disk',
                'filesystem_private_disk',
                'r2_access_key_id',
                'r2_secret_access_key',
                'r2_default_region',
                'r2_bucket',
                'r2_private_bucket',
                'r2_url',
                'r2_private_url',
                'r2_endpoint',
                'r2_use_path_style_endpoint',
            ], true)) {
                $storageChanged = true;
            }
        }

        if ($storageChanged) {
            $storageSettings->refresh();
        }

        // Kredensial berubah: buang token cache agar Tes Koneksi memakai nilai baru,
        // bukan token staging basi (TTL cache 1 jam).
        if ($feederChanged) {
            Cache::forget('neo_feeder_token');
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'System settings updated successfully.',
        ]);
    }

    public function spmbAdminOptions(SpmbAdminOptionsRequest $request, SpmbAdminRecipientService $spmbRecipients): JsonResponse
    {
        $paginator = $spmbRecipients->options($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Pilihan akun penerima admin SPMB berhasil dimuat.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(),
                'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $request->input('search'), 'sort_by' => $request->input('sort_by', 'name'),
                'sort_order' => $request->input('sort_order', 'asc'),
            ],
        ]);
    }

    /**
     * Mengirimkan email uji coba untuk memverifikasi konfigurasi SMTP.
     */
    public function testSmtp(TestSmtpSettingRequest $request)
    {
        try {
            // Jika dikirim kredensial on-the-fly untuk diuji sebelum disimpan:
            if ($request->filled('mail_host')) {
                config([
                    'mail.default'               => 'smtp',
                    'mail.mailers.smtp.transport' => 'smtp',
                    'mail.mailers.smtp.host'      => $request->input('mail_host'),
                    'mail.mailers.smtp.port'      => (int) $request->input('mail_port', 587),
                    'mail.mailers.smtp.scheme'    => $request->input('mail_scheme') === 'none' ? null : $request->input('mail_scheme'),
                    'mail.mailers.smtp.username'  => $request->input('mail_username'),
                    'mail.mailers.smtp.password'  => $request->input('mail_password'),
                    'mail.from.address'           => $request->input('mail_from_address', config('mail.from.address')),
                    'mail.from.name'              => $request->input('mail_from_name', config('mail.from.name')),
                ]);
            }

            \Illuminate\Support\Facades\Mail::raw(
                "Halo,\n\nIni adalah email uji coba dari Sistem Terintegrasi Kampus (IAM).\nJika Anda menerima email ini, berarti konfigurasi server SMTP telah berhasil dan berfungsi dengan baik.\n\nWaktu pengiriman: " . now()->format('d M Y H:i:s') . "\nHost: " . config('mail.mailers.smtp.host') . "\nPort: " . config('mail.mailers.smtp.port') . "\n\nSalam,\nTim IT Kampus",
                function ($message) use ($request) {
                    $message->to($request->email)
                        ->subject('Uji Coba Konfigurasi SMTP - Sistem Terintegrasi Kampus');
                }
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'Email uji coba berhasil dikirim ke ' . $request->email,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal mengirim email uji coba: ' . $th->getMessage(),
            ], 500);
        }
    }

    /**
     * Menguji koneksi ke Cloudflare R2 Object Storage.
     */
    public function testR2(TestR2SettingRequest $request)
    {
        try {
            $key = $request->input('r2_access_key_id') ?: SystemSetting::get('r2_access_key_id', config('filesystems.disks.r2.key'));
            $secret = $request->input('r2_secret_access_key') ?: SystemSetting::get('r2_secret_access_key', config('filesystems.disks.r2.secret'));
            $endpoint = $request->input('r2_endpoint') ?: SystemSetting::get('r2_endpoint', config('filesystems.disks.r2.endpoint'));
            $bucket = $request->input('r2_bucket') ?: SystemSetting::get('r2_bucket', config('filesystems.disks.r2.bucket'));
            $region = $request->input('r2_default_region') ?: SystemSetting::get('r2_default_region', config('filesystems.disks.r2.region', 'auto'));
            $usePathStyle = filter_var($request->input('r2_use_path_style_endpoint', SystemSetting::get('r2_use_path_style_endpoint', config('filesystems.disks.r2.use_path_style_endpoint', true))), FILTER_VALIDATE_BOOLEAN);

            if (empty($key) || empty($secret) || empty($endpoint) || empty($bucket)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Kredensial R2 belum lengkap. Mohon lengkapi Access Key ID, Secret Key, Endpoint, dan Nama Bucket.',
                ], 422);
            }

            // Inisiasi temporary disk untuk pengujian
            config([
                'filesystems.disks._r2_test' => [
                    'driver'                  => 's3',
                    'key'                     => $key,
                    'secret'                  => $secret,
                    'region'                  => $region ?: 'auto',
                    'bucket'                  => $bucket,
                    'endpoint'                => $endpoint,
                    'use_path_style_endpoint' => $usePathStyle,
                    'throw'                   => true,
                ],
            ]);

            $disk = \Illuminate\Support\Facades\Storage::disk('_r2_test');
            $pingFile = '.r2-ping-test-' . time() . '.txt';
            $disk->put($pingFile, 'R2_CONNECTION_TEST_' . now()->toIso8601String());
            $exists = $disk->exists($pingFile);
            $disk->delete($pingFile);

            if ($exists) {
                return response()->json([
                    'status'  => 'success',
                    'message' => "Koneksi ke Cloudflare R2 berhasil! Bucket '{$bucket}' dapat diakses dan ditulis dengan baik.",
                ]);
            }

            return response()->json([
                'status'  => 'error',
                'message' => "Gagal memverifikasi file uji pada bucket '{$bucket}'.",
            ], 500);
        } catch (\Throwable $th) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal terhubung ke Cloudflare R2: ' . $th->getMessage(),
            ], 500);
        }
    }

    /**
     * URL aset branding (logo/banner) yang selalu valid.
     *
     * URL file privat bertanda tangan (`files/view?expires=...`) berlaku sementara. Bila
     * URL lama tersimpan di setting, ia akan kedaluwarsa dan menghasilkan 403. Karena itu
     * URL dibuat ulang dari path file setiap kali diminta.
     */
    private function freshBrandingUrl(string $urlKey, ?string $pathKey = null): string
    {
        $stored = (string) SystemSetting::get($urlKey, '');
        $path = $pathKey ? (string) SystemSetting::get($pathKey, '') : '';

        if ($path === '' && $stored !== '' && str_contains($stored, 'files/view')) {
            parse_str((string) parse_url($stored, PHP_URL_QUERY), $query);
            $path = (string) ($query['path'] ?? '');
        }

        if ($path === '') {
            return $stored;
        }

        return (string) (app(\App\Services\Storage\FileStorageService::class)->url($path) ?: $stored);
    }

    /**
     * Mengambil konfigurasi publik branding login (banner, judul, slogan) tanpa autentikasi.
     */
    public function getPublicBranding()
    {
        return response()->json([
            'status' => 'success',
            'data'   => [
                'system_title'          => (string) SystemSetting::get('system_title', 'SSO Campus'),
                'system_logo_url'       => $this->freshBrandingUrl('system_logo_url', 'system_logo_path'),
                'login_banner_url'      => $this->freshBrandingUrl('login_banner_url'),
                'login_banner_title'    => (string) SystemSetting::get('login_banner_title', 'SSO Campus'),
                'login_banner_subtitle' => (string) SystemSetting::get('login_banner_subtitle', 'Enterprise Identity Platform'),
            ],
        ]);
    }

    /**
     * Upload logo sistem ke public disk (local / Cloudflare R2).
     */
    public function uploadLogo(Request $request, \App\Services\Storage\FileStorageService $fileStorage)
    {
        $user = $request->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('iam.settings.update'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengunggah logo sistem.',
            ], 403);
        }

        $request->validate([
            'logo' => 'required|file|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'logo.required' => 'Berkas logo wajib diunggah.',
            'logo.image' => 'Berkas yang diunggah harus berupa gambar.',
            'logo.mimes' => 'Format logo yang didukung: PNG, JPEG, dan WebP.',
            'logo.max' => 'Ukuran logo maksimal 2MB.',
        ]);

        try {
            $oldPath = (string) SystemSetting::get('system_logo_path', '');
            $path = $fileStorage->store($request->file('logo'), 'branding/logos');
            $url = $fileStorage->url($path);

            SystemSetting::set('system_logo_path', $path, 'Path relatif logo sistem publik');
            SystemSetting::set('system_logo_url', (string) $url, 'URL publik logo sistem');

            if ($oldPath !== '' && $oldPath !== $path) {
                try {
                    $fileStorage->delete($oldPath);
                } catch (\Throwable $exception) {
                    \Illuminate\Support\Facades\Log::warning('Gagal menghapus logo sistem lama.', [
                        'path' => $oldPath,
                        'message' => $exception->getMessage(),
                    ]);
                }
            }

            try {
                \App\Services\AuditLogService::record(
                    module: 'IAM',
                    action: 'upload',
                    tableName: 'core_system_settings',
                    recordId: null,
                    oldValues: ['system_logo_path' => $oldPath ?: null],
                    newValues: ['system_logo_path' => $path],
                    request: $request
                );
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log upload logo sistem: '.$exception->getMessage());
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Logo sistem berhasil diunggah.',
                'data' => ['path' => $path, 'url' => $url],
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengunggah logo sistem: '.$exception->getMessage(),
            ], 500);
        }
    }

    public function deleteLogo(Request $request, \App\Services\Storage\FileStorageService $fileStorage)
    {
        $user = $request->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('iam.settings.update'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk menghapus logo sistem.',
            ], 403);
        }

        $oldPath = (string) SystemSetting::get('system_logo_path', '');
        SystemSetting::set('system_logo_path', '', 'Path relatif logo sistem publik');
        SystemSetting::set('system_logo_url', '', 'URL publik logo sistem');

        if ($oldPath !== '') {
            try {
                $fileStorage->delete($oldPath);
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Gagal menghapus berkas logo sistem.', [
                    'path' => $oldPath,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        try {
            \App\Services\AuditLogService::record(
                module: 'IAM',
                action: 'delete',
                tableName: 'core_system_settings',
                recordId: null,
                oldValues: ['system_logo_path' => $oldPath ?: null],
                newValues: ['system_logo_path' => null],
                request: $request
            );
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log penghapusan logo sistem: '.$exception->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Logo sistem berhasil dihapus.',
            'data' => null,
        ]);
    }

    /**
     * Upload berkas gambar banner login ke public disk (local / Cloudflare R2).
     */
    public function uploadBanner(Request $request, \App\Services\Storage\FileStorageService $fileStorage)
    {
        $user = $request->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('iam.settings.update'))) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengunggah banner sistem.',
            ], 403);
        }

        $request->validate([
            'banner' => 'required|file|image|mimes:jpeg,png,jpg,webp,gif,svg|max:5120',
        ], [
            'banner.required' => 'Berkas gambar banner wajib diunggah.',
            'banner.image'    => 'Berkas yang diunggah harus berupa gambar.',
            'banner.mimes'    => 'Format gambar yang didukung: JPEG, PNG, JPG, WEBP, GIF, SVG.',
            'banner.max'      => 'Ukuran gambar banner maksimal 5MB.',
        ]);

        try {
            $path = $fileStorage->store($request->file('banner'), 'branding/banners', null, false);
            $url = $fileStorage->url($path);

            try {
                \App\Services\AuditLogService::record(
                    module: 'IAM',
                    action: 'upload',
                    tableName: 'core_system_settings',
                    recordId: null,
                    oldValues: null,
                    newValues: ['banner_url' => $url, 'banner_path' => $path],
                    request: $request
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log upload banner: ' . $e->getMessage());
            }

            return response()->json([
                'status'  => 'success',
                'message' => 'Foto banner login berhasil diunggah.',
                'data'    => [
                    'path' => $path,
                    'url'  => $url,
                ],
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal mengunggah gambar banner: ' . $th->getMessage(),
            ], 500);
        }
    }
}

