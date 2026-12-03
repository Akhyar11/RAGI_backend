<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simpeg\PresensiPengajaranIndexRequest;
use App\Http\Requests\Simpeg\RevokePresensiPengajaranExceptionRequest;
use App\Http\Requests\Simpeg\StorePengecualianCetakRequest;
use App\Http\Requests\Simpeg\StorePresensiPengajaranExceptionRequest;
use App\Http\Requests\Simpeg\UpdatePresensiPengajaranCutoffRequest;
use App\Http\Requests\Simpeg\UpsertBebanMengajarRequest;
use App\Models\Simpeg\PresensiPengajaranException;
use App\Services\AuditLogService;
use App\Services\Simpeg\HonorariumPengajaranService;
use App\Services\Simpeg\PresensiPengajaranService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PresensiPengajaranController extends Controller
{
    public function __construct(
        private readonly PresensiPengajaranService $service,
        private readonly HonorariumPengajaranService $honorService
    ) {}

    public function index(PresensiPengajaranIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $rows = $this->service->report($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Monitoring presensi pengajaran berhasil dimuat.',
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'last_page' => $rows->lastPage(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
            ],
            'filters' => [
                'periode' => $filters['periode'] ?? null,
                'tanggal_awal' => $filters['tanggal_awal'] ?? null,
                'tanggal_akhir' => $filters['tanggal_akhir'] ?? null,
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'nama_lengkap',
                'sort_order' => $filters['sort_order'] ?? 'asc',
            ],
        ]);
    }

    public function cutoff(PresensiPengajaranIndexRequest $request): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.read');
        $period = $request->validated('periode');
        $cutoff = $this->service->cutoff($period);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaturan cut-off berhasil dimuat.',
            'data' => [
                'periode' => $period,
                'cutoff_at' => $cutoff?->cutoff_at?->toIso8601String(),
                'is_closed' => $cutoff !== null && now()->gte($cutoff->cutoff_at),
            ],
        ]);
    }

    public function updateCutoff(UpdatePresensiPengajaranCutoffRequest $request): JsonResponse
    {
        $cutoff = $this->service->saveCutoff(
            $request->validated('periode'),
            $request->validated('cutoff_at'),
            (int) $request->user()->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Cut-off presensi pengajaran berhasil disimpan.',
            'data' => [
                'periode' => $cutoff->periode,
                'cutoff_at' => $cutoff->cutoff_at?->toIso8601String(),
                'is_closed' => now()->gte($cutoff->cutoff_at),
            ],
        ]);
    }

    public function exceptions(PresensiPengajaranIndexRequest $request): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.read');
        $filters = $request->validated();
        $rows = $this->service->exceptions($filters['periode'], $filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar izin khusus berhasil dimuat.',
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'last_page' => $rows->lastPage(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
            ],
            'filters' => [
                'periode' => $filters['periode'],
                'search' => $filters['search'] ?? '',
            ],
        ]);
    }

    public function storeException(StorePresensiPengajaranExceptionRequest $request): JsonResponse
    {
        $exception = $this->service->grantException(
            $request->validated(),
            (int) $request->user()->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Izin khusus pengisian presensi berhasil diberikan.',
            'data' => $exception->load(['dosen:id,nama_lengkap,nidn,user_id', 'grantor:id,name']),
        ], 201);
    }

    public function revokeException(
        RevokePresensiPengajaranExceptionRequest $request,
        PresensiPengajaranException $exception
    ): JsonResponse {
        $updated = $this->service->revokeException(
            $exception,
            $request->validated('reason'),
            (int) $request->user()->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Izin khusus pengisian presensi berhasil dicabut.',
            'data' => $updated,
        ]);
    }

    public function bebanMengajar(Request $request): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.read');

        $paginator = $this->honorService->paginateBeban([
            'search' => $request->input('search'),
            'is_active' => $request->input('is_active'),
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi beban mengajar dosen berhasil dimuat.',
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

    public function storeBebanMengajar(UpsertBebanMengajarRequest $request): JsonResponse
    {
        $record = $this->honorService->upsertBeban($request->validated(), (int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi beban mengajar dosen berhasil disimpan.',
            'data' => $record,
        ], 201);
    }

    public function updateBebanMengajar(UpsertBebanMengajarRequest $request, int $id): JsonResponse
    {
        $record = $this->honorService->upsertBeban($request->validated(), (int) $request->user()->id, $id);

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi beban mengajar dosen berhasil diperbarui.',
            'data' => $record,
        ]);
    }

    public function destroyBebanMengajar(Request $request, int $id): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.manage');
        $this->honorService->deleteBeban($id, (int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi beban mengajar dosen berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function pengecualianCetak(Request $request): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.read');

        $paginator = $this->honorService->paginatePengecualian([
            'tahun_akademik_id' => $request->input('tahun_akademik_id'),
            'program_studi_id' => $request->input('program_studi_id'),
            'search' => $request->input('search'),
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar kelas dikecualikan berhasil dimuat.',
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

    public function storePengecualianCetak(StorePengecualianCetakRequest $request): JsonResponse
    {
        $record = $this->honorService->createPengecualian($request->validated(), (int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Aturan pengecualian kelas berhasil ditambahkan.',
            'data' => $record,
        ], 201);
    }

    public function destroyPengecualianCetak(Request $request, int $id): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.manage');
        $this->honorService->deletePengecualian($id, (int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Aturan pengecualian kelas berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function honorariumRekap(Request $request): JsonResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.read');

        [$tanggalAwal, $tanggalAkhir] = $this->resolveDateRange($request);
        $dosenId = $request->filled('dosen_id') ? (int) $request->input('dosen_id') : null;
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;

        $rows = $this->honorService->hitungRekap($tanggalAwal, $tanggalAkhir, $dosenId, $search);

        return response()->json([
            'status' => 'success',
            'message' => 'Rekap kalkulasi honorarium mengajar berhasil dimuat.',
            'data' => $rows,
            'filters' => [
                'tanggal_awal' => $tanggalAwal,
                'tanggal_akhir' => $tanggalAkhir,
                'dosen_id' => $dosenId,
                'search' => $search,
            ],
        ]);
    }

    public function honorariumExport(Request $request): BinaryFileResponse
    {
        Gate::authorize('simpeg.presensi.pengajaran.read');

        [$tanggalAwal, $tanggalAkhir] = $this->resolveDateRange($request);
        $dosenId = $request->filled('dosen_id') ? (int) $request->input('dosen_id') : null;
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;

        $file = $this->honorService->buildHonorariumXlsx($tanggalAwal, $tanggalAkhir, $dosenId, $search);

        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: 'export',
                tableName: 'simpeg_beban_mengajar_dosen',
                recordId: $dosenId,
                oldValues: null,
                newValues: [
                    'tanggal_awal' => $tanggalAwal,
                    'tanggal_akhir' => $tanggalAkhir,
                    'filename' => $file['filename'],
                ],
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log export honorarium mengajar: ' . $e->getMessage());
        }

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request): array
    {
        if ($request->filled('tanggal_awal') || $request->filled('tanggal_akhir')) {
            $start = $request->filled('tanggal_awal')
                ? Carbon::parse((string) $request->input('tanggal_awal'))->toDateString()
                : Carbon::parse((string) $request->input('tanggal_akhir'))->startOfMonth()->toDateString();
            $end = $request->filled('tanggal_akhir')
                ? Carbon::parse((string) $request->input('tanggal_akhir'))->toDateString()
                : Carbon::parse($start)->endOfMonth()->toDateString();

            return [$start, $end];
        }

        $periode = $request->filled('periode') ? (string) $request->input('periode') : now()->format('Y-m');
        $base = Carbon::createFromFormat('Y-m', $periode)->startOfMonth();

        return [$base->toDateString(), $base->copy()->endOfMonth()->toDateString()];
    }
}
