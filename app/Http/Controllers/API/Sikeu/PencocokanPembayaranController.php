<?php

namespace App\Http\Controllers\API\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\BatchPencocokanPembayaranRequest;
use App\Http\Requests\Sikeu\BatchRejectPencocokanPembayaranRequest;
use App\Services\Sikeu\PencocokanPembayaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PencocokanPembayaranController extends Controller
{
    public function __construct(private PencocokanPembayaranService $pencocokanService) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'sort_by' => ['nullable', Rule::in(['created_at', 'status', 'diputuskan_pada'])],
            'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $paginator = $this->pencocokanService->adminIndex($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar usulan pencocokan pembayaran berhasil dimuat.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'sort_by' => $filters['sort_by'] ?? 'created_at',
                'sort_order' => $filters['sort_order'] ?? 'desc',
            ],
        ]);
    }

    public function batchApprove(BatchPencocokanPembayaranRequest $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');
        $validated = $request->validated();
        $results = $this->pencocokanService->decideBatch(
            $validated['request_ids'],
            $request->user()->id,
            true,
            $validated['catatan_keputusan'] ?? null,
        );

        return $this->batchResponse($results, 'Proses persetujuan batch selesai.');
    }

    public function batchReject(BatchRejectPencocokanPembayaranRequest $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');
        $validated = $request->validated();
        $results = $this->pencocokanService->decideBatch(
            $validated['request_ids'],
            $request->user()->id,
            false,
            $validated['catatan_keputusan'],
        );

        return $this->batchResponse($results, 'Proses penolakan batch selesai.');
    }

    private function batchResponse(array $results, string $message): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => [
                'results' => $results,
                'succeeded' => collect($results)->where('status', 'success')->count(),
                'failed' => collect($results)->where('status', 'error')->count(),
            ],
        ]);
    }
}
