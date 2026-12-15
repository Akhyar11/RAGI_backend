<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\StorePencocokanPembayaranRequest;
use App\Services\Mobile\MobileMahasiswaService;
use App\Services\Sikeu\PencocokanPembayaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MobileSikeuPencocokanPembayaranController extends Controller
{
    public function __construct(
        private MobileMahasiswaService $mobileService,
        private PencocokanPembayaranService $pencocokanService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sikeu.tagihan.read');
        $mahasiswa = $this->mobileService->resolveAuthenticatedMahasiswa($request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Data pembayaran migrasi dan tagihan tujuan berhasil dimuat.',
            'data' => $this->pencocokanService->studentOptions($mahasiswa->id),
        ]);
    }

    public function store(StorePencocokanPembayaranRequest $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.create');
        $mahasiswa = $this->mobileService->resolveAuthenticatedMahasiswa($request->user()->id);
        try {
            $match = $this->pencocokanService->submit(
                $mahasiswa->id,
                $request->user()->id,
                $request->validated(),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'pembayaran_id' => [$e->getMessage()],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Usulan pencocokan pembayaran berhasil dikirim dan menunggu persetujuan admin keuangan.',
            'data' => $match,
        ], 201);
    }
}
