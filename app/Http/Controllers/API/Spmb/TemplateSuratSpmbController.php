<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use App\Models\Spmb\TemplateSuratSpmb;
use App\Http\Requests\Spmb\StoreTemplateSuratRequest;
use App\Http\Requests\Spmb\UpdateTemplateSuratRequest;
use App\Models\Arsip\RequestNomorSurat;
use App\Models\Module;
use App\Models\Simpeg\Pegawai;
use App\Services\Spmb\SpmbPendaftaranService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class TemplateSuratSpmbController extends Controller
{
    public function __construct(
        protected SpmbPendaftaranService $pendaftaranService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('spmb.manage'), 403, 'Akses ditolak.');

        $query = TemplateSuratSpmb::with(['jalurMasuk', 'gelombang', 'module', 'klasifikasiSurat', 'unitSurat']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('kode', 'like', "%{$search}%")
                  ->orWhere('nama', 'like', "%{$search}%")
                  ->orWhere('judul_surat', 'like', "%{$search}%");
            });
        }

        if ($request->filled('jenis_surat')) {
            $query->where('jenis_surat', $request->jenis_surat);
        }

        if ($request->filled('jalur_masuk_id')) {
            $query->where('jalur_masuk_id', $request->jalur_masuk_id);
        }

        if ($request->filled('gelombang_id')) {
            $query->where('gelombang_id', $request->gelombang_id);
        }

        if ($request->has('is_active') && $request->is_active !== '') {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        $allowedSortColumns = ['kode', 'nama', 'jenis_surat', 'jalur_masuk_id', 'gelombang_id', 'is_active', 'created_at', 'updated_at'];
        $sortBy = in_array($request->sort_by, $allowedSortColumns) ? $request->sort_by : 'created_at';
        $sortOrder = $request->sort_order === 'asc' ? 'asc' : 'desc';

        $perPage = min(100, $request->integer('per_page', 15));

        $templates = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data template surat berhasil diambil.',
            'data' => $templates->items(),
            'meta' => [
                'current_page' => $templates->currentPage(),
                'per_page' => $templates->perPage(),
                'total' => $templates->total(),
                'last_page' => $templates->lastPage(),
                'from' => $templates->firstItem(),
                'to' => $templates->lastItem(),
                'filters' => [
                    'search' => $request->search,
                    'jenis_surat' => $request->jenis_surat,
                    'jalur_masuk_id' => $request->jalur_masuk_id,
                    'gelombang_id' => $request->gelombang_id,
                    'is_active' => $request->is_active,
                    'sort_by' => $sortBy,
                    'sort_order' => $sortOrder,
                ],
            ],
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTemplateSuratRequest $request): JsonResponse
    {
        $template = $this->pendaftaranService->storeTemplateSurat($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Template surat berhasil dibuat.',
            'data' => $this->denganPenandatangan($template),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, TemplateSuratSpmb $templateSurat): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('spmb.manage'), 403, 'Akses ditolak.');

        $templateSurat->loadMissing(['jalurMasuk', 'gelombang', 'module', 'klasifikasiSurat', 'unitSurat']);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail template surat berhasil diambil.',
            'data' => $this->denganPenandatangan($templateSurat),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTemplateSuratRequest $request, TemplateSuratSpmb $templateSurat): JsonResponse
    {
        $template = $this->pendaftaranService->updateTemplateSurat($templateSurat, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Template surat berhasil diperbarui.',
            'data' => $this->denganPenandatangan($template),
        ]);
    }

    /**
     * Pegawai SIMPEG aktif untuk dropdown penandatangan surat. Nama bergelar, jabatan, dan NIP/NIDN
     * diambil dari SIMPEG; hanya ringkasan itu yang dikembalikan (tanpa data pribadi lain).
     */
    public function pegawaiOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('spmb.manage'), 403, 'Akses ditolak.');

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);
        $perPage = min(100, (int) $request->integer('per_page', 20));
        $search = trim((string) ($validated['search'] ?? ''));

        $query = Pegawai::query()
            ->where('status', Pegawai::STATUS_AKTIF)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('nama_lengkap', 'like', $like)
                    ->orWhere('nip', 'like', $like)
                    ->orWhere('nidn', 'like', $like));
            })
            ->orderBy('nama_lengkap');

        $total = (clone $query)->count();
        $pegawai = $query->limit($perPage)->get();

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi pegawai penandatangan berhasil diambil.',
            'data' => $pegawai->map(fn (Pegawai $p) => $p->ringkasanPenandatangan())->values(),
            'meta' => ['total' => $total, 'per_page' => $perPage, 'terpotong' => $total > $pegawai->count()],
        ]);
    }

    /** Sisipkan ringkasan penandatangan SIMPEG ke respons tanpa membocorkan data pribadi pegawai. */
    private function denganPenandatangan(TemplateSuratSpmb $template): TemplateSuratSpmb
    {
        $template->load('penandatanganPegawai');
        $template->makeVisible('tanda_tangan_gambar');
        $template->setAttribute('penandatangan', $template->ringkasanPenandatangan());
        $template->unsetRelation('penandatanganPegawai');

        return $template;
    }

    /**
     * Opsi master Arsip (klasifikasi & unit pengolah) untuk konfigurasi penomoran SK.
     * Disediakan agar admin SPMB tidak memerlukan permission master Arsip.
     */
    public function arsipOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('spmb.manage'), 403, 'Akses ditolak.');

        $klasifikasi = \App\Models\Arsip\KlasifikasiSurat::query()
            ->where('kategori', 'klasifikasi')
            ->where('is_active', true)
            ->orderBy('kode')
            ->get(['id', 'kode', 'nama', 'kategori']);

        $unit = \App\Models\Arsip\KlasifikasiSurat::query()
            ->where('kategori', 'unit')
            ->where('is_active', true)
            ->orderBy('kode')
            ->get(['id', 'kode', 'nama', 'kategori']);

        $modules = Module::query()
            ->where('code', RequestNomorSurat::MODULE_ORIGIN_SPMB)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $kopSurat = app(\App\Services\Arsip\KopSuratService::class)
            ->getKopSuratByTahun((int) date('Y'));

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi master Arsip berhasil diambil.',
            'data' => [
                'modules' => $modules,
                'klasifikasi' => $klasifikasi,
                'unit' => $unit,
                'kop_surat' => $kopSurat,
            ],
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, TemplateSuratSpmb $templateSurat): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('spmb.manage'), 403, 'Akses ditolak.');

        $this->pendaftaranService->deleteTemplateSurat($templateSurat);

        return response()->json([
            'status' => 'success',
            'message' => 'Template surat berhasil dihapus.',
            'data' => null,
        ]);
    }

    /**
     * Preview template surat dalam format PDF dengan data mock
     */
    public function preview(Request $request, TemplateSuratSpmb $templateSurat)
    {
        abort_unless($request->user()?->hasPermission('spmb.manage'), 403, 'Akses ditolak.');

        $pdfContent = $this->pendaftaranService->previewTemplateSuratPdf($templateSurat);

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Preview-Template-' . $templateSurat->kode . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
