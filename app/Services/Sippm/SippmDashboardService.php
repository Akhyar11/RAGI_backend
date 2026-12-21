<?php

namespace App\Services\Sippm;

use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\PencairanDanaHibah;
use App\Models\Sippm\PengumumanHibah;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SippmDashboardService
{
    public function __construct(
        private ProposalService $proposalService,
        private ?StandarIku5ProdiService $standarIku5Service = null,
    ) {
        $this->standarIku5Service ??= app(StandarIku5ProdiService::class);
    }

    /**
     * Build dashboard analytics & summary scoped by the user's SIPPM RBAC role.
     */
    public function getAnalytics(User $user, ?string $tahunParam = null): array
    {
        $scope = $this->resolveScope($user);
        $pegawaiId = $this->proposalService->resolveUserPegawaiId($user);
        $scopedProdis = $scope === 'prodi' ? $user->getSippmScopedProdiIds() : null;

        $selectedYear = ($tahunParam && strtolower($tahunParam) !== 'all' && preg_match('/^\d{4}$/', $tahunParam))
            ? $tahunParam
            : 'all';

        // Available years derived dynamically from PeriodeHibah + current year
        $periodeYears = PeriodeHibah::query()
            ->pluck('tahun_anggaran')
            ->map(function ($val) {
                if (preg_match('/(\d{4})/', (string) $val, $m)) {
                    return $m[1];
                }
                return null;
            })
            ->filter()
            ->unique();

        $availableYears = $periodeYears
            ->merge([date('Y')])
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $activePeriode = PeriodeHibah::where('is_active', true)
            ->orderByDesc('id')
            ->first(['id', 'tahun_anggaran', 'nama_gelombang', 'tgl_buka_proposal', 'tgl_tutup_proposal']);

        $activePengumuman = PengumumanHibah::where('status', 'published')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        // Scoped base queries (without year filter first for multi-year trend, then filtered by selectedYear)
        $proposalTrendBase = $this->scopeProposalQuery(ProposalKegiatan::query(), $scope, $pegawaiId, $scopedProdis);
        $proposalByTahun = $this->buildProposalByTahun(
            (clone $proposalTrendBase)->with('periode:id,tahun_anggaran')->get(['id', 'periode_id', 'jenis_kegiatan', 'status', 'created_at'])
        );

        $proposalQuery = $this->scopeProposalQuery(ProposalKegiatan::query(), $scope, $pegawaiId, $scopedProdis);
        if ($selectedYear !== 'all') {
            $proposalQuery->where(function (Builder $q) use ($selectedYear) {
                $q->whereHas('periode', function (Builder $pq) use ($selectedYear) {
                    $pq->where('tahun_anggaran', 'like', "%{$selectedYear}%");
                })->orWhere(function (Builder $sub) use ($selectedYear) {
                    $sub->whereNull('periode_id')->whereYear('created_at', (int) $selectedYear);
                });
            });
        }

        $proposals = (clone $proposalQuery)
            ->with([
                'periode:id,tahun_anggaran,nama_gelombang',
                'skema:id,nama,kode,tipe',
                'ketuaPegawai:id,nama_lengkap,nidn',
                'programStudi:id,nama,kode_prodi',
                'kontrak:id,proposal_id,dana_disetujui,status_spk,status',
            ])
            ->orderByDesc('id')
            ->get();

        $kontrakQuery = KontrakKegiatan::query()->whereIn('proposal_id', $proposals->pluck('id'));
        $kontraks = $kontrakQuery->get();

        $pencairanQuery = PencairanDanaHibah::query()->whereIn('kontrak_id', $kontraks->pluck('id'));
        $pencairans = $pencairanQuery->get();

        $publikasiQuery = $this->scopePublikasiQuery(PublikasiIlmiah::query(), $scope, $pegawaiId, $scopedProdis);
        if ($selectedYear !== 'all') {
            $publikasiQuery->where(function (Builder $q) use ($selectedYear) {
                $q->where('volume_issue_tahun', 'like', "%{$selectedYear}%")
                  ->orWhere(function (Builder $sub) use ($selectedYear) {
                      $sub->whereNull('volume_issue_tahun')->whereYear('created_at', (int) $selectedYear);
                  });
            });
        }
        $publikasis = $publikasiQuery->with('pegawai:id,nama_lengkap')->orderByDesc('id')->get();

        $hkiQuery = $this->scopeHkiQuery(HkiDanBuku::query(), $scope, $pegawaiId, $scopedProdis);
        if ($selectedYear !== 'all') {
            $hkiQuery->where(function (Builder $q) use ($selectedYear) {
                $q->whereYear('tgl_terbit_catat', (int) $selectedYear)
                  ->orWhere(function (Builder $sub) use ($selectedYear) {
                      $sub->whereNull('tgl_terbit_catat')->whereYear('created_at', (int) $selectedYear);
                  });
            });
        }
        $hkis = $hkiQuery->get();

        $lolosStatuses = ['lolos', 'berjalan', 'selesai', 'approved', 'contracted', 'completed', 'disetujui_admin'];
        $reviewStatuses = ['diajukan', 'plot_reviewer', 'penilaian', 'revisi', 'disetujui_kaprodi', 'lolos_administrasi', 'submitted', 'under_review', 'revision'];

        $totalAnggaranDisetujui = $proposals->sum(function ($p) {
            if ($p->kontrak && (float) $p->kontrak->dana_disetujui > 0) {
                return (float) $p->kontrak->dana_disetujui;
            }
            return (float) ($p->anggaran_disetujui ?? 0);
        });

        $disbursedStatuses = ['cair', 'dicairkan', 'disbursed', 'already_disburse'];
        $totalDanaCair = $pencairans
            ->filter(fn ($p) => in_array(strtolower((string) $p->status), $disbursedStatuses, true)
                || in_array(strtolower((string) $p->status_termin), $disbursedStatuses, true))
            ->sum(fn ($p) => (float) ($p->nominal ?? 0));

        $reputasiKeys = ['scopus_q1', 'scopus_q2', 'scopus_q3', 'scopus_q4', 'wos'];
        $sintaKeys = ['sinta_1', 'sinta_2', 'sinta_3', 'sinta_4', 'sinta_5', 'sinta_6'];

        return [
            'scope' => $scope,
            'selected_year' => $selectedYear,
            'available_years' => $availableYears,
            'active_periode' => $activePeriode ? [
                'id' => $activePeriode->id,
                'tahun_anggaran' => $activePeriode->tahun_anggaran,
                'nama_gelombang' => $activePeriode->nama_gelombang,
                'tgl_buka_proposal' => optional($activePeriode->tgl_buka_proposal)->format('Y-m-d'),
                'tgl_tutup_proposal' => optional($activePeriode->tgl_tutup_proposal)->format('Y-m-d'),
            ] : null,
            'active_pengumuman' => $activePengumuman ? [
                'id' => $activePengumuman->id,
                'hal_surat' => $activePengumuman->hal_surat,
                'nomor_surat' => $activePengumuman->nomor_surat,
                'tahun_anggaran' => $activePengumuman->tahun_anggaran,
                'tgl_buka_proposal' => optional($activePengumuman->tgl_buka_proposal)->format('Y-m-d'),
                'tgl_tutup_proposal' => optional($activePengumuman->tgl_tutup_proposal)->format('Y-m-d'),
                'file_signed_pdf_url' => $activePengumuman->file_signed_pdf_url,
                'file_draft_pdf_url' => $activePengumuman->file_draft_pdf_url,
            ] : null,
            'summary' => [
                'total_proposal' => $proposals->count(),
                'proposal_penelitian' => $proposals->where('jenis_kegiatan', 'penelitian')->count(),
                'proposal_pengabdian' => $proposals->where('jenis_kegiatan', 'pengabdian')->count(),
                'proposal_lolos_berjalan' => $proposals->whereIn('status', $lolosStatuses)->count(),
                'proposal_review_revisi' => $proposals->whereIn('status', $reviewStatuses)->count(),
                'total_anggaran_disetujui' => $totalAnggaranDisetujui,
                'total_dana_cair' => $totalDanaCair,
                'total_kontrak_aktif' => $kontraks->count(),
                'kontrak_spk_approved' => $kontraks->where('status_spk', 'approved')->count(),
                'total_publikasi' => $publikasis->count(),
                'publikasi_terverifikasi' => $publikasis->where('is_verified_lppm', true)->count(),
                'publikasi_bereputasi' => $publikasis->whereIn('indexing', $reputasiKeys)->count(),
                'publikasi_sinta' => $publikasis->whereIn('indexing', $sintaKeys)->count(),
                'total_hki_buku' => $hkis->count(),
                'hki_terverifikasi' => $hkis->where('is_verified_lppm', true)->count(),
            ],
            'proposal_by_status' => $this->buildProposalByStatus($proposals),
            'proposal_by_tahun' => $proposalByTahun,
            'proposal_by_prodi' => $this->buildProposalByProdi($proposals),
            'publikasi_by_indexing' => $this->buildPublikasiByIndexing($publikasis),
            'publikasi_by_jenis' => $this->buildPublikasiByJenis($publikasis),
            'hki_by_jenis' => $this->buildHkiByJenis($hkis),
            'pencairan_by_termin' => $this->buildPencairanByTermin($pencairans, $disbursedStatuses),
            'recent_proposals' => $proposals->take(6)->map(fn ($p) => [
                'id' => $p->id,
                'kode_proposal' => $p->kode_proposal,
                'judul' => $p->judul,
                'jenis_kegiatan' => $p->jenis_kegiatan,
                'status' => $p->status,
                'anggaran_diajukan' => (float) ($p->anggaran_diajukan ?? 0),
                'anggaran_disetujui' => (float) ($p->kontrak->dana_disetujui ?? $p->anggaran_disetujui ?? 0),
                'ketua_nama' => $p->ketuaPegawai?->nama_lengkap ?? '-',
                'skema_nama' => $p->skema?->nama ?? '-',
                'prodi_nama' => $p->programStudi?->nama ?? '-',
                'created_at' => optional($p->created_at)->toDateTimeString(),
            ])->values()->all(),
            'recent_publikasi' => $publikasis->take(6)->map(fn ($pub) => [
                'id' => $pub->id,
                'judul_artikel' => $pub->judul_artikel,
                'nama_jurnal_prosiding' => $pub->nama_jurnal_prosiding,
                'indexing' => $pub->indexing ?: 'lainnya',
                'jenis_publikasi' => $pub->jenis_publikasi,
                'volume_issue_tahun' => $pub->volume_issue_tahun,
                'is_verified_lppm' => (bool) $pub->is_verified_lppm,
                'dosen_nama' => $pub->pegawai?->nama_lengkap ?? '-',
                'sumber_sinkronisasi' => $pub->sumber_sinkronisasi,
            ])->values()->all(),
            'iku5_overview' => $this->standarIku5Service->getDashboardIku5Overview($user, $selectedYear),
        ];
    }

    private function resolveScope(User $user): string
    {
        if ($this->proposalService->isLppmAdmin($user)) {
            return 'global';
        }
        if ($this->proposalService->isProdiReviewerAdmin($user)) {
            return 'prodi';
        }
        if ($user->hasRole('reviewer_sippm')) {
            return 'reviewer';
        }
        return 'personal';
    }

    private function scopeProposalQuery(Builder $query, string $scope, ?int $pegawaiId, ?Collection $scopedProdis): Builder
    {
        if ($scope === 'global') {
            return $query;
        }

        if ($scope === 'reviewer') {
            return $query->where(function (Builder $q) use ($pegawaiId) {
                $q->where('status', '!=', 'draft');
                if ($pegawaiId) {
                    $q->orWhere('ketua_pegawai_id', $pegawaiId)
                      ->orWhereHas('anggota', fn (Builder $aq) => $aq->where('pegawai_id', $pegawaiId));
                }
            });
        }

        if ($scope === 'prodi') {
            $prodiIds = $scopedProdis?->all() ?? [];
            return $query->where(function (Builder $q) use ($prodiIds, $pegawaiId) {
                if (! empty($prodiIds)) {
                    $q->whereIn('program_studi_id', $prodiIds);
                } else {
                    $q->whereRaw('1 = 0');
                }
                if ($pegawaiId) {
                    $q->orWhere('ketua_pegawai_id', $pegawaiId)
                      ->orWhereHas('anggota', fn (Builder $aq) => $aq->where('pegawai_id', $pegawaiId));
                }
            });
        }

        if (! $pegawaiId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($pegawaiId) {
            $q->where('ketua_pegawai_id', $pegawaiId)
              ->orWhereHas('anggota', fn (Builder $aq) => $aq->where('pegawai_id', $pegawaiId));
        });
    }

    private function scopePublikasiQuery(Builder $query, string $scope, ?int $pegawaiId, ?Collection $scopedProdis): Builder
    {
        if ($scope === 'global' || $scope === 'reviewer') {
            return $query;
        }

        if ($scope === 'prodi') {
            $prodiIds = $scopedProdis?->all() ?? [];
            return $query->where(function (Builder $q) use ($prodiIds, $pegawaiId) {
                if (! empty($prodiIds)) {
                    $q->whereHas('proposal', fn (Builder $pq) => $pq->whereIn('program_studi_id', $prodiIds))
                      ->orWhereHas('pegawai.dosen', fn (Builder $dq) => $dq->whereIn('program_studi_id', $prodiIds));
                }
                if ($pegawaiId) {
                    $q->orWhere('pegawai_id', $pegawaiId);
                }
            });
        }

        if (! $pegawaiId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('pegawai_id', $pegawaiId);
    }

    private function scopeHkiQuery(Builder $query, string $scope, ?int $pegawaiId, ?Collection $scopedProdis): Builder
    {
        if ($scope === 'global' || $scope === 'reviewer') {
            return $query;
        }

        if ($scope === 'prodi') {
            $prodiIds = $scopedProdis?->all() ?? [];
            return $query->where(function (Builder $q) use ($prodiIds, $pegawaiId) {
                if (! empty($prodiIds)) {
                    $q->whereHas('proposal', fn (Builder $pq) => $pq->whereIn('program_studi_id', $prodiIds))
                      ->orWhereHas('pegawai.dosen', fn (Builder $dq) => $dq->whereIn('program_studi_id', $prodiIds));
                }
                if ($pegawaiId) {
                    $q->orWhere('pegawai_id', $pegawaiId);
                }
            });
        }

        if (! $pegawaiId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('pegawai_id', $pegawaiId);
    }

    private function buildProposalByStatus(Collection $proposals): array
    {
        $total = max(1, $proposals->count());
        $buckets = [
            ['key' => 'draft', 'label' => 'Draft / Persiapan', 'statuses' => ['draft'], 'color' => '#94a3b8'],
            ['key' => 'proses_review', 'label' => 'Diajukan & Penilaian', 'statuses' => ['diajukan', 'submitted', 'plot_reviewer', 'penilaian', 'under_review', 'disetujui_kaprodi', 'lolos_administrasi'], 'color' => '#3b82f6'],
            ['key' => 'revisi', 'label' => 'Perlu Revisi', 'statuses' => ['revisi', 'revision'], 'color' => '#f59e0b'],
            ['key' => 'lolos_berjalan', 'label' => 'Lolos & Berjalan', 'statuses' => ['lolos', 'approved', 'disetujui_admin', 'berjalan', 'contracted'], 'color' => '#10b981'],
            ['key' => 'selesai', 'label' => 'Selesai (Tuntas)', 'statuses' => ['selesai', 'completed'], 'color' => '#0d9488'],
            ['key' => 'ditolak', 'label' => 'Ditolak', 'statuses' => ['ditolak', 'rejected'], 'color' => '#ef4444'],
        ];

        return collect($buckets)->map(function ($bucket) use ($proposals, $total) {
            $count = $proposals->whereIn('status', $bucket['statuses'])->count();
            return [
                'status' => $bucket['key'],
                'label' => $bucket['label'],
                'count' => $count,
                'percentage' => $proposals->count() > 0 ? round(($count / $total) * 100, 1) : 0,
                'color' => $bucket['color'],
            ];
        })->values()->all();
    }

    private function buildProposalByTahun(Collection $proposals): array
    {
        $grouped = [];
        $lolosStatuses = ['lolos', 'berjalan', 'selesai', 'approved', 'contracted', 'completed', 'disetujui_admin'];

        foreach ($proposals as $proposal) {
            $rawYear = (string) ($proposal->periode?->tahun_anggaran ?? '');
            if (preg_match('/(\d{4})/', $rawYear, $m)) {
                $year = $m[1];
            } else {
                $year = optional($proposal->created_at)->format('Y') ?? date('Y');
            }

            if (! isset($grouped[$year])) {
                $grouped[$year] = ['tahun' => $year, 'penelitian' => 0, 'pengabdian' => 0, 'total' => 0, 'lolos' => 0];
            }

            $grouped[$year]['total']++;
            if ($proposal->jenis_kegiatan === 'penelitian') {
                $grouped[$year]['penelitian']++;
            } elseif ($proposal->jenis_kegiatan === 'pengabdian') {
                $grouped[$year]['pengabdian']++;
            }
            if (in_array($proposal->status, $lolosStatuses, true)) {
                $grouped[$year]['lolos']++;
            }
        }

        if (empty($grouped)) {
            $currentYear = date('Y');
            $grouped[$currentYear] = ['tahun' => $currentYear, 'penelitian' => 0, 'pengabdian' => 0, 'total' => 0, 'lolos' => 0];
        }

        ksort($grouped);

        return array_slice(array_values($grouped), -6);
    }

    private function buildProposalByProdi(Collection $proposals): array
    {
        $grouped = [];

        foreach ($proposals as $proposal) {
            $prodiId = $proposal->program_studi_id ?? 0;
            $nama = $proposal->programStudi?->nama ?? 'Non-Prodi / Unit Umum';
            $kode = $proposal->programStudi?->kode_prodi ?? 'UMUM';

            if (! isset($grouped[$prodiId])) {
                $grouped[$prodiId] = [
                    'prodi_id' => $prodiId,
                    'nama_prodi' => $nama,
                    'kode_prodi' => $kode,
                    'penelitian' => 0,
                    'pengabdian' => 0,
                    'total' => 0,
                    'dana_disetujui' => 0.0,
                ];
            }

            $grouped[$prodiId]['total']++;
            if ($proposal->jenis_kegiatan === 'penelitian') {
                $grouped[$prodiId]['penelitian']++;
            } elseif ($proposal->jenis_kegiatan === 'pengabdian') {
                $grouped[$prodiId]['pengabdian']++;
            }
            $dana = $proposal->kontrak?->dana_disetujui ?? $proposal->anggaran_disetujui ?? 0;
            $grouped[$prodiId]['dana_disetujui'] += (float) $dana;
        }

        usort($grouped, fn ($a, $b) => $b['total'] <=> $a['total']);

        return array_slice(array_values($grouped), 0, 8);
    }

    private function buildPublikasiByIndexing(Collection $publikasis): array
    {
        $total = max(1, $publikasis->count());
        $defs = [
            ['key' => 'scopus_q1', 'label' => 'Scopus Q1', 'group' => 'internasional', 'color' => '#059669'],
            ['key' => 'scopus_q2', 'label' => 'Scopus Q2', 'group' => 'internasional', 'color' => '#10b981'],
            ['key' => 'scopus_q3', 'label' => 'Scopus Q3', 'group' => 'internasional', 'color' => '#34d399'],
            ['key' => 'scopus_q4', 'label' => 'Scopus Q4', 'group' => 'internasional', 'color' => '#6ee7b7'],
            ['key' => 'wos', 'label' => 'Web of Science', 'group' => 'internasional', 'color' => '#0284c7'],
            ['key' => 'sinta_1', 'label' => 'SINTA 1', 'group' => 'nasional', 'color' => '#4f46e5'],
            ['key' => 'sinta_2', 'label' => 'SINTA 2', 'group' => 'nasional', 'color' => '#6366f1'],
            ['key' => 'sinta_3', 'label' => 'SINTA 3', 'group' => 'nasional', 'color' => '#8b5cf6'],
            ['key' => 'sinta_4', 'label' => 'SINTA 4', 'group' => 'nasional', 'color' => '#a855f7'],
            ['key' => 'sinta_5', 'label' => 'SINTA 5', 'group' => 'nasional', 'color' => '#c084fc'],
            ['key' => 'sinta_6', 'label' => 'SINTA 6', 'group' => 'nasional', 'color' => '#d8b4fe'],
            ['key' => 'lainnya', 'label' => 'Non-Terindeks / Lainnya', 'group' => 'lainnya', 'color' => '#94a3b8'],
        ];

        $knownKeys = array_column($defs, 'key');

        return collect($defs)->map(function ($item) use ($publikasis, $total, $knownKeys) {
            if ($item['key'] === 'lainnya') {
                $count = $publikasis->filter(fn ($p) => empty($p->indexing) || ! in_array($p->indexing, $knownKeys, true) || $p->indexing === 'lainnya')->count();
            } else {
                $count = $publikasis->where('indexing', $item['key'])->count();
            }

            return [
                'key' => $item['key'],
                'label' => $item['label'],
                'group' => $item['group'],
                'count' => $count,
                'percentage' => $publikasis->count() > 0 ? round(($count / $total) * 100, 1) : 0,
                'color' => $item['color'],
            ];
        })->values()->all();
    }

    private function buildPublikasiByJenis(Collection $publikasis): array
    {
        $labels = [
            'jurnal_internasional_bereputasi' => 'Jurnal Internasional Bereputasi',
            'jurnal_nasional_terakreditasi' => 'Jurnal Nasional Terakreditasi',
            'prosiding_internasional' => 'Prosiding Internasional',
            'prosiding_nasional' => 'Prosiding Nasional',
            'jurnal_non_akreditasi' => 'Jurnal Non-Akreditasi / Lainnya',
        ];

        $result = [];
        foreach ($labels as $jenis => $label) {
            $result[] = [
                'jenis' => $jenis,
                'label' => $label,
                'count' => $publikasis->where('jenis_publikasi', $jenis)->count(),
            ];
        }

        return $result;
    }

    private function buildHkiByJenis(Collection $hkis): array
    {
        $labels = [
            'hak_cipta' => 'Hak Cipta',
            'paten' => 'Paten / Paten Sederhana',
            'desain_industri' => 'Desain Industri',
            'rahasia_dagang' => 'Rahasia Dagang',
            'buku_ajar' => 'Buku Ajar',
            'buku_monograf' => 'Buku Monograf',
            'book_chapter' => 'Book Chapter',
        ];

        $result = [];
        foreach ($labels as $jenis => $label) {
            $subset = $hkis->where('jenis_luaran', $jenis);
            $result[] = [
                'jenis' => $jenis,
                'label' => $label,
                'count' => $subset->count(),
                'verified' => $subset->where('is_verified_lppm', true)->count(),
            ];
        }

        return $result;
    }

    private function buildPencairanByTermin(Collection $pencairans, array $disbursedStatuses): array
    {
        $t1 = $pencairans->where('termin_ke', 1);
        $t2 = $pencairans->where('termin_ke', 2);

        $isCair = fn ($p) => in_array(strtolower((string) $p->status), $disbursedStatuses, true)
            || in_array(strtolower((string) $p->status_termin), $disbursedStatuses, true);

        return [
            'termin_1_cair' => $t1->filter($isCair)->count(),
            'termin_1_pending' => $t1->reject($isCair)->count(),
            'termin_2_cair' => $t2->filter($isCair)->count(),
            'termin_2_pending' => $t2->reject($isCair)->count(),
            'nominal_cair' => $pencairans->filter($isCair)->sum(fn ($p) => (float) ($p->nominal ?? 0)),
            'nominal_pending' => $pencairans->reject($isCair)->sum(fn ($p) => (float) ($p->nominal ?? 0)),
        ];
    }
}
