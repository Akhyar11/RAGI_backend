<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramKhusus;
use App\Models\Sikeu\SettingTarif;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SettingTarifController extends Controller
{
    /**
     * GET /api/v1/sikeu/master/setting-tarif
     * List setting tarif with filters & pagination.
     */
    public function index(Request $request)
    {
        $perPage = min(100, $request->integer('per_page', 15));
        $query = SettingTarif::with(['masterBiaya', 'programStudi', 'programKhusus', 'jalurKelas']);

        // Filter Tahun Angkatan
        if ($request->filled('tahun_angkatan')) {
            $query->where('tahun_angkatan', $request->tahun_angkatan);
        }

        // Filter Program Studi (dukung include_global / null fallback)
        if ($request->filled('program_studi_id')) {
            $prodiId = $request->program_studi_id;
            if ($request->boolean('include_global', false)) {
                $query->where(function ($q) use ($prodiId) {
                    $q->where('program_studi_id', $prodiId)
                      ->orWhereNull('program_studi_id');
                });
            } else {
                $query->where('program_studi_id', $prodiId);
            }
        }

        // Filter Semester (dukung include_all_semester / null fallback)
        if ($request->filled('semester')) {
            $sem = $request->semester;
            if ($request->boolean('include_global', false)) {
                $query->where(function ($q) use ($sem) {
                    $q->where('semester', $sem)
                      ->orWhereNull('semester');
                });
            } else {
                $query->where('semester', $sem);
            }
        }

        // Filter Jalur Kelas berdasarkan referensi ID master sikeu_jalur_kelas
        if ($request->filled('jalur_kelas_id')) {
            $jalurKelasIdFilter = $request->integer('jalur_kelas_id');
            if ($jalurKelasIdFilter <= 0 || ! \App\Models\Sikeu\JalurKelas::whereKey($jalurKelasIdFilter)->exists()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Jalur kelas tidak valid.',
                    'errors' => ['jalur_kelas_id' => ['Jalur kelas tidak ditemukan.']],
                ], 422);
            }
            $query->where('jalur_kelas_id', $jalurKelasIdFilter);
        } elseif ($request->filled('jalur_kelas')) {
            $jalurId = \App\Models\Sikeu\JalurKelas::where('nama_jalur', $request->jalur_kelas)->value('id');
            if (! $jalurId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Jalur kelas tidak ditemukan.',
                    'errors' => ['jalur_kelas' => ['Jalur kelas tidak ditemukan.']],
                ], 422);
            }
            $query->where('jalur_kelas_id', $jalurId);
        }

        // Filter Program Khusus (ketat untuk mahasiswa: cegah override lewat query param)
        $includeGlobal = $request->boolean('include_global', false);
        $pkScope = SettingTarif::applyProgramKhususFilter($query, $request, $includeGlobal);
        if (! $pkScope['allowed']) {
            $body = ['status' => 'error', 'message' => $pkScope['message'] ?? 'Akses ditolak.'];
            if ($pkScope['status'] === 422) {
                $body['errors'] = ['program_khusus_id' => [$body['message']]];
            }
            return response()->json($body, $pkScope['status']);
        }
        $effectiveProgramKhususId = $pkScope['filter'];

        // Filter aktif
        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        // Filter Search (by keterangan atau nama master biaya)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('keterangan', 'like', "%{$search}%")
                  ->orWhereHas('masterBiaya', function ($mb) use ($search) {
                      $mb->where('nama', 'like', "%{$search}%")
                         ->orWhere('kode', 'like', "%{$search}%");
                  });
            });
        }

        // Sorting
        $allowedSortColumns = ['id', 'created_at', 'tahun_angkatan', 'semester', 'nominal', 'jalur_kelas'];
        $sortBy = in_array($request->sort_by, $allowedSortColumns) ? $request->sort_by : 'id';
        $sortOrder = strtolower($request->sort_order) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data setting tarif berhasil dimuat',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ],
            'filters' => [
                'tahun_angkatan' => $request->tahun_angkatan,
                'program_studi_id' => $request->program_studi_id,
                'program_khusus_id' => $effectiveProgramKhususId,
                'include_global' => $includeGlobal,
                'semester' => $request->semester,
                'jalur_kelas' => $request->jalur_kelas,
                'search' => $request->search,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/master/setting-tarif
     * Create new setting tarif.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'master_biaya_id' => 'required|exists:sikeu_master_biaya,id',
            'tahun_angkatan' => 'required|integer|min:2020|max:2040',
            'program_studi_id' => 'nullable|integer',
            'semester' => 'nullable|integer|min:1|max:14',
            'jalur_kelas_id' => 'nullable|integer|exists:sikeu_jalur_kelas,id',
            'program_khusus_id' => 'nullable|integer|exists:siakad_program_khusus,id',
            'nominal' => 'required|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi setting tarif gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $programKhususId = $request->filled('program_khusus_id') ? $request->integer('program_khusus_id') : null;
        $jalurKelasId = $request->filled('jalur_kelas_id') ? $request->integer('jalur_kelas_id') : null;
        $jalurKelas = $jalurKelasId ? \App\Models\Sikeu\JalurKelas::find($jalurKelasId)?->nama_jalur : null;

        // Check unique combination using FK IDs (jalur_kelas_id & program_khusus_id)
        $query = SettingTarif::where('master_biaya_id', $request->master_biaya_id)
            ->where('tahun_angkatan', $request->tahun_angkatan);
        if ($jalurKelasId !== null) {
            $query->where('jalur_kelas_id', $jalurKelasId);
        } else {
            $query->whereNull('jalur_kelas_id');
        }

        if ($request->has('program_studi_id') && $request->program_studi_id !== null) {
            $query->where('program_studi_id', $request->program_studi_id);
        } else {
            $query->whereNull('program_studi_id');
        }

        if ($request->has('semester') && $request->semester !== null) {
            $query->where('semester', $request->semester);
        } else {
            $query->whereNull('semester');
        }

        if ($request->filled('program_khusus_id')) {
            $query->where('program_khusus_id', $request->integer('program_khusus_id'));
        } else {
            $query->whereNull('program_khusus_id');
        }

        $exists = $query->exists();

        if ($exists) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kombinasi tarif (Jenis Biaya + Angkatan + Prodi + Semester + Jalur Kelas) sudah ada.',
            ], 422);
        }

        $createPayload = [
            'master_biaya_id' => $request->master_biaya_id,
            'tahun_angkatan' => $request->tahun_angkatan,
            'program_studi_id' => $request->program_studi_id,
            'semester' => $request->semester,
            'jalur_kelas_id' => $jalurKelasId,
            'program_khusus_id' => $programKhususId,
            'nominal' => $request->nominal,
            'is_active' => $request->boolean('is_active', true),
            'keterangan' => $request->keterangan,
            'created_by' => auth()->id(),
        ];
        if ($jalurKelas !== null) {
            $createPayload['jalur_kelas'] = $jalurKelas;
        }
        $setting = SettingTarif::create($createPayload);

        try {
            \App\Services\AuditLogService::record(
                action: 'create',
                module: 'sikeu',
                tableName: $setting->getTable(),
                recordId: $setting->id,
                oldValues: null,
                newValues: $setting->getAttributes(),
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Audit setting tarif gagal: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Setting tarif berhasil ditambahkan.',
            'data' => $setting->load(['masterBiaya', 'programStudi', 'programKhusus']),
        ], 201);
    }

    /**
     * PUT /api/v1/sikeu/master/setting-tarif/{id}
     * Update existing setting tarif.
     */
    public function update(Request $request, $id)
    {
        $setting = SettingTarif::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'master_biaya_id' => 'sometimes|exists:sikeu_master_biaya,id',
            'tahun_angkatan' => 'sometimes|integer|min:2020|max:2040',
            'program_studi_id' => 'nullable|integer',
            'semester' => 'nullable|integer|min:1|max:14',
            'jalur_kelas' => 'sometimes|string|max:50',
            'program_khusus_id' => 'nullable|integer|exists:siakad_program_khusus,id',
            'nominal' => 'sometimes|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi setting tarif gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $request->only([
            'master_biaya_id', 'tahun_angkatan', 'program_studi_id',
            'semester', 'jalur_kelas', 'program_khusus_id', 'nominal', 'is_active', 'keterangan',
        ]);

        // Normalize null for uniqueness fields
        if (array_key_exists('program_studi_id', $data) && $data['program_studi_id'] === '') {
            $data['program_studi_id'] = null;
        }
        if (array_key_exists('semester', $data) && $data['semester'] === '') {
            $data['semester'] = null;
        }
        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        // Check unique combination excluding current record
        $masterBiayaId = $data['master_biaya_id'] ?? $setting->master_biaya_id;
        $tahunAngkatan = $data['tahun_angkatan'] ?? $setting->tahun_angkatan;
        $programStudiId = array_key_exists('program_studi_id', $data) ? $data['program_studi_id'] : $setting->program_studi_id;
        $semester = array_key_exists('semester', $data) ? $data['semester'] : $setting->semester;
        $jalurKelas = $data['jalur_kelas'] ?? $setting->jalur_kelas;
        $programKhususId = array_key_exists('program_khusus_id', $data) ? $data['program_khusus_id'] : $setting->program_khusus_id;

        $query = SettingTarif::where('master_biaya_id', $masterBiayaId)
            ->where('tahun_angkatan', $tahunAngkatan)
            ->where('jalur_kelas', $jalurKelas)
            ->where('id', '!=', $setting->id);

        if ($programStudiId === null || $programStudiId === '') {
            $query->whereNull('program_studi_id');
        } else {
            $query->where('program_studi_id', $programStudiId);
        }

        if ($semester === null || $semester === '') {
            $query->whereNull('semester');
        } else {
            $query->where('semester', $semester);
        }

        if ($programKhususId === null || $programKhususId === '') {
            $query->whereNull('program_khusus_id');
        } else {
            $query->where('program_khusus_id', $programKhususId);
        }

        if ($query->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kombinasi tarif (Jenis Biaya + Angkatan + Prodi + Semester + Jalur Kelas) sudah ada.',
            ], 422);
        }

        $oldValues = $setting->getOriginal();
        $setting->update($data);

        try {
            \App\Services\AuditLogService::record(
                action: 'update',
                module: 'sikeu',
                tableName: $setting->getTable(),
                recordId: $setting->id,
                oldValues: $oldValues,
                newValues: $setting->getChanges(),
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Audit update setting tarif gagal: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Setting tarif berhasil diperbarui.',
            'data' => $setting->load(['masterBiaya', 'programStudi', 'programKhusus']),
        ]);
    }

    /**
     * GET /api/v1/sikeu/master/setting-tarif/{id}
     * Get single setting tarif details.
     */
    public function show($id)
    {
        $setting = SettingTarif::with(['masterBiaya', 'programStudi', 'programKhusus'])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail setting tarif berhasil dimuat.',
            'data' => $setting,
        ]);
    }

    /**
     * DELETE /api/v1/sikeu/master/setting-tarif/{id}
     * Delete a setting tarif.
     */
    public function destroy($id)
    {
        $setting = SettingTarif::findOrFail($id);

        // Periksa apakah jenis biaya ini sudah pernah digunakan pada detail tagihan mahasiswa
        $isUsed = \App\Models\Sikeu\DetailTagihan::where('master_biaya_id', $setting->master_biaya_id)
            ->whereHas('tagihan', function ($q) use ($setting) {
                if ($setting->program_studi_id) {
                    $q->whereHas('mahasiswa', function ($m) use ($setting) {
                        $m->where('program_studi_id', $setting->program_studi_id);
                    });
                }
            })
            ->exists();

        if ($isUsed) {
            return response()->json([
                'status' => 'error',
                'message' => 'Setting tarif tidak dapat dihapus karena komponen biaya ini sudah pernah digunakan pada tagihan mahasiswa.',
            ], 422);
        }

        $setting->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Setting tarif berhasil dihapus.',
        ]);
    }

    /**
     * POST /api/v1/sikeu/master/setting-tarif/batch-delete
     * Menghapus banyak setting tarif sekaligus (ditolak bila sudah dipakai tagihan).
     */
    public function batchDestroy(Request $request)
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdmin() && ! $user->hasPermission('sikeu.master.manage'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin menghapus setting tarif.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer|distinct|exists:sikeu_setting_tarif,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi penghapusan setting tarif gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $items = SettingTarif::whereIn('id', $request->input('ids'))->get();
        $usedCount = 0;

        foreach ($items as $setting) {
            $isUsed = \App\Models\Sikeu\DetailTagihan::where('master_biaya_id', $setting->master_biaya_id)
                ->whereHas('tagihan', function ($q) use ($setting) {
                    if ($setting->program_studi_id) {
                        $q->whereHas('mahasiswa', function ($m) use ($setting) {
                            $m->where('program_studi_id', $setting->program_studi_id);
                        });
                    }
                })
                ->exists();

            if ($isUsed) {
                $usedCount++;
            }
        }

        if ($usedCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$usedCount} setting tarif yang sudah pernah digunakan pada tagihan mahasiswa sehingga tidak dapat dihapus.",
            ], 400);
        }

        $oldValues = $items
            ->mapWithKeys(fn ($setting) => [$setting->id => $setting->getOriginal()])
            ->all();
        $deletedCount = $items->count();
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($items) {
                foreach ($items as $setting) {
                    $setting->delete();
                }
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal menghapus setting tarif terpilih: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus setting tarif terpilih.',
            ], 500);
        }

        try {
            \App\Services\AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_setting_tarif',
                recordId: null,
                oldValues: $oldValues,
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log batch delete setting tarif: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $deletedCount . ' setting tarif berhasil dihapus.',
            'data' => null,
        ]);
    }

    /**
     * GET /api/v1/sikeu/master/program-studi
     * Get reference list of active Study Programs from database for tariff setting dropdown.
     */
    public function getProgramStudiList(Request $request)
    {
        $prodis = \App\Models\Siakad\ProgramStudi::orderBy('nama', 'asc')->get([
            'id', 'kode_prodi', 'nama', 'jenjang', 'is_active'
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $prodis
        ]);
    }
}
