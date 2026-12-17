<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\KontrakKegiatan;
use App\Services\Sippm\KontrakMonevService;

class KontrakMonevController extends Controller
{
    protected $kontrakMonevService;

    public function __construct(KontrakMonevService $kontrakMonevService)
    {
        $this->kontrakMonevService = $kontrakMonevService;
    }

    public function indexKontrak(Request $request)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat kontrak.'
        );

        $kontrak = $this->kontrakMonevService->getPaginatedKontrak($request->user(), $request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar kontrak kegiatan berhasil dimuat.',
            'data' => $kontrak->items(),
            'meta' => [
                'current_page' => $kontrak->currentPage(),
                'per_page' => $kontrak->perPage(),
                'total' => $kontrak->total(),
                'last_page' => $kontrak->lastPage(),
                'from' => $kontrak->firstItem(),
                'to' => $kontrak->lastItem(),
            ],
        ], 200);
    }

    public function downloadKontrakPdf(Request $request, int $kontrakId)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat kontrak.'
        );

        $kontrak = KontrakKegiatan::with('proposal')->findOrFail($kontrakId);
        if ($kontrak->proposal) {
            abort_unless(
                app(\App\Services\Sippm\ProposalService::class)->canAccessProposal($request->user(), $kontrak->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap kontrak ini.'
            );
        }

        $pdfBytes = $this->kontrakMonevService->getKontrakPdfBytes($kontrak);
        $safeNo = preg_replace('/[^A-Za-z0-9\-_]/', '_', $kontrak->nomor_kontrak ?: 'kontrak-'.$kontrak->id);
        $filename = "Surat_Perjanjian_Kontrak_{$safeNo}.pdf";
        $this->recordExportAudit($request, $kontrak->id, $filename);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    public function downloadScanKontrak(Request $request, int $kontrakId)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.read', 'sippm.proposal.read']),
            403,
            'Anda tidak memiliki hak akses untuk melihat scan kontrak.'
        );

        $kontrak = KontrakKegiatan::with('proposal')->findOrFail($kontrakId);
        if ($kontrak->proposal) {
            abort_unless(
                app(\App\Services\Sippm\ProposalService::class)->canAccessProposal($request->user(), $kontrak->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap scan kontrak ini.'
            );
        }

        $payload = $this->kontrakMonevService->getScanKontrakPayload($kontrak);
        $this->recordExportAudit($request, $kontrak->id, $payload['filename']);

        return response($payload['bytes'], 200, [
            'Content-Type' => $payload['mime'],
            'Content-Disposition' => 'inline; filename="'.$payload['filename'].'"',
        ]);
    }

    private function recordExportAudit(Request $request, int $kontrakId, string $filename): void
    {
        try {
            \App\Services\AuditLogService::record(
                module: 'SIPPM',
                action: 'export',
                tableName: 'sippm_kontrak_kegiatan',
                recordId: $kontrakId,
                oldValues: null,
                newValues: ['dokumen' => $filename],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log download dokumen kontrak: '.$e->getMessage());
        }
    }

    public function storeKontrak(Request $request, $proposalId)
    {
        Gate::authorize('sippm.kontrak.create');

        $proposal = ProposalKegiatan::findOrFail($proposalId);

        if ($request->has('nominal_dana') && !$request->has('dana_disetujui')) {
            $request->merge(['dana_disetujui' => $request->input('nominal_dana')]);
        }

        $validated = $request->validate([
            'nomor_kontrak' => 'nullable|string|max:100',
            'dana_disetujui' => 'nullable|numeric|min:0',
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date|after:tgl_mulai',
            'file_kontrak' => 'nullable|string',
        ]);

        $kontrak = $this->kontrakMonevService->createKontrak($proposal, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Kontrak SPK berhasil diterbitkan.',
            'data' => $kontrak,
        ], 201);
    }

    public function requestPencairan(Request $request, $kontrakId)
    {
        Gate::authorize('sippm.pencairan.request');

        $kontrak = KontrakKegiatan::findOrFail($kontrakId);

        if ($request->has('termin') && !$request->has('termin_ke')) {
            $request->merge(['termin_ke' => (int) $request->input('termin')]);
        }
        if ($request->has('nominal') && !$request->has('persen_pencairan')) {
            $dana = (float) ($kontrak->dana_disetujui ?: 1);
            $persen = min(100, max(1, round(((float) $request->input('nominal') / $dana) * 100, 2)));
            $request->merge(['persen_pencairan' => $persen]);
        }

        $validated = $request->validate([
            'termin_ke' => 'required|integer|min:1',
            'persen_pencairan' => 'required|numeric|min:1|max:100',
        ]);

        $pencairan = $this->kontrakMonevService->requestPencairan(
            $kontrak,
            $validated['termin_ke'],
            $validated['persen_pencairan']
        );

        // Auto-integrate to SIKEU Accounting & Pemasukan Kampus
        $sikeuIntegration = null;
        try {
            $sippmSikeuService = app(\App\Services\Sikeu\SippmSikeuService::class);
            $sikeuIntegration = $sippmSikeuService->recordHibahDisbursement($kontrak, $pencairan);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning("SIKEU Integration Warning on SIPPM Pencairan: " . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan pencairan dana termin berhasil dikirim dan dicatat di SIKEU.',
            'data' => $pencairan,
            'sikeu_integration' => $sikeuIntegration,
        ], 201);
    }

    public function submitLaporan(Request $request, $kontrakId)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.update', 'sippm.proposal.update']),
            403,
            'Anda tidak memiliki hak akses untuk mengunggah laporan kegiatan.'
        );

        $kontrak = KontrakKegiatan::with('proposal')->findOrFail($kontrakId);
        if ($kontrak->proposal) {
            abort_unless(
                app(\App\Services\Sippm\ProposalService::class)->canAccessProposal($request->user(), $kontrak->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap kontrak ini.'
            );
        }

        $validated = $request->validate([
            'jenis_laporan' => 'required|in:kemajuan,akhir',
            'file_laporan' => 'required|string',
            'file_logbook' => 'nullable|string',
            'file_penggunaan_anggaran' => 'nullable|string',
            'persentase_capaian' => 'nullable|integer|min:0|max:100',
        ]);

        $laporan = $this->kontrakMonevService->submitLaporan(
            $kontrak,
            $validated['jenis_laporan'],
            $validated
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan berhasil diunggah.',
            'data' => $laporan,
        ]);
    }

    public function uploadSpkTtdBasah(Request $request, $kontrakId)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.update', 'sippm.proposal.update']),
            403,
            'Anda tidak memiliki hak akses untuk mengunggah scan kontrak.'
        );

        $kontrak = KontrakKegiatan::with('proposal')->findOrFail($kontrakId);
        if ($kontrak->proposal) {
            abort_unless(
                app(\App\Services\Sippm\ProposalService::class)->canAccessProposal($request->user(), $kontrak->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap kontrak ini.'
            );
        }

        $uploadedFile = $request->file('file_scan') ?? $request->file('file_spk_ttd') ?? $request->file('file');
        if ($uploadedFile) {
            $request->validate([
                'file_scan' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
                'file_spk_ttd' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
                'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            ]);
            $updated = $this->kontrakMonevService->uploadSpkTtdBasah($kontrak, $uploadedFile);
        } else {
            $validated = $request->validate([
                'file_spk_ttd' => 'required|string',
            ]);
            $updated = $this->kontrakMonevService->uploadSpkTtdBasah($kontrak, $validated['file_spk_ttd']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Scan dokumen kontrak berhasil diunggah.',
            'data' => $updated,
        ]);
    }

    public function approveSpk(Request $request, $kontrakId)
    {
        Gate::authorize('sippm.kontrak.update');

        $kontrak = KontrakKegiatan::findOrFail($kontrakId);

        $validated = $request->validate([
            'catatan' => 'nullable|string',
        ]);

        $pencairan = $this->kontrakMonevService->approveSpkDokumen($kontrak, $validated['catatan'] ?? null);

        return response()->json([
            'status' => 'success',
            'message' => 'Dokumen SPK telah disetujui Admin SIPPM. Status Termin 1 diperbarui menjadi Waiting to Disburse.',
            'data' => $pencairan,
        ]);
    }

    public function uploadResiSikeu(Request $request, $pencairanId)
    {
        Gate::authorize('sippm.pencairan.verify');

        $validated = $request->validate([
            'bukti_transfer' => 'required|string',
        ]);

        $pencairan = $this->kontrakMonevService->uploadResiSikeu((int) $pencairanId, $validated['bukti_transfer']);

        return response()->json([
            'status' => 'success',
            'message' => 'Bukti resi transfer SIKEU berhasil diunggah. Status Termin 1 diperbarui menjadi Already Disburse.',
            'data' => $pencairan,
        ]);
    }

    public function downloadBuktiTransfer(Request $request, int $pencairanId)
    {
        abort_unless(
            Gate::any(['sippm.pencairan.read', 'sippm.kontrak.read', 'sippm.proposal.read', 'sippm.pencairan.verify']),
            403,
            'Anda tidak memiliki hak akses untuk melihat bukti pembayaran pencairan dana.'
        );

        $pencairan = \App\Models\Sippm\PencairanDanaHibah::with(['kontrak.proposal', 'sikeuPengajuan'])
            ->findOrFail($pencairanId);

        if ($pencairan->kontrak?->proposal) {
            abort_unless(
                app(\App\Services\Sippm\ProposalService::class)->canAccessProposal($request->user(), $pencairan->kontrak->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap bukti pembayaran ini.'
            );
        }

        $payload = $this->kontrakMonevService->getBuktiTransferPayload($pencairan);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        try {
            \App\Services\AuditLogService::record(
                module: 'SIPPM',
                action: 'export',
                tableName: 'sippm_pencairan_dana_hibah',
                recordId: $pencairan->id,
                oldValues: null,
                newValues: ['dokumen' => $payload['filename'], 'termin_ke' => $pencairan->termin_ke],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log download bukti pembayaran SIPPM: '.$e->getMessage());
        }

        return response($payload['bytes'], 200, [
            'Content-Type' => $payload['mime'],
            'Content-Disposition' => $disposition.'; filename="'.$payload['filename'].'"',
        ]);
    }

    public function indexPencairan(Request $request)
    {
        abort_unless(
            Gate::any(['sippm.pencairan.read', 'sippm.kontrak.read', 'sippm.proposal.read', 'sippm.pencairan.verify']),
            403,
            'Anda tidak memiliki hak akses untuk melihat pencairan dana.'
        );

        $paginator = $this->kontrakMonevService->getPencairanContracts($request->user(), $request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pencairan dana hibah berhasil dimuat.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ], 200);
    }

    public function kirimBundlePencairan(Request $request)
    {
        abort_unless(
            Gate::any(['sippm.kontrak.update', 'sippm.pencairan.verify', 'sippm.proposal.finalize']),
            403,
            'Anda tidak memiliki hak akses untuk mengajukan pencairan dana ke SIKEU.'
        );

        $validated = $request->validate([
            'catatan_bundle' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.kontrak_id' => 'required|integer|exists:sippm_kontrak_kegiatan,id',
            'items.*.termin_ke' => 'required|integer|in:1,2',
            'items.*.nominal' => 'required|numeric|min:1',
            'items.*.persen_pencairan' => 'nullable|numeric|min:1|max:100',
            'items.*.catatan' => 'nullable|string|max:500',
        ]);

        $bundles = $this->kontrakMonevService->kirimBundleKeSikeu(
            $validated['items'],
            $request->user(),
            $validated['catatan_bundle'] ?? null
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan pencairan dana berhasil dikirim ke SIKEU (Tab Hibah Internal SIPPM) dalam '
                .count($bundles).' bundle periode.',
            'data' => $bundles,
        ], 201);
    }
}

