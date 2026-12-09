<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\MobileDeviceToken;
use App\Services\Siakad\LmsNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Controller notifikasi & registrasi push token perangkat untuk aplikasi mobile
 * (baik aplikasi Mahasiswa maupun Staff/Dosen).
 */
class MobileNotifikasiController extends Controller
{
    public function __construct(
        private readonly LmsNotificationService $notificationService
    ) {}

    private function authorizeMobileAccess(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401, 'Token tidak valid atau sesi telah berakhir.');
        }

        $isStaffRoute = str_contains($request->path(), 'mobile/staff');
        $allowed = $user->isSuperAdmin()
            || $user->isAdmin()
            || ($isStaffRoute
                ? Gate::any(['simpeg.dashboard.read', 'siakad.kelas.read', 'sikeu.dashboard.read', 'lms.forum.read'])
                : Gate::any(['siakad.kelas.read', 'lms.forum.read', 'siakad.dashboard.read']));

        if (!$allowed) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengakses notifikasi mobile.');
        }
    }

    /**
     * GET /api/v1/mobile/{mahasiswa|staff}/notifikasi
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeMobileAccess($request);
        $filters = $request->only(['jenis', 'is_read', 'search', 'sort_by', 'sort_order', 'per_page']);
        $paginator = $this->notificationService->index($request->user(), $filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar notifikasi berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'unread_count' => $this->notificationService->unreadCount($request->user()),
        ]);
    }

    /**
     * GET /api/v1/mobile/{mahasiswa|staff}/notifikasi/unread-count
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $this->authorizeMobileAccess($request);

        return response()->json([
            'status' => 'success',
            'message' => 'Jumlah notifikasi belum dibaca berhasil diambil.',
            'data' => [
                'unread_count' => $this->notificationService->unreadCount($request->user()),
            ],
        ]);
    }

    /**
     * POST /api/v1/mobile/{mahasiswa|staff}/notifikasi/{id}/read
     */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $this->authorizeMobileAccess($request);
        $notifikasi = $this->notificationService->markAsRead($request->user(), $id);

        return response()->json([
            'status' => 'success',
            'message' => 'Notifikasi ditandai sudah dibaca.',
            'data' => $notifikasi,
        ]);
    }

    /**
     * POST /api/v1/mobile/{mahasiswa|staff}/notifikasi/read-all
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $this->authorizeMobileAccess($request);
        $updated = $this->notificationService->markAllAsRead($request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Seluruh notifikasi ditandai sudah dibaca.',
            'data' => [
                'updated_count' => $updated,
            ],
        ]);
    }

    /**
     * POST /api/v1/mobile/{mahasiswa|staff}/push-token
     */
    public function registerPushToken(Request $request): JsonResponse
    {
        $this->authorizeMobileAccess($request);
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', Rule::in(MobileDeviceToken::PLATFORMS)],
            'app_type' => ['nullable', 'string', Rule::in(MobileDeviceToken::APP_TYPES)],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $inferredAppType = str_contains($request->path(), 'mobile/staff')
            ? MobileDeviceToken::APP_STAFF
            : MobileDeviceToken::APP_MAHASISWA;

        $deviceToken = MobileDeviceToken::updateOrCreate(
            [
                'user_id' => (int) $request->user()->id,
                'token' => trim($validated['token']),
            ],
            [
                'platform' => $validated['platform'] ?? MobileDeviceToken::PLATFORM_ANDROID,
                'app_type' => $validated['app_type'] ?? $inferredAppType,
                'device_name' => $validated['device_name'] ?? null,
                'is_active' => true,
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Token push notification perangkat berhasil didaftarkan.',
            'data' => $deviceToken,
        ], 201);
    }

    /**
     * DELETE /api/v1/mobile/{mahasiswa|staff}/push-token
     */
    public function unregisterPushToken(Request $request): JsonResponse
    {
        $this->authorizeMobileAccess($request);
        $validated = $request->validate([
            'token' => ['nullable', 'string', 'max:512'],
        ]);

        $query = MobileDeviceToken::query()->where('user_id', (int) $request->user()->id);
        if (!empty($validated['token'])) {
            $query->where('token', trim($validated['token']));
        }

        $deactivated = $query->update(['is_active' => false]);

        return response()->json([
            'status' => 'success',
            'message' => 'Token push notification perangkat berhasil dinonaktifkan.',
            'data' => [
                'deactivated_count' => $deactivated,
            ],
        ]);
    }
}
