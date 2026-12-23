<?php

namespace App\Http\Controllers\Sippm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sippm\StoreHibahPublikasiRequest;
use App\Http\Requests\Sippm\VerifyHibahPublikasiRequest;
use App\Models\Sippm\HibahPublikasi;
use App\Services\Sippm\HibahPublikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HibahPublikasiController extends Controller
{
    public function __construct(
        protected HibahPublikasiService $service
    ) {}

    private function resolveJenis(string $jenis): string
    {
        $normalized = str_replace('-', '_', strtolower(trim($jenis)));
        if (! in_array($normalized, HibahPublikasi::JENIS_VALUES, true)) {
            abort(404, 'Skema hibah publikasi tidak ditemukan.');
        }

        return $normalized;
    }

    /**
     * Informasi kelayakan dosen login untuk skema hibah publikasi tertentu.
     */
    public function eligibility(Request $request, string $jenis): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat informasi hibah publikasi.',
            ], 403);
        }

        $jenisHibah = $this->resolveJenis($jenis);
        $summary = $this->service->getEligibilitySummary($user, $jenisHibah);

        return response()->json([
            'status' => 'success',
            'message' => 'Informasi kelayakan hibah publikasi berhasil dimuat.',
            'data' => $summary,
        ]);
    }

    /**
     * Daftar publikasi terverifikasi UPPM milik dosen yang memenuhi syarat indeks & belum pernah disetujui.
     */
    public function eligiblePublikasi(Request $request, string $jenis): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat daftar publikasi.',
            ], 403);
        }

        $jenisHibah = $this->resolveJenis($jenis);
        $items = $this->service->getEligiblePublikasi($user, $jenisHibah, $request->query('search'));

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar publikasi yang memenuhi syarat berhasil dimuat.',
            'data' => $items,
        ]);
    }

    /**
     * Daftar pengajuan hibah publikasi per jenis skema.
     */
    public function index(Request $request, string $jenis): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat daftar hibah publikasi.',
            ], 403);
        }

        $jenisHibah = $this->resolveJenis($jenis);
        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $filters = $request->only(['search', 'status', 'indexing', 'sort_by', 'sort_order']);
        if (! isset($filters['sort_order']) && $request->filled('sort_dir')) {
            $filters['sort_order'] = $request->input('sort_dir');
        }

        $paginated = $this->service->getPaginated($user, $jenisHibah, $filters, $perPage);
        $eligibility = $this->service->getEligibilitySummary($user, $jenisHibah);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pengajuan hibah publikasi berhasil dimuat.',
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'eligibility' => $eligibility,
        ]);
    }

    /**
     * Mengajukan hibah publikasi baru (khusus dosen yang memenuhi syarat).
     */
    public function store(StoreHibahPublikasiRequest $request, string $jenis): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.create') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengajukan hibah publikasi.',
            ], 403);
        }

        $jenisHibah = $this->resolveJenis($jenis);
        $created = $this->service->create(
            $user,
            $jenisHibah,
            $request->validated(),
            $request->file('dokumen_pendukung')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan hibah publikasi berhasil dikirim dan menunggu verifikasi Admin UPPM.',
            'data' => $created,
        ], 201);
    }

    /**
     * Detail pengajuan hibah publikasi.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat rincian hibah publikasi.',
            ], 403);
        }

        $hibah = $this->service->getDetail($user, $id);

        return response()->json([
            'status' => 'success',
            'message' => 'Rincian pengajuan hibah publikasi berhasil dimuat.',
            'data' => $hibah,
        ]);
    }

    /**
     * Verifikasi pengajuan hibah publikasi oleh Admin UPPM (setujui + nominal atau tolak).
     */
    public function verify(VerifyHibahPublikasiRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $this->service->canVerify($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya Admin UPPM yang memiliki hak akses untuk memverifikasi hibah publikasi.',
            ], 403);
        }

        $updated = $this->service->verify($user, $id, $request->validated());
        $isApproved = $updated->status === HibahPublikasi::STATUS_DISETUJUI;

        return response()->json([
            'status' => 'success',
            'message' => $isApproved
                ? 'Pengajuan hibah publikasi disetujui dan telah dikirim ke SIKEU (Tab Hibah Internal).'
                : 'Pengajuan hibah publikasi telah ditolak.',
            'data' => $updated,
        ]);
    }

    /**
     * Mengambil Signed URL dokumen pendukung pengajuan hibah publikasi.
     */
    public function downloadDokumen(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengunduh dokumen pendukung.',
            ], 403);
        }

        $data = $this->service->getDokumenPendukungDownloadUrl($user, $id);

        return response()->json([
            'status' => 'success',
            'message' => 'Tautan unduh dokumen pendukung berhasil dibuat.',
            'data' => $data,
        ]);
    }

    /**
     * Mengambil Signed URL bukti transfer pencairan dari SIKEU.
     */
    public function downloadBuktiTransfer(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('sippm.hibah_publikasi.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengunduh bukti transfer.',
            ], 403);
        }

        $data = $this->service->getBuktiTransferDownloadUrl($user, $id);

        return response()->json([
            'status' => 'success',
            'message' => 'Tautan unduh bukti transfer berhasil dibuat.',
            'data' => $data,
        ]);
    }
}
