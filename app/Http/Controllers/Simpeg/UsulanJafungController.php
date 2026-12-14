<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simpeg\StoreUsulanJafungRequest;
use App\Http\Requests\Simpeg\UpdateUsulanJafungRequest;
use App\Models\Simpeg\UsulanJafung;
use App\Services\Simpeg\UsulanJafungService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsulanJafungController extends Controller
{
    public function __construct(
        protected UsulanJafungService $usulanJafungService
    ) {}

    /**
     * Tentukan apakah user memiliki hak akses pengelola/admin JAD seluruh pegawai.
     */
    private function canManageAll($user): bool
    {
        return $user->isSuperAdmin()
            || $user->isAdmin()
            || $user->hasRole('superadmin')
            || $user->hasRole('admin')
            || $user->hasRole('admin_simpeg')
            || $user->hasRole('operator_sdm')
            || $user->hasPermission('simpeg.usulan_jafung.verify')
            || $user->hasPermission('simpeg.usulan_jafung.manage')
            || $user->hasPermission('simpeg.usulan_jafung.update')
            || $user->hasPermission('simpeg.pegawai.manage');
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManageAll = $this->canManageAll($user);

        if (!$canManageAll &&
            !$user->hasPermission('simpeg.usulan_jafung.read') &&
            !$user->hasPermission('simpeg.usulan_jafung.request')) {
            throw new AuthorizationException('Akses Ditolak: Peran Anda tidak memiliki hak akses Usulan Jafung.');
        }

        $query = UsulanJafung::with([
            'pegawai.unitKerja',
            'pegawai.dosen.programStudi',
            'jafungAsal',
            'jafungTujuan'
        ]);

        // Filter based on role / user scope
        if (!$canManageAll) {
            $pegId = $user->pegawai?->id;
            if ($pegId) {
                $query->where('pegawai_id', $pegId);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($request->filled('pegawai_id')) {
            $query->where('pegawai_id', $request->pegawai_id);
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_sk', 'like', "%{$search}%")
                    ->orWhere('catatan_reviewer', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($qp) use ($search) {
                        $qp->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%")
                            ->orWhere('nuptk', 'like', "%{$search}%");
                    })
                    ->orWhereHas('jafungTujuan', function ($qj) use ($search) {
                        $qj->where('nama', 'like', "%{$search}%");
                    });
            });
        }

        // Filter status_usulan
        if ($request->filled('status_usulan')) {
            $query->where('status_usulan', $request->status_usulan);
        }

        // Filter jafung_tujuan_id
        if ($request->filled('jafung_tujuan_id')) {
            $query->where('jafung_tujuan_id', $request->jafung_tujuan_id);
        }

        // Sorting
        $allowedSort = ['created_at', 'tanggal_mulai_berlaku', 'tanggal_selesai_berlaku', 'nomor_sk', 'angka_kredit_usulan', 'status_usulan', 'id'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'created_at';
        $sortOrder = $request->sort_order === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $perPage = min(100, max(1, (int) $request->input('per_page', $request->input('limit', 15))));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data jabatan akademik dosen (JAD) berhasil diambil',
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $canManageAll = $this->canManageAll($user);

        $usulan = UsulanJafung::with([
            'pegawai.unitKerja',
            'pegawai.dosen.programStudi',
            'jafungAsal',
            'jafungTujuan'
        ])->findOrFail($id);

        if (!$canManageAll) {
            $pegId = $user->pegawai?->id;
            if (!$pegId || $usulan->pegawai_id !== $pegId) {
                throw new AuthorizationException('Akses Ditolak: Anda hanya berhak melihat data penetapan JAD milik sendiri.');
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail data penetapan JAD berhasil diambil',
            'data' => $usulan,
        ]);
    }

    public function store(StoreUsulanJafungRequest $request): JsonResponse
    {
        $user = $request->user();
        $canManageAll = $this->canManageAll($user);

        $validated = $request->validated();
        if (!$canManageAll) {
            $pegId = $user->pegawai?->id;
            if (!$pegId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun Anda belum terhubung dengan data Pegawai.',
                ], 403);
            }
            $validated['pegawai_id'] = $pegId;
        }

        $usulan = $this->usulanJafungService->create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Data penetapan JAD dan SK berhasil disimpan',
            'data' => $usulan,
        ], 201);
    }

    public function update(UpdateUsulanJafungRequest $request, $id): JsonResponse
    {
        $user = $request->user();
        $canManageAll = $this->canManageAll($user);

        $usulan = UsulanJafung::findOrFail($id);

        if (!$canManageAll) {
            $pegId = $user->pegawai?->id;
            if (!$pegId || $usulan->pegawai_id !== $pegId) {
                throw new AuthorizationException('Akses Ditolak: Anda tidak dapat mengubah data ini.');
            }
        }

        $validated = $request->validated();
        if (!$canManageAll) {
            unset($validated['pegawai_id']);
        }

        $updated = $this->usulanJafungService->update($usulan, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Data penetapan JAD dan SK berhasil diperbarui',
            'data' => $updated,
        ], 200);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $canManageAll = $this->canManageAll($user);

        if (!$user->hasPermission('simpeg.usulan_jafung.delete') && !$canManageAll) {
            throw new AuthorizationException('Anda tidak memiliki izin menghapus data penetapan JAD.');
        }

        $usulan = UsulanJafung::findOrFail($id);

        if (!$canManageAll) {
            $pegId = $user->pegawai?->id;
            if (!$pegId || $usulan->pegawai_id !== $pegId) {
                throw new AuthorizationException('Akses Ditolak: Anda tidak dapat menghapus data ini.');
            }
        }

        $deletedId = (int) $usulan->id;
        $this->usulanJafungService->delete($usulan);

        return response()->json([
            'status' => 'success',
            'message' => 'Data penetapan JAD berhasil dihapus',
            'data' => [
                'id' => $deletedId,
                'deleted_at' => now()->toIso8601String(),
            ],
        ], 200);
    }
}
