<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Siakad\Lms\TranslateLmsTextRequest;
use App\Services\AuditLogService;
use App\Services\Siakad\LmsTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class LmsTranslationController extends Controller
{
    public function __construct(
        protected LmsTranslationService $translationService
    ) {}

    /**
     * Konfigurasi translasi non-sensitif untuk UI (tanpa API key).
     */
    public function config(): JsonResponse
    {
        Gate::authorize('siakad.kelas.read');

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi translasi LMS berhasil diambil.',
            'data' => $this->translationService->publicConfig(),
        ]);
    }

    /**
     * Terjemahkan teks materi/tugas/forum ke bahasa target dengan cache DB (`lms_translations`).
     */
    public function translate(TranslateLmsTextRequest $request): JsonResponse
    {
        Gate::authorize('siakad.kelas.read');

        $config = $this->translationService->publicConfig();
        if (!$config['enabled']) {
            return response()->json([
                'status' => 'error',
                'message' => 'Fitur translasi multi-bahasa dinonaktifkan oleh administrator.',
            ], 403);
        }

        $validated = $request->validated();
        $text = (string) $validated['text'];
        $targetLang = (string) $validated['target_lang'];
        $sourceLang = $validated['source_lang'] ?? 'auto';
        $mode = $validated['mode'] ?? $config['mode'];
        $context = $validated['context'] ?? 'content';

        $result = $this->translationService->translate(
            text: $text,
            targetLang: $targetLang,
            sourceLang: $sourceLang,
            mode: $mode,
            context: $context,
            requestedBy: (int) $request->user()->id
        );

        if (!$result['success']) {
            // Kembalikan teks asli sebagai fallback aman agar layar LMS tetap berfungsi.
            return response()->json([
                'status' => 'success',
                'message' => 'Menggunakan teks asli karena provider translasi sedang tidak tersedia.',
                'data' => [
                    'translated_text' => $text,
                    'cached' => false,
                    'provider' => null,
                    'fallback' => true,
                    'fallback_reason' => $result['message'] ?? 'Provider translasi tidak tersedia.',
                ],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Teks berhasil diterjemahkan.',
            'data' => [
                'translated_text' => $result['translated_text'],
                'cached' => $result['cached'] ?? false,
                'provider' => $result['provider'] ?? null,
                'fallback' => false,
            ],
        ]);
    }

    /**
     * Uji koneksi provider translasi aktif (khusus pengelola pengaturan LMS).
     */
    public function test(Request $request): JsonResponse
    {
        Gate::authorize('lms.pengaturan.manage');

        $config = $this->translationService->publicConfig();
        if (!$config['enabled']) {
            return response()->json([
                'status' => 'error',
                'message' => 'Fitur translasi sedang nonaktif. Aktifkan terlebih dahulu di pengaturan modul.',
            ], 403);
        }

        $testText = 'Selamat datang di Sistem Pembelajaran Daring Kampus Terintegrasi.';
        $result = $this->translationService->translate(
            text: $testText,
            targetLang: 'en',
            sourceLang: 'id',
            mode: $config['mode'],
            context: 'general',
            requestedBy: (int) $request->user()->id
        );

        if (!$result['success']) {
            return response()->json([
                'status' => 'error',
                'message' => $result['message'] ?? 'Gagal menguji koneksi provider translasi.',
                'data' => [
                    'provider' => $config['provider'],
                ],
            ], 422);
        }

        try {
            AuditLogService::record(
                module: 'LMS',
                action: 'test',
                tableName: 'core_system_settings',
                recordId: null,
                oldValues: null,
                newValues: ['provider' => $result['provider'] ?? $config['provider']],
                request: $request,
                actorId: (int) $request->user()->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log uji koneksi translasi: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Koneksi provider translasi berhasil diuji.',
            'data' => [
                'provider' => $result['provider'] ?? $config['provider'],
                'test_text' => $testText,
                'translated_text' => $result['translated_text'],
                'cached' => $result['cached'] ?? false,
            ],
        ]);
    }
}
