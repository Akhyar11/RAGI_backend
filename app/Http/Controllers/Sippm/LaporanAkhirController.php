<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Services\Sippm\LaporanAkhirService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LaporanAkhirController extends Controller
{
    public function __construct(private LaporanAkhirService $laporanAkhirService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat Laporan Akhir.'
        );

        $paginator = $this->laporanAkhirService->getPaginatedLaporanAkhir($request->user(), $request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar Laporan Akhir berhasil dimuat.',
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

    public function show(Request $request, int $kontrakId): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat detail Laporan Akhir.'
        );

        $detail = $this->laporanAkhirService->getDetailForUser($kontrakId, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Detail lengkap penelitian/pengabdian dan Laporan Akhir berhasil dimuat.',
            'data' => $detail,
        ]);
    }

    public function upload(Request $request, int $kontrakId): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.kontrak.update', 'sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk mengunggah Laporan Akhir.'
        );

        $validated = $request->validate([
            'persentase_capaian' => 'required|integer|min:0|max:100',
            'catatan_lppm' => 'nullable|string|max:2000',
            'file_laporan' => 'nullable|file|mimes:pdf|max:20480',
            'file_logbook' => 'nullable|file|mimes:pdf|max:20480',
            'file_penggunaan_anggaran' => 'nullable|file|mimes:pdf|max:20480',
        ]);

        if (! $request->hasFile('file_laporan')) {
            $detail = $this->laporanAkhirService->getDetailForUser($kontrakId, $request->user());
            $hasExistingFile = (bool) $detail->laporan->firstWhere('jenis_laporan', 'akhir')?->file_laporan;
            if (! $hasExistingFile) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'File Laporan Akhir (PDF) wajib diunggah.',
                    'errors' => ['file_laporan' => ['File Laporan Akhir (PDF) wajib diunggah.']],
                ], 422);
            }
        }

        $laporan = $this->laporanAkhirService->uploadLaporanAkhir(
            $kontrakId,
            $request->user(),
            $validated,
            $request->file('file_laporan'),
            $request->file('file_logbook'),
            $request->file('file_penggunaan_anggaran')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan Akhir berhasil diunggah dan menunggu verifikasi UPPM/LPPM.',
            'data' => $laporan,
        ]);
    }

    public function verify(Request $request, int $kontrakId): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.kontrak.update', 'sippm.proposal.approve']),
            403,
            'Anda tidak memiliki hak akses untuk memverifikasi Laporan Akhir.'
        );

        $validated = $request->validate([
            'status_verifikasi' => 'required|in:disetujui,revisi',
            'catatan_lppm' => 'nullable|string|max:2000',
        ]);

        $laporan = $this->laporanAkhirService->verifyLaporanAkhir(
            $kontrakId,
            $validated['status_verifikasi'],
            $validated['catatan_lppm'] ?? null,
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => $validated['status_verifikasi'] === 'disetujui'
                ? 'Laporan Akhir disetujui. Status kegiatan dan kontrak diperbarui menjadi Selesai.'
                : 'Laporan Akhir dikembalikan untuk revisi.',
            'data' => $laporan,
        ]);
    }

    public function downloadFile(Request $request, int $kontrakId, string $type)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk mengunduh dokumen Laporan Akhir.'
        );

        if (! in_array($type, ['laporan', 'logbook', 'anggaran'], true)) {
            abort(404, 'Jenis dokumen tidak valid.');
        }

        $payload = $this->laporanAkhirService->getLaporanFilePayload($kontrakId, $type, $request->user());

        try {
            \App\Services\AuditLogService::record(
                module: 'SIPPM',
                action: 'export',
                tableName: 'sippm_laporan_kegiatan',
                recordId: $kontrakId,
                oldValues: null,
                newValues: ['dokumen' => $payload['filename'], 'type' => $type],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log download Laporan Akhir: '.$e->getMessage());
        }

        return response($payload['bytes'], 200, [
            'Content-Type' => $payload['mime'],
            'Content-Disposition' => 'inline; filename="'.$payload['filename'].'"',
        ]);
    }
}
