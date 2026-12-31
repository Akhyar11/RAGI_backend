<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Protected SPMB module routes (auth:api + CheckMenuAccess + prefix api/spmb)
            Route::middleware(['auth:api', \App\Http\Middleware\EnsurePassportTokenIsFresh::class, \Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\CheckMenuAccess::class])->prefix('api/spmb')->group(base_path('routes/spmb_core.php'));
            // Protected SIAKAD module routes
            Route::middleware(['auth:api', \App\Http\Middleware\EnsurePassportTokenIsFresh::class, \Illuminate\Routing\Middleware\SubstituteBindings::class])->prefix('api/v1/siakad')->group(base_path('routes/siakad.php'));
            // Public LMS routes (tanpa auth:api) — pengaturan non-sensitif untuk UI.
            Route::middleware([\Illuminate\Routing\Middleware\SubstituteBindings::class])->prefix('api/v1/lms')->group(base_path('routes/lms_public.php'));
            // Standalone LMS module routes (pisah dari SIAKAD agar menu tidak menumpuk)
            Route::middleware(['auth:api', \App\Http\Middleware\EnsurePassportTokenIsFresh::class])->prefix('api/v1/lms')->group(base_path('routes/lms.php'));
        },
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api/v1', 'middleware' => ['api', 'auth:api']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        // F-004: tegakkan expires_at per-baris oauth_access_tokens pada semua
        // rute grup `api` (melewatkan sesi tanpa token / token transien).
        $middleware->appendToGroup('api', \App\Http\Middleware\EnsurePassportTokenIsFresh::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\RefreshStorageSettings::class);

        $middleware->redirectTo(
            guests: fn (Request $request) => $request->is('api/*') ? null : '/login'
        );

        // Dual-Environment (Produksi vs Demo) — switch DB berdasarkan header.
        // Didaftarkan GLOBAL agar berlaku juga untuk rute terproteksi (auth:api),
        // karena guard Passport memvalidasi token sebelum rute middleware dijalankan.
        $middleware->append(
            \App\Http\Middleware\SetDatabaseConnection::class,
        );
        $middleware->append(
            \App\Http\Middleware\LogMobileClientRequests::class,
        );

        $middleware->alias([
            'api.key' => \App\Http\Middleware\ValidateApiKey::class,
            'public.website' => \App\Http\Middleware\VerifyPublicWebsiteKey::class,
            'payment.callback' => \App\Http\Middleware\VerifyPaymentCallbackToken::class,
            'h2h.bank.auth' => \App\Http\Middleware\H2hBankAuthMiddleware::class,
            'turnstile' => \App\Http\Middleware\VerifyTurnstile::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
        ]);
    })
    ->withProviders([
        \App\Providers\RateLimiterServiceProvider::class,
    ])
    ->withExceptions(function (Exceptions $exceptions): void {
        // Simpan exception pada request agar middleware LogMobileClientRequests
        // dapat mencatat class, lokasi, dan ringkasan trace saat terjadi error.
        $exceptions->report(function (\Throwable $e) {
            if (app()->bound('request')) {
                request()->attributes->set('mobile_log_exception', $e);
            }
        });

        // Selalu render JSON untuk semua request ke /api/*
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // 422 — Validasi gagal
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                $firstError = collect($e->errors())->flatten()->first();
                return response()->json([
                    'status'  => 'error',
                    'message' => $firstError ?: ($e->getMessage() ?: 'Data yang diberikan tidak valid.'),
                    'errors'  => $e->errors(),
                ], 422);
            }
        });

        // 404 — Model tidak ditemukan
        $exceptions->render(function (\Illuminate\Database\Eloquent\ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*')) {
                $model = class_basename($e->getModel());
                return response()->json([
                    'status'  => 'error',
                    'message' => "{$model} tidak ditemukan.",
                ], 404);
            }
        });

        // 403 — Tidak memiliki izin
        $exceptions->render(function (\Illuminate\Auth\Access\AuthorizationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Anda tidak memiliki izin untuk melakukan aksi ini.',
                ], 403);
            }
        });

        // 403 — abort() / AccessDeniedHttpException
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $e->getMessage() ?: 'Anda tidak memiliki izin untuk melakukan aksi ini.',
                ], 403);
            }
        });

        // 401 — Belum login / token tidak valid
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Token tidak valid atau sesi telah berakhir.',
                ], 401);
            }
        });

        // 429 — Rate limit terlampaui
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Terlalu banyak percobaan. Silakan coba lagi dalam beberapa saat.',
                    'retry_after' => $e->getHeaders()['Retry-After'] ?? 60,
                ], 429);
            }
        });
        // 413 — File upload / POST size too large
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Ukuran berkas yang diunggah melebihi batas php.ini (upload_max_filesize / post_max_size). Silakan jalankan backend dengan opsi: php -d upload_max_filesize=100M -d post_max_size=100M artisan serve',
                ], 413);
            }
        });

        // 400 — abort() untuk kegagalan prasyarat/konflik status; samakan dengan envelope error lain.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getStatusCode() === 400) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $e->getMessage() ?: 'Permintaan tidak dapat diproses.',
                ], 400);
            }
        });
    })->create();
