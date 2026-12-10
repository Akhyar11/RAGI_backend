<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Resources\Sippm\PublicPublikasiResource;
use App\Services\Sippm\PublicSdgPublikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicSdgPublikasiController extends Controller
{
    public function __construct(private readonly PublicSdgPublikasiService $service) {}

    public function summary(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Data retrieved successfully',
            'data' => $this->service->summary(),
        ]);
    }

    public function publikasi(Request $request, int $goal): JsonResponse
    {
        if ($goal < PublicSdgPublikasiService::MIN_GOAL || $goal > PublicSdgPublikasiService::MAX_GOAL) {
            return response()->json([
                'status' => 'error',
                'message' => 'SDG tidak ditemukan.',
            ], 404);
        }

        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'jenis_publikasi' => 'nullable|string|max:60',
            'tahun' => 'nullable|digits:4',
            'sort_by' => 'nullable|in:created_at,judul_artikel,citation_count',
            'sort_order' => 'nullable|in:asc,desc',
            'per_page' => 'nullable|integer|min:1',
        ]);

        $perPage = min(50, max(1, (int) ($filters['per_page'] ?? 15)));
        $paginator = $this->service->paginate($goal, $filters, $perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data retrieved successfully',
            'data' => PublicPublikasiResource::collection($paginator->getCollection())->resolve(),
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
                'jenis_publikasi' => $filters['jenis_publikasi'] ?? null,
                'tahun' => $filters['tahun'] ?? null,
                'sort_by' => $filters['sort_by'] ?? 'created_at',
                'sort_order' => $filters['sort_order'] ?? 'desc',
            ],
            'facets' => [
                'jenis_publikasi' => $this->service->jenisFacets($goal),
            ],
        ]);
    }
}
