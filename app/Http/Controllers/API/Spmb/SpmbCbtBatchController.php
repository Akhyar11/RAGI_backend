<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spmb\Cbt\SaveCbtBatchRequest;
use App\Services\Spmb\SpmbCbtBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SpmbCbtBatchController extends Controller
{
    public function __construct(private SpmbCbtBatchService $batchService) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $paginator = $this->batchService->list($request->only(['search', 'is_active', 'sort_by', 'sort_order', 'per_page']));

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar batch soal CBT berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        return $this->ok('Detail batch soal CBT berhasil diambil.', $this->batchService->detail($id));
    }

    public function store(SaveCbtBatchRequest $request): JsonResponse
    {
        $batch = $this->batchService->save(null, $request->validated(), (int) $request->user()->id);

        return $this->ok('Batch soal CBT berhasil dibuat.', $batch, 201);
    }

    public function update(SaveCbtBatchRequest $request, int $id): JsonResponse
    {
        $batch = $this->batchService->save($id, $request->validated(), (int) $request->user()->id);

        return $this->ok('Batch soal CBT berhasil diperbarui.', $batch);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');
        $this->batchService->delete($id);

        return $this->ok('Batch soal CBT berhasil dihapus.', null);
    }

    public function pilihUntukUjian(Request $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');
        $data = $request->validate([
            'batch_ids' => ['present', 'array'],
            'batch_ids.*' => ['integer', 'exists:spmb_cbt_batch,id,deleted_at,NULL'],
        ]);

        return $this->ok('Batch soal periode ujian berhasil disimpan.', $this->batchService->pilihUntukUjian($id, $data['batch_ids']));
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['status' => 'success', 'message' => $message, 'data' => $data], $status);
    }
}
