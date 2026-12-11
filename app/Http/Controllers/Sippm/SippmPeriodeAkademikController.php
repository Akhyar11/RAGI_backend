<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreSippmPeriodeAkademikRequest;
use App\Http\Requests\Sippm\UpdateSippmPeriodeAkademikRequest;
use App\Models\Sippm\SippmPeriodeAkademik;
use App\Services\Sippm\SippmPeriodeAkademikService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SippmPeriodeAkademikController extends Controller
{
    public function __construct(
        protected SippmPeriodeAkademikService $service
    ) {}

    /**
     * Daftar Master Periode Akademik Khusus IKU 5 SIPPM.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.iku5.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat periode akademik SIPPM.'
        );

        $perPage = min(100, max(1, $request->integer('per_page', $request->integer('limit', 15))));
        $filters = $request->only([
            'search',
            'tahun_akademik',
            'semester',
            'is_active',
            'sort_by',
            'sort_order',
        ]);

        if (! isset($filters['sort_order']) && $request->filled('sort_dir')) {
            $filters['sort_order'] = $request->input('sort_dir');
        }

        $paginator = $this->service->list($filters, $perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar periode akademik SIPPM berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'available_years' => $this->service->getAcademicYearOptions(),
            'filters' => $filters,
        ]);
    }

    /**
     * Menambahkan periode akademik khusus baru untuk penarikan luaran IKU 5.
     */
    public function store(StoreSippmPeriodeAkademikRequest $request): JsonResponse
    {
        $item = $this->service->create($request->validated(), $request->user()?->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Periode akademik khusus IKU 5 berhasil ditambahkan.',
            'data' => $item,
        ], 201);
    }

    /**
     * Memperbarui periode akademik khusus IKU 5.
     */
    public function update(UpdateSippmPeriodeAkademikRequest $request, int $id): JsonResponse
    {
        $item = SippmPeriodeAkademik::findOrFail($id);
        $updated = $this->service->update($item, $request->validated(), $request->user()?->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Periode akademik khusus IKU 5 berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Menghapus periode akademik khusus IKU 5.
     */
    public function destroy(int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.delete', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menghapus periode akademik SIPPM.'
        );

        $item = SippmPeriodeAkademik::findOrFail($id);
        $this->service->delete($item);

        return response()->json([
            'status' => 'success',
            'message' => 'Periode akademik khusus IKU 5 berhasil dihapus.',
            'data' => null,
        ]);
    }
}
