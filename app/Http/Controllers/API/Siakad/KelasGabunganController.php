<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Siakad\StoreKelasGabunganRequest;
use App\Http\Requests\Siakad\UpdateKelasGabunganRequest;
use App\Services\Siakad\KelasGabunganService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class KelasGabunganController extends Controller
{
    public function __construct(
        protected KelasGabunganService $kelasGabunganService
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('siakad.kelas.read');

        $filters = [
            'search' => $request->input('search'),
            'tahun_akademik_id' => $request->input('tahun_akademik_id'),
            'program_studi_id' => $request->input('program_studi_id'),
            'sort_by' => $request->input('sort_by', 'created_at'),
            'sort_order' => $request->input('sort_order') === 'asc' ? 'asc' : 'desc',
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ];

        $paginator = $this->kelasGabunganService->paginate($filters, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar grup kelas gabungan berhasil diambil.',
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
                'search' => $filters['search'],
                'tahun_akademik_id' => $filters['tahun_akademik_id'],
                'program_studi_id' => $filters['program_studi_id'],
                'sort_by' => $filters['sort_by'],
                'sort_order' => $filters['sort_order'],
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        Gate::authorize('siakad.kelas.read');

        $group = $this->kelasGabunganService->findOrFail($id, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Detail grup kelas gabungan berhasil diambil.',
            'data' => $group,
        ]);
    }

    public function store(StoreKelasGabunganRequest $request): JsonResponse
    {
        Gate::authorize('siakad.kelas.manage');

        $group = $this->kelasGabunganService->create($request->validated(), $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Grup kelas gabungan berhasil dibuat.',
            'data' => $group,
        ], 201);
    }

    public function update(UpdateKelasGabunganRequest $request, int $id): JsonResponse
    {
        Gate::authorize('siakad.kelas.manage');

        $group = $this->kelasGabunganService->update($id, $request->validated(), $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Grup kelas gabungan berhasil diperbarui.',
            'data' => $group,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Gate::authorize('siakad.kelas.manage');

        $this->kelasGabunganService->delete($id, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Grup kelas gabungan berhasil dihapus.',
            'data' => null,
        ]);
    }
}
