<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Models\Simpeg\Jabatan;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class JabatanController extends Controller
{
    public function index(Request $request)
    {
        $query = Jabatan::with('unitKerja');

        if ($request->filled('unit_kerja_id')) {
            $query->where('unit_kerja_id', $request->unit_kerja_id);
        }

        if ($request->filled('tipe')) {
            $query->where('tipe', $request->tipe);
        }

        if ($request->has('is_active') && $request->is_active !== '') {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where('nama', 'like', "%{$search}%");
        }

        $allowedSort = ['id', 'nama', 'tipe', 'level_jabatan', 'urutan', 'created_at'];
        $sortBy = in_array($request->sort_by, $allowedSort, true) ? $request->sort_by : 'urutan';
        $sortDir = strtolower((string) ($request->sort_order ?? $request->sort_dir ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortBy, $sortDir)->orderBy('level_jabatan', 'asc')->orderBy('id', 'asc');

        return response()->json([
            'status' => 'success',
            'data' => $query->get()
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('simpeg.jabatan.create') && !$user->hasPermission('simpeg.jabatan.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk menambah data Jabatan.'
            ], 403);
        }

        $validated = $request->validate([
            'unit_kerja_id' => 'nullable|exists:simpeg_unit_kerja,id',
            'nama' => 'required|string',
            'tipe' => 'required|in:struktural,fungsional,teknis',
            'level_jabatan' => 'integer',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        if (!isset($validated['urutan'])) {
            $validated['urutan'] = (Jabatan::max('urutan') ?? 0) + 1;
        }

        $jabatan = Jabatan::create($validated);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'create',
                tableName: $jabatan->getTable(),
                recordId: $jabatan->id,
                oldValues: null,
                newValues: $jabatan->toArray(),
                request: $request,
                actorId: $user->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log create jabatan', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Jabatan berhasil dibuat.',
            'data' => $jabatan->load('unitKerja')
        ], 201);
    }

    public function show($id)
    {
        $jabatan = Jabatan::with(['unitKerja', 'riwayatJabatan.pegawai'])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $jabatan
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        if (!$user->hasPermission('simpeg.jabatan.update') && !$user->hasPermission('simpeg.jabatan.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mengedit data Jabatan.'
            ], 403);
        }

        $jabatan = Jabatan::findOrFail($id);

        $validated = $request->validate([
            'unit_kerja_id' => 'nullable|exists:simpeg_unit_kerja,id',
            'nama' => 'sometimes|string',
            'tipe' => 'sometimes|in:struktural,fungsional,teknis',
            'level_jabatan' => 'integer',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $oldValues = $jabatan->getOriginal();
        $jabatan->update($validated);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'update',
                tableName: $jabatan->getTable(),
                recordId: $jabatan->id,
                oldValues: $oldValues,
                newValues: $jabatan->getChanges(),
                request: $request,
                actorId: $user->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log update jabatan', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Jabatan berhasil diperbarui.',
            'data' => $jabatan->load('unitKerja')
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if (!$request->user()->hasPermission('simpeg.jabatan.delete') && !$request->user()->hasPermission('simpeg.jabatan.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk menghapus data Jabatan.'
            ], 403);
        }

        $jabatan = Jabatan::findOrFail($id);

        if ($jabatan->riwayatJabatan()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => "Jabatan '{$jabatan->nama}' tidak dapat dihapus karena masih digunakan dalam riwayat jabatan pegawai."
            ], 422);
        }

        $nama = $jabatan->nama;
        $jabatan->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Jabatan '{$nama}' berhasil dihapus."
        ]);
    }
}
