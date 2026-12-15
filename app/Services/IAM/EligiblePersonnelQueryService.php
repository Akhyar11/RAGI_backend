<?php

namespace App\Services\IAM;

use App\Models\Siakad\Dosen;
use App\Models\User;

class EligiblePersonnelQueryService
{
    public function __construct(private RestrictedRoleService $restrictedRoles)
    {
    }

    /**
     * Ambil daftar akun user personel aktif yang layak ditugaskan pada modul (Admin Prodi, Reviewer, Laboran),
     * mengecualikan role terbatas/superadmin serta menyertakan identitas pegawai & homebase dosen.
     *
     * @return array{data: \Illuminate\Support\Collection<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function paginate(?string $search = null, int $perPage = 30): array
    {
        $excludedRoleIds = $this->restrictedRoles->getExcludedRoleIdsForAssignment();

        $query = User::query()
            ->where('core_users.is_active', true)
            ->when($excludedRoleIds !== [], function ($q) use ($excludedRoleIds): void {
                $q->whereDoesntHave('roles', function ($rq) use ($excludedRoleIds): void {
                    $rq->whereIn('core_roles.id', $excludedRoleIds);
                });
            });

        if ($search !== null && trim($search) !== '') {
            $term = trim($search);
            $query->where(function ($sq) use ($term): void {
                $sq->where('core_users.name', 'like', "%{$term}%")
                    ->orWhere('core_users.username', 'like', "%{$term}%")
                    ->orWhere('core_users.email', 'like', "%{$term}%")
                    ->orWhereHas('pegawai', function ($pq) use ($term): void {
                        $pq->where('nama_lengkap', 'like', "%{$term}%")
                            ->orWhere('nip', 'like', "%{$term}%")
                            ->orWhere('nidn', 'like', "%{$term}%");
                    });
            });
        }

        $safePerPage = min(100, max(1, $perPage));
        $paginator = $query->with('pegawai:id,user_id,nama_lengkap,nip,nidn')
            ->orderBy('core_users.name', 'asc')
            ->paginate($safePerPage);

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

        return [
            'data' => $options,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }
}
