<?php

namespace App\Services\Sippm;

use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\PenilaianProposal;
use App\Models\Sippm\PenilaianRubrikDetail;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\ReviewerKegiatan;
use App\Models\Sippm\RubrikIndikator;
use App\Models\Sippm\SippmReviewerEksternal;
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
        'tahap3' => ['lolos_administrasi'],
        'revisi' => ['revisi', 'revision'],
        'final' => ['lolos', 'disetujui_admin', 'approved', 'rejected', 'ditolak'],
    ];

    public function resolveExternalReviewerProfile(User $user): ?SippmReviewerEksternal
    {
        return SippmReviewerEksternal::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();
    }

    public function isExternalOnlyReviewer(User $user): bool
    {
        if ($user->getSippmScopedProdiIds() === null) {
            return false;
        }

        if ($user->hasRole('admin_sippm_prodi') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi') || $user->hasRole('reviewer_sippm')) {
            return false;
        }

        return $user->hasRole('reviewer_eksternal_sippm');
    }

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
        $isExternalReviewer = $this->isExternalOnlyReviewer($user);
        $externalProfile = $user->hasRole('reviewer_eksternal_sippm')
            ? $this->resolveExternalReviewerProfile($user)
            : null;
        $isProdiScoped = $scopedProdiIds !== null && ! $this->isUnscopedReviewer($user) && ! $isExternalReviewer;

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

        if ($isExternalReviewer) {
            if ($externalProfile) {
                $baseQuery->where('reviewer_eksternal_id', $externalProfile->id);
            } else {
                $baseQuery->whereRaw('1 = 0');
            }
        } elseif ($isProdiScoped) {
            if ($scopedProdiIds->isEmpty()) {
                $baseQuery->whereRaw('1 = 0');
            } else {
                $baseQuery->whereIn('program_studi_id', $scopedProdiIds->all());
            }
        } elseif (! empty($filters['program_studi_id'])) {
            $baseQuery->where('program_studi_id', (int) $filters['program_studi_id']);
        }

        if (! empty($filters['kelompok_ilmu']) && in_array($filters['kelompok_ilmu'], ['sains', 'soshum'], true)) {
            $baseQuery->where('kelompok_ilmu', $filters['kelompok_ilmu']);
        }

        if (! empty($filters['reviewer_eksternal_id'])) {
            $baseQuery->where('reviewer_eksternal_id', (int) $filters['reviewer_eksternal_id']);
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

        if ($isExternalReviewer) {
            $stageCounts = [
                'tahap1' => 0,
                'tahap2' => 0,
                'tahap3' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap3'])->count(),
                'revisi' => (clone $baseQuery)
                    ->whereIn('status', self::STAGE_STATUS_MAP['revisi'])
                    ->where('revisi_dari_stage', 'eksternal')
                    ->count(),
                'final' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['final'])->count(),
            ];
        } else {
            $stageCounts = [
                'tahap1' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap1'])->count(),
                'tahap2' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap2'])->count(),
                'tahap3' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['tahap3'])->count(),
                'revisi' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['revisi'])->count(),
                'final' => (clone $baseQuery)->whereIn('status', self::STAGE_STATUS_MAP['final'])->count(),
            ];
        }

        $defaultStage = $isExternalReviewer ? 'tahap3' : 'tahap1';
        $stage = $filters['stage'] ?? $defaultStage;
        if ($isExternalReviewer && in_array($stage, ['tahap1', 'tahap2'], true)) {
            $stage = 'tahap3';
        }

        $dataQuery = (clone $baseQuery)->with([
            'skema',
            'periode',
            'ketuaPegawai.unitKerja',
            'programStudi.fakultas',
            'reviewerEksternal.user:id,name,email',
            'penilaianRubrikDetails.rubrik',
        ]);

        if ($stage !== 'all' && isset(self::STAGE_STATUS_MAP[$stage])) {
            $dataQuery->whereIn('status', self::STAGE_STATUS_MAP[$stage]);
            if ($isExternalReviewer && $stage === 'revisi') {
                $dataQuery->where('revisi_dari_stage', 'eksternal');
            }
        } elseif ($isExternalReviewer) {
            $dataQuery->whereIn('status', array_merge(self::STAGE_STATUS_MAP['tahap3'], self::STAGE_STATUS_MAP['final']));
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
            'is_external_reviewer' => $isExternalReviewer,
            'external_reviewer' => $externalProfile,
            'filters' => [
                'stage' => $stage,
                'search' => $filters['search'] ?? null,
                'jenis_kegiatan' => $filters['jenis_kegiatan'] ?? null,
                'kelompok_ilmu' => $filters['kelompok_ilmu'] ?? null,
                'program_studi_id' => $filters['program_studi_id'] ?? null,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ];
    }

    /**
     * Tugaskan (plotting) proposal ke Reviewer Eksternal tertentu (dibagi per kelompok ilmu Sains / Soshum).
     */
    public function assignExternalReviewer(
        ProposalKegiatan $proposal,
        int $reviewerEksternalId,
        ?string $kelompokIlmu = null,
        ?User $actor = null
    ): ProposalKegiatan {
        $reviewerEksternal = SippmReviewerEksternal::query()
            ->where('id', $reviewerEksternalId)
            ->where('is_active', true)
            ->firstOrFail();

        $resolvedKelompok = $kelompokIlmu ?: ($proposal->kelompok_ilmu ?: $reviewerEksternal->kelompok_ilmu);

        if (
            $resolvedKelompok
            && $reviewerEksternal->kelompok_ilmu
            && $resolvedKelompok !== $reviewerEksternal->kelompok_ilmu
        ) {
            abort(422, 'Kelompok ilmu proposal ('.strtoupper($resolvedKelompok).') tidak sesuai dengan kelompok ilmu Reviewer Eksternal ('.strtoupper($reviewerEksternal->kelompok_ilmu).').');
        }

        $oldValues = $proposal->only(['reviewer_eksternal_id', 'kelompok_ilmu', 'tgl_plot_eksternal']);

        $proposal->update([
            'reviewer_eksternal_id' => $reviewerEksternal->id,
            'kelompok_ilmu' => $resolvedKelompok,
            'tgl_plot_eksternal' => now(),
        ]);

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'assign_external_reviewer',
                tableName: 'sippm_proposal_kegiatan',
                recordId: $proposal->id,
                oldValues: $oldValues,
                newValues: $proposal->getChanges(),
                actorId: $actor?->id
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log plotting reviewer eksternal: '.$e->getMessage());
        }

        return $proposal->fresh(['skema', 'periode', 'ketuaPegawai.unitKerja', 'programStudi.fakultas', 'reviewerEksternal.user']);
    }

    /**
     * Evaluasi proposal 3 tahap:
     * - Tahap 1 (`kaprodi`): keselarasan roadmap dosen oleh Admin Prodi/Kaprodi -> `disetujui_kaprodi`
     * - Tahap 2 (`admin`): kelengkapan administrasi & kesesuaian template oleh Admin LPPM -> `lolos_administrasi`
     * - Tahap 3 (`eksternal`): substansi isi proposal oleh Reviewer Eksternal -> `lolos` + Form Penilaian PDF + Kontrak
     */
    public function evaluateProposal(User $user, ProposalKegiatan $proposal, array $data): array
    {
        $isExternalReviewer = $this->isExternalOnlyReviewer($user);
        $externalProfile = $user->hasRole('reviewer_eksternal_sippm')
            ? $this->resolveExternalReviewerProfile($user)
            : null;

        $rawStage = ($data['stage'] ?? null) === 'tahap1' ? 'kaprodi' : ($data['stage'] ?? null);
        $stage = in_array($rawStage, ['kaprodi', 'admin', 'eksternal'], true)
            ? $rawStage
            : match (true) {
                $proposal->status === 'lolos_administrasi' => 'eksternal',
                $proposal->status === 'revisi' && $proposal->revisi_dari_stage === 'eksternal' => 'eksternal',
                $proposal->status === 'disetujui_kaprodi' => 'admin',
                default => 'kaprodi',
            };

        if ($isExternalReviewer) {
            if ($stage !== 'eksternal') {
                abort(403, 'Reviewer Eksternal hanya berwenang melakukan evaluasi Tahap 3 (isi proposal).');
            }
            if (! $externalProfile || (int) $proposal->reviewer_eksternal_id !== (int) $externalProfile->id) {
                abort(403, 'Proposal ini tidak ditugaskan kepada Anda untuk evaluasi Tahap 3.');
            }
        } else {
            $scopedProdiIds = $user->getSippmScopedProdiIds();
            if ($scopedProdiIds !== null && ! $this->isUnscopedReviewer($user)) {
                if (! $proposal->program_studi_id || ! $scopedProdiIds->contains((int) $proposal->program_studi_id)) {
                    abort(403, 'Anda tidak memiliki izin mengevaluasi proposal di luar Program Studi binaan Anda.');
                }
            }
        }

        return DB::transaction(function () use ($user, $proposal, $data, $stage, $externalProfile): array {
            $oldValues = $proposal->only(['status', 'revisi_dari_stage', 'kelompok_ilmu', 'reviewer_eksternal_id']);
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

            $shouldEvaluateRubrik = ! empty($scoreMap) || $stage !== 'admin';
            if ($shouldEvaluateRubrik) {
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
                            'reviewer_user_id' => $user->id,
                            'skor' => round($score, 2),
                            'catatan' => $catatan,
                        ]
                    );
                }
            }

            $weightedScore = $totalWeight > 0 ? round($weightedSum / $totalWeight, 2) : 0.0;
            $passThreshold = $totalWeight > 0 ? round($weightedPassSum / $totalWeight, 2) : ($stage === 'eksternal' ? 4.0 : 80.0);

            $keputusan = $data['keputusan'] ?? null;
            if (in_array($keputusan, ['revisi', 'ditolak'], true)) {
                $nextStatus = $keputusan;
            } elseif ($totalWeight > 0 && $weightedScore < $passThreshold) {
                $nextStatus = 'revisi';
            } else {
                $nextStatus = match ($stage) {
                    'kaprodi' => 'disetujui_kaprodi',
                    'admin' => 'lolos_administrasi',
                    'eksternal' => 'lolos',
                };
            }

            $updateData = [
                'status' => $nextStatus,
                'revisi_dari_stage' => $nextStatus === 'revisi' ? $stage : null,
            ];

            if (! empty($data['kelompok_ilmu']) && in_array($data['kelompok_ilmu'], ['sains', 'soshum'], true)) {
                $updateData['kelompok_ilmu'] = $data['kelompok_ilmu'];
            }

            if ($stage === 'admin' && ! empty($data['reviewer_eksternal_id'])) {
                $ext = SippmReviewerEksternal::where('id', (int) $data['reviewer_eksternal_id'])
                    ->where('is_active', true)
                    ->firstOrFail();
                $targetKelompok = $updateData['kelompok_ilmu'] ?? $proposal->kelompok_ilmu ?? $ext->kelompok_ilmu;
                if ($targetKelompok !== $ext->kelompok_ilmu) {
                    abort(422, 'Reviewer eksternal yang dipilih tidak sesuai dengan kelompok ilmu proposal.');
                }
                $updateData['kelompok_ilmu'] = $targetKelompok;
                $updateData['reviewer_eksternal_id'] = $ext->id;
                $updateData['tgl_plot_eksternal'] = now();
            }

            // Kelulusan akhir terjadi pada Tahap 3 (eksternal). Biaya disetujui di-default dari anggaran diajukan
            // dan HANYA boleh diubah pada halaman Pengumuman Hibah sebelum dokumen pengumuman diterbitkan.
            $isFinalApproved = ($stage === 'eksternal') && in_array($nextStatus, ['lolos', 'disetujui_admin', 'approved'], true);

            if ($nextStatus === 'lolos' && (float) $proposal->anggaran_disetujui <= 0) {
                $updateData['anggaran_disetujui'] = (float) $proposal->anggaran_diajukan;
            }

            if ($isFinalApproved) {
                $penilaiNama = ! empty($data['penilai_nama'])
                    ? (string) $data['penilai_nama']
                    : ($externalProfile?->nama_lengkap ?: ($user->pegawai?->nama_lengkap ?: ($user->name ?: 'Reviewer Eksternal SIPPM')));

                $updateData['penilai_lppm_user_id'] = $user->id;
                $updateData['penilai_lppm_nama'] = $penilaiNama;
                $updateData['tgl_penilaian_lppm'] = now()->toDateString();
            }

            $proposal->update($updateData);

            // Tahap 1 (kaprodi) & Tahap 2 (admin) TIDAK menghasilkan Form Penilaian PDF atau Kontrak.
            // Tahap 3 (eksternal) yang lolos langsung menghasilkan Form Penilaian Usulan (PDF) & KontrakKegiatan.
            if ($isFinalApproved) {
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
                'reviewerEksternal.user:id,name,email',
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
