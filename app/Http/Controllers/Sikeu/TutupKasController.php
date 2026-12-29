<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\StoreTutupKasRequest;
use App\Models\Sikeu\TutupKasUnit;
use App\Services\Sikeu\TutupKasService;
use Illuminate\Http\Request;

/**
 * Tutup Kas per Unit SIKEU — parity legacy tutup_bukus per divisi.
 *
 * Global periode tetap berlaku; kunci ini menambah guard per unit_kas + tanggal.
 * Permission: sikeu.kas.manage (lihat/kelola), mengikuti UnitKas.
 */
class TutupKasController extends Controller
{
    public function __construct(private TutupKasService $service) {}

    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('sikeu.kas.manage')) {
            return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki akses tutup kas.'], 403);
        }

        $filters = $request->only(['unit_kas_id', 'tanggal', 'search', 'sort_by', 'sort_order']);
        $perPage = min(100, $request->integer('per_page', 15));
        $data = $this->service->index($filters, $perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data tutup kas berhasil dimuat',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ],
        ]);
    }

    public function store(StoreTutupKasRequest $request)
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('sikeu.kas.manage')) {
            return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki izin menutup kas.'], 403);
        }

        $tutup = $this->service->store($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Unit kas berhasil ditutup pada tanggal tersebut',
            'data' => $tutup->load('unitKas:id,nama_kas,tipe_kas'),
        ], 201);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('sikeu.kas.manage')) {
            return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki izin membuka tutup kas.'], 403);
        }

        $this->service->destroy(TutupKasUnit::findOrFail($id));

        return response()->json([
            'status' => 'success',
            'message' => 'Kunci tutup kas berhasil dibuka',
            'data' => null,
        ]);
    }

    /**
     * POST /api/v1/sikeu/tutup-kas/batch-delete
     * Membuka banyak kunci tutup kas sekaligus.
     */
    public function batchDestroy(Request $request)
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdmin() && ! $user->hasPermission('sikeu.kas.manage'))) {
            return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki izin membuka tutup kas.'], 403);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer|distinct|exists:sikeu_tutup_kas,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi buka kunci tutup kas gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $items = TutupKasUnit::whereIn('id', $request->input('ids'))->get();
        $oldValues = $items
            ->mapWithKeys(fn ($item) => [$item->id => $item->getOriginal()])
            ->all();
        $deletedCount = $items->count();

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($items) {
                foreach ($items as $item) {
                    $this->service->destroy($item);
                }
            });
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal membuka kunci tutup kas terpilih: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuka kunci tutup kas terpilih.',
            ], 500);
        }

        try {
            \App\Services\AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_tutup_kas',
                recordId: null,
                oldValues: $oldValues,
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log batch delete tutup kas: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $deletedCount . ' kunci tutup kas berhasil dibuka.',
            'data' => null,
        ]);
    }
}
