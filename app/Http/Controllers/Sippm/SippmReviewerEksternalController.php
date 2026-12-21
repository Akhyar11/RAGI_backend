<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Sippm\SippmReviewerEksternal;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SippmReviewerEksternalController extends Controller
{
    /**
     * Daftar akun Reviewer Eksternal SIPPM (dikelompokkan Sains / Soshum).
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $perPage = min(100, max(1, $request->integer('per_page', $request->integer('limit', 15))));

        $query = SippmReviewerEksternal::query()
            ->with(['user:id,name,username,email,is_active', 'assigner:id,name'])
            ->withCount('assignedProposals');

        if ($request->filled('kelompok_ilmu') && in_array($request->kelompok_ilmu, ['sains', 'soshum'], true)) {
            $query->where('kelompok_ilmu', $request->kelompok_ilmu);
        }

        if ($request->has('is_active') && $request->is_active !== '' && $request->is_active !== null) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search): void {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('institusi_asal', 'like', "%{$search}%")
                    ->orWhere('nidn_nuptk', 'like', "%{$search}%")
                    ->orWhere('bidang_keahlian', 'like', "%{$search}%");
            });
        }

        $allowedSort = ['nama_lengkap', 'institusi_asal', 'kelompok_ilmu', 'is_active', 'created_at', 'id'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'nama_lengkap';
        $rawDir = $request->sort_order ?? $request->sort_dir ?? 'asc';
        $sortOrder = $rawDir === 'desc' ? 'desc' : 'asc';

        $paginator = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar Reviewer Eksternal SIPPM berhasil dimuat.',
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
                'kelompok_ilmu' => $request->kelompok_ilmu,
                'is_active' => $request->is_active,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    /**
     * Daftar ringkas Reviewer Eksternal aktif untuk dropdown plotting proposal Tahap 3.
     */
    public function options(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.proposal.finalize', 'sippm.reviewer.read']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $query = SippmReviewerEksternal::query()
            ->where('is_active', true)
            ->orderBy('nama_lengkap');

        if ($request->filled('kelompok_ilmu') && in_array($request->kelompok_ilmu, ['sains', 'soshum'], true)) {
            $query->where('kelompok_ilmu', $request->kelompok_ilmu);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search): void {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('institusi_asal', 'like', "%{$search}%")
                    ->orWhere('bidang_keahlian', 'like', "%{$search}%");
            });
        }

        $items = $query->limit(50)->get([
            'id',
            'user_id',
            'nama_lengkap',
            'institusi_asal',
            'kelompok_ilmu',
            'bidang_keahlian',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $items,
        ]);
    }

    /**
     * Daftarkan akun Reviewer Eksternal baru (bukan pegawai/dosen internal SIMPEG).
     * Otomatis membuat akun login di core_users & menetapkan role terisolasi `reviewer_eksternal_sippm`.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.create', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menambah Reviewer Eksternal.'
        );

        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:core_users,email'],
            'username' => ['nullable', 'string', 'max:80', 'unique:core_users,username'],
            'password' => ['required', 'string', 'min:6', 'max:100'],
            'nidn_nuptk' => ['nullable', 'string', 'max:50'],
            'institusi_asal' => ['required', 'string', 'max:200'],
            'kelompok_ilmu' => ['required', 'in:sains,soshum'],
            'bidang_keahlian' => ['nullable', 'string', 'max:200'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'email.unique' => 'Email sudah terdaftar pada sistem.',
            'username.unique' => 'Username sudah dipakai akun lain.',
            'kelompok_ilmu.in' => 'Kelompok ilmu harus Sains atau Soshum.',
        ]);

        $reviewer = DB::transaction(function () use ($validated, $request): SippmReviewerEksternal {
            $baseUsername = ! empty($validated['username'])
                ? trim((string) $validated['username'])
                : Str::slug(Str::before($validated['email'], '@'), '_');

            $username = $baseUsername ?: 'reviewer_ext';
            $suffix = 1;
            while (User::where('username', $username)->exists()) {
                $username = ($baseUsername ?: 'reviewer_ext') . '_' . $suffix;
                $suffix++;
            }

            $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true;

            $user = User::create([
                'name' => trim((string) $validated['nama_lengkap']),
                'username' => $username,
                'email' => strtolower(trim((string) $validated['email'])),
                'password' => Hash::make((string) $validated['password']),
                'is_active' => $isActive,
                'is_verified' => true,
            ]);

            $role = Role::firstOrCreate(
                ['slug' => 'reviewer_eksternal_sippm'],
                [
                    'name' => 'Reviewer Eksternal SIPPM',
                    'description' => 'Reviewer eksternal dari perguruan tinggi luar (Sains / Soshum) untuk evaluasi isi proposal Tahap 3',
                    'is_active' => true,
                ]
            );

            // Akun reviewer eksternal hanya memiliki role tunggal terisolasi.
            $user->roles()->sync([$role->id]);

            $record = SippmReviewerEksternal::create([
                'user_id' => $user->id,
                'nama_lengkap' => trim((string) $validated['nama_lengkap']),
                'email' => $user->email,
                'nidn_nuptk' => $validated['nidn_nuptk'] ?? null,
                'institusi_asal' => trim((string) $validated['institusi_asal']),
                'kelompok_ilmu' => $validated['kelompok_ilmu'],
                'bidang_keahlian' => $validated['bidang_keahlian'] ?? null,
                'is_active' => $isActive,
                'assigned_by' => $request->user()?->id,
            ]);

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'create',
                    tableName: 'sippm_reviewer_eksternal',
                    recordId: $record->id,
                    oldValues: null,
                    newValues: $record->only(['user_id', 'nama_lengkap', 'email', 'institusi_asal', 'kelompok_ilmu', 'is_active']),
                    request: $request
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log SippmReviewerEksternal: ' . $e->getMessage());
            }

            return $record->fresh(['user:id,name,username,email,is_active', 'assigner:id,name']);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Akun Reviewer Eksternal SIPPM berhasil dibuat dan siap digunakan untuk evaluasi Tahap 3.',
            'data' => $reviewer,
        ], 201);
    }

    /**
     * Perbarui profil, kelompok ilmu (sains/soshum), status aktif, atau reset password Reviewer Eksternal.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.update', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengubah Reviewer Eksternal.'
        );

        $reviewer = SippmReviewerEksternal::with('user')->findOrFail($id);

        $validated = $request->validate([
            'nama_lengkap' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:150',
                Rule::unique('core_users', 'email')->ignore($reviewer->user_id),
            ],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'nidn_nuptk' => ['nullable', 'string', 'max:50'],
            'institusi_asal' => ['sometimes', 'required', 'string', 'max:200'],
            'kelompok_ilmu' => ['sometimes', 'required', 'in:sains,soshum'],
            'bidang_keahlian' => ['nullable', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = DB::transaction(function () use ($reviewer, $validated, $request): SippmReviewerEksternal {
            $oldValues = $reviewer->only(['nama_lengkap', 'email', 'institusi_asal', 'kelompok_ilmu', 'bidang_keahlian', 'is_active']);

            $userUpdates = [];
            if (array_key_exists('nama_lengkap', $validated)) {
                $userUpdates['name'] = trim((string) $validated['nama_lengkap']);
            }
            if (array_key_exists('email', $validated)) {
                $userUpdates['email'] = strtolower(trim((string) $validated['email']));
            }
            if (array_key_exists('is_active', $validated)) {
                $userUpdates['is_active'] = (bool) $validated['is_active'];
            }
            if (! empty($validated['password'])) {
                $userUpdates['password'] = Hash::make((string) $validated['password']);
            }

            if ($reviewer->user && ! empty($userUpdates)) {
                $reviewer->user->update($userUpdates);
            }

            $profileUpdates = [];
            foreach (['nama_lengkap', 'nidn_nuptk', 'institusi_asal', 'kelompok_ilmu', 'bidang_keahlian', 'is_active'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $profileUpdates[$field] = is_string($validated[$field]) ? trim($validated[$field]) : $validated[$field];
                }
            }
            if (array_key_exists('email', $validated)) {
                $profileUpdates['email'] = strtolower(trim((string) $validated['email']));
            }

            if (! empty($profileUpdates)) {
                $reviewer->update($profileUpdates);
            }

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'update',
                    tableName: 'sippm_reviewer_eksternal',
                    recordId: $reviewer->id,
                    oldValues: $oldValues,
                    newValues: $reviewer->getChanges(),
                    request: $request
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log update SippmReviewerEksternal: ' . $e->getMessage());
            }

            return $reviewer->fresh(['user:id,name,username,email,is_active', 'assigner:id,name']);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Data Reviewer Eksternal SIPPM berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Hapus Reviewer Eksternal dan nonaktifkan/cabut role SSO akun eksternalnya.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.delete', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menghapus Reviewer Eksternal.'
        );

        $reviewer = SippmReviewerEksternal::with('user')->findOrFail($id);

        DB::transaction(function () use ($reviewer, $request): void {
            $oldValues = $reviewer->toArray();
            $user = $reviewer->user;

            $reviewer->delete();

            if ($user) {
                $extRole = Role::where('slug', 'reviewer_eksternal_sippm')->first();
                if ($extRole) {
                    $user->roles()->detach([$extRole->id]);
                }
                if ($user->roles()->count() === 0) {
                    $user->update(['is_active' => false]);
                }
            }

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'delete',
                    tableName: 'sippm_reviewer_eksternal',
                    recordId: $oldValues['id'],
                    oldValues: $oldValues,
                    newValues: null,
                    request: $request
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log delete SippmReviewerEksternal: ' . $e->getMessage());
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Reviewer Eksternal berhasil dihapus dan akses loginnya dinonaktifkan.',
            'data' => null,
        ]);
    }
}
