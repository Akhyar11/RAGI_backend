<?php

namespace App\Services\Sippm;

use App\Models\Sippm\MasterJenisLuaran;
use App\Models\Sippm\MasterJenisMitra;
use App\Models\Sippm\MasterKategoriLuaran;
use App\Models\Sippm\MasterSumberDana;
use App\Models\Sippm\MasterTemplateDokumen;
use App\Models\Sippm\MasterTipeMitra;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MasterReferensiSippmService
{
    public function __construct(private FileStorageService $files)
    {
    }

    /**
     * Ambil daftar paginated untuk model master referensi.
     *
     * @param class-string<Model> $modelClass
     */
    public function list(string $modelClass, array $filters, array $with = []): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));
        $query = $modelClass::query()->with($with);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search, $modelClass) {
                $q->where('nama', 'like', "%{$search}%");
                if ($modelClass !== MasterTemplateDokumen::class) {
                    $q->orWhere('kode', 'like', "%{$search}%")
                      ->orWhere('deskripsi', 'like', "%{$search}%");
                } else {
                    $q->orWhere('kategori', 'like', "%{$search}%");
                }
            });
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== 'all') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['kategori_luaran_id']) && $modelClass === MasterJenisLuaran::class) {
            $query->where('kategori_luaran_id', (int) $filters['kategori_luaran_id']);
        }

        if ($modelClass === MasterTemplateDokumen::class) {
            if (! empty($filters['jenis_kegiatan']) && $filters['jenis_kegiatan'] !== 'all') {
                $query->where('jenis_kegiatan', $filters['jenis_kegiatan']);
            }
            if (! empty($filters['tipe_dokumen']) && $filters['tipe_dokumen'] !== 'all') {
                $query->where('tipe_dokumen', $filters['tipe_dokumen']);
            }
        }

        $allowedSort = $modelClass === MasterTemplateDokumen::class
            ? ['id', 'nama', 'jenis_kegiatan', 'tipe_dokumen', 'created_at']
            : ['id', 'kode', 'nama', 'is_active', 'created_at'];

        $requestedSort = $filters['sort_by'] ?? $filters['orderBy'] ?? 'nama';
        $sortBy = in_array($requestedSort, $allowedSort, true) ? $requestedSort : 'nama';
        $rawDir = strtolower((string) ($filters['sort_order'] ?? $filters['sort_dir'] ?? $filters['orderDir'] ?? 'asc'));
        $sortDir = $rawDir === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sortBy, $sortDir)->paginate($perPage);
    }

    /**
     * @param class-string<Model> $modelClass
     */
    public function create(string $modelClass, array $data, array $with = []): Model
    {
        return DB::transaction(function () use ($modelClass, $data, $with) {
            $item = $modelClass::create($data);
            $this->recordAudit('create', $item->getTable(), $item->getKey(), null, $item->toArray());

            return ! empty($with) ? $item->load($with) : $item;
        });
    }

    public function update(Model $item, array $data, array $with = []): Model
    {
        return DB::transaction(function () use ($item, $data, $with) {
            $oldValues = $item->getOriginal();
            $item->update($data);
            $this->recordAudit('update', $item->getTable(), $item->getKey(), $oldValues, $item->getChanges());

            return ! empty($with) ? $item->fresh($with) : $item->fresh();
        });
    }

    public function delete(Model $item): void
    {
        DB::transaction(function () use ($item) {
            $oldValues = $item->getOriginal();
            $tableName = $item->getTable();
            $recordId = $item->getKey();
            $item->delete();
            $this->recordAudit('delete', $tableName, $recordId, $oldValues, null);
        });
    }

    public function createTemplate(array $data, UploadedFile $file): MasterTemplateDokumen
    {
        return DB::transaction(function () use ($data, $file) {
            $path = $this->files->store($file, 'sippm/template_dokumen');

            $template = MasterTemplateDokumen::create([
                'jenis_kegiatan' => $data['jenis_kegiatan'],
                'tipe_dokumen' => $data['tipe_dokumen'] ?? 'proposal',
                'nama' => $data['nama'],
                'kategori' => $data['kategori'] ?? null,
                'file_path' => $path,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->recordAudit('create', $template->getTable(), $template->getKey(), null, $template->toArray());

            return $template;
        });
    }

    public function updateTemplate(MasterTemplateDokumen $template, array $data, ?UploadedFile $file = null): MasterTemplateDokumen
    {
        return DB::transaction(function () use ($template, $data, $file) {
            $oldValues = $template->getOriginal();
            if ($file) {
                $oldPath = $template->file_path;
                $data['file_path'] = $this->files->store($file, 'sippm/template_dokumen');
                if ($oldPath) {
                    $this->files->delete($oldPath);
                }
            }
            unset($data['file']);
            $template->update($data);
            $this->recordAudit('update', $template->getTable(), $template->getKey(), $oldValues, $template->getChanges());

            return $template->fresh();
        });
    }

    public function deleteTemplate(MasterTemplateDokumen $template): void
    {
        DB::transaction(function () use ($template) {
            $oldValues = $template->getOriginal();
            $tableName = $template->getTable();
            $recordId = $template->getKey();
            $template->delete();
            $this->recordAudit('delete', $tableName, $recordId, $oldValues, null);
        });
    }

    /**
     * Catat jejak perubahan master referensi SIPPM secara non-blocking.
     *
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function recordAudit(string $action, string $tableName, mixed $recordId, ?array $oldValues, ?array $newValues): void
    {
        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: $action,
                tableName: $tableName,
                recordId: is_numeric($recordId) ? (int) $recordId : null,
                oldValues: $oldValues,
                newValues: $newValues
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log {$action} {$tableName}: {$e->getMessage()}");
        }
    }

    /**
     * Pemetaan nama slug resource ke model & relasi.
     *
     * @return array{model: class-string<Model>, with: string[], label: string}
     */
    public function resolveResource(string $resource): array
    {
        return match ($resource) {
            'tipe-mitra' => ['model' => MasterTipeMitra::class, 'with' => [], 'label' => 'Tipe Mitra'],
            'jenis-mitra' => ['model' => MasterJenisMitra::class, 'with' => [], 'label' => 'Jenis Mitra'],
            'kategori-luaran' => ['model' => MasterKategoriLuaran::class, 'with' => [], 'label' => 'Kategori Luaran'],
            'jenis-luaran' => ['model' => MasterJenisLuaran::class, 'with' => ['kategori'], 'label' => 'Jenis Luaran'],
            'sumber-dana' => ['model' => MasterSumberDana::class, 'with' => [], 'label' => 'Sumber Dana'],
            'template-dokumen' => ['model' => MasterTemplateDokumen::class, 'with' => [], 'label' => 'Template Dokumen'],
            default => abort(404, 'Master referensi tidak ditemukan.'),
        };
    }
}
