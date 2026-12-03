<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Models\Simpeg\UnitKerja;
use App\Services\AuditLogService;
use App\Services\Simpeg\UnitKerjaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UnitKerjaController extends Controller
{
    protected $unitKerjaService;

    public function __construct(UnitKerjaService $unitKerjaService)
    {
        $this->unitKerjaService = $unitKerjaService;
    }

    public function index(Request $request)
    {
        if ($request->has('tree')) {
            $data = $this->unitKerjaService->getTree();
        } else {
            $data = $this->unitKerjaService->getAll($request->all());
        }

        return response()->json([
            'status' => 'success',
            'data' => $data
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('simpeg.unit_kerja.create') && !$user->hasPermission('simpeg.unit_kerja.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk menambah Unit Kerja.'
            ], 403);
        }

        $validated = $request->validate([
            'induk_id' => 'nullable|exists:simpeg_unit_kerja,id',
            'kode' => 'required|string|unique:simpeg_unit_kerja,kode',
            'nama' => 'required|string',
            'tipe' => 'required|in:rektorat,fakultas,prodi,lp3m,biro,unit',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        if (!isset($validated['urutan'])) {
            $validated['urutan'] = (UnitKerja::max('urutan') ?? 0) + 1;
        }

        $unitKerja = $this->unitKerjaService->create($validated);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'create',
                tableName: $unitKerja->getTable(),
                recordId: $unitKerja->id,
                oldValues: null,
                newValues: $unitKerja->toArray(),
                request: $request,
                actorId: $user->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log create unit kerja', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Unit Kerja berhasil dibuat.',
            'data' => $unitKerja->load('parent')
        ], 201);
    }

    public function show($id)
    {
        $unitKerja = UnitKerja::with(['parent', 'children', 'jabatan', 'pegawai'])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $unitKerja
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        if (!$user->hasPermission('simpeg.unit_kerja.update') && !$user->hasPermission('simpeg.unit_kerja.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mengubah Unit Kerja.'
            ], 403);
        }

        $unitKerja = UnitKerja::findOrFail($id);

        $validated = $request->validate([
            'induk_id' => 'nullable|exists:simpeg_unit_kerja,id',
            'kode' => 'sometimes|string|unique:simpeg_unit_kerja,kode,' . $id,
            'nama' => 'sometimes|string',
            'tipe' => 'sometimes|in:rektorat,fakultas,prodi,lp3m,biro,unit',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $oldValues = $unitKerja->getOriginal();
        $updated = $this->unitKerjaService->update($unitKerja, $validated);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'update',
                tableName: $updated->getTable(),
                recordId: $updated->id,
                oldValues: $oldValues,
                newValues: $updated->getChanges(),
                request: $request,
                actorId: $user->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log update unit kerja', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Unit Kerja berhasil diperbarui.',
            'data' => $updated->load('parent')
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if (!$request->user()->hasPermission('simpeg.unit_kerja.delete') && !$request->user()->hasPermission('simpeg.unit_kerja.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk menghapus Unit Kerja.'
            ], 403);
        }

        $unitKerja = UnitKerja::findOrFail($id);
        $nama = $unitKerja->nama;
        $this->unitKerjaService->delete($unitKerja);

        return response()->json([
            'status' => 'success',
            'message' => "Unit Kerja '{$nama}' berhasil dihapus."
        ]);
    }
}
