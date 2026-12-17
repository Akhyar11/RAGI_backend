<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use App\Jobs\Spmb\ProsesKeputusanMassalJob;
use App\Models\Spmb\KeputusanMassal;
use App\Services\Spmb\SpmbKeputusanMassalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class KeputusanMassalController extends Controller
{
    private const BATAS_PENDAFTAR = 500;

    /** Buat paket keputusan dan serahkan ke antrean; diproses di server walau browser ditutup. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'aksi' => ['required', Rule::in(SpmbKeputusanMassalService::AKSI)],
            'ids' => 'required|array|min:1|max:' . self::BATAS_PENDAFTAR,
            'ids.*' => ['integer', 'distinct', Rule::exists((new PendaftaranCalonMhs())->getTable(), 'id')],
            'catatan' => 'nullable|string|max:1000',
        ]);

        $user = $request->user();
        if (! $user->hasPermission(SpmbKeputusanMassalService::izin($data['aksi']))) {
            return response()->json(['status' => 'error', 'message' => 'Anda tidak berwenang menjalankan keputusan ini.'], 403);
        }

        $berjalan = KeputusanMassal::where('user_id', $user->id)
            ->whereIn('status', [KeputusanMassal::STATUS_MENUNGGU, KeputusanMassal::STATUS_BERJALAN])
            // Paket tanpa kemajuan 30 menit dianggap macet (mis. worker mati) agar tidak memblokir selamanya.
            ->where('updated_at', '>=', now()->subMinutes(30))->first();
        if ($berjalan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Masih ada keputusan massal yang sedang diproses. Tunggu sampai selesai.',
                'errors' => ['paket_id' => [$berjalan->id]],
            ], 400);
        }

        $paket = KeputusanMassal::create([
            'user_id' => $user->id,
            'aksi' => $data['aksi'],
            'catatan' => $data['catatan'] ?? null,
            'status' => KeputusanMassal::STATUS_MENUNGGU,
            'total' => count($data['ids']),
            'pendaftaran_ids' => array_values($data['ids']),
        ]);
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'create',
                tableName: $paket->getTable(),
                recordId: $paket->id,
                oldValues: null,
                newValues: $paket->getAttributes(),
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log pembuatan keputusan massal: ' . $e->getMessage());
        }
        ProsesKeputusanMassalJob::dispatch($paket->id)->afterCommit();

        return response()->json([
            'status' => 'success',
            'message' => 'Keputusan massal diterima dan sedang diproses.',
            'data' => $this->resource($paket->fresh()),
        ], 201);
    }

    /** Progres dan hasil per pendaftar. Hanya pembuat paket (atau superadmin) yang dapat melihat. */
    public function show(Request $request, int $id): JsonResponse
    {
        $paket = KeputusanMassal::find($id);
        if (! $paket) {
            return response()->json(['status' => 'error', 'message' => 'Paket keputusan tidak ditemukan.'], 404);
        }
        $user = $request->user();
        if ($paket->user_id !== $user->id && ! $user->isSuperAdmin()) {
            return response()->json(['status' => 'error', 'message' => 'Bukan paket keputusan Anda.'], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Progres keputusan massal berhasil dimuat.',
            'data' => $this->resource($paket),
        ]);
    }

    /** Paket terakhir milik pengguna (aktif atau sudah selesai), agar progres tetap terlihat setelah halaman dimuat ulang. */
    public function aktif(Request $request): JsonResponse
    {
        $paket = KeputusanMassal::where('user_id', $request->user()->id)->orderByDesc('id')->first();

        return response()->json([
            'status' => 'success',
            'message' => 'Paket keputusan massal terakhir berhasil dimuat.',
            'data' => $paket ? $this->resource($paket) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function resource(KeputusanMassal $paket): array
    {
        return [
            'id' => $paket->id,
            'aksi' => $paket->aksi,
            'status' => $paket->status,
            'total' => $paket->total,
            'diproses' => $paket->diproses,
            'berhasil' => $paket->berhasil,
            'dilewati' => $paket->dilewati,
            'gagal' => $paket->gagal,
            'hasil' => $paket->hasil ?? [],
            'error' => $paket->error,
            'selesai_at' => $paket->selesai_at,
        ];
    }
}
