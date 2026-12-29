<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Models\Sikeu\UnitKas;
use Illuminate\Http\Request;

class UnitKasController extends Controller
{
    /**
     * Get all Unit Kas
     */
    public function index()
    {
        $unitKas = UnitKas::with('akunKeuangan')->get();
        return response()->json([
            'status' => 'success',
            'data' => $unitKas
        ]);
    }

    /**
     * Store a newly created Unit Kas
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_kas' => 'required|string',
            'tipe_kas' => 'nullable|string',
            'kanal' => 'nullable|in:tunai,bank_manual,bank_h2h,xendit',
            'akun_keuangan_id' => 'nullable|exists:sikeu_akun_keuangan,id',
            'deskripsi' => 'nullable|string',
            'status' => 'nullable|boolean',
            'is_kabag_kas' => 'nullable|boolean',
            'bank_name' => 'nullable|required_if:kanal,bank_manual|in:BNI,BSN',
            'bank_account_name' => 'nullable|required_if:kanal,bank_manual|string|max:100',
            'bank_account_number' => 'nullable|required_if:kanal,bank_manual|string|max:50',
            'penanggung_jawab' => 'nullable|string',
            'saldo_awal' => 'nullable|numeric',
            'saldo_saat_ini' => 'nullable|numeric',
        ]);

        if (!empty($validated['akun_keuangan_id'])) {
            $akun = \App\Models\Sikeu\AkunKeuangan::find($validated['akun_keuangan_id']);
            if (!$akun || $akun->kelompok !== 'aset') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun pemetaan kas harus akun kelompok aset (kas-bank 101/102).',
                ], 422);
            }
        }

        $unitKas = UnitKas::create([
            'nama_kas' => $validated['nama_kas'],
            'tipe_kas' => $validated['tipe_kas'] ?? 'operasional',
            'kanal' => $validated['kanal'] ?? 'bank_manual',
            'akun_keuangan_id' => $validated['akun_keuangan_id'] ?? null,
            'deskripsi' => $validated['deskripsi'] ?? null,
            'status' => $validated['status'] ?? true,
            'is_kabag_kas' => $validated['is_kabag_kas'] ?? false,
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_account_name' => $validated['bank_account_name'] ?? null,
            'bank_account_number' => $validated['bank_account_number'] ?? null,
            'penanggung_jawab' => $validated['penanggung_jawab'] ?? null,
            'saldo_awal' => $validated['saldo_awal'] ?? 0,
            'saldo_saat_ini' => $validated['saldo_saat_ini'] ?? ($validated['saldo_awal'] ?? 0),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Unit Kas berhasil ditambahkan',
            'data' => $unitKas
        ], 201);
    }

    /**
     * Update Unit Kas
     */
    public function update(Request $request, $id)
    {
        $unitKas = UnitKas::find($id);
        if (!$unitKas) {
            return response()->json(['status' => 'error', 'message' => 'Not found'], 404);
        }

        $validated = $request->validate([
            'nama_kas' => 'required|string',
            'tipe_kas' => 'nullable|string',
            'kanal' => 'nullable|in:tunai,bank_manual,bank_h2h,xendit',
            'akun_keuangan_id' => 'nullable|exists:sikeu_akun_keuangan,id',
            'deskripsi' => 'nullable|string',
            'status' => 'nullable|boolean',
            'bank_name' => 'nullable|required_if:kanal,bank_manual|in:BNI,BSN',
            'bank_account_name' => 'nullable|required_if:kanal,bank_manual|string|max:100',
            'bank_account_number' => 'nullable|required_if:kanal,bank_manual|string|max:50',
            'penanggung_jawab' => 'nullable|string',
            'saldo_saat_ini' => 'nullable|numeric',
        ]);

        if (!empty($validated['akun_keuangan_id'])) {
            $akun = \App\Models\Sikeu\AkunKeuangan::find($validated['akun_keuangan_id']);
            if (!$akun || $akun->kelompok !== 'aset') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun pemetaan kas harus akun kelompok aset (kas-bank 101/102).',
                ], 422);
            }
        }

        $unitKas->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Unit Kas berhasil diupdate',
            'data' => $unitKas
        ]);
    }

    /**
     * Delete Unit Kas
     */
    public function destroy($id)
    {
        $unitKas = UnitKas::find($id);
        if (!$unitKas) {
            return response()->json(['status' => 'error', 'message' => 'Not found'], 404);
        }

        $unitKas->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Unit Kas berhasil dihapus'
        ]);
    }

    /**
     * POST /api/v1/sikeu/master/unit-kas/batch-delete
     * Menghapus banyak unit kas sekaligus.
     */
    public function batchDestroy(Request $request)
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdmin() && ! $user->hasPermission('sikeu.kas.manage'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin menghapus unit kas.',
            ], 403);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer|distinct|exists:sikeu_unit_kas,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi penghapusan unit kas gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $items = UnitKas::whereIn('id', $request->input('ids'))->get();
        $oldValues = $items
            ->mapWithKeys(fn ($item) => [$item->id => $item->getOriginal()])
            ->all();
        $deletedCount = $items->count();

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($items) {
                foreach ($items as $item) {
                    $item->delete();
                }
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal menghapus unit kas terpilih: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus unit kas terpilih.',
            ], 500);
        }

        try {
            \App\Services\AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_unit_kas',
                recordId: null,
                oldValues: $oldValues,
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log batch delete unit kas: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $deletedCount . ' Unit Kas berhasil dihapus.',
            'data' => null,
        ]);
    }
}
