<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\OAuthController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\API\MenuController;
use App\Http\Controllers\API\RoleMenuController;
use App\Http\Controllers\API\ModuleController;

/*
|--------------------------------------------------------------------------
| IAM Auth Routes (Publik)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
    // Rate limited (6/menit) + anti-bot Turnstile
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware(['throttle:6,1', 'turnstile:register']);

    // Rate limited: maks 5 percobaan login per menit per IP + anti-bot Turnstile
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware(['throttle:login', 'turnstile:login']);

    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    // Rate limited (6/menit) untuk cegah brute-force kode OTP/MFA
    Route::post('/mfa/login-verify', [AuthController::class, 'mfaLoginVerify'])
        ->middleware('throttle:6,1');

    // Rate limited: maks 3 permintaan per 5 menit per IP + anti-bot Turnstile
    Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword'])
        ->middleware(['throttle:forgot-password', 'turnstile:forgot_password']);
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/branding', [App\Http\Controllers\IAM\SystemSettingController::class, 'getPublicBranding']);

    // Endpoint terproteksi (Passport atau Sanctum)
    Route::middleware('auth:api')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);

        // MFA Routes
        Route::post('/mfa/setup', [MfaController::class, 'setup']);
        Route::post('/mfa/verify', [MfaController::class, 'verify']);
        Route::post('/mfa/disable', [MfaController::class, 'disable']);

        // Session & Devices Management
        Route::get('/sessions', [App\Http\Controllers\UserSessionController::class, 'index']);
        Route::delete('/sessions/others', [App\Http\Controllers\UserSessionController::class, 'destroyOthers']);
        Route::delete('/sessions/{id}', [App\Http\Controllers\UserSessionController::class, 'destroy']);
    });
});

/*
|--------------------------------------------------------------------------
| OAuth2 Resource Server
|--------------------------------------------------------------------------
| Endpoint untuk aplikasi klien mengambil data user setelah dapat token
*/
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/user', [OAuthController::class, 'user']);

    Route::prefix('notifications')->group(function () {
        Route::get('/', [App\Http\Controllers\API\SystemNotificationController::class, 'index']);
        Route::get('/unread-count', [App\Http\Controllers\API\SystemNotificationController::class, 'unreadCount']);
        Route::post('/read-all', [App\Http\Controllers\API\SystemNotificationController::class, 'markAllRead']);
        Route::post('/{id}/read', [App\Http\Controllers\API\SystemNotificationController::class, 'markRead'])->whereNumber('id');
    });
});

Route::get('modules/themes', [ModuleController::class, 'publicThemes']);

// Endpoint publik read-only untuk website resmi (metadata publikasi per SDG, tanpa dokumen).
Route::middleware(['public.website', 'throttle:60,1'])->prefix('public/sdgs')->group(function () {
    Route::get('/summary', [App\Http\Controllers\Sippm\PublicSdgPublikasiController::class, 'summary']);
    Route::get('/{goal}/publikasi', [App\Http\Controllers\Sippm\PublicSdgPublikasiController::class, 'publikasi'])->whereNumber('goal');
});

// Master Referensi Global Endpoint (Bisa diakses seluruh modul)
Route::get('referensi/{tipe}', [App\Http\Controllers\System\MasterReferensiController::class, 'getByTipe']);
Route::get('v1/referensi/{tipe}', [App\Http\Controllers\System\MasterReferensiController::class, 'getByTipe']);
Route::get('tipe-referensi', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'index']);
Route::get('v1/tipe-referensi', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'index']);

/*
|--------------------------------------------------------------------------
| SSO Token Routes (Custom — kompatibilitas mundur untuk mobile/API client)
|--------------------------------------------------------------------------
| Dipertahankan untuk client yang belum mendukung OAuth2 redirect flow.
| Endpoint /verify dan /refresh tidak memerlukan auth (server-to-server).
*/
Route::prefix('sso')->group(function () {
    Route::post('/verify', [SsoController::class, 'verify'])
        ->middleware('throttle:sso-verify');
    Route::post('/refresh', [SsoController::class, 'refresh']);

    Route::middleware('auth:api')->group(function () {
        Route::post('/token', [SsoController::class, 'token']);
        Route::post('/revoke', [SsoController::class, 'revoke']);
    });
});

/*
|--------------------------------------------------------------------------
| RBAC & Users CRUD Routes (Terproteksi Policy)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:api')->prefix('admin')->group(function () {
    Route::apiResource('users', App\Http\Controllers\UserController::class);
    Route::patch('users/{id}/status', [App\Http\Controllers\UserController::class, 'toggleStatus']);
    Route::put('users/{id}/password', [App\Http\Controllers\UserController::class, 'changePassword']);
    Route::post('users/{id}/impersonate', [App\Http\Controllers\UserController::class, 'impersonate']);
    Route::post('users/leave-impersonate', [App\Http\Controllers\UserController::class, 'leaveImpersonate']);
    Route::get('impersonate-status', [App\Http\Controllers\UserController::class, 'impersonateStatus']);
    
    Route::apiResource('roles', App\Http\Controllers\RoleController::class);
    Route::apiResource('permissions', App\Http\Controllers\PermissionController::class);
    
    // Role & Permission Assignment
    Route::post('users/{id}/roles', [App\Http\Controllers\RoleAssignmentController::class, 'assignRoles']);
    Route::post('roles/{id}/permissions', [App\Http\Controllers\RoleAssignmentController::class, 'assignPermissions']);
    Route::get('user-roles', [App\Http\Controllers\RoleAssignmentController::class, 'getUserRoles']);
    Route::get('role-permissions', [App\Http\Controllers\RoleAssignmentController::class, 'getRolePermissions']);

    // Admin Session Management
    Route::get('sessions', [App\Http\Controllers\UserSessionController::class, 'adminIndex']);
    Route::delete('sessions/{id}', [App\Http\Controllers\UserSessionController::class, 'adminDestroy']);
    
    // Audit Logs
    Route::get('audit-logs', [App\Http\Controllers\AuditLogController::class, 'index']);
    Route::get('audit-logs/{id}', [App\Http\Controllers\AuditLogController::class, 'show']);

    // System Settings
    Route::get('system-settings', [App\Http\Controllers\IAM\SystemSettingController::class, 'index']);
    Route::post('system-settings', [App\Http\Controllers\IAM\SystemSettingController::class, 'update']);
    Route::get('system-settings/spmb-admin-options', [App\Http\Controllers\IAM\SystemSettingController::class, 'spmbAdminOptions']);
    Route::post('system-settings/test-smtp', [App\Http\Controllers\IAM\SystemSettingController::class, 'testSmtp']);
    Route::post('system-settings/test-r2', [App\Http\Controllers\IAM\SystemSettingController::class, 'testR2']);
    Route::post('system-settings/upload-logo', [App\Http\Controllers\IAM\SystemSettingController::class, 'uploadLogo']);
    Route::delete('system-settings/logo', [App\Http\Controllers\IAM\SystemSettingController::class, 'deleteLogo']);
    Route::post('system-settings/upload-banner', [App\Http\Controllers\IAM\SystemSettingController::class, 'uploadBanner']);

    // API Integrations (SSO/IAM System Registry & Settings)
    Route::get('api-integrations', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'index']);
    Route::get('api-integrations/{id}', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'show']);
    Route::put('api-integrations/{id}', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'update']);
    Route::post('api-integrations/{id}/test', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'testConnection']);
    Route::get('api-integrations/{id}/prerequisites', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'prerequisites']);
    Route::post('api-integrations/{id}/sync', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'sync']);
    Route::get('api-integrations/student-sync-progress/{progressId}', [App\Http\Controllers\IAM\IamApiIntegrationController::class, 'studentSyncProgress']);

    // Menus (Admin Management)
    Route::get('menus', [MenuController::class, 'index']);
    Route::post('menus', [MenuController::class, 'store']);
    Route::put('menus/{menu}', [MenuController::class, 'update']);
    Route::delete('menus/{menu}', [MenuController::class, 'destroy']);
    Route::put('menus/{menu}/toggle', [MenuController::class, 'toggleActive']);

    // Role-Menus Assignment
    Route::get('role-menus/{roleId}', [RoleMenuController::class, 'getRoleMenus']);
    Route::post('role-menus/{roleId}', [RoleMenuController::class, 'assignMenusToRole']);

    // Modules (Admin Management)
    Route::get('modules', [ModuleController::class, 'index']);
    Route::post('modules', [ModuleController::class, 'store']);
    Route::put('modules/{module}', [ModuleController::class, 'update']);
    Route::delete('modules/{module}', [ModuleController::class, 'destroy']);
    Route::put('modules/{module}/toggle', [ModuleController::class, 'toggleActive']);

    // Master Referensi (Admin Multi-Modul Management)
    Route::get('master-referensi', [App\Http\Controllers\System\MasterReferensiController::class, 'index']);
    Route::get('master-referensi/categories', [App\Http\Controllers\System\MasterReferensiController::class, 'getCategories']);
    Route::post('master-referensi', [App\Http\Controllers\System\MasterReferensiController::class, 'store']);
    Route::get('master-referensi/{id}', [App\Http\Controllers\System\MasterReferensiController::class, 'show']);
    Route::put('master-referensi/{id}', [App\Http\Controllers\System\MasterReferensiController::class, 'update']);
    Route::patch('master-referensi/{id}/toggle', [App\Http\Controllers\System\MasterReferensiController::class, 'toggleActive']);
    Route::delete('master-referensi/{id}', [App\Http\Controllers\System\MasterReferensiController::class, 'destroy']);

    // Master Tipe Referensi (Admin Management)
    Route::get('master-tipe-referensi', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'index']);
    Route::post('master-tipe-referensi', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'store']);
    Route::get('master-tipe-referensi/{id}', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'show']);
    Route::put('master-tipe-referensi/{id}', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'update']);
    Route::patch('master-tipe-referensi/{id}/toggle', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'toggleActive']);
    Route::delete('master-tipe-referensi/{id}', [App\Http\Controllers\System\MasterTipeReferensiController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Common Protected Routes
|--------------------------------------------------------------------------
*/
Route::middleware('auth:api')->group(function () {
    Route::get('menus/my-menus', [MenuController::class, 'getMyMenus']);
    Route::get('modules/my-modules', [ModuleController::class, 'myModules']);
});

/*
|--------------------------------------------------------------------------
| SIMPEG (Sistem Informasi Kepegawaian) Routes
|--------------------------------------------------------------------------
*/
/*
|--------------------------------------------------------------------------
| SIMPEG Dokumen — Preview Bertanda-tangan (tanpa auth:api; dilindungi signature)
|--------------------------------------------------------------------------
| URL sementara dari secure-view dibuka di tab baru tanpa Bearer token,
| sehingga dilindungi middleware `signed` (berlaku 15 menit).
*/
Route::middleware('signed')->prefix('simpeg')->group(function () {
    Route::get('dokumen/{id}/file', [App\Http\Controllers\Simpeg\DokumenController::class, 'viewFile'])
        ->name('simpeg.dokumen.file');
    Route::get('cuti/{id}/file', [App\Http\Controllers\Simpeg\CutiController::class, 'viewFile'])
        ->name('simpeg.cuti.file');
});

// Chat pengaduan ke Unit TI (izin petugas dicek di controller).
Route::middleware('auth:api')->prefix('v1/helpdesk')->group(function () {
    Route::controller(App\Http\Controllers\API\Helpdesk\HelpdeskController::class)->group(function () {
        Route::get('saya/ringkasan', 'ringkasan');
        Route::get('saya', 'percakapanSaya');
        Route::post('saya/pesan', 'kirimSaya')->middleware('throttle:30,1');
        Route::get('percakapan', 'index');
        Route::get('percakapan/{id}', 'show')->whereNumber('id');
        Route::post('percakapan/{id}/pesan', 'balas')->whereNumber('id')->middleware('throttle:60,1');
    });
});

// Endpoint stream generik untuk berkas privat (Signed URL, tanpa auth:api).
Route::middleware('signed:relative')->get('files/view', [App\Http\Controllers\FileStreamController::class, 'show'])
    ->name('files.view');

Route::middleware('auth:api')->prefix('simpeg')->group(function () {
    // Dashboard Stats & Analytics
    Route::get('dashboard-stats', [App\Http\Controllers\Simpeg\SimpegDashboardController::class, 'stats']);
    Route::get('analytics/presensi', [App\Http\Controllers\Simpeg\SimpegDashboardController::class, 'presensiAnalytics']);
    Route::get('analytics/demografi', [App\Http\Controllers\Simpeg\SimpegDashboardController::class, 'demografiAnalytics']);

    // Unit Kerja
    Route::apiResource('unit-kerja', App\Http\Controllers\Simpeg\UnitKerjaController::class);

    // Jabatan & Jabatan Fungsional
    Route::apiResource('jabatan', App\Http\Controllers\Simpeg\JabatanController::class);
    Route::get('jabatan-fungsional', [App\Http\Controllers\Simpeg\JabatanFungsionalController::class, 'index']);
    Route::post('jabatan-fungsional', [App\Http\Controllers\Simpeg\JabatanFungsionalController::class, 'store']);
    Route::put('jabatan-fungsional/{id}', [App\Http\Controllers\Simpeg\JabatanFungsionalController::class, 'update'])->whereNumber('id');
    Route::delete('jabatan-fungsional/{id}', [App\Http\Controllers\Simpeg\JabatanFungsionalController::class, 'destroy'])->whereNumber('id');
    Route::get('jabatan-fungsional/master/golongan', [App\Http\Controllers\Simpeg\JabatanFungsionalController::class, 'getGolongan']);
    Route::apiResource('master-golongan-pangkat', App\Http\Controllers\Simpeg\MasterGolonganPangkatController::class);

    // Pegawai
    Route::get('pegawai/template', [App\Http\Controllers\Simpeg\PegawaiController::class, 'downloadTemplate']);
    Route::post('pegawai/import', [App\Http\Controllers\Simpeg\PegawaiController::class, 'import']);
    Route::get('pegawai/export', [App\Http\Controllers\Simpeg\PegawaiController::class, 'export']);
    Route::get('pegawai/me', [App\Http\Controllers\Simpeg\PegawaiController::class, 'me']);
    Route::get('pegawai/roles', [App\Http\Controllers\Simpeg\PegawaiController::class, 'getRoles']);
    Route::get('pegawai/program-studi', [App\Http\Controllers\Simpeg\PegawaiController::class, 'getProgramStudi']);
    Route::apiResource('pegawai', App\Http\Controllers\Simpeg\PegawaiController::class);
    Route::post('pegawai/{id}/reset-face', [App\Http\Controllers\Simpeg\PegawaiController::class, 'resetFace']);
    Route::get('pegawai/{id}/clearance', [App\Http\Controllers\Simpeg\PegawaiController::class, 'clearance']);

    // Riwayat Jabatan, Pendidikan & Portofolio Tridharma Terpadu
    Route::get('pegawai/{id}/tridharma-dossier', [App\Http\Controllers\Simpeg\TridharmaDossierController::class, 'getDossier']);
    Route::get('pegawai/{id}/riwayat-jabatan', [App\Http\Controllers\Simpeg\RiwayatController::class, 'getRiwayatJabatan']);
    Route::post('pegawai/{id}/riwayat-jabatan', [App\Http\Controllers\Simpeg\RiwayatController::class, 'storeRiwayatJabatan']);
    Route::get('pegawai/{id}/riwayat-pendidikan', [App\Http\Controllers\Simpeg\RiwayatController::class, 'getRiwayatPendidikan']);
    Route::post('pegawai/{id}/riwayat-pendidikan', [App\Http\Controllers\Simpeg\RiwayatController::class, 'storeRiwayatPendidikan']);

    // Enterprise SIMPEG Features
    Route::get('dokumen', [App\Http\Controllers\Simpeg\DokumenController::class, 'index']);
    Route::post('dokumen', [App\Http\Controllers\Simpeg\DokumenController::class, 'store']);
    Route::get('dokumen/{id}/secure-view', [App\Http\Controllers\Simpeg\DokumenController::class, 'getSecureView']);
    Route::get('dokumen/{id}/download', [App\Http\Controllers\Simpeg\DokumenController::class, 'downloadFile']);
    Route::delete('dokumen/{id}', [App\Http\Controllers\Simpeg\DokumenController::class, 'destroy']);

    // Master Jenis Izin & Cuti
    Route::apiResource('master-jenis-cuti', App\Http\Controllers\Simpeg\MasterJenisCutiController::class);
    Route::apiResource('master/jenis-izin-jam-kerja', App\Http\Controllers\Simpeg\MasterJenisIzinJamKerjaController::class);

    // Master Penugasan Dinas (Kategori Kegiatan & Jenis Transportasi)
    Route::apiResource('master/kategori-kegiatan-tugas', App\Http\Controllers\Simpeg\MasterKategoriKegiatanTugasController::class);
    Route::apiResource('master/jenis-transportasi', App\Http\Controllers\Simpeg\MasterJenisTransportasiController::class);

    // Master Kategori Sasaran Kinerja (SKP)
    Route::apiResource('master/kategori-skp', App\Http\Controllers\Simpeg\MasterKategoriSkpController::class);

    // Master Kategori SK Pegawai
    Route::apiResource('master/kategori-sk', App\Http\Controllers\Simpeg\MasterKategoriSkController::class);

    // Master Kompetensi & Pelatihan Pegawai
    Route::apiResource('master/jenis-sertifikasi', App\Http\Controllers\Simpeg\MasterJenisSertifikasiController::class);
    Route::apiResource('master/jenis-tes', App\Http\Controllers\Simpeg\MasterJenisTesController::class);
    Route::apiResource('master/jenis-pelatihan', App\Http\Controllers\Simpeg\MasterJenisPelatihanController::class);
    Route::apiResource('master/peran-pelatihan', App\Http\Controllers\Simpeg\MasterPeranPelatihanController::class);
    Route::apiResource('master/tingkat-kegiatan', App\Http\Controllers\Simpeg\MasterTingkatKegiatanController::class);

    // Master Tanda Tangan Digital Pegawai
    Route::get('tanda-tangan/user/{userId}', [App\Http\Controllers\Simpeg\TandaTanganController::class, 'getActiveByUser']);
    Route::patch('tanda-tangan/{tandaTangan}/toggle-active', [App\Http\Controllers\Simpeg\TandaTanganController::class, 'toggleActive']);
    Route::apiResource('tanda-tangan', App\Http\Controllers\Simpeg\TandaTanganController::class);

    Route::get('cuti', [App\Http\Controllers\Simpeg\CutiController::class, 'index']);
    Route::post('cuti', [App\Http\Controllers\Simpeg\CutiController::class, 'store']);
    Route::patch('cuti/{id}/status', [App\Http\Controllers\Simpeg\CutiController::class, 'updateStatus']);

    Route::get('presensi/today', [App\Http\Controllers\Simpeg\PresensiController::class, 'today']);
    Route::post('presensi/clock-in', [App\Http\Controllers\Simpeg\PresensiController::class, 'clockIn']);
    Route::post('presensi/clock-out', [App\Http\Controllers\Simpeg\PresensiController::class, 'clockOut']);
    Route::post('presensi/keterangan', [App\Http\Controllers\Simpeg\PresensiController::class, 'setKeterangan']);
    Route::post('presensi/koreksi', [App\Http\Controllers\Simpeg\PresensiController::class, 'koreksiBundle']);
    Route::get('presensi/recap', [App\Http\Controllers\Simpeg\PresensiController::class, 'recap']);
    Route::post('presensi/{id}/approve', [App\Http\Controllers\Simpeg\PresensiController::class, 'approve']);
    Route::patch('presensi/log/{id}', [App\Http\Controllers\Simpeg\PresensiController::class, 'updateLog'])->whereNumber('id');
    Route::get('presensi/{id}', [App\Http\Controllers\Simpeg\PresensiController::class, 'show'])->whereNumber('id');
    Route::get('presensi', [App\Http\Controllers\Simpeg\PresensiController::class, 'index']);
    Route::post('presensi', [App\Http\Controllers\Simpeg\PresensiController::class, 'store']);
    Route::post('presensi/upload-rekap', [App\Http\Controllers\Simpeg\PresensiController::class, 'uploadRekap']);
    Route::post('presensi/bundle/sync', [App\Http\Controllers\Simpeg\PresensiController::class, 'syncBundleFromRealtime']);
    Route::delete('presensi/reset', [App\Http\Controllers\Simpeg\PresensiController::class, 'resetData']);
    Route::delete('presensi/log/{id}', [App\Http\Controllers\Simpeg\PresensiController::class, 'destroyLog'])->whereNumber('id');
    Route::delete('presensi/{id}', [App\Http\Controllers\Simpeg\PresensiController::class, 'destroy']);
    Route::post('presensi/{id}/payroll', [App\Http\Controllers\Simpeg\PresensiController::class, 'processPayroll']);
    Route::post('presensi/fingerprint/sync', [App\Http\Controllers\Simpeg\PresensiController::class, 'syncFingerprint']);
    Route::post('presensi/daily-cutoff', [App\Http\Controllers\Simpeg\PresensiController::class, 'runDailyCutoff']);
    Route::post('presensi/shift-assign-bulk', [App\Http\Controllers\Simpeg\PresensiController::class, 'assignShiftBulk']);
    Route::get('presensi/pegawai/{id}/office-locations', [App\Http\Controllers\Simpeg\PresensiController::class, 'pegawaiOfficeLocations'])->whereNumber('id');
    Route::put('presensi/pegawai/{id}/office-locations', [App\Http\Controllers\Simpeg\PresensiController::class, 'updatePegawaiOfficeLocations'])->whereNumber('id');
    Route::post('presensi/office-assign-bulk', [App\Http\Controllers\Simpeg\PresensiController::class, 'assignOfficesBulk']);

    Route::middleware('can:simpeg.presensi.pengajaran.read')->group(function () {
        Route::get('presensi/pengajaran', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'index']);
        Route::get('presensi/pengajaran/cutoff', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'cutoff']);
        Route::get('presensi/pengajaran/exceptions', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'exceptions']);
        Route::get('presensi/pengajaran/beban-mengajar', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'bebanMengajar']);
        Route::get('presensi/pengajaran/pengecualian-cetak', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'pengecualianCetak']);
        Route::get('presensi/pengajaran/honorarium-rekap', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'honorariumRekap']);
        Route::get('presensi/pengajaran/honorarium-export', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'honorariumExport']);
    });

    Route::middleware('can:simpeg.presensi.pengajaran.manage')->group(function () {
        Route::put('presensi/pengajaran/cutoff', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'updateCutoff']);
        Route::post('presensi/pengajaran/exceptions', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'storeException']);
        Route::patch('presensi/pengajaran/exceptions/{exception}/revoke', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'revokeException']);
        Route::post('presensi/pengajaran/beban-mengajar', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'storeBebanMengajar']);
        Route::put('presensi/pengajaran/beban-mengajar/{id}', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'updateBebanMengajar']);
        Route::delete('presensi/pengajaran/beban-mengajar/{id}', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'destroyBebanMengajar']);
        Route::post('presensi/pengajaran/pengecualian-cetak', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'storePengecualianCetak']);
        Route::delete('presensi/pengajaran/pengecualian-cetak/{id}', [App\Http\Controllers\Simpeg\PresensiPengajaranController::class, 'destroyPengecualianCetak']);
    });

    // Master Pengaturan Presensi (Lokasi, Shift, Parameter, Hari Libur, Perangkat Fingerprint)
    Route::get('presensi/settings', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'getSettings']);
    Route::put('presensi/settings', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'updateSettings']);
    Route::get('presensi/office-locations', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'listOfficeLocations']);
    Route::post('presensi/office-locations', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'storeOfficeLocation']);
    Route::put('presensi/office-locations/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'updateOfficeLocation']);
    Route::delete('presensi/office-locations/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'destroyOfficeLocation']);
    Route::get('presensi/shift-templates', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'listShiftTemplates']);
    Route::post('presensi/shift-templates', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'storeShiftTemplate']);
    Route::put('presensi/shift-templates/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'updateShiftTemplate']);
    Route::delete('presensi/shift-templates/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'destroyShiftTemplate']);
    Route::get('presensi/national-holidays', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'listNationalHolidays']);
    Route::post('presensi/national-holidays/sync', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'syncNationalHolidays']);
    Route::post('presensi/national-holidays', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'storeNationalHoliday']);
    Route::put('presensi/national-holidays/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'updateNationalHoliday']);
    Route::delete('presensi/national-holidays/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'destroyNationalHoliday']);
    Route::get('presensi/fingerprint-devices', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'listFingerprintDevices']);
    Route::post('presensi/fingerprint-devices', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'storeFingerprintDevice']);
    Route::put('presensi/fingerprint-devices/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'updateFingerprintDevice']);
    Route::delete('presensi/fingerprint-devices/{id}', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'destroyFingerprintDevice']);
    Route::post('presensi/fingerprint-devices/{id}/test-connection', [App\Http\Controllers\Simpeg\PresensiMasterSettingController::class, 'testFingerprintDeviceConnection']);

    // Master Komponen Gaji Fleksibel
    Route::get('payroll/komponen', [App\Http\Controllers\Simpeg\PayrollController::class, 'indexKomponen']);
    Route::post('payroll/komponen', [App\Http\Controllers\Simpeg\PayrollController::class, 'storeKomponen']);
    Route::put('payroll/komponen/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'updateKomponen']);
    Route::delete('payroll/komponen/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'destroyKomponen']);

    // Master Skala Gaji Pokok (Masa Kerja & Golongan)
    Route::get('payroll/skala-gaji', [App\Http\Controllers\Simpeg\PayrollController::class, 'indexSkalaGaji']);
    Route::post('payroll/skala-gaji', [App\Http\Controllers\Simpeg\PayrollController::class, 'storeSkalaGaji']);
    Route::put('payroll/skala-gaji/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'updateSkalaGaji']);
    Route::delete('payroll/skala-gaji/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'destroySkalaGaji']);

    // Tunjangan Jabatan Fungsional Akademik (Dosen)
    Route::get('payroll/jafung-tunjangan', [App\Http\Controllers\Simpeg\PayrollController::class, 'indexJafungTunjangan']);
    Route::put('payroll/jafung-tunjangan/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'updateJafungTunjangan']);

    // Master Bracket Pajak PPh 21 (TER)
    Route::get('payroll/bracket-pph21', [App\Http\Controllers\Simpeg\PayrollController::class, 'indexBracketPph21']);
    Route::put('payroll/bracket-pph21/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'updateBracketPph21']);

    // Komponen Gaji Pegawai & Matriks
    Route::get('payroll/pegawai-matriks', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'indexMatriks']);
    Route::patch('payroll/komponen/{id}/toggle-kolom', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'toggleKolomKomponen']);
    Route::patch('payroll/pegawai/{pegawaiId}/terdampak-absensi', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'updateTerdampakAbsensi']);
    Route::post('payroll/pegawai/batch-terdampak-absensi', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'batchTerdampakAbsensi']);
    Route::get('payroll/pegawai/{pegawaiId}/komponen', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'show']);
    Route::put('payroll/pegawai/{pegawaiId}/komponen', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'update']);
    Route::post('payroll/pegawai/{pegawaiId}/komponen', [App\Http\Controllers\Simpeg\PegawaiKomponenGajiController::class, 'update']);

    // Rekapan Payroll, Detail Slip & Eksekusi SIKEU
    Route::get('payroll', [App\Http\Controllers\Simpeg\PayrollController::class, 'index']);
    Route::get('payroll/{id}', [App\Http\Controllers\Simpeg\PayrollController::class, 'show']);
    Route::post('payroll/generate', [App\Http\Controllers\Simpeg\PayrollController::class, 'generatePayroll']);
    Route::post('payroll/reset', [App\Http\Controllers\Simpeg\PayrollController::class, 'resetPayroll']);
    Route::post('payroll/submit-to-sikeu', [App\Http\Controllers\Simpeg\PayrollController::class, 'submitToSikeu']);
    Route::post('payroll/{id}/process-payment', [App\Http\Controllers\Simpeg\PayrollController::class, 'processPayment']);

    Route::get('usulan-jafung', [App\Http\Controllers\Simpeg\UsulanJafungController::class, 'index']);
    Route::post('usulan-jafung', [App\Http\Controllers\Simpeg\UsulanJafungController::class, 'store']);
    Route::get('usulan-jafung/{id}', [App\Http\Controllers\Simpeg\UsulanJafungController::class, 'show']);
    Route::put('usulan-jafung/{id}', [App\Http\Controllers\Simpeg\UsulanJafungController::class, 'update']);
    Route::post('usulan-jafung/{id}', [App\Http\Controllers\Simpeg\UsulanJafungController::class, 'update']);
    Route::delete('usulan-jafung/{id}', [App\Http\Controllers\Simpeg\UsulanJafungController::class, 'destroy']);

    // Analitik Kepegawaian & Ekspor Excel JAD
    Route::get('analitik/ringkasan', [App\Http\Controllers\Simpeg\AnalitikPegawaiController::class, 'ringkasan']);
    Route::get('analitik/pegawai', [App\Http\Controllers\Simpeg\AnalitikPegawaiController::class, 'index']);
    Route::get('analitik/export-excel', [App\Http\Controllers\Simpeg\AnalitikPegawaiController::class, 'exportExcel']);

    // Penilaian Kinerja & SKP Butir-per-Butir
    Route::get('penilaian-kinerja/masters', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'masters']);
    Route::get('penilaian-kinerja', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'index']);
    Route::post('penilaian-kinerja', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'store']);
    Route::get('penilaian-kinerja/{id}', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'show']);
    Route::put('penilaian-kinerja/{id}', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'update']);
    Route::delete('penilaian-kinerja/{id}', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'destroy']);
    Route::post('penilaian-kinerja/{id}/submit-target', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'submitTarget']);
    Route::post('penilaian-kinerja/{id}/approve-target', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'approveTarget']);
    Route::post('penilaian-kinerja/{id}/submit-realisasi', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'submitRealisasi']);
    Route::post('penilaian-kinerja/{id}/evaluate', [App\Http\Controllers\Simpeg\PenilaianKinerjaController::class, 'evaluate']);

    // PDDikti Feeder Integration
    Route::get('pddikti/status', [App\Http\Controllers\Simpeg\PddiktiSyncController::class, 'getStatus']);
    Route::post('pddikti/sync-all', [App\Http\Controllers\Simpeg\PddiktiSyncController::class, 'triggerSync']);

    // Kompetensi Dosen & Pegawai (Sertifikasi, Tes, Pelatihan)
    Route::get('kompetensi/masters', [App\Http\Controllers\Simpeg\KompetensiController::class, 'masters']);
    Route::get('kompetensi/pencarian', [App\Http\Controllers\Simpeg\KompetensiController::class, 'pencarianAdmin']);
    Route::get('kompetensi/sertifikasi', [App\Http\Controllers\Simpeg\KompetensiController::class, 'listSertifikasi']);
    Route::get('kompetensi/sertifikasi/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'showSertifikasi'])->whereNumber('id');
    Route::post('kompetensi/sertifikasi', [App\Http\Controllers\Simpeg\KompetensiController::class, 'storeSertifikasi']);
    Route::post('kompetensi/sertifikasi/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'updateSertifikasi']);
    Route::put('kompetensi/sertifikasi/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'updateSertifikasi']);
    Route::delete('kompetensi/sertifikasi/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'destroySertifikasi']);
    Route::get('kompetensi/tes', [App\Http\Controllers\Simpeg\KompetensiController::class, 'listTes']);
    Route::get('kompetensi/tes/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'showTes'])->whereNumber('id');
    Route::post('kompetensi/tes', [App\Http\Controllers\Simpeg\KompetensiController::class, 'storeTes']);
    Route::post('kompetensi/tes/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'updateTes']);
    Route::put('kompetensi/tes/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'updateTes']);
    Route::delete('kompetensi/tes/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'destroyTes']);
    Route::get('kompetensi/pelatihan', [App\Http\Controllers\Simpeg\KompetensiController::class, 'listPelatihan']);
    Route::get('kompetensi/pelatihan/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'showPelatihan'])->whereNumber('id');
    Route::post('kompetensi/pelatihan', [App\Http\Controllers\Simpeg\KompetensiController::class, 'storePelatihan']);
    Route::post('kompetensi/pelatihan/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'updatePelatihan']);
    Route::put('kompetensi/pelatihan/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'updatePelatihan']);
    Route::delete('kompetensi/pelatihan/{id}', [App\Http\Controllers\Simpeg\KompetensiController::class, 'destroyPelatihan']);

    // Surat Tugas & LPJ Dinas Luar
    Route::get('surat-tugas/masters', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'masters']);
    Route::get('surat-tugas', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'index']);
    Route::get('surat-tugas/{id}', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'show']);
    Route::post('surat-tugas', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'store']);
    Route::post('surat-tugas/{id}', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'update']);
    Route::put('surat-tugas/{id}', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'update']);
    Route::post('surat-tugas/{id}/approve', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'approve']);
    Route::post('surat-tugas/{id}/lpj', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'uploadLpj']);
    Route::post('surat-tugas/{id}/konfirmasi-panjar', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'konfirmasiPanjar']);
    Route::delete('surat-tugas/{id}', [App\Http\Controllers\Simpeg\SuratTugasController::class, 'destroy']);

    // Pelaporan Surat Tugas & LPJ (Mode Pelaporan Kegiatan Selesai)
    Route::get('pelaporan-surat-tugas', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'index']);
    Route::get('pelaporan-surat-tugas/{id}', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'show'])->whereNumber('id');
    Route::post('pelaporan-surat-tugas', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'store']);
    Route::post('pelaporan-surat-tugas/{id}', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'update'])->whereNumber('id');
    Route::put('pelaporan-surat-tugas/{id}', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'update'])->whereNumber('id');
    Route::post('pelaporan-surat-tugas/{id}/verifikasi', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'verify'])->whereNumber('id');
    Route::delete('pelaporan-surat-tugas/{id}', [App\Http\Controllers\Simpeg\PelaporanSuratTugasController::class, 'destroy'])->whereNumber('id');

    // Izin Parsial Jam Kerja Pegawai
    Route::get('izin-kerja/masters', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'masters']);
    Route::get('izin-kerja', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'index']);
    Route::get('izin-kerja/{id}', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'show']);
    Route::post('izin-kerja', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'store']);
    Route::post('izin-kerja/{id}', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'update']);
    Route::put('izin-kerja/{id}', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'update']);
    Route::post('izin-kerja/{id}/approve', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'approve']);
    Route::delete('izin-kerja/{id}', [App\Http\Controllers\Simpeg\IzinJamKerjaController::class, 'destroy']);

    // Repositori & Arsip SK Pegawai Mandiri
    Route::get('sk-pegawai/masters', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'masters']);
    Route::get('sk-pegawai', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'index']);
    Route::get('sk-pegawai/{id}', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'show']);
    Route::post('sk-pegawai', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'store']);
    Route::post('sk-pegawai/{id}', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'update']);
    Route::put('sk-pegawai/{id}', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'update']);
    Route::post('sk-pegawai/{id}/verify', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'verify']);
    Route::delete('sk-pegawai/{id}', [App\Http\Controllers\Simpeg\SkPegawaiController::class, 'destroy']);

    // Penomoran Surat & Berkas Scan Mandiri Pegawai (Integrasi ARSIP)
    Route::get('nomor-surat/my-letters', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'myLetters']);
    Route::post('nomor-surat/request', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'submitRequest']);
    Route::post('nomor-surat/{id}/upload-scan', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'uploadScan']);
    Route::get('nomor-surat/{id}/download-scan', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'downloadScan']);
    Route::get('nomor-surat/surat-masuk', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'suratMasuk']);
    Route::get('nomor-surat/surat-masuk/{id}', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'showSuratMasuk']);
    Route::get('nomor-surat/surat-masuk/{id}/download-file', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'downloadSuratMasuk']);
    Route::get('nomor-surat/surat-masuk/{id}/download-lembar-disposisi', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'downloadLembarDisposisi']);
    Route::post('nomor-surat/surat-masuk/{id}/tindak-lanjut', [App\Http\Controllers\Simpeg\SimpegNomorSuratController::class, 'tindakLanjutSuratMasuk']);

    // Surat Peringatan (SP) Keterlambatan Presensi Pegawai
    Route::get('surat-peringatan/my', [App\Http\Controllers\Simpeg\SuratPeringatanController::class, 'mySuratPeringatan']);
    Route::get('surat-peringatan/monitoring-tahunan', [App\Http\Controllers\Simpeg\SuratPeringatanController::class, 'annualMonitoring']);
    Route::get('surat-peringatan', [App\Http\Controllers\Simpeg\SuratPeringatanController::class, 'index']);
    Route::get('surat-peringatan/{id}', [App\Http\Controllers\Simpeg\SuratPeringatanController::class, 'show'])->whereNumber('id');

    // Kebijakan & Pedoman Kepegawaian (Integrasi ARSIP)
    Route::get('kebijakan-pedoman/masters', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'masters']);
    Route::get('kebijakan-pedoman', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'index']);
    Route::get('kebijakan-pedoman/{id}', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'show'])->whereNumber('id');
    Route::post('kebijakan-pedoman', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'store']);
    Route::post('kebijakan-pedoman/{id}', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'update'])->whereNumber('id');
    Route::put('kebijakan-pedoman/{id}', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'update'])->whereNumber('id');
    Route::delete('kebijakan-pedoman/{id}', [App\Http\Controllers\Simpeg\KebijakanPedomanController::class, 'destroy'])->whereNumber('id');

    // Broadcast Pengumuman & Agenda Kampus (Admin SIMPEG)
    Route::get('announcements', [App\Http\Controllers\API\Simpeg\CampusAnnouncementController::class, 'index']);
    Route::post('announcements/broadcast', [App\Http\Controllers\API\Simpeg\CampusAnnouncementController::class, 'store']);
});

/*
|--------------------------------------------------------------------------
| SPMB (Sistem Penerimaan Mahasiswa Baru) Routes
|--------------------------------------------------------------------------
*/
Route::prefix('spmb')->group(function () {
    Route::get('prodi', [App\Http\Controllers\API\Spmb\MasterSpmbController::class, 'getProgramStudi']);
    Route::get('jalur', [App\Http\Controllers\API\Spmb\MasterSpmbController::class, 'getJalurMasuk']);
    Route::get('gelombang', [App\Http\Controllers\API\Spmb\MasterSpmbController::class, 'getGelombang']);
    Route::get('tahun-akademik', [App\Http\Controllers\API\Spmb\MasterSpmbController::class, 'getTahunAkademik']);
    Route::get('tarif', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getTarifSpmb']);
    Route::get('biaya-pendaftaran', [App\Http\Controllers\API\Spmb\MasterSpmbController::class, 'getBiayaPendaftaran']);
    Route::get('referensi/{tipe}', [App\Http\Controllers\System\MasterReferensiController::class, 'getByTipe']);
    Route::get('berkas-requirement', [\App\Http\Controllers\API\Spmb\BerkasRequirementController::class, 'index']);
    Route::get('master/berkas-requirement', [\App\Http\Controllers\API\Spmb\BerkasRequirementController::class, 'index']);

    // Validasi kode referral (publik agar dapat dipakai pada form registrasi akun).
    Route::get('referral/validate', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'validate'])
        ->middleware('throttle:20,1');
});

Route::middleware('auth:api')->prefix('spmb')->group(function () {
    Route::get('pembayaran', [\App\Http\Controllers\API\Spmb\SpmbPaymentController::class, 'index']);
    Route::get('pembayaran/riwayat', [\App\Http\Controllers\API\Spmb\SpmbPaymentController::class, 'riwayat']);
    Route::post('pembayaran/{id}/checkout', [\App\Http\Controllers\API\Spmb\SpmbPaymentController::class, 'checkout']);
    Route::get('laporan/statistik', [App\Http\Controllers\API\Spmb\LaporanSpmbController::class, 'statistik']);
    Route::get('laporan/export', [App\Http\Controllers\API\Spmb\LaporanSpmbController::class, 'exportCsv']);
});

Route::middleware(['auth:api', 'can:spmb.manage'])->prefix('spmb')->group(function () {
    Route::get('master/payment-gateway-options', [\App\Http\Controllers\API\Spmb\SpmbPaymentController::class, 'options']);
    Route::get('master/komponen-biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'getKomponen']);
    Route::get('master/komponen-biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'showKomponen']);
    Route::post('master/komponen-biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'storeKomponen']);
    Route::put('master/komponen-biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'updateKomponen']);
    Route::delete('master/komponen-biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'destroyKomponen']);
    Route::post('master/komponen-biaya/{id}/restore', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'restoreKomponen']);

    Route::get('master/biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'index']);
    Route::get('master/biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'show']);
    Route::post('master/biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'store']);
    Route::put('master/biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'update']);
    Route::delete('master/biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'destroy']);
    Route::post('master/biaya/{id}/restore', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'restore']);
});

Route::middleware('auth:api')->prefix('spmb')->group(function () {
    Route::apiResource('master/berkas-requirement', \App\Http\Controllers\API\Spmb\BerkasRequirementController::class)->except(['index']);
});

/*
|--------------------------------------------------------------------------
| SIPPM (Penelitian & PkM) Routes
|--------------------------------------------------------------------------
*/
Route::middleware('auth:api')->prefix('sippm')->group(function () {
    // Dashboard Analitik SIPPM
    Route::get('dashboard/analytics', [App\Http\Controllers\Sippm\MasterSippmController::class, 'getDashboardAnalytics']);

    // Master Skema, Periode & Rubrik Indikator Penilaian
    Route::get('skema', [App\Http\Controllers\Sippm\MasterSippmController::class, 'indexSkema']);
    Route::post('skema', [App\Http\Controllers\Sippm\MasterSippmController::class, 'storeSkema']);
    Route::put('skema/{id}', [App\Http\Controllers\Sippm\MasterSippmController::class, 'updateSkema']);
    Route::delete('skema/{id}', [App\Http\Controllers\Sippm\MasterSippmController::class, 'destroySkema']);

    Route::get('periode', [App\Http\Controllers\Sippm\MasterSippmController::class, 'indexPeriode']);
    Route::post('periode', [App\Http\Controllers\Sippm\MasterSippmController::class, 'storePeriode']);
    Route::put('periode/{id}', [App\Http\Controllers\Sippm\MasterSippmController::class, 'updatePeriode']);
    Route::delete('periode/{id}', [App\Http\Controllers\Sippm\MasterSippmController::class, 'destroyPeriode']);
    Route::apiResource('rubrik', App\Http\Controllers\Sippm\RubrikIndikatorController::class);
    Route::get('iku5-bundles', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'indexBundles']);
    Route::post('iku5-bundles', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'storeBundle']);
    Route::get('iku5-bundles/{id}', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'showBundle'])->whereNumber('id');
    Route::put('iku5-bundles/{id}', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'updateBundle'])->whereNumber('id');
    Route::delete('iku5-bundles/{id}', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'destroyBundle'])->whereNumber('id');
    Route::post('iku5-bundles/{id}/sync-prodi', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'syncBundleProdis'])->whereNumber('id');
    Route::post('iku5-bundles/{id}/publish', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'publishBundle'])->whereNumber('id');
    Route::post('iku5-bundles/{id}/unpublish', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'unpublishBundle'])->whereNumber('id');
    Route::apiResource('iku5-standards', App\Http\Controllers\Sippm\StandarIku5ProdiController::class);
    Route::get('iku5-monitoring', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'monitoring']);
    Route::get('iku5-monitoring/{programStudiId}', [App\Http\Controllers\Sippm\StandarIku5ProdiController::class, 'monitoringShow'])->whereNumber('programStudiId');

    // Master Referensi SIPPM (Admin Prodi, Periode Akademik, Mitra, Luaran, Sumber Dana, Template Dokumen)
    Route::prefix('master')->group(function () {
        Route::get('periode-akademik', [App\Http\Controllers\Sippm\SippmPeriodeAkademikController::class, 'index']);
        Route::post('periode-akademik', [App\Http\Controllers\Sippm\SippmPeriodeAkademikController::class, 'store']);
        Route::put('periode-akademik/{id}', [App\Http\Controllers\Sippm\SippmPeriodeAkademikController::class, 'update'])->whereNumber('id');
        Route::delete('periode-akademik/{id}', [App\Http\Controllers\Sippm\SippmPeriodeAkademikController::class, 'destroy'])->whereNumber('id');

        Route::get('admin-prodi', [App\Http\Controllers\Sippm\SippmAdminProdiController::class, 'index']);
        Route::get('admin-prodi/eligible-users', [App\Http\Controllers\Sippm\SippmAdminProdiController::class, 'eligibleUsers']);
        Route::post('admin-prodi', [App\Http\Controllers\Sippm\SippmAdminProdiController::class, 'store']);
        Route::put('admin-prodi/{id}', [App\Http\Controllers\Sippm\SippmAdminProdiController::class, 'update']);
        Route::delete('admin-prodi/{id}', [App\Http\Controllers\Sippm\SippmAdminProdiController::class, 'destroy']);

        Route::get('reviewers', [App\Http\Controllers\Sippm\SippmReviewerController::class, 'index']);
        Route::get('reviewers/eligible-users', [App\Http\Controllers\Sippm\SippmReviewerController::class, 'eligibleUsers']);
        Route::post('reviewers', [App\Http\Controllers\Sippm\SippmReviewerController::class, 'store']);
        Route::delete('reviewers/{userId}', [App\Http\Controllers\Sippm\SippmReviewerController::class, 'destroy'])->whereNumber('userId');

        Route::get('reviewer-eksternal', [App\Http\Controllers\Sippm\SippmReviewerEksternalController::class, 'index']);
        Route::get('reviewer-eksternal/options', [App\Http\Controllers\Sippm\SippmReviewerEksternalController::class, 'options']);
        Route::post('reviewer-eksternal', [App\Http\Controllers\Sippm\SippmReviewerEksternalController::class, 'store']);
        Route::put('reviewer-eksternal/{id}', [App\Http\Controllers\Sippm\SippmReviewerEksternalController::class, 'update'])->whereNumber('id');
        Route::delete('reviewer-eksternal/{id}', [App\Http\Controllers\Sippm\SippmReviewerEksternalController::class, 'destroy'])->whereNumber('id');

        Route::get('{resource}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'index'])
            ->where('resource', 'tipe-mitra|jenis-mitra|kategori-luaran|jenis-luaran|sumber-dana|template-dokumen');
        Route::delete('{resource}/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'destroy'])
            ->where('resource', 'tipe-mitra|jenis-mitra|kategori-luaran|jenis-luaran|sumber-dana|template-dokumen');

        Route::post('tipe-mitra', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'storeTipeMitra']);
        Route::put('tipe-mitra/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateTipeMitra']);

        Route::post('jenis-mitra', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'storeJenisMitra']);
        Route::put('jenis-mitra/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateJenisMitra']);

        Route::post('kategori-luaran', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'storeKategoriLuaran']);
        Route::put('kategori-luaran/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateKategoriLuaran']);

        Route::post('jenis-luaran', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'storeJenisLuaran']);
        Route::put('jenis-luaran/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateJenisLuaran']);

        Route::post('sumber-dana', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'storeSumberDana']);
        Route::put('sumber-dana/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateSumberDana']);

        Route::post('template-dokumen', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'storeTemplateDokumen']);
        Route::post('template-dokumen/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateTemplateDokumen']);
        Route::put('template-dokumen/{id}', [App\Http\Controllers\Sippm\MasterReferensiSippmController::class, 'updateTemplateDokumen']);
    });

    // Proposal Kegiatan
    Route::get('proposal', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'index']);
    Route::get('proposal/{id}', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'show']);
    Route::post('proposal', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'store']);
    Route::post('proposal/{id}', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'update']);
    Route::put('proposal/{id}', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'update']);
    Route::delete('proposal/{id}', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'destroy']);
    Route::post('proposal/{id}/submit', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'submit']);
    Route::post('proposal/{id}/assign-reviewer', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'assignReviewer']);
    Route::get('proposal/{id}/logbook', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getLogbook']);
    Route::post('proposal/{id}/logbook', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'storeLogbook']);

    // Reference Endpoints (SIMPEG Pegawai & SIAKAD Prodi / Mahasiswa / Mata Kuliah Integration)
    Route::get('ref/dosen', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getDosenReference']);
    Route::get('ref/tendik', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getTendikReference']);
    Route::get('ref/program-studi', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getProgramStudiReference']);
    Route::get('ref/mahasiswa', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getMahasiswaReference']);
    Route::get('ref/mata-kuliah', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getMataKuliahReference']);
    Route::get('ref/mahasiswa/{mahasiswaId}/mata-kuliah-aktif', [App\Http\Controllers\Sippm\ProposalKegiatanController::class, 'getActiveMataKuliahMahasiswa']);

    // Reviewer & Final Decision
    Route::get('reviewer/proposals', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'indexProposals']);
    Route::post('reviewer/proposals/{proposalId}/assign-external-reviewer', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'assignExternalReviewer'])->whereNumber('proposalId');
    Route::post('reviewer/proposals/{proposalId}/evaluate', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'evaluateProposal']);
    Route::get('proposal/{proposalId}/form-penilaian', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'downloadFormPenilaianPdf']);
    Route::get('reviewer/assigned', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'myAssignedProposals']);
    Route::post('reviewer/{id}/penilaian', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'submitPenilaian']);
    Route::post('proposal/{id}/finalize', [App\Http\Controllers\Sippm\ReviewerKegiatanController::class, 'finalizeDecision']);

    // Kontrak, Pencairan, & Monev/Laporan
    Route::get('kontrak', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'indexKontrak']);
    Route::get('kontrak/{id}/pdf', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'downloadKontrakPdf']);
    Route::get('kontrak/{id}/scan', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'downloadScanKontrak']);
    Route::post('proposal/{id}/kontrak', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'storeKontrak']);
    Route::post('kontrak/{id}/pencairan', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'requestPencairan']);
    Route::post('kontrak/{id}/upload-spk-ttd', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'uploadSpkTtdBasah']);
    Route::post('kontrak/{id}/approve-spk', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'approveSpk']);
    Route::get('pencairan', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'indexPencairan']);
    Route::post('pencairan/kirim-bundle', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'kirimBundlePencairan']);
    Route::get('pencairan/{id}/bukti-transfer', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'downloadBuktiTransfer'])->whereNumber('id');
    Route::post('pencairan/{id}/upload-resi-sikeu', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'uploadResiSikeu']);
    Route::get('monev', [App\Http\Controllers\Sippm\MonevHibahController::class, 'index']);
    Route::get('monev/{id}', [App\Http\Controllers\Sippm\MonevHibahController::class, 'show']);
    Route::put('monev/{id}', [App\Http\Controllers\Sippm\MonevHibahController::class, 'update']);
    Route::get('monev/{id}/pdf', [App\Http\Controllers\Sippm\MonevHibahController::class, 'downloadPdf']);
    Route::get('laporan-akhir', [App\Http\Controllers\Sippm\LaporanAkhirController::class, 'index']);
    Route::get('laporan-akhir/{kontrakId}', [App\Http\Controllers\Sippm\LaporanAkhirController::class, 'show'])->whereNumber('kontrakId');
    Route::post('laporan-akhir/{kontrakId}/upload', [App\Http\Controllers\Sippm\LaporanAkhirController::class, 'upload'])->whereNumber('kontrakId');
    Route::post('laporan-akhir/{kontrakId}/verify', [App\Http\Controllers\Sippm\LaporanAkhirController::class, 'verify'])->whereNumber('kontrakId');
    Route::get('laporan-akhir/{kontrakId}/file/{type}', [App\Http\Controllers\Sippm\LaporanAkhirController::class, 'downloadFile'])->whereNumber('kontrakId');
    Route::post('kontrak/{id}/laporan', [App\Http\Controllers\Sippm\KontrakMonevController::class, 'submitLaporan']);

    // Hibah Publikasi (Syarat LK/GB & Kewajiban LK)
    Route::prefix('hibah-publikasi')->group(function () {
        Route::get('{id}', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'show'])->whereNumber('id');
        Route::post('{id}/verify', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'verify'])->whereNumber('id');
        Route::get('{id}/download-dokumen', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'downloadDokumen'])->whereNumber('id');
        Route::get('{id}/download-bukti-transfer', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'downloadBuktiTransfer'])->whereNumber('id');

        Route::get('{jenis}/eligibility', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'eligibility'])
            ->where('jenis', 'syarat-lk-gb|syarat_lk_gb|kewajiban-lk|kewajiban_lk');
        Route::get('{jenis}/eligible-publikasi', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'eligiblePublikasi'])
            ->where('jenis', 'syarat-lk-gb|syarat_lk_gb|kewajiban-lk|kewajiban_lk');
        Route::get('{jenis}', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'index'])
            ->where('jenis', 'syarat-lk-gb|syarat_lk_gb|kewajiban-lk|kewajiban_lk');
        Route::post('{jenis}', [App\Http\Controllers\Sippm\HibahPublikasiController::class, 'store'])
            ->where('jenis', 'syarat-lk-gb|syarat_lk_gb|kewajiban-lk|kewajiban_lk');
    });

    // Portofolio Luaran (Publikasi & HKI)
    Route::get('luaran/sdg-options', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'sdgOptions']);
    Route::post('luaran/classify-sdgs', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'classifySdgs']);
    Route::get('luaran/proposal-options', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'proposalOptions']);
    Route::get('luaran/publikasi', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'indexPublikasi']);
    Route::post('luaran/publikasi', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'storePublikasi']);
    Route::post('luaran/publikasi/bulk-verify', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'bulkVerifyPublikasi']);
    Route::get('luaran/publikasi/{id}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'showPublikasi']);
    Route::match(['put', 'patch', 'post'], 'luaran/publikasi/{id}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'updatePublikasi']);
    Route::delete('luaran/publikasi/{id}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'destroyPublikasi']);
    Route::post('luaran/publikasi/{id}/verify', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'verifyPublikasi']);
    Route::post('luaran/fetch-external', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'fetchExternalPublikasi']);
    Route::post('luaran/import-external', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'importExternalPublikasi']);
    Route::get('luaran/sister/dosen-options', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'sisterDosenOptions']);
    Route::post('luaran/sister/sync', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'syncSister']);
    Route::get('luaran/sister/progress/{progressId}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'sisterProgress']);

    Route::get('luaran/hki', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'indexHki']);
    Route::post('luaran/hki', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'storeHki']);
    Route::post('luaran/hki/bulk-verify', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'bulkVerifyHki']);
    Route::get('luaran/hki/{id}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'showHki']);
    Route::match(['put', 'patch', 'post'], 'luaran/hki/{id}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'updateHki']);
    Route::delete('luaran/hki/{id}', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'destroyHki']);
    Route::post('luaran/hki/{id}/verify', [App\Http\Controllers\Sippm\LuaranSippmController::class, 'verifyHki']);

    // Cross-Module Integration Endpoints (UPM IKU & SIKEU Callback)
    Route::get('integration/upm-iku-metrics', [App\Http\Controllers\Sippm\MasterSippmController::class, 'getUpmMetrics']);
    Route::post('integration/sikeu-disbursement-callback/{id}', [App\Http\Controllers\Sippm\MasterSippmController::class, 'processDisbursementCallback']);

    // Pengumuman & Periode Hibah Official Announcements
    Route::get('pengumuman/active', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'getActive']);
    Route::get('pengumuman/lolos-proposals', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'lolosProposals']);
    Route::patch('pengumuman/lolos-proposals/{proposalId}/anggaran', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'updateLolosProposalAnggaran'])->whereNumber('proposalId');
    Route::post('pengumuman/publish-lolos', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'publishLolos']);
    Route::get('pengumuman/{id}/pdf-lolos', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'streamLolosPdf']);
    Route::get('pengumuman', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'index']);
    Route::post('pengumuman', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'store']);
    Route::post('pengumuman/{id}/upload-signed', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'uploadSigned']);
    Route::post('pengumuman/{id}/upload-template', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'uploadTemplate']);
    Route::post('pengumuman/{id}/publish', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'publish']);
});

/*
|--------------------------------------------------------------------------
| SIKEU (Keuangan, Akuntansi, & Pajak) Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:api', \App\Http\Middleware\CheckMenuAccess::class])->prefix('v1/sikeu')->group(function () {
    // API Tagihan Eksternal (SPMB, SIAKAD, SIMPEG, SIPPM)
    Route::post('tagihan/external', [App\Http\Controllers\Sikeu\ExternalTagihanController::class, 'createExternalBill']);

    // Konfigurasi Payment Gateway
    Route::get('/payment-gateway', [App\Http\Controllers\Sikeu\PaymentGatewayConfigController::class, 'index']);
    Route::get('/payment-gateway/active', [App\Http\Controllers\Sikeu\PaymentGatewayConfigController::class, 'getActive']);
    Route::get('/payment-gateway/{gatewayName}/balance', [App\Http\Controllers\Sikeu\PaymentGatewayConfigController::class, 'balance']);
    Route::put('/payment-gateway/{gatewayName}', [App\Http\Controllers\Sikeu\PaymentGatewayConfigController::class, 'update']);
    Route::post('/payment-gateway/midtrans/trial', [App\Http\Controllers\Sikeu\MidtransCallbackController::class, 'trialPayment'])
        ->middleware('can:sikeu.paymentgateway.manage');
    Route::post('midtrans/snap-token', [App\Http\Controllers\Sikeu\MidtransCallbackController::class, 'createSnapToken']);

    // SIKEU Migrator (Sinkronisasi Data Legacy Database / API Eksternal)
    Route::prefix('migrator')->group(function () {
        Route::get('status', [App\Http\Controllers\Sikeu\SikeuMigratorController::class, 'status'])
            ->middleware('can:sikeu.akuntansi.read');
        Route::post('start', [App\Http\Controllers\Sikeu\SikeuMigratorController::class, 'start'])
            ->middleware('can:sikeu.akuntansi.manage');
        Route::get('mappings', [App\Http\Controllers\Sikeu\SikeuMigratorController::class, 'mappings'])
            ->middleware('can:sikeu.akuntansi.read');
        Route::put('mappings/{id}', [App\Http\Controllers\Sikeu\SikeuMigratorController::class, 'updateMapping'])
            ->middleware('can:sikeu.akuntansi.manage');
        Route::post('reset', [App\Http\Controllers\Sikeu\SikeuMigratorController::class, 'reset'])
            ->middleware('can:sikeu.akuntansi.manage');
    });

    // Unit Kas Master
    Route::get('master/unit-kas', [App\Http\Controllers\Sikeu\UnitKasController::class, 'index']);
    Route::post('master/unit-kas', [App\Http\Controllers\Sikeu\UnitKasController::class, 'store']);
    Route::put('master/unit-kas/{id}', [App\Http\Controllers\Sikeu\UnitKasController::class, 'update']);
    Route::delete('master/unit-kas/{id}', [App\Http\Controllers\Sikeu\UnitKasController::class, 'destroy']);
    Route::post('master/unit-kas/batch-delete', [App\Http\Controllers\Sikeu\UnitKasController::class, 'batchDestroy']);

    // Pengajuan Kas
    Route::get('pengajuan-kas', [App\Http\Controllers\Sikeu\PengajuanKasController::class, 'index']);
    Route::post('pengajuan-kas', [App\Http\Controllers\Sikeu\PengajuanKasController::class, 'store']);
    Route::get('pengajuan-kas/master/status', [App\Http\Controllers\Sikeu\PengajuanKasController::class, 'getMasterStatus']);
    Route::post('pengajuan-kas/{id}/approve', [App\Http\Controllers\Sikeu\PengajuanKasController::class, 'approve']);
    Route::post('pengajuan-kas/{id}/reject', [App\Http\Controllers\Sikeu\PengajuanKasController::class, 'reject']);

    // Pengajuan Operasional (4 tahap: sarpras -> keuangan -> direktur + pencairan + LPJ + jurnal otomatis)
    Route::get('pengajuan-operasional', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'index']);
    Route::post('pengajuan-operasional', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'store']);
    Route::get('pengajuan-operasional/{id}', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'show']);
    Route::post('pengajuan-operasional/{id}/approve', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'approve']);
    Route::post('pengajuan-operasional/{id}/pencairan', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'pencairan']);
    Route::post('pengajuan-operasional/{id}/setujui-panjar-simpeg', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'setujuiPanjarSimpeg']);
    Route::post('pengajuan-operasional/{id}/tutup-lpj-simpeg', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'tutupLpjSimpeg']);
    Route::post('pengajuan-operasional/{id}/lpj', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'simpanLpj']);
    Route::post('pengajuan-operasional/{id}/reimburse', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'ajukanReimburse']);
    Route::post('lpj/{id}/verifikasi', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'verifikasiLpj']);
    Route::get('referensi/fakultas', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'listFakultas']);
    Route::get('referensi/ruangan', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'listRuangan']);
    Route::get('referensi/kategori-pengajuan', [App\Http\Controllers\Sikeu\PengajuanOperasionalController::class, 'listKategoriPengajuan']);

    // Kas Kecil (Petty Cash): transaksi keluar petugas + pengajuan kas langsung
    Route::get('kas-kecil/referensi/kategori', [App\Http\Controllers\Sikeu\KasKecilController::class, 'referensiKategori']);
    Route::get('kas-kecil/referensi/petugas', [App\Http\Controllers\Sikeu\KasKecilController::class, 'referensiPetugas']);
    Route::post('kas-kecil/pengajuan/{id}/approve', [App\Http\Controllers\Sikeu\KasKecilController::class, 'pengajuanApprove']);
    Route::post('kas-kecil/pengajuan/{id}/reject', [App\Http\Controllers\Sikeu\KasKecilController::class, 'pengajuanReject']);
    Route::delete('kas-kecil/pengajuan/{id}', [App\Http\Controllers\Sikeu\KasKecilController::class, 'pengajuanDestroy']);
    Route::get('kas-kecil', [App\Http\Controllers\Sikeu\KasKecilController::class, 'index']);
    Route::post('kas-kecil', [App\Http\Controllers\Sikeu\KasKecilController::class, 'store']);
    Route::get('kas-kecil/{id}', [App\Http\Controllers\Sikeu\KasKecilController::class, 'show']);
    Route::put('kas-kecil/{id}', [App\Http\Controllers\Sikeu\KasKecilController::class, 'update']);
    Route::get('kas-kecil/{id}/transaksi', [App\Http\Controllers\Sikeu\KasKecilController::class, 'transaksiIndex']);
    Route::post('kas-kecil/{id}/transaksi', [App\Http\Controllers\Sikeu\KasKecilController::class, 'transaksiStore']);
    Route::get('kas-kecil/{id}/pengajuan', [App\Http\Controllers\Sikeu\KasKecilController::class, 'pengajuanIndex']);
    Route::post('kas-kecil/{id}/pengajuan', [App\Http\Controllers\Sikeu\KasKecilController::class, 'pengajuanStore']);

    // Uang Muka Kerja (UMK) — parity legacy transaksi_umk
    Route::get('umk', [App\Http\Controllers\Sikeu\UmkController::class, 'index']);
    Route::post('umk', [App\Http\Controllers\Sikeu\UmkController::class, 'store']);
    Route::get('umk/{id}', [App\Http\Controllers\Sikeu\UmkController::class, 'show'])->whereNumber('id');
    Route::put('umk/{id}', [App\Http\Controllers\Sikeu\UmkController::class, 'update'])->whereNumber('id');
    Route::post('umk/{id}/status', [App\Http\Controllers\Sikeu\UmkController::class, 'updateStatus'])->whereNumber('id');
    Route::delete('umk/{id}', [App\Http\Controllers\Sikeu\UmkController::class, 'destroy'])->whereNumber('id');
    Route::post('umk/batch-delete', [App\Http\Controllers\Sikeu\UmkController::class, 'batchDestroy']);

    // Tutup Kas per Unit — parity legacy tutup_bukus per divisi
    Route::get('tutup-kas', [App\Http\Controllers\Sikeu\TutupKasController::class, 'index']);
    Route::post('tutup-kas', [App\Http\Controllers\Sikeu\TutupKasController::class, 'store']);
    Route::delete('tutup-kas/{id}', [App\Http\Controllers\Sikeu\TutupKasController::class, 'destroy'])->whereNumber('id');
    Route::post('tutup-kas/batch-delete', [App\Http\Controllers\Sikeu\TutupKasController::class, 'batchDestroy']);

    // Laporan Bendahara (parity legacy menuLaporan, basis kas)
    Route::get('laporan-bendahara/saldo-harian', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'saldoHarian']);
    Route::get('laporan-bendahara/saldo-bulanan', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'saldoBulanan']);
    Route::get('laporan-bendahara/harian', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'harian']);
    Route::get('laporan-bendahara/bulanan', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'bulanan']);
    Route::get('laporan-bendahara/periodik', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'periodik']);
    Route::get('laporan-bendahara/perakun', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'perAkun']);
    Route::get('laporan-bendahara/rekap-mahasiswa', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'rekapMahasiswa']);
    Route::post('laporan-bendahara/rekap-perprodikelas', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'rekapPerprodiKelas']);
    Route::get('laporan-bendahara/export-excel', [App\Http\Controllers\Sikeu\LaporanBendaharaController::class, 'exportExcel']);

    // Kompatibilitas legacy untuk gate SIAKAD/SPMB (server-to-server)
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('compat/ringkasan-pembayaran', [App\Http\Controllers\Sikeu\SikeuCompatController::class, 'ringkasan']);
        Route::get('compat/tagihan-aktif', [App\Http\Controllers\Sikeu\SikeuCompatController::class, 'tagihanAktif']);
        Route::get('compat/eligibilitas-ujian', [App\Http\Controllers\Sikeu\SikeuCompatController::class, 'eligibilitasUjian']);
        Route::get('compat/biaya-lain', [App\Http\Controllers\Sikeu\SikeuCompatController::class, 'biayaLain']);
        Route::get('compat/pendaftar/belum-du', [App\Http\Controllers\Sikeu\SikeuCompatController::class, 'belumDaftarUlang']);
    });


    // Tagihan Mahasiswa List & Detail
    Route::get('tagihan', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'indexTagihan']);
    Route::get('tagihan/preview-mass-target', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'previewMassTarget']);
    Route::get('tagihan/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'showTagihan']);
    Route::post('tagihan/{id}/potongan', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'addAdHocPotonganTagihan']);
    Route::delete('tagihan/potongan/{potonganId}', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'deleteAdHocPotonganTagihan']);

    // Master Tarif Gaji & Transport Pegawai (SIKEU)
    Route::get('master/gaji-pegawai', [App\Http\Controllers\Sikeu\MasterGajiPegawaiController::class, 'index']);
    Route::post('master/gaji-pegawai', [App\Http\Controllers\Sikeu\MasterGajiPegawaiController::class, 'store']);

    // Master Jalur Kelas
    Route::get('master/jalur-kelas', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'indexJalurKelas']);
    Route::post('master/jalur-kelas', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'storeJalurKelas']);
    Route::put('master/jalur-kelas/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'updateJalurKelas']);
    Route::delete('master/jalur-kelas/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'destroyJalurKelas']);

    // Master Tarif UKT Kelompok
    Route::get('master/tarif-ukt', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'indexTarifUkt']);
    Route::post('master/tarif-ukt', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'storeTarifUkt']);
    Route::put('master/tarif-ukt/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'updateTarifUkt']);
    Route::delete('master/tarif-ukt/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'destroyTarifUkt']);
    Route::post('master/tarif-ukt/batch-delete', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'batchDestroyTarifUkt']);

    // Master Program Beasiswa
    Route::get('master/beasiswa', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'indexBeasiswa']);
    Route::post('master/beasiswa', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'storeBeasiswa']);
    Route::put('master/beasiswa/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'updateBeasiswa']);
    Route::delete('master/beasiswa/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'destroyBeasiswa']);

    // Mapping Mahasiswa Penerima Beasiswa & Potongan
    Route::get('master/mahasiswa-beasiswa', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'indexMahasiswaBeasiswa']);
    Route::post('master/mahasiswa-beasiswa', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'storeMahasiswaBeasiswa']);
    Route::put('master/mahasiswa-beasiswa/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'updateMahasiswaBeasiswa']);
    Route::delete('master/mahasiswa-beasiswa/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'destroyMahasiswaBeasiswa']);

    // Setting Potongan Khusus Mahasiswa (Di Luar Beasiswa)
    Route::get('master/potongan-mahasiswa', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'indexPotonganMahasiswa']);
    Route::post('master/potongan-mahasiswa', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'storePotonganMahasiswa']);
    Route::put('master/potongan-mahasiswa/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'updatePotonganMahasiswa']);
    Route::delete('master/potongan-mahasiswa/{id}', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'destroyPotonganMahasiswa']);
    Route::post('master/potongan-mahasiswa/batch-delete', [App\Http\Controllers\Sikeu\SikeuExtendedMasterController::class, 'batchDestroyPotonganMahasiswa']);

    // Master Jalur Kelas & Tipe Mahasiswa (Referensi SPMB)
    Route::get('master/referensi/{tipe}', [App\Http\Controllers\API\Spmb\MasterSpmbController::class, 'getReferensi']);


    // Master Biaya Pendidikan (sebelumnya Jenis Biaya)
    Route::get('master/master-biaya', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'indexMasterBiaya']);
    Route::post('master/master-biaya', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'storeMasterBiaya']);
    Route::put('master/master-biaya/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'updateMasterBiaya']);
    Route::delete('master/master-biaya/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'destroyMasterBiaya']);
    Route::post('master/master-biaya/batch-delete', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'batchDestroyMasterBiaya']);

    // Alias master/jenis-biaya for frontend compatibility
    Route::get('master/jenis-biaya', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'indexMasterBiaya']);
    Route::post('master/jenis-biaya', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'storeMasterBiaya']);
    Route::put('master/jenis-biaya/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'updateMasterBiaya']);
    Route::delete('master/jenis-biaya/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'destroyMasterBiaya']);
    Route::post('master/jenis-biaya/batch-delete', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'batchDestroyMasterBiaya']);



    // Penetapan & Integrasi Tipe Tagihan Mahasiswa (SPMB / SIAKAD / Admin Change)
    Route::get('master/student-billing-categories', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getStudentBillingCategories']);
    Route::get('master/student-billing-types', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'indexStudentBillingTypes']);
    Route::post('master/assign-student-billing-type', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'assignStudentBillingType']);
    Route::put('master/update-student-billing-type/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'updateStudentBillingType']);
    Route::post('master/sync-students', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'syncStudentsFromSiakad']);

    // Pencarian Mahasiswa untuk Tagihan & Dispensasi
    Route::get('mahasiswa-search', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'searchMahasiswa']);
    Route::get('master/angkatan-list', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getAngkatanList']);
    Route::get('master/tahun-akademik/aktif', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getActiveTahunAkademik']);
    Route::get('master/tahun-akademik', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getTahunAkademikList']);

    // Portal Tagihan & Invoice Mahasiswa Mandiri
    Route::get('mahasiswa/payment-channels', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'paymentChannels']);
    Route::get('mahasiswa/tagihan', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'myBills']);
    Route::get('mahasiswa/rekening-tujuan', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'rekeningTujuan']);
    Route::get('mahasiswa/invoice/{id}', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'generateInvoice']);
    Route::post('mahasiswa/invoice-batch', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'generateBatchInvoice']);
    Route::get('mahasiswa/riwayat-pembayaran', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'myPaymentHistory']);
    Route::get('mahasiswa/akses-pembayaran', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'aksesPembayaranIndex']);
    Route::put('mahasiswa/{id}/akses-pembayaran', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'updateAksesPembayaran']);
    Route::post('mahasiswa/akses-pembayaran/bulk', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'bulkUpdateAksesPembayaran']);
    Route::post('mahasiswa/pay-bills', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'payBills']);
    Route::post('pembayaran/manual-upload', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'uploadBuktiManual']);
    Route::post('pembayaran/manual-init', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'manualInit']);

    // Piutang Mahasiswa & Export Excel
    Route::get('piutang', [App\Http\Controllers\Sikeu\PiutangMahasiswaController::class, 'index']);
    Route::get('piutang/export-excel', [App\Http\Controllers\Sikeu\PiutangMahasiswaController::class, 'exportExcel']);

    // Dispensasi Pembayaran & Cetak Bukti Resmi
    Route::get('dispensasi', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'index']);
    Route::post('dispensasi', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'store']);
    Route::get('dispensasi/{id}', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'show']);
    Route::get('dispensasi/{id}/cetak-bukti', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'cetakBukti']);
    Route::delete('dispensasi/{id}', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'destroy']);
    Route::post('dispensasi/batch-delete', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'batchDestroy']);

    // Riwayat Pembayaran Mahasiswa
    Route::get('pembayaran', [App\Http\Controllers\Sikeu\ExternalTagihanController::class, 'indexPembayaran']);

    // H2H BTN Syariah (bridge Go): terbitkan billing VA + sinkron terbayar
    Route::post('tagihan/{id}/terbitkan-h2h', [App\Http\Controllers\Sikeu\BsnH2hController::class, 'terbitkan']);
    Route::post('h2h/sync', [App\Http\Controllers\Sikeu\BsnH2hController::class, 'sync']);
    Route::get('h2h/status', [App\Http\Controllers\Sikeu\BsnH2hController::class, 'status']);
    Route::get('h2h/logs', [App\Http\Controllers\Sikeu\BsnH2hController::class, 'logs']);

    // Approval Pimpinan (Tagihan & Dispensasi)
    Route::get('approvals', [App\Http\Controllers\Sikeu\TagihanApprovalController::class, 'index']);
    Route::post('approvals/tagihan/{id}/approve', [App\Http\Controllers\Sikeu\TagihanApprovalController::class, 'approveTagihan']);
    Route::post('approvals/tagihan/{id}/reject', [App\Http\Controllers\Sikeu\TagihanApprovalController::class, 'rejectTagihan']);
    Route::post('approvals/dispensasi/{id}/approve', [App\Http\Controllers\Sikeu\TagihanApprovalController::class, 'approveDispensasi']);
    Route::post('approvals/dispensasi/{id}/reject', [App\Http\Controllers\Sikeu\TagihanApprovalController::class, 'rejectDispensasi']);

    // Pemasukan Kampus (Hibah SIPPM, Donatur, Kerjasama)
    Route::get('pemasukan', [App\Http\Controllers\Sikeu\PemasukanKampusController::class, 'index']);
    Route::post('pemasukan/external', [App\Http\Controllers\Sikeu\PemasukanKampusController::class, 'storeExternalIncome']);

    // Akuntansi & COA
    Route::get('akuntansi/coa', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'indexCoa']);
    Route::post('akuntansi/coa', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'storeCoa']);
    Route::middleware('can:sikeu.pajak_akun.manage')->prefix('pajak/pelaporan-akun')->group(function () {
        Route::get('/', [App\Http\Controllers\Sikeu\PajakPelaporanController::class, 'index']);
        Route::put('/{akunId}', [App\Http\Controllers\Sikeu\PajakPelaporanController::class, 'updateAlias'])->whereNumber('akunId');
        Route::put('/mode', [App\Http\Controllers\Sikeu\PajakPelaporanController::class, 'updateMode']);
    });
    Route::get('akuntansi/jurnal', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'indexJurnal']);
    Route::post('akuntansi/jurnal', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'storeJurnal']);
    Route::get('akuntansi/jurnal/{id}', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'showJurnal']);
    Route::put('akuntansi/jurnal/{id}', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'updateJurnal']);
    Route::delete('akuntansi/jurnal/{id}', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'destroyJurnal']);
    Route::post('akuntansi/jurnal/batch-delete', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'batchDestroyJurnal']);
    Route::get('akuntansi/buku-besar', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'bukuBesar']);
    Route::get('akuntansi/laporan', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'laporanKeuangan']);

    // Saldo awal akuntansi (opening balance): satu URL untuk semua aksi agar
    // CheckMenuAccess dapat memetakan menu -> role secara konsisten.
    Route::get('akuntansi/saldo-awal', [App\Http\Controllers\Sikeu\SaldoAwalController::class, 'index']);
    Route::put('akuntansi/saldo-awal', [App\Http\Controllers\Sikeu\SaldoAwalController::class, 'saveDraft']);
    Route::post('akuntansi/saldo-awal', [App\Http\Controllers\Sikeu\SaldoAwalController::class, 'post']);
    Route::delete('akuntansi/saldo-awal', [App\Http\Controllers\Sikeu\SaldoAwalController::class, 'destroy']);
    Route::get('periode', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'indexPeriode']);
    Route::post('periode', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'storePeriode']);
    Route::post('periode/{id}/tutup', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'tutupPeriode']);
    Route::get('pengaturan-jurnal', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'indexPrefixSetting']);
    Route::put('pengaturan-jurnal', [App\Http\Controllers\Sikeu\AkuntansiController::class, 'updatePrefixSetting']);

    // Master Tarif SPMB (Jalur & Gelombang)
    Route::get('master/tarif-spmb', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'indexTarifSpmb']);
    Route::post('master/tarif-spmb', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'storeTarifSpmb']);
    Route::put('master/tarif-spmb/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'updateTarifSpmb']);
    Route::delete('master/tarif-spmb/{id}', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'destroyTarifSpmb']);

    // Endpoint Integrasi SPMB (Get Tarif Real-Time)
    Route::get('spmb/tarif', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getTarifSpmb']);

    // Setting Tarif per Angkatan/Prodi/Semester
    Route::get('master/setting-tarif', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'index']);
    Route::post('master/setting-tarif', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'store']);
    Route::get('master/setting-tarif/{id}', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'show']);
    Route::put('master/setting-tarif/{id}', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'update']);
    Route::delete('master/setting-tarif/{id}', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'destroy']);
    Route::post('master/setting-tarif/batch-delete', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'batchDestroy']);
    Route::get('master/program-studi', [App\Http\Controllers\Sikeu\SettingTarifController::class, 'getProgramStudiList']);

    // Pembayaran Mahasiswa - Pengaturan Tarif Komponen Biaya (Zero Hardcode, Katalog Biaya, Multi-Tarif Prodi & Angkatan)
    Route::prefix('pembayaran-mahasiswa')->group(function () {
        Route::get('tarif', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'index']);
        Route::post('tarif', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'store']);
        Route::get('tarif/{id}', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'show']);
        Route::put('tarif/{id}', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'update']);
        Route::delete('tarif/{id}', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'destroy']);
        Route::post('tarif/batch-delete', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'batchDestroy']);
        Route::get('katalog-biaya', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'katalogBiaya']);
        Route::get('prodi-list', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'prodiList']);
        Route::get('summary', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'summary']);
        Route::get('tarif-mahasiswa', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'tarifMahasiswa']);
        Route::get('tagihan', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'indexTagihan']);
        Route::post('tagihan', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'storeTagihan']);
        Route::post('tagihan/{id}/alih-periode', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'alihPeriodeTagihan'])->whereNumber('id');
        Route::delete('tagihan/{id}', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'destroyTagihan']);
        Route::post('tagihan/batch-delete', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'batchDestroyTagihan']);
        Route::get('mass-tagihan/preview', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'previewMassTagihan']);
        Route::post('mass-tagihan', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'storeMassTagihan']);
        Route::get('potongan', [App\Http\Controllers\Sikeu\PembayaranMahasiswaPotonganController::class, 'index']);
        Route::post('potongan', [App\Http\Controllers\Sikeu\PembayaranMahasiswaPotonganController::class, 'store']);
        Route::get('potongan/{id}', [App\Http\Controllers\Sikeu\PembayaranMahasiswaPotonganController::class, 'show']);
        Route::delete('potongan/{id}', [App\Http\Controllers\Sikeu\PembayaranMahasiswaPotonganController::class, 'destroy']);
        Route::post('potongan/batch-delete', [App\Http\Controllers\Sikeu\PembayaranMahasiswaPotonganController::class, 'batchDestroy']);
        Route::post('alihkan-pembayaran', [App\Http\Controllers\Sikeu\PembayaranMahasiswaTarifController::class, 'alihkanPembayaran']);
    });

    // Pengaturan On/Off Skema Golongan UKT
    Route::get('settings/golongan-ukt', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'getUktSetting']);
    Route::post('settings/golongan-ukt', [App\Http\Controllers\Sikeu\SikeuMasterController::class, 'updateUktSetting']);

    // Pembayaran Kasir Kampus (Offline) & Koreksi
    Route::get('mahasiswa/{id}/unpaid-bills', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'getStudentUnpaidBills']);
    Route::post('pembayaran/kasir', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'processPayment']);
    Route::post('pembayaran/direct-cashier', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'directCashierPayment']);
    Route::delete('pembayaran/loket/{id}', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'deleteLoketPayment'])->whereNumber('id');
    Route::post('pembayaran/loket/batch-delete', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'batchDeleteLoketPayment']);
    Route::post('pembayaran/loket/{id}/ajukan-hapus-auditor', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'requestAuditorVoidLoket'])->whereNumber('id');
    Route::post('pembayaran/loket/{id}/keputusan-auditor', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'decideAuditorVoidLoket'])->whereNumber('id');
    Route::post('pembayaran/loket/{id}/bukti-transfer', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'uploadBuktiLoket'])->whereNumber('id');
    Route::post('pembayaran/{id}/koreksi', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'koreksiPayment']);
    Route::post('pembayaran/{id}/approve-manual', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'approveManual']);
    Route::post('pembayaran/{id}/reject-manual', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'rejectManual']);

    // Koreksi Alokasi Pembayaran (redistribusi alokasi antar tagihan same-student)
    Route::get('koreksi-alokasi', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'index']);
    Route::get('koreksi-alokasi/konsolidasi', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'konsolidasi']);
    Route::post('koreksi-alokasi/simulate', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'simulate']);
    Route::post('koreksi-alokasi/draft', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'draft']);
    Route::get('koreksi-alokasi/tagihan/{id}/sisa', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'sisaTagihan']);
    Route::get('koreksi-alokasi/{id}', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'show'])->whereNumber('id');
    Route::post('koreksi-alokasi/{id}/approve', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'approve'])->whereNumber('id');
    Route::post('koreksi-alokasi/{id}/reject', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'reject'])->whereNumber('id');
    Route::post('koreksi-alokasi/{id}/apply', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'apply'])->whereNumber('id');
    Route::post('koreksi-alokasi/{id}/cancel', [App\Http\Controllers\Sikeu\KoreksiAlokasiController::class, 'cancel'])->whereNumber('id');

    // Perubahan Prodi / Jenis Pendaftaran (efektif TA+semester, histori auditabel)
    Route::get('perubahan-prodi', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'index']);
    Route::get('perubahan-prodi/dampak', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'dampak']);
    Route::post('perubahan-prodi', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'store']);
    Route::get('perubahan-prodi/{id}', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'show'])->whereNumber('id');
    Route::post('perubahan-prodi/{id}/approve', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'approve'])->whereNumber('id');
    Route::post('perubahan-prodi/{id}/reject', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'reject'])->whereNumber('id');
    Route::post('perubahan-prodi/{id}/apply', [App\Http\Controllers\Sikeu\PerubahanProdiController::class, 'apply'])->whereNumber('id');

    // Generate Tagihan Semester Masal
    Route::post('tagihan/generate-mass', [App\Http\Controllers\Sikeu\PembayaranKasirController::class, 'generateMassTagihan']);

    // SPMB Checkout lookup (butuh login)
    Route::get('checkout/lookup-va', [App\Http\Controllers\Sikeu\SpmBSikeuCallbackController::class, 'lookupVa']);

    // Dashboard Executive Summary & Live Xendit Balance
    Route::get('dashboard-summary', [App\Http\Controllers\Sikeu\SikeuDashboardController::class, 'summary']);

    // Pengeluaran Kampus & Vendor / Petty Cash Operasional
    Route::get('pengeluaran', [App\Http\Controllers\Sikeu\PengeluaranKampusController::class, 'index']);
    Route::post('pengeluaran', [App\Http\Controllers\Sikeu\PengeluaranKampusController::class, 'store']);
    Route::get('pengeluaran/master/kategori', [App\Http\Controllers\Sikeu\PengeluaranKampusController::class, 'getKategori']);
    Route::get('pengeluaran/{id}', [App\Http\Controllers\Sikeu\PengeluaranKampusController::class, 'show']);

    // Pajak Kampus (PPh 21, PPh 23, PPN 11%) & Setor NTPN
    Route::get('pajak', [App\Http\Controllers\Sikeu\PajakKampusController::class, 'index']);
    Route::post('pajak/{id}/setor', [App\Http\Controllers\Sikeu\PajakKampusController::class, 'setorPajak']);
});

/*
|--------------------------------------------------------------------------
| Host-to-Host (H2H) Bank Native Endpoints (BTN Syariah)
|--------------------------------------------------------------------------
| Menangani integrasi langsung transaksi perbankan (Inquiry, Payment, Reversal)
| tanpa dependensi microservice Go atau database sikeudb terpisah.
*/
Route::middleware('throttle:120,1')->group(function () {
    Route::post('v1/h2h/btns', [App\Http\Controllers\Sikeu\H2hBankController::class, 'handleBtns']);
    Route::get('v1/h2h/btns/tes', [App\Http\Controllers\Sikeu\H2hBankController::class, 'ping']);

    // Alias untuk kompatibilitas backward spesifikasi URL Bank
    Route::post('h2h/btns', [App\Http\Controllers\Sikeu\H2hBankController::class, 'handleBtns']);
    Route::get('h2h/btns/tes', [App\Http\Controllers\Sikeu\H2hBankController::class, 'ping']);
    Route::post('btns', [App\Http\Controllers\Sikeu\H2hBankController::class, 'handleBtns']);
    Route::get('btns/tes', [App\Http\Controllers\Sikeu\H2hBankController::class, 'ping']);
});

/*
|--------------------------------------------------------------------------
| Payment Gateway Callbacks / Webhooks (publik + verifikasi token)
|--------------------------------------------------------------------------
| Tidak memakai auth:api agar dapat dipanggil oleh payment gateway. Keamanan
| dijaga oleh middleware payment.callback (x-callback-token).
*/
Route::middleware('payment.callback')->prefix('v1/sikeu')->group(function () {
    Route::post('callback/spmb/{calonMahasiswaId}', [App\Http\Controllers\Sikeu\SpmBSikeuCallbackController::class, 'handleSpmbPaymentCallback']);
    Route::post('callback/xendit', [App\Http\Controllers\Sikeu\SpmBSikeuCallbackController::class, 'handleXenditCallback']);
    Route::post('callback/va-paid', [App\Http\Controllers\Sikeu\MahasiswaTagihanController::class, 'vaPaymentCallback']);
});

// Webhook Midtrans (publik, keamanan divalidasi via SHA512 signature key di MidtransCallbackController)
Route::post('v1/sikeu/callback/midtrans', [App\Http\Controllers\Sikeu\MidtransCallbackController::class, 'handleCallback']);
Route::post('v1/sikeu/callback/xendit-checkout', [App\Http\Controllers\Sikeu\SpmbOnlinePaymentController::class, 'xendit']);
Route::post('sikeu/callback/midtrans', [App\Http\Controllers\Sikeu\MidtransCallbackController::class, 'handleCallback']);

// Simulasi pembayaran SPMB (khusus local/testing, butuh login & kepemilikan tagihan)
Route::middleware('auth:api')->prefix('v1/sikeu')->group(function () {
    Route::post('callback/spmb/{calonMahasiswaId}/simulate', [App\Http\Controllers\Sikeu\SpmBSikeuCallbackController::class, 'simulateSpmbPayment']);
});

// Pencairan Reward Referral SPMB (invoice masuk untuk admin keuangan).
Route::middleware(['auth:api', 'can:sikeu.pengeluaran.read'])->prefix('v1/sikeu')->group(function () {
    Route::get('referral-pencairan', [App\Http\Controllers\Sikeu\ReferralPencairanController::class, 'index']);
    Route::get('referral-pencairan/{id}', [App\Http\Controllers\Sikeu\ReferralPencairanController::class, 'show']);
    Route::post('referral-pencairan/{id}/approve', [App\Http\Controllers\Sikeu\ReferralPencairanController::class, 'approve']);
    Route::post('referral-pencairan/{id}/cairkan', [App\Http\Controllers\Sikeu\ReferralPencairanController::class, 'cairkan']);
});

// Alias for direct non-v1 calls (backward compatibility with axios client baseURL)
Route::middleware('auth:api')->prefix('sikeu')->group(function () {
    Route::get('master/gaji-pegawai', [App\Http\Controllers\Sikeu\MasterGajiPegawaiController::class, 'index']);
    Route::post('master/gaji-pegawai', [App\Http\Controllers\Sikeu\MasterGajiPegawaiController::class, 'store']);
});

// Public Printable Document Route (Accessible directly via browser link)
Route::get('sippm/pengumuman/{id}/html-draft', [App\Http\Controllers\Sippm\PengumumanSippmController::class, 'renderDraftHtml']);

// Public Payment Receipt Verification Route (Accessible by scanning QR Code on physical receipt)
Route::get('v1/sikeu/pembayaran/validasi/{kode_transaksi}', [App\Http\Controllers\Sikeu\ExternalTagihanController::class, 'validasiPembayaranPublik'])
    ->where('kode_transaksi', '.*');

// Public Kartu Ujian Verification Route (Accessible by scanning QR Code on printed card)
Route::middleware('throttle:30,1')->get('v1/siakad/kartu-ujian/validasi/{token}', [App\Http\Controllers\API\Siakad\KartuUjianController::class, 'validasi']);

// Public Academic Document Verification Route (KHS/Transkrip QR)
Route::middleware('throttle:30,1')->get('v1/siakad/dokumen/validasi/{token}', [App\Http\Controllers\API\Siakad\DokumenController::class, 'validasi']);

// Public SK Tanda Lulus SPMB Verification Route (QR pada surat)
Route::middleware('throttle:30,1')->get('v1/spmb/sk/validasi/{token}', [App\Http\Controllers\API\Spmb\SkVerifikasiController::class, 'validasi']);

// Public Dispensasi Letter Verification Route (Accessible by scanning QR Code on printed letter)
Route::get('v1/sikeu/dispensasi/validasi/{signature_hash}', [App\Http\Controllers\Sikeu\DispensasiTagihanController::class, 'validasiDispensasiPublik']);

/*
|--------------------------------------------------------------------------
| SINAPRA (Sarana, Prasarana, & Aset) Routes
|--------------------------------------------------------------------------
*/
Route::middleware('auth:api')->prefix('sinapra')->group(function () {
    // Dashboard Summary
    Route::get('dashboard-summary', [App\Http\Controllers\Sinapra\SinapraDashboardController::class, 'summary']);

    // Gedung & Ruangan
    Route::get('gedung', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'index']);
    Route::post('gedung', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'store']);
    Route::get('gedung/{gedung}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'show']);
    Route::put('gedung/{gedung}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'update']);
    Route::delete('gedung/{gedung}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'destroy']);

    Route::get('ruangan', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'indexRuangan']);
    Route::post('ruangan', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'storeRuangan']);
    Route::post('ruangan/check-ketersediaan', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'checkKetersediaanRuangan']);
    Route::get('ruangan/{ruangan}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'showRuangan']);
    Route::put('ruangan/{ruangan}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'updateRuangan']);
    Route::delete('ruangan/{ruangan}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'destroyRuangan']);
    Route::get('ruangan/{ruangan}/laboran', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'getLaboran']);
    Route::post('ruangan/{ruangan}/laboran', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'assignLaboran']);
    Route::delete('ruangan/{ruangan}/laboran/{user}', [App\Http\Controllers\Sinapra\GedungRuanganController::class, 'unassignLaboran']);

    // Laboran per Program Studi
    Route::get('laboran-prodi', [App\Http\Controllers\Sinapra\LaboranProdiController::class, 'index']);
    Route::get('laboran-prodi/eligible-users', [App\Http\Controllers\Sinapra\LaboranProdiController::class, 'eligibleUsers']);
    Route::post('laboran-prodi', [App\Http\Controllers\Sinapra\LaboranProdiController::class, 'store']);
    Route::delete('laboran-prodi/{laboranProdi}', [App\Http\Controllers\Sinapra\LaboranProdiController::class, 'destroy']);

    // Kategori Aset & Aset
    Route::get('kategori-aset', [App\Http\Controllers\Sinapra\AsetController::class, 'indexKategori']);
    Route::post('kategori-aset', [App\Http\Controllers\Sinapra\AsetController::class, 'storeKategori']);
    Route::get('kategori-aset/{kategori}', [App\Http\Controllers\Sinapra\AsetController::class, 'showKategori']);
    Route::put('kategori-aset/{kategori}', [App\Http\Controllers\Sinapra\AsetController::class, 'updateKategori']);
    Route::delete('kategori-aset/{kategori}', [App\Http\Controllers\Sinapra\AsetController::class, 'destroyKategori']);

    Route::get('aset', [App\Http\Controllers\Sinapra\AsetController::class, 'index']);
    Route::post('aset', [App\Http\Controllers\Sinapra\AsetController::class, 'store']);
    Route::get('aset/preview-nomor', [App\Http\Controllers\Sinapra\AsetController::class, 'previewNomor']);
    Route::post('aset/labels/batch', [App\Http\Controllers\Sinapra\AsetController::class, 'getBatchLabels']);
    Route::get('aset/{aset}', [App\Http\Controllers\Sinapra\AsetController::class, 'show']);
    Route::get('aset/{aset}/label', [App\Http\Controllers\Sinapra\AsetController::class, 'getLabel']);
    Route::get('aset/{aset}/hitung-penyusutan', [App\Http\Controllers\Sinapra\AsetController::class, 'hitungPenyusutan']);
    Route::post('aset/{aset}/post-jurnal-penyusutan', [App\Http\Controllers\Sinapra\AsetController::class, 'postJurnalPenyusutan']);
    Route::get('aset/{aset}/riwayat-penyusutan', [App\Http\Controllers\Sinapra\AsetController::class, 'getRiwayatPenyusutan']);
    Route::put('aset/{aset}', [App\Http\Controllers\Sinapra\AsetController::class, 'update']);
    Route::delete('aset/{aset}', [App\Http\Controllers\Sinapra\AsetController::class, 'destroy']);

    // Peminjaman Ruangan & Aset
    Route::get('peminjaman-ruangan', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'indexRuangan']);
    Route::post('peminjaman-ruangan', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'applyRuangan']);
    Route::get('peminjaman-ruangan/{peminjaman}', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'showRuangan']);
    Route::get('peminjaman-ruangan/{peminjaman}/surat', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'suratRuangan']);
    Route::post('peminjaman-ruangan/{peminjaman}/approve-laboran', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'approveLaboranRuangan']);
    Route::post('peminjaman-ruangan/{peminjaman}/approve', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'approveRuangan']);

    Route::get('peminjaman-aset', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'indexAset']);
    Route::post('peminjaman-aset', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'applyAset']);
    Route::get('peminjaman-aset/{peminjaman}', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'showAset']);
    Route::post('peminjaman-aset/{peminjaman}/approve-laboran', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'approveLaboranAset']);
    Route::post('peminjaman-aset/{peminjaman}/approve', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'approveAset']);
    Route::get('peminjaman-aset/{peminjaman}/surat', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'suratAset']);
    Route::post('peminjaman-aset/{peminjaman}/kembalikan', [App\Http\Controllers\Sinapra\PeminjamanController::class, 'kembalikanAset']);

    // Maintenance / Perawatan
    Route::get('maintenance', [App\Http\Controllers\Sinapra\MaintenanceController::class, 'index']);
    Route::post('maintenance', [App\Http\Controllers\Sinapra\MaintenanceController::class, 'store']);
    Route::get('maintenance/{maintenance}', [App\Http\Controllers\Sinapra\MaintenanceController::class, 'show']);
    Route::put('maintenance/{maintenance}', [App\Http\Controllers\Sinapra\MaintenanceController::class, 'update']);
    Route::delete('maintenance/{maintenance}', [App\Http\Controllers\Sinapra\MaintenanceController::class, 'destroy']);

    // Pengajuan Pengadaan Barang
    Route::get('pengadaan', [App\Http\Controllers\Sinapra\PengadaanController::class, 'index']);
    Route::post('pengadaan', [App\Http\Controllers\Sinapra\PengadaanController::class, 'store']);
    Route::get('pengadaan/{pengadaan}', [App\Http\Controllers\Sinapra\PengadaanController::class, 'show']);
    Route::patch('pengadaan/{pengadaan}/status', [App\Http\Controllers\Sinapra\PengadaanController::class, 'updateStatus']);
    Route::delete('pengadaan/{pengadaan}', [App\Http\Controllers\Sinapra\PengadaanController::class, 'destroy']);

    // FASE 4: Manajemen Khusus Laboratorium
    // 0. Early Warning System
    Route::get('laboratorium/early-warnings', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'earlyWarnings']);

    // 1. Bahan Habis Pakai (BHP Lab)
    Route::get('lab-bhp', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'indexBhp']);
    Route::post('lab-bhp', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'storeBhp']);
    Route::get('lab-bhp/{lab_bhp}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'showBhp']);
    Route::put('lab-bhp/{lab_bhp}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'updateBhp']);
    Route::delete('lab-bhp/{lab_bhp}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'destroyBhp']);
    Route::post('lab-bhp/{lab_bhp}/transaksi', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'transaksiBhp']);

    // 2. Surat Bebas Tanggungan Lab
    Route::get('bebas-tanggungan', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'indexBebasTanggungan']);
    Route::post('bebas-tanggungan', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'storeBebasTanggungan']);
    Route::get('bebas-tanggungan/{bebas_tanggungan}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'showBebasTanggungan']);
    Route::post('bebas-tanggungan/{bebas_tanggungan}/approve', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'approveBebasTanggungan']);

    // 3. Kalibrasi Alat Presisi
    Route::get('alat-kalibrasi', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'indexKalibrasi']);
    Route::post('alat-kalibrasi', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'storeKalibrasi']);
    Route::get('alat-kalibrasi/{alat_kalibrasi}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'showKalibrasi']);
    Route::put('alat-kalibrasi/{alat_kalibrasi}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'updateKalibrasi']);
    Route::delete('alat-kalibrasi/{alat_kalibrasi}', [App\Http\Controllers\Sinapra\LaboratoriumController::class, 'destroyKalibrasi']);

    // ─────────────────────────────────────────────────────────────
    // FASE 5: Stock Opname, Mutasi Aset, & Disposal Pemutihan
    // ─────────────────────────────────────────────────────────────
    // 1. Stock Opname Fisik
    Route::get('stock-opname', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'indexStockOpname']);
    Route::post('stock-opname', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'storeStockOpname']);
    Route::get('stock-opname/{id}', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'showStockOpname']);
    Route::put('stock-opname/{id}/items/{itemId}', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'updateStockOpnameItem']);
    Route::post('stock-opname/{id}/finish', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'finishStockOpname']);

    // 2. Mutasi Aset Antar-Ruangan
    Route::get('mutasi-aset', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'indexMutasi']);
    Route::post('mutasi-aset', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'storeMutasi']);
    Route::post('mutasi-aset/{id}/approve', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'approveMutasi']);

    // 3. Penghapusan / Disposal Aset
    Route::get('disposal-aset', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'indexDisposal']);
    Route::post('disposal-aset', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'storeDisposal']);
    Route::post('disposal-aset/{id}/approve', [App\Http\Controllers\Sinapra\AuditMutasiDisposalController::class, 'approveDisposal']);

    // ─────────────────────────────────────────────────────────────
    // FASE 6: Kalender Terpadu Ketersediaan Ruangan (SINAPRA + SIAKAD)
    // ─────────────────────────────────────────────────────────────
    Route::get('kalender-ruangan', [App\Http\Controllers\Sinapra\KalenderRuanganController::class, 'index']);

    // ─────────────────────────────────────────────────────────────
    // MASTER DATA SINAPRA (Pola Dedicated Tables ala SIMPEG)
    // ─────────────────────────────────────────────────────────────
    Route::get('master/kategori-aset', [App\Http\Controllers\Sinapra\AsetController::class, 'indexKategori']);
    Route::post('master/kategori-aset', [App\Http\Controllers\Sinapra\AsetController::class, 'storeKategori']);
    Route::get('master/kategori-aset/{kategori}', [App\Http\Controllers\Sinapra\AsetController::class, 'showKategori']);
    Route::put('master/kategori-aset/{kategori}', [App\Http\Controllers\Sinapra\AsetController::class, 'updateKategori']);
    Route::delete('master/kategori-aset/{kategori}', [App\Http\Controllers\Sinapra\AsetController::class, 'destroyKategori']);

    Route::get('master/tipe-ruangan', [App\Http\Controllers\Sinapra\MasterTipeRuanganController::class, 'index']);
    Route::post('master/tipe-ruangan', [App\Http\Controllers\Sinapra\MasterTipeRuanganController::class, 'store']);
    Route::get('master/tipe-ruangan/{tipe_ruangan}', [App\Http\Controllers\Sinapra\MasterTipeRuanganController::class, 'show']);
    Route::put('master/tipe-ruangan/{tipe_ruangan}', [App\Http\Controllers\Sinapra\MasterTipeRuanganController::class, 'update']);
    Route::delete('master/tipe-ruangan/{tipe_ruangan}', [App\Http\Controllers\Sinapra\MasterTipeRuanganController::class, 'destroy']);

    Route::get('master/satuan', [App\Http\Controllers\Sinapra\MasterSatuanController::class, 'index']);
    Route::post('master/satuan', [App\Http\Controllers\Sinapra\MasterSatuanController::class, 'store']);
    Route::get('master/satuan/{satuan}', [App\Http\Controllers\Sinapra\MasterSatuanController::class, 'show']);
    Route::put('master/satuan/{satuan}', [App\Http\Controllers\Sinapra\MasterSatuanController::class, 'update']);
    Route::delete('master/satuan/{satuan}', [App\Http\Controllers\Sinapra\MasterSatuanController::class, 'destroy']);

    Route::get('master/vendor', [App\Http\Controllers\Sinapra\MasterVendorController::class, 'index']);
    Route::post('master/vendor', [App\Http\Controllers\Sinapra\MasterVendorController::class, 'store']);
    Route::get('master/vendor/{vendor}', [App\Http\Controllers\Sinapra\MasterVendorController::class, 'show']);
    Route::put('master/vendor/{vendor}', [App\Http\Controllers\Sinapra\MasterVendorController::class, 'update']);
    Route::delete('master/vendor/{vendor}', [App\Http\Controllers\Sinapra\MasterVendorController::class, 'destroy']);

    Route::get('master/asal-pengadaan', [App\Http\Controllers\Sinapra\MasterAsalPengadaanController::class, 'index']);
    Route::post('master/asal-pengadaan', [App\Http\Controllers\Sinapra\MasterAsalPengadaanController::class, 'store']);
    Route::get('master/asal-pengadaan/{asal_pengadaan}', [App\Http\Controllers\Sinapra\MasterAsalPengadaanController::class, 'show']);
    Route::put('master/asal-pengadaan/{asal_pengadaan}', [App\Http\Controllers\Sinapra\MasterAsalPengadaanController::class, 'update']);
    Route::delete('master/asal-pengadaan/{asal_pengadaan}', [App\Http\Controllers\Sinapra\MasterAsalPengadaanController::class, 'destroy']);

    Route::get('master/kategori-bhp', [App\Http\Controllers\Sinapra\MasterKategoriBhpController::class, 'index']);
    Route::post('master/kategori-bhp', [App\Http\Controllers\Sinapra\MasterKategoriBhpController::class, 'store']);
    Route::get('master/kategori-bhp/{kategori_bhp}', [App\Http\Controllers\Sinapra\MasterKategoriBhpController::class, 'show']);
    Route::put('master/kategori-bhp/{kategori_bhp}', [App\Http\Controllers\Sinapra\MasterKategoriBhpController::class, 'update']);
    Route::delete('master/kategori-bhp/{kategori_bhp}', [App\Http\Controllers\Sinapra\MasterKategoriBhpController::class, 'destroy']);

    // Plotting Role Laboran per Program Studi (SIAKAD)
    Route::get('master/prodi-roles', [App\Http\Controllers\Sinapra\ProdiRoleController::class, 'index']);
    Route::get('master/prodi-roles/roles-options', [App\Http\Controllers\Sinapra\ProdiRoleController::class, 'getAvailableRoles']);
    Route::post('master/prodi-roles/{prodiId}', [App\Http\Controllers\Sinapra\ProdiRoleController::class, 'update']);
    Route::put('master/prodi-roles/{prodiId}', [App\Http\Controllers\Sinapra\ProdiRoleController::class, 'update']);

    // Import Excel & Unduh Template Data SINAPRA
    Route::post('import/{entity}', [App\Http\Controllers\Sinapra\SinapraImportController::class, 'import']);
    Route::get('import/template/{entity}', [App\Http\Controllers\Sinapra\SinapraImportController::class, 'downloadTemplate']);
});

// ==============================================================================
// MODUL ARSIP (TATA PERSURATAN & PENOMORAN SURAT)
// ==============================================================================
Route::middleware('auth:api')->prefix('arsip')->group(function () {
    // Dashboard Stats
    Route::get('dashboard', [App\Http\Controllers\Arsip\ArsipDashboardController::class, 'index']);

    // Master Kop Surat
    Route::get('kop-surat/by-year', [App\Http\Controllers\Arsip\KopSuratController::class, 'getByYear']);
    Route::post('kop-surat/{id}/toggle-active', [App\Http\Controllers\Arsip\KopSuratController::class, 'toggleActive']);
    Route::apiResource('kop-surat', App\Http\Controllers\Arsip\KopSuratController::class);

    // Master Klasifikasi & Kode Unit
    Route::apiResource('klasifikasi', App\Http\Controllers\Arsip\KlasifikasiSuratController::class);

    // Request Nomor Surat Lintas Modul
    Route::post('request-nomor/{id}/verify', [App\Http\Controllers\Arsip\RequestNomorSuratController::class, 'verify']);
    Route::apiResource('request-nomor', App\Http\Controllers\Arsip\RequestNomorSuratController::class)->only(['index', 'store', 'show']);

    // Nomor Surat Definitif (Satuan / Bulk)
    Route::get('nomor-surat/check', [App\Http\Controllers\Arsip\NomorSuratController::class, 'check']);
    Route::post('nomor-surat/{id}/upload-surat', [App\Http\Controllers\Arsip\NomorSuratController::class, 'uploadSurat']);
    Route::get('nomor-surat/{id}/download-surat', [App\Http\Controllers\Arsip\NomorSuratController::class, 'downloadSurat']);
    Route::post('nomor-surat/{id}/upload-dokumen', [App\Http\Controllers\Arsip\NomorSuratController::class, 'uploadDokumen']);
    Route::post('nomor-surat/{id}/batalkan', [App\Http\Controllers\Arsip\NomorSuratController::class, 'batalkan']);
    Route::apiResource('nomor-surat', App\Http\Controllers\Arsip\NomorSuratController::class);

    // Surat Masuk Eksternal & Disposisi Pegawai
    Route::get('surat-masuk/pegawai-options', [App\Http\Controllers\Arsip\SuratMasukController::class, 'pegawaiOptions']);
    Route::post('surat-masuk/{id}/disposisi', [App\Http\Controllers\Arsip\SuratMasukController::class, 'disposisi']);
    Route::get('surat-masuk/{id}/download-file', [App\Http\Controllers\Arsip\SuratMasukController::class, 'downloadFile']);
    Route::get('surat-masuk/{id}/download-lembar-disposisi', [App\Http\Controllers\Arsip\SuratMasukController::class, 'downloadLembarDisposisi']);
    Route::apiResource('surat-masuk', App\Http\Controllers\Arsip\SuratMasukController::class);
});





/*
|--------------------------------------------------------------------------
| Mobile Attendance (Flutter Android) & Python Face Microservice Routes (v1)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    // 1. Publik / Auth Mobile App (Flutter)
    Route::post('/auth/login', [App\Http\Controllers\API\AuthController::class, 'login']);
    Route::post('/mobile/mahasiswa/auth/login', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'login'])
        ->middleware('throttle:login');

    // 2. Microservice Python Face Recognition (Port 8001)
    // Health tetap publik untuk monitoring; endpoint biometrik wajib auth dan permission.
    Route::get('/face/health', [App\Http\Controllers\API\FaceRecognitionController::class, 'health']);
    Route::middleware(['auth:api', 'can:simpeg.presensi.create'])->prefix('face')->group(function () {
        Route::post('/verify', [App\Http\Controllers\API\FaceRecognitionController::class, 'verify']);
        Route::post('/extract', [App\Http\Controllers\API\FaceRecognitionController::class, 'extract']);
        Route::post('/enroll', [App\Http\Controllers\API\FaceRecognitionController::class, 'enroll']);
    });

    // 3. Mobile Authenticated (Passport / Sanctum)
    Route::middleware(['auth:api'])->group(function () {
        // Autentikasi & Profil Karyawan
        Route::get('/auth/profile', [App\Http\Controllers\API\AuthController::class, 'profile']);
        Route::get('/auth/me', [App\Http\Controllers\API\AuthController::class, 'profile']);
        Route::post('/auth/consent', [App\Http\Controllers\API\AuthController::class, 'recordConsent']);
        Route::post('/auth/enroll-face', [App\Http\Controllers\API\AuthController::class, 'enrollFace']);
        Route::post('/auth/reset-face', [App\Http\Controllers\API\AuthController::class, 'resetFace']);
        Route::post('/auth/logout', [App\Http\Controllers\API\AuthController::class, 'logout']);

        // Presensi Mobile
        Route::get('/attendance/settings', [App\Http\Controllers\API\AttendanceController::class, 'settings']);
        Route::get('/attendance/today', [App\Http\Controllers\API\AttendanceController::class, 'todayStatus']);
        Route::post('/attendance/clock-in', [App\Http\Controllers\API\AttendanceController::class, 'clockIn']);
        Route::post('/attendance/clock-out', [App\Http\Controllers\API\AttendanceController::class, 'clockOut']);
        Route::post('/attendance/keterangan', [App\Http\Controllers\API\AttendanceController::class, 'keterangan']);
        Route::get('/attendance/history', [App\Http\Controllers\API\AttendanceController::class, 'history']);
        Route::get('/attendance/recap', [App\Http\Controllers\API\AttendanceController::class, 'recap']);

        // Aplikasi Mobile Mahasiswa Terpadu (Beranda, Presensi QR 30 Detik, LMS, SIAKAD, & SIKEU)
        Route::prefix('mobile/mahasiswa')->group(function () {
            Route::get('/home', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'home']);
            Route::get('/periode', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'periode']);

            // Presensi Perkuliahan (QR/Token 30 Detik, Izin/Sakit, & Rekap)
            Route::get('/presensi/sesi-aktif', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sesiPresensiAktif']);
            Route::post('/presensi/scan', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'scanPresensi']);
            // Alias self check-in (kontrak & otorisasi identik dengan /presensi/scan) untuk aplikasi mobile.
            Route::post('/presensi/check-in', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'checkInPresensi']);
            Route::get('/presensi/pertemuan/{pertemuanId}', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'detailPresensiPertemuan'])->whereNumber('pertemuanId');
            Route::post('/presensi/pertemuan/{pertemuanId}/izin', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'ajukanIzin'])->whereNumber('pertemuanId');
            Route::get('/presensi/rekap', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'rekapPresensi']);

            // LMS Mobile (Overview, Kelas, Pertemuan, Tugas, Tryout/Ujian Khusus, & Forum)
            Route::get('/lms/overview', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsOverview']);
            Route::get('/lms/kelas', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsKelas']);
            Route::get('/lms/kelas/{kelasId}', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsKelasDetail'])->whereNumber('kelasId');
            Route::get('/lms/kelas/{kelasId}/rekap-absensi', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'rekapAbsensiKelas'])->whereNumber('kelasId');
            Route::get('/lms/pertemuan/{pertemuanId}', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsPertemuanDetail'])->whereNumber('pertemuanId');
            Route::get('/lms/tugas', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsTugas']);
            Route::get('/lms/tryout', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsTryout']);
            Route::get('/lms/forum', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'lmsForum']);

            // Notifikasi & Push Notification Perangkat (Mahasiswa)
            Route::get('/notifikasi', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'index']);
            Route::get('/notifikasi/unread-count', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'unreadCount']);
            Route::post('/notifikasi/read-all', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'markAllRead']);
            Route::post('/notifikasi/{id}/read', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'markRead'])->whereNumber('id');
            Route::post('/push-token', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'registerPushToken']);
            Route::delete('/push-token', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'unregisterPushToken']);

            // Inbox notifikasi sistem, termasuk notifikasi pembayaran SIKEU.
            Route::prefix('notifications')->group(function () {
                Route::get('/', [App\Http\Controllers\API\SystemNotificationController::class, 'index']);
                Route::get('/unread-count', [App\Http\Controllers\API\SystemNotificationController::class, 'unreadCount']);
                Route::post('/read-all', [App\Http\Controllers\API\SystemNotificationController::class, 'markAllRead']);
                Route::post('/{id}/read', [App\Http\Controllers\API\SystemNotificationController::class, 'markRead'])->whereNumber('id');
            });

            // SIAKAD Mobile (Profil & KTM Digital, Jadwal, KRS, KHS, & Transkrip)
            Route::get('/siakad/profil', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'siakadProfil']);
            Route::get('/siakad/jadwal', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'siakadJadwal']);
            Route::get('/siakad/krs', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'siakadKrs']);
            Route::get('/siakad/khs', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'siakadKhs']);
            Route::get('/siakad/transkrip', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'siakadTranskrip']);

            // SIKEU Mobile (Ringkasan, Tagihan/Invoice, Riwayat Pembayaran, Beasiswa, & Dispensasi)
            Route::get('/sikeu/ringkasan', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuRingkasan']);
            Route::get('/sikeu/tagihan', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuTagihan']);
            Route::get('/sikeu/pembayaran', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuPembayaran']);
            Route::get('/sikeu/beasiswa', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuBeasiswa']);
            Route::get('/sikeu/dispensasi', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuDispensasi']);
            Route::get('/sikeu/komponen-pembayaran', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuKomponenPembayaran']);
            Route::post('/sikeu/buat-tagihan', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuBuatTagihan']);
            Route::delete('/sikeu/tagihan/{id}', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuBatalkanTagihan'])->whereNumber('id');
            Route::get('/sikeu/payment-channels', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuPaymentChannels']);
            Route::post('/sikeu/invoice-batch', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuInvoiceBatch']);
            Route::post('/sikeu/tagihan/{id}/terbitkan-h2h', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuTerbitkanH2h'])->whereNumber('id');
            Route::post('/sikeu/tagihan/{id}/checkout', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuCheckoutGateway'])->whereNumber('id');
            Route::post('/sikeu/checkout-batch', [App\Http\Controllers\API\Mobile\MobileMahasiswaController::class, 'sikeuCheckoutGatewayBatch']);
            Route::get('/sikeu/payment-matches', [App\Http\Controllers\API\Mobile\MobileSikeuPencocokanPembayaranController::class, 'index']);
            Route::post('/sikeu/payment-matches', [App\Http\Controllers\API\Mobile\MobileSikeuPencocokanPembayaranController::class, 'store']);
        });

        Route::middleware('can:sikeu.pembayaran.reconcile')
            ->prefix('sikeu/payment-matches')
            ->group(function () {
                Route::get('/', [App\Http\Controllers\API\Sikeu\PencocokanPembayaranController::class, 'index']);
                Route::get('/student-options/{mahasiswaId}', [App\Http\Controllers\API\Sikeu\PencocokanPembayaranController::class, 'studentOptions'])->whereNumber('mahasiswaId');
                Route::post('/direct', [App\Http\Controllers\API\Sikeu\PencocokanPembayaranController::class, 'directReconcile']);
                Route::post('/batch-approve', [App\Http\Controllers\API\Sikeu\PencocokanPembayaranController::class, 'batchApprove']);
                Route::post('/batch-reject', [App\Http\Controllers\API\Sikeu\PencocokanPembayaranController::class, 'batchReject']);
            });

        // Aplikasi Mobile Dosen & Tendik Terpadu (myInU - Staff)
        Route::prefix('mobile/staff')->group(function () {
            Route::get('/jadwal-mengajar', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'jadwalMengajar']);
            Route::get('/home', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'homeSummary']);
            Route::post('/avatar', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'updateAvatar']);
            Route::get('/agendas', [App\Http\Controllers\API\Simpeg\CampusAnnouncementController::class, 'todayAgendas']);

            // 1. Modul SIAKAD: Input Nilai Mahasiswa (OBE / KHS)
            Route::prefix('nilai')->group(function () {
                Route::get('/kelas', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listKelasNilai']);
                Route::get('/kelas/{kelasId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'detailKelasNilai'])->whereNumber('kelasId');
                Route::post('/kelas/{kelasId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'saveKelasNilai'])->whereNumber('kelasId');
            });

            // 2. Modul SIAKAD: Bimbingan Akademik (DPA) & Persetujuan KRS
            Route::prefix('bimbingan-pa')->group(function () {
                Route::get('/mahasiswa', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMahasiswaBimbingan']);
                Route::get('/krs/{krsId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'detailKrsBimbingan'])->whereNumber('krsId');
                Route::post('/krs/{krsId}/approve', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'approveKrsBimbingan'])->whereNumber('krsId');
                Route::post('/krs/{krsId}/reject', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'rejectKrsBimbingan'])->whereNumber('krsId');
                Route::get('/catatan/{mahasiswaId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listCatatanBimbingan'])->whereNumber('mahasiswaId');
                Route::post('/catatan/{mahasiswaId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeCatatanBimbingan'])->whereNumber('mahasiswaId');
            });

            // 3. Modul SIAKAD: Jurnal Pertemuan (BAP) & Presensi Perkuliahan
            Route::prefix('perkuliahan')->group(function () {
                Route::get('/referensi', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'referensiPerkuliahan']);
                Route::get('/kelas', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listKelasPertemuan']);
                Route::get('/kelas/{kelasId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'detailPertemuanKelas'])->whereNumber('kelasId');
                Route::get('/kelas/{kelasId}/rekap-absensi', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'rekapAbsensiKelas'])->whereNumber('kelasId');
                Route::get('/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'getJurnalPertemuan'])->whereNumber(['kelasId', 'pertemuanId']);
                Route::post('/kelas/{kelasId}/jurnal', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeJurnalPertemuan'])->whereNumber('kelasId');
                Route::match(['put', 'patch', 'post'], '/pertemuan/{pertemuanId}/jurnal', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'updateJurnalPertemuan'])->whereNumber('pertemuanId');
                Route::delete('/pertemuan/{pertemuanId}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'destroyPertemuan'])->whereNumber('pertemuanId');
                Route::post('/kelas/{kelasId}/mulai', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'mulaiSesiPertemuan'])->whereNumber('kelasId');
                Route::post('/pertemuan/{pertemuanId}/rotate-token', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'rotateTokenPertemuan'])->whereNumber('pertemuanId')->middleware('throttle:lms-token-rotate');
                Route::post('/pertemuan/{pertemuanId}/selesai', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'selesaiSesiPertemuan'])->whereNumber('pertemuanId');
                Route::get('/pertemuan/{pertemuanId}/presensi', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'detailPresensiPertemuan'])->whereNumber('pertemuanId');
                Route::post('/pertemuan/{pertemuanId}/presensi', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'savePresensiPertemuan'])->whereNumber('pertemuanId');
                Route::get('/pertemuan/{pertemuanId}/izin', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listIzinPertemuan'])->whereNumber('pertemuanId');
                Route::patch('/izin/{izinId}/proses', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'prosesIzinPertemuan'])->whereNumber('izinId');
            });

            // 4. Modul SIPPM: Proposal Hibah & Luaran Penelitian
            Route::prefix('sippm')->group(function () {
                Route::get('/proposal', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listSippmProposal']);
                Route::post('/proposal', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeSippmProposal']);
                Route::get('/luaran', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listSippmLuaran']);
            });

            // 5. Modul SIKEU: Riwayat Payroll & Pengajuan Keuangan
            Route::prefix('sikeu')->group(function () {
                Route::get('/payroll', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listSikeuPayroll']);
                Route::get('/payroll/{id}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'showSikeuPayroll'])->whereNumber('id');
                Route::get('/payroll/{id}/slip', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'downloadSikeuPayrollSlip'])->whereNumber('id');
                Route::get('/pengajuan', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listSikeuPengajuan']);
                Route::post('/pengajuan', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeSikeuPengajuan']);
            });

            // 5a. Modul SIMPEG: Self-service cuti, izin kerja, surat tugas & LPJ, SK, kompetensi
            Route::prefix('simpeg')->group(function () {
                Route::get('/cuti', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMobileCuti']);
                Route::post('/cuti', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeMobileCuti']);
                Route::get('/izin-kerja', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMobileIzinKerja']);
                Route::post('/izin-kerja', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeMobileIzinKerja']);
                Route::get('/surat-tugas', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMobileSuratTugas']);
                Route::post('/surat-tugas', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeMobileSuratTugas']);
                Route::post('/surat-tugas/{id}/lpj', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'uploadMobileLpj'])->whereNumber('id');
                Route::get('/sk-pegawai', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMobileSkPegawai']);
                Route::post('/sk-pegawai', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeMobileSkPegawai']);
                Route::get('/kompetensi', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMobileKompetensi']);
                Route::get('/disposisi', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listMobileDisposisi']);
                Route::get('/disposisi/{id}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'showMobileDisposisi'])->whereNumber('id');
                Route::post('/disposisi/{id}/tindak-lanjut', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'tindakLanjutMobileDisposisi'])->whereNumber('id');
                Route::get('/disposisi/{id}/download', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'downloadMobileDisposisi'])->whereNumber('id');
            });

            // 6. Modul SINAPRA: Lapor Kerusakan & Peminjaman Fasilitas
            Route::prefix('sinapra')->group(function () {
                Route::get('/tiket', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listSinapraTiket']);
                Route::post('/tiket', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeSinapraTiket']);
                Route::get('/peminjaman', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listSinapraPeminjaman']);
            });

            // 7. Modul ARSIP: Dokumen E-File & Persuratan Staf
            Route::prefix('arsip')->group(function () {
                Route::get('/e-file', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listArsipEfile']);
                Route::post('/e-file', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'storeArsipEfile']);
                Route::get('/e-file/{id}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'showArsipEfile'])->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/e-file/{id}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'updateArsipEfile'])->whereNumber('id');
                Route::delete('/e-file/{id}', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'destroyArsipEfile'])->whereNumber('id');
                Route::get('/e-file/{id}/download', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'downloadArsipEfile'])->whereNumber('id');
                Route::get('/surat', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listArsipSurat']);
            });

            // 8. Modul LMS: Bahan Ajar & Pengumuman Kelas Dosen
            Route::prefix('lms')->group(function () {
                Route::get('/bahan-ajar', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listLmsBahanAjar']);
                Route::get('/pengumuman', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'listLmsPengumuman']);
            });

            // 9. Modul SPMB: Referral Mahasiswa Binaan & Bagikan Tautan
            Route::prefix('spmb')->group(function () {
                Route::get('/referral', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'getSpmbReferral']);
                Route::post('/referral', [App\Http\Controllers\API\Mobile\MobileStaffController::class, 'generateSpmbReferral']);
            });

            // 10. Notifikasi & Push Notification Perangkat (Staff & Dosen)
            Route::get('/notifikasi', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'index']);
            Route::get('/notifikasi/unread-count', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'unreadCount']);
            Route::post('/notifikasi/read-all', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'markAllRead']);
            Route::post('/notifikasi/{id}/read', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'markRead'])->whereNumber('id');
            Route::post('/push-token', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'registerPushToken']);
            Route::delete('/push-token', [App\Http\Controllers\API\Mobile\MobileNotifikasiController::class, 'unregisterPushToken']);

            // Inbox notifikasi sistem untuk aplikasi mobile staf/dosen.
            Route::prefix('notifications')->group(function () {
                Route::get('/', [App\Http\Controllers\API\SystemNotificationController::class, 'index']);
                Route::get('/unread-count', [App\Http\Controllers\API\SystemNotificationController::class, 'unreadCount']);
                Route::post('/read-all', [App\Http\Controllers\API\SystemNotificationController::class, 'markAllRead']);
                Route::post('/{id}/read', [App\Http\Controllers\API\SystemNotificationController::class, 'markRead'])->whereNumber('id');
            });
        });
    });

    // 4. Akses Integrasi Sistem Eksternal (API Key)
    Route::middleware('api.key')->prefix('integration')->group(function () {
        Route::get('/attendances', [App\Http\Controllers\API\AttendanceIntegrationController::class, 'index']);
        Route::get('/attendances/recap', [App\Http\Controllers\API\AttendanceIntegrationController::class, 'recap']);
        Route::get('/attendances/{id}', [App\Http\Controllers\API\AttendanceIntegrationController::class, 'show'])->whereNumber('id');
    });
});
