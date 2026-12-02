<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simpeg\StoreJabatanFungsionalRequest;
use App\Http\Requests\Simpeg\UpdateJabatanFungsionalRequest;
use App\Models\Simpeg\JabatanFungsionalAkademik;
use App\Services\AuditLogService;
use App\Services\Simpeg\JabatanFungsionalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class JabatanFungsionalController extends Controller
{
    public function __construct(
        private JabatanFungsionalService $jabatanFungsionalService
    ) {}

    public function index(Request $request)
    {
        $query = JabatanFungsionalAkademik::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('golongan', 'like', "%{$search}%");
            });
        }

        if ($request->filled('golongan')) {
            $query->where('golongan', $request->golongan);
        }

        $allowedSort = ['urutan', 'nama', 'golongan', 'angka_kredit_min', 'angka_kredit_max', 'created_at', 'id'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'urutan';
        $sortDir = ($request->sort_dir === 'desc' || $request->sort_order === 'desc') ? 'desc' : 'asc';
        $query->orderBy($sortBy, $sortDir)->orderBy('id', 'asc');

        if ($request->has('page') || $request->has('limit') || $request->has('per_page')) {
            $perPage = min(100, $request->integer('per_page', $request->integer('limit', 15)));
            $paginated = $query->paginate($perPage);

            return response()->json([
                'status' => 'success',
                'data' => $paginated->items(),
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                    'last_page' => $paginated->lastPage(),
                    'from' => $paginated->firstItem() ?? 0,
                    'to' => $paginated->lastItem() ?? 0,
                ],
                'filters' => [
                    'search' => (string) $request->input('search', ''),
                    'sort_by' => $sortBy,
                    'sort_order' => $sortDir,
                ],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->get(),
        ]);
    }

    public function store(StoreJabatanFungsionalRequest $request)
    {
        $validated = $request->validated();
        $jafung = $this->jabatanFungsionalService->create($validated);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'create',
                tableName: 'simpeg_jabatan_fungsional_akademik',
                recordId: $jafung->id,
                oldValues: null,
                newValues: $jafung->toArray(),
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log tambah jabatan fungsional: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Jabatan Fungsional berhasil dibuat.',
            'data' => $jafung,
        ], 201);
    }

    public function update(UpdateJabatanFungsionalRequest $request, int $id)
    {
        $jafung = JabatanFungsionalAkademik::findOrFail($id);
        $oldValues = $jafung->getOriginal();
        $validated = $request->validated();
        $updated = $this->jabatanFungsionalService->update($jafung, $validated);
        $newValues = array_intersect_key($updated->toArray(), $validated);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'update',
                tableName: 'simpeg_jabatan_fungsional_akademik',
                recordId: $updated->id,
                oldValues: $oldValues,
                newValues: $newValues,
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log update jabatan fungsional: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Jabatan Fungsional berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('simpeg.jabatan.delete') && ! $user->hasPermission('simpeg.jabatan.manage'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk menghapus Jabatan Akademik Dosen.',
            ], 403);
        }

        $jafung = JabatanFungsionalAkademik::findOrFail($id);
        $nama = $jafung->nama;
        $oldValues = $jafung->getOriginal();
        $this->jabatanFungsionalService->delete($jafung);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'delete',
                tableName: 'simpeg_jabatan_fungsional_akademik',
                recordId: $id,
                oldValues: $oldValues,
                newValues: null,
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log hapus jabatan fungsional: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => "Jabatan Fungsional '{$nama}' berhasil dihapus.",
            'data' => null,
        ]);
    }

    /**
     * GET /api/v1/simpeg/jabatan-fungsional/master/golongan
     * Return distinct golongan values from master table with standard envelope.
     */
    public function getGolongan(Request $request)
    {
        $perPage = min(100, $request->integer('per_page', 15));
        $query = \App\Models\Simpeg\MasterGolonganPangkat::where('is_active', true);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        $allowed = ['kode', 'nama', 'urutan', 'created_at'];
        $sortBy = in_array($request->sort_by, $allowed, true) ? $request->sort_by : 'urutan';
        $sortOrder = $request->sort_order === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortBy, $sortOrder)->orderBy('id', 'asc');

        $paginated = $query->paginate($perPage);

        $items = collect($paginated->items())->map(fn ($item) => [
            'id' => $item->id,
            'value' => $item->kode,
            'label' => $item->nama,
            'pangkat' => $item->pangkat,
            'ruang' => $item->ruang,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar master golongan jabatan fungsional berhasil dimuat.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem() ?? 0,
                'to' => $paginated->lastItem() ?? 0,
            ],
            'filters' => [
                'search' => $request->get('search', ''),
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }
}
