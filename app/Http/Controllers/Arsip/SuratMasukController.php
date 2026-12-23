<?php

namespace App\Http\Controllers\Arsip;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arsip\DisposisiSuratMasukRequest;
use App\Http\Requests\Arsip\StoreSuratMasukRequest;
use App\Http\Requests\Arsip\UpdateSuratMasukRequest;
use App\Models\Arsip\SuratMasuk;
use App\Models\Simpeg\Pegawai;
use App\Services\Arsip\SuratMasukService;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SuratMasukController extends Controller
{
    public function __construct(
        protected SuratMasukService $service,
        protected FileStorageService $fileStorage
    ) {}

    private function canDisposisi($user): bool
    {
        return (bool) $user && (
            $user->hasRole('pimpinan')
            || $user->hasPermission('arsip.surat_masuk.disposisi')
            || $user->isSuperAdmin()
            || $user->hasRole('admin')
        );
    }

    /**
     * Daftar surat masuk eksternal dengan filter & pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('arsip.surat_masuk.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat daftar surat masuk.',
            ], 403);
        }

        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $filters = $request->only([
            'search',
            'status_disposisi',
            'sifat_surat',
            'disposisi_pegawai_id',
            'tanggal_dari',
            'tanggal_sampai',
            'has_file',
            'sort_by',
            'sort_order',
        ]);

        if (! isset($filters['sort_order']) && $request->filled('sort_dir')) {
            $filters['sort_order'] = $request->input('sort_dir');
        }

        $paginated = $this->service->getPaginated($filters, $perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar surat masuk berhasil dimuat.',
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'filters' => [
                'search' => $request->input('search'),
                'status_disposisi' => $request->input('status_disposisi'),
                'sifat_surat' => $request->input('sifat_surat'),
                'disposisi_pegawai_id' => $request->input('disposisi_pegawai_id'),
                'sort_by' => $filters['sort_by'] ?? 'tanggal_terima',
                'sort_order' => $filters['sort_order'] ?? 'desc',
            ],
        ]);
    }

    /**
     * Opsi daftar pegawai aktif untuk penunjukan disposisi oleh Admin Arsip.
     */
    public function pegawaiOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (
            ! $user->hasPermission('arsip.surat_masuk.read')
            && ! $user->hasPermission('arsip.surat_masuk.create')
            && ! $user->hasPermission('arsip.surat_masuk.update')
            && ! $user->hasPermission('arsip.surat_masuk.disposisi')
            && ! $user->hasPermission('arsip.nomor_surat.read')
            && ! $user->hasPermission('arsip.nomor_surat.create')
            && ! $user->hasRole('pimpinan')
            && ! $user->isAdmin()
        )) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengambil daftar pegawai.',
            ], 403);
        }

        $query = Pegawai::query()
            ->with(['unitKerja:id,nama', 'jabatanFungsional:id,nama'])
            ->where(function ($q) {
                $q->where('is_active', true)
                    ->orWhere('status', Pegawai::STATUS_AKTIF)
                    ->orWhereNull('status');
            });

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%")
                    ->orWhere('nidn', 'like', "%{$search}%")
                    ->orWhere('nuptk', 'like', "%{$search}%");
            });
        }

        $limit = min(50, max(1, $request->integer('limit', 25)));
        $items = $query->orderBy('nama_lengkap')
            ->limit($limit)
            ->get(['id', 'nama_lengkap', 'nip', 'nidn', 'nuptk', 'unit_kerja_id', 'jabatan_fungsional_id'])
            ->map(fn (Pegawai $p) => [
                'id' => $p->id,
                'nama_lengkap' => $p->nama_lengkap,
                'nip' => $p->nip,
                'nidn' => $p->nidn,
                'nuptk' => $p->nuptk,
                'unit_kerja' => $p->unitKerja?->nama ?? '',
                'jabatan' => $p->jabatanFungsional?->nama ?? '',
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pegawai berhasil dimuat.',
            'data' => $items,
        ]);
    }

    /**
     * Menyimpan surat masuk baru ke sistem.
     */
    public function store(StoreSuratMasukRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('arsip.surat_masuk.create') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk menambah surat masuk.',
            ], 403);
        }

        $file = $request->hasFile('file_surat') && $request->file('file_surat')->isValid()
            ? $request->file('file_surat')
            : null;

        $payload = $request->validated();
        // Penunjukan pegawai disposisi hanya dilakukan oleh Pimpinan pada tahap disposisi terpisah.
        unset($payload['disposisi_pegawai_id'], $payload['disposisi_catatan'], $payload['disposisi_catatan_lain']);

        $created = $this->service->create($payload, $user->id, $file);

        return response()->json([
            'status' => 'success',
            'message' => 'Surat masuk eksternal berhasil dicatat ke dalam agenda arsip.',
            'data' => $created,
        ], 201);
    }

    /**
     * Menampilkan rincian surat masuk dan informasi disposisi.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('arsip.surat_masuk.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat detail surat masuk.',
            ], 403);
        }

        $surat = SuratMasuk::with([
            'disposisiPegawai:id,nama_lengkap,nip,nidn,user_id,unit_kerja_id,jabatan_fungsional_id',
            'disposisiPegawai.user:id,email',
            'disposisiPegawai.unitKerja:id,nama',
            'disposisiPegawai.jabatanFungsional:id,nama',
            'disposisiPegawais:id,nama_lengkap,nip,nidn,user_id,unit_kerja_id,jabatan_fungsional_id',
            'disposisiPegawais.user:id,email',
            'disposisiPegawais.unitKerja:id,nama',
            'disposisiPegawais.jabatanFungsional:id,nama',
            'disposisiBy:id,name,email',
            'pembuat:id,name,email',
        ])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail surat masuk berhasil dimuat.',
            'data' => $surat,
        ]);
    }

    /**
     * Memperbarui data surat masuk.
     */
    public function update(UpdateSuratMasukRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('arsip.surat_masuk.update') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengubah data surat masuk.',
            ], 403);
        }

        $file = $request->hasFile('file_surat') && $request->file('file_surat')->isValid()
            ? $request->file('file_surat')
            : null;

        $payload = $request->validated();
        if (! $this->canDisposisi($user)) {
            unset($payload['disposisi_pegawai_id'], $payload['disposisi_catatan'], $payload['disposisi_catatan_lain']);
        }

        $updated = $this->service->update($id, $payload, $user->id, $file);

        return response()->json([
            'status' => 'success',
            'message' => 'Data surat masuk berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Menunjuk 1 pegawai / dosen untuk menerima disposisi tugas dari surat masuk.
     */
    public function disposisi(DisposisiSuratMasukRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $this->canDisposisi($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya Pimpinan yang memiliki hak akses untuk melakukan disposisi surat masuk.',
            ], 403);
        }

        $validated = $request->validated();
        $pegawaiIds = ! empty($validated['disposisi_pegawai_ids'])
            ? $validated['disposisi_pegawai_ids']
            : [$validated['disposisi_pegawai_id']];

        $ttdFile = $request->hasFile('disposisi_ttd_file') && $request->file('disposisi_ttd_file')->isValid()
            ? $request->file('disposisi_ttd_file')
            : null;

        $updated = $this->service->assignDisposisi(
            $id,
            $pegawaiIds,
            $validated['disposisi_catatan'] ?? null,
            $user->id,
            array_intersect_key($validated, array_flip([
                'nama_acara',
                'tanggal_acara',
                'jam_mulai_acara',
                'jam_selesai_acara',
                'lokasi_acara',
                'disposisi_catatan_lain',
                'disposisi_ttd_signature',
                'clear_disposisi_ttd',
            ])),
            $ttdFile
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Disposisi surat masuk berhasil ditetapkan, Lembar Disposisi diterbitkan, dan dikirim ke Admin Arsip serta pegawai bersangkutan.',
            'data' => $updated,
        ]);
    }

    /**
     * Mengunduh dokumen PDF Lembar Disposisi yang telah disetujui Pimpinan.
     */
    public function downloadLembarDisposisi(Request $request, int $id)
    {
        $user = $request->user();
        if (! $user || (
            ! $user->hasPermission('arsip.surat_masuk.read')
            && ! $user->hasPermission('arsip.surat_masuk.disposisi')
            && ! $user->hasRole('pimpinan')
            && ! $user->isAdmin()
        )) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengunduh Lembar Disposisi surat masuk.',
            ], 403);
        }

        $surat = SuratMasuk::findOrFail($id);
        if ($surat->status_disposisi === SuratMasuk::STATUS_BELUM_DISPOSISI && empty($surat->disposisi_at)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Lembar Disposisi belum tersedia karena surat masuk belum disetujui/didisposisikan oleh Pimpinan.',
            ], 400);
        }

        $pdfBytes = $this->service->getLembarDisposisiPdfBytes($surat);

        try {
            AuditLogService::record(
                module: 'ARSIP',
                action: 'download_lembar_disposisi',
                tableName: 'core_arsip_surat_masuk',
                recordId: $surat->id,
                oldValues: null,
                newValues: [
                    'nomor_agenda' => $surat->nomor_agenda,
                    'downloaded_at' => now()->toIso8601String(),
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log download Lembar Disposisi: ' . $e->getMessage());
        }

        $safeAgenda = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $surat->nomor_agenda) ?: (string) $surat->id;
        $filename = "Lembar_Disposisi_{$safeAgenda}.pdf";
        $dispositionType = $request->query('download') ? 'attachment' : 'inline';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$dispositionType}; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Mengambil tautan unduh bertanda tangan berkas scan surat masuk.
     */
    public function downloadFile(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('arsip.surat_masuk.read') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengunduh berkas surat masuk.',
            ], 403);
        }

        $surat = SuratMasuk::findOrFail($id);
        if (empty($surat->file_surat_path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Berkas scan surat masuk belum diunggah.',
            ], 404);
        }

        try {
            AuditLogService::record(
                module: 'ARSIP',
                action: 'download_file_surat_masuk',
                tableName: 'core_arsip_surat_masuk',
                recordId: $surat->id,
                oldValues: null,
                newValues: ['downloaded_at' => now()->toIso8601String()]
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log download surat masuk: ' . $e->getMessage());
        }

        $signedUrl = $this->fileStorage->signedUrl($surat->file_surat_path);

        return response()->json([
            'status' => 'success',
            'message' => 'Tautan unduh berkas surat masuk berhasil dibuat.',
            'data' => [
                'nomor_agenda' => $surat->nomor_agenda,
                'download_url' => $signedUrl,
                'expires_in_minutes' => 15,
            ],
        ]);
    }

    /**
     * Menghapus data surat masuk (soft delete).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasPermission('arsip.surat_masuk.delete') && ! $user->isAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk menghapus data surat masuk.',
            ], 403);
        }

        $this->service->delete($id, $user->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Data surat masuk berhasil dihapus.',
            'data' => null,
        ]);
    }
}
