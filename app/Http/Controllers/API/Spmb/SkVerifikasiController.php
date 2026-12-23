<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use App\Services\Spmb\SpmbSkVerifikasiService;
use Illuminate\Http\JsonResponse;

class SkVerifikasiController extends Controller
{
    public function __construct(protected SpmbSkVerifikasiService $service) {}

    /** Validasi publik via QR pada SK Tanda Lulus (tanpa login). */
    public function validasi(string $token): JsonResponse
    {
        $record = $this->service->validasi($token);

        if (! $record) {
            return response()->json(['status' => 'error', 'message' => 'Surat tidak terdaftar atau sudah tidak berlaku.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Surat ini diterbitkan oleh sistem.',
            'data' => $record->snapshot + [
                'diterbitkan_at' => $record->created_at?->locale('id')->translatedFormat('d F Y H:i'),
                'verified_at' => now()->locale('id')->translatedFormat('d F Y H:i'),
            ],
        ]);
    }
}
