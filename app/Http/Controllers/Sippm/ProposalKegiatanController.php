<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreProposalKegiatanRequest;
use App\Http\Requests\Sippm\UpdateProposalKegiatanRequest;
use App\Models\Sippm\LogbookKegiatan;
use App\Models\Sippm\ProposalKegiatan;
use App\Services\Sippm\ProposalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProposalKegiatanController extends Controller
{
    public function __construct(private ProposalService $proposalService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        $proposals = $this->proposalService->getPaginatedProposals($request->user(), $request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar proposal berhasil diambil.',
            'data' => $proposals->items(),
            'meta' => [
                'current_page' => $proposals->currentPage(),
                'per_page' => $proposals->perPage(),
                'total' => $proposals->total(),
                'last_page' => $proposals->lastPage(),
                'from' => $proposals->firstItem(),
                'to' => $proposals->lastItem(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        $proposal = ProposalKegiatan::with($this->proposalService->detailRelations())->findOrFail($id);

        if (! $this->proposalService->canAccessProposal($request->user(), $proposal)) {
            abort(403, 'Anda tidak memiliki akses untuk melihat proposal ini.');
        }

        return response()->json([
            'status' => 'success',
            'data' => $proposal,
        ]);
    }

    public function store(StoreProposalKegiatanRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (! $this->proposalService->isLppmAdmin($request->user())) {
            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($request->user());
            if (! $ownPegawaiId) {
                abort(403, 'Akun Anda belum tertaut dengan data pegawai SIMPEG.');
            }
            if ((int) ($validated['ketua_pegawai_id'] ?? 0) !== $ownPegawaiId) {
                abort(403, 'Anda hanya dapat mengajukan proposal atas nama Anda sendiri sebagai ketua pengusul.');
            }
        }

        $proposal = $this->proposalService->createProposal(
            $validated,
            $request->file('file_proposal'),
            $request->file('anggota_ktm_files', []),
            $request->file('mitra_surat_permintaan_files', []),
            $request->file('mitra_surat_pernyataan_files', [])
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Proposal berhasil didaftarkan.',
            'data' => $proposal,
        ], 201);
    }

    public function update(UpdateProposalKegiatanRequest $request, int $id): JsonResponse
    {
        $proposal = ProposalKegiatan::findOrFail($id);

        if (! $this->proposalService->isLppmAdmin($request->user())) {
            $pegawaiId = $this->proposalService->resolveUserPegawaiId($request->user());
            if ((int) $proposal->ketua_pegawai_id !== $pegawaiId && ! $proposal->anggota()->where('pegawai_id', $pegawaiId)->exists()) {
                abort(403, 'Anda tidak memiliki hak untuk mengubah proposal ini.');
            }
            if (! in_array($proposal->status, ['draft', 'revisi', 'revision'], true)) {
                abort(422, 'Proposal yang sudah diajukan tidak dapat diubah.');
            }
        }

        $updated = $this->proposalService->updateProposal(
            $proposal,
            $request->validated(),
            $request->file('file_proposal'),
            $request->file('anggota_ktm_files', []),
            $request->file('mitra_surat_permintaan_files', []),
            $request->file('mitra_surat_pernyataan_files', [])
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Data proposal berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.proposal.delete');

        $proposal = ProposalKegiatan::findOrFail($id);

        if (! $this->proposalService->isLppmAdmin($request->user())) {
            $pegawaiId = $this->proposalService->resolveUserPegawaiId($request->user());
            if ((int) $proposal->ketua_pegawai_id !== $pegawaiId) {
                abort(403, 'Hanya ketua pengusul atau admin LPPM yang dapat menghapus draf proposal.');
            }
            if ($proposal->status !== 'draft') {
                abort(422, 'Hanya proposal berstatus draft yang dapat dihapus.');
            }
        }

        $this->proposalService->deleteProposal($proposal);

        return response()->json([
            'status' => 'success',
            'message' => 'Proposal berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.proposal.submit']),
            403,
            'Anda tidak memiliki hak akses untuk mengajukan proposal.'
        );

        $proposal = ProposalKegiatan::findOrFail($id);
        if (! $this->proposalService->canAccessProposal($request->user(), $proposal)) {
            abort(403, 'Anda tidak memiliki hak untuk mengajukan proposal ini.');
        }

        if (! $this->proposalService->isLppmAdmin($request->user())) {
            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($request->user());
            if ((int) $proposal->ketua_pegawai_id !== $ownPegawaiId && ! $this->proposalService->isProdiReviewerAdmin($request->user())) {
                abort(403, 'Hanya ketua pengusul yang dapat mengirimkan proposal ke LPPM.');
            }
        }

        $submitted = $this->proposalService->submitProposal($proposal);

        return response()->json([
            'status' => 'success',
            'message' => 'Proposal resmi diajukan ke LPPM.',
            'data' => $submitted,
        ]);
    }

    public function assignReviewer(Request $request, int $id): JsonResponse
    {
        abort_unless(
            Gate::any(['sippm.proposal.assign_reviewer', 'sippm.reviewer.assign']),
            403,
            'Anda tidak memiliki hak akses untuk menugaskan reviewer.'
        );

        $proposal = ProposalKegiatan::findOrFail($id);

        $validated = $request->validate([
            'reviewer_pegawai_id' => 'required|exists:simpeg_pegawai,id',
        ]);

        $reviewer = $this->proposalService->assignReviewer($proposal, (int) $validated['reviewer_pegawai_id']);

        return response()->json([
            'status' => 'success',
            'message' => 'Reviewer berhasil ditugaskan.',
            'data' => $reviewer,
        ]);
    }

    public function getActiveMataKuliahMahasiswa(int $mahasiswaId): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        return response()->json([
            'status' => 'success',
            'data' => $this->proposalService->getActiveMataKuliahForMahasiswa($mahasiswaId),
        ]);
    }

    public function getTendikReference(Request $request): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        return response()->json([
            'status' => 'success',
            'data' => $this->proposalService->getTendikReference($request->input('search')),
        ]);
    }

    public function getDosenReference(Request $request): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        return response()->json([
            'status' => 'success',
            'data' => $this->proposalService->getDosenReference($request->input('search')),
        ]);
    }

    public function getProgramStudiReference(Request $request): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        return response()->json([
            'status' => 'success',
            'data' => $this->proposalService->getProgramStudiReference($request->input('search')),
        ]);
    }

    public function getMahasiswaReference(Request $request): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        return response()->json([
            'status' => 'success',
            'data' => $this->proposalService->getMahasiswaReference($request->input('search')),
        ]);
    }

    public function getMataKuliahReference(Request $request): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        return response()->json([
            'status' => 'success',
            'data' => $this->proposalService->getMataKuliahReference($request->input('search')),
        ]);
    }

    public function getLogbook(Request $request, int $proposalId): JsonResponse
    {
        Gate::authorize('sippm.proposal.read');

        $proposal = ProposalKegiatan::findOrFail($proposalId);

        if (! $request->user()->can('sippm.proposal.finalize') && ! $this->proposalService->canAccessProposal($request->user(), $proposal)) {
            abort(403, 'Anda tidak memiliki hak untuk mengakses logbook proposal ini.');
        }

        $perPage = min(100, $request->integer('per_page', 15));
        $sortBy = in_array($request->input('sort_by'), ['tgl_kegiatan', 'created_at', 'persentase_capaian'], true)
            ? $request->input('sort_by')
            : 'tgl_kegiatan';
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        $logbooks = LogbookKegiatan::where('proposal_id', $proposal->id)
            ->orderBy($sortBy, $sortOrder)
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data logbook kegiatan berhasil diambil.',
            'data' => $logbooks->items(),
            'meta' => [
                'current_page' => $logbooks->currentPage(),
                'per_page' => $logbooks->perPage(),
                'total' => $logbooks->total(),
                'last_page' => $logbooks->lastPage(),
            ],
        ]);
    }

    public function storeLogbook(Request $request, int $proposalId): JsonResponse
    {
        Gate::authorize('sippm.proposal.update');

        $proposal = ProposalKegiatan::findOrFail($proposalId);

        if (! $request->user()->can('sippm.proposal.finalize') && ! $this->proposalService->canAccessProposal($request->user(), $proposal)) {
            abort(403, 'Anda tidak memiliki hak untuk mengelola logbook proposal ini.');
        }

        if ($request->has('tanggal') && ! $request->has('tgl_kegiatan')) {
            $request->merge(['tgl_kegiatan' => $request->input('tanggal')]);
        }

        $validated = $request->validate([
            'tgl_kegiatan' => 'required|date',
            'persentase_capaian' => 'required|numeric|min:0|max:100',
            'uraian_kegiatan' => 'required|string',
            'hambatan' => 'nullable|string',
        ]);

        $logbook = $this->proposalService->addLogbookEntry($proposal, $validated, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan logbook kegiatan berhasil disimpan.',
            'data' => $logbook,
        ], 201);
    }
}
