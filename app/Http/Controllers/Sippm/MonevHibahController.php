<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Services\Sippm\MonevHibahService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MonevHibahController extends Controller
{
    public function __construct(private MonevHibahService $monevService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.monev.read', 'sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat Monev Hibah.'
        );

        $paginator = $this->monevService->getPaginatedMonev($request->user(), $request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar Monev Hibah berhasil dimuat.',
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

    public function show(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.monev.read', 'sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat detail Monev Hibah.'
        );

        $monev = $this->monevService->findForUser($id, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Detail Monev Hibah berhasil dimuat.',
            'data' => $monev,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.monev.update', 'sippm.kontrak.update', 'sippm.kontrak.manage', 'sippm.proposal.approve']),
            403,
            'Anda tidak memiliki hak akses untuk mengubah instrumen Monev Hibah.'
        );

        $validated = $request->validate([
            'tanggal_pelaksanaan' => 'nullable|date',
            'bidang_keahlian' => 'nullable|string|max:255',
            'lokasi_jenis' => 'required|in:laboratorium,lapangan,lainnya',
            'lokasi_lainnya' => 'nullable|string|max:255',
            'nama_alamat_lokasi' => 'nullable|string',
            'cara_pemantauan' => 'required|in:kunjungan_laboratorium,peninjauan_lapangan,wawancara,lainnya',
            'cara_pemantauan_lainnya' => 'nullable|string|max:255',
            'capaian_tahapan' => 'required|in:persiapan,pelaksanaan,pengolahan_data,penulisan_laporan',
            'persentase_capaian' => 'required|integer|min:0|max:100',
            'kesesuaian_waktu' => 'required|boolean',
            'alasan_tidak_sesuai' => 'nullable|in:pencairan_terlambat,pemesanan_lama,sumber_data,lainnya',
            'alasan_lainnya' => 'nullable|string|max:255',
            'publikasi_ada' => 'required|boolean',
            'judul_artikel' => 'nullable|string',
            'nama_jurnal' => 'nullable|string|max:255',
            'nama_prosiding' => 'nullable|string|max:255',
            'tanggal_publikasi' => 'nullable|date',
            'potensi_hki' => 'required|in:hak_cipta,hak_paten,tidak_ada',
            'status_bahan_ajar' => 'required|in:direncanakan,digunakan,tidak_ada',
            'penilaian_umum' => 'required|string',
            'pemonev_nama' => 'nullable|string|max:255',
            'tanggal_monev' => 'nullable|date',
        ]);

        $updated = $this->monevService->updateMonev($id, $validated, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Instrumen Monev Hibah berhasil diperbarui dan PDF telah digenerate ulang.',
            'data' => $updated,
        ]);
    }

    public function downloadPdf(Request $request, int $id)
    {
        abort_unless(
            Gate::any(['sippm.monev.read', 'sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk mengunduh dokumen Monev Hibah.'
        );

        $payload = $this->monevService->getMonevPdfBytes($id, $request->user());

        try {
            \App\Services\AuditLogService::record(
                module: 'SIPPM',
                action: 'export',
                tableName: 'sippm_monev_hibah',
                recordId: $id,
                oldValues: null,
                newValues: ['dokumen' => $payload['filename']],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log download Monev PDF: '.$e->getMessage());
        }

        return response($payload['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$payload['filename'].'"',
        ]);
    }
}
