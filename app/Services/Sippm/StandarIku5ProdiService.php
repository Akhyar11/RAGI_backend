<?php

namespace App\Services\Sippm;

use App\Models\Siakad\Dosen;
use App\Models\Siakad\Fakultas;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\Iku5Bundle;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\Sippm\SippmPeriodeAkademik;
use App\Models\Sippm\StandarIku5Prodi;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StandarIku5ProdiService
{
    private const BUKU_LUARAN_TYPES = [
        'buku_ajar',
        'buku_monograf',
        'book_chapter',
        'buku_referensi',
    ];

    private const FUNDED_PROPOSAL_STATUSES = [
        'didanai',
        'kontrak_aktif',
        'berjalan',
        'selesai',
        'disetujui_admin',
        'lolos',
        'approved',
        'contracted',
        'completed',
    ];

    public function __construct(
        protected ProposalService $proposalService
    ) {}

    /**
     * Daftar bundle target IKU 5 per tahun.
     * - Admin LPPM melihat seluruh bundle (draft & published).
     * - Admin Prodi hanya melihat bundle yang sudah berstatus published.
     */
    public function getPaginatedBundles(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $isLppmAdmin = $this->proposalService->isLppmAdmin($user);

        $query = Iku5Bundle::query()
            ->with([
                'createdByUser:id,name',
                'updatedByUser:id,name',
                'publishedByUser:id,name',
            ])
            ->withCount([
                'items as total_prodi_count',
                'items as configured_prodi_count' => fn ($q) => $q->where('is_configured', true),
            ]);

        if (! $isLppmAdmin) {
            $query->where('status', Iku5Bundle::STATUS_PUBLISHED);
        } elseif (! empty($filters['status']) && in_array($filters['status'], [Iku5Bundle::STATUS_DRAFT, Iku5Bundle::STATUS_PUBLISHED], true)) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['tahun_akademik']) && strtolower((string) $filters['tahun_akademik']) !== 'all') {
            $query->where('tahun_akademik', 'like', '%' . trim((string) $filters['tahun_akademik']) . '%');
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->where('nama_bundle', 'like', "%{$search}%")
                    ->orWhere('tahun_akademik', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        $allowedSort = ['tahun_akademik', 'nama_bundle', 'status', 'published_at', 'created_at'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'tahun_akademik';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $paginator = $query->orderBy($sortBy, $sortOrder)->orderByDesc('id')->paginate($perPage);
        $rangesByYear = $this->getActivePeriodRangesByYear();
        foreach ($paginator->items() as $bundleItem) {
            $bundleItem->setAttribute(
                'periode_akademik_ranges',
                $rangesByYear[(string) $bundleItem->tahun_akademik] ?? []
            );
        }

        return $paginator;
    }

    /**
     * Daftar opsi Tahun Akademik baku untuk pembuatan Bundle Target IKU 5 (2024/2025 s.d. 2035/2036).
     *
     * @return array{available_years: list<string>, existing_years: list<string>}
     */
    public function getBundleYearOptions(): array
    {
        $years = [];
        for ($startYear = 2024; $startYear <= 2035; $startYear++) {
            $years[] = $startYear . '/' . ($startYear + 1);
        }

        $existingYears = Iku5Bundle::query()
            ->distinct()
            ->pluck('tahun_akademik')
            ->filter()
            ->values()
            ->all();

        $periodYears = SippmPeriodeAkademik::query()
            ->distinct()
            ->pluck('tahun_akademik')
            ->filter()
            ->values()
            ->all();

        $availableYears = array_values(array_unique(array_merge($years, $existingYears, $periodYears)));
        sort($availableYears);

        return [
            'available_years' => $availableYears,
            'existing_years' => array_values($existingYears),
        ];
    }

    /**
     * Membuat bundle target IKU 5 untuk 1 tahun dan otomatis mengisi seluruh Prodi aktif SIAKAD.
     */
    public function createBundle(array $data, ?int $actorUserId = null): Iku5Bundle
    {
        return DB::transaction(function () use ($data, $actorUserId) {
            $tahun = trim((string) $data['tahun_akademik']);
            $nama = trim((string) ($data['nama_bundle'] ?? ''));
            if ($nama === '') {
                $nama = "Target IKU 5 TA {$tahun}";
            }

            $bundle = Iku5Bundle::create([
                'tahun_akademik' => $tahun,
                'nama_bundle' => $nama,
                'keterangan' => ! empty($data['keterangan']) ? trim((string) $data['keterangan']) : null,
                'status' => Iku5Bundle::STATUS_DRAFT,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);

            $activeProdis = ProgramStudi::query()
                ->where('is_active', true)
                ->orderBy('nama')
                ->get(['id']);

            foreach ($activeProdis as $prodi) {
                StandarIku5Prodi::create([
                    'bundle_id' => $bundle->id,
                    'program_studi_id' => (int) $prodi->id,
                    'tahun_akademik' => $tahun,
                    'target_publikasi_scopus' => 0,
                    'target_publikasi_sinta' => 0,
                    'target_hki_paten' => 0,
                    'target_buku_isbn' => 0,
                    'target_hibah_dikti' => 0,
                    'target_hibah_internal' => 0,
                    'min_capaian_iku' => 100,
                    'is_configured' => false,
                    'updated_by' => $actorUserId,
                ]);
            }

            return $this->loadBundleWithCounts($bundle->id);
        });
    }

    public function updateBundle(Iku5Bundle $bundle, array $data, ?int $actorUserId = null): Iku5Bundle
    {
        return DB::transaction(function () use ($bundle, $data, $actorUserId) {
            $nextTahun = array_key_exists('tahun_akademik', $data)
                ? trim((string) $data['tahun_akademik'])
                : $bundle->tahun_akademik;

            $bundle->update([
                'tahun_akademik' => $nextTahun,
                'nama_bundle' => array_key_exists('nama_bundle', $data)
                    ? trim((string) $data['nama_bundle'])
                    : $bundle->nama_bundle,
                'keterangan' => array_key_exists('keterangan', $data)
                    ? ($data['keterangan'] !== null ? trim((string) $data['keterangan']) : null)
                    : $bundle->keterangan,
                'updated_by' => $actorUserId,
            ]);

            if ($nextTahun !== '') {
                StandarIku5Prodi::where('bundle_id', $bundle->id)->update(['tahun_akademik' => $nextTahun]);
            }

            return $this->loadBundleWithCounts($bundle->id);
        });
    }

    public function deleteBundle(Iku5Bundle $bundle): bool
    {
        return DB::transaction(fn () => (bool) $bundle->delete());
    }

    /**
     * Menambahkan Program Studi aktif SIAKAD yang belum masuk ke dalam bundle.
     *
     * @return array{added_count: int, total_prodi_count: int, configured_prodi_count: int}
     */
    public function syncBundleProdis(Iku5Bundle $bundle, ?int $actorUserId = null): array
    {
        return DB::transaction(function () use ($bundle, $actorUserId) {
            $existingProdiIds = StandarIku5Prodi::where('bundle_id', $bundle->id)
                ->whereNotNull('program_studi_id')
                ->pluck('program_studi_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $missingProdis = ProgramStudi::query()
                ->where('is_active', true)
                ->when($existingProdiIds !== [], fn ($q) => $q->whereNotIn('id', $existingProdiIds))
                ->orderBy('nama')
                ->get(['id']);

            $addedCount = 0;
            foreach ($missingProdis as $prodi) {
                StandarIku5Prodi::create([
                    'bundle_id' => $bundle->id,
                    'program_studi_id' => (int) $prodi->id,
                    'tahun_akademik' => $bundle->tahun_akademik,
                    'target_publikasi_scopus' => 0,
                    'target_publikasi_sinta' => 0,
                    'target_hki_paten' => 0,
                    'target_buku_isbn' => 0,
                    'target_hibah_dikti' => 0,
                    'target_hibah_internal' => 0,
                    'min_capaian_iku' => 100,
                    'is_configured' => false,
                    'updated_by' => $actorUserId,
                ]);
                $addedCount++;
            }

            $fresh = $this->loadBundleWithCounts($bundle->id);

            return [
                'added_count' => $addedCount,
                'total_prodi_count' => (int) ($fresh->total_prodi_count ?? 0),
                'configured_prodi_count' => (int) ($fresh->configured_prodi_count ?? 0),
            ];
        });
    }

    /**
     * Mempublikasikan bundle target IKU 5 setelah memastikan seluruh prodi di dalamnya telah diatur.
     */
    public function publishBundle(Iku5Bundle $bundle, ?int $actorUserId = null): Iku5Bundle
    {
        return DB::transaction(function () use ($bundle, $actorUserId) {
            $items = StandarIku5Prodi::with('programStudi:id,nama,kode_prodi')
                ->where('bundle_id', $bundle->id)
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'bundle' => ['Bundle belum memiliki daftar Program Studi. Jalankan sinkronisasi Prodi SIAKAD terlebih dahulu.'],
                ]);
            }

            $unconfigured = $items->where('is_configured', false)->values();
            if ($unconfigured->isNotEmpty()) {
                $sampleNames = $unconfigured
                    ->take(3)
                    ->map(fn ($item) => $item->programStudi?->nama ?? "Prodi #{$item->program_studi_id}")
                    ->implode(', ');
                $count = $unconfigured->count();
                $suffix = $count > 3 ? ', dll.' : '';

                throw ValidationException::withMessages([
                    'bundle' => [
                        "Target belum lengkap: masih ada {$count} Program Studi yang belum diatur ({$sampleNames}{$suffix}). Lengkapi seluruh target prodi sebelum publish.",
                    ],
                ]);
            }

            $bundle->update([
                'status' => Iku5Bundle::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);

            return $this->loadBundleWithCounts($bundle->id);
        });
    }

    public function unpublishBundle(Iku5Bundle $bundle, ?int $actorUserId = null): Iku5Bundle
    {
        return DB::transaction(function () use ($bundle, $actorUserId) {
            $bundle->update([
                'status' => Iku5Bundle::STATUS_DRAFT,
                'published_at' => null,
                'published_by' => null,
                'updated_by' => $actorUserId,
            ]);

            return $this->loadBundleWithCounts($bundle->id);
        });
    }

    /**
     * Detail bundle beserta daftar target seluruh Prodi di dalamnya + realisasi live.
     * - Draft hanya dapat dilihat Admin LPPM.
     * - Published dapat dilihat Admin LPPM & Admin SIPPM Prodi (read-only untuk seluruh prodi).
     *
     * @return array<string, mixed>|null
     */
    public function getBundleDetail(User $user, int $bundleId, array $filters): ?array
    {
        $bundle = Iku5Bundle::query()
            ->with(['createdByUser:id,name', 'updatedByUser:id,name', 'publishedByUser:id,name'])
            ->withCount([
                'items as total_prodi_count',
                'items as configured_prodi_count' => fn ($q) => $q->where('is_configured', true),
            ])
            ->find($bundleId);

        if (! $bundle) {
            return null;
        }

        $isLppmAdmin = $this->proposalService->isLppmAdmin($user);
        if (! $isLppmAdmin && $bundle->status !== Iku5Bundle::STATUS_PUBLISHED) {
            abort(403, 'Bundle target IKU 5 ini masih berstatus Draft dan belum dipublikasikan oleh LPPM.');
        }

        $items = StandarIku5Prodi::with([
            'programStudi.fakultas:id,nama',
            'programStudi.kaprodi:id,nama_lengkap,nidn',
            'updatedByUser:id,name',
        ])
            ->where('bundle_id', $bundle->id)
            ->get();

        $prodis = $items->pluck('programStudi')->filter()->unique('id')->values();
        $yearTokens = $this->extractYearTokens((string) $bundle->tahun_akademik);

        $aggregated = $prodis->isNotEmpty()
            ? $this->computeAllProdiAggregations(
                $prodis,
                (string) $bundle->tahun_akademik,
                $yearTokens,
                includeItems: false,
                publishedOnly: false,
                forcedBundleId: $bundle->id,
                user: $user
            )
            : ['rows' => []];

        $rows = $aggregated['rows'];
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $filterFakultasId = ! empty($filters['fakultas_id']) ? (int) $filters['fakultas_id'] : null;
        $filterConfigured = trim((string) ($filters['configured'] ?? ''));

        $filtered = array_values(array_filter($rows, function (array $row) use ($search, $filterFakultasId, $filterConfigured): bool {
            if ($filterFakultasId !== null && (int) $row['fakultas_id'] !== $filterFakultasId) {
                return false;
            }
            if ($filterConfigured === 'configured' && ! $row['is_configured']) {
                return false;
            }
            if ($filterConfigured === 'unconfigured' && $row['is_configured']) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower($row['nama_prodi'] . ' ' . $row['kode_prodi'] . ' ' . $row['fakultas'] . ' ' . $row['kaprodi_nama']);
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $allowedSort = [
            'nama_prodi',
            'kode_prodi',
            'fakultas',
            'target_scopus',
            'target_sinta',
            'target_hki',
            'target_buku',
            'capaian_iku',
            'is_configured',
        ];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'nama_prodi';
        $sortOrder = ($filters['sort_order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        usort($filtered, function (array $a, array $b) use ($sortBy, $sortOrder): int {
            $va = $a[$sortBy] ?? '';
            $vb = $b[$sortBy] ?? '';
            $cmp = (is_bool($va) && is_bool($vb))
                ? ((int) $va <=> (int) $vb)
                : ((is_numeric($va) && is_numeric($vb)) ? ($va <=> $vb) : strcasecmp((string) $va, (string) $vb));

            return $sortOrder === 'desc' ? -$cmp : $cmp;
        });

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = count($filtered);
        $pagedItems = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $availableFakultas = Fakultas::query()
            ->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(fn ($f) => ['id' => (int) $f->id, 'nama' => (string) $f->nama])
            ->values()
            ->all();

        $rangesByYear = $this->getActivePeriodRangesByYear();
        $bundleRanges = $rangesByYear[(string) $bundle->tahun_akademik] ?? [];
        $bundle->setAttribute('periode_akademik_ranges', $bundleRanges);

        return [
            'bundle' => $bundle,
            'items' => array_values($pagedItems),
            'meta' => $this->buildPaginationMeta($total, $page, $perPage),
            'available_fakultas' => $availableFakultas,
            'periode_akademik_ranges' => $bundleRanges,
            'scope' => $isLppmAdmin ? 'global' : 'prodi',
        ];
    }

    /**
     * Daftar standar target IKU 5 per Program Studi.
     * - Admin LPPM melihat seluruh data.
     * - Admin Prodi melihat seluruh Prodi dari bundle yang sudah Published (read-only).
     */
    public function getPaginatedList(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $isLppmAdmin = $this->proposalService->isLppmAdmin($user);

        $query = StandarIku5Prodi::with([
            'bundle:id,tahun_akademik,nama_bundle,status,published_at',
            'programStudi.fakultas:id,nama',
            'unitKerja',
            'updatedByUser:id,name',
        ]);

        if (! $isLppmAdmin) {
            $query->where(function ($q): void {
                $q->whereHas('bundle', fn ($bq) => $bq->where('status', Iku5Bundle::STATUS_PUBLISHED))
                    ->orWhereNull('bundle_id');
            });
        }

        if (! empty($filters['bundle_id'])) {
            $query->where('bundle_id', (int) $filters['bundle_id']);
        }

        if (! empty($filters['tahun_akademik']) && strtolower((string) $filters['tahun_akademik']) !== 'all') {
            $query->where('tahun_akademik', $filters['tahun_akademik']);
        }

        if (! empty($filters['program_studi_id'])) {
            $query->where('program_studi_id', (int) $filters['program_studi_id']);
        }

        if (! empty($filters['unit_kerja_id'])) {
            $query->where('unit_kerja_id', (int) $filters['unit_kerja_id']);
        }

        if (! empty($filters['fakultas_id'])) {
            $fakultasId = (int) $filters['fakultas_id'];
            $query->whereHas('programStudi', fn ($q) => $q->where('fakultas_id', $fakultasId));
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->whereHas('programStudi', function ($pq) use ($search): void {
                    $pq->where('nama', 'like', "%{$search}%")
                        ->orWhere('kode_prodi', 'like', "%{$search}%")
                        ->orWhereHas('fakultas', fn ($fq) => $fq->where('nama', 'like', "%{$search}%"));
                })->orWhereHas('unitKerja', function ($uq) use ($search): void {
                    $uq->where('nama', 'like', "%{$search}%")
                        ->orWhere('kode', 'like', "%{$search}%");
                });
            });
        }

        $allowedSort = ['created_at', 'tahun_akademik', 'target_publikasi_scopus', 'target_publikasi_sinta', 'min_capaian_iku'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'tahun_akademik';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->orderByDesc('id')->paginate($perPage);
    }

    public function canAccessStandar(User $user, StandarIku5Prodi $standar): bool
    {
        if ($this->proposalService->isLppmAdmin($user)) {
            return true;
        }

        if ($standar->bundle_id === null) {
            return true;
        }

        return $standar->bundle?->status === Iku5Bundle::STATUS_PUBLISHED;
    }

    /**
     * Membuat atau memperbarui (upsert) standar target IKU 5 untuk suatu Program Studi.
     */
    public function upsertStandar(array $data, ?int $actorUserId = null): StandarIku5Prodi
    {
        return DB::transaction(function () use ($data, $actorUserId) {
            $bundleId = ! empty($data['bundle_id']) ? (int) $data['bundle_id'] : null;
            $tahunAkademik = trim((string) ($data['tahun_akademik'] ?? ''));

            if ($bundleId !== null) {
                $bundle = Iku5Bundle::findOrFail($bundleId);
                $tahunAkademik = $bundle->tahun_akademik;
            } elseif ($tahunAkademik !== '') {
                $existingBundle = Iku5Bundle::where('tahun_akademik', $tahunAkademik)->first();
                if ($existingBundle) {
                    $bundleId = $existingBundle->id;
                } else {
                    $createdBundle = Iku5Bundle::create([
                        'tahun_akademik' => $tahunAkademik,
                        'nama_bundle' => "Target IKU 5 TA {$tahunAkademik}",
                        'status' => Iku5Bundle::STATUS_PUBLISHED,
                        'published_at' => now(),
                        'published_by' => $actorUserId,
                        'created_by' => $actorUserId,
                        'updated_by' => $actorUserId,
                    ]);
                    $bundleId = $createdBundle->id;
                }
            }

            $match = ! empty($data['program_studi_id'])
                ? ['bundle_id' => $bundleId, 'program_studi_id' => (int) $data['program_studi_id']]
                : ['unit_kerja_id' => (int) $data['unit_kerja_id'], 'tahun_akademik' => $tahunAkademik];

            $payload = [
                'bundle_id' => $bundleId,
                'tahun_akademik' => $tahunAkademik,
                'target_publikasi_scopus' => (int) $data['target_publikasi_scopus'],
                'target_publikasi_sinta' => (int) $data['target_publikasi_sinta'],
                'target_hki_paten' => (int) $data['target_hki_paten'],
                'target_buku_isbn' => (int) $data['target_buku_isbn'],
                'target_hibah_dikti' => (int) ($data['target_hibah_dikti'] ?? 0),
                'target_hibah_internal' => (int) ($data['target_hibah_internal'] ?? 0),
                'min_capaian_iku' => (int) ($data['min_capaian_iku'] ?? 100),
                'is_configured' => true,
                'updated_by' => $actorUserId,
            ];

            if (! empty($data['unit_kerja_id'])) {
                $payload['unit_kerja_id'] = (int) $data['unit_kerja_id'];
            }

            $standar = StandarIku5Prodi::updateOrCreate($match, $payload);
            $wasCreated = $standar->wasRecentlyCreated;

            $fresh = $standar->fresh(['bundle:id,tahun_akademik,nama_bundle,status', 'programStudi.fakultas:id,nama', 'unitKerja', 'updatedByUser:id,name']);
            if ($fresh) {
                $fresh->wasRecentlyCreated = $wasCreated;
            }

            return $fresh ?? $standar;
        });
    }

    public function updateStandar(StandarIku5Prodi $standar, array $data, ?int $actorUserId = null): StandarIku5Prodi
    {
        return DB::transaction(function () use ($standar, $data, $actorUserId) {
            $standar->update(array_merge($data, [
                'is_configured' => true,
                'updated_by' => $actorUserId,
            ]));

            return $standar->fresh(['bundle:id,tahun_akademik,nama_bundle,status', 'programStudi.fakultas:id,nama', 'unitKerja', 'updatedByUser:id,name']);
        });
    }

    public function deleteStandar(StandarIku5Prodi $standar): bool
    {
        return DB::transaction(fn () => (bool) $standar->delete());
    }

    /**
     * Agregasi real-time Target IKU 5 (dari bundle Published) vs Realisasi seluruh Program Studi.
     * Admin SIPPM Prodi dapat memantau seluruh Prodi (read-only) untuk transparansi & jiwa kompetitif.
     *
     * @return array<string, mixed>
     */
    public function getMonitoringSummary(User $user, array $filters): array
    {
        $isGlobal = $this->proposalService->isLppmAdmin($user);
        $prodis = $this->queryActiveProdis();

        $tahunAkademik = trim((string) ($filters['tahun_akademik'] ?? ''));
        $yearTokens = $this->extractYearTokens($tahunAkademik);

        $availableYears = $this->collectAvailableAcademicYears(publishedOnly: ! $isGlobal);
        $availableFakultas = Fakultas::query()
            ->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(fn ($f) => ['id' => (int) $f->id, 'nama' => (string) $f->nama])
            ->values()
            ->all();

        if ($prodis->isEmpty()) {
            return [
                'items' => [],
                'meta' => $this->buildPaginationMeta(0, 1, max(1, (int) ($filters['per_page'] ?? 15))),
                'summary' => [
                    'total_prodi' => 0,
                    'mencapai' => 0,
                    'dalam_progres' => 0,
                    'perlu_perhatian' => 0,
                    'belum_diatur' => 0,
                ],
                'available_years' => $availableYears,
                'available_fakultas' => $availableFakultas,
                'scope' => $isGlobal ? 'global' : 'prodi',
            ];
        }

        $aggregated = $this->computeAllProdiAggregations(
            $prodis,
            $tahunAkademik,
            $yearTokens,
            includeItems: false,
            publishedOnly: true,
            forcedBundleId: null,
            user: $user
        );
        $rows = $aggregated['rows'];

        $summary = [
            'total_prodi' => count($rows),
            'mencapai' => count(array_filter($rows, fn ($r) => $r['status'] === 'mencapai')),
            'dalam_progres' => count(array_filter($rows, fn ($r) => $r['status'] === 'dalam_progres')),
            'perlu_perhatian' => count(array_filter($rows, fn ($r) => $r['status'] === 'perlu_perhatian')),
            'belum_diatur' => count(array_filter($rows, fn ($r) => $r['status'] === 'belum_diatur')),
        ];

        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $filterStatus = trim((string) ($filters['status'] ?? ''));
        $filterFakultasId = ! empty($filters['fakultas_id']) ? (int) $filters['fakultas_id'] : null;

        $filtered = array_values(array_filter($rows, function (array $row) use ($search, $filterStatus, $filterFakultasId): bool {
            if ($filterFakultasId !== null && (int) $row['fakultas_id'] !== $filterFakultasId) {
                return false;
            }
            if ($filterStatus !== '' && $row['status'] !== $filterStatus) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(
                    $row['nama_prodi'] . ' ' . $row['kode_prodi'] . ' ' . $row['fakultas'] . ' ' . $row['kaprodi_nama']
                );
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $allowedSort = [
            'nama_prodi',
            'kode_prodi',
            'fakultas',
            'capaian_iku',
            'target_scopus',
            'actual_scopus',
            'target_sinta',
            'actual_sinta',
            'target_hki',
            'actual_hki',
            'total_dosen',
        ];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'capaian_iku';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        usort($filtered, function (array $a, array $b) use ($sortBy, $sortOrder): int {
            $va = $a[$sortBy] ?? '';
            $vb = $b[$sortBy] ?? '';
            $cmp = (is_numeric($va) && is_numeric($vb))
                ? ($va <=> $vb)
                : strcasecmp((string) $va, (string) $vb);

            return $sortOrder === 'desc' ? -$cmp : $cmp;
        });

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = count($filtered);
        $pagedItems = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        return [
            'items' => array_values($pagedItems),
            'meta' => $this->buildPaginationMeta($total, $page, $perPage),
            'summary' => $summary,
            'available_years' => $availableYears,
            'available_fakultas' => $availableFakultas,
            'scope' => $isGlobal ? 'global' : 'prodi',
        ];
    }

    /**
     * Detail monitoring capaian IKU 5 untuk 1 Program Studi (read-only lintas prodi).
     *
     * @return array<string, mixed>|null
     */
    public function getProdiMonitoringDetail(User $user, int $programStudiId, array $filters): ?array
    {
        $prodi = ProgramStudi::with(['fakultas:id,nama', 'kaprodi:id,nama_lengkap,nidn'])
            ->find($programStudiId);

        if (! $prodi) {
            return null;
        }

        $tahunAkademik = trim((string) ($filters['tahun_akademik'] ?? ''));
        $yearTokens = $this->extractYearTokens($tahunAkademik);

        $aggregated = $this->computeAllProdiAggregations(
            collect([$prodi]),
            $tahunAkademik,
            $yearTokens,
            includeItems: true,
            publishedOnly: true,
            forcedBundleId: null,
            user: $user
        );
        $summaryRow = $aggregated['rows'][0] ?? null;
        $details = $aggregated['details'][$programStudiId] ?? [
            'dosen_contributions' => [],
            'publikasi' => [],
            'hki' => [],
            'hibah' => [],
        ];

        $rangesByYear = $this->getActivePeriodRangesByYear();

        return [
            'prodi' => $summaryRow,
            'available_years' => $this->collectAvailableAcademicYears(publishedOnly: ! $this->proposalService->isLppmAdmin($user)),
            'periode_akademik_ranges' => $tahunAkademik !== '' ? ($rangesByYear[$tahunAkademik] ?? []) : [],
            'dosen_contributions' => $details['dosen_contributions'],
            'publikasi' => $details['publikasi'],
            'hki' => $details['hki'],
            'hibah' => $details['hibah'],
        ];
    }

    /**
     * Ringkasan IKU 5 untuk Dashboard SIPPM (berdasarkan bundle Published; menampilkan seluruh prodi dengan prodi binaan di urutan atas).
     *
     * @return array<string, mixed>|null
     */
    public function getDashboardIku5Overview(User $user, ?string $selectedYear = null): ?array
    {
        if (! $this->proposalService->isLppmAdmin($user) && ! $this->proposalService->isProdiReviewerAdmin($user)) {
            return null;
        }

        $prodis = $this->queryActiveProdis();
        if ($prodis->isEmpty()) {
            return null;
        }

        $tahunAkademik = ($selectedYear && strtolower($selectedYear) !== 'all' && preg_match('/^\d{4}(?:\/\d{4})?$/', $selectedYear))
            ? $selectedYear
            : '';
        $yearTokens = $this->extractYearTokens($tahunAkademik);

        $aggregated = $this->computeAllProdiAggregations(
            $prodis,
            $tahunAkademik,
            $yearTokens,
            includeItems: false,
            publishedOnly: true,
            forcedBundleId: null,
            user: $user
        );
        $rows = $aggregated['rows'];

        // Prioritaskan prodi binaan sendiri di posisi teratas, lalu urutkan capaian tertinggi
        usort($rows, function (array $a, array $b): int {
            if ($a['is_own_prodi'] !== $b['is_own_prodi']) {
                return $a['is_own_prodi'] ? -1 : 1;
            }
            if ($a['capaian_iku'] !== $b['capaian_iku']) {
                return $b['capaian_iku'] <=> $a['capaian_iku'];
            }

            return strcasecmp($a['nama_prodi'], $b['nama_prodi']);
        });

        $isGlobal = $this->proposalService->isLppmAdmin($user);

        return [
            'scope' => $isGlobal ? 'global' : 'prodi',
            'prodi_items' => $rows,
            'total_prodi' => count($rows),
            'configured_prodi' => count(array_filter($rows, fn ($r) => $r['is_configured'])),
            'mencapai_count' => count(array_filter($rows, fn ($r) => $r['status'] === 'mencapai')),
        ];
    }

    private function loadBundleWithCounts(int $bundleId): Iku5Bundle
    {
        return Iku5Bundle::query()
            ->with(['createdByUser:id,name', 'updatedByUser:id,name', 'publishedByUser:id,name'])
            ->withCount([
                'items as total_prodi_count',
                'items as configured_prodi_count' => fn ($q) => $q->where('is_configured', true),
            ])
            ->findOrFail($bundleId);
    }

    /**
     * @return Collection<int, ProgramStudi>
     */
    private function queryActiveProdis(): Collection
    {
        return ProgramStudi::with(['fakultas:id,nama', 'kaprodi:id,nama_lengkap,nidn'])
            ->where('is_active', true)
            ->orderBy('nama')
            ->get();
    }

    /**
     * @param  Collection<int, ProgramStudi>  $prodis
     * @param  list<string>  $yearTokens
     * @return array{rows: list<array<string, mixed>>, details: array<int, array<string, mixed>>}
     */
    private function computeAllProdiAggregations(
        Collection $prodis,
        string $tahunAkademik,
        array $yearTokens,
        bool $includeItems = false,
        bool $publishedOnly = true,
        ?int $forcedBundleId = null,
        ?User $user = null
    ): array {
        $prodiIds = $prodis->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ownScopedIds = ($user !== null && ! $this->proposalService->isLppmAdmin($user))
            ? ($user->getSippmScopedProdiIds()?->map(fn ($id) => (int) $id)->all() ?? [])
            : [];

        $standardsQuery = StandarIku5Prodi::with([
            'bundle:id,tahun_akademik,nama_bundle,status,published_at',
            'updatedByUser:id,name',
        ])
            ->whereIn('program_studi_id', $prodiIds)
            ->orderByDesc('tahun_akademik')
            ->orderByDesc('id');

        if ($forcedBundleId !== null) {
            $standardsQuery->where('bundle_id', $forcedBundleId);
        } else {
            if ($publishedOnly) {
                $standardsQuery->where(function ($q): void {
                    $q->whereHas('bundle', fn ($bq) => $bq->where('status', Iku5Bundle::STATUS_PUBLISHED))
                        ->orWhereNull('bundle_id');
                });
            }

            if ($tahunAkademik !== '' && strtolower($tahunAkademik) !== 'all') {
                $standardsQuery->where(function ($q) use ($tahunAkademik, $yearTokens): void {
                    $q->where('tahun_akademik', $tahunAkademik);
                    foreach ($yearTokens as $yt) {
                        $q->orWhere('tahun_akademik', 'like', "%{$yt}%");
                    }
                });
            }
        }

        $standardsByProdi = [];
        foreach ($standardsQuery->get() as $std) {
            $pid = (int) $std->program_studi_id;
            if (! isset($standardsByProdi[$pid])) {
                $standardsByProdi[$pid] = $std;
            }
        }

        $dosens = Dosen::query()
            ->whereIn('program_studi_id', $prodiIds)
            ->get(['id', 'user_id', 'pegawai_id', 'program_studi_id', 'nama_lengkap', 'nidn']);

        $userIdsWithoutPegawai = $dosens->whereNull('pegawai_id')->pluck('user_id')->filter()->unique()->all();
        $pegawaiByUserId = $userIdsWithoutPegawai !== []
            ? Pegawai::whereIn('user_id', $userIdsWithoutPegawai)->pluck('id', 'user_id')->all()
            : [];

        $prodiIdByPegawaiId = [];
        $dosenMetaByPegawaiId = [];
        $dosenCountByProdi = array_fill_keys($prodiIds, 0);

        foreach ($dosens as $d) {
            $pid = (int) $d->program_studi_id;
            $dosenCountByProdi[$pid] = ($dosenCountByProdi[$pid] ?? 0) + 1;

            $pegId = $d->pegawai_id ?: ($pegawaiByUserId[$d->user_id] ?? null);
            if ($pegId) {
                $pegIdInt = (int) $pegId;
                $prodiIdByPegawaiId[$pegIdInt] = $pid;
                $dosenMetaByPegawaiId[$pegIdInt] = [
                    'pegawai_id' => $pegIdInt,
                    'program_studi_id' => $pid,
                    'nama_lengkap' => (string) $d->nama_lengkap,
                    'nidn' => $d->nidn,
                ];
            }
        }

        $stats = [];
        $details = [];
        foreach ($prodis as $p) {
            $pid = (int) $p->id;
            $stats[$pid] = [
                'scopus' => 0,
                'scopus_pending' => 0,
                'sinta' => 0,
                'sinta_pending' => 0,
                'hki' => 0,
                'hki_pending' => 0,
                'buku' => 0,
                'buku_pending' => 0,
                'hibah_dikti' => 0,
                'hibah_internal' => 0,
                'total_dana' => 0.0,
            ];
            if ($includeItems) {
                $details[$pid] = [
                    'dosen_map' => [],
                    'publikasi' => [],
                    'hki' => [],
                    'hibah' => [],
                ];
                foreach ($dosenMetaByPegawaiId as $pegId => $meta) {
                    if ($meta['program_studi_id'] === $pid) {
                        $details[$pid]['dosen_map'][$pegId] = [
                            'pegawai_id' => $pegId,
                            'nama_lengkap' => $meta['nama_lengkap'],
                            'nidn' => $meta['nidn'],
                            'scopus' => 0,
                            'sinta' => 0,
                            'hki' => 0,
                            'buku' => 0,
                            'hibah' => 0,
                            'pending' => 0,
                        ];
                    }
                }
            }
        }

        $allPeriodRangesByYear = $this->getActivePeriodRangesByYear();
        $targetRanges = ($tahunAkademik !== '' && strtolower($tahunAkademik) !== 'all')
            ? ($allPeriodRangesByYear[$tahunAkademik] ?? [])
            : [];
        $otherRanges = [];
        if ($tahunAkademik !== '' && strtolower($tahunAkademik) !== 'all') {
            foreach ($allPeriodRangesByYear as $yrKey => $yrRanges) {
                if ((string) $yrKey !== $tahunAkademik) {
                    foreach ($yrRanges as $r) {
                        $otherRanges[] = $r;
                    }
                }
            }
        }

        // 1. Publikasi Ilmiah
        $publikasiQuery = PublikasiIlmiah::query()
            ->with(['pegawai:id,nama_lengkap,nidn', 'proposal:id,program_studi_id']);

        foreach ($publikasiQuery->orderByDesc('id')->get() as $pub) {
            $pubDate = $this->resolvePublikasiEffectiveDate($pub);
            if (! $this->matchesAcademicWindow(
                $pubDate,
                $pub->volume_issue_tahun,
                $pub->sumber_sinkronisasi === 'sister' && $pubDate === null ? null : $pub->created_at,
                $tahunAkademik,
                $yearTokens,
                $targetRanges,
                $otherRanges
            )) {
                continue;
            }

            $pid = $this->resolveItemProdiId(
                $pub->proposal?->program_studi_id,
                $pub->pegawai_id,
                $prodiIdByPegawaiId
            );
            if ($pid === null || ! isset($stats[$pid])) {
                continue;
            }

            $statusVerif = strtolower((string) ($pub->status_verifikasi ?? ''));
            if ($statusVerif === 'rejected') {
                continue;
            }
            $isVerified = $statusVerif === 'verified' || ($pub->is_verified_lppm === true && $statusVerif !== 'pending');

            $bucket = $this->classifyPublikasiBucket($pub->indexing, $pub->jenis_publikasi);
            if ($bucket === 'scopus') {
                if ($isVerified) {
                    $stats[$pid]['scopus']++;
                } else {
                    $stats[$pid]['scopus_pending']++;
                }
            } elseif ($bucket === 'sinta') {
                if ($isVerified) {
                    $stats[$pid]['sinta']++;
                } else {
                    $stats[$pid]['sinta_pending']++;
                }
            }

            if ($includeItems) {
                $pegId = (int) ($pub->pegawai_id ?? 0);
                if ($pegId > 0 && isset($details[$pid]['dosen_map'][$pegId])) {
                    if ($isVerified && ($bucket === 'scopus' || $bucket === 'sinta')) {
                        $details[$pid]['dosen_map'][$pegId][$bucket]++;
                    } elseif (! $isVerified) {
                        $details[$pid]['dosen_map'][$pegId]['pending']++;
                    }
                }
                $details[$pid]['publikasi'][] = [
                    'id' => (int) $pub->id,
                    'dosen' => $pub->pegawai?->nama_lengkap ?? '-',
                    'nidn' => $pub->pegawai?->nidn ?? '-',
                    'judul' => (string) $pub->judul_artikel,
                    'jurnal' => (string) $pub->nama_jurnal_prosiding,
                    'tanggal' => $pub->tgl_terbit ? $pub->tgl_terbit->format('Y-m-d') : (string) ($pub->volume_issue_tahun ?? '-'),
                    'kategori' => strtoupper(str_replace('_', ' ', (string) ($pub->indexing ?: $pub->jenis_publikasi ?: 'LAINNYA'))),
                    'status_verifikasi' => $isVerified ? 'verified' : 'pending',
                    'link' => $pub->url_artikel,
                ];
            }
        }

        // 2. HKI & Buku
        $hkiQuery = HkiDanBuku::query()
            ->with(['pegawai:id,nama_lengkap,nidn', 'proposal:id,program_studi_id']);

        foreach ($hkiQuery->orderByDesc('id')->get() as $hki) {
            $dateText = $hki->tgl_terbit_catat ? $hki->tgl_terbit_catat->format('Y-m-d') : null;
            $effectiveHkiDate = $dateText ?? ($hki->created_at ? $hki->created_at->format('Y-m-d') : null);
            if (! $this->matchesAcademicWindow(
                $effectiveHkiDate,
                $dateText,
                $hki->created_at,
                $tahunAkademik,
                $yearTokens,
                $targetRanges,
                $otherRanges
            )) {
                continue;
            }

            $pid = $this->resolveItemProdiId(
                $hki->proposal?->program_studi_id,
                $hki->pegawai_id,
                $prodiIdByPegawaiId
            );
            if ($pid === null || ! isset($stats[$pid])) {
                continue;
            }

            $statusVerif = strtolower((string) ($hki->status_verifikasi ?? ''));
            if ($statusVerif === 'rejected') {
                continue;
            }
            $isVerified = $statusVerif === 'verified' || ($hki->is_verified_lppm === true && $statusVerif !== 'pending');
            $isBuku = in_array(strtolower((string) $hki->jenis_luaran), self::BUKU_LUARAN_TYPES, true);

            if ($isBuku) {
                if ($isVerified) {
                    $stats[$pid]['buku']++;
                } else {
                    $stats[$pid]['buku_pending']++;
                }
            } else {
                if ($isVerified) {
                    $stats[$pid]['hki']++;
                } else {
                    $stats[$pid]['hki_pending']++;
                }
            }

            if ($includeItems) {
                $pegId = (int) ($hki->pegawai_id ?? 0);
                if ($pegId > 0 && isset($details[$pid]['dosen_map'][$pegId])) {
                    if ($isVerified) {
                        $details[$pid]['dosen_map'][$pegId][$isBuku ? 'buku' : 'hki']++;
                    } else {
                        $details[$pid]['dosen_map'][$pegId]['pending']++;
                    }
                }
                $details[$pid]['hki'][] = [
                    'id' => (int) $hki->id,
                    'inventor' => $hki->pegawai?->nama_lengkap ?? '-',
                    'judul' => (string) $hki->judul,
                    'jenis' => strtoupper(str_replace('_', ' ', (string) $hki->jenis_luaran)),
                    'no_cipta' => (string) ($hki->nomor_pencatatan_isbn ?? '-'),
                    'tanggal' => $dateText ?? '-',
                    'status_verifikasi' => $isVerified ? 'verified' : 'pending',
                ];
            }
        }

        // 3. Hibah / Proposal Aktif Didanai
        $proposalQuery = ProposalKegiatan::query()
            ->whereIn('program_studi_id', $prodiIds)
            ->whereIn('status', self::FUNDED_PROPOSAL_STATUSES)
            ->with([
                'skema:id,nama,sumber_dana',
                'periode:id,tahun_anggaran,tgl_buka_proposal',
                'ketuaPegawai:id,nama_lengkap',
                'kontrak:id,proposal_id,dana_disetujui',
            ]);

        foreach ($proposalQuery->orderByDesc('id')->get() as $prop) {
            $propDate = $this->resolveProposalEffectiveDate($prop);
            if (! $this->matchesAcademicWindow(
                $propDate,
                $prop->periode?->tahun_anggaran,
                $prop->created_at,
                $tahunAkademik,
                $yearTokens,
                $targetRanges,
                $otherRanges
            )) {
                continue;
            }

            $pid = (int) $prop->program_studi_id;
            if (! isset($stats[$pid])) {
                continue;
            }

            $sumber = strtolower((string) ($prop->skema?->sumber_dana ?? 'internal'));
            $isDikti = str_contains($sumber, 'dikti')
                || str_contains($sumber, 'nasional')
                || str_contains($sumber, 'kementerian')
                || str_contains($sumber, 'kemdik')
                || str_contains($sumber, 'drtpm')
                || str_contains($sumber, 'bima')
                || str_contains($sumber, 'eksternal');

            if ($isDikti) {
                $stats[$pid]['hibah_dikti']++;
            } else {
                $stats[$pid]['hibah_internal']++;
            }

            $dana = (float) ($prop->kontrak?->dana_disetujui ?? $prop->anggaran_disetujui ?? $prop->anggaran_diajukan ?? 0);
            $stats[$pid]['total_dana'] += $dana;

            if ($includeItems) {
                $ketuaId = (int) ($prop->ketua_pegawai_id ?? 0);
                if ($ketuaId > 0 && isset($details[$pid]['dosen_map'][$ketuaId])) {
                    $details[$pid]['dosen_map'][$ketuaId]['hibah']++;
                }
                $details[$pid]['hibah'][] = [
                    'id' => (int) $prop->id,
                    'ketua' => $prop->ketuaPegawai?->nama_lengkap ?? '-',
                    'judul' => (string) $prop->judul,
                    'skema' => $prop->skema?->nama ?? '-',
                    'sumber' => $isDikti ? 'DIKTI / Eksternal' : 'Internal Kampus',
                    'dana' => $dana,
                    'status' => strtoupper(str_replace('_', ' ', (string) $prop->status)),
                ];
            }
        }

        $rows = [];
        foreach ($prodis as $prodi) {
            $pid = (int) $prodi->id;
            $std = $standardsByProdi[$pid] ?? null;
            $st = $stats[$pid];

            $isConfigured = $std !== null && (bool) ($std->is_configured ?? true);
            $targetScopus = (int) ($std?->target_publikasi_scopus ?? 0);
            $targetSinta = (int) ($std?->target_publikasi_sinta ?? 0);
            $targetHki = (int) ($std?->target_hki_paten ?? 0);
            $targetBuku = (int) ($std?->target_buku_isbn ?? 0);
            $targetDikti = (int) ($std?->target_hibah_dikti ?? 0);
            $targetInternal = (int) ($std?->target_hibah_internal ?? 0);
            $minCapaian = (int) ($std?->min_capaian_iku ?? 100);

            $totalTarget = $targetScopus + $targetSinta + $targetHki + $targetBuku + $targetDikti + $targetInternal;
            $totalActual = $st['scopus'] + $st['sinta'] + $st['hki'] + $st['buku'] + $st['hibah_dikti'] + $st['hibah_internal'];
            $totalPending = $st['scopus_pending'] + $st['sinta_pending'] + $st['hki_pending'] + $st['buku_pending'];

            if (! $isConfigured) {
                $capaian = $totalActual > 0 ? 100 : 0;
                $status = 'belum_diatur';
            } elseif ($totalTarget > 0) {
                $capaian = (int) min(999, round(($totalActual / $totalTarget) * 100));
                $status = $capaian >= $minCapaian
                    ? 'mencapai'
                    : ($capaian >= 50 ? 'dalam_progres' : 'perlu_perhatian');
            } else {
                $capaian = 100;
                $status = 'mencapai';
            }

            $rows[] = [
                'id' => $pid,
                'standar_id' => $std?->id ? (int) $std->id : null,
                'bundle_id' => $std?->bundle_id ? (int) $std->bundle_id : null,
                'kode_prodi' => (string) $prodi->kode_prodi,
                'nama_prodi' => (string) $prodi->nama,
                'jenjang' => (string) ($prodi->jenjang ?? ''),
                'fakultas_id' => (int) ($prodi->fakultas_id ?? 0),
                'fakultas' => (string) ($prodi->fakultas?->nama ?? '-'),
                'kaprodi_nama' => (string) ($prodi->kaprodi?->nama_lengkap ?? '-'),
                'tahun_akademik' => (string) ($std?->tahun_akademik ?? ($tahunAkademik !== '' && strtolower($tahunAkademik) !== 'all' ? $tahunAkademik : 'Semua Periode')),
                'is_configured' => $isConfigured,
                'is_own_prodi' => in_array($pid, $ownScopedIds, true),
                'total_dosen' => (int) ($dosenCountByProdi[$pid] ?? 0),
                'target_scopus' => $targetScopus,
                'actual_scopus' => $st['scopus'],
                'pending_scopus' => $st['scopus_pending'],
                'target_sinta' => $targetSinta,
                'actual_sinta' => $st['sinta'],
                'pending_sinta' => $st['sinta_pending'],
                'target_hki' => $targetHki,
                'actual_hki' => $st['hki'],
                'pending_hki' => $st['hki_pending'],
                'target_buku' => $targetBuku,
                'actual_buku' => $st['buku'],
                'pending_buku' => $st['buku_pending'],
                'target_dikti' => $targetDikti,
                'actual_dikti' => $st['hibah_dikti'],
                'target_internal' => $targetInternal,
                'actual_internal' => $st['hibah_internal'],
                'min_capaian_iku' => $minCapaian,
                'total_target' => $totalTarget,
                'total_actual' => $totalActual,
                'total_pending' => $totalPending,
                'total_dana' => (float) $st['total_dana'],
                'capaian_iku' => $capaian,
                'status' => $status,
                'updated_at' => optional($std?->updated_at)->toISOString(),
                'updated_by_nama' => $std?->updatedByUser?->name ?? null,
            ];

            if ($includeItems && isset($details[$pid])) {
                $contrib = array_values($details[$pid]['dosen_map']);
                usort($contrib, function (array $a, array $b): int {
                    $totA = $a['scopus'] + $a['sinta'] + $a['hki'] + $a['buku'] + $a['hibah'];
                    $totB = $b['scopus'] + $b['sinta'] + $b['hki'] + $b['buku'] + $b['hibah'];

                    return $totB !== $totA ? ($totB <=> $totA) : strcasecmp($a['nama_lengkap'], $b['nama_lengkap']);
                });
                $details[$pid]['dosen_contributions'] = $contrib;
                unset($details[$pid]['dosen_map']);
            }
        }

        return [
            'rows' => $rows,
            'details' => $details,
        ];
    }

    /**
     * @param  array<int, int>  $prodiIdByPegawaiId
     */
    private function resolveItemProdiId(?int $proposalProdiId, ?int $pegawaiId, array $prodiIdByPegawaiId): ?int
    {
        if ($proposalProdiId !== null && $proposalProdiId > 0) {
            return $proposalProdiId;
        }

        if ($pegawaiId !== null && isset($prodiIdByPegawaiId[$pegawaiId])) {
            return $prodiIdByPegawaiId[$pegawaiId];
        }

        return null;
    }

    private function classifyPublikasiBucket(?string $indexing, ?string $jenisPublikasi): string
    {
        $idx = strtolower(trim((string) $indexing));
        if (in_array($idx, ['scopus_q1', 'scopus_q2', 'scopus_q3', 'scopus_q4', 'wos'], true)) {
            return 'scopus';
        }
        if (str_starts_with($idx, 'sinta_')) {
            return 'sinta';
        }

        $jenis = strtolower(trim((string) $jenisPublikasi));
        if ($jenis === 'jurnal_internasional_bereputasi') {
            return 'scopus';
        }
        if ($jenis === 'jurnal_nasional_terakreditasi') {
            return 'sinta';
        }

        return 'lainnya';
    }

    /**
     * @return list<string>
     */
    private function extractYearTokens(string $tahunText): array
    {
        if ($tahunText === '' || strtolower($tahunText) === 'all') {
            return [];
        }

        preg_match_all('/\b((?:19|20)\d{2})\b/', $tahunText, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * @param  list<string>  $targetYears
     */
    private function matchesYearTokens(?string $textDate, mixed $createdAt, array $targetYears): bool
    {
        if ($targetYears === []) {
            return true;
        }

        $text = trim((string) $textDate);
        if ($text !== '' && preg_match_all('/\b((?:19|20)\d{2})\b/', $text, $m)) {
            foreach ($m[1] as $y) {
                if (in_array($y, $targetYears, true)) {
                    return true;
                }
            }

            return false;
        }

        if ($createdAt !== null) {
            return in_array($createdAt->format('Y'), $targetYears, true);
        }

        return false;
    }

    /**
     * Mengelompokkan rentang tanggal periode akademik aktif per tahun_akademik.
     *
     * @return array<string, list<array{id: int, semester: string, nama_periode: string, tanggal_mulai: string, tanggal_selesai: string}>>
     */
    private function getActivePeriodRangesByYear(): array
    {
        $periods = SippmPeriodeAkademik::query()
            ->where('is_active', true)
            ->orderBy('tanggal_mulai')
            ->get(['id', 'tahun_akademik', 'semester', 'nama_periode', 'tanggal_mulai', 'tanggal_selesai']);

        $grouped = [];
        foreach ($periods as $p) {
            if (! $p->tanggal_mulai || ! $p->tanggal_selesai) {
                continue;
            }
            $ta = trim((string) $p->tahun_akademik);
            $grouped[$ta][] = [
                'id' => (int) $p->id,
                'semester' => (string) $p->semester,
                'nama_periode' => (string) $p->nama_periode,
                'tanggal_mulai' => $p->tanggal_mulai->format('Y-m-d'),
                'tanggal_selesai' => $p->tanggal_selesai->format('Y-m-d'),
            ];
        }

        return $grouped;
    }

    private function resolvePublikasiEffectiveDate(PublikasiIlmiah $pub): ?string
    {
        if ($pub->tgl_terbit !== null) {
            return $pub->tgl_terbit->format('Y-m-d');
        }

        $volText = trim((string) ($pub->volume_issue_tahun ?? ''));
        if ($volText !== '' && preg_match('/\b((?:19|20)\d{2}-\d{2}-\d{2})\b/', $volText, $dm)) {
            return $dm[1];
        }

        if ($volText !== '' && preg_match('/\b((?:19|20)\d{2})\b/', $volText, $ym)) {
            $year = $ym[1];
            if ($pub->created_at !== null && $pub->created_at->format('Y') === $year) {
                return $pub->created_at->format('Y-m-d');
            }

            return "{$year}-01-01";
        }

        // Data SISTER tanpa tanggal & tanpa tahun ('Tahun Tidak Diketahui') tidak boleh memakai created_at agar tidak salah masuk bundle tahun berjalan
        if ($pub->sumber_sinkronisasi === 'sister' || str_contains(strtolower($volText), 'tidak diketahui')) {
            return null;
        }

        return $pub->created_at?->format('Y-m-d');
    }

    private function resolveProposalEffectiveDate(ProposalKegiatan $prop): ?string
    {
        if ($prop->tgl_mulai !== null) {
            return is_string($prop->tgl_mulai)
                ? substr($prop->tgl_mulai, 0, 10)
                : $prop->tgl_mulai->format('Y-m-d');
        }

        if ($prop->periode?->tgl_buka_proposal !== null) {
            return is_string($prop->periode->tgl_buka_proposal)
                ? substr($prop->periode->tgl_buka_proposal, 0, 10)
                : $prop->periode->tgl_buka_proposal->format('Y-m-d');
        }

        return $prop->created_at?->format('Y-m-d');
    }

    /**
     * @param  list<array{tanggal_mulai: string, tanggal_selesai: string}>  $ranges
     */
    private function isDateInRanges(?string $date, array $ranges): bool
    {
        if ($date === null || $date === '' || $ranges === []) {
            return false;
        }

        foreach ($ranges as $r) {
            if ($date >= $r['tanggal_mulai'] && $date <= $r['tanggal_selesai']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Memfilter luaran/hibah terhadap rentang tanggal periode akademik khusus agar tidak pernah terhitung ganda antar bundle.
     *
     * @param  list<string>  $yearTokens
     * @param  list<array{tanggal_mulai: string, tanggal_selesai: string}>  $targetRanges
     * @param  list<array{tanggal_mulai: string, tanggal_selesai: string}>  $otherRanges
     */
    private function matchesAcademicWindow(
        ?string $itemDate,
        ?string $fallbackText,
        mixed $fallbackCreatedAt,
        string $tahunAkademik,
        array $yearTokens,
        array $targetRanges,
        array $otherRanges
    ): bool {
        if ($tahunAkademik === '' || strtolower($tahunAkademik) === 'all') {
            return true;
        }

        if ($targetRanges !== []) {
            return $this->isDateInRanges($itemDate, $targetRanges);
        }

        if ($this->isDateInRanges($itemDate, $otherRanges)) {
            return false;
        }

        if ($yearTokens === []) {
            return true;
        }

        return $this->matchesYearTokens($fallbackText, $fallbackCreatedAt, $yearTokens);
    }

    /**
     * @return list<string>
     */
    private function collectAvailableAcademicYears(bool $publishedOnly = true): array
    {
        $bundleQuery = Iku5Bundle::query();
        if ($publishedOnly) {
            $bundleQuery->where('status', Iku5Bundle::STATUS_PUBLISHED);
        }

        $fromBundles = $bundleQuery->distinct()->pluck('tahun_akademik')->filter()->values()->all();
        $fromStandars = $publishedOnly
            ? []
            : StandarIku5Prodi::query()->distinct()->pluck('tahun_akademik')->filter()->values()->all();

        $curYear = (int) date('Y');
        $defaults = [
            ($curYear - 1) . '/' . $curYear,
            $curYear . '/' . ($curYear + 1),
        ];

        $merged = array_values(array_unique(array_merge($fromBundles, $fromStandars, $defaults)));
        rsort($merged);

        return $merged;
    }

    /**
     * @return array<string, int>
     */
    private function buildPaginationMeta(int $total, int $page, int $perPage): array
    {
        $lastPage = max(1, (int) ceil($total / $perPage));
        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to = $total > 0 ? min($page * $perPage, $total) : 0;

        return [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => $lastPage,
            'from' => $from,
            'to' => $to,
        ];
    }
}
