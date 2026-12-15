<?php

namespace App\Http\Controllers\Sinapra;

use App\Http\Controllers\Controller;
use App\Models\LaboranProdi;
use App\Http\Requests\Sinapra\AssignLaboranProdiRequest;
use App\Services\AuditLogService;
use App\Services\IAM\EligiblePersonnelQueryService;
use App\Services\IAM\ModuleRoleSyncService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class LaboranProdiController extends Controller
{
    public function __construct(
        private EligiblePersonnelQueryService $eligiblePersonnel,
        private ModuleRoleSyncService $roleSync
    ) {
    }

    /**
     * Menampilkan daftar penugasan laboran per Program Studi.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ruangan::class);

        $perPage = min(100, max(1, $request->integer('per_page', $request->integer('limit', 15))));
        $query = LaboranProdi::with([
            'user.pegawai:id,user_id,nama_lengkap,nip,nidn',
            'user.roles:id,name,slug',
            'programStudi.fakultas',
        ]);

        if ($request->filled('program_studi_id')) {
            $query->where('program_studi_id', $request->program_studi_id);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                       ->orWhere('username', 'like', "%{$search}%")
                       ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('programStudi', function ($pq) use ($search) {
                    $pq->where('nama', 'like', "%{$search}%")
                       ->orWhere('kode_prodi', 'like', "%{$search}%");
                });
            });
        }

        $allowedSort = ['created_at', 'id', 'user', 'program_studi'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'created_at';
        $rawDir = $request->sort_order ?? $request->sort_dir ?? 'desc';
        $sortOrder = $rawDir === 'asc' ? 'asc' : 'desc';

        if ($sortBy === 'user') {
            $query->join('core_users', 'sinapra_laboran_prodi.user_id', '=', 'core_users.id')
                ->orderBy('core_users.name', $sortOrder)
                ->select('sinapra_laboran_prodi.*');
        } elseif ($sortBy === 'program_studi') {
            $query->join('siakad_program_studi', 'sinapra_laboran_prodi.program_studi_id', '=', 'siakad_program_studi.id')
                ->orderBy('siakad_program_studi.nama', $sortOrder)
                ->select('sinapra_laboran_prodi.*');
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar penugasan laboran program studi berhasil diambil',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ],
            'filters' => [
                'search' => $request->search,
                'program_studi_id' => $request->program_studi_id,
                'user_id' => $request->user_id,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    /**
     * Daftar akun personel aktif kandidat penugasan Laboran/Admin Prodi SINAPRA.
     */
    public function eligibleUsers(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isSuperAdmin() && ! $user->hasPermission('sinapra.laboran.manage') && ! $user->hasPermission('sinapra.ruangan.read')) {
            abort(403, 'Anda tidak memiliki hak akses.');
        }

        $result = $this->eligiblePersonnel->paginate(
            $request->query('search'),
            $request->integer('per_page', $request->integer('limit', 30))
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar akun kandidat personel SINAPRA berhasil dimuat.',
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Menugaskan laboran ke Program Studi sekaligus menyinkronkan role SSO terkait.
     */
    public function store(AssignLaboranProdiRequest $request): JsonResponse
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->hasPermission('sinapra.laboran.manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menugaskan laboran program studi.');
        }

        $validated = $request->validated();

        $assignment = LaboranProdi::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'program_studi_id' => $validated['program_studi_id'],
            ],
            [
                'is_primary' => $validated['is_primary'] ?? true,
            ]
        );

        // Sinkronkan role SSO prodi (sinapra_prodi_roles) atau fallback admin_laboratorium tanpa menghapus role lain (mis. dosen).
        $this->roleSync->syncSinapraRolesOnProdiAssign(
            (int) $validated['user_id'],
            (int) $validated['program_studi_id']
        );

        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: 'create',
                tableName: 'sinapra_laboran_prodi',
                recordId: $assignment->id,
                newValues: $assignment->toArray(),
                request: $request
            );
        } catch (\Throwable $e) {
            \Log::warning('Gagal mencatat audit log penugasan laboran prodi: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Laboran berhasil ditugaskan ke program studi',
            'data' => $assignment->load([
                'user.pegawai:id,user_id,nama_lengkap,nip,nidn',
                'user.roles:id,name,slug',
                'programStudi.fakultas',
            ]),
        ], 201);
    }

    /**
     * Menghapus penugasan laboran dari Program Studi.
     */
    public function destroy(Request $request, LaboranProdi $laboranProdi): JsonResponse
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->hasPermission('sinapra.laboran.manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus penugasan laboran program studi.');
        }

        $oldValues = $laboranProdi->toArray();
        $targetUserId = (int) $laboranProdi->user_id;
        $removedProdiId = (int) $laboranProdi->program_studi_id;
        $laboranProdi->delete();

        $this->roleSync->cleanupSinapraRolesAfterProdiUnassign($targetUserId, $removedProdiId);

        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: 'delete',
                tableName: 'sinapra_laboran_prodi',
                recordId: $laboranProdi->id,
                oldValues: $oldValues,
                request: $request
            );
        } catch (\Throwable $e) {
            \Log::warning('Gagal mencatat audit log penghapusan laboran prodi: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Penugasan laboran program studi berhasil dihapus',
            'data' => null,
        ]);
    }
}
