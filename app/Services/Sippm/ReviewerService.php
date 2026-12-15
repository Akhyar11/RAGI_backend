<?php

namespace App\Services\Sippm;

use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\PenilaianProposal;
use App\Models\Sippm\PenilaianRubrikDetail;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\ReviewerKegiatan;
use App\Models\Sippm\RubrikIndikator;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReviewerService
{
    public function __construct(
        private SippmPdfService $pdfService,
        private FileStorageService $files,
        private KontrakMonevService $kontrakService
    ) {
    }

    public const STAGE_STATUS_MAP = [
        'tahap1' => ['diajukan', 'submitted', 'plot_reviewer', 'penilaian'],
        'tahap2' => ['disetujui_kaprodi'],
        'tahap3' => ['disetujui_admin', 'lolos', 'approved', 'rejected', 'ditolak'],
        'revisi' => ['revisi', 'revision'],
    ];

    /**
     * Cek apakah user memiliki wewenang Reviewer SIPPM lintas prodi (tanpa terikat mapping sippm_admin_prodi).
     */
    public function isUnscopedReviewer(User $user): bool
    {
        $scopedProdiIds = $user->getSippmScopedProdiIds();
        if ($scopedProdiIds === null) {
            return true;
        }

        return $user->hasRole('reviewer_sippm') && $scopedProdiIds->isEmpty();
    }

    /**
     * Ambil daftar proposal untuk halaman Evaluasi Reviewer (ter-scope per Program Studi bagi Admin SIPPM Prodi/Kaprodi).
     */
    public function getReviewerProposals(User $user, array $filters = []): array
    {
        $scopedProdiIds = $user->getSippmScopedProdiIds();
        $isProdiScoped = $scopedProdiIds !== null && ! $this->isUnscopedReviewer($user);

        $scopedProdis = collect();
        if ($isProdiScoped && $scopedProdiIds->isNotEmpty()) {
            $scopedProdis = ProgramStudi::query()
                ->select('id', 'kode_prodi', 'nama', 'jenjang')
                ->whereIn('id', $scopedProdiIds->all())
                ->orderBy('nama')
                ->get();
        }

        $baseQuery = ProposalKegiatan::query()
            ->where('status', '!=', 'draft');

        if ($isProdiScoped) {
            if ($scopedProdiIds->isEmpty()) {
                $baseQuery->whereRaw('1 = 0');
            } else {
                $baseQuery->whereIn('program_studi_id', $scopedProdiIds->all());
            }
        } elseif (! empty($filters['program_studi_id'])) {
            $baseQuery->where('program_studi_id', (int) $filters['program_studi_id']);
        }

        if (! empty($filters['jenis_kegiatan'])) {
            $baseQuery->where('jenis_kegiatan', $filters['jenis_kegiatan']);
        }

        if (! empty($filters['periode_id'])) {
            $baseQuery->where('periode_id', (int) $filters['periode_id']);
        }

        if (! empty($filters['skema_id'])) {
            $baseQuery->where('skema_id', (int) $filters['skema_id']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $baseQuery->where(function ($q) use ($search): void {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('kode_proposal', 'like', "%{$search}%")
                    ->orWhereHas('ketuaPegawai', function ($pq) use ($search): void {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    })
                    ->orWhereHas('programStudi', function ($psq) use ($search): void {
                        $psq->where('nama', 'like', "%{$search}%")
                            ->orWhere('kode_prodi', 'like', "%{$search}%");
                    })
                    ->orWhereHas('skema', function ($sq) use ($search): void {
                        $sq->where('nama_skema', 'like', "%{$search}%");
                    });
            });
        }

        $stageCounts = [
            'tahap1' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap1'])->count(),
            'tahap2' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap2'])->count(),
            'tahap3' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap3'])->count(),
            'revisi' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['revisi'])->count(),
        ];

        $stage = $filters['stage'] ?? 'tahap1';
        $dataQuery = (clone $baseQuery)->with([
            'skema',
            'periode',
            'ketuaPegawai.unitKerja',
            'programStudi.fakultas',
            'penilaianRubrikDetails.rubrik',
        ]);

        if ($stage !== 'all' && isset(self::STAGE_STATUS_MAP[$stage])) {
            $dataQuery->whereIn('status', self::STAGE_STATUS_MAP[$stage]);
        }

        $allowedSort = ['created_at', 'judul', 'anggaran_diajukan', 'status', 'jenis_kegiatan', 'id'];
        $rawSortBy = $filters['sort_by'] ?? 'created_at';
        $sortBy = in_array($rawSortBy, $allowedSort, true)
            ? $rawSortBy
            : 'created_at';
        $rawDir = $filters['sort_dir'] ?? $filters['sort_order'] ?? 'desc';
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));
        $paginator = $dataQuery->orderBy($sortBy, $sortDir)->paginate($perPage);

        return [
            'paginator' => $paginator,
            'stage_counts' => $stageCounts,
            'is_prodi_scoped' => $isProdiScoped,
            'scoped_prodis' => $scopedProdis,
            'filters' => [
                'stage' => $stage,
                'search' => $filters['search'] ?? null,
                'jenis_kegiatan' => $filters['jenis_kegiatan'] ?? null,
                'program_studi_id' => $filters['program_studi_id'] ?? null,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ];
    }

    /**
     * Evaluasi proposal pada halaman Evaluasi Reviewer (tahap kaprodi / prodi atau admin LPPM)
     * menggunakan rubrik indikator aktif dan mencatat audit log.
     */
    public function evaluateProposal(User $user, ProposalKegiatan $proposal, array $data): array
    {
        $scopedProdiIds = $user->getSippmScopedProdiIds();
        if ($scopedProdiIds !== null && ! $this->isUnscopedReviewer($user)) {
            if (! $proposal->program_studi_id || ! $scopedProdiIds->contains((int) $proposal->program_studi_id)) {
                abort(403, 'Anda tidak memiliki izin mengevaluasi proposal di luar Program Studi binaan Anda.');
            }
        }

        $stage = in_array($data['stage'] ?? null, ['kaprodi', 'admin'], true)
            ? $data['stage']
            : ($proposal->status === 'disetujui_kaprodi' ? 'admin' : 'kaprodi');

        return DB::transaction(function () use ($user, $proposal, $data, $stage): array {
            $oldValues = $proposal->only(['status', 'anggaran_disetujui']);
            $reviewerPegawaiId = $user->pegawai?->id
                ?? Pegawai::where('user_id', $user->id)->value('id');

            $rubrikItems = RubrikIndikator::query()
                ->where('tipe_reviewer', $stage)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            $scoreMap = $this->normalizeScoreMap($data['scores'] ?? []);
            $catatan = $data['catatan'] ?? null;

            $weightedSum = 0.0;
            $totalWeight = 0.0;
            $weightedPassSum = 0.0;

            foreach ($rubrikItems as $item) {
                $score = (float) ($scoreMap[$item->id] ?? 0);
                $weight = (float) $item->bobot;
                $passMin = (float) $item->skor_minimal_default;

                $weightedSum += ($score * $weight);
                $weightedPassSum += ($passMin * $weight);
                $totalWeight += $weight;

                PenilaianRubrikDetail::updateOrCreate(
                    [
                        'proposal_id' => $proposal->id,
                        'rubrik_id' => $item->id,
                        'tipe_reviewer' => $stage,
                    ],
                    [
                        'reviewer_pegawai_id' => $reviewerPegawaiId,
                        'skor' => round($score, 2),
                        'catatan' => $catatan,
                    ]
                );
            }

            $weightedScore = $totalWeight > 0 ? round($weightedSum / $totalWeight, 2) : 0.0;
            $passThreshold = $totalWeight > 0 ? round($weightedPassSum / $totalWeight, 2) : 80.0;

            $keputusan = $data['keputusan'] ?? null;
            if (in_array($keputusan, ['revisi', 'ditolak'], true)) {
                $nextStatus = $keputusan;
            } elseif ($totalWeight > 0 && $weightedScore < $passThreshold) {
                $nextStatus = 'revisi';
            } else {
                $nextStatus = $stage === 'kaprodi' ? 'disetujui_kaprodi' : 'lolos';
            }

            $updateData = ['status' => $nextStatus];
            $isLppmApproved = ($stage === 'admin') && in_array($nextStatus, ['lolos', 'disetujui_admin', 'approved'], true);

            if ($nextStatus === 'lolos') {
                $updateData['anggaran_disetujui'] = isset($data['anggaran_disetujui'])
                    ? (float) $data['anggaran_disetujui']
                    : ((float) $proposal->anggaran_disetujui > 0
                        ? (float) $proposal->anggaran_disetujui
                        : (float) $proposal->anggaran_diajukan);
            }

            if ($isLppmApproved) {
                $penilaiNama = ! empty($data['penilai_nama'])
                    ? (string) $data['penilai_nama']
                    : ($user->pegawai?->nama_lengkap ?: ($user->name ?: 'Penilai LPPM'));

                $updateData['penilai_lppm_user_id'] = $user->id;
                $updateData['penilai_lppm_nama'] = $penilaiNama;
                $updateData['tgl_penilaian_lppm'] = now()->toDateString();
            }

            $proposal->update($updateData);

            // Tahap 1 (disetujui_kaprodi / Prodi) TIDAK menghasilkan file apapun.
            // Tahap 2 (disetujui LPPM) menghasilkan file Formulir Penilaian Usulan (PDF)
            // serta otomatis menerbitkan data & dokumen Surat Perjanjian Kontrak.
            if ($isLppmApproved) {
                $pdfBytes = $this->pdfService->generateFormPenilaianPdf($proposal->fresh(), $user);
                $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/form-penilaian', 'pdf', private: true);
                $proposal->update(['file_form_penilaian_path' => $pdfPath]);
                $this->kontrakService->ensureKontrakForPassedProposal($proposal->fresh(), $user);
            }

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'evaluate',
                    tableName: 'sippm_proposal_kegiatan',
                    recordId: $proposal->id,
                    oldValues: $oldValues,
                    newValues: array_merge($proposal->getChanges(), [
                        'stage' => $stage,
                        'weighted_score' => $weightedScore,
                        'pass_threshold' => $passThreshold,
                        'catatan' => $catatan,
                    ])
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log evaluasi reviewer: '.$e->getMessage());
            }

            $freshProposal = $proposal->fresh([
                'skema',
                'periode',
                'ketuaPegawai.unitKerja',
                'programStudi.fakultas',
                'penilaianRubrikDetails.rubrik',
            ]);

            return [
                'proposal' => $freshProposal,
                'stage' => $stage,
                'weighted_score' => $weightedScore,
                'pass_threshold' => $passThreshold,
                'next_status' => $nextStatus,
                'file_form_penilaian_url' => $freshProposal?->file_form_penilaian_url,
            ];
        });
    }

    /**
     * @param  array<int|string, mixed>  $scores
     * @return array<int, float>
     */
    private function normalizeScoreMap(array $scores): array
    {
        $map = [];
        foreach ($scores as $key => $value) {
            if (is_array($value) && isset($value['rubrik_id'])) {
                $map[(int) $value['rubrik_id']] = max(0.0, min(100.0, (float) ($value['skor'] ?? 0)));
            } elseif (is_numeric($key) && is_numeric($value)) {
                $map[(int) $key] = max(0.0, min(100.0, (float) $value));
            }
        }

        return $map;
    }

    /**
     * Submit review scores and recommendation.
     */
    public function submitPenilaian(ReviewerKegiatan $reviewer, array $evalData): PenilaianProposal
    {
        return DB::transaction(function () use ($reviewer, $evalData) {
            $skorJejak = $evalData['skor_rekam_jejak'] ?? 0.00;
            $skorSubstansi = $evalData['skor_substansi'] ?? 0.00;
            $skorAnggaran = $evalData['skor_rencana_anggaran'] ?? 0.00;
            
            // Calculate weighted score (e.g. 20% jejak, 50% substansi, 30% anggaran)
            $skorTotal = ($skorJejak * 0.20) + ($skorSubstansi * 0.50) + ($skorAnggaran * 0.30);

            $penilaian = PenilaianProposal::updateOrCreate(
                ['reviewer_kegiatan_id' => $reviewer->id],
                [
                    'skor_rekam_jejak' => $skorJejak,
                    'skor_substansi' => $skorSubstansi,
                    'skor_rencana_anggaran' => $skorAnggaran,
                    'skor_total' => $evalData['skor_total'] ?? $skorTotal,
                    'rekomendasi' => $evalData['rekomendasi'],
                    'catatan_revisi' => $evalData['catatan_revisi'] ?? null,
                    'file_penilaian' => $evalData['file_penilaian'] ?? null,
                    'submitted_at' => now(),
                ]
            );

            $reviewer->update(['status_review' => 'selesai']);
            $reviewer->proposal->update(['status' => 'penilaian']);

            if (!empty($evalData['rubrik_details']) && is_array($evalData['rubrik_details'])) {
                foreach ($evalData['rubrik_details'] as $detail) {
                    if (!empty($detail['rubrik_id'])) {
                        PenilaianRubrikDetail::updateOrCreate(
                            [
                                'proposal_id' => $reviewer->proposal_id,
                                'rubrik_id' => $detail['rubrik_id'],
                                'reviewer_pegawai_id' => $reviewer->reviewer_pegawai_id,
                            ],
                            [
                                'tipe_reviewer' => 'admin',
                                'skor' => $detail['skor'] ?? 0.00,
                                'catatan' => $detail['catatan'] ?? null,
                            ]
                        );
                    }
                }
            }

            return $penilaian;
        });
    }

    /**
     * Finalize proposal status (LPPM Admin decision).
     */
    public function finalizeProposal(ProposalKegiatan $proposal, string $status, ?float $anggaranDisetujui = null, ?User $actor = null): ProposalKegiatan
    {
        $data = ['status' => $status];
        if ($anggaranDisetujui !== null) {
            $data['anggaran_disetujui'] = $anggaranDisetujui;
        }

        if (in_array($status, ['lolos', 'disetujui_admin', 'approved'], true)) {
            $data['penilai_lppm_user_id'] = $actor?->id;
            $data['penilai_lppm_nama'] = $actor?->pegawai?->nama_lengkap ?: ($actor?->name ?: 'Penilai LPPM');
            $data['tgl_penilaian_lppm'] = now()->toDateString();
        }

        $proposal->update($data);

        if (in_array($status, ['lolos', 'disetujui_admin', 'approved'], true)) {
            $pdfBytes = $this->pdfService->generateFormPenilaianPdf($proposal->fresh(), $actor);
            $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/form-penilaian', 'pdf', private: true);
            $proposal->update(['file_form_penilaian_path' => $pdfPath]);
            $this->kontrakService->ensureKontrakForPassedProposal($proposal->fresh(), $actor);
        }

        return $proposal->fresh();
    }

    /**
     * Ambil/generate binary PDF Formulir Penilaian Usulan untuk proposal yang disetujui LPPM.
     */
    public function getFormPenilaianPdfBytes(ProposalKegiatan $proposal): string
    {
        if (! empty($proposal->file_form_penilaian_path) && $this->files->exists($proposal->file_form_penilaian_path, private: true)) {
            $tmpPath = $this->files->temporaryLocalPath($proposal->file_form_penilaian_path, private: true);

            return (string) file_get_contents($tmpPath);
        }

        return $this->pdfService->generateFormPenilaianPdf($proposal);
    }
}
