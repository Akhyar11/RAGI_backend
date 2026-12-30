<?php

namespace App\Http\Controllers\Sinapra;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sinapra\Concerns\ResolvesSinapraListParams;
use App\Models\PengajuanPengadaan;
use App\Services\Sinapra\PengadaanService;
use App\Http\Requests\Sinapra\PengajuanPengadaanRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PengadaanController extends Controller
{
    use ResolvesSinapraListParams;

    public function __construct(private PengadaanService $service) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PengajuanPengadaan::class);

        $perPage = $this->resolvePerPage($request);
        $query = PengajuanPengadaan::with(['unitKerja', 'pengaju', 'approver', 'pencairanKas'])->withCount('details');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('unit_kerja_id')) {
            $query->where('unit_kerja_id', $request->unit_kerja_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                  ->orWhere('alasan_kebutuhan', 'like', "%{$search}%");
            });
        }

        $allowedSort = ['created_at', 'tanggal_pengajuan', 'judul', 'estimasi_anggaran', 'status'];
        $sortBy = in_array($request->sort_by, $allowedSort) ? $request->sort_by : 'created_at';
        $sortOrder = $this->resolveSortDirection($request);
        $query->orderBy($sortBy, $sortOrder);

        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pengajuan pengadaan berhasil diambil',
            'data' => $data->items(),
            'meta' => $this->formatPaginationMeta($data),
            'filters' => [
                'search' => $request->search,
                'status' => $request->status,
                'unit_kerja_id' => $request->unit_kerja_id,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    public function store(PengajuanPengadaanRequest $request): JsonResponse
    {
        $this->authorize('create', PengajuanPengadaan::class);

        $pengajuan = $this->service->createPengajuan(
            data: $request->validated(),
            diajukanOleh: $request->user()->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan pengadaan berhasil dibuat',
            'data' => $pengajuan->load(['unitKerja', 'pengaju', 'details.kategoriAset']),
        ], 201);
    }

    public function show(PengajuanPengadaan $pengadaan): JsonResponse
    {
        $this->authorize('view', $pengadaan);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail pengajuan pengadaan berhasil diambil',
            'data' => $pengadaan->load(['unitKerja', 'pengaju', 'approver', 'details.kategoriAset', 'pencairanKas']),
        ]);
    }

    public function updateStatus(Request $request, PengajuanPengadaan $pengadaan): JsonResponse
    {
        $this->authorize('update', $pengadaan);

        $validated = $request->validate([
            'status' => 'required|in:draft,diajukan,disetujui,ditolak,proses_pengadaan,selesai',
            'catatan' => 'nullable|string|max:1000',
        ]);

        $updated = $this->service->updateStatusPengadaan(
            pengajuan: $pengadaan,
            approverId: $request->user()->id,
            status: $validated['status'],
            catatan: $validated['catatan'] ?? null
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Status pengajuan pengadaan berhasil diperbarui',
            'data' => $updated->load(['unitKerja', 'pengaju', 'approver', 'details']),
        ]);
    }

    public function destroy(PengajuanPengadaan $pengadaan): JsonResponse
    {
        $this->authorize('delete', $pengadaan);

        $this->service->deletePengajuan($pengadaan);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan pengadaan berhasil dihapus',
            'data' => null,
        ]);
    }
}
