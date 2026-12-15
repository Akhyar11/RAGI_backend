<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreSippmAdminProdiRequest;
use App\Http\Requests\Sippm\UpdateSippmAdminProdiRequest;
use App\Models\Sippm\SippmAdminProdi;
use App\Services\AuditLogService;
use App\Services\IAM\EligiblePersonnelQueryService;
use App\Services\IAM\ModuleRoleSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SippmAdminProdiController extends Controller
{
    public function __construct(
        private EligiblePersonnelQueryService $eligiblePersonnel,
        private ModuleRoleSyncService $roleSync
    ) {
    }
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $perPage = min(100, max(1, $request->integer('per_page', $request->integer('limit', 15))));

        $query = SippmAdminProdi::query()
            ->with([
                'user.pegawai:id,user_id,nama_lengkap,nip,nidn',
                'programStudi.fakultas:id,nama',
                'assigner:id,name,username',
            ]);

        if ($request->filled('program_studi_id')) {
            $query->where('program_studi_id', $request->integer('program_studi_id'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search): void {
                $q->whereHas('user', function ($uq) use ($search): void {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('programStudi', function ($pq) use ($search): void {
                    $pq->where('nama', 'like', "%{$search}%")
                        ->orWhere('kode_prodi', 'like', "%{$search}%");
                })->orWhere('jabatan', 'like', "%{$search}%");
            });
        }

        $allowedSort = ['created_at', 'id', 'jabatan', 'is_active', 'user', 'program_studi'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'created_at';
        $rawDir = $request->sort_order ?? $request->sort_dir ?? 'desc';
        $sortOrder = $rawDir === 'asc' ? 'asc' : 'desc';

        if ($sortBy === 'user') {
            $query->join('core_users', 'sippm_admin_prodi.user_id', '=', 'core_users.id')
                ->orderBy('core_users.name', $sortOrder)
                ->select('sippm_admin_prodi.*');
        } elseif ($sortBy === 'program_studi') {
            $query->join('siakad_program_studi', 'sippm_admin_prodi.program_studi_id', '=', 'siakad_program_studi.id')
                ->orderBy('siakad_program_studi.nama', $sortOrder)
                ->select('sippm_admin_prodi.*');
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar penugasan Admin SIPPM Prodi berhasil dimuat.',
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
                'is_active' => $request->is_active,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    public function eligibleUsers(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $result = $this->eligiblePersonnel->paginate(
            $request->query('search'),
            $request->integer('per_page', $request->integer('limit', 30))
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar akun kandidat Admin SIPPM Prodi berhasil dimuat.',
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }

    public function store(StoreSippmAdminProdiRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $mapping = SippmAdminProdi::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'program_studi_id' => $validated['program_studi_id'],
            ],
            [
                'jabatan' => $validated['jabatan'] ?? 'Admin SIPPM Prodi',
                'is_active' => $validated['is_active'] ?? true,
                'assigned_by' => $actor?->id,
            ]
        );

        // Sinkronkan role SSO admin_sippm_prodi sesuai status aktif penugasan (tanpa menghapus role lain seperti dosen).
        $this->roleSync->syncSippmAdminProdiRole((int) $mapping->user_id);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'create',
                tableName: 'sippm_admin_prodi',
                recordId: $mapping->id,
                oldValues: null,
                newValues: $mapping->toArray(),
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log SippmAdminProdi: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Admin SIPPM Prodi berhasil ditetapkan.',
            'data' => $mapping->load(['user.pegawai:id,user_id,nama_lengkap,nip,nidn', 'programStudi.fakultas:id,nama', 'assigner:id,name,username']),
        ], 201);
    }

    public function update(UpdateSippmAdminProdiRequest $request, int $id): JsonResponse
    {
        $mapping = SippmAdminProdi::findOrFail($id);
        $oldValues = $mapping->getOriginal();
        $oldUserId = (int) $mapping->user_id;
        $validated = $request->validated();

        $mapping->update([
            'user_id' => $validated['user_id'] ?? $mapping->user_id,
            'program_studi_id' => $validated['program_studi_id'] ?? $mapping->program_studi_id,
            'jabatan' => array_key_exists('jabatan', $validated) ? ($validated['jabatan'] ?: 'Admin SIPPM Prodi') : $mapping->jabatan,
            'is_active' => $validated['is_active'] ?? $mapping->is_active,
            'assigned_by' => $request->user()?->id,
        ]);

        if ($oldUserId !== (int) $mapping->user_id) {
            $this->roleSync->syncSippmAdminProdiRole($oldUserId);
        }
        $this->roleSync->syncSippmAdminProdiRole((int) $mapping->user_id);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'update',
                tableName: 'sippm_admin_prodi',
                recordId: $mapping->id,
                oldValues: $oldValues,
                newValues: $mapping->getChanges(),
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log SippmAdminProdi: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Penugasan Admin SIPPM Prodi berhasil diperbarui.',
            'data' => $mapping->fresh(['user.pegawai:id,user_id,nama_lengkap,nip,nidn', 'programStudi.fakultas:id,nama', 'assigner:id,name,username']),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.delete', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menghapus penugasan.'
        );

        $mapping = SippmAdminProdi::findOrFail($id);
        $oldValues = $mapping->getOriginal();
        $targetUserId = (int) $mapping->user_id;
        $mapping->delete();

        $this->roleSync->syncSippmAdminProdiRole($targetUserId);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'delete',
                tableName: 'sippm_admin_prodi',
                recordId: $id,
                oldValues: $oldValues,
                newValues: null,
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log SippmAdminProdi: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Penugasan Admin SIPPM Prodi berhasil dihapus.',
            'data' => null,
        ]);
    }
}
