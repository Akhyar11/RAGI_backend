<?php

namespace App\Services\Simpeg;

use App\Models\Simpeg\UnitKerja;

class UnitKerjaService
{
    public function getTree()
    {
        return UnitKerja::with([
            'children' => fn ($q) => $q->orderBy('urutan', 'asc')->orderBy('nama', 'asc'),
            'children.children' => fn ($q) => $q->orderBy('urutan', 'asc')->orderBy('nama', 'asc'),
        ])
            ->whereNull('induk_id')
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc')
            ->get();
    }

    public function getAll(array $filters = [])
    {
        $query = UnitKerja::with('parent');

        if (! empty($filters['tipe'])) {
            $query->where('tipe', $filters['tipe']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        $allowedSort = ['id', 'kode', 'nama', 'tipe', 'urutan', 'created_at'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'urutan';
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? $filters['sort_order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sortBy, $sortDir)->orderBy('nama', 'asc')->get();
    }

    public function create(array $data)
    {
        return UnitKerja::create($data);
    }

    public function update(UnitKerja $unitKerja, array $data)
    {
        $unitKerja->update($data);
        return $unitKerja;
    }

    public function delete(UnitKerja $unitKerja)
    {
        if ($unitKerja->children()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'id' => ["Unit kerja '{$unitKerja->nama}' tidak dapat dihapus karena masih memiliki sub-unit kerja di bawahnya."],
            ]);
        }

        if ($unitKerja->pegawai()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'id' => ["Unit kerja '{$unitKerja->nama}' tidak dapat dihapus karena masih digunakan oleh data pegawai."],
            ]);
        }

        if ($unitKerja->jabatan()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'id' => ["Unit kerja '{$unitKerja->nama}' tidak dapat dihapus karena masih digunakan oleh data jabatan."],
            ]);
        }

        return $unitKerja->delete();
    }
}
