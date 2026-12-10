<?php

namespace App\Services\Siakad;

use App\Models\Lms\ForumPost;
use App\Models\Lms\ForumTopik;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Mahasiswa;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ForumService
{
    /**
     * Whitelist kolom yang boleh dipakai sebagai `sort_by` pada daftar topik.
     *
     * Nilai di luar daftar ini diabaikan dan jatuh ke default, bukan error,
     * supaya nama kolom tidak pernah masuk ke query secara bebas.
     *
     * @var array<int, string>
     */
    public const SORT_TOPIK = ['id', 'judul', 'is_pinned', 'created_at'];

    /**
     * Whitelist kolom yang boleh dipakai sebagai `sort_by` pada daftar pesan.
     *
     * @var array<int, string>
     */
    public const SORT_POST = ['id', 'created_at'];

    /**
     * Slug topik default ("Diskusi Umum") per kelas.
     *
     * Nilai domain tetap — disimpan pada kolom `lms_forum_topik.slug` yang
     * punya unique constraint bersama `kelas_id`, sehingga dua request
     * bersamaan tidak dapat membuat topik default ganda.
     */
    public const SLUG_TOPIK_DEFAULT = 'diskusi-umum';

    /**
     * Normalisasi parameter sorting terhadap whitelist kolom.
     *
     * Dipakai controller juga, supaya nilai yang echoed pada `meta.filters`
     * persis sama dengan yang benar-benar dipakai query builder.
     *
     * @param  array<int, string>  $allowed
     * @return array{0: string, 1: string}
     */
    public function normalisasiSort(string $sortBy, string $sortOrder, array $allowed): array
    {
        $field = in_array($sortBy, $allowed, true) ? $sortBy : $allowed[0];
        $direction = strtolower($sortOrder) === 'asc' ? 'asc' : 'desc';

        return [$field, $direction];
    }

    protected function assertAnggotaKelas(int $kelasId, int $userId): void
    {
        User::findOrFail($userId);

        $mahasiswaId = Mahasiswa::where('user_id', $userId)->value('id');
        if ($mahasiswaId) {
            $ikut = app(LmsService::class)->isMahasiswaEnrolledInKelas((int) $mahasiswaId, $kelasId);
            if (!$ikut) {
                throw ValidationException::withMessages([
                    'kelas' => ['Anda tidak terdaftar pada kelas perkuliahan ini.'],
                ]);
            }

            return;
        }

        $context = app(LmsService::class)->resolveKelasViewerContext($kelasId, $userId);

        if (!$context['is_pengampu'] && !$context['is_pengelola']) {
            throw ValidationException::withMessages([
                'kelas' => ['Anda tidak terdaftar pada kelas perkuliahan ini.'],
            ]);
        }
    }

    protected function namaPenulis(int $userId): string
    {
        $nama = Mahasiswa::where('user_id', $userId)->value('nama_lengkap')
            ?? Dosen::where('user_id', $userId)->value('nama_lengkap')
            ?? User::find($userId)?->name;

        return $nama ?: 'Pengguna';
    }

    /**
     * Daftar topik satu kelas.
     *
     * Endpoint ini read-only: TIDAK membuat topik "Diskusi Umum" otomatis.
     * Topik default dibuat lewat aksi eksplisit `ensureTopikUmum()` yang
     * dipanggil dari `POST /kelas/{kelasId}/forum/umum`.
     *
     * Paginasi dijalankan di level query builder (satu COUNT + satu SELECT per
     * halaman), bukan dengan mengambil seluruh baris lalu di-slice.
     */
    public function listTopik(
        int $kelasId,
        int $userId,
        int $perPage = 15,
        string $sortBy = 'id',
        string $sortOrder = 'asc',
        ?int $pertemuanId = null
    ): LengthAwarePaginator {
        $kelas = Kelas::with('mataKuliah')->findOrFail($kelasId);
        $this->assertAnggotaKelas($kelasId, $userId);
        $perPage = min(100, max(1, $perPage));
        [$sortField, $direction] = $this->normalisasiSort($sortBy, $sortOrder, self::SORT_TOPIK);

        // `is_pinned` selalu jadi kunci pertama supaya topik terkunci tidak
        // tenggelam; `id` jadi kunci terakhir sebagai penentu stabil (tie-break).
        $paginator = ForumTopik::where('kelas_id', $kelas->id)
            ->when($pertemuanId !== null, fn ($q) => $q->where('pertemuan_id', $pertemuanId))
            ->withCount('posts')
            ->orderByDesc('is_pinned')
            ->orderBy($sortField, $direction)
            ->orderBy('id')
            ->paginate($perPage);

        // Ringkas per topik untuk preview daftar. post_terakhir diambil dengan
        // satu query untuk seluruh halaman, bukan satu query per topik.
        $terakhir = ForumPost::whereIn('topik_id', collect($paginator->items())->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('topik_id')
            ->map(fn ($posts) => $posts->last());

        $paginator->setCollection(
            collect($paginator->items())->map(function (ForumTopik $t) use ($terakhir) {
                $last = $terakhir->get($t->id);

                return [
                    'id' => $t->id,
                    'judul' => $t->judul,
                    'slug' => $t->slug,
                    'pertemuan_id' => $t->pertemuan_id,
                    'is_pinned' => $t->is_pinned,
                    'total_post' => $t->posts_count ?? 0,
                    'post_terakhir' => $last ? [
                        'nama_penulis' => $last->nama_penulis,
                        'isi' => mb_substr($last->isi, 0, 120),
                        'created_at' => $last->created_at?->toIso8601String(),
                    ] : null,
                ];
            })
        );

        return $paginator;
    }

    /**
     * Pastikan kelas punya topik default "Diskusi Umum" — idempoten.
     *
     * Dipakai oleh aksi eksplisit `POST /kelas/{kelasId}/forum/umum`, bukan
     * dari endpoint baca. Pembuatan memakai `firstOrCreate` dengan kunci alami
     * `slug` (unique per kelas) sehingga dua request bersamaan tidak
     * menghasilkan topik default ganda.
     */
    public function ensureTopikUmum(int $kelasId, int $userId): ForumTopik
    {
        $kelas = Kelas::with('mataKuliah')->findOrFail($kelasId);
        $this->assertAnggotaKelas($kelasId, $userId);

        $topik = ForumTopik::firstOrCreate(
            [
                'kelas_id' => $kelas->id,
                'slug' => self::SLUG_TOPIK_DEFAULT,
            ],
            [
                'judul' => 'Diskusi Umum Kelas ' . ($kelas->mataKuliah?->nama ?? $kelas->nama_kelas),
                'dibuat_oleh' => $userId,
            ]
        );

        // `firstOrCreate` sudah idempoten; audit hanya dicatat saat benar-benar
        // membuat (t Newly created), bukan saat topik sudah ada.
        if ($topik->wasRecentlyCreated) {
            try {
                AuditLogService::record(
                    module: 'LMS',
                    action: 'create',
                    tableName: 'lms_forum_topik',
                    recordId: $topik->id,
                    oldValues: null,
                    newValues: $topik->getAttributes()
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log buat topik forum default: ' . $e->getMessage());
            }
        }

        return $topik;
    }

    /**
     * Daftar topik forum dari SELURUH kelas yang bisa diakses user (agregat module-level).
     *
     * Berbeda dengan listTopik() per kelas, method ini:
     * - TIDAK membuat topik "Diskusi Umum" otomatis bila kelas belum punya topik.
     *   Endpoint agregat bersifat read-only, jadi GET tidak boleh menulis data.
     * - Pagination dilakukan di level database.
     *
     * @param  array<int>|null  $kelasIds  null = semua kelas (privileged)
     */
    public function listTopikAggregate(
        ?array $kelasIds,
        int $perPage = 15,
        ?string $search = null,
        string $sortBy = 'id',
        string $sortOrder = 'desc',
        ?int $tahunAkademikId = null,
        ?int $kelasId = null,
        ?bool $isPinned = null
    ): LengthAwarePaginator {
        $query = ForumTopik::with(['kelas.mataKuliah', 'kelas.tahunAkademik'])
            ->withCount('posts');

        if ($kelasIds !== null) {
            $query->whereIn('kelas_id', $kelasIds ?: [0]);
        }

        // Filter kelas tunggal tetap harus intersecting dengan $kelasIds, sehingga
        // user tidak bisa menebak kelas di luar haknya hanya lewat kelas_id.
        if ($kelasId) {
            $query->whereIn('kelas_id', $kelasIds === null ? [$kelasId] : array_values(array_intersect($kelasIds, [$kelasId])));
        }

        $effectiveTahunAkademikId = $tahunAkademikId ?? \App\Models\Siakad\TahunAkademik::where('is_active', true)->orderByDesc('kode')->orderByDesc('id')->value('id');
        if ($effectiveTahunAkademikId && !$kelasId) {
            $query->whereHas('kelas', function ($q) use ($effectiveTahunAkademikId) {
                $q->where('tahun_akademik_id', $effectiveTahunAkademikId);
            });
        } elseif ($tahunAkademikId && $kelasId) {
            $query->whereHas('kelas', function ($q) use ($tahunAkademikId) {
                $q->where('tahun_akademik_id', $tahunAkademikId);
            });
        }

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                  ->orWhereHas('kelas', function ($kelas) use ($search) {
                      $kelas->where('nama_kelas', 'like', "%{$search}%")
                            ->orWhere('kode_kelas', 'like', "%{$search}%")
                            ->orWhereHas('mataKuliah', function ($mk) use ($search) {
                                $mk->where('nama', 'like', "%{$search}%")
                                   ->orWhere('kode_mk', 'like', "%{$search}%");
                            });
                  });
            });
        }

        // Filter sematan: null berarti "semua", bukan "tidak bersemat".
        if ($isPinned !== null) {
            $query->where('is_pinned', $isPinned);
        }

        [$sortField, $direction] = $this->normalisasiSort($sortBy, $sortOrder, self::SORT_TOPIK);

        return $query->orderByDesc('is_pinned')
            ->orderBy($sortField, $direction)
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function createTopik(int $kelasId, array $data, int $userId): ForumTopik
    {
        Kelas::findOrFail($kelasId);
        $this->assertAnggotaKelas($kelasId, $userId);

        return ForumTopik::create([
            'kelas_id' => $kelasId,
            'pertemuan_id' => $data['pertemuan_id'] ?? null,
            'judul' => $data['judul'],
            'dibuat_oleh' => $userId,
            'is_pinned' => $data['is_pinned'] ?? false,
        ]);
    }

    public function deleteTopik(int $topikId): bool
    {
        return (bool) ForumTopik::findOrFail($topikId)->delete();
    }

    /**
     * Ubah judul / status pin topik.
     *
     * Hak pengelolaan sudah diperiksa `ForumTopikPolicy::update()` di
     * controller; service tetap memastikan pengguna adalah anggota kelas.
     */
    public function updateTopik(int $topikId, array $data, int $userId): ForumTopik
    {
        $topik = ForumTopik::findOrFail($topikId);
        $this->assertAnggotaKelas($topik->kelas_id, $userId);

        $topik->fill([
            'judul' => $data['judul'],
            'is_pinned' => $data['is_pinned'] ?? $topik->is_pinned,
        ]);
        $topik->save();

        return $topik;
    }

    public function listPost(
        int $topikId,
        int $userId,
        int $perPage = 15,
        string $sortBy = 'id',
        string $sortOrder = 'asc'
    ): LengthAwarePaginator {
        $topik = ForumTopik::findOrFail($topikId);
        $this->assertAnggotaKelas($topik->kelas_id, $userId);

        $perPage = min(100, max(1, $perPage));
        [$sortField, $direction] = $this->normalisasiSort($sortBy, $sortOrder, self::SORT_POST);

        return ForumPost::withTrashed()
            ->where('topik_id', $topikId)
            ->whereNull('parent_id')
            ->with('balasan')
            ->orderBy($sortField, $direction)
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Pengambilan pesan forum secara efisien (delta sync `since`/`after_id`,
     * cursor riwayat `before_id`, atau window terbaru `latest`).
     *
     * Mengurangi query berulang dan payload JSON besar saat chat panjang & polling aktif.
     *
     * @param  array{per_page?:int,after_id?:int,before_id?:int,since?:string|null,latest?:bool}  $options
     * @return array{mode:string,items:array<int,ForumPost>,meta:array<string,mixed>}
     */
    public function listPostEfficient(int $topikId, int $userId, array $options): array
    {
        $topik = ForumTopik::findOrFail($topikId);
        $this->assertAnggotaKelas($topik->kelas_id, $userId);

        $perPage = min(100, max(1, (int) ($options['per_page'] ?? 30)));
        $afterId = max(0, (int) ($options['after_id'] ?? 0));
        $beforeId = max(0, (int) ($options['before_id'] ?? 0));
        $sinceRaw = isset($options['since']) ? trim((string) $options['since']) : '';
        $serverTime = now()->toIso8601String();
        $totalRoots = ForumPost::withTrashed()->where('topik_id', $topikId)->whereNull('parent_id')->count();

        if ($sinceRaw !== '' || $afterId > 0) {
            $sinceCarbon = null;
            if ($sinceRaw !== '') {
                try {
                    $sinceCarbon = Carbon::parse($sinceRaw);
                } catch (\Throwable) {
                    $sinceCarbon = null;
                }
            }

            $query = ForumPost::withTrashed()
                ->where('topik_id', $topikId)
                ->whereNull('parent_id')
                ->where(function ($q) use ($afterId, $sinceCarbon) {
                    if ($afterId > 0) {
                        $q->where('id', '>', $afterId);
                    }
                    if ($sinceCarbon) {
                        $method = $afterId > 0 ? 'orWhere' : 'where';
                        $q->{$method}('updated_at', '>', $sinceCarbon)
                            ->orWhere('deleted_at', '>', $sinceCarbon)
                            ->orWhereHas('balasan', fn ($b) => $b->withTrashed()->where(function ($sub) use ($sinceCarbon) {
                                $sub->where('updated_at', '>', $sinceCarbon)
                                    ->orWhere('deleted_at', '>', $sinceCarbon);
                            }));
                    }
                })
                ->with('balasan')
                ->orderBy('id', 'asc')
                ->limit(50);

            $items = $query->get()->values()->all();

            return [
                'mode' => 'delta',
                'items' => $items,
                'meta' => [
                    'current_page' => 1,
                    'per_page' => $perPage,
                    'total' => $totalRoots,
                    'last_page' => 1,
                    'server_time' => $serverTime,
                    'has_more_older' => false,
                ],
            ];
        }

        if ($beforeId > 0) {
            $rows = ForumPost::withTrashed()
                ->where('topik_id', $topikId)
                ->whereNull('parent_id')
                ->where('id', '<', $beforeId)
                ->with('balasan')
                ->orderByDesc('id')
                ->limit($perPage + 1)
                ->get();

            $hasMoreOlder = $rows->count() > $perPage;
            $items = $rows->take($perPage)->sortBy('id')->values()->all();

            return [
                'mode' => 'older',
                'items' => $items,
                'meta' => [
                    'current_page' => 1,
                    'per_page' => $perPage,
                    'total' => $totalRoots,
                    'last_page' => max(1, (int) ceil($totalRoots / $perPage)),
                    'server_time' => $serverTime,
                    'has_more_older' => $hasMoreOlder,
                ],
            ];
        }

        // Default efficient window (`latest`): ambil N thread terbaru, lalu urutkan kronologis.
        $rows = ForumPost::withTrashed()
            ->where('topik_id', $topikId)
            ->whereNull('parent_id')
            ->with('balasan')
            ->orderByDesc('id')
            ->limit($perPage + 1)
            ->get();

        $hasMoreOlder = $rows->count() > $perPage;
        $items = $rows->take($perPage)->sortBy('id')->values()->all();

        return [
            'mode' => 'latest',
            'items' => $items,
            'meta' => [
                'current_page' => 1,
                'per_page' => $perPage,
                'total' => $totalRoots,
                'last_page' => max(1, (int) ceil($totalRoots / $perPage)),
                'server_time' => $serverTime,
                'has_more_older' => $hasMoreOlder,
            ],
        ];
    }

    public function createPost(int $topikId, array $data, int $userId): ForumPost
    {
        $topik = ForumTopik::findOrFail($topikId);
        $this->assertAnggotaKelas($topik->kelas_id, $userId);

        if (!empty($data['parent_id'])) {
            $parent = ForumPost::findOrFail($data['parent_id']);
            if ((int) $parent->topik_id !== (int) $topikId || $parent->parent_id !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Balasan hanya satu level dan harus dalam topik yang sama.'],
                ]);
            }
        }

        return ForumPost::create([
            'topik_id' => $topikId,
            'parent_id' => $data['parent_id'] ?? null,
            'user_id' => $userId,
            'nama_penulis' => $this->namaPenulis($userId),
            'isi' => $data['isi'],
        ]);
    }

    /**
     * Hapus satu pesan beserta balasannya.
     *
     * Otorisasi pemilik vs pengelola kelas sudah ditangani ForumPostPolicy di
     * controller, jadi service ini murni operasi persist.
     */
    public function deletePost(int $postId, ?int $deletedByUserId = null): bool
    {
        $post = ForumPost::findOrFail($postId);
        if ($deletedByUserId !== null) {
            $post->deleted_by = $deletedByUserId;
            $post->deleted_by_name = $this->namaPenulis($deletedByUserId);
            $post->save();
        }

        return (bool) $post->delete();
    }

    /**
     * Edit isi pesan forum.
     *
     * Hak mengedit (pemilik pesan / pengelola kelas) diperiksa
     * `ForumPostPolicy::update()` di controller; service tetap memastikan
     * pengguna adalah anggota kelas dari topik terkait.
     */
    public function updatePost(int $postId, array $data, int $userId): ForumPost
    {
        $post = ForumPost::findOrFail($postId);
        $topik = ForumTopik::findOrFail($post->topik_id);
        $this->assertAnggotaKelas($topik->kelas_id, $userId);

        $post->update(['isi' => $data['isi']]);

        return $post;
    }
}
