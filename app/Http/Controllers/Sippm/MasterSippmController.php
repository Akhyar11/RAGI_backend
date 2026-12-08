<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\Sippm\PeriodeHibah;

class MasterSippmController extends Controller
{
    public function indexSkema(Request $request)
    {
        abort_unless(
            Gate::any(['sippm.skema.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat daftar skema.'
        );

        $query = SkemaKegiatan::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        $tipe = $request->input('tipe') ?: $request->input('jenis_kegiatan');
        if ($tipe && $tipe !== 'all') {
            $query->where('tipe', $tipe);
        }

        if ($request->filled('sumber_dana') && $request->input('sumber_dana') !== 'all') {
            $query->where('sumber_dana', $request->input('sumber_dana'));
        }

        if ($request->has('is_active') && $request->input('is_active') !== '' && $request->input('is_active') !== 'all') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $allowedSort = ['created_at', 'nama', 'kode', 'tipe', 'sumber_dana', 'maksimal_anggaran', 'is_active'];
        $requestedSort = $request->input('sort_by') ?? $request->input('orderBy') ?? 'created_at';
        $sortMap = ['nama_skema' => 'nama', 'kode_skema' => 'kode', 'jenis_kegiatan' => 'tipe', 'maksimal_dana' => 'maksimal_anggaran'];
        $mappedSort = $sortMap[$requestedSort] ?? $requestedSort;
        $sortBy = in_array($mappedSort, $allowedSort, true) ? $mappedSort : 'created_at';
        $rawDir = strtolower((string) ($request->input('sort_order') ?? $request->input('orderDir') ?? 'desc'));
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        $perPage = min(100, max(1, (int) ($request->input('per_page') ?? $request->input('limit') ?? 15)));
        $paginator = $query->withCount('proposalKegiatan')->orderBy($sortBy, $sortDir)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar skema kegiatan berhasil diambil.',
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

    public function storeSkema(Request $request)
    {
        Gate::authorize('sippm.skema.create');

        if ($request->has('nama_skema') && !$request->has('nama')) {
            $request->merge(['nama' => $request->input('nama_skema')]);
        }
        if ($request->has('kode_skema') && !$request->has('kode')) {
            $request->merge(['kode' => $request->input('kode_skema')]);
        }
        if ($request->has('jenis_kegiatan') && !$request->has('tipe')) {
            $request->merge(['tipe' => $request->input('jenis_kegiatan')]);
        }
        if ($request->has('maksimal_dana') && !$request->has('maksimal_anggaran')) {
            $request->merge(['maksimal_anggaran' => $request->input('maksimal_dana')]);
        }

        $validated = $request->validate([
            'kode' => 'required|string|max:50|unique:sippm_skema_kegiatan,kode',
            'nama' => 'required|string|max:255',
            'tipe' => 'required|in:penelitian,pengabdian',
            'sumber_dana' => 'required|in:internal,dikti_bima,mitra_industri,mandiri',
            'maksimal_anggaran' => 'nullable|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $skema = SkemaKegiatan::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Skema kegiatan berhasil ditambahkan.',
            'data' => $skema,
        ], 201);
    }

    public function indexPeriode(Request $request)
    {
        abort_unless(
            Gate::any(['sippm.periode.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat daftar periode hibah.'
        );

        $query = PeriodeHibah::query()->withCount('proposalKegiatan');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_gelombang', 'like', "%{$search}%")
                  ->orWhere('tahun_anggaran', 'like', "%{$search}%");
            });
        }

        if ($request->filled('tahun_anggaran')) {
            $tahun = trim((string) $request->input('tahun_anggaran'));
            $query->where('tahun_anggaran', 'like', "%{$tahun}%");
        }

        if ($request->has('is_active') && $request->input('is_active') !== '' && $request->input('is_active') !== 'all') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        } elseif ($request->filled('status') && $request->input('status') !== 'all') {
            $status = strtolower((string) $request->input('status'));
            if (in_array($status, ['active', 'aktif', 'true', '1'], true)) {
                $query->where('is_active', true);
            } elseif (in_array($status, ['closed', 'tutup', 'inactive', 'nonaktif', 'false', '0'], true)) {
                $query->where('is_active', false);
            }
        }

        $allowedSort = ['created_at', 'id', 'tahun_anggaran', 'nama_gelombang', 'tgl_buka_proposal', 'tgl_tutup_proposal', 'tgl_tutup_monev', 'tgl_tutup_laporan', 'is_active'];
        $requestedSort = $request->input('sort_by') ?? $request->input('orderBy') ?? $request->input('order_by') ?? 'tahun_anggaran';
        $sortMap = [
            'nama_periode' => 'nama_gelombang',
            'tgl_buka' => 'tgl_buka_proposal',
            'tgl_tutup' => 'tgl_tutup_proposal',
        ];
        $mappedSort = $sortMap[$requestedSort] ?? $requestedSort;
        $sortBy = in_array($mappedSort, $allowedSort, true) ? $mappedSort : 'tahun_anggaran';
        $rawDir = strtolower((string) ($request->input('sort_order') ?? $request->input('sort_dir') ?? $request->input('orderDir') ?? 'desc'));
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        $perPage = min(100, max(1, (int) ($request->input('per_page') ?? $request->input('limit') ?? 15)));
        $paginator = $query->orderBy($sortBy, $sortDir)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar periode hibah berhasil diambil.',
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

    public function storePeriode(Request $request)
    {
        Gate::authorize('sippm.periode.create');
        if ($request->has('nama_periode') && !$request->has('nama_gelombang')) {
            $request->merge(['nama_gelombang' => $request->input('nama_periode')]);
        }
        if ($request->has('tgl_buka') && !$request->has('tgl_buka_proposal')) {
            $request->merge(['tgl_buka_proposal' => $request->input('tgl_buka')]);
        }
        if ($request->has('tgl_tutup') && !$request->has('tgl_tutup_proposal')) {
            $request->merge(['tgl_tutup_proposal' => $request->input('tgl_tutup')]);
        }

        $validated = $request->validate([
            'tahun_anggaran' => 'required|string|max:20',
            'nama_gelombang' => 'required|string|max:100',
            'tgl_buka_proposal' => 'required|date',
            'tgl_tutup_proposal' => 'required|date|after_or_equal:tgl_buka_proposal',
            'tgl_tutup_monev' => 'nullable|date',
            'tgl_tutup_laporan' => 'nullable|date',
            'is_active' => 'boolean',
        ]);

        $periode = PeriodeHibah::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Gelombang periode hibah berhasil dibuat.',
            'data' => $periode,
        ], 201);
    }

    public function updateSkema(Request $request, $id)
    {
        Gate::authorize('sippm.skema.update');

        $skema = SkemaKegiatan::findOrFail($id);

        if ($request->has('nama_skema') && !$request->has('nama')) {
            $request->merge(['nama' => $request->input('nama_skema')]);
        }
        if ($request->has('kode_skema') && !$request->has('kode')) {
            $request->merge(['kode' => $request->input('kode_skema')]);
        }
        if ($request->has('jenis_kegiatan') && !$request->has('tipe')) {
            $request->merge(['tipe' => $request->input('jenis_kegiatan')]);
        }
        if ($request->has('maksimal_dana') && !$request->has('maksimal_anggaran')) {
            $request->merge(['maksimal_anggaran' => $request->input('maksimal_dana')]);
        }

        $validated = $request->validate([
            'kode' => 'sometimes|required|string|max:50|unique:sippm_skema_kegiatan,kode,' . $id,
            'nama' => 'sometimes|required|string|max:255',
            'tipe' => 'sometimes|required|in:penelitian,pengabdian',
            'sumber_dana' => 'sometimes|required|in:internal,dikti_bima,mitra_industri,mandiri',
            'maksimal_anggaran' => 'nullable|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $skema->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Skema kegiatan berhasil diperbarui.',
            'data' => $skema,
        ]);
    }

    public function destroySkema($id)
    {
        Gate::authorize('sippm.skema.delete');

        $skema = SkemaKegiatan::findOrFail($id);
        $skema->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Skema kegiatan berhasil dihapus.',
        ]);
    }

    public function updatePeriode(Request $request, $id)
    {
        Gate::authorize('sippm.periode.update');

        $periode = PeriodeHibah::findOrFail($id);

        if ($request->has('nama_periode') && !$request->has('nama_gelombang')) {
            $request->merge(['nama_gelombang' => $request->input('nama_periode')]);
        }
        if ($request->has('tgl_buka') && !$request->has('tgl_buka_proposal')) {
            $request->merge(['tgl_buka_proposal' => $request->input('tgl_buka')]);
        }
        if ($request->has('tgl_tutup') && !$request->has('tgl_tutup_proposal')) {
            $request->merge(['tgl_tutup_proposal' => $request->input('tgl_tutup')]);
        }

        $validated = $request->validate([
            'tahun_anggaran' => 'sometimes|required|string|max:20',
            'nama_gelombang' => 'sometimes|required|string|max:100',
            'tgl_buka_proposal' => 'sometimes|required|date',
            'tgl_tutup_proposal' => 'sometimes|required|date|after_or_equal:tgl_buka_proposal',
            'tgl_tutup_monev' => 'nullable|date',
            'tgl_tutup_laporan' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ]);

        $periode->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Periode hibah berhasil diperbarui.',
            'data' => $periode,
        ]);
    }

    public function destroyPeriode($id)
    {
        Gate::authorize('sippm.periode.delete');

        $periode = PeriodeHibah::findOrFail($id);
        $periode->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Periode hibah berhasil dihapus.',
        ]);
    }

    public function getUpmMetrics(Request $request, \App\Services\Sippm\SippmIntegrationService $integrationService)
    {
        Gate::authorize('sippm.dashboard.read');

        $tahun = $request->get('tahun', date('Y'));
        $metrics = $integrationService->getUpmIkuMetrics((int) $tahun);

        return response()->json([
            'status' => 'success',
            'data' => $metrics,
        ]);
    }

    public function getDashboardAnalytics(Request $request, \App\Services\Sippm\SippmDashboardService $dashboardService)
    {
        Gate::authorize('sippm.dashboard.read');

        $analytics = $dashboardService->getAnalytics(
            $request->user(),
            $request->query('tahun')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Data analitik dashboard SIPPM berhasil diambil.',
            'data' => $analytics,
        ]);
    }

    public function processDisbursementCallback(Request $request, $pencairanId, \App\Services\Sippm\SippmIntegrationService $integrationService)
    {
        abort_unless(
            Gate::any(['sippm.pencairan.verify', 'sippm.kontrak.update']),
            403,
            'Anda tidak memiliki hak akses untuk memproses callback pencairan dana.'
        );

        $pencairan = \App\Models\Sippm\PencairanDanaHibah::findOrFail($pencairanId);
        $result = $integrationService->processSikeuDisbursement($pencairan);

        return response()->json([
            'status' => 'success',
            'message' => 'Callback pencairan dana dari SIKEU berhasil diproses.',
            'data' => $result,
        ]);
    }
}
