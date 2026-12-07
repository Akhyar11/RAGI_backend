<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreSippmAdminProdiRequest;
use App\Http\Requests\Sippm\UpdateSippmAdminProdiRequest;
use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Sippm\SippmAdminProdi;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\IAM\RestrictedRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SippmAdminProdiController extends Controller
{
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

        $excludedRoleIds = app(RestrictedRoleService::class)->getExcludedRoleIdsForAssignment();
        $query = User::query()
            ->where('core_users.is_active', true)
            ->when($excludedRoleIds !== [], function ($q) use ($excludedRoleIds): void {
                $q->whereDoesntHave('roles', function ($rq) use ($excludedRoleIds): void {
                    $rq->whereIn('core_roles.id', $excludedRoleIds);
                });
            });

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($sq) use ($search): void {
                $sq->where('core_users.name', 'like', "%{$search}%")
                    ->orWhere('core_users.username', 'like', "%{$search}%")
                    ->orWhere('core_users.email', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($pq) use ($search): void {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = min(100, max(1, $request->integer('per_page', $request->integer('limit', 30))));
        $paginator = $query->with('pegawai:id,user_id,nama_lengkap,nip,nidn')
            ->orderBy('core_users.name', 'asc')
            ->paginate($perPage);

        $dosenByUser = Dosen::query()
            ->with('programStudi:id,nama,kode_prodi')
            ->whereIn('user_id', $paginator->getCollection()->pluck('id'))
            ->where('is_active', true)
            ->get()
            ->keyBy('user_id');

        $options = $paginator->getCollection()->map(function (User $person) use ($dosenByUser): array {
            $dosen = $dosenByUser->get($person->id);
            $pegawai = $person->pegawai;
            $identifier = $dosen?->nidn ?: $dosen?->nip ?: $pegawai?->nidn ?: $pegawai?->nip ?: $person->username;

            return [
                'id' => $person->id,
                'name' => $pegawai?->nama_lengkap ?: $person->name ?: $person->username,
                'username' => $person->username,
                'email' => $person->email,
                'identifier' => $identifier,
                'homebase' => $dosen?->programStudi?->nama,
            ];
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar akun kandidat Admin SIPPM Prodi berhasil dimuat.',
            'data' => $options,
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

        // Pastikan user target memiliki role admin_sippm_prodi agar menu & izin Evaluasi Reviewer otomatis aktif.
        $targetUser = User::find($validated['user_id']);
        $role = Role::where('slug', 'admin_sippm_prodi')->first();
        if ($targetUser && $role) {
            $targetUser->roles()->syncWithoutDetaching([$role->id]);
        }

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
        $validated = $request->validated();

        $mapping->update([
            'user_id' => $validated['user_id'] ?? $mapping->user_id,
            'program_studi_id' => $validated['program_studi_id'] ?? $mapping->program_studi_id,
            'jabatan' => array_key_exists('jabatan', $validated) ? ($validated['jabatan'] ?: 'Admin SIPPM Prodi') : $mapping->jabatan,
            'is_active' => $validated['is_active'] ?? $mapping->is_active,
            'assigned_by' => $request->user()?->id,
        ]);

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
        $mapping->delete();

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
