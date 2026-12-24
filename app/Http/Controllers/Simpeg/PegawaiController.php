<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simpeg\StorePegawaiRequest;
use App\Http\Requests\Simpeg\UpdatePegawaiRequest;
use App\Models\Simpeg\Pegawai;
use App\Services\AuditLogService;
use App\Services\Simpeg\PegawaiImportService;
use App\Services\Simpeg\PegawaiService;
use Illuminate\Http\Request;

class PegawaiController extends Controller
{
    protected $pegawaiService;
    protected $pegawaiImportService;

    public function __construct(PegawaiService $pegawaiService, PegawaiImportService $pegawaiImportService)
    {
        $this->pegawaiService = $pegawaiService;
        $this->pegawaiImportService = $pegawaiImportService;
    }

    public function downloadTemplate(Request $request)
    {
        if (!$request->user()->hasPermission('simpeg.pegawai.read') && !$request->user()->hasPermission('simpeg.pegawai.create') && !$request->user()->hasPermission('simpeg.pegawai.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mengunduh template Data Pegawai.'
            ], 403);
        }

        $format = strtolower((string) $request->query('format', 'xlsx'));

        if ($format === 'csv') {
            $csvContent = $this->pegawaiImportService->getTemplateCsv();

            return response($csvContent, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="template_import_pegawai.csv"',
            ]);
        }

        $xlsxBinary = $this->pegawaiImportService->getTemplateXlsx();

        return response($xlsxBinary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="template_import_pegawai.xlsx"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function import(Request $request)
    {
        if (!$request->user()->hasPermission('simpeg.pegawai.create') && !$request->user()->hasPermission('simpeg.pegawai.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mengimpor Data Pegawai.'
            ], 403);
        }

        $request->validate([
            'file' => 'required|file|max:10240',
        ], [
            'file.required' => 'Berkas impor wajib diunggah.',
            'file.file' => 'Berkas yang diunggah tidak valid.',
            'file.max' => 'Ukuran berkas maksimal 10 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['csv', 'txt', 'xlsx', 'xls'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Format berkas tidak didukung. Harap unggah berkas .csv atau .xlsx.'
            ], 422);
        }

        $result = $this->pegawaiImportService->import($file);

        return response()->json([
            'status' => 'success',
            'message' => "Proses impor selesai: {$result['success']} berhasil, {$result['failed']} gagal.",
            'data' => $result
        ]);
    }

    /**
     * Mengekspor data pegawai terfilter dengan kolom kustom ke Excel (.xlsx).
     */
    public function export(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('simpeg.pegawai.export') && !$user->hasPermission('simpeg.pegawai.read') && !$user->hasPermission('simpeg.pegawai.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mengekspor Data Pegawai.'
            ], 403);
        }

        if (is_string($request->input('columns'))) {
            $request->merge([
                'columns' => array_filter(explode(',', $request->input('columns'))),
            ]);
        }

        $validColumns = array_keys(PegawaiService::EXPORTABLE_COLUMNS);
        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'unit_kerja_id' => 'nullable|integer|exists:simpeg_unit_kerja,id',
            'role_id' => 'nullable|integer|exists:core_roles,id',
            'jenis_pegawai' => 'nullable|string|max:50',
            'shift_template_id' => 'nullable|integer|exists:simpeg_shift_templates,id',
            'status' => 'nullable|string|max:50',
            'order_by' => 'nullable|string|in:nama_lengkap,nip,nidn,created_at,tanggal_masuk',
            'order_dir' => 'nullable|string|in:asc,desc,ASC,DESC',
            'sort_by' => 'nullable|string|in:nama_lengkap,nip,nidn,created_at,tanggal_masuk',
            'sort_dir' => 'nullable|string|in:asc,desc,ASC,DESC',
            'columns' => 'nullable|array',
            'columns.*' => ['string', \Illuminate\Validation\Rule::in($validColumns)],
        ]);

        $selectedColumns = $validated['columns'] ?? [];
        $filters = array_filter([
            'search' => $validated['search'] ?? null,
            'unit_kerja_id' => $validated['unit_kerja_id'] ?? null,
            'role_id' => $validated['role_id'] ?? null,
            'jenis_pegawai' => $validated['jenis_pegawai'] ?? null,
            'shift_template_id' => $validated['shift_template_id'] ?? null,
            'status' => $validated['status'] ?? null,
            'order_by' => $validated['order_by'] ?? $validated['sort_by'] ?? null,
            'order_dir' => $validated['order_dir'] ?? $validated['sort_dir'] ?? null,
        ], fn($v) => !is_null($v) && $v !== '');

        try {
            AuditLogService::record(
                module: 'simpeg',
                action: 'export',
                tableName: 'simpeg_pegawai',
                recordId: null,
                oldValues: null,
                newValues: [
                    'filters' => $filters,
                    'columns' => $selectedColumns,
                ],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log ekspor data pegawai: ' . $e->getMessage());
        }

        return $this->pegawaiService->exportPegawai($filters, $selectedColumns);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $pegawai = Pegawai::with(['unitKerja', 'jabatanFungsional', 'riwayatJabatan.jabatan', 'riwayatJabatan.jabatanFungsional', 'riwayatPendidikan', 'dosen.programStudi'])
            ->where('user_id', $user->id)
            ->first();

        if (!$pegawai) {
            $isSuperadmin = $user->hasRole('superadmin');
            $restrictedIds = app(\App\Services\IAM\RestrictedRoleService::class)->getRestrictedRoleIds();
            $hasRestrictedRole = !empty($restrictedIds) && $user->roles()->whereIn('core_roles.id', $restrictedIds)->exists();

            if ($isSuperadmin || $hasRestrictedRole) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Data profil pegawai tidak ditemukan untuk akun terestriksi.',
                    'data' => null
                ]);
            }

            $unitKerja = \App\Models\Simpeg\UnitKerja::first();
            $nama = $user->name ?: ucfirst($user->username);
            $isTendik = $user->hasRole('tendik');
            $isDosen = $user->hasRole('dosen');
            $isMagang = $user->hasRole('magang');
            $jenis = $isTendik ? 'tendik' : ($isDosen ? 'dosen' : ($isMagang ? 'tendik' : 'pegawai'));
            $pegawai = Pegawai::create([
                'user_id' => $user->id,
                'unit_kerja_id' => $unitKerja?->id,
                'nip' => $isMagang && !empty($user->username) ? $user->username : ('19920815' . rand(100000, 999999)),
                'nama_lengkap' => $nama,
                'jenis_kelamin' => 'P',
                'jenis_pegawai' => $jenis,
                'status_kepegawaian' => $isMagang ? 'magang' : 'tetap_yayasan',
                'terdampak_absensi' => !$isMagang,
                'status' => 'aktif',
                'telepon' => null,
                'alamat' => null,
            ]);
            $pegawai->load(['unitKerja', 'jabatanFungsional', 'riwayatJabatan', 'riwayatPendidikan']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Profil pegawai berhasil diambil',
            'data' => $pegawai
        ]);
    }

    public function index(Request $request)
    {
        if (!$request->user()->hasPermission('simpeg.pegawai.read') && !$request->user()->hasPermission('simpeg.pegawai.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk melihat Data Pegawai.'
            ], 403);
        }

        $filters = $request->only(['search', 'unit_kerja_id', 'jenis_pegawai', 'status_kepegawaian', 'role_id', 'status', 'shift_template_id', 'per_page']);
        $pegawai = $this->pegawaiService->getFiltered($filters);

        return response()->json([
            'status' => 'success',
            'data' => $pegawai
        ]);
    }

    public function getRoles(Request $request, \App\Services\IAM\RestrictedRoleService $restrictedRoleService)
    {
        $query = \App\Models\Role::where('is_active', true);
        $restrictedRoleService->applyVisibilityScope($query, $request->user());

        $roles = $query->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);

        return response()->json([
            'status' => 'success',
            'data' => $roles
        ]);
    }

    /**
     * Daftar Program Studi aktif untuk pengisian homebase dosen pada form pegawai.
     */
    public function getProgramStudi(Request $request)
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->hasPermission('simpeg.pegawai.read') && !$user->hasPermission('simpeg.pegawai.update') && !$user->hasPermission('simpeg.pegawai.manage'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mengakses daftar program studi.',
            ], 403);
        }

        $query = \App\Models\Siakad\ProgramStudi::where('is_active', true)
            ->orderBy('nama');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('kode_prodi', 'like', "%{$search}%")
                    ->orWhere('jenjang', 'like', "%{$search}%");
            });
        }

        $prodi = $query->get(['id', 'kode_prodi', 'nama', 'jenjang']);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar program studi aktif berhasil diambil.',
            'data' => $prodi,
        ]);
    }

    public function store(StorePegawaiRequest $request)
    {
        $pegawai = $this->pegawaiService->create($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Data Pegawai berhasil ditambahkan.',
            'data' => $pegawai
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $pegawai = Pegawai::with([
            'user.roles',
            'unitKerja',
            'jabatanFungsional',
            'shiftTemplate',
            'officeLocation',
            'additionalOffices',
            'riwayatJabatan.jabatan',
            'riwayatJabatan.jabatanFungsional',
            'riwayatPendidikan',
            'dosen.programStudi',
            'roles',
            'asetDipegang.ruangan',
        ])->findOrFail($id);

        $user = $request->user();
        $isManager = $user->isAdmin() || $user->hasPermission('simpeg.pegawai.manage');

        if (!$isManager) {
            if ($pegawai->user_id !== $user->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses Ditolak: Anda tidak memiliki hak akses untuk melihat rincian Data Pegawai lain.'
                ], 403);
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $pegawai
        ]);
    }

    public function update(UpdatePegawaiRequest $request, $id)
    {
        $pegawai = Pegawai::findOrFail($id);

        $updated = $this->pegawaiService->update($pegawai, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Data Pegawai berhasil diperbarui.',
            'data' => $updated
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if (!$request->user()->hasPermission('simpeg.pegawai.delete') && !$request->user()->hasPermission('simpeg.pegawai.manage')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk menghapus Data Pegawai.'
            ], 403);
        }

        $pegawai = Pegawai::findOrFail($id);
        $this->pegawaiService->delete($pegawai);

        return response()->json([
            'status' => 'success',
            'message' => 'Data Pegawai berhasil dihapus.'
        ]);
    }

    /**
     * Reset data biometrik wajah pegawai (Admin / HR).
     * Menghapus seluruh vektor wajah (utama + multi-pose) agar pegawai
     * dapat mendaftarkan ulang dari awal bila verifikasi sering gagal.
     */
    public function resetFace(Request $request, $id)
    {
        $pegawai = Pegawai::findOrFail($id);

        if (!$request->user()->hasPermission('simpeg.pegawai.update') && !$request->user()->hasPermission('simpeg.pegawai.manage') && !$request->user()->hasPermission('simpeg.presensi.manage') && !$request->user()->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses (permission) untuk mereset biometrik pegawai ini.'
            ], 403);
        }

        $oldValues = [
            'nip' => $pegawai->nip,
            'nama' => $pegawai->nama_lengkap,
            'is_face_enrolled' => !empty($pegawai->face_embedding),
            'face_enrolled_at' => $pegawai->face_enrolled_at?->toDateTimeString(),
        ];

        $pegawai->update([
            'face_embedding' => null,
            'face_embeddings' => null,
            'face_enrolled_at' => null,
        ]);

        try {
            AuditLogService::record('SIMPEG', 'reset_face', 'simpeg_pegawai', $pegawai->id, $oldValues, [
                'is_face_enrolled' => false,
                'face_enrolled_at' => null,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log reset wajah: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data biometrik wajah pegawai berhasil direset. Pegawai dapat mendaftarkan ulang melalui aplikasi mobile.',
            'data' => $pegawai->fresh(['unitKerja', 'officeLocation', 'shiftTemplate'])
        ]);
    }

    /**
     * Cek status clearance inventaris aset dinas dan peminjaman fasilitas pegawai.
     */
    public function clearance(Request $request, $id)
    {
        $pegawai = Pegawai::findOrFail($id);
        $user = $request->user();
        $isManager = $user->isAdmin() || $user->hasPermission('simpeg.pegawai.manage') || $user->hasPermission('simpeg.pegawai.read');

        if (!$isManager && $pegawai->user_id !== $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses Ditolak: Anda tidak memiliki hak akses untuk melihat status clearance pegawai ini.'
            ], 403);
        }

        $clearance = $this->pegawaiService->getClearanceStatus($pegawai);

        return response()->json([
            'status' => 'success',
            'data' => $clearance
        ]);
    }
}

