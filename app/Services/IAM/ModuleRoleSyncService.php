<?php

namespace App\Services\IAM;

use App\Models\LaboranProdi;
use App\Models\LaboranRuangan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Sippm\SippmAdminProdi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ModuleRoleSyncService
{
    /**
     * Sinkronkan role SSO `admin_sippm_prodi` berdasarkan kepemilikan assignment aktif di `sippm_admin_prodi`.
     * Tidak pernah menghapus role lain milik user (mis. `dosen`).
     */
    public function syncSippmAdminProdiRole(int $userId): void
    {
        $user = User::find($userId);
        $role = Role::where('slug', 'admin_sippm_prodi')->first();
        if (! $user || ! $role) {
            return;
        }

        $hasActive = SippmAdminProdi::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->exists();

        if ($hasActive) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        } else {
            $user->roles()->detach([$role->id]);
        }
    }

    /**
     * Tambahkan role SSO tertentu ke user tanpa menghapus role yang sudah dimiliki.
     *
     * @param  int[]  $roleIds
     */
    public function attachRoleIds(int $userId, array $roleIds): void
    {
        $user = User::find($userId);
        $ids = array_values(array_unique(array_filter(array_map('intval', $roleIds), fn ($id) => $id > 0)));
        if (! $user || $ids === []) {
            return;
        }

        $user->roles()->syncWithoutDetaching($ids);
    }

    /**
     * Tentukan role IDs SINAPRA yang semestinya disinkronkan ke SSO untuk suatu Program Studi
     * (prioritas: plotting di `sinapra_prodi_roles`, fallback: `admin_laboratorium`).
     *
     * @return int[]
     */
    public function resolveSinapraRoleIdsForProdi(?int $programStudiId): array
    {
        $roleIds = [];
        if ($programStudiId && Schema::hasTable('sinapra_prodi_roles')) {
            $roleIds = DB::table('sinapra_prodi_roles')
                ->where('program_studi_id', $programStudiId)
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        if ($roleIds === []) {
            $fallbackId = Role::where('slug', 'admin_laboratorium')->value('id');
            if ($fallbackId) {
                $roleIds = [(int) $fallbackId];
            }
        }

        return array_values(array_unique($roleIds));
    }

    /**
     * Sinkronkan role SSO untuk user yang ditugaskan ke Program Studi di SINAPRA.
     */
    public function syncSinapraRolesOnProdiAssign(int $userId, int $programStudiId): void
    {
        $roleIds = $this->resolveSinapraRoleIdsForProdi($programStudiId);
        $this->attachRoleIds($userId, $roleIds);
    }

    /**
     * Sinkronkan role SSO untuk user yang ditugaskan ke Ruangan di SINAPRA.
     */
    public function syncSinapraRolesOnRuanganAssign(int $userId, Ruangan $ruangan): void
    {
        $roleIds = $this->resolveSinapraRoleIdsForProdi($ruangan->program_studi_id ? (int) $ruangan->program_studi_id : null);
        $this->attachRoleIds($userId, $roleIds);
    }

    /**
     * Cabut role SINAPRA dari user bila user tidak lagi memiliki penugasan aktif di prodi/ruangan
     * yang memetakan role tersebut. Role non-SINAPRA (mis. `dosen`) tetap utuh.
     */
    public function cleanupSinapraRolesAfterProdiUnassign(int $userId, int $removedProdiId): void
    {
        $user = User::find($userId);
        if (! $user) {
            return;
        }

        $candidateRoleIds = $this->resolveSinapraRoleIdsForProdi($removedProdiId);
        if ($candidateRoleIds === []) {
            return;
        }

        $remainingProdiIds = LaboranProdi::where('user_id', $userId)->pluck('program_studi_id')->all();
        $remainingRuanganIds = LaboranRuangan::where('user_id', $userId)->pluck('ruangan_id')->all();

        $stillNeededRoleIds = [];
        foreach ($remainingProdiIds as $prodiId) {
            $stillNeededRoleIds = array_merge($stillNeededRoleIds, $this->resolveSinapraRoleIdsForProdi((int) $prodiId));
        }

        if ($remainingRuanganIds !== []) {
            $ruanganProdiIds = Ruangan::whereIn('id', $remainingRuanganIds)->pluck('program_studi_id')->all();
            foreach ($ruanganProdiIds as $prodiId) {
                $stillNeededRoleIds = array_merge($stillNeededRoleIds, $this->resolveSinapraRoleIdsForProdi($prodiId ? (int) $prodiId : null));
            }
        }

        $stillNeededRoleIds = array_values(array_unique($stillNeededRoleIds));
        $toDetach = array_values(array_diff($candidateRoleIds, $stillNeededRoleIds));

        if ($toDetach !== []) {
            $user->roles()->detach($toDetach);
        }
    }
}
