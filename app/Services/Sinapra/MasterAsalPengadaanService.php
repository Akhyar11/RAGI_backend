<?php

namespace App\Services\Sinapra;

use App\Models\Sinapra\MasterAsalPengadaan;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class MasterAsalPengadaanService
{
    /**
     * Ambil daftar master asal pengadaan dengan filter, pencarian, dan sorting.
     */
    public function getList(array $filters = []): LengthAwarePaginator|Collection
    {
        $query = MasterAsalPengadaan::query()->withCount('aset');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('kode', 'like', "%{$search}%")
                    ->orWhere('nama', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $sortBy = $filters['sort_by'] ?? 'urutan';
        $sortOrder = ($filters['sort_order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['id', 'kode', 'nama', 'urutan', 'is_active', 'created_at'];

        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->orderBy('urutan', 'asc');
        }

        if (! empty($filters['all'])) {
            return $query->get();
        }

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));

        return $query->paginate($perPage);
    }

    /**
     * Simpan master asal pengadaan baru.
     */
    public function create(array $data): MasterAsalPengadaan
    {
        $item = MasterAsalPengadaan::create($data);

        try {
            AuditLogService::record(
                module: 'SINAPRA',
                action: 'create',
                tableName: 'sinapra_master_asal_pengadaan',
                recordId: $item->id,
                newValues: $item->toArray()
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log create master asal pengadaan: ' . $e->getMessage());
        }

        return $item;
    }

    /**
     * Perbarui master asal pengadaan dan sinkronkan label teks ke aset terkait bila nama berubah.
     */
    public function update(MasterAsalPengadaan $item, array $data): MasterAsalPengadaan
    {
        $oldValues = $item->toArray();
        $item->update($data);
        $fresh = $item->fresh();

        if ($fresh && isset($data['nama']) && $oldValues['nama'] !== $fresh->nama) {
            $fresh->aset()->update(['asal_pengadaan' => $fresh->nama]);
        }

        try {
            AuditLogService::record(
                module: 'SINAPRA',
                action: 'update',
                tableName: 'sinapra_master_asal_pengadaan',
                recordId: $item->id,
                oldValues: $oldValues,
                newValues: $fresh?->toArray()
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log update master asal pengadaan: ' . $e->getMessage());
        }

        return $fresh ?? $item;
    }

    /**
     * Hapus master asal pengadaan (soft delete).
     */
    public function delete(MasterAsalPengadaan $item): bool
    {
        $oldValues = $item->toArray();
        $deleted = (bool) $item->delete();

        try {
            AuditLogService::record(
                module: 'SINAPRA',
                action: 'delete',
                tableName: 'sinapra_master_asal_pengadaan',
                recordId: $item->id,
                oldValues: $oldValues
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log delete master asal pengadaan: ' . $e->getMessage());
        }

        return $deleted;
    }
}
