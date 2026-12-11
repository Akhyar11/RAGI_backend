<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreIku5BundleRequest;
use App\Http\Requests\Sippm\StoreStandarIku5ProdiRequest;
use App\Http\Requests\Sippm\UpdateIku5BundleRequest;
use App\Http\Requests\Sippm\UpdateStandarIku5ProdiRequest;
use App\Models\Sippm\Iku5Bundle;
use App\Models\Sippm\StandarIku5Prodi;
use App\Services\AuditLogService;
use App\Services\Sippm\ProposalService;
use App\Services\Sippm\StandarIku5ProdiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class StandarIku5ProdiController extends Controller
{
    public function __construct(
        protected StandarIku5ProdiService $standarService,
        protected ProposalService $proposalService,
    ) {}

    /**
     * Daftar bundle target IKU 5 per tahun.
     * Admin LPPM melihat semua (draft + published); Admin Prodi hanya melihat bundle published.
     */
    public function indexBundles(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.iku5.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat bundle target IKU 5.'
        );

        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $filters = $request->only(['search', 'status', 'tahun_akademik', 'sort_by', 'sort_order']);
        $data = $this->standarService->getPaginatedBundles($request->user(), $filters, $perPage);
        $yearOptions = $this->standarService->getBundleYearOptions();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar bundle target IKU 5 berhasil diambil.',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ],
            'scope' => $this->proposalService->isLppmAdmin($request->user()) ? 'global' : 'prodi',
            'available_years' => $yearOptions['available_years'],
            'existing_years' => $yearOptions['existing_years'],
            'filters' => $filters,
        ]);
    }

    /**
     * Membuat bundle target IKU 5 tahunan dan mengisi otomatis seluruh Prodi aktif SIAKAD.
     */
    public function storeBundle(StoreIku5BundleRequest $request): JsonResponse
    {
        $bundle = $this->standarService->createBundle(
            $request->validated(),
            $request->user()?->id
        );

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'create',
                tableName: 'sippm_iku5_bundles',
                recordId: $bundle->id,
                oldValues: null,
                newValues: $bundle->toArray(),
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log storeBundle: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => "Bundle target IKU 5 berhasil dibuat dengan {$bundle->total_prodi_count} Program Studi SIAKAD.",
            'data' => $bundle,
        ], 201);
    }

    /**
     * Detail bundle beserta daftar seluruh Prodi di dalamnya (read-only bagi Admin Prodi jika sudah Published).
     */
    public function showBundle(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.iku5.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat detail bundle IKU 5.'
        );

        $filters = $request->only([
            'search',
            'fakultas_id',
            'configured',
            'sort_by',
            'sort_order',
            'per_page',
            'page',
        ]);

        $detail = $this->standarService->getBundleDetail($request->user(), $id, $filters);
        if ($detail === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Bundle target IKU 5 tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail bundle target IKU 5 berhasil diambil.',
            'data' => $detail['bundle'],
            'items' => $detail['items'],
            'meta' => $detail['meta'],
            'available_fakultas' => $detail['available_fakultas'],
            'periode_akademik_ranges' => $detail['periode_akademik_ranges'] ?? [],
            'scope' => $detail['scope'],
        ]);
    }

    /**
     * Memperbarui metadata bundle target IKU 5.
     */
    public function updateBundle(UpdateIku5BundleRequest $request, int $id): JsonResponse
    {
        $bundle = Iku5Bundle::findOrFail($id);
        $oldValues = $bundle->getOriginal();
        $updated = $this->standarService->updateBundle(
            $bundle,
            $request->validated(),
            $request->user()?->id
        );

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'update',
                tableName: 'sippm_iku5_bundles',
                recordId: $updated->id,
                oldValues: $oldValues,
                newValues: $updated->getChanges(),
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log updateBundle: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Informasi bundle target IKU 5 berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Menghapus bundle target IKU 5.
     */
    public function destroyBundle(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.iku5.delete');

        $bundle = Iku5Bundle::findOrFail($id);
        $oldValues = $bundle->getOriginal();
        $recordId = $bundle->id;
        $this->standarService->deleteBundle($bundle);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'delete',
                tableName: 'sippm_iku5_bundles',
                recordId: $recordId,
                oldValues: $oldValues,
                newValues: null,
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log destroyBundle: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Bundle target IKU 5 berhasil dihapus.',
            'data' => null,
        ]);
    }

    /**
     * Menambahkan prodi aktif SIAKAD baru ke dalam bundle yang sudah dibuat.
     */
    public function syncBundleProdis(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.iku5.update');

        $bundle = Iku5Bundle::findOrFail($id);
        $result = $this->standarService->syncBundleProdis($bundle, $request->user()?->id);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'update',
                tableName: 'sippm_iku5_bundles',
                recordId: $bundle->id,
                oldValues: null,
                newValues: $result,
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log syncBundleProdis: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['added_count'] > 0
                ? "Berhasil menambahkan {$result['added_count']} Program Studi baru ke bundle."
                : 'Seluruh Program Studi aktif SIAKAD sudah terdaftar di bundle ini.',
            'data' => $result,
        ]);
    }

    /**
     * Mempublikasikan bundle target IKU 5 (hanya boleh jika seluruh prodi sudah dilengkapi).
     */
    public function publishBundle(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.iku5.update');

        $bundle = Iku5Bundle::findOrFail($id);
        $oldValues = $bundle->getOriginal();
        $published = $this->standarService->publishBundle($bundle, $request->user()?->id);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'approve',
                tableName: 'sippm_iku5_bundles',
                recordId: $published->id,
                oldValues: $oldValues,
                newValues: ['status' => $published->status, 'published_at' => optional($published->published_at)->toISOString()],
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log publishBundle: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Bundle target IKU 5 berhasil dipublikasikan ke seluruh Program Studi.',
            'data' => $published,
        ]);
    }

    /**
     * Mengembalikan status bundle ke Draft.
     */
    public function unpublishBundle(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.iku5.update');

        $bundle = Iku5Bundle::findOrFail($id);
        $oldValues = $bundle->getOriginal();
        $drafted = $this->standarService->unpublishBundle($bundle, $request->user()?->id);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'update',
                tableName: 'sippm_iku5_bundles',
                recordId: $drafted->id,
                oldValues: $oldValues,
                newValues: ['status' => $drafted->status],
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log unpublishBundle: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Bundle target IKU 5 dikembalikan ke status Draft.',
            'data' => $drafted,
        ]);
    }

    /**
     * Daftar standar target IKU 5 per Program Studi.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.iku5.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat standar IKU 5 prodi.'
        );

        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $filters = $request->only([
            'search',
            'sort_by',
            'sort_order',
            'bundle_id',
            'tahun_akademik',
            'program_studi_id',
            'unit_kerja_id',
            'fakultas_id',
        ]);

        $data = $this->standarService->getPaginatedList($request->user(), $filters, $perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data standar IKU 5 prodi berhasil diambil.',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ],
            'filters' => $filters,
        ]);
    }

    /**
     * Monitoring real-time Target IKU 5 (dari bundle Published) vs Realisasi seluruh Program Studi.
     */
    public function monitoring(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.iku5.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat monitoring IKU 5 prodi.'
        );

        $filters = $request->only([
            'search',
            'status',
            'tahun_akademik',
            'fakultas_id',
            'sort_by',
            'sort_order',
            'per_page',
            'page',
        ]);

        $result = $this->standarService->getMonitoringSummary($request->user(), $filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Data monitoring capaian IKU 5 prodi berhasil diambil.',
            'data' => $result['items'],
            'meta' => $result['meta'],
            'summary' => $result['summary'],
            'available_years' => $result['available_years'],
            'available_fakultas' => $result['available_fakultas'],
            'scope' => $result['scope'],
            'filters' => $filters,
        ]);
    }

    /**
     * Detail monitoring capaian IKU 5 beserta rincian kontribusi per dosen pada 1 Prodi (read-only lintas prodi).
     */
    public function monitoringShow(Request $request, int $programStudiId): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.iku5.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat detail monitoring IKU 5 prodi.'
        );

        $filters = $request->only(['tahun_akademik']);
        $detail = $this->standarService->getProdiMonitoringDetail($request->user(), $programStudiId, $filters);

        if ($detail === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Program studi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail monitoring capaian IKU 5 prodi berhasil diambil.',
            'data' => $detail,
        ]);
    }

    /**
     * Menambah atau memperbarui (upsert) standar target IKU 5 prodi.
     */
    public function store(StoreStandarIku5ProdiRequest $request): JsonResponse
    {
        $standar = $this->standarService->upsertStandar(
            $request->validated(),
            $request->user()?->id
        );

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: $standar->wasRecentlyCreated ? 'create' : 'update',
                tableName: 'sippm_standar_iku5_prodi',
                recordId: $standar->id,
                oldValues: null,
                newValues: $standar->toArray(),
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log StandarIku5Prodi store: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Standar IKU 5 prodi berhasil disimpan.',
            'data' => $standar,
        ], 201);
    }

    /**
     * Detail 1 record standar IKU 5 prodi.
     */
    public function show(Request $request, StandarIku5Prodi $iku5_standard): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.iku5.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat detail standar IKU 5 prodi.'
        );

        abort_unless(
            $this->standarService->canAccessStandar($request->user(), $iku5_standard),
            403,
            'Target IKU 5 ini belum dipublikasikan oleh LPPM.'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Detail standar IKU 5 prodi berhasil diambil.',
            'data' => $iku5_standard->load(['bundle:id,tahun_akademik,nama_bundle,status', 'programStudi.fakultas:id,nama', 'unitKerja', 'updatedByUser:id,name']),
        ]);
    }

    /**
     * Perbarui standar target IKU 5 prodi.
     */
    public function update(UpdateStandarIku5ProdiRequest $request, StandarIku5Prodi $iku5_standard): JsonResponse
    {
        $oldValues = $iku5_standard->getOriginal();
        $updated = $this->standarService->updateStandar(
            $iku5_standard,
            $request->validated(),
            $request->user()?->id
        );

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'update',
                tableName: 'sippm_standar_iku5_prodi',
                recordId: $updated->id,
                oldValues: $oldValues,
                newValues: $updated->getChanges(),
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log StandarIku5Prodi update: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Standar IKU 5 prodi berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Hapus standar target IKU 5 prodi.
     */
    public function destroy(Request $request, StandarIku5Prodi $iku5_standard): JsonResponse
    {
        Gate::authorize('sippm.iku5.delete');

        $oldValues = $iku5_standard->getOriginal();
        $recordId = $iku5_standard->id;
        $this->standarService->deleteStandar($iku5_standard);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'delete',
                tableName: 'sippm_standar_iku5_prodi',
                recordId: $recordId,
                oldValues: $oldValues,
                newValues: null,
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log StandarIku5Prodi destroy: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Standar IKU 5 prodi berhasil dihapus.',
            'data' => null,
        ]);
    }
}
