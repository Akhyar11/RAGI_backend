<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\IAM\EligiblePersonnelQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SippmReviewerController extends Controller
{
    public function __construct(
        private EligiblePersonnelQueryService $eligiblePersonnel
    ) {
    }

    /**
     * Daftar akun yang memiliki role SSO `reviewer_sippm`.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $reviewerRole = Role::where('slug', 'reviewer_sippm')->first();
        if (! $reviewerRole) {
            return response()->json([
                'status' => 'success',
                'message' => 'Daftar Reviewer SIPPM berhasil dimuat.',
                'data' => [],
                'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 0, 'last_page' => 1, 'from' => null, 'to' => null],
            ]);
        }

        $perPage = min(100, max(1, $request->integer('per_page', $request->integer('limit', 15))));

        $query = User::query()
            ->whereHas('roles', fn ($rq) => $rq->where('core_roles.id', $reviewerRole->id))
            ->with([
                'pegawai:id,user_id,nama_lengkap,nip,nidn',
                'dosen.programStudi:id,kode_prodi,nama,jenjang',
                'roles:id,name,slug',
            ]);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search): void {
                $q->where('core_users.name', 'like', "%{$search}%")
                    ->orWhere('core_users.username', 'like', "%{$search}%")
                    ->orWhere('core_users.email', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($pq) use ($search): void {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSort = ['name', 'username', 'created_at', 'id'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'name';
        $rawDir = $request->sort_order ?? $request->sort_dir ?? 'asc';
        $sortOrder = $rawDir === 'desc' ? 'desc' : 'asc';

        $paginator = $query->orderBy("core_users.{$sortBy}", $sortOrder)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar Reviewer SIPPM berhasil dimuat.',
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
                'search' => $request->search,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    /**
     * Daftar akun personel aktif kandidat Reviewer SIPPM.
     */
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
            'message' => 'Daftar akun kandidat Reviewer SIPPM berhasil dimuat.',
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Menambahkan role SSO `reviewer_sippm` ke user (tetap mempertahankan role lain seperti `dosen`).
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.create', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menetapkan Reviewer SIPPM.'
        );

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:core_users,id'],
        ], [
            'user_id.required' => 'Akun personel wajib dipilih.',
            'user_id.exists' => 'Akun user tidak ditemukan.',
        ]);

        $targetUser = User::findOrFail((int) $validated['user_id']);
        $role = Role::firstOrCreate(
            ['slug' => 'reviewer_sippm'],
            [
                'name' => 'Reviewer SIPPM',
                'description' => 'Tim penilai desk evaluation & verifikator kelayakan proposal riset serta luaran',
                'is_active' => true,
            ]
        );

        $targetUser->roles()->syncWithoutDetaching([$role->id]);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'create',
                tableName: 'core_user_roles',
                recordId: $targetUser->id,
                oldValues: null,
                newValues: ['user_id' => $targetUser->id, 'role_slug' => 'reviewer_sippm'],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log SippmReviewer: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Reviewer SIPPM berhasil ditetapkan dan disinkronkan ke SSO.',
            'data' => $targetUser->fresh([
                'pegawai:id,user_id,nama_lengkap,nip,nidn',
                'dosen.programStudi:id,kode_prodi,nama,jenjang',
                'roles:id,name,slug',
            ]),
        ], 201);
    }

    /**
     * Mencabut role SSO `reviewer_sippm` dari user (tetap mempertahankan role lain seperti `dosen`).
     */
    public function destroy(Request $request, int $userId): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.delete', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mencabut Reviewer SIPPM.'
        );

        $targetUser = User::findOrFail($userId);
        $role = Role::where('slug', 'reviewer_sippm')->first();
        if ($role) {
            $targetUser->roles()->detach([$role->id]);
        }

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'delete',
                tableName: 'core_user_roles',
                recordId: $targetUser->id,
                oldValues: ['user_id' => $targetUser->id, 'role_slug' => 'reviewer_sippm'],
                newValues: null,
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log SippmReviewer: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Role Reviewer SIPPM berhasil dicabut dari akun SSO.',
            'data' => null,
        ]);
    }
}
