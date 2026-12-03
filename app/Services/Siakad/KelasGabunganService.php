<?php

namespace App\Services\Siakad;

use App\Models\Siakad\Dosen;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\KelasGabunganGroup;
use App\Models\Siakad\KelasGabunganItem;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class KelasGabunganService
{
    public function __construct(
        protected LmsService $lmsService
    ) {}

    /**
     * Ambil daftar grup kelas gabungan dengan pagination, filter, dan Kaprodi scoping.
     */
    public function paginate(array $filters, ?User $actor = null): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $search = trim((string) ($filters['search'] ?? ''));
        $tahunAkademikId = !empty($filters['tahun_akademik_id']) ? (int) $filters['tahun_akademik_id'] : null;
        $programStudiId = !empty($filters['program_studi_id']) ? (int) $filters['program_studi_id'] : null;

        $allowedSort = ['created_at', 'updated_at', 'kode_grup', 'nama_grup'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'created_at';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $managedProdiIds = $this->resolveNonGlobalProdiIds($actor);

        $query = KelasGabunganGroup::query()
            ->with([
                'tahunAkademik:id,kode,nama,semester,is_active',
                'items.kelas.mataKuliah:id,kode_mk,nama,total_sks',
                'items.kelas.programStudi:id,kode_prodi,nama,jenjang',
                'items.kelas.dosenPengampu.dosen:id,nidn,nama_lengkap',
            ]);

        if ($tahunAkademikId) {
            $query->where('tahun_akademik_id', $tahunAkademikId);
        }

        if ($programStudiId) {
            $query->whereHas('items.kelas', fn ($q) => $q->where('program_studi_id', $programStudiId));
        }

        if ($managedProdiIds !== null) {
            if ($managedProdiIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('items.kelas', fn ($q) => $q->whereIn('program_studi_id', $managedProdiIds));
            }
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('kode_grup', 'like', "%{$search}%")
                    ->orWhere('nama_grup', 'like', "%{$search}%")
                    ->orWhereHas('items.kelas', function ($k) use ($search) {
                        $k->where('kode_kelas', 'like', "%{$search}%")
                            ->orWhere('nama_kelas', 'like', "%{$search}%")
                            ->orWhereHas('mataKuliah', fn ($mk) => $mk->where('nama', 'like', "%{$search}%"));
                    });
            });
        }

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    public function findOrFail(int $groupId, ?User $actor = null): KelasGabunganGroup
    {
        $group = KelasGabunganGroup::with([
            'tahunAkademik:id,kode,nama,semester,is_active',
            'items.kelas.mataKuliah:id,kode_mk,nama,total_sks',
            'items.kelas.programStudi:id,kode_prodi,nama,jenjang',
            'items.kelas.dosenPengampu.dosen:id,nidn,nama_lengkap',
        ])->findOrFail($groupId);

        $managedProdiIds = $this->resolveNonGlobalProdiIds($actor);
        if ($managedProdiIds !== null) {
            $groupProdis = $group->items
                ->map(fn (KelasGabunganItem $it) => (int) ($it->kelas?->program_studi_id ?? 0))
                ->filter()
                ->all();
            if (array_intersect($groupProdis, $managedProdiIds) === []) {
                abort(403, 'Anda tidak memiliki akses ke grup kelas gabungan di luar program studi Anda.');
            }
        }

        return $group;
    }

    /**
     * Buat grup kelas gabungan baru. Minimal 2 kelas dalam 1 periode akademik;
     * kelas yang sudah masuk grup aktif lain ditolak (422).
     */
    public function create(array $data, User $actor): KelasGabunganGroup
    {
        $kelasIds = $this->normalizeKelasIds($data['kelas_ids'] ?? []);
        $tahunAkademikId = (int) $data['tahun_akademik_id'];
        $primaryKelasId = !empty($data['primary_kelas_id']) && in_array((int) $data['primary_kelas_id'], $kelasIds, true)
            ? (int) $data['primary_kelas_id']
            : $kelasIds[0];

        $this->assertValidPayload(
            tahunAkademikId: $tahunAkademikId,
            kodeGrup: (string) $data['kode_grup'],
            kelasIds: $kelasIds,
            actor: $actor,
            excludeGroupId: null
        );

        $group = DB::transaction(function () use ($data, $tahunAkademikId, $kelasIds, $primaryKelasId, $actor): KelasGabunganGroup {
            $group = KelasGabunganGroup::create([
                'tahun_akademik_id' => $tahunAkademikId,
                'kode_grup' => trim((string) $data['kode_grup']),
                'nama_grup' => trim((string) $data['nama_grup']),
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($kelasIds as $kelasId) {
                KelasGabunganItem::create([
                    'group_id' => $group->id,
                    'kelas_id' => $kelasId,
                    'is_primary' => $kelasId === $primaryKelasId,
                ]);
            }

            return $group;
        });

        $group->load(['tahunAkademik', 'items.kelas.mataKuliah', 'items.kelas.programStudi']);

        $this->recordAudit('create', $group->id, null, $group->toArray(), $actor->id);

        return $group;
    }

    /**
     * Perbarui grup kelas gabungan beserta daftar kelas anggotanya.
     */
    public function update(int $groupId, array $data, User $actor): KelasGabunganGroup
    {
        $group = KelasGabunganGroup::with('items')->findOrFail($groupId);
        $oldValues = $group->toArray();

        $kelasIds = array_key_exists('kelas_ids', $data)
            ? $this->normalizeKelasIds($data['kelas_ids'])
            : $group->items->pluck('kelas_id')->map(fn ($id) => (int) $id)->values()->all();

        $tahunAkademikId = (int) ($data['tahun_akademik_id'] ?? $group->tahun_akademik_id);
        $kodeGrup = (string) ($data['kode_grup'] ?? $group->kode_grup);
        $currentPrimary = (int) ($group->items->firstWhere('is_primary', true)?->kelas_id ?? $kelasIds[0]);
        $primaryKelasId = !empty($data['primary_kelas_id']) && in_array((int) $data['primary_kelas_id'], $kelasIds, true)
            ? (int) $data['primary_kelas_id']
            : (in_array($currentPrimary, $kelasIds, true) ? $currentPrimary : $kelasIds[0]);

        $this->assertValidPayload(
            tahunAkademikId: $tahunAkademikId,
            kodeGrup: $kodeGrup,
            kelasIds: $kelasIds,
            actor: $actor,
            excludeGroupId: $group->id
        );

        DB::transaction(function () use ($group, $data, $tahunAkademikId, $kodeGrup, $kelasIds, $primaryKelasId): void {
            $group->update([
                'tahun_akademik_id' => $tahunAkademikId,
                'kode_grup' => trim($kodeGrup),
                'nama_grup' => trim((string) ($data['nama_grup'] ?? $group->nama_grup)),
                'catatan' => array_key_exists('catatan', $data) ? $data['catatan'] : $group->catatan,
            ]);

            KelasGabunganItem::where('group_id', $group->id)->delete();
            foreach ($kelasIds as $kelasId) {
                KelasGabunganItem::create([
                    'group_id' => $group->id,
                    'kelas_id' => $kelasId,
                    'is_primary' => $kelasId === $primaryKelasId,
                ]);
            }
        });

        $group->refresh()->load(['tahunAkademik', 'items.kelas.mataKuliah', 'items.kelas.programStudi']);

        $this->recordAudit('update', $group->id, $oldValues, $group->toArray(), $actor->id);

        return $group;
    }

    /**
     * Hapus grup kelas gabungan (bersihkan item aktif lalu soft-delete grup).
     */
    public function delete(int $groupId, User $actor): void
    {
        $group = $this->findOrFail($groupId, $actor);
        $this->assertCanManageClasses($group->items->pluck('kelas')->filter()->all(), $actor);

        $oldValues = $group->toArray();

        DB::transaction(function () use ($group): void {
            KelasGabunganItem::where('group_id', $group->id)->delete();
            $group->delete();
        });

        $this->recordAudit('delete', $group->id, $oldValues, null, $actor->id);
    }

    /**
     * @param  array<int, mixed>  $rawIds
     * @return array<int, int>
     */
    private function normalizeKelasIds(array $rawIds): array
    {
        $ids = collect($rawIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (count($ids) < 2) {
            throw ValidationException::withMessages([
                'kelas_ids' => ['Pilih minimal 2 kelas berbeda untuk membentuk kelas gabungan.'],
            ]);
        }

        return $ids;
    }

    private function assertValidPayload(
        int $tahunAkademikId,
        string $kodeGrup,
        array $kelasIds,
        User $actor,
        ?int $excludeGroupId
    ): void {
        $duplicateCode = KelasGabunganGroup::query()
            ->where('tahun_akademik_id', $tahunAkademikId)
            ->where('kode_grup', trim($kodeGrup))
            ->when($excludeGroupId, fn ($q) => $q->where('id', '!=', $excludeGroupId))
            ->exists();

        if ($duplicateCode) {
            throw ValidationException::withMessages([
                'kode_grup' => ['Kode grup kelas gabungan sudah digunakan pada periode akademik ini.'],
            ]);
        }

        $kelasRows = Kelas::whereIn('id', $kelasIds)->get();
        if ($kelasRows->count() !== count($kelasIds)) {
            throw ValidationException::withMessages([
                'kelas_ids' => ['Sebagian kelas yang dipilih tidak ditemukan.'],
            ]);
        }

        $mismatchTa = $kelasRows->first(fn (Kelas $k) => (int) $k->tahun_akademik_id !== $tahunAkademikId);
        if ($mismatchTa) {
            throw ValidationException::withMessages([
                'kelas_ids' => ["Kelas {$mismatchTa->kode_kelas} tidak berada pada Tahun Akademik grup yang dipilih."],
            ]);
        }

        $this->assertCanManageClasses($kelasRows->all(), $actor);

        $conflicts = KelasGabunganItem::query()
            ->with(['kelas:id,kode_kelas', 'group:id,kode_grup,nama_grup'])
            ->whereIn('kelas_id', $kelasIds)
            ->whereHas('group')
            ->when($excludeGroupId, fn ($q) => $q->where('group_id', '!=', $excludeGroupId))
            ->get();

        if ($conflicts->isNotEmpty()) {
            $first = $conflicts->first();
            throw ValidationException::withMessages([
                'kelas_ids' => [
                    "Kelas {$first->kelas?->kode_kelas} sudah tergabung di grup {$first->group?->kode_grup} ({$first->group?->nama_grup}).",
                ],
            ]);
        }
    }

    /**
     * Null = akses global (Super Admin / Admin Akademik); Array = prodi yang dikelola Kaprodi/Admin Prodi.
     *
     * @return array<int, int>|null
     */
    private function resolveNonGlobalProdiIds(?User $actor): ?array
    {
        if (!$actor || $actor->isSuperAdmin()) {
            return null;
        }

        $dosen = Dosen::where('user_id', $actor->id)->first();
        if ($this->lmsService->isGlobalLmsManager($actor, $dosen)) {
            return null;
        }

        return $this->lmsService->resolveManagedProdiIds($actor, $dosen);
    }

    /**
     * @param  array<int, Kelas>  $kelasList
     */
    private function assertCanManageClasses(array $kelasList, User $actor): void
    {
        $managedProdiIds = $this->resolveNonGlobalProdiIds($actor);
        if ($managedProdiIds === null) {
            return;
        }

        if ($managedProdiIds === []) {
            abort(403, 'Hanya Admin Akademik atau Kaprodi berwenang yang dapat mengelola Kelas Gabungan.');
        }

        foreach ($kelasList as $kelas) {
            if (!in_array((int) $kelas->program_studi_id, $managedProdiIds, true)) {
                abort(403, "Anda tidak berwenang menggabungkan kelas {$kelas->kode_kelas} di luar program studi Anda.");
            }
        }
    }

    private function recordAudit(string $action, int $recordId, ?array $oldValues, ?array $newValues, int $actorId): void
    {
        try {
            AuditLogService::record(
                module: 'siakad',
                action: $action,
                tableName: 'siakad_kelas_gabungan_groups',
                recordId: $recordId,
                oldValues: $oldValues,
                newValues: $newValues,
                actorId: $actorId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log kelas gabungan: ' . $e->getMessage());
        }
    }
}
