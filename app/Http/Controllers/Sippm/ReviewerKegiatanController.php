<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\Sippm\ReviewerKegiatan;
use App\Models\Sippm\ProposalKegiatan;
use App\Services\Sippm\ReviewerService;

class ReviewerKegiatanController extends Controller
{
    protected $reviewerService;

    public function __construct(ReviewerService $reviewerService)
    {
        $this->reviewerService = $reviewerService;
    }

    /**
     * Menampilkan daftar proposal pada halaman Evaluasi Reviewer
     * (otomatis terfilter per Program Studi bagi Admin SIPPM Prodi/Kaprodi).
     */
    public function indexProposals(Request $request)
    {
        abort_unless(
            Gate::any(['sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk melihat Evaluasi Reviewer.'
        );

        $result = $this->reviewerService->getReviewerProposals($request->user(), $request->all());
        $paginator = $result['paginator'];

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar proposal evaluasi reviewer berhasil dimuat.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'stage_counts' => $result['stage_counts'],
            'is_prodi_scoped' => $result['is_prodi_scoped'],
            'scoped_prodis' => $result['scoped_prodis'],
            'is_external_reviewer' => $result['is_external_reviewer'] ?? false,
            'external_reviewer' => $result['external_reviewer'] ?? null,
            'filters' => $result['filters'],
        ], 200);
    }

    /**
     * Tugaskan (plotting) proposal ke Reviewer Eksternal tertentu (dibagi per kelompok ilmu Sains / Soshum).
     */
    public function assignExternalReviewer(Request $request, int $proposalId)
    {
        abort_unless(
            Gate::any(['sippm.proposal.assign_reviewer', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk membagi/menugaskan Reviewer Eksternal.'
        );

        $proposal = ProposalKegiatan::findOrFail($proposalId);

        $validated = $request->validate([
            'reviewer_eksternal_id' => 'required|integer|exists:sippm_reviewer_eksternal,id',
            'kelompok_ilmu' => 'nullable|in:sains,soshum',
        ]);

        $updated = $this->reviewerService->assignExternalReviewer(
            $proposal,
            (int) $validated['reviewer_eksternal_id'],
            $validated['kelompok_ilmu'] ?? null,
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Proposal berhasil ditugaskan ke Reviewer Eksternal.',
            'data' => $updated,
        ], 200);
    }

    /**
     * Simpan evaluasi rubrik proposal pada halaman Evaluasi Reviewer.
     */
    public function evaluateProposal(Request $request, int $proposalId)
    {
        abort_unless(
            Gate::any(['sippm.reviewer.evaluate', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengevaluasi proposal.'
        );

        $proposal = ProposalKegiatan::findOrFail($proposalId);

        $isExternalOnly = $this->reviewerService->isExternalOnlyReviewer($request->user());
        if (! $isExternalOnly) {
            $scopedProdiIds = $request->user()?->getSippmScopedProdiIds();
            if ($scopedProdiIds !== null && ! $this->reviewerService->isUnscopedReviewer($request->user())) {
                if (! $proposal->program_studi_id || ! $scopedProdiIds->contains((int) $proposal->program_studi_id)) {
                    abort(403, 'Anda tidak memiliki izin mengevaluasi proposal di luar Program Studi binaan Anda.');
                }
            }
        }

        $validated = $request->validate([
            'stage' => 'nullable|in:kaprodi,tahap1,admin,eksternal',
            'scores' => 'nullable|array',
            'scores.*' => 'numeric|min:0|max:100',
            'catatan' => 'nullable|string|max:2000',
            'keputusan' => 'nullable|in:lanjut,revisi,ditolak',
            'kelompok_ilmu' => 'nullable|in:sains,soshum',
            'reviewer_eksternal_id' => 'nullable|integer|exists:sippm_reviewer_eksternal,id',
            'penilai_nama' => 'nullable|string|max:150',
        ]);

        $evaluation = $this->reviewerService->evaluateProposal($request->user(), $proposal, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Evaluasi proposal berhasil disimpan.',
            'data' => $evaluation,
        ], 200);
    }

    public function myAssignedProposals(Request $request)
    {
        Gate::authorize('sippm.reviewer.read');

        $reviewerPegawaiId = $request->input('reviewer_pegawai_id') ?? $request->user()?->pegawai_id;
        $perPage = min(100, $request->integer('per_page', 15));
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        $query = ReviewerKegiatan::with(['proposal.skema', 'proposal.ketuaPegawai', 'penilaian']);

        if ($reviewerPegawaiId) {
            $query->where('reviewer_pegawai_id', $reviewerPegawaiId);
        }

        $assigned = $query->orderBy('tgl_penugasan', $sortOrder)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar penugasan reviewer berhasil dimuat.',
            'data' => $assigned->items(),
            'meta' => [
                'current_page' => $assigned->currentPage(),
                'per_page' => $assigned->perPage(),
                'total' => $assigned->total(),
                'last_page' => $assigned->lastPage(),
            ],
        ], 200);
    }

    public function submitPenilaian(Request $request, $reviewerId)
    {
        Gate::authorize('sippm.reviewer.evaluate');

        $reviewer = ReviewerKegiatan::find($reviewerId);
        if (!$reviewer) {
            $reviewer = ReviewerKegiatan::where('proposal_id', $reviewerId)->firstOrFail();
        }

        // Normalize frontend aliases
        $input = $request->all();
        if (isset($input['skor_rab']) && !isset($input['skor_rencana_anggaran'])) {
            $input['skor_rencana_anggaran'] = $input['skor_rab'];
        }
        if (isset($input['catatan_reviewer']) && !isset($input['catatan_revisi'])) {
            $input['catatan_revisi'] = $input['catatan_reviewer'];
        }
        if (isset($input['rekomendasi'])) {
            if ($input['rekomendasi'] === 'terima') {
                $input['rekomendasi'] = 'diterima';
            } elseif ($input['rekomendasi'] === 'tolak') {
                $input['rekomendasi'] = 'ditolak';
            }
        }
        $request->merge($input);

        $validated = $request->validate([
            'skor_rekam_jejak' => 'required|numeric|min:0|max:100',
            'skor_substansi' => 'required|numeric|min:0|max:100',
            'skor_rencana_anggaran' => 'required|numeric|min:0|max:100',
            'skor_total' => 'nullable|numeric|min:0|max:100',
            'rekomendasi' => 'required|in:diterima,revisi,ditolak',
            'catatan_revisi' => 'nullable|string',
            'file_penilaian' => 'nullable|string',
            'rubrik_details' => 'nullable|array',
            'rubrik_details.*.rubrik_id' => 'required|exists:sippm_rubrik_indikator,id',
            'rubrik_details.*.skor' => 'required|numeric|min:0|max:100',
            'rubrik_details.*.catatan' => 'nullable|string',
        ]);

        $penilaian = $this->reviewerService->submitPenilaian($reviewer, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Penilaian reviewer berhasil disimpan.',
            'data' => $penilaian,
        ]);
    }

    public function finalizeDecision(Request $request, $proposalId)
    {
        Gate::authorize('sippm.proposal.finalize');

        $proposal = ProposalKegiatan::findOrFail($proposalId);

        $validated = $request->validate([
            'status' => 'required|in:lolos,ditolak,revisi',
            'anggaran_disetujui' => 'nullable|numeric|min:0',
        ]);

        $finalized = $this->reviewerService->finalizeProposal(
            $proposal, 
            $validated['status'], 
            $validated['anggaran_disetujui'] ?? null,
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Keputusan akhir LPPM berhasil disimpan.',
            'data' => $finalized,
        ]);
    }

    /**
     * Unduh / tampilkan file PDF Form Penilaian Usulan (khusus proposal yang telah disetujui LPPM).
     */
    public function downloadFormPenilaianPdf(Request $request, int $proposalId)
    {
        abort_unless(
            Gate::any(['sippm.proposal.read', 'sippm.reviewer.read', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengunduh Formulir Penilaian Usulan.'
        );

        $proposal = ProposalKegiatan::findOrFail($proposalId);
        abort_unless(
            app(\App\Services\Sippm\ProposalService::class)->canAccessProposal($request->user(), $proposal),
            403,
            'Anda tidak memiliki hak akses terhadap proposal ini.'
        );

        if (! in_array($proposal->status, ['lolos', 'disetujui_admin', 'approved'], true) && empty($proposal->file_form_penilaian_path)) {
            abort(404, 'Formulir Penilaian Usulan hanya tersedia setelah proposal disetujui oleh LPPM.');
        }

        $pdfBytes = $this->reviewerService->getFormPenilaianPdfBytes($proposal);
        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '_', $proposal->kode_proposal ?: 'proposal-'.$proposal->id);
        $filename = "Form_Penilaian_Usulan_{$safeCode}.pdf";

        try {
            \App\Services\AuditLogService::record(
                module: 'SIPPM',
                action: 'export',
                tableName: 'sippm_proposal_kegiatan',
                recordId: $proposal->id,
                oldValues: null,
                newValues: ['dokumen' => $filename],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log download Form Penilaian PDF: '.$e->getMessage());
        }

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
