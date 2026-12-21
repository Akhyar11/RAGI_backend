<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Models\Sippm\PengumumanHibah;
use App\Services\Sippm\PengumumanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class PengumumanSippmController extends Controller
{
    public function __construct(private PengumumanService $pengumumanService) {}

    /**
     * Daftar proposal yang sudah disetujui tahap 1 & tahap 2 (otomatis tampil di Pengumuman Hibah Internal).
     */
    public function lolosProposals(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.read', 'sippm.pengumuman.manage', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $paginator = $this->pengumumanService->getLolosProposals($request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar proposal lolos evaluasi berhasil dimuat.',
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

    /**
     * Ubah anggaran disetujui proposal lolos sebelum dokumen Pengumuman Hibah dibuat.
     */
    public function updateLolosProposalAnggaran(Request $request, int $proposalId): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.create', 'sippm.pengumuman.update', 'sippm.pengumuman.manage', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengubah anggaran disetujui.'
        );

        $validated = $request->validate([
            'anggaran_disetujui' => 'required|numeric|min:0',
        ]);

        $proposal = \App\Models\Sippm\ProposalKegiatan::findOrFail($proposalId);
        $updated = $this->pengumumanService->updateProposalAnggaranDisetujui(
            $proposal,
            (float) $validated['anggaran_disetujui'],
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Anggaran disetujui berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Get active published announcement for lecturers.
     */
    public function getActive(): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.read', 'sippm.proposal.read', 'sippm.dashboard.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat pengumuman aktif.'
        );

        $active = $this->pengumumanService->getActiveAnnouncement();

        return response()->json([
            'status' => 'success',
            'message' => 'Active announcement retrieved successfully',
            'data' => $active,
        ]);
    }

    /**
     * Get all announcements list for admin.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat daftar pengumuman.'
        );

        $list = $this->pengumumanService->getAnnouncementsList($request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Announcements list retrieved successfully',
            'data' => $list,
        ]);
    }

    /**
     * Terbitkan Pengumuman Proposal Lolos secara langsung dengan inputan ringkas & generate file PDF.
     */
    public function publishLolos(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.create', 'sippm.pengumuman.manage', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menerbitkan pengumuman.'
        );

        $validated = $request->validate([
            'nomor_surat' => 'required|string|max:100',
            'tgl_surat' => 'required|date',
            'hal_surat' => 'nullable|string|max:255',
            'tahun_anggaran' => 'nullable|string|max:20',
            'periode_id' => 'nullable|exists:sippm_periode_hibah,id',
            'program_studi_id' => 'nullable|exists:siakad_program_studi,id',
            'jenis_kegiatan' => 'nullable|in:penelitian,pengabdian',
            'tgl_batas_revisi' => 'nullable|date',
            'nama_direktur' => 'required|string|max:150',
            'nik_direktur' => 'nullable|string|max:50',
            'nama_ketua_uppm' => 'required|string|max:150',
            'nik_ketua_uppm' => 'nullable|string|max:50',
            'tujuan_yth' => 'nullable|string|max:255',
            'proposal_ids' => 'nullable|array',
            'proposal_ids.*' => 'integer|exists:sippm_proposal_kegiatan,id',
        ]);

        $published = $this->pengumumanService->createAndPublishLolos($validated, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Pengumuman Proposal Lolos berhasil diterbitkan dan file PDF berhasil dibuat.',
            'data' => $published,
        ], 201);
    }

    /**
     * Create a new draft announcement.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.create', 'sippm.pengumuman.manage', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk membuat pengumuman hibah.'
        );

        $validator = Validator::make($request->all(), [
            'periode_id' => 'nullable|exists:sippm_periode_hibah,id',
            'jenis_pengumuman' => 'nullable|in:penerimaan,hasil_lolos',
            'program_studi_id' => 'nullable|exists:siakad_program_studi,id',
            'jenis_kegiatan' => 'nullable|in:penelitian,pengabdian',
            'nomor_surat' => 'required|string|max:100',
            'tgl_surat' => 'required|date',
            'hal_surat' => 'nullable|string|max:255',
            'tahun_anggaran' => 'required|string|max:20',
            'tgl_buka_proposal' => 'required|date',
            'tgl_tutup_proposal' => 'required|date|after_or_equal:tgl_buka_proposal',
            'tgl_batas_revisi' => 'nullable|date',
            'nama_ketua_uppm' => 'required|string|max:150',
            'nik_ketua_uppm' => 'nullable|string|max:50',
            'nama_direktur' => 'required|string|max:150',
            'nik_direktur' => 'nullable|string|max:50',
            'kualifikasi_dosen' => 'nullable|string',
            'kategori_pendanaan' => 'nullable|string',
            'lampiran_jadwal' => 'nullable|array',
            'lampiran_proposal_ids' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pengumuman = $this->pengumumanService->createDraft($validator->validated(), $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Draft pengumuman hibah berhasil dibuat',
            'data' => $pengumuman,
        ], 201);
    }

    /**
     * Upload signed scanned PDF document.
     */
    public function uploadSigned(Request $request, $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.update', 'sippm.pengumuman.create', 'sippm.pengumuman.manage', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengunggah dokumen pengumuman.'
        );

        $pengumuman = PengumumanHibah::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'file_signed_pdf' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240', // max 10MB
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $updated = $this->pengumumanService->uploadSignedDocument($pengumuman, $request->file('file_signed_pdf'));

        return response()->json([
            'status' => 'success',
            'message' => 'Scan dokumen TTD basah berhasil diunggah',
            'data' => $updated,
        ]);
    }

    /**
     * Upload proposal template files.
     */
    public function uploadTemplate(Request $request, $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.update', 'sippm.pengumuman.create', 'sippm.pengumuman.manage', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengunggah template pengumuman.'
        );

        $pengumuman = PengumumanHibah::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'type' => 'required|in:mitra_indo,mitra_intl',
            'file_template' => 'required|file|mimes:doc,docx,pdf|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $updated = $this->pengumumanService->uploadProposalTemplate(
            $pengumuman,
            $request->input('type'),
            $request->file('file_template')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'File template proposal berhasil diunggah',
            'data' => $updated,
        ]);
    }

    /**
     * Publish announcement & generate file pengumuman proposal lolos.
     */
    public function publish($id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.publish', 'sippm.pengumuman.update', 'sippm.pengumuman.manage', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk menerbitkan pengumuman.'
        );

        $pengumuman = PengumumanHibah::findOrFail($id);

        if ($pengumuman->jenis_pengumuman !== 'hasil_lolos' && ! $pengumuman->file_signed_pdf_path && $pengumuman->status !== 'pending_scan') {
            return response()->json([
                'status' => 'error',
                'message' => 'Silakan unggah scan surat ber-TTD basah terlebih dahulu sebelum mempublish pengumuman penerimaan.',
            ], 400);
        }

        $published = $this->pengumumanService->publishAnnouncement($pengumuman);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengumuman berhasil diterbitkan dan file pengumuman proposal lolos berhasil dibuat!',
            'data' => $published,
        ]);
    }

    /**
     * Unduh / preview PDF Pengumuman Proposal Lolos.
     */
    public function streamLolosPdf(Request $request, int $id)
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.read', 'sippm.pengumuman.manage', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses.'
        );

        $pengumuman = PengumumanHibah::findOrFail($id);
        $pdfBytes = $this->pengumumanService->getLolosPdfBytes($pengumuman);
        $safeNomor = preg_replace('/[^A-Za-z0-9\-_]/', '_', $pengumuman->nomor_surat ?: 'pengumuman-'.$pengumuman->id);
        $filename = "Pengumuman_Proposal_Lolos_{$safeNomor}.pdf";

        try {
            \App\Services\AuditLogService::record(
                module: 'SIPPM',
                action: 'export',
                tableName: 'sippm_pengumuman_hibah',
                recordId: $pengumuman->id,
                oldValues: null,
                newValues: ['dokumen' => $filename],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log download Pengumuman Lolos PDF: '.$e->getMessage());
        }

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Render printable HTML layout matching exact letter image.
     */
    public function renderDraftHtml($id)
    {
        abort_unless(
            Gate::any(['sippm.pengumuman.read', 'sippm.pengumuman.manage', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat draf pengumuman.'
        );

        $p = PengumumanHibah::findOrFail($id);

        $tglFormatted = \Carbon\Carbon::parse($p->tgl_surat)->locale('id')->isoFormat('D MMMM YYYY');

        $kopPath = public_path('images/kop_surat_kampus.png');
        $kopSuratBase64 = file_exists($kopPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($kopPath))
            : asset('images/kop_surat_kampus.png');

        return response()->view('pdf.pengumuman_draft', [
            'p' => $p,
            'tglFormatted' => $tglFormatted,
            'kopSuratBase64' => $kopSuratBase64,
        ]);
    }
}
