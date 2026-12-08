<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\User;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\Sippm\LuaranService;
use App\Services\Sippm\ProposalService;
use App\Services\Sippm\SisterLuaranSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LuaranSippmController extends Controller
{
    protected $luaranService;
    protected $syncService;
    protected ProposalService $proposalService;

    public function __construct(
        LuaranService $luaranService,
        \App\Services\Sippm\PublikasiSyncService $syncService,
        ProposalService $proposalService
    ) {
        $this->luaranService = $luaranService;
        $this->syncService = $syncService;
        $this->proposalService = $proposalService;
    }

    public function fetchExternalPublikasi(Request $request)
    {
        Gate::authorize('sippm.luaran.read');

        $validated = $request->validate([
            'source' => 'required|in:doi,scopus,sinta',
            'identifier' => 'required|string|max:255',
        ]);

        try {
            $data = $this->syncService->fetchExternalData($validated['source'], $validated['identifier']);
            return response()->json([
                'status' => 'success',
                'message' => 'Data publikasi berhasil ditarik dari ' . strtoupper($validated['source']),
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function importExternalPublikasi(Request $request)
    {
        Gate::authorize('sippm.luaran.create');

        $this->enforceNonAdminOwnPegawaiInput($request);

        $validated = $request->validate([
            'pegawai_id' => 'required|exists:simpeg_pegawai,id',
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'judul_artikel' => 'required|string',
            'jenis_publikasi' => 'required|string',
            'nama_jurnal_prosiding' => 'required|string',
            'indexing' => 'nullable|string',
            'volume_issue_tahun' => 'nullable|string',
            'doi' => 'nullable|string',
            'url_artikel' => 'nullable|string',
            'scopus_eid' => 'nullable|string',
            'sinta_article_id' => 'nullable|string',
            'citation_count' => 'nullable|integer',
            'publisher' => 'nullable|string',
        ]);

        $this->assertCanAttachProposal($request->user(), $validated['proposal_id'] ?? null);

        $pegawai = \App\Models\Simpeg\Pegawai::findOrFail($validated['pegawai_id']);
        $publikasi = $this->syncService->importExternalPublikasi($pegawai, $validated, $validated['proposal_id'] ?? null);

        return response()->json([
            'status' => 'success',
            'message' => 'Data publikasi berhasil di-import dan disinkronkan ke sistem.',
            'data' => $publikasi,
        ], 201);
    }

    public function indexPublikasi(Request $request)
    {
        Gate::authorize('sippm.luaran.read');

        $query = PublikasiIlmiah::with(['proposal', 'pegawai']);

        if ($request->user()) {
            $this->applyLuaranUserScope($query, $request->user());
        }

        if ($request->filled('pegawai_id')) {
            $query->where('pegawai_id', $request->pegawai_id);
        }

        if ($request->filled('indexing') && $request->input('indexing') !== 'all') {
            $query->where('indexing', $request->indexing);
        }

        if ($request->filled('jenis_publikasi') && $request->input('jenis_publikasi') !== 'all') {
            $query->where('jenis_publikasi', $request->input('jenis_publikasi'));
        }

        if ($request->filled('sumber_sinkronisasi') && $request->input('sumber_sinkronisasi') !== 'all') {
            $sumber = strtolower((string) $request->input('sumber_sinkronisasi'));
            if ($sumber === 'manual') {
                $query->where(function ($q) {
                    $q->whereNull('sumber_sinkronisasi')->orWhere('sumber_sinkronisasi', 'manual')->orWhere('sumber_sinkronisasi', '');
                });
            } else {
                $query->where('sumber_sinkronisasi', $sumber);
            }
        }

        if ($request->has('is_verified_lppm') && $request->input('is_verified_lppm') !== '' && $request->input('is_verified_lppm') !== 'all') {
            $val = strtolower((string) $request->input('is_verified_lppm'));
            if (in_array($val, ['verified', 'true', '1'], true)) {
                $query->where('is_verified_lppm', true);
            } elseif (in_array($val, ['pending', 'unverified', 'false', '0'], true)) {
                $query->where('is_verified_lppm', false);
            }
        }

        if ($request->filled('tahun')) {
            $tahun = trim((string) $request->input('tahun'));
            $query->where(function ($q) use ($tahun) {
                $q->where('volume_issue_tahun', 'like', "%{$tahun}%");
                if (preg_match('/^\d{4}$/', $tahun)) {
                    $q->orWhereYear('created_at', (int) $tahun);
                }
            });
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('judul_artikel', 'like', "%{$search}%")
                    ->orWhere('nama_jurnal_prosiding', 'like', "%{$search}%")
                    ->orWhere('doi', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($pq) use ($search) {
                        $pq->where('nama_lengkap', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSorts = ['id', 'judul_artikel', 'nama_jurnal_prosiding', 'indexing', 'jenis_publikasi', 'is_verified_lppm', 'created_at', 'synced_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'created_at';
        $sortOrder = strtolower((string) $request->input('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        $publikasi = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar publikasi ilmiah berhasil diambil.',
            'data' => $publikasi,
        ]);
    }

    public function storePublikasi(Request $request)
    {
        Gate::authorize('sippm.luaran.create');

        $this->enforceNonAdminOwnPegawaiInput($request);
        if (!$request->has('pegawai_id') && $request->user()?->pegawai_id) {
            $request->merge(['pegawai_id' => $request->user()->pegawai_id]);
        }
        if ($request->has('nama_jurnal') && !$request->has('nama_jurnal_prosiding')) {
            $request->merge(['nama_jurnal_prosiding' => $request->input('nama_jurnal')]);
        }
        if ($request->has('doi_url') && !$request->has('doi')) {
            $request->merge(['doi' => $request->input('doi_url')]);
        }
        if ($request->has('tahun') && !$request->has('volume_issue_tahun')) {
            $request->merge(['volume_issue_tahun' => 'Tahun ' . $request->input('tahun')]);
        }
        if ($request->has('kategori_publikasi') && !$request->has('jenis_publikasi')) {
            $kat = $request->input('kategori_publikasi');
            $mapped = PublikasiIlmiah::KATEGORI_MAP[$kat] ?? ['jenis' => 'jurnal_nasional_terakreditasi', 'indexing' => 'lainnya'];
            $request->merge([
                'jenis_publikasi' => $mapped['jenis'],
                'indexing' => $request->input('indexing', $mapped['indexing']),
            ]);
        }

        $validated = $request->validate([
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'pegawai_id' => 'required|exists:simpeg_pegawai,id',
            'judul_artikel' => 'required|string',
            'jenis_publikasi' => 'required|in:jurnal_internasional_bereputasi,jurnal_nasional_terakreditasi,prosiding_internasional,prosiding_nasional,jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'required|string|max:255',
            'indexing' => 'nullable|in:scopus_q1,scopus_q2,scopus_q3,scopus_q4,sinta_1,sinta_2,sinta_3,sinta_4,sinta_5,sinta_6,wos,lainnya',
            'volume_issue_tahun' => 'required|string|max:100',
            'doi' => 'nullable|string|max:150',
            'url_artikel' => 'nullable|string|max:255',
            'file_artikel' => 'nullable|string|max:255',
        ]);

        $this->assertCanAttachProposal($request->user(), $validated['proposal_id'] ?? null);

        $publikasi = $this->luaranService->createPublikasi($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi ilmiah berhasil didaftarkan.',
            'data' => $publikasi,
        ], 201);
    }

    public function indexHki(Request $request)
    {
        Gate::authorize('sippm.luaran.read');

        $query = HkiDanBuku::with(['proposal', 'pegawai']);

        if ($request->user()) {
            $this->applyLuaranUserScope($query, $request->user());
        }

        if ($request->filled('pegawai_id')) {
            $query->where('pegawai_id', $request->pegawai_id);
        }

        if ($request->filled('jenis_luaran') && $request->input('jenis_luaran') !== 'all') {
            $query->where('jenis_luaran', $request->input('jenis_luaran'));
        }

        if ($request->filled('sumber_sinkronisasi') && $request->input('sumber_sinkronisasi') !== 'all') {
            $sumber = strtolower((string) $request->input('sumber_sinkronisasi'));
            if ($sumber === 'manual') {
                $query->where(function ($q) {
                    $q->whereNull('sumber_sinkronisasi')->orWhere('sumber_sinkronisasi', 'manual')->orWhere('sumber_sinkronisasi', '');
                });
            } else {
                $query->where('sumber_sinkronisasi', $sumber);
            }
        }

        if ($request->has('is_verified_lppm') && $request->input('is_verified_lppm') !== '' && $request->input('is_verified_lppm') !== 'all') {
            $val = strtolower((string) $request->input('is_verified_lppm'));
            if (in_array($val, ['verified', 'true', '1'], true)) {
                $query->where('is_verified_lppm', true);
            } elseif (in_array($val, ['pending', 'unverified', 'false', '0'], true)) {
                $query->where('is_verified_lppm', false);
            }
        }

        if ($request->filled('tahun') && preg_match('/^\d{4}$/', trim((string) $request->input('tahun')))) {
            $tahun = (int) trim((string) $request->input('tahun'));
            $query->where(function ($q) use ($tahun) {
                $q->whereYear('tgl_terbit_catat', $tahun)
                  ->orWhere(function ($sub) use ($tahun) {
                      $sub->whereNull('tgl_terbit_catat')->whereYear('created_at', $tahun);
                  });
            });
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('nomor_pencatatan_isbn', 'like', "%{$search}%")
                    ->orWhere('penerbit_lembaga', 'like', "%{$search}%")
                    ->orWhere('jenis_luaran', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($pq) use ($search) {
                        $pq->where('nama_lengkap', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSorts = ['id', 'judul', 'jenis_luaran', 'nomor_pencatatan_isbn', 'penerbit_lembaga', 'tgl_terbit_catat', 'is_verified_lppm', 'created_at', 'synced_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'created_at';
        $sortOrder = strtolower((string) $request->input('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        $hki = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar HKI & buku berhasil diambil.',
            'data' => $hki,
        ]);
    }

    public function storeHki(Request $request)
    {
        Gate::authorize('sippm.luaran.create');

        $this->enforceNonAdminOwnPegawaiInput($request);
        if (!$request->has('pegawai_id') && $request->user()?->pegawai_id) {
            $request->merge(['pegawai_id' => $request->user()->pegawai_id]);
        }
        if ($request->has('judul_hki') && !$request->has('judul')) {
            $request->merge(['judul' => $request->input('judul_hki')]);
        }
        if ($request->has('nomor_pendaftaran') && !$request->has('nomor_pencatatan_isbn')) {
            $request->merge(['nomor_pencatatan_isbn' => $request->input('nomor_pendaftaran')]);
        }
        if ($request->has('kategori_hki') && !$request->has('jenis_luaran')) {
            $kat = $request->input('kategori_hki');
            $request->merge(['jenis_luaran' => HkiDanBuku::KATEGORI_MAP[$kat] ?? 'hak_cipta']);
        }

        $validated = $request->validate([
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'pegawai_id' => 'required|exists:simpeg_pegawai,id',
            'jenis_luaran' => 'required|in:paten,hak_cipta,desain_industri,rahasia_dagang,buku_ajar,buku_monograf,book_chapter',
            'judul' => 'required|string',
            'nomor_pencatatan_isbn' => 'required|string|max:100|unique:sippm_hki_dan_buku,nomor_pencatatan_isbn',
            'penerbit_lembaga' => 'required|string|max:255',
            'tgl_terbit_catat' => 'required|date',
            'file_sertifikat_buku' => 'nullable|string|max:255',
        ]);

        $this->assertCanAttachProposal($request->user(), $validated['proposal_id'] ?? null);

        $hki = $this->luaranService->createHkiDanBuku($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Data HKI / Buku berhasil didaftarkan.',
            'data' => $hki,
        ], 201);
    }

    public function verifyPublikasi($id)
    {
        Gate::authorize('sippm.luaran.verify');

        $publikasi = PublikasiIlmiah::findOrFail($id);
        $verified = $this->luaranService->verifyPublikasi($publikasi);

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi ilmiah berhasil diverifikasi oleh LPPM.',
            'data' => $verified,
        ]);
    }

    public function verifyHki($id)
    {
        Gate::authorize('sippm.luaran.verify');

        $hki = HkiDanBuku::findOrFail($id);
        $verified = $this->luaranService->verifyHkiDanBuku($hki);

        return response()->json([
            'status' => 'success',
            'message' => 'Data HKI / Buku berhasil diverifikasi oleh LPPM.',
            'data' => $verified,
        ]);
    }

    /**
     * Daftar dosen/SDM yang sudah tertaut sister_id_sdm untuk dropdown tarik SISTER.
     */
    public function sisterDosenOptions(Request $request): JsonResponse
    {
        Gate::authorize('sippm.luaran.read');

        $query = Pegawai::query()
            ->with('unitKerja:id,nama')
            ->whereNotNull('sister_id_sdm')
            ->where('sister_id_sdm', '!=', '');

        $user = $request->user();
        if ($user && ! $this->proposalService->isLppmAdmin($user)) {
            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
            if ($ownPegawaiId) {
                $query->where('id', $ownPegawaiId);
            } elseif ($user->hasRole('dosen') || $user->hasRole('tendik')) {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nidn', 'like', "%{$search}%")
                    ->orWhere('nuptk', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        $items = $query->orderBy('nama_lengkap')
            ->limit(50)
            ->get(['id', 'nip', 'nidn', 'nuptk', 'nama_lengkap', 'sister_id_sdm', 'unit_kerja_id'])
            ->map(function (Pegawai $p) {
                return [
                    'id' => $p->id,
                    'nip' => $p->nip,
                    'nidn' => $p->nidn,
                    'nuptk' => $p->nuptk,
                    'nama_lengkap' => $p->nama_lengkap,
                    'sister_id_sdm' => $p->sister_id_sdm,
                    'unit_kerja' => $p->unitKerja?->nama ?? '',
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar dosen bertaut SISTER berhasil diambil.',
            'data' => $items,
        ]);
    }

    /**
     * Menarik data Publikasi atau HKI & Paten dari Web Service SISTER (per dosen atau semua dosen).
     */
    public function syncSister(Request $request, SisterLuaranSyncService $sisterSyncService): JsonResponse
    {
        Gate::authorize('sippm.luaran.create');

        $validated = $request->validate([
            'type' => 'required|in:publikasi,hki',
            'mode' => 'required|in:single,all',
            'pegawai_id' => 'required_if:mode,single|nullable|exists:simpeg_pegawai,id',
        ], [
            'type.required' => 'Tipe luaran SISTER wajib diisi (publikasi atau hki).',
            'type.in' => 'Tipe luaran SISTER tidak valid.',
            'mode.required' => 'Mode penarikan SISTER wajib dipilih (single atau all).',
            'mode.in' => 'Mode penarikan SISTER tidak valid.',
            'pegawai_id.required_if' => 'Pilih dosen terlebih dahulu untuk mode tarik per dosen.',
            'pegawai_id.exists' => 'Data dosen tidak ditemukan di SIMPEG.',
        ]);

        $user = $request->user();
        if ($user && ! $this->proposalService->isLppmAdmin($user)) {
            if ($validated['mode'] === 'all') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Hanya Admin LPPM yang berwenang melakukan sinkronisasi massal seluruh dosen.',
                ], 403);
            }

            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
            if (! $ownPegawaiId || (int) $validated['pegawai_id'] !== $ownPegawaiId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda hanya dapat menarik data SISTER untuk akun pegawai Anda sendiri.',
                ], 403);
            }
        }

        try {
            if ($validated['mode'] === 'single') {
                $pegawai = Pegawai::findOrFail($validated['pegawai_id']);
                $result = $sisterSyncService->syncForPegawai(
                    $pegawai,
                    $validated['type'],
                    actorUserId: $request->user()?->id
                );

                return response()->json([
                    'status' => 'success',
                    'message' => "Sinkronisasi SISTER ({$pegawai->nama_lengkap}) selesai: {$result['created']} dibuat, {$result['updated']} diperbarui.",
                    'data' => $result,
                ]);
            }

            $batch = $sisterSyncService->startBatchSync(
                $validated['type'],
                $request->user()?->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Sinkronisasi SISTER untuk seluruh dosen dijadwalkan.',
                'data' => $batch,
            ]);
        } catch (ApiIntegrationSyncException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], $e->statusCode);
        }
    }

    /**
     * Memantau progres sinkronisasi batch SISTER (Publikasi / HKI).
     */
    public function sisterProgress(
        Request $request,
        string $progressId,
        SisterLuaranSyncService $sisterSyncService
    ): JsonResponse {
        Gate::authorize('sippm.luaran.create');

        $progress = $sisterSyncService->getProgress($progressId);
        if (! $progress) {
            return response()->json([
                'status' => 'error',
                'message' => 'Progres sinkronisasi SISTER tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        if (isset($progress['requested_by']) && $progress['requested_by'] !== null
            && (int) $progress['requested_by'] !== (int) $request->user()?->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak berwenang melihat progres sinkronisasi pengguna lain.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Progres sinkronisasi SISTER berhasil diambil.',
            'data' => $progress,
        ]);
    }

    private function applyLuaranUserScope(Builder $query, User $user): void
    {
        if ($this->proposalService->isLppmAdmin($user)) {
            return;
        }

        $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
        $scopedProdis = $this->proposalService->isProdiReviewerAdmin($user)
            ? ($user->getSippmScopedProdiIds() ?? collect())
            : collect();

        if (! $ownPegawaiId && $scopedProdis->isEmpty()) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->where(function ($q) use ($ownPegawaiId, $scopedProdis) {
            $applied = false;

            if ($ownPegawaiId) {
                $q->where('pegawai_id', $ownPegawaiId)
                    ->orWhereHas('proposal', function ($pq) use ($ownPegawaiId) {
                        $pq->where('ketua_pegawai_id', $ownPegawaiId)
                            ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $ownPegawaiId));
                    });
                $applied = true;
            }

            if ($scopedProdis->isNotEmpty()) {
                $method = $applied ? 'orWhereHas' : 'whereHas';
                $q->{$method}('proposal', fn ($pq) => $pq->whereIn('program_studi_id', $scopedProdis->all()));
                $q->orWhereHas('pegawai.dosen', fn ($dq) => $dq->whereIn('program_studi_id', $scopedProdis->all()));
            }
        });
    }

    private function enforceNonAdminOwnPegawaiInput(Request $request): void
    {
        $user = $request->user();
        if (! $user || $this->proposalService->isLppmAdmin($user)) {
            return;
        }

        $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
        if (! $ownPegawaiId) {
            abort(403, 'Akun Anda belum tertaut dengan data pegawai SIMPEG.');
        }

        if ($request->filled('pegawai_id') && (int) $request->input('pegawai_id') !== $ownPegawaiId) {
            abort(403, 'Anda hanya dapat mendaftarkan luaran atas nama pegawai Anda sendiri.');
        }

        $request->merge(['pegawai_id' => $ownPegawaiId]);
    }

    private function assertCanAttachProposal(?User $user, mixed $proposalId): void
    {
        if (! $user || ! $proposalId || $this->proposalService->isLppmAdmin($user)) {
            return;
        }

        $proposal = ProposalKegiatan::find($proposalId);
        if ($proposal && ! $this->proposalService->canAccessProposal($user, $proposal)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menautkan luaran ke proposal ini.');
        }
    }
}
