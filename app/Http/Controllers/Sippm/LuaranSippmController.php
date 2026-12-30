<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\Sippm\LuaranService;
use App\Services\Sippm\ProposalService;
use App\Services\Sippm\SdgClassifierService;
use App\Services\Sippm\SisterLuaranSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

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
            'tgl_terbit' => 'nullable|date',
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

        $this->applyLuaranVerificationStatusFilter(
            $query,
            $request->input('status_verifikasi', $request->input('is_verified_lppm'))
        );

        if ($request->filled('sdg_goal') && $request->input('sdg_goal') !== 'all') {
            $sdgGoal = (int) $request->input('sdg_goal');
            if ($sdgGoal >= 1 && $sdgGoal <= 17) {
                $query->whereJsonContains('sdg_goals', $sdgGoal);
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
        if (! $request->filled('pegawai_id') && $request->user()) {
            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($request->user());
            if ($ownPegawaiId) {
                $request->merge(['pegawai_id' => $ownPegawaiId]);
            }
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

        $this->normalizeSdgRequest($request);

        $validated = $request->validate([
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'pegawai_id' => 'required|exists:simpeg_pegawai,id',
            'judul_artikel' => 'required|string',
            'jenis_publikasi' => 'required|in:jurnal_internasional_bereputasi,jurnal_nasional_terakreditasi,prosiding_internasional,prosiding_nasional,jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'required|string|max:255',
            'indexing' => 'nullable|in:scopus_q1,scopus_q2,scopus_q3,scopus_q4,sinta_1,sinta_2,sinta_3,sinta_4,sinta_5,sinta_6,wos,lainnya',
            'volume_issue_tahun' => 'required|string|max:100',
            'tgl_terbit' => 'nullable|date',
            'doi' => 'nullable|string|max:150',
            'url_artikel' => 'nullable|string|max:255',
            'file_artikel' => 'nullable|string|max:255',
            'sdg_goals' => 'nullable|array',
            'sdg_goals.*' => 'integer|min:1|max:17',
        ]);

        $this->assertCanAttachProposal($request->user(), $validated['proposal_id'] ?? null);

        $publikasi = $this->luaranService->createPublikasi($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi ilmiah berhasil didaftarkan.',
            'data' => $publikasi,
        ], 201);
    }

    /**
     * Menampilkan detail lengkap publikasi ilmiah beserta proposal, laporan, dan berkas dokumen terkait.
     */
    public function showPublikasi(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.luaran.read');

        $publikasi = PublikasiIlmiah::with($this->luaranService->detailRelations())->findOrFail($id);
        $this->assertCanViewLuaran($request->user(), $publikasi);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail publikasi ilmiah berhasil diambil.',
            'data' => $publikasi,
        ]);
    }

    /**
     * Memperbarui data publikasi ilmiah, tautan proposal, dan dokumen pendukung oleh Admin LPPM atau pemilik.
     */
    public function updatePublikasi(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->can('sippm.luaran.create') && ! $this->proposalService->isLppmAdmin($user))) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data publikasi ilmiah.');
        }

        $publikasi = PublikasiIlmiah::findOrFail($id);
        $this->assertCanModifyLuaran($user, $publikasi);

        if ($request->has('nama_jurnal') && ! $request->has('nama_jurnal_prosiding')) {
            $request->merge(['nama_jurnal_prosiding' => $request->input('nama_jurnal')]);
        }
        if ($request->filled('proposal_id') === false && $request->has('proposal_id')) {
            $request->merge(['proposal_id' => null]);
        }
        $this->normalizeSdgRequest($request);

        $validated = $request->validate([
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'pegawai_id' => 'nullable|exists:simpeg_pegawai,id',
            'judul_artikel' => 'required|string',
            'jenis_publikasi' => 'required|in:jurnal_internasional_bereputasi,jurnal_nasional_terakreditasi,prosiding_internasional,prosiding_nasional,jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'required|string|max:255',
            'indexing' => 'nullable|in:scopus_q1,scopus_q2,scopus_q3,scopus_q4,sinta_1,sinta_2,sinta_3,sinta_4,sinta_5,sinta_6,wos,lainnya',
            'volume_issue_tahun' => 'required|string|max:100',
            'tgl_terbit' => 'nullable|date',
            'doi' => 'nullable|string|max:150',
            'url_artikel' => 'nullable|string|max:255',
            'publisher' => 'nullable|string|max:255',
            'citation_count' => 'nullable|integer|min:0',
            'scopus_eid' => 'nullable|string|max:100',
            'sinta_article_id' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string',
            'sdg_goals' => 'nullable|array',
            'sdg_goals.*' => 'integer|min:1|max:17',
            'file_artikel' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'file_proposal' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'file_laporan' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'file_pendukung' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
        ]);

        // Non-admin pemilik data tidak dapat memindahkan kepemilikan pegawai_id ke pegawai lain
        if (! $this->proposalService->isLppmAdmin($user)) {
            $validated['pegawai_id'] = $publikasi->pegawai_id;
        } elseif (empty($validated['pegawai_id'])) {
            $validated['pegawai_id'] = $publikasi->pegawai_id;
        }

        $this->assertCanAttachProposal($user, $validated['proposal_id'] ?? null);

        unset($validated['file_artikel'], $validated['file_proposal'], $validated['file_laporan'], $validated['file_pendukung']);

        $updated = $this->luaranService->updatePublikasi(
            $publikasi,
            $validated,
            $this->extractUploadedFiles($request, ['file_artikel', 'file_proposal', 'file_laporan', 'file_pendukung']),
            $this->extractRemoveFlags($request, ['file_artikel', 'file_proposal', 'file_laporan', 'file_pendukung'])
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Data publikasi ilmiah berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Menghapus publikasi ilmiah oleh Admin LPPM atau pegawai pemilik data.
     */
    public function destroyPublikasi(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->can('sippm.luaran.create') && ! $this->proposalService->isLppmAdmin($user))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus data publikasi ilmiah.');
        }

        $publikasi = PublikasiIlmiah::findOrFail($id);
        $this->assertCanModifyLuaran($user, $publikasi);

        $this->luaranService->deletePublikasi($publikasi);

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi ilmiah berhasil dihapus.',
            'data' => null,
        ]);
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

        $this->applyLuaranVerificationStatusFilter(
            $query,
            $request->input('status_verifikasi', $request->input('is_verified_lppm'))
        );

        if ($request->filled('sdg_goal') && $request->input('sdg_goal') !== 'all') {
            $sdgGoal = (int) $request->input('sdg_goal');
            if ($sdgGoal >= 1 && $sdgGoal <= 17) {
                $query->whereJsonContains('sdg_goals', $sdgGoal);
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
        if (! $request->filled('pegawai_id') && $request->user()) {
            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($request->user());
            if ($ownPegawaiId) {
                $request->merge(['pegawai_id' => $ownPegawaiId]);
            }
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

        $this->normalizeSdgRequest($request);

        $validated = $request->validate([
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'pegawai_id' => 'required|exists:simpeg_pegawai,id',
            'jenis_luaran' => 'required|in:paten,hak_cipta,desain_industri,rahasia_dagang,buku_ajar,buku_monograf,book_chapter',
            'judul' => 'required|string',
            'nomor_pencatatan_isbn' => 'required|string|max:100|unique:sippm_hki_dan_buku,nomor_pencatatan_isbn',
            'penerbit_lembaga' => 'required|string|max:255',
            'tgl_terbit_catat' => 'required|date',
            'file_sertifikat_buku' => 'nullable|string|max:255',
            'sdg_goals' => 'nullable|array',
            'sdg_goals.*' => 'integer|min:1|max:17',
        ]);

        $this->assertCanAttachProposal($request->user(), $validated['proposal_id'] ?? null);

        $hki = $this->luaranService->createHkiDanBuku($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Data HKI / Buku berhasil didaftarkan.',
            'data' => $hki,
        ], 201);
    }

    /**
     * Menampilkan detail lengkap HKI, Paten, atau Buku beserta dokumen proposal & laporan terkait.
     */
    public function showHki(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.luaran.read');

        $hki = HkiDanBuku::with($this->luaranService->detailRelations())->findOrFail($id);
        $this->assertCanViewLuaran($request->user(), $hki);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail HKI / Paten berhasil diambil.',
            'data' => $hki,
        ]);
    }

    /**
     * Memperbarui data HKI, Paten, atau Buku beserta tautan proposal & dokumen pendukung oleh Admin LPPM atau pemilik.
     */
    public function updateHki(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->can('sippm.luaran.create') && ! $this->proposalService->isLppmAdmin($user))) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data HKI / Paten.');
        }

        $hki = HkiDanBuku::findOrFail($id);
        $this->assertCanModifyLuaran($user, $hki);

        if ($request->has('judul_hki') && ! $request->has('judul')) {
            $request->merge(['judul' => $request->input('judul_hki')]);
        }
        if ($request->has('nomor_pendaftaran') && ! $request->has('nomor_pencatatan_isbn')) {
            $request->merge(['nomor_pencatatan_isbn' => $request->input('nomor_pendaftaran')]);
        }
        if ($request->filled('proposal_id') === false && $request->has('proposal_id')) {
            $request->merge(['proposal_id' => null]);
        }
        $this->normalizeSdgRequest($request);

        $validated = $request->validate([
            'proposal_id' => 'nullable|exists:sippm_proposal_kegiatan,id',
            'pegawai_id' => 'nullable|exists:simpeg_pegawai,id',
            'jenis_luaran' => 'required|in:paten,hak_cipta,desain_industri,rahasia_dagang,buku_ajar,buku_monograf,book_chapter',
            'judul' => 'required|string',
            'nomor_pencatatan_isbn' => [
                'required',
                'string',
                'max:100',
                Rule::unique('sippm_hki_dan_buku', 'nomor_pencatatan_isbn')->ignore($hki->id),
            ],
            'penerbit_lembaga' => 'required|string|max:255',
            'tgl_terbit_catat' => 'required|date',
            'keterangan' => 'nullable|string',
            'sdg_goals' => 'nullable|array',
            'sdg_goals.*' => 'integer|min:1|max:17',
            'file_sertifikat_buku' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'file_proposal' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'file_laporan' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'file_pendukung' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
        ]);

        if (! $this->proposalService->isLppmAdmin($user)) {
            $validated['pegawai_id'] = $hki->pegawai_id;
        } elseif (empty($validated['pegawai_id'])) {
            $validated['pegawai_id'] = $hki->pegawai_id;
        }

        $this->assertCanAttachProposal($user, $validated['proposal_id'] ?? null);

        unset(
            $validated['file_sertifikat_buku'],
            $validated['file_proposal'],
            $validated['file_laporan'],
            $validated['file_pendukung']
        );

        $updated = $this->luaranService->updateHkiDanBuku(
            $hki,
            $validated,
            $this->extractUploadedFiles($request, ['file_sertifikat_buku', 'file_proposal', 'file_laporan', 'file_pendukung']),
            $this->extractRemoveFlags($request, ['file_sertifikat_buku', 'file_proposal', 'file_laporan', 'file_pendukung'])
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Data HKI / Buku berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Menghapus data HKI, Paten, atau Buku oleh Admin LPPM atau pegawai pemilik data.
     */
    public function destroyHki(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->can('sippm.luaran.create') && ! $this->proposalService->isLppmAdmin($user))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus data HKI / Paten.');
        }

        $hki = HkiDanBuku::findOrFail($id);
        $this->assertCanModifyLuaran($user, $hki);

        $this->luaranService->deleteHkiDanBuku($hki);

        return response()->json([
            'status' => 'success',
            'message' => 'Data HKI / Buku berhasil dihapus.',
            'data' => null,
        ]);
    }

    /**
     * Mengambil opsi proposal kegiatan yang dapat ditautkan ke luaran Publikasi / HKI.
     */
    public function proposalOptions(Request $request): JsonResponse
    {
        Gate::authorize('sippm.luaran.read');

        $user = $request->user();
        $query = ProposalKegiatan::query()
            ->with(['skema:id,nama', 'periode:id,tahun_anggaran', 'ketuaPegawai:id,nama_lengkap'])
            ->orderByDesc('id');

        if ($user && ! $this->proposalService->isLppmAdmin($user)) {
            $isReviewer = $this->isInstitutionReviewer($user);
            $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
            $scopedProdis = $this->proposalService->isProdiReviewerAdmin($user)
                ? ($user->getSippmScopedProdiIds() ?? collect())
                : collect();

            if ($isReviewer) {
                $query->where(function ($q) use ($ownPegawaiId) {
                    $q->where('status', '!=', 'draft');
                    if ($ownPegawaiId) {
                        $q->orWhere('ketua_pegawai_id', $ownPegawaiId)
                            ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $ownPegawaiId));
                    }
                });
            } elseif (! $ownPegawaiId && $scopedProdis->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($q) use ($ownPegawaiId, $scopedProdis) {
                    if ($ownPegawaiId) {
                        $q->where('ketua_pegawai_id', $ownPegawaiId)
                            ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $ownPegawaiId));
                    }
                    if ($scopedProdis->isNotEmpty()) {
                        $q->orWhereIn('program_studi_id', $scopedProdis->all());
                    }
                });
            }
        }

        if ($request->filled('pegawai_id') && $user && $this->proposalService->isLppmAdmin($user)) {
            $targetPegawaiId = (int) $request->input('pegawai_id');
            $query->where(function ($q) use ($targetPegawaiId) {
                $q->where('ketua_pegawai_id', $targetPegawaiId)
                    ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $targetPegawaiId));
            });
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('kode_proposal', 'like', "%{$search}%")
                    ->orWhereHas('ketuaPegawai', fn ($pq) => $pq->where('nama_lengkap', 'like', "%{$search}%"));
            });
        }

        $items = $query->limit(30)->get()->map(fn (ProposalKegiatan $p) => [
            'id' => $p->id,
            'kode_proposal' => $p->kode_proposal,
            'judul' => $p->judul,
            'jenis_kegiatan' => $p->jenis_kegiatan,
            'status' => $p->status,
            'tahun_anggaran' => $p->periode?->tahun_anggaran,
            'skema_nama' => $p->skema?->nama,
            'ketua_nama' => $p->ketuaPegawai?->nama_lengkap,
        ])->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar proposal tertaut berhasil diambil.',
            'data' => $items,
        ]);
    }

    /**
     * Daftar 17 Tujuan Pembangunan Berkelanjutan (SDGs) resmi.
     */
    public function sdgOptions(SdgClassifierService $classifier): JsonResponse
    {
        Gate::authorize('sippm.luaran.read');

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar referensi SDGs berhasil diambil.',
            'data' => $classifier->catalog(),
        ]);
    }

    /**
     * Menjalankan klasifikasi otomatis awal SDGs pada seluruh data SIPPM yang belum terpetakan.
     */
    public function classifySdgs(Request $request, SdgClassifierService $classifier): JsonResponse
    {
        Gate::authorize('sippm.luaran.verify');

        $force = $request->boolean('force', false);
        $stats = $classifier->backfillMissing($force);

        try {
            AuditLogService::record(
                module: 'sippm',
                action: 'update',
                tableName: 'sippm_sdg_classifications',
                recordId: null,
                oldValues: ['force' => $force],
                newValues: $stats,
                request: $request,
                actorId: $request->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log klasifikasi SDGs: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => "Klasifikasi otomatis SDGs selesai: {$stats['proposal_updated']} proposal, {$stats['publikasi_updated']} publikasi, {$stats['hki_updated']} HKI/buku diperbarui.",
            'data' => $stats,
        ]);
    }

    public function verifyPublikasi(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.luaran.verify');

        $validated = $request->validate([
            'status' => 'nullable|in:verified,rejected',
            'catatan_verifikasi' => 'nullable|string|max:1000',
        ]);

        $status = $validated['status'] ?? 'verified';
        $publikasi = PublikasiIlmiah::findOrFail($id);
        $verified = $this->luaranService->verifyPublikasi(
            $publikasi,
            $status,
            $validated['catatan_verifikasi'] ?? null,
            $request->user()?->id
        );

        $msg = $status === 'rejected'
            ? 'Publikasi ilmiah telah ditolak. Pemilik data atau admin masih dapat memperbaiki maupun menghapus data ini.'
            : 'Publikasi ilmiah berhasil disetujui dan terverifikasi oleh LPPM.';

        return response()->json([
            'status' => 'success',
            'message' => $msg,
            'data' => $verified,
        ]);
    }

    public function verifyHki(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sippm.luaran.verify');

        $validated = $request->validate([
            'status' => 'nullable|in:verified,rejected',
            'catatan_verifikasi' => 'nullable|string|max:1000',
        ]);

        $status = $validated['status'] ?? 'verified';
        $hki = HkiDanBuku::findOrFail($id);
        $verified = $this->luaranService->verifyHkiDanBuku(
            $hki,
            $status,
            $validated['catatan_verifikasi'] ?? null,
            $request->user()?->id
        );

        $msg = $status === 'rejected'
            ? 'Data HKI / Paten telah ditolak. Pemilik data atau admin masih dapat memperbaiki maupun menghapus data ini.'
            : 'Data HKI / Paten berhasil disetujui dan terverifikasi oleh LPPM.';

        return response()->json([
            'status' => 'success',
            'message' => $msg,
            'data' => $verified,
        ]);
    }

    public function bulkVerifyPublikasi(Request $request): JsonResponse
    {
        return $this->handleBulkVerify($request, 'sippm_publikasi_ilmiah', 'publikasi ilmiah');
    }

    public function bulkVerifyHki(Request $request): JsonResponse
    {
        return $this->handleBulkVerify($request, 'sippm_hki_dan_buku', 'data HKI / Paten');
    }

    private function handleBulkVerify(Request $request, string $table, string $itemLabel): JsonResponse
    {
        Gate::authorize('sippm.luaran.verify');

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => "required|integer|distinct|exists:{$table},id",
            'status' => 'nullable|in:verified,rejected',
            'catatan_verifikasi' => 'nullable|string|max:1000',
        ]);

        $status = $validated['status'] ?? 'verified';
        $catatan = $validated['catatan_verifikasi'] ?? null;
        $verifierId = $request->user()?->id;

        $result = $table === 'sippm_publikasi_ilmiah'
            ? $this->luaranService->bulkVerifyPublikasi($validated['ids'], $status, $catatan, $verifierId)
            : $this->luaranService->bulkVerifyHkiDanBuku($validated['ids'], $status, $catatan, $verifierId);

        $actionLabel = $result['status_verifikasi'] === 'rejected' ? 'ditolak' : 'disetujui dan terverifikasi oleh LPPM';

        return response()->json([
            'status' => 'success',
            'message' => "{$result['updated_count']} {$itemLabel} berhasil {$actionLabel}.",
            'data' => $result,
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

    private function applyLuaranVerificationStatusFilter(Builder $query, mixed $statusParam): void
    {
        if ($statusParam === null || $statusParam === '' || $statusParam === 'all') {
            return;
        }

        $val = strtolower((string) $statusParam);
        if (in_array($val, ['verified', 'true', '1'], true)) {
            $query->where(function (Builder $q) {
                $q->where('status_verifikasi', 'verified')
                    ->orWhere(function (Builder $sub) {
                        $sub->where('is_verified_lppm', true)
                            ->where(function (Builder $s) {
                                $s->whereNull('status_verifikasi')->orWhere('status_verifikasi', '!=', 'rejected');
                            });
                    });
            });
        } elseif (in_array($val, ['rejected', 'ditolak'], true)) {
            $query->where('status_verifikasi', 'rejected');
        } elseif (in_array($val, ['pending', 'unverified', 'false', '0'], true)) {
            $query->where('status_verifikasi', 'pending')
                ->where(function (Builder $q) {
                    $q->where('is_verified_lppm', false)->orWhereNull('is_verified_lppm');
                });
        }
    }

    private function isInstitutionReviewer(User $user): bool
    {
        return $user->hasRole('reviewer_sippm');
    }

    private function applyLuaranUserScope(Builder $query, User $user): void
    {
        if ($this->proposalService->isLppmAdmin($user) || $this->isInstitutionReviewer($user)) {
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

    private function assertCanViewLuaran(?User $user, Model $luaran): void
    {
        if (! $user) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat data luaran ini.');
        }

        if ($this->proposalService->isLppmAdmin($user) || $this->isInstitutionReviewer($user)) {
            return;
        }

        $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
        if ($ownPegawaiId && (int) $luaran->getAttribute('pegawai_id') === $ownPegawaiId) {
            return;
        }

        $proposal = $luaran->getRelationValue('proposal');
        if ($proposal && $this->proposalService->canAccessProposal($user, $proposal)) {
            return;
        }

        if ($this->proposalService->isProdiReviewerAdmin($user)) {
            $scopedProdis = $user->getSippmScopedProdiIds() ?? collect();
            $pegawaiProdiId = $luaran->getRelationValue('pegawai')?->getRelationValue('dosen')?->program_studi_id;
            if ($pegawaiProdiId && $scopedProdis->contains((int) $pegawaiProdiId)) {
                return;
            }
        }

        abort(403, 'Anda tidak memiliki hak akses untuk melihat data luaran ini.');
    }

    private function assertCanModifyLuaran(User $user, Model $luaran): void
    {
        if ($this->proposalService->isLppmAdmin($user)) {
            return;
        }

        $ownPegawaiId = $this->proposalService->resolveUserPegawaiId($user);
        if ($ownPegawaiId && (int) $luaran->getAttribute('pegawai_id') === $ownPegawaiId) {
            return;
        }

        abort(403, 'Hanya Admin LPPM atau pegawai pemilik data yang dapat mengubah atau menghapus luaran ini.');
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function extractUploadedFiles(Request $request, array $keys): array
    {
        $files = [];
        foreach ($keys as $key) {
            if ($request->hasFile($key)) {
                $files[$key] = $request->file($key);
            }
        }

        return $files;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, bool>
     */
    private function extractRemoveFlags(Request $request, array $keys): array
    {
        $flags = [];
        foreach ($keys as $key) {
            $flags[$key] = filter_var($request->input("remove_{$key}", false), FILTER_VALIDATE_BOOLEAN);
        }

        return $flags;
    }

    private function normalizeSdgRequest(Request $request): void
    {
        if (! $request->has('sdg_goals')) {
            return;
        }

        $raw = $request->input('sdg_goals');
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                $request->merge(['sdg_goals' => []]);
                return;
            }
            $decoded = json_decode($trimmed, true);
            $request->merge([
                'sdg_goals' => is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $trimmed))),
            ]);
        }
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
