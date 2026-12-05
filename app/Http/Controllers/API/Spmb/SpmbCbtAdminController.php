<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spmb\Cbt\AssignCbtPesertaRequest;
use App\Http\Requests\Spmb\Cbt\EvaluasiCbtAttemptRequest;
use App\Http\Requests\Spmb\Cbt\ListCbtCalonPesertaRequest;
use App\Http\Requests\Spmb\Cbt\ListCbtSoalRequest;
use App\Http\Requests\Spmb\Cbt\StoreCbtKategoriRequest;
use App\Http\Requests\Spmb\Cbt\StoreCbtSoalOpsiRequest;
use App\Http\Requests\Spmb\Cbt\StoreCbtSoalRequest;
use App\Http\Requests\Spmb\Cbt\StoreCbtUjianRequest;
use App\Http\Requests\Spmb\Cbt\SyncCbtUjianSoalRequest;
use App\Http\Requests\Spmb\Cbt\UpdateCbtSoalRequest;
use App\Http\Requests\Spmb\Cbt\UpdateCbtUjianRequest;
use App\Services\Spmb\SpmbCbtRekapService;
use App\Services\Spmb\SpmbCbtSoalService;
use App\Services\Spmb\SpmbCbtUjianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SpmbCbtAdminController extends Controller
{
    public function __construct(
        protected SpmbCbtSoalService $soalService,
        protected SpmbCbtUjianService $ujianService,
        protected SpmbCbtRekapService $rekapService
    ) {}

    public function listKategori(Request $request): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $filters = [
            'search' => $request->input('search'),
            'is_active' => $request->input('is_active'),
            'sort_by' => $request->input('sort_by', 'nama'),
            'sort_order' => $request->input('sort_order') === 'desc' ? 'desc' : 'asc',
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ];

        $paginator = $this->soalService->listKategori($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar kategori soal CBT berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $filters['search'],
                'sort_by' => $filters['sort_by'],
                'sort_order' => $filters['sort_order'],
            ],
        ]);
    }

    public function storeKategori(StoreCbtKategoriRequest $request): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $kategori = $this->soalService->createKategori($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Kategori soal CBT berhasil dibuat.',
            'data' => $kategori,
        ], 201);
    }

    public function updateKategori(StoreCbtKategoriRequest $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $kategori = $this->soalService->updateKategori($id, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Kategori soal CBT berhasil diperbarui.',
            'data' => $kategori,
        ]);
    }

    public function destroyKategori(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $this->soalService->deleteKategori($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Kategori soal CBT berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function listSoal(ListCbtSoalRequest $request): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $validated = $request->validated();
        $filters = [
            'kategori_id' => $validated['kategori_id'] ?? null,
            'tipe_soal' => $validated['tipe_soal'] ?? null,
            'tingkat_kesulitan' => $validated['tingkat_kesulitan'] ?? null,
            'is_active' => $validated['is_active'] ?? null,
            'cbt_ujian_id' => isset($validated['cbt_ujian_id']) ? (int) $validated['cbt_ujian_id'] : null,
            'status_periode' => $validated['status_periode'] ?? null,
            'search' => $validated['search'] ?? null,
            'sort_by' => $validated['sort_by'] ?? 'id',
            'sort_order' => $validated['sort_order'] ?? 'desc',
            'per_page' => min(100, (int) ($validated['per_page'] ?? 15)),
        ];

        $paginator = $this->soalService->listSoal($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar bank soal CBT berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $filters['search'],
                'kategori_id' => $filters['kategori_id'],
                'tipe_soal' => $filters['tipe_soal'],
                'tingkat_kesulitan' => $filters['tingkat_kesulitan'],
                'is_active' => $filters['is_active'],
                'cbt_ujian_id' => $filters['cbt_ujian_id'],
                'status_periode' => $filters['status_periode'],
                'sort_by' => $filters['sort_by'],
                'sort_order' => $filters['sort_order'],
            ],
        ]);
    }

    public function showSoal(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $soal = $this->soalService->getSoal($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail soal CBT berhasil diambil.',
            'data' => $soal,
        ]);
    }

    public function storeSoal(StoreCbtSoalRequest $request): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $soal = $this->soalService->createSoal($request->validated(), (int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Soal CBT berhasil dibuat.',
            'data' => $soal,
        ], 201);
    }

    public function updateSoal(UpdateCbtSoalRequest $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $soal = $this->soalService->updateSoal($id, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Soal CBT berhasil diperbarui.',
            'data' => $soal,
        ]);
    }

    public function destroySoal(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $this->soalService->deleteSoal($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Soal CBT berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function storeOpsi(StoreCbtSoalOpsiRequest $request, int $soalId): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $opsi = $this->soalService->addOpsi($soalId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi jawaban soal CBT berhasil ditambahkan.',
            'data' => $opsi,
        ], 201);
    }

    public function updateOpsi(StoreCbtSoalOpsiRequest $request, int $soalId, int $opsiId): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $opsi = $this->soalService->updateOpsi($soalId, $opsiId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi jawaban soal CBT berhasil diperbarui.',
            'data' => $opsi,
        ]);
    }

    public function destroyOpsi(int $soalId, int $opsiId): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $this->soalService->deleteOpsi($soalId, $opsiId);

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi jawaban soal CBT berhasil dihapus.',
            'data' => null,
        ]);
    }

    // =========================================================
    // PERIODE & PAKET UJIAN CBT
    // =========================================================

    public function listUjian(Request $request): JsonResponse
    {
        $this->authorizeRekapRead();

        $filters = [
            'search' => $request->input('search'),
            'gelombang_id' => $request->input('gelombang_id'),
            'jalur_masuk_id' => $request->input('jalur_masuk_id'),
            'program_studi_id' => $request->input('program_studi_id'),
            'tahun_akademik_id' => $request->input('tahun_akademik_id'),
            'status' => $request->input('status'),
            'mode_peserta' => $request->input('mode_peserta'),
            'sort_by' => $request->input('sort_by', 'id'),
            'sort_order' => $request->input('sort_order') === 'asc' ? 'asc' : 'desc',
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ];

        $paginator = $this->ujianService->listUjian($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar periode ujian CBT berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $filters['search'],
                'gelombang_id' => $filters['gelombang_id'],
                'jalur_masuk_id' => $filters['jalur_masuk_id'],
                'program_studi_id' => $filters['program_studi_id'],
                'status' => $filters['status'],
                'sort_by' => $filters['sort_by'],
                'sort_order' => $filters['sort_order'],
            ],
        ]);
    }

    public function showUjian(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $ujian = $this->ujianService->getUjianDetail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail periode ujian CBT berhasil diambil.',
            'data' => $ujian,
        ]);
    }

    public function storeUjian(StoreCbtUjianRequest $request): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $ujian = $this->ujianService->createUjian($request->validated(), (int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Periode ujian CBT berhasil dibuat.',
            'data' => $ujian,
        ], 201);
    }

    public function updateUjian(UpdateCbtUjianRequest $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $ujian = $this->ujianService->updateUjian($id, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Periode ujian CBT berhasil diperbarui.',
            'data' => $ujian,
        ]);
    }

    public function destroyUjian(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $this->ujianService->deleteUjian($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Periode ujian CBT berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function listUjianSoal(int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $items = $this->ujianService->listUjianSoal($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar soal periode ujian CBT berhasil diambil.',
            'data' => $items,
        ]);
    }

    public function syncUjianSoal(SyncCbtUjianSoalRequest $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $items = $this->ujianService->syncUjianSoal($id, $request->validated('items', []));

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi soal periode ujian CBT berhasil diperbarui.',
            'data' => $items,
        ]);
    }

    public function listPeserta(Request $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $paginator = $this->ujianService->listPeserta($id, [
            'search' => $request->input('search'),
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar peserta ujian CBT berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function listCalonPeserta(ListCbtCalonPesertaRequest $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $filters = $request->validated();
        $paginator = $this->ujianService->listCalonPeserta($id, $filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar calon peserta CBT berhasil diambil.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? null,
                'has_attempt' => $filters['has_attempt'] ?? null,
                'is_invited' => $filters['is_invited'] ?? null,
                'status' => $filters['status'] ?? null,
                'gelombang_id' => $filters['gelombang_id'] ?? null,
                'program_studi_id' => $filters['program_studi_id'] ?? null,
                'sort_by' => $filters['sort_by'] ?? 'nama_lengkap',
                'sort_order' => $filters['sort_order'] ?? 'asc',
            ],
        ]);
    }

    public function assignPeserta(AssignCbtPesertaRequest $request, int $id): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $attached = $this->ujianService->assignPeserta(
            $id,
            $request->validated('pendaftaran_ids'),
            $request->validated('catatan'),
            (int) $request->user()->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Peserta ujian CBT berhasil ditambahkan.',
            'data' => ['attached_count' => $attached],
        ]);
    }

    public function removePeserta(int $id, int $pendaftaranId): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $this->ujianService->removePeserta($id, $pendaftaranId);

        return response()->json([
            'status' => 'success',
            'message' => 'Peserta ujian CBT berhasil dihapus.',
            'data' => null,
        ]);
    }

    // =========================================================
    // REKAP HASIL PERIODE, EVALUASI MANUAL & EKSPOR
    // =========================================================

    public function rekapHasil(Request $request): JsonResponse
    {
        $this->authorizeRekapRead();

        $filters = [
            'cbt_ujian_id' => $request->input('cbt_ujian_id'),
            'gelombang_id' => $request->input('gelombang_id'),
            'jalur_masuk_id' => $request->input('jalur_masuk_id'),
            'program_studi_id' => $request->input('program_studi_id'),
            'tahun_akademik_id' => $request->input('tahun_akademik_id'),
            'rekomendasi_hasil' => $request->input('rekomendasi_hasil'),
            'status_attempt' => $request->input('status_attempt'),
            'search' => $request->input('search'),
            'sort_by' => $request->input('sort_by', 'id'),
            'sort_order' => $request->input('sort_order') === 'asc' ? 'asc' : 'desc',
            'per_page' => min(100, max(1, $request->integer('per_page', 15))),
        ];

        $rekap = $this->rekapService->rekapHasil($filters);

        return response()->json([
            'status' => 'success',
            'message' => 'Rekap hasil ujian CBT berhasil diambil.',
            'data' => $rekap['items'],
            'meta' => $rekap['meta'],
            'summary' => $rekap['summary'],
            'filters' => [
                'cbt_ujian_id' => $filters['cbt_ujian_id'],
                'gelombang_id' => $filters['gelombang_id'],
                'jalur_masuk_id' => $filters['jalur_masuk_id'],
                'program_studi_id' => $filters['program_studi_id'],
                'rekomendasi_hasil' => $filters['rekomendasi_hasil'],
                'status_attempt' => $filters['status_attempt'],
                'search' => $filters['search'],
                'sort_by' => $filters['sort_by'],
                'sort_order' => $filters['sort_order'],
            ],
        ]);
    }

    public function showAttemptEvaluasi(int $attemptId): JsonResponse
    {
        Gate::authorize('spmb.cbt.read');

        $attempt = $this->rekapService->showAttemptEvaluasi($attemptId);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail evaluasi attempt CBT berhasil diambil.',
            'data' => $attempt,
        ]);
    }

    public function updateAttemptEvaluasi(EvaluasiCbtAttemptRequest $request, int $attemptId): JsonResponse
    {
        Gate::authorize('spmb.cbt.manage');

        $attempt = $this->rekapService->updateAttemptEvaluasi(
            $attemptId,
            $request->validated(),
            (int) $request->user()->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Evaluasi & rekomendasi hasil CBT berhasil disimpan.',
            'data' => $attempt,
        ]);
    }

    public function exportRekap(Request $request): StreamedResponse
    {
        $this->authorizeRekapRead();

        $filters = [
            'cbt_ujian_id' => $request->input('cbt_ujian_id'),
            'gelombang_id' => $request->input('gelombang_id'),
            'jalur_masuk_id' => $request->input('jalur_masuk_id'),
            'program_studi_id' => $request->input('program_studi_id'),
            'tahun_akademik_id' => $request->input('tahun_akademik_id'),
            'rekomendasi_hasil' => $request->input('rekomendasi_hasil'),
            'status_attempt' => $request->input('status_attempt'),
            'search' => $request->input('search'),
        ];

        $format = $request->input('format', 'xlsx');

        return $this->rekapService->exportRekap($filters, (int) $request->user()->id, (string) $format);
    }

    private function authorizeRekapRead(): void
    {
        if (! Gate::any(['spmb.cbt.read', 'spmb.laporan.read'])) {
            Gate::authorize('spmb.cbt.read');
        }
    }
}
