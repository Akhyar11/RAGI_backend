<?php

namespace App\Http\Controllers\Sinapra;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sinapra\Concerns\ResolvesSinapraListParams;
use App\Http\Requests\Sinapra\MasterAsalPengadaanRequest;
use App\Models\Sinapra\MasterAsalPengadaan;
use App\Services\Sinapra\MasterAsalPengadaanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasterAsalPengadaanController extends Controller
{
    use ResolvesSinapraListParams;

    public function __construct(
        protected MasterAsalPengadaanService $service
    ) {}

    private function authorizeAction(Request $request, string $ability): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->isSuperAdmin() || $user->isAdmin() || $user->hasRole('admin_sarpras') || $user->hasRole('admin_laboratorium')) {
            return;
        }

        $allowed = match ($ability) {
            'read' => $user->hasPermission('sinapra.asal_pengadaan.read')
                || $user->hasPermission('sinapra.master.read')
                || $user->hasPermission('sinapra.aset.read')
                || $user->hasPermission('sinapra.aset.create'),
            'create' => $user->hasPermission('sinapra.asal_pengadaan.create')
                || $user->hasPermission('sinapra.master.manage'),
            'update' => $user->hasPermission('sinapra.asal_pengadaan.update')
                || $user->hasPermission('sinapra.master.manage'),
            'delete' => $user->hasPermission('sinapra.asal_pengadaan.delete')
                || $user->hasPermission('sinapra.master.manage'),
            default => false,
        };

        if (! $allowed) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses master asal pengadaan.');
        }
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAction($request, 'read');

        $filters = $request->only(['search', 'is_active', 'sort_by', 'all']);
        $filters['per_page'] = $this->resolvePerPage($request);
        $filters['sort_order'] = $this->resolveSortDirection($request, 'asc');
        $result = $this->service->getList($filters);

        if ($request->boolean('all')) {
            return response()->json([
                'status' => 'success',
                'message' => 'Daftar semua asal pengadaan berhasil diambil',
                'data' => $result,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar master asal pengadaan berhasil diambil',
            'data' => $result->items(),
            'meta' => $this->formatPaginationMeta($result),
            'filters' => $filters,
        ]);
    }

    public function store(MasterAsalPengadaanRequest $request): JsonResponse
    {
        $this->authorizeAction($request, 'create');

        $item = $this->service->create($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Master asal pengadaan berhasil ditambahkan',
            'data' => $item,
        ], 201);
    }

    public function show(Request $request, MasterAsalPengadaan $asalPengadaan): JsonResponse
    {
        $this->authorizeAction($request, 'read');

        return response()->json([
            'status' => 'success',
            'message' => 'Detail master asal pengadaan berhasil diambil',
            'data' => $asalPengadaan->loadCount('aset'),
        ]);
    }

    public function update(MasterAsalPengadaanRequest $request, MasterAsalPengadaan $asalPengadaan): JsonResponse
    {
        $this->authorizeAction($request, 'update');

        $updated = $this->service->update($asalPengadaan, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Master asal pengadaan berhasil diperbarui',
            'data' => $updated,
        ]);
    }

    public function destroy(Request $request, MasterAsalPengadaan $asalPengadaan): JsonResponse
    {
        $this->authorizeAction($request, 'delete');

        $this->service->delete($asalPengadaan);

        return response()->json([
            'status' => 'success',
            'message' => 'Master asal pengadaan berhasil dihapus',
            'data' => null,
        ]);
    }
}
