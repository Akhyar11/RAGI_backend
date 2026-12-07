<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreMasterJenisLuaranRequest;
use App\Http\Requests\Sippm\StoreMasterJenisMitraRequest;
use App\Http\Requests\Sippm\StoreMasterKategoriLuaranRequest;
use App\Http\Requests\Sippm\StoreMasterSumberDanaRequest;
use App\Http\Requests\Sippm\StoreMasterTemplateDokumenRequest;
use App\Http\Requests\Sippm\StoreMasterTipeMitraRequest;
use App\Http\Requests\Sippm\UpdateMasterJenisLuaranRequest;
use App\Http\Requests\Sippm\UpdateMasterJenisMitraRequest;
use App\Http\Requests\Sippm\UpdateMasterKategoriLuaranRequest;
use App\Http\Requests\Sippm\UpdateMasterSumberDanaRequest;
use App\Http\Requests\Sippm\UpdateMasterTemplateDokumenRequest;
use App\Http\Requests\Sippm\UpdateMasterTipeMitraRequest;
use App\Models\Sippm\MasterJenisLuaran;
use App\Models\Sippm\MasterJenisMitra;
use App\Models\Sippm\MasterKategoriLuaran;
use App\Models\Sippm\MasterSumberDana;
use App\Models\Sippm\MasterTemplateDokumen;
use App\Models\Sippm\MasterTipeMitra;
use App\Services\Sippm\MasterReferensiSippmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MasterReferensiSippmController extends Controller
{
    public function __construct(private MasterReferensiSippmService $service)
    {
    }

    public function index(Request $request, string $resource): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.master.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat data master SIPPM.'
        );

        $meta = $this->service->resolveResource($resource);
        $paginator = $this->service->list($meta['model'], $request->all(), $meta['with']);

        return response()->json([
            'status' => 'success',
            'message' => "Daftar {$meta['label']} berhasil diambil.",
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function destroy(string $resource, int $id): JsonResponse
    {
        Gate::authorize('sippm.master.delete');

        $meta = $this->service->resolveResource($resource);
        $item = $meta['model']::findOrFail($id);

        if ($item instanceof MasterTemplateDokumen) {
            $this->service->deleteTemplate($item);
        } else {
            $this->service->delete($item);
        }

        return response()->json([
            'status' => 'success',
            'message' => "{$meta['label']} berhasil dihapus.",
            'data' => null,
        ]);
    }

    public function storeTipeMitra(StoreMasterTipeMitraRequest $request): JsonResponse
    {
        return $this->createdResponse('Tipe Mitra', $this->service->create(MasterTipeMitra::class, $request->validated()));
    }

    public function updateTipeMitra(UpdateMasterTipeMitraRequest $request, int $id): JsonResponse
    {
        return $this->updatedResponse('Tipe Mitra', $this->service->update(MasterTipeMitra::findOrFail($id), $request->validated()));
    }

    public function storeJenisMitra(StoreMasterJenisMitraRequest $request): JsonResponse
    {
        return $this->createdResponse('Jenis Mitra', $this->service->create(MasterJenisMitra::class, $request->validated()));
    }

    public function updateJenisMitra(UpdateMasterJenisMitraRequest $request, int $id): JsonResponse
    {
        return $this->updatedResponse('Jenis Mitra', $this->service->update(MasterJenisMitra::findOrFail($id), $request->validated()));
    }

    public function storeKategoriLuaran(StoreMasterKategoriLuaranRequest $request): JsonResponse
    {
        return $this->createdResponse('Kategori Luaran', $this->service->create(MasterKategoriLuaran::class, $request->validated()));
    }

    public function updateKategoriLuaran(UpdateMasterKategoriLuaranRequest $request, int $id): JsonResponse
    {
        return $this->updatedResponse('Kategori Luaran', $this->service->update(MasterKategoriLuaran::findOrFail($id), $request->validated()));
    }

    public function storeJenisLuaran(StoreMasterJenisLuaranRequest $request): JsonResponse
    {
        return $this->createdResponse('Jenis Luaran', $this->service->create(MasterJenisLuaran::class, $request->validated(), ['kategori']));
    }

    public function updateJenisLuaran(UpdateMasterJenisLuaranRequest $request, int $id): JsonResponse
    {
        return $this->updatedResponse('Jenis Luaran', $this->service->update(MasterJenisLuaran::findOrFail($id), $request->validated(), ['kategori']));
    }

    public function storeSumberDana(StoreMasterSumberDanaRequest $request): JsonResponse
    {
        return $this->createdResponse('Sumber Dana', $this->service->create(MasterSumberDana::class, $request->validated()));
    }

    public function updateSumberDana(UpdateMasterSumberDanaRequest $request, int $id): JsonResponse
    {
        return $this->updatedResponse('Sumber Dana', $this->service->update(MasterSumberDana::findOrFail($id), $request->validated()));
    }

    public function storeTemplateDokumen(StoreMasterTemplateDokumenRequest $request): JsonResponse
    {
        $item = $this->service->createTemplate($request->validated(), $request->file('file'));

        return $this->createdResponse('Template Dokumen', $item);
    }

    public function updateTemplateDokumen(UpdateMasterTemplateDokumenRequest $request, int $id): JsonResponse
    {
        $template = MasterTemplateDokumen::findOrFail($id);
        $item = $this->service->updateTemplate($template, $request->validated(), $request->file('file'));

        return $this->updatedResponse('Template Dokumen', $item);
    }

    private function createdResponse(string $label, mixed $data): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => "{$label} berhasil ditambahkan.",
            'data' => $data,
        ], 201);
    }

    private function updatedResponse(string $label, mixed $data): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => "{$label} berhasil diperbarui.",
            'data' => $data,
        ]);
    }
}
