<?php

namespace App\Http\Controllers\API\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\BatchPencocokanPembayaranRequest;
use App\Http\Requests\Sikeu\BatchRejectPencocokanPembayaranRequest;
use App\Services\Sikeu\PencocokanPembayaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PencocokanPembayaranController extends Controller
{
    public function __construct(private PencocokanPembayaranService $pencocokanService) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'sort_by' => ['nullable', Rule::in(['created_at', 'status', 'diputuskan_pada'])],
            'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $paginator = $this->pencocokanService->adminIndex($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar usulan pencocokan pembayaran berhasil dimuat.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'sort_by' => $filters['sort_by'] ?? 'created_at',
                'sort_order' => $filters['sort_order'] ?? 'desc',
            ],
        ]);
    }

    public function batchApprove(BatchPencocokanPembayaranRequest $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');
        $validated = $request->validated();
        $results = $this->pencocokanService->decideBatch(
            $validated['request_ids'],
            $request->user()->id,
            true,
            $validated['catatan_keputusan'] ?? null,
        );

        return $this->batchResponse($results, 'Proses persetujuan batch selesai.');
    }

    public function batchReject(BatchRejectPencocokanPembayaranRequest $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');
        $validated = $request->validated();
        $results = $this->pencocokanService->decideBatch(
            $validated['request_ids'],
            $request->user()->id,
            false,
            $validated['catatan_keputusan'],
        );

        return $this->batchResponse($results, 'Proses penolakan batch selesai.');
    }

    public function studentOptions(Request $request, int $mahasiswaId): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi tagihan dan pembayaran mahasiswa berhasil dimuat.',
            'data' => $this->pencocokanService->studentOptions($mahasiswaId, $request->boolean('is_calon')),
        ]);
    }

    public function directReconcile(Request $request): JsonResponse
    {
        Gate::authorize('sikeu.pembayaran.reconcile');

        $validated = $request->validate([
            'is_calon' => ['sometimes', 'boolean'],
            'mahasiswa_id' => ['required', 'integer', Rule::when(
                !$request->boolean('is_calon'),
                ['exists:siakad_mahasiswa,id'],
                ['exists:spmb_pendaftaran_calon_mhs,id'],
            )],
            'tagihan_id' => ['required', 'integer', 'exists:sikeu_tagihan_mahasiswa,id'],
            'pembayaran_id' => ['nullable', 'integer', 'required_without:pembayaran_ids', 'exists:sikeu_pembayaran,id'],
            'pembayaran_ids' => ['nullable', 'array', 'min:1', 'max:50', 'required_without:pembayaran_id'],
            'pembayaran_ids.*' => ['integer', 'distinct', 'exists:sikeu_pembayaran,id'],
            'catatan_keputusan' => ['nullable', 'string', 'max:500'],
        ]);

        $isCalon = $request->boolean('is_calon');
        $adminId = $request->user()->id;
        $paymentIds = ! empty($validated['pembayaran_ids'])
            ? array_values(array_unique(array_map('intval', $validated['pembayaran_ids'])))
            : [(int) $validated['pembayaran_id']];
        $alasan = trim((string) ($validated['catatan_keputusan'] ?? '')) ?: 'Koreksi langsung oleh Admin Keuangan';
        $catatanKeputusan = trim((string) ($validated['catatan_keputusan'] ?? '')) ?: 'Disetujui langsung oleh Admin Keuangan';

        $targetDetails = \App\Models\Sikeu\DetailTagihan::query()
            ->where('tagihan_id', (int) $validated['tagihan_id'])
            ->orderBy('id')
            ->get(['id', 'nominal', 'terbayar']);

        if ($targetDetails->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tagihan tujuan belum memiliki rincian komponen biaya sehingga tidak dapat dicocokkan.',
                'errors' => [
                    'tagihan_id' => ['Tagihan tujuan belum memiliki rincian komponen biaya sehingga tidak dapat dicocokkan.'],
                ],
            ], 422);
        }

        $targetDetailIds = $targetDetails->pluck('id')->map(fn ($id) => (int) $id)->all();

        $auditPayloads = [];
        try {
            $records = \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $isCalon, $adminId, $paymentIds, $targetDetailIds, $alasan, $catatanKeputusan, &$auditPayloads) {
                $approved = [];
                foreach ($paymentIds as $paymentId) {
                    $submitted = $this->pencocokanService->submit(
                        (int) $validated['mahasiswa_id'],
                        $adminId,
                        [
                            'pembayaran_id' => $paymentId,
                            'to_detail_tagihan_id' => $targetDetailIds[0],
                            'to_detail_tagihan_ids' => $targetDetailIds,
                            'alasan' => $alasan,
                        ],
                        $isCalon,
                    );

                    $oldValues = $submitted->getOriginal();
                    $approvedRecord = $this->pencocokanService->approve(
                        $submitted->id,
                        $adminId,
                        $catatanKeputusan,
                    );
                    $newValues = $approvedRecord->getChanges();
                    $auditPayloads[] = [
                        'record' => $approvedRecord,
                        'oldValues' => array_intersect_key($oldValues, $newValues),
                        'newValues' => $newValues,
                    ];

                    $approved[] = $approvedRecord;
                }

                return $approved;
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'errors' => [
                    'pembayaran_id' => [$e->getMessage()],
                ],
            ], 422);
        }

        $record = $records[0];
        foreach ($auditPayloads as $audit) {
            try {
                \App\Services\AuditLogService::record(
                    action: 'sikeu.pembayaran.direct_reconcile',
                    module: 'sikeu',
                    tableName: $audit['record']->getTable(),
                    recordId: $audit['record']->id,
                    oldValues: $audit['oldValues'],
                    newValues: $audit['newValues'],
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit koreksi pencocokan pembayaran: ' . $e->getMessage());
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Koreksi pencocokan pembayaran berhasil diterapkan langsung.',
            'data' => [
                'id' => $record->id,
                'status' => $record->status,
                'count' => count($records),
                'request_ids' => array_map(fn ($r) => $r->id, $records),
            ],
        ], 201);
    }

    private function batchResponse(array $results, string $message): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => [
                'results' => $results,
                'succeeded' => collect($results)->where('status', 'success')->count(),
                'failed' => collect($results)->where('status', 'error')->count(),
            ],
        ]);
    }
}
