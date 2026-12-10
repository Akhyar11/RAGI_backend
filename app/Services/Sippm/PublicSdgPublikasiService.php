<?php

namespace App\Services\Sippm;

use App\Models\Sippm\PublikasiIlmiah;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query publikasi ilmiah bertag SDG untuk konsumsi publik (read-only, metadata saja).
 */
class PublicSdgPublikasiService
{
    public const MIN_GOAL = 1;

    public const MAX_GOAL = 17;

    private const ALLOWED_SORTS = ['created_at', 'judul_artikel', 'citation_count'];

    /**
     * Jumlah publikasi per SDG (1..17).
     *
     * @return array<int, int>
     */
    public function summary(): array
    {
        $result = [];
        for ($goal = self::MIN_GOAL; $goal <= self::MAX_GOAL; $goal++) {
            $result[$goal] = $this->baseQuery($goal)->count();
        }

        return $result;
    }

    public function paginate(int $goal, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->baseQuery($goal)->select([
            'id', 'proposal_id', 'pegawai_id', 'judul_artikel', 'jenis_publikasi', 'nama_jurnal_prosiding',
            'indexing', 'volume_issue_tahun', 'doi', 'url_artikel', 'citation_count', 'publisher',
            'sdg_goals', 'created_at',
        ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($search) {
                $q->where('judul_artikel', 'like', "%{$search}%")
                    ->orWhere('nama_jurnal_prosiding', 'like', "%{$search}%")
                    ->orWhere('doi', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', fn ($p) => $p->where('nama_lengkap', 'like', "%{$search}%"))
                    ->orWhereHas('proposal.anggota.pegawai', fn ($p) => $p->where('nama_lengkap', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['jenis_publikasi'])) {
            $query->where('jenis_publikasi', $filters['jenis_publikasi']);
        }

        if (! empty($filters['tahun'])) {
            $tahun = (string) $filters['tahun'];
            $query->where(function (Builder $q) use ($tahun) {
                $q->where('volume_issue_tahun', 'like', "%{$tahun}%")
                    ->orWhereYear('created_at', (int) $tahun);
            });
        }

        $sortBy = in_array($filters['sort_by'] ?? null, self::ALLOWED_SORTS, true) ? $filters['sort_by'] : 'created_at';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder)->orderByDesc('id');

        return $query
            ->with([
                'pegawai:id,nama_lengkap',
                'proposal:id',
                'proposal.anggota:id,proposal_id,jenis_tim,pegawai_id,mahasiswa_id,nama_mahasiswa,nama_eksternal,peran_dalam_tim',
                'proposal.anggota.pegawai:id,nama_lengkap',
                'proposal.anggota.mahasiswa:id,nama_lengkap',
            ])
            ->paginate($perPage);
    }

    /**
     * Jumlah publikasi per jenis untuk satu SDG (untuk sidebar filter).
     *
     * @return array<string, int>
     */
    public function jenisFacets(int $goal): array
    {
        return $this->baseQuery($goal)
            ->reorder()
            ->selectRaw('jenis_publikasi, COUNT(*) as total')
            ->groupBy('jenis_publikasi')
            ->pluck('total', 'jenis_publikasi')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    private function baseQuery(int $goal): Builder
    {
        return PublikasiIlmiah::query()->whereJsonContains('sdg_goals', $goal);
    }
}
