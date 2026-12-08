<?php

namespace App\Services\Sippm;

use App\Models\Sippm\RubrikIndikator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RubrikIndikatorService
{
    public function getPaginated(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = RubrikIndikator::query();

        if (!empty($filters['tipe_reviewer'])) {
            $query->where('tipe_reviewer', $filters['tipe_reviewer']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nama_indikator', 'like', "%{$search}%")
                  ->orWhere('deskripsi', 'like', "%{$search}%");
            });
        }

        $activeParam = $filters['is_active'] ?? $filters['status'] ?? null;
        if ($activeParam !== null && $activeParam !== '' && $activeParam !== 'all') {
            $lower = strtolower((string) $activeParam);
            if (in_array($lower, ['active', 'aktif', 'true', '1'], true)) {
                $query->where('is_active', true);
            } elseif (in_array($lower, ['inactive', 'nonaktif', 'false', '0'], true)) {
                $query->where('is_active', false);
            } else {
                $query->where('is_active', filter_var($activeParam, FILTER_VALIDATE_BOOLEAN));
            }
        }

        $sortBy = in_array($filters['sort_by'] ?? '', ['id', 'tipe_reviewer', 'nama_indikator', 'bobot', 'skor_minimal_default', 'is_active', 'created_at'], true)
            ? $filters['sort_by']
            : 'id';

        $sortOrder = strtolower($filters['sort_order'] ?? '') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    public function create(array $data): RubrikIndikator
    {
        return RubrikIndikator::create($data);
    }

    public function update(RubrikIndikator $rubrik, array $data): RubrikIndikator
    {
        $rubrik->update($data);
        return $rubrik;
    }

    public function delete(RubrikIndikator $rubrik): bool
    {
        return $rubrik->delete();
    }
}
