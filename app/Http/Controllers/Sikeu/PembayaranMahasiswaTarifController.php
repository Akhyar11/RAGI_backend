<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\AlihPeriodeTagihanRequest;
use App\Services\AuditLogService;
use App\Services\Sikeu\AlihPeriodeTagihanService;
use App\Services\Sikeu\JurnalSikeuService;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\SettingTarif;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\VirtualAccount;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramKhusus;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\Spmb\MasterTahunAkademik;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\Sikeu\VaNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PembayaranMahasiswaTarifController extends Controller
{
    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/tarif
     * List pengaturan tarif komponen biaya berdasarkan prodi dan angkatan.
     */
    public function index(Request $request)
    {
        $perPage = min(100, $request->integer('per_page', 15));
        $query = SettingTarif::with(['masterBiaya', 'programStudi', 'programKhusus', 'jalurKelas']);

        // Filter Komponen Biaya (Katalog Biaya)
        if ($request->filled('master_biaya_id')) {
            $query->where('master_biaya_id', $request->master_biaya_id);
        }

        // Filter Tahun Angkatan
        if ($request->filled('tahun_angkatan')) {
            $query->where('tahun_angkatan', $request->tahun_angkatan);
        }

        // Filter Program Studi
        if ($request->has('program_studi_id') && $request->program_studi_id !== '' && $request->program_studi_id !== 'all') {
            if ($request->program_studi_id === 'global' || $request->program_studi_id === 'null') {
                $query->whereNull('program_studi_id');
            } else {
                $query->where('program_studi_id', $request->program_studi_id);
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
        $effectiveProgramKhususFilter = $pkScope['filter'];

        // Filter Semester (khusus semester tertentu atau umum semua semester)
        if ($request->has('semester') && $request->semester !== '' && $request->semester !== 'all') {
            if ($request->semester === 'global' || $request->semester === 'null') {
                $query->whereNull('semester');
            } else {
                $query->where('semester', (int)$request->semester);
            }
        }
        // Filter Status Aktif
        if ($request->has('is_active') && $request->is_active !== '') {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        // Filter Pencarian (Nama/Kode Biaya atau Keterangan)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('keterangan', 'like', "%{$search}%")
                  ->orWhereHas('masterBiaya', function ($mb) use ($search) {
                      $mb->where('nama', 'like', "%{$search}%")
                         ->orWhere('kode', 'like', "%{$search}%");
                  })
                  ->orWhereHas('programStudi', function ($ps) use ($search) {
                      $ps->where('nama', 'like', "%{$search}%")
                         ->orWhere('kode_prodi', 'like', "%{$search}%");
                  });
            });
        }

        // Pengurutan (Sorting)
        $allowedSortColumns = ['id', 'created_at', 'tahun_angkatan', 'semester', 'nominal'];
        $sortBy = in_array($request->sort_by, $allowedSortColumns) ? $request->sort_by : 'id';
        $sortOrder = strtolower($request->sort_order) === 'asc' ? 'asc' : 'desc';

        if ($request->sort_by === 'komponen') {
            $query->join('sikeu_master_biaya', 'sikeu_setting_tarif.master_biaya_id', '=', 'sikeu_master_biaya.id')
                  ->orderBy('sikeu_master_biaya.nama', $sortOrder)
                  ->select('sikeu_setting_tarif.*');
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        $paginated = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar tarif komponen biaya berhasil dimuat',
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
                'master_biaya_id' => $request->master_biaya_id,
                'tahun_angkatan' => $request->tahun_angkatan,
                'program_studi_id' => $request->program_studi_id,
                'program_khusus_id' => $effectiveProgramKhususFilter,
                'include_global' => $includeGlobal,
                'jalur_kelas' => $request->jalur_kelas,
                'semester' => $request->semester,
                'is_active' => $request->is_active,
                'search' => $request->search,
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/tarif
     * Menambahkan tarif komponen biaya baru berdasarkan prodi & angkatan dengan hierarki ketat.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'master_biaya_id' => 'required|integer|exists:sikeu_master_biaya,id',
            'tahun_angkatan' => 'required|integer|min:2000|max:2050',
            'program_studi_id' => 'nullable|integer|exists:siakad_program_studi,id',
            'program_khusus_id' => 'nullable|integer|exists:siakad_program_khusus,id',
            'jalur_kelas_id' => 'nullable|integer|exists:sikeu_jalur_kelas,id',
            'semester' => 'nullable|integer|min:1|max:14',
            'nominal' => 'required|numeric|min:0',
            'keterangan' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi tarif gagal diproses.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $prodiId = $request->filled('program_studi_id') ? (int)$request->program_studi_id : null;
        $programKhususId = $request->filled('program_khusus_id') ? (int)$request->program_khusus_id : null;
        $jalurKelasId = $request->filled('jalur_kelas_id') ? $request->integer('jalur_kelas_id') : null;
        $jalurKelas = $jalurKelasId ? \App\Models\Sikeu\JalurKelas::find($jalurKelasId)?->nama_jalur : null;
        $tahunAngkatan = (int)$request->tahun_angkatan;
        $masterBiayaId = (int)$request->master_biaya_id;
        // Semester null = berlaku semua semester; angka = hanya semester tersebut
        // (misal biaya lab/magang hanya semester 3 dan 5).
        $semester = $request->filled('semester') ? (int)$request->semester : null;

        // Cakupan semester bertabrakan bila salah satunya umum (null) atau sama.
        // Tarif baru "semua semester" (null) selalu bertabrakan dengan yang ada.
        $scopeSemester = function ($query) use ($semester) {
            if ($semester !== null) {
                $query->where(function ($q) use ($semester) {
                    $q->whereNull('semester')->orWhere('semester', $semester);
                });
            }
        };
        $scopeProgramKhusus = function ($query) use ($programKhususId) {
            if ($programKhususId === null) {
                $query->whereNull('program_khusus_id');
            } else {
                $query->where('program_khusus_id', $programKhususId);
            }
        };

        // Rule 1: Jika sudah ada tarif aktif untuk "Semua Program Studi" (Global) pada komponen,
        // angkatan, jalur program khusus, dan cakupan semester ini -> dilarang input baru.
        $globalQuery = SettingTarif::where('master_biaya_id', $masterBiayaId)
            ->where('tahun_angkatan', $tahunAngkatan)
            ->whereNull('program_studi_id')
            ->where('is_active', true);
        $scopeProgramKhusus($globalQuery);
        $scopeSemester($globalQuery);
        $globalActiveExists = $globalQuery->exists();

        if ($globalActiveExists) {
            $suffix = $programKhususId !== null ? ' dan jalur program khusus' : '';
            return response()->json([
                'status' => 'error',
                'message' => "Komponen biaya ini sudah disetting aktif untuk Semua Program Studi pada angkatan{$suffix} ini. Tidak perlu menginputkan tarif lagi.",
            ], 422);
        }

        // Rule 2: Jika user memilih "Semua Program Studi" (Global),
        // pastikan belum ada tarif spesifik per prodi yang aktif pada jalur program khusus yang sama.
        if ($prodiId === null) {
            $prodiQuery = SettingTarif::where('master_biaya_id', $masterBiayaId)
                ->where('tahun_angkatan', $tahunAngkatan)
                ->whereNotNull('program_studi_id')
                ->where('is_active', true);
            $scopeProgramKhusus($prodiQuery);
            $scopeSemester($prodiQuery);
            $prodiTarifActiveExists = $prodiQuery->exists();

            if ($prodiTarifActiveExists) {
                $suffix = $programKhususId !== null ? ' dan jalur program khusus' : '';
                return response()->json([
                    'status' => 'error',
                    'message' => "Sudah terdapat tarif aktif spesifik per program studi untuk komponen biaya ini pada angkatan{$suffix} ini. Harap nonaktifkan tarif prodi terlebih dahulu jika ingin menerapkan satu tarif untuk Semua Program Studi.",
                ], 422);
            }
        }

        // Rule 3: Cek duplikasi kombinasi tepat (master_biaya_id + tahun_angkatan + program_studi_id + program_khusus_id + semester)
        $existsQuery = SettingTarif::where('master_biaya_id', $masterBiayaId)
            ->where('tahun_angkatan', $tahunAngkatan);

        if ($prodiId === null) {
            $existsQuery->whereNull('program_studi_id');
        } else {
            $existsQuery->where('program_studi_id', $prodiId);
        }

        $scopeProgramKhusus($existsQuery);

        if ($semester === null) {
            $existsQuery->whereNull('semester');
        } else {
            $existsQuery->where('semester', $semester);
        }

        if ($existsQuery->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tarif untuk komponen biaya ini pada tahun angkatan, program studi, dan jalur program khusus yang dipilih sudah terdaftar.',
            ], 422);
        }

        $payload = [
            'master_biaya_id' => $masterBiayaId,
            'tahun_angkatan' => $tahunAngkatan,
            'program_studi_id' => $prodiId,
            'program_khusus_id' => $programKhususId,
            'jalur_kelas_id' => $jalurKelasId,
            'semester' => $semester,
            'nominal' => $request->nominal,
            'is_active' => $request->boolean('is_active', true),
            'keterangan' => $request->keterangan,
            'created_by' => auth()->id(),
        ];
        if ($jalurKelas !== null) {
            $payload['jalur_kelas'] = $jalurKelas;
        }
        $item = SettingTarif::create($payload);

        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'create',
                tableName: $item->getTable(),
                recordId: (int) $item->id,
                oldValues: null,
                newValues: $item->getAttributes(),
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit create setting tarif: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Tarif komponen biaya berhasil ditambahkan.',
            'data' => $item->load(['masterBiaya', 'programStudi', 'programKhusus', 'jalurKelas']),
        ], 201);
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}
     * Menampilkan detail tarif komponen biaya.
     */
    public function show($id)
    {
        $item = SettingTarif::with(['masterBiaya', 'programStudi', 'programKhusus'])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail tarif berhasil dimuat',
            'data' => $item,
        ]);
    }

    /**
     * PUT /api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}
     * Memperbarui tarif komponen biaya dengan proteksi hierarki.
     */
    public function update(Request $request, $id)
    {
        $item = SettingTarif::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'master_biaya_id' => 'sometimes|required|integer|exists:sikeu_master_biaya,id',
            'tahun_angkatan' => 'sometimes|required|integer|min:2000|max:2050',
            'program_studi_id' => 'nullable|integer|exists:siakad_program_studi,id',
            'program_khusus_id' => 'nullable|integer|exists:siakad_program_khusus,id',
            'jalur_kelas_id' => 'nullable|integer|exists:sikeu_jalur_kelas,id',
            'semester' => 'nullable|integer|min:1|max:14',
            'nominal' => 'sometimes|required|numeric|min:0',
            'keterangan' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi perubahan tarif gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $newBiayaId = $request->filled('master_biaya_id') ? (int)$request->master_biaya_id : $item->master_biaya_id;
        $newAngkatan = $request->filled('tahun_angkatan') ? (int)$request->tahun_angkatan : $item->tahun_angkatan;
        $newProdiId = $request->has('program_studi_id')
            ? ($request->filled('program_studi_id') ? (int)$request->program_studi_id : null)
            : $item->program_studi_id;
        $newProgramKhususId = $request->has('program_khusus_id')
            ? ($request->filled('program_khusus_id') ? (int)$request->program_khusus_id : null)
            : ($item->program_khusus_id ? (int)$item->program_khusus_id : null);
        $newSemester = $request->has('semester')
            ? ($request->filled('semester') ? (int)$request->semester : null)
            : $item->semester;
        $newIsActive = $request->has('is_active') ? $request->boolean('is_active') : $item->is_active;

        $semesterOverlap = function ($query) use ($newSemester) {
            if ($newSemester !== null) {
                $query->where(function ($q) use ($newSemester) {
                    $q->whereNull('semester')->orWhere('semester', $newSemester);
                });
            }
        };
        $scopeProgramKhusus = function ($query) use ($newProgramKhususId) {
            if ($newProgramKhususId === null) {
                $query->whereNull('program_khusus_id');
            } else {
                $query->where('program_khusus_id', $newProgramKhususId);
            }
        };

        // Cek duplikasi kombinasi jika kombinasi berubah
        if ($newBiayaId !== $item->master_biaya_id || $newAngkatan !== $item->tahun_angkatan || $newProdiId !== $item->program_studi_id || $newProgramKhususId !== ($item->program_khusus_id ? (int)$item->program_khusus_id : null) || $newSemester !== $item->semester) {
            $duplicateQuery = SettingTarif::where('id', '!=', $item->id)
                ->where('master_biaya_id', $newBiayaId)
                ->where('tahun_angkatan', $newAngkatan);

            if ($newProdiId === null) {
                $duplicateQuery->whereNull('program_studi_id');
            } else {
                $duplicateQuery->where('program_studi_id', $newProdiId);
            }

            $scopeProgramKhusus($duplicateQuery);

            if ($newSemester === null) {
                $duplicateQuery->whereNull('semester');
            } else {
                $duplicateQuery->where('semester', $newSemester);
            }

            if ($duplicateQuery->exists()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kombinasi tarif untuk komponen biaya, angkatan, program studi, jalur program khusus, dan semester ini sudah ada pada data lain.',
                ], 422);
            }
        }

        // Cek hierarki ketika tarif aktif
        if ($newIsActive) {
            if ($newProdiId !== null) {
                $globalQuery = SettingTarif::where('id', '!=', $item->id)
                    ->where('master_biaya_id', $newBiayaId)
                    ->where('tahun_angkatan', $newAngkatan)
                    ->whereNull('program_studi_id')
                    ->where('is_active', true);
                $scopeProgramKhusus($globalQuery);
                $semesterOverlap($globalQuery);
                $hasGlobalActive = $globalQuery->exists();

                if ($hasGlobalActive) {
                    $suffix = $newProgramKhususId !== null ? ' dan jalur program khusus' : '';
                    return response()->json([
                        'status' => 'error',
                        'message' => "Komponen biaya ini sudah disetting aktif untuk Semua Program Studi pada angkatan{$suffix} ini. Tidak perlu mengaktifkan tarif spesifik prodi.",
                    ], 422);
                }
            } else {
                $prodiQuery = SettingTarif::where('id', '!=', $item->id)
                    ->where('master_biaya_id', $newBiayaId)
                    ->where('tahun_angkatan', $newAngkatan)
                    ->whereNotNull('program_studi_id')
                    ->where('is_active', true);
                $scopeProgramKhusus($prodiQuery);
                $semesterOverlap($prodiQuery);
                $hasProdiActive = $prodiQuery->exists();

                if ($hasProdiActive) {
                    $suffix = $newProgramKhususId !== null ? ' dan jalur program khusus' : '';
                    return response()->json([
                        'status' => 'error',
                        'message' => "Sudah terdapat tarif aktif spesifik per program studi untuk komponen biaya ini pada angkatan{$suffix} ini. Harap nonaktifkan tarif prodi terlebih dahulu jika ingin menggunakan tarif Semua Program Studi.",
                    ], 422);
                }
            }
        }

        $updateData = [];
        if ($request->filled('master_biaya_id')) $updateData['master_biaya_id'] = $newBiayaId;
        if ($request->filled('tahun_angkatan')) $updateData['tahun_angkatan'] = $newAngkatan;
        if ($request->has('program_studi_id')) $updateData['program_studi_id'] = $newProdiId;
        if ($request->has('program_khusus_id')) {
            $updateData['program_khusus_id'] = $newProgramKhususId;
        }
        if ($request->has('jalur_kelas_id')) {
            $newJalurKelasId = $request->filled('jalur_kelas_id') ? $request->integer('jalur_kelas_id') : null;
            $updateData['jalur_kelas_id'] = $newJalurKelasId;
            if ($newJalurKelasId !== null) {
                $jalurNama = \App\Models\Sikeu\JalurKelas::find($newJalurKelasId)?->nama_jalur;
                if ($jalurNama !== null) {
                    $updateData['jalur_kelas'] = $jalurNama;
                }
            }
        }
        if ($request->has('semester')) $updateData['semester'] = $newSemester;
        if ($request->has('nominal')) $updateData['nominal'] = $request->nominal;
        if ($request->has('is_active')) $updateData['is_active'] = $newIsActive;
        if ($request->has('keterangan')) $updateData['keterangan'] = $request->keterangan;

        $oldValues = $item->getOriginal();
        $item->update($updateData);
        $newValues = $item->getChanges();

        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'update',
                tableName: $item->getTable(),
                recordId: (int) $item->id,
                oldValues: $oldValues,
                newValues: $newValues,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit update setting tarif: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Tarif komponen biaya berhasil diperbarui.',
            'data' => $item->load(['masterBiaya', 'programStudi', 'programKhusus', 'jalurKelas']),
        ]);
    }

    /**
     * DELETE /api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}
     * Menghapus tarif komponen biaya dengan proteksi integritas.
     */
    public function destroy($id)
    {
        $item = SettingTarif::findOrFail($id);

        // Proteksi: cek apakah tarif ini benar-benar pernah dipakai menagih.
        // Penagihan selalu mengambil tarif berdasarkan tahun angkatan mahasiswa
        // (lihat tarifMahasiswa()), sehingga pemisah angkatan WAJIB ikut dicek:
        // tarif angkatan 2023 hanya terpakai bila ada tagihan milik mahasiswa
        // angkatan 2023 (atau calon mahasiswa gelombang dibuka tahun 2023)
        // yang memuat komponen biaya yang sama.
        $isUsed = DetailTagihan::where('master_biaya_id', $item->master_biaya_id)
            ->whereHas('tagihan', function ($q) use ($item) {
                $q->where(function ($qq) use ($item) {
                    $qq->whereHas('mahasiswa', function ($m) use ($item) {
                        $m->where('angkatan', $item->tahun_angkatan);
                        if ($item->program_studi_id) {
                            $m->where('program_studi_id', $item->program_studi_id);
                        }
                    })->orWhereHas('calonMahasiswa', function ($calon) use ($item) {
                        $calon->where('angkatan', $item->tahun_angkatan);
                    });
                });
            })
            ->exists();

        if ($isUsed) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tarif tidak dapat dihapus karena komponen biaya ini sudah pernah diterbitkan pada tagihan mahasiswa. Anda dapat menonaktifkan status tarif tersebut sebagai alternatif.',
            ], 422);
        }

        $item->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Tarif komponen biaya berhasil dihapus.',
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/tarif/batch-delete
     * Menghapus banyak tarif komponen biaya sekaligus dengan guard pemakaian tagihan.
     */
    public function batchDestroy(Request $request)
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdmin() && ! $user->hasPermission('sikeu.master.manage'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin menghapus tarif komponen biaya.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer|distinct|exists:sikeu_setting_tarif,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi penghapusan tarif gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $items = SettingTarif::whereIn('id', $request->input('ids'))->get();
        $usedCount = 0;

        foreach ($items as $item) {
            $isUsed = DetailTagihan::where('master_biaya_id', $item->master_biaya_id)
                ->whereHas('tagihan', function ($q) use ($item) {
                    $q->where(function ($qq) use ($item) {
                        $qq->whereHas('mahasiswa', function ($m) use ($item) {
                            $m->where('angkatan', $item->tahun_angkatan);
                            if ($item->program_studi_id) {
                                $m->where('program_studi_id', $item->program_studi_id);
                            }
                        })->orWhereHas('calonMahasiswa', function ($calon) use ($item) {
                            $calon->where('angkatan', $item->tahun_angkatan);
                        });
                    });
                })
                ->exists();

            if ($isUsed) {
                $usedCount++;
            }
        }

        if ($usedCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$usedCount} tarif yang sudah pernah diterbitkan pada tagihan mahasiswa sehingga tidak dapat dihapus. Nonaktifkan tarif tersebut sebagai alternatif.",
            ], 400);
        }

        $oldValues = $items
            ->mapWithKeys(fn ($item) => [$item->id => $item->getOriginal()])
            ->all();
        $deletedCount = $items->count();
        try {
            DB::transaction(function () use ($items) {
                foreach ($items as $item) {
                    $item->delete();
                }
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal menghapus tarif terpilih: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus tarif terpilih.',
            ], 500);
        }

        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_setting_tarif',
                recordId: null,
                oldValues: $oldValues,
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log batch delete tarif: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $deletedCount . ' tarif komponen biaya berhasil dihapus.',
            'data' => null,
        ]);
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/tarif-mahasiswa
     * Mengambil komponen-komponen tarif dinamis yang berlaku untuk mahasiswa tertentu.
     * Mengadopsi hierarki: spesifik prodi jika ada, fallback ke Semua Program Studi (Global).
     */
    public function tarifMahasiswa(Request $request)
    {
        $mahasiswaId = $request->input('mahasiswa_id');
        $calonId = $request->input('calon_mahasiswa_id');
        $isCalon = $request->input('tipe_referensi') === 'calon_mahasiswa' || $request->filled('calon_mahasiswa_id') || $request->boolean('is_calon_mahasiswa');

        $studentData = null;
        $tahunAngkatan = $request->filled('tahun_angkatan') ? (int)$request->tahun_angkatan : null;
        $prodiId = $request->filled('program_studi_id') ? (int)$request->program_studi_id : null;

        if ($isCalon && $calonId) {
            $calon = PendaftaranCalonMhs::with(['programStudi'])->find($calonId);
            if ($calon) {
                $tahunAngkatan = $tahunAngkatan ?: ($calon->angkatan ?: \App\Models\Siakad\TahunAkademik::angkatanPmb());
                $prodiId = $prodiId ?: $calon->program_studi_id;
                $studentData = [
                    'id' => $calon->id,
                    'calon_mahasiswa_id' => $calon->id,
                    'nim' => $calon->nim ?: ($calon->no_pendaftaran ?: '-'),
                    'nama' => $calon->nama_lengkap,
                    'is_calon_mahasiswa' => true,
                    'prodi' => $calon->programStudi?->nama ?? '-',
                    'tahun_angkatan' => $tahunAngkatan,
                ];
            }
        } elseif ($mahasiswaId) {
            $siakad = Mahasiswa::with('programStudi')->find($mahasiswaId);
            if ($siakad) {
                $tahunAngkatan = $tahunAngkatan ?: ($siakad->angkatan ?: date('Y'));
                $prodiId = $prodiId ?: $siakad->program_studi_id;
                $studentData = [
                    'id' => $siakad->id,
                    'nim' => $siakad->nim,
                    'nama' => $siakad->nama_lengkap,
                    'is_calon_mahasiswa' => false,
                    'prodi' => $siakad->programStudi?->nama ?? '-',
                    'tahun_angkatan' => $tahunAngkatan,
                ];
            }
        }

        if (!$tahunAngkatan) {
            $tahunAngkatan = (int)date('Y');
        }

        // Ambil seluruh setting tarif yang aktif untuk angkatan tersebut
        $tarifQuery = SettingTarif::with(['masterBiaya', 'programKhusus'])
            ->where('tahun_angkatan', $tahunAngkatan)
            ->where('is_active', true);
        if (isset($siakad) && $siakad) {
            if ($siakad->program_khusus_id) {
                $pkId = (int) $siakad->program_khusus_id;
                $tarifQuery->where(function ($q) use ($pkId) {
                    $q->where('program_khusus_id', $pkId)->orWhereNull('program_khusus_id');
                });
            } else {
                $tarifQuery->whereNull('program_khusus_id');
            }
        }
        $tarifs = $tarifQuery->get();

        // Saring berdasarkan semester penagihan bila diminta: tarif umum
        // (semester null) selalu ikut; tarif khusus hanya bila cocok.
        // Contoh: biaya lab semester 3 tidak ikut saat menagih semester 1.
        $hasSemesterFilter = $request->filled('semester');
        if ($hasSemesterFilter) {
            $semesterTagih = (int) $request->semester;
            $tarifs = $tarifs->filter(
                fn($t) => $t->semester === null || (int) $t->semester === $semesterTagih
            )->values();
        }

        // Kelompokkan tarif per master_biaya_id
        $grouped = $tarifs->groupBy('master_biaya_id');
        $applicableTarifs = [];

        // Ambil seluruh komponen biaya dinamis aktif dari katalog
        $dynamicMasterBiayas = MasterBiaya::where('is_active', true)
            ->where('skema_tarif', 'dinamis')
            ->get();

        // Ambil riwayat detail tagihan non-batal untuk mendeteksi komponen yang sudah terbayar
        $detailsByBiaya = collect();
        if (($isCalon && $calonId) || (! $isCalon && $mahasiswaId)) {
            $detailQuery = DetailTagihan::with('tagihan:id,mahasiswa_id,calon_mahasiswa_id,nomor_tagihan,semester,status,total_bayar')
                ->whereHas('tagihan', function ($q) use ($isCalon, $calonId, $mahasiswaId) {
                    $q->where('status', '!=', TagihanMahasiswa::STATUS_BATAL);
                    if ($isCalon) {
                        $q->where('calon_mahasiswa_id', $calonId);
                    } else {
                        $q->where('mahasiswa_id', $mahasiswaId);
                    }
                });
            $detailsByBiaya = $detailQuery->get()->groupBy('master_biaya_id');
        }

        $semesterTagih = $hasSemesterFilter ? (int) $request->semester : null;

        foreach ($dynamicMasterBiayas as $mb) {
            $items = $grouped->get($mb->id, collect());
            if ($items->isEmpty()) {
                continue;
            }

            if ($hasSemesterFilter) {
                // Mode filter semester: pilih 1 tarif terbaik (spesifik prodi > global).
                $prodiTarif = $prodiId ? $items->firstWhere('program_studi_id', $prodiId) : null;
                $globalTarif = $items->first(fn ($t) => $t->program_studi_id === null);
                $selectedList = collect([$prodiTarif ?: $globalTarif])->filter();
            } else {
                // Mode semua semester (admin): tampilkan setiap varian semester (spesifik prodi > global per semester).
                $selectedList = $items
                    ->groupBy(fn ($t) => $t->semester === null ? 'all' : (string) $t->semester)
                    ->map(function ($semItems) use ($prodiId) {
                        $prodiTarif = $prodiId ? $semItems->firstWhere('program_studi_id', $prodiId) : null;
                        $globalTarif = $semItems->first(fn ($t) => $t->program_studi_id === null);

                        return $prodiTarif ?: $globalTarif;
                    })
                    ->filter()
                    ->values();
            }

            $variantCount = $selectedList->count();
            $biayaDetails = $detailsByBiaya->get($mb->id, collect());

            foreach ($selectedList as $selectedTarif) {
                $matchedDetails = $biayaDetails->filter(function ($d) use ($selectedTarif, $variantCount, $hasSemesterFilter, $semesterTagih) {
                    $tagihanSmt = $d->tagihan?->semester;
                    if ($selectedTarif->semester !== null) {
                        return ($tagihanSmt !== null && (int) $tagihanSmt === (int) $selectedTarif->semester)
                            || ($tagihanSmt === null && $variantCount === 1);
                    }

                    if ($hasSemesterFilter) {
                        return $tagihanSmt === null || (int) $tagihanSmt === $semesterTagih;
                    }

                    return $variantCount === 1 || $tagihanSmt === null;
                });

                $lunasDetail = $matchedDetails->first(function ($d) {
                    if ($d->tagihan?->status === TagihanMahasiswa::STATUS_LUNAS) {
                        return true;
                    }
                    $net = (float) $d->nominal_bersih > 0
                        ? (float) $d->nominal_bersih
                        : max(0.0, (float) $d->nominal - (float) $d->potongan);

                    return $net > 0 && (float) $d->terbayar >= $net;
                });

                $nominalTerbayar = (float) $matchedDetails->sum(function ($d) {
                    if ($d->tagihan?->status === TagihanMahasiswa::STATUS_LUNAS && (float) $d->terbayar <= 0) {
                        $net = (float) $d->nominal_bersih > 0
                            ? (float) $d->nominal_bersih
                            : max(0.0, (float) $d->nominal - (float) $d->potongan);

                        return $net;
                    }

                    return (float) $d->terbayar;
                });

                $isSudahTerbayar = $lunasDetail !== null;
                $statusBayar = $isSudahTerbayar
                    ? TagihanMahasiswa::STATUS_LUNAS
                    : ($nominalTerbayar > 0 ? TagihanMahasiswa::STATUS_SEBAGIAN : TagihanMahasiswa::STATUS_BELUM_BAYAR);
                $nomorTagihanTerbayar = $lunasDetail?->tagihan?->nomor_tagihan
                    ?? $matchedDetails->first(fn ($d) => (float) $d->terbayar > 0)?->tagihan?->nomor_tagihan;

                $applicableTarifs[] = [
                    'setting_tarif_id' => $selectedTarif->id,
                    'master_biaya_id' => $mb->id,
                    'kode' => $mb->kode,
                    'nama' => $mb->nama,
                    'tipe' => $mb->tipe,
                    'nominal' => (float)$selectedTarif->nominal,
                    'is_recurring' => (bool)$mb->is_recurring,
                    'cakupan' => $selectedTarif->program_studi_id !== null ? 'spesifik_prodi' : 'global_kampus',
                    'semester' => $selectedTarif->semester,
                    'cakupan_semester' => $selectedTarif->semester !== null ? ('semester_' . $selectedTarif->semester) : 'semua_semester',
                    'keterangan' => $selectedTarif->keterangan,
                    'is_sudah_terbayar' => $isSudahTerbayar,
                    'status_bayar' => $statusBayar,
                    'nominal_terbayar' => $nominalTerbayar,
                    'nomor_tagihan_terbayar' => $nomorTagihanTerbayar,
                ];
            }
        }

        // Urutkan berdasarkan kode komponen lalu semester
        usort($applicableTarifs, function ($a, $b) {
            $cmp = strcmp($a['kode'], $b['kode']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ($a['semester'] ?? 0) <=> ($b['semester'] ?? 0);
        });

        return response()->json([
            'status' => 'success',
            'data' => [
                'mahasiswa' => $studentData,
                'tahun_angkatan' => $tahunAngkatan,
                'program_studi_id' => $prodiId,
                'komponen_tarif' => $applicableTarifs,
            ],
        ]);
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/tagihan
     * List tagihan pembayaran mahasiswa dengan pagination dan filter.
     */
    public function indexTagihan(Request $request)
    {
        $perPage = min(100, $request->integer('per_page', 15));
        $query = TagihanMahasiswa::with(['mahasiswa.programStudi', 'calonMahasiswa.programStudi', 'detailTagihan.masterBiaya', 'virtualAccount', 'pembayarans']);

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('jatuh_tempo_dari')) {
            $query->whereDate('jatuh_tempo', '>=', $request->jatuh_tempo_dari);
        }

        if ($request->filled('jatuh_tempo_sampai')) {
            $query->whereDate('jatuh_tempo', '<=', $request->jatuh_tempo_sampai);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_tagihan', 'like', "%{$search}%")
                  ->orWhereHas('mahasiswa', function ($mq) use ($search) {
                      $mq->where('nama_lengkap', 'like', "%{$search}%")
                         ->orWhere('nim', 'like', "%{$search}%");
                  })
                  ->orWhereHas('calonMahasiswa', function ($cq) use ($search) {
                      $cq->where('nama_lengkap', 'like', "%{$search}%")
                         ->orWhere('no_pendaftaran', 'like', "%{$search}%");
                  });
            });
        }

        $query->orderBy('id', 'desc');
        $paginated = $query->paginate($perPage);

        $items = collect($paginated->items())->map(function ($item) {
            $isCalon = (bool)$item->calon_mahasiswa_id;
            $mhs = $isCalon ? $item->calonMahasiswa : $item->mahasiswa;
            $va = $item->virtualAccount ?? $item->virtualAccounts->first();

            $totalBersih = max(0, (float)($item->total_tagihan + (float)($item->total_denda ?? 0) - (float)$item->total_potongan));
            $sisa = max(0, $totalBersih - (float)$item->total_bayar);
            $kelebihanBayar = max(0, (float)$item->total_bayar - $totalBersih);

            return [
                'id' => $item->id,
                'nomor_tagihan' => $item->nomor_tagihan,
                'mahasiswa_id' => $item->mahasiswa_id,
                'calon_mahasiswa_id' => $item->calon_mahasiswa_id,
                'is_calon_mahasiswa' => $isCalon,
                'semester' => $item->semester,
                'nim' => $isCalon ? ($mhs?->nim ?: ($mhs?->no_pendaftaran ?: '-')) : ($mhs?->nim ?? '-'),
                'nama_mahasiswa' => $mhs?->nama_lengkap ?? ($isCalon ? 'Calon Mhs #' . $item->calon_mahasiswa_id : 'Mahasiswa #' . $item->mahasiswa_id),
                'prodi' => $mhs?->programStudi?->nama ?? '-',
                'total_tagihan' => (float)$item->total_tagihan,
                'total_potongan' => (float)$item->total_potongan,
                'total_bayar' => (float)$item->total_bayar,
                'sisa' => $sisa,
                'kelebihan_bayar' => $kelebihanBayar,
                'status' => $item->status,
                'jatuh_tempo' => $item->jatuh_tempo ? $item->jatuh_tempo->format('Y-m-d') : null,
                'va_number' => $va?->va_number,
                'created_at' => $item->created_at ? $item->created_at->format('Y-m-d H:i') : null,
                'rincian_komponen' => $item->detailTagihan->map(function ($d) {
                    return [
                        'master_biaya_id' => $d->master_biaya_id,
                        'nama_biaya' => $d->masterBiaya?->nama ?? 'Komponen Biaya',
                        'nominal' => (float)$d->nominal,
                        'terbayar' => (float)$d->terbayar,
                        'sisa' => max(0, (float)$d->nominal_bersih - (float)$d->terbayar),
                    ];
                }),
            ];
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar tagihan mahasiswa berhasil dimuat',
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/tagihan
     * Membuat tagihan mahasiswa dengan komponen dinamis dari setting tarif.
     * Mendukung mode terbitkan invoice/VA atau bayar langsung di loket kasir.
     */
    public function storeTagihan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mahasiswa_id' => 'nullable|integer|required_without:calon_mahasiswa_id',
            'calon_mahasiswa_id' => 'nullable|integer|required_without:mahasiswa_id',
            'tipe_referensi' => 'nullable|string|max:30',
            'semester' => 'nullable|integer|min:1|max:14',
            'jatuh_tempo' => 'required|date',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.master_biaya_id' => 'required|integer|exists:sikeu_master_biaya,id',
            'items.*.nominal' => 'required|numeric|min:0',
            'items.*.keterangan' => 'nullable|string|max:255',
            'mode_pembayaran' => 'required|in:terbitkan_tagihan,bayar_loket_tunai,bayar_loket_transfer',
            'unit_kas_id' => 'nullable|integer|exists:sikeu_unit_kas,id',
            'jumlah_bayar' => 'nullable|numeric|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi tagihan mahasiswa gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $isCalon = $request->input('tipe_referensi') === 'calon_mahasiswa' || $request->filled('calon_mahasiswa_id') || $request->boolean('is_calon_mahasiswa');
            $mhsId = $request->input('mahasiswa_id');
            $calonId = $request->input('calon_mahasiswa_id');

            if ($isCalon && !$calonId) {
                $calonId = $mhsId;
                $mhsId = null;
            }

            // Identifikasi info mahasiswa
            $identifier = 'MHS';
            $namaMhs = 'Mahasiswa';
            if ($isCalon) {
                $calon = PendaftaranCalonMhs::find($calonId);
                $identifier = $calon?->nim ?: ($calon?->no_pendaftaran ?: (string)$calonId);
                $namaMhs = $calon?->nama_lengkap ?? ('Calon Mhs #' . $calonId);
            } else {
                $siakad = Mahasiswa::find($mhsId);
                $identifier = $siakad?->nim ?? (string)$mhsId;
                $namaMhs = $siakad?->nama_lengkap ?? ('Mahasiswa #' . $mhsId);
            }

            // Dapatkan tahun akademik aktif
            $activeTa = MasterTahunAkademik::where('is_active', true)->first();
            $taId = $activeTa?->id ?? 1;

            $semester = $request->filled('semester') ? (int) $request->semester : null;

            // Guard duplikasi: satu mahasiswa/calon hanya boleh ditagih satu kali
            // per semester pada tahun akademik yang sama (kecuali tagihan batal).
            if ($semester) {
                $dupQuery = TagihanMahasiswa::where('tahun_akademik_id', $taId)
                    ->where('semester', $semester)
                    ->where('status', '!=', 'batal');
                if ($isCalon) {
                    $dupQuery->where('calon_mahasiswa_id', $calonId);
                } else {
                    $dupQuery->where('mahasiswa_id', $mhsId);
                }
                $existing = $dupQuery->first();
                if ($existing) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Tagihan semester {$semester} untuk {$namaMhs} sudah pernah diterbitkan ({$existing->nomor_tagihan}, status: {$existing->status}). Hapus atau batalkan tagihan tersebut terlebih dahulu bila ingin menagih ulang.",
                        'errors' => [
                            'semester' => ["Mahasiswa ini sudah memiliki tagihan semester {$semester} pada tahun akademik berjalan."],
                        ],
                    ], 422);
                }
            }

            $totalNominal = collect($request->items)->sum('nominal');
            $modePembayaran = $request->mode_pembayaran;
            $isDirectCashier = in_array($modePembayaran, ['bayar_loket_tunai', 'bayar_loket_transfer']);

            $nomorTagihan = 'INV-MHS-' . date('Ymd') . '-' . strtoupper(Str::random(4));

            // 1. Buat TagihanMahasiswa
            $tagihan = TagihanMahasiswa::create([
                'mahasiswa_id' => $isCalon ? null : $mhsId,
                'calon_mahasiswa_id' => $isCalon ? $calonId : null,
                'tipe_referensi' => $isCalon ? 'calon_mahasiswa' : 'mahasiswa',
                'tahun_akademik_id' => $taId,
                'semester' => $semester,
                'nomor_tagihan' => $nomorTagihan,
                'total_tagihan' => $totalNominal,
                'total_potongan' => 0,
                'total_denda' => 0,
                'total_bayar' => $isDirectCashier ? $totalNominal : 0,
                'status' => $isDirectCashier ? 'lunas' : 'belum_bayar',
                'requires_approval' => false,
                'source_system' => 'sikeu_pembayaran_mahasiswa',
                'jatuh_tempo' => $request->jatuh_tempo,
                'catatan_approval' => $request->catatan ?: ('Tagihan Semester ' . ($request->semester ?? 1)),
            ]);

            // 2. Buat DetailTagihan per item
            foreach ($request->items as $item) {
                DetailTagihan::create([
                    'tagihan_id' => $tagihan->id,
                    'master_biaya_id' => $item['master_biaya_id'],
                    'nominal' => $item['nominal'],
                    'potongan' => 0,
                    'nominal_bersih' => $item['nominal'],
                    'keterangan' => $item['keterangan'] ?? null,
                ]);
            }

            // Tagihan yang langsung lunas di loket: seluruh komponen dianggap terbayar penuh
            if ($isDirectCashier) {
                DetailTagihan::alokasikan($tagihan, $totalNominal);
            }

            // Jurnal akrual penerbitan: Dr Piutang / Cr Pendapatan
            JurnalSikeuService::jurnalPenerbitanTagihan($tagihan);

            // 3. Jika mode bayar loket kasir, langsung catat pembayaran tunai/transfer fisik di loket
            // Catatan: Jika mode terbitkan tagihan online, nomor VA/QRIS akan digenerate secara otomatis via Xendit
            // saat mahasiswa memilih saluran pembayaran (BCA, Mandiri, BNI, BRI, QRIS, dll) di portal mahasiswa.
            $pembayaran = null;
            $unitKasLoket = null;
            $oldUnitKasValues = null;
            $newUnitKasChanges = null;
            if ($isDirectCashier) {
                $channel = $modePembayaran === 'bayar_loket_tunai'
                    ? Pembayaran::CHANNEL_LOKET_TUNAI
                    : Pembayaran::CHANNEL_LOKET_TRANSFER;
                if ($request->filled('unit_kas_id')) {
                    $unitKasLoket = \App\Models\Sikeu\UnitKas::whereKey($request->unit_kas_id)->lockForUpdate()->first();
                }
                if (!$unitKasLoket) {
                    $resolvedUnitKas = JurnalSikeuService::resolveUnitKasUntukChannel($channel, null);
                    $unitKasLoket = $resolvedUnitKas
                        ? \App\Models\Sikeu\UnitKas::whereKey($resolvedUnitKas->id)->lockForUpdate()->first()
                        : null;
                }
                if ($unitKasLoket && \App\Services\Sikeu\TutupKasService::isTerkunci((int) $unitKasLoket->id, now()->toDateString())) {
                    DB::rollBack();
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Unit kas ini sudah tutup buku pada tanggal tersebut. Transaksi tidak diizinkan.',
                    ], 400);
                }
                $kodeBayar = 'KASIR-' . date('YmdHis') . '-' . rand(100, 999);

                $pembayaran = Pembayaran::create([
                    'tagihan_id' => $tagihan->id,
                    'virtual_account_id' => null,
                    'unit_kas_id' => $unitKasLoket?->id,
                    'kode_transaksi' => $kodeBayar,
                    'jumlah_bayar' => $totalNominal,
                    'waktu_bayar' => now(),
                    'channel_bayar' => $channel,
                    'bank_pengirim' => $modePembayaran === 'bayar_loket_tunai' ? 'KAS KAMPUS' : 'TRANSFER BANK',
                    'catatan' => 'Pembayaran lunas via Loket Kasir Kampus',
                    'status' => Pembayaran::STATUS_SUCCESS,
                    'diverifikasi_oleh' => auth()->id(),
                ]);

                if ($unitKasLoket) {
                    $oldUnitKasValues = $unitKasLoket->getOriginal();
                    $unitKasLoket->saldo_saat_ini = (float) $unitKasLoket->saldo_saat_ini + (float) $totalNominal;
                    $unitKasLoket->save();
                    $newUnitKasChanges = $unitKasLoket->getChanges();
                }

                // Jurnal pelunasan: Dr Kas/Bank / Cr Piutang
                JurnalSikeuService::jurnalPembayaranKasir($pembayaran, $channel, $tagihan, $unitKasLoket);
            }

            DB::commit();

            if ($unitKasLoket && $newUnitKasChanges) {
                try {
                    AuditLogService::record(
                        module: 'SIKEU',
                        action: 'update',
                        tableName: $unitKasLoket->getTable(),
                        recordId: (int) $unitKasLoket->id,
                        oldValues: $oldUnitKasValues,
                        newValues: $newUnitKasChanges,
                        request: $request,
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit mutasi saldo UnitKas: ' . $e->getMessage());
                }
            }

            AuditLogService::record(
                module: 'SIKEU',
                action: 'create',
                tableName: 'sikeu_tagihan_mahasiswa',
                recordId: $tagihan->id,
                newValues: [
                    'nomor_tagihan' => $tagihan->nomor_tagihan,
                    'semester' => $semester,
                    'total_tagihan' => $totalNominal,
                    'mode_pembayaran' => $modePembayaran,
                ],
                request: $request,
            );

            return response()->json([
                'status' => 'success',
                'message' => $isDirectCashier
                    ? 'Tagihan dan transaksi pembayaran kasir loket berhasil diproses.'
                    : 'Tagihan mahasiswa berhasil diterbitkan. Pembayaran dan nomor VA akan digenerate otomatis via Xendit saat mahasiswa memilih saluran pembayaran di portal.',
                'data' => [
                    'tagihan' => $tagihan->load(['detailTagihan.masterBiaya', 'virtualAccount']),
                    'nomor_tagihan' => $tagihan->nomor_tagihan,
                    'va_number' => null,
                    'total_tagihan' => $totalNominal,
                    'status' => $tagihan->status,
                    'nama_mahasiswa' => $namaMhs,
                    'pembayaran' => $pembayaran,
                ],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses tagihan mahasiswa: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * DELETE /api/v1/sikeu/pembayaran-mahasiswa/tagihan/{id}
     * Menghapus 1 tagihan mahasiswa secara aman.
     */
    public function destroyTagihan($id)
    {
        $this->authorize('sikeu.approval.approve');
        $tagihan = TagihanMahasiswa::with(['pembayarans', 'potonganTagihan'])->findOrFail($id);

        // Guard periode tutup: hapus tagihan dilarang saat periode berjalan ditutup.
        $today = now()->toDateString();
        $periodeTutup = \App\Models\Sikeu\PeriodeAkuntansi::where('status', 'ditutup')
            ->where('tanggal_mulai', '<=', $today)
            ->where('tanggal_selesai', '>=', $today)
            ->first();
        if ($periodeTutup) {
            return response()->json([
                'status' => 'error',
                'message' => "Periode akuntansi \"{$periodeTutup->nama_periode}\" sudah ditutup. Tagihan tidak dapat dihapus.",
            ], 403);
        }

        if ((float)$tagihan->total_bayar > 0 || $tagihan->status === 'lunas' || $tagihan->pembayarans->where('status', 'success')->isNotEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tagihan tidak dapat dihapus karena sudah terdapat transaksi pembayaran yang tercatat. Lakukan pembatalan/koreksi pembayaran kasir terlebih dahulu.',
            ], 422);
        }

        if ($tagihan->potonganTagihan->isNotEmpty() || (float)$tagihan->total_potongan > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tagihan memiliki alokasi potongan mahasiswa. Batalkan potongan terkait pada menu Potongan Mahasiswa terlebih dahulu.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $tagihan->virtualAccounts()->delete();
            $tagihan->detailTagihan()->delete();
            $tagihan->dispensasis()->delete();
            $tagihan->dendaTagihan()->delete();
            // Pembalik jurnal penerbitan (Dr Pendapatan / Cr Piutang)
            JurnalSikeuService::jurnalPembatalanTagihan($tagihan);
            $tagihan->delete();

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_tagihan_mahasiswa',
                recordId: $id,
                oldValues: ['nomor_tagihan' => $tagihan->nomor_tagihan, 'status' => $tagihan->status],
            );

            return response()->json([
                'status' => 'success',
                'message' => "Tagihan {$tagihan->nomor_tagihan} berhasil dihapus.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus tagihan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/tagihan/batch-delete
     * Menghapus banyak tagihan mahasiswa sekaligus (batch delete).
     */
    public function batchDestroyTagihan(Request $request)
    {
        $this->authorize('sikeu.approval.approve');
        $validator = Validator::make($request->all(), [
            'tagihan_ids' => 'required|array|min:1',
            'tagihan_ids.*' => 'integer|exists:sikeu_tagihan_mahasiswa,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi penghapusan tagihan gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $tagihans = TagihanMahasiswa::with(['pembayarans', 'potonganTagihan'])
            ->whereIn('id', $request->tagihan_ids)
            ->get();

        $todayBatch = now()->toDateString();
        $periodeTutupBatch = \App\Models\Sikeu\PeriodeAkuntansi::where('status', 'ditutup')
            ->where('tanggal_mulai', '<=', $todayBatch)
            ->where('tanggal_selesai', '>=', $todayBatch)
            ->first();
        if ($periodeTutupBatch) {
            return response()->json([
                'status' => 'error',
                'message' => "Periode akuntansi \"{$periodeTutupBatch->nama_periode}\" sudah ditutup. Tagihan tidak dapat dihapus massal.",
            ], 403);
        }

        $paidBills = $tagihans->filter(function ($b) {
            return (float)$b->total_bayar > 0 || $b->status === 'lunas' || $b->pembayarans->where('status', 'success')->isNotEmpty();
        });

        if ($paidBills->isNotEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$paidBills->count()} tagihan yang sudah memiliki riwayat pembayaran sehingga tidak dapat dihapus.",
            ], 422);
        }

        $discountedBills = $tagihans->filter(function ($b) {
            return $b->potonganTagihan->isNotEmpty() || (float)$b->total_potongan > 0;
        });

        if ($discountedBills->isNotEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$discountedBills->count()} tagihan yang terikat alokasi potongan mahasiswa. Batalkan potongan terkait terlebih dahulu.",
            ], 422);
        }

        try {
            DB::beginTransaction();

            $deletedCount = 0;
            foreach ($tagihans as $tagihan) {
                $tagihan->virtualAccounts()->delete();
                $tagihan->detailTagihan()->delete();
                $tagihan->dispensasis()->delete();
                $tagihan->dendaTagihan()->delete();
                JurnalSikeuService::jurnalPembatalanTagihan($tagihan);
                $tagihan->delete();
                $deletedCount++;
            }

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_tagihan_mahasiswa',
                newValues: ['tagihan_ids' => $request->tagihan_ids, 'deleted_count' => $deletedCount],
                request: $request,
            );

            return response()->json([
                'status' => 'success',
                'message' => "Berhasil menghapus {$deletedCount} tagihan mahasiswa.",
                'data' => [
                    'deleted_count' => $deletedCount,
                ],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus tagihan secara massal: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/katalog-biaya
     * Mengambil katalog komponen biaya aktif untuk opsi dropdown.
     * Hanya mengambil komponen biaya dengan skema tarif dinamis yang dikonfigurasikan di /sikeu/master.
     */
    public function katalogBiaya()
    {
        $biaya = MasterBiaya::where('is_active', true)
            ->where('skema_tarif', 'dinamis')
            ->orderBy('kode', 'asc')
            ->get(['id', 'kode', 'nama', 'tipe', 'skema_tarif', 'nominal_standar', 'is_recurring']);

        return response()->json([
            'status' => 'success',
            'data' => $biaya,
        ]);
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/mass-tagihan/preview
     * Simulasi dan pratinjau penerbitan tagihan massal per angkatan & program studi.
     */
    public function previewMassTagihan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tahun_angkatan' => 'required|integer|min:2000|max:2050',
            'program_studi_id' => 'nullable|integer|exists:siakad_program_studi,id',
            'semester' => 'nullable|integer|min:1|max:14',
            'master_biaya_ids' => 'nullable|array',
            'master_biaya_ids.*' => 'integer|exists:sikeu_master_biaya,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi pratinjau tagihan massal gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $tahunAngkatan = (int)$request->tahun_angkatan;
        $prodiId = $request->filled('program_studi_id') ? (int)$request->program_studi_id : null;
        $semesterPreview = $request->filled('semester') ? (int)$request->semester : null;

        $studentsQuery = Mahasiswa::with('programStudi')
            ->where('angkatan', $tahunAngkatan);

        if ($prodiId) {
            $studentsQuery->where('program_studi_id', $prodiId);
        }

        $students = $studentsQuery->get();

        // Komponen biaya yang akan ditagihkan (hanya skema dinamis)
        $biayaQuery = MasterBiaya::where('is_active', true)->where('skema_tarif', 'dinamis');
        if ($request->filled('master_biaya_ids') && is_array($request->master_biaya_ids)) {
            $biayaQuery->whereIn('id', $request->master_biaya_ids);
        }
        $komponenBiaya = $biayaQuery->get(['id', 'kode', 'nama', 'tipe', 'nominal_standar']);

        // Ambil pengaturan tarif untuk angkatan ini (saring semester bila diminta:
        // tarif umum selalu ikut, tarif khusus hanya bila cocok)
        $tarifQuery = SettingTarif::where('is_active', true)
            ->where('tahun_angkatan', $tahunAngkatan)
            ->whereIn('master_biaya_id', $komponenBiaya->pluck('id'));
        if ($semesterPreview !== null) {
            $tarifQuery->where(function ($q) use ($semesterPreview) {
                $q->whereNull('semester')->orWhere('semester', $semesterPreview);
            });
        }
        $tarifs = $tarifQuery->get();

        // Tagihan semester ini yang sudah terbit (tahun akademik aktif, belum batal)
        // agar tidak ditagih ulang dan terlihat siapa yang sudah ditagih.
        $activeTaId = MasterTahunAkademik::where('is_active', true)->first()?->id ?? 1;
        $billedMap = [];
        if ($semesterPreview !== null) {
            $billedMap = TagihanMahasiswa::where('tahun_akademik_id', $activeTaId)
                ->where('semester', $semesterPreview)
                ->where('status', '!=', 'batal')
                ->whereNotNull('mahasiswa_id')
                ->pluck('nomor_tagihan', 'mahasiswa_id')
                ->toArray();
        }

        $totalEstimasiNominal = 0;
        $sampleMahasiswa = [];
        $daftarMahasiswa = [];
        $sudahDitagihCount = 0;
        $komponenNominal = [];

        foreach ($students as $index => $mhs) {
            $mhsNominal = 0;
            $rincian = [];

            foreach ($komponenBiaya as $kb) {
                // Hierarki tarif: spesifik prodi -> global prodi null (tanpa fallback statis nominal standar)
                $tarif = $tarifs->first(fn($t) => $t->master_biaya_id == $kb->id && $t->program_studi_id == $mhs->program_studi_id)
                      ?? $tarifs->first(fn($t) => $t->master_biaya_id == $kb->id && $t->program_studi_id === null);

                $nom = $tarif ? (float)$tarif->nominal : 0;
                if ($nom > 0) {
                    $mhsNominal += $nom;
                    $rincian[] = [
                        'master_biaya_id' => $kb->id,
                        'nama' => $kb->nama,
                        'nominal' => $nom,
                        'semester' => $tarif->semester,
                    ];
                    if (!isset($komponenNominal[$kb->id])) {
                        $komponenNominal[$kb->id] = [
                            'master_biaya_id' => $kb->id,
                            'kode' => $kb->kode,
                            'nama' => $kb->nama,
                            'nominal_min' => $nom,
                            'nominal_max' => $nom,
                        ];
                    } else {
                        $komponenNominal[$kb->id]['nominal_min'] = min($komponenNominal[$kb->id]['nominal_min'], $nom);
                        $komponenNominal[$kb->id]['nominal_max'] = max($komponenNominal[$kb->id]['nominal_max'], $nom);
                    }
                }
            }

            $sudahDitagih = isset($billedMap[$mhs->id]);
            if ($sudahDitagih) {
                $sudahDitagihCount++;
            } else {
                $totalEstimasiNominal += $mhsNominal;
            }

            $row = [
                'id' => $mhs->id,
                'nim' => $mhs->nim ?: '-',
                'nama_lengkap' => $mhs->nama_lengkap,
                'prodi' => $mhs->programStudi?->nama ?? '-',
                'total_nominal' => $mhsNominal,
                'rincian' => $rincian,
                'sudah_ditagih' => $sudahDitagih,
                'nomor_tagihan' => $sudahDitagih ? $billedMap[$mhs->id] : null,
            ];
            $daftarMahasiswa[] = $row;

            if ($index < 10) {
                $sampleMahasiswa[] = $row;
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pratinjau tagihan massal berhasil dikalkulasi.',
            'data' => [
                'tahun_angkatan' => $tahunAngkatan,
                'program_studi_id' => $prodiId,
                'semester' => $semesterPreview,
                'total_mahasiswa' => $students->count(),
                'sudah_ditagih_count' => $sudahDitagihCount,
                'akan_diterbitkan_count' => $students->count() - $sudahDitagihCount,
                'total_estimasi_nominal' => $totalEstimasiNominal,
                'komponen_biaya' => $komponenBiaya,
                'komponen_terpakai' => array_values($komponenNominal),
                'sample_mahasiswa' => $sampleMahasiswa,
                'mahasiswa' => $daftarMahasiswa,
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/mass-tagihan
     * Menerbitkan tagihan massal untuk seluruh mahasiswa dalam satu angkatan dan/atau prodi.
     */
    public function storeMassTagihan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tahun_angkatan' => 'required|integer|min:2000|max:2050',
            'program_studi_id' => 'nullable|integer|exists:siakad_program_studi,id',
            'semester' => 'required|integer|min:1|max:14',
            'jatuh_tempo' => 'required|date',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.master_biaya_id' => 'required|integer|exists:sikeu_master_biaya,id',
            'items.*.nominal' => 'nullable|numeric|min:0',
            'items.*.keterangan' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi tagihan massal gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $tahunAngkatan = (int)$request->tahun_angkatan;
        $prodiId = $request->filled('program_studi_id') ? (int)$request->program_studi_id : null;

        $studentsQuery = Mahasiswa::where('angkatan', $tahunAngkatan);
        if ($prodiId) {
            $studentsQuery->where('program_studi_id', $prodiId);
        }

        $students = $studentsQuery->get();

        if ($students->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => "Tidak ditemukan mahasiswa aktif pada angkatan {$tahunAngkatan}" . ($prodiId ? " untuk program studi yang dipilih." : "."),
            ], 422);
        }

        $activeTa = MasterTahunAkademik::where('is_active', true)->first();
        $taId = $activeTa?->id ?? 1;

        $biayaIds = collect($request->items)->pluck('master_biaya_id')->unique()->toArray();
        // Samakan dengan pratinjau: hanya tarif yang berlaku untuk semester yang ditagih
        // (umum selalu ikut, khusus hanya bila cocok) agar komponen semester lain tidak ikut tertagih.
        $requestSemester = (int) $request->semester;
        $tarifs = SettingTarif::where('is_active', true)
            ->where('tahun_angkatan', $tahunAngkatan)
            ->whereIn('master_biaya_id', $biayaIds)
            ->where(function ($q) use ($requestSemester) {
                $q->whereNull('semester')->orWhere('semester', $requestSemester);
            })
            ->get();

        $masterBiayas = MasterBiaya::whereIn('id', $biayaIds)->get()->keyBy('id');

        try {
            DB::beginTransaction();

            $createdCount = 0;
            $skippedCount = 0;
            $totalNominalGenerated = 0;

            // Guard duplikasi: lewati mahasiswa yang sudah punya tagihan
            // semester ini pada tahun akademik aktif (kecuali tagihan batal).
            $alreadyBilledIds = TagihanMahasiswa::where('tahun_akademik_id', $taId)
                ->where('semester', $requestSemester)
                ->where('status', '!=', 'batal')
                ->whereNotNull('mahasiswa_id')
                ->pluck('mahasiswa_id')
                ->all();
            $alreadyBilledIds = array_map('intval', $alreadyBilledIds);

            foreach ($students as $student) {
                $studentItems = [];
                $studentTotal = 0;

                foreach ($request->items as $reqItem) {
                    $mbId = (int)$reqItem['master_biaya_id'];
                    $hasCustom = isset($reqItem['nominal']) && is_numeric($reqItem['nominal']) && (float)$reqItem['nominal'] > 0;

                    if ($hasCustom) {
                        $nominal = (float)$reqItem['nominal'];
                    } else {
                        // Ambil dari tarif: spesifik prodi -> global (tanpa fallback statis nominal standar)
                        $tarif = $tarifs->first(fn($t) => $t->master_biaya_id == $mbId && $t->program_studi_id == $student->program_studi_id)
                              ?? $tarifs->first(fn($t) => $t->master_biaya_id == $mbId && $t->program_studi_id === null);

                        $nominal = $tarif ? (float)$tarif->nominal : 0;
                    }

                    if ($nominal > 0) {
                        $studentItems[] = [
                            'master_biaya_id' => $mbId,
                            'nominal' => $nominal,
                            'keterangan' => $reqItem['keterangan'] ?? null,
                        ];
                        $studentTotal += $nominal;
                    }
                }

                if ($studentTotal <= 0 || empty($studentItems)) {
                    continue;
                }

                if (in_array((int) $student->id, $alreadyBilledIds, true)) {
                    $skippedCount++;
                    continue;
                }

                $nomorTagihan = 'INV-MHS-' . date('Ymd') . '-' . strtoupper(Str::random(5));
                $tagihan = TagihanMahasiswa::create([
                    'mahasiswa_id' => $student->id,
                    'calon_mahasiswa_id' => null,
                    'tipe_referensi' => 'mahasiswa',
                    'tahun_akademik_id' => $taId,
                    'semester' => $requestSemester,
                    'nomor_tagihan' => $nomorTagihan,
                    'total_tagihan' => $studentTotal,
                    'total_potongan' => 0,
                    'total_denda' => 0,
                    'total_bayar' => 0,
                    'status' => 'belum_bayar',
                    'requires_approval' => false,
                    'source_system' => 'sikeu_pembayaran_mahasiswa_massal',
                    'jatuh_tempo' => $request->jatuh_tempo,
                    'catatan_approval' => $request->catatan ?: ('Tagihan Massal Angkatan ' . $tahunAngkatan . ' - Semester ' . $request->semester),
                ]);

                foreach ($studentItems as $si) {
                    DetailTagihan::create([
                        'tagihan_id' => $tagihan->id,
                        'master_biaya_id' => $si['master_biaya_id'],
                        'nominal' => $si['nominal'],
                        'potongan' => 0,
                        'nominal_bersih' => $si['nominal'],
                        'keterangan' => $si['keterangan'],
                    ]);
                }

                // Catatan: Nomor VA/QRIS tidak digenerate statis di sini.
                // Mahasiswa akan memilih saluran pembayaran (BCA, Mandiri, BNI, BRI, QRIS, dll) via Xendit di portal mahasiswa.
                JurnalSikeuService::jurnalPenerbitanTagihan($tagihan);
                $createdCount++;
                $totalNominalGenerated += $studentTotal;
            }

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'create',
                tableName: 'sikeu_tagihan_mahasiswa',
                newValues: [
                    'sumber' => 'massal',
                    'tahun_angkatan' => $tahunAngkatan,
                    'semester' => $requestSemester,
                    'created_count' => $createdCount,
                    'skipped_count' => $skippedCount,
                ],
                request: $request,
            );

            return response()->json([
                'status' => 'success',
                'message' => "Berhasil menerbitkan {$createdCount} tagihan massal untuk angkatan {$tahunAngkatan}." . ($skippedCount > 0 ? " {$skippedCount} mahasiswa dilewati karena sudah memiliki tagihan semester {$requestSemester}." : ''),
                'data' => [
                    'created_count' => $createdCount,
                    'skipped_count' => $skippedCount,
                    'total_nominal' => $totalNominalGenerated,
                    'tahun_angkatan' => $tahunAngkatan,
                    'program_studi_id' => $prodiId,
                ],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses tagihan massal: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/prodi-list
     * Mengambil daftar program studi aktif.
     */
    public function prodiList()
    {
        $prodi = MasterProgramStudi::where('is_active', true)
            ->orderBy('nama', 'asc')
            ->get(['id', 'kode_prodi', 'nama', 'jenjang']);

        return response()->json([
            'status' => 'success',
            'data' => $prodi,
        ]);
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/summary
     * Mengambil ringkasan statistik tarif untuk dashboard / card info.
     */
    public function summary()
    {
        $totalTarif = SettingTarif::count();
        $totalAktif = SettingTarif::where('is_active', true)->count();
        $totalKomponenDikonfigurasi = SettingTarif::distinct('master_biaya_id')->count('master_biaya_id');
        $totalKatalog = MasterBiaya::where('is_active', true)->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_tarif' => $totalTarif,
                'total_aktif' => $totalAktif,
                'total_komponen_dikonfigurasi' => $totalKomponenDikonfigurasi,
                'total_katalog_biaya' => $totalKatalog,
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/alihkan-pembayaran
     * Mengalihkan pembayaran / kelebihan bayar dari satu tagihan ke tagihan lain milik mahasiswa yang sama.
     */
    public function alihkanPembayaran(Request $request)
    {
        $this->authorize('sikeu.approval.approve');
        $validator = Validator::make($request->all(), [
            'source_tagihan_id' => 'required|integer|exists:sikeu_tagihan_mahasiswa,id',
            'target_tagihan_id' => 'required|integer|exists:sikeu_tagihan_mahasiswa,id|different:source_tagihan_id',
            'nominal' => 'required|numeric|min:1',
            'alasan' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi pengalihan pembayaran gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $source = TagihanMahasiswa::findOrFail($request->source_tagihan_id);
            $target = TagihanMahasiswa::findOrFail($request->target_tagihan_id);

            // Guard periode tutup buku: alihkan dana dilarang saat periode ditutup.
            $today = now()->toDateString();
            $periodeTutup = \App\Models\Sikeu\PeriodeAkuntansi::where('status', 'ditutup')
                ->where('tanggal_mulai', '<=', $today)
                ->where('tanggal_selesai', '>=', $today)
                ->first();
            if ($periodeTutup) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Periode akuntansi \"{$periodeTutup->nama_periode}\" sudah ditutup. Pengalihan pembayaran tidak dapat diproses.",
                ], 403);
            }

            if (in_array($source->status, ['batal'], true) || in_array($target->status, ['batal'], true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tagihan berstatus batal tidak dapat dialihkan.',
                ], 422);
            }

            // Pastikan kedua tagihan milik mahasiswa/calon mahasiswa yang sama
            $sameStudent = ($source->mahasiswa_id && $source->mahasiswa_id === $target->mahasiswa_id)
                || ($source->calon_mahasiswa_id && $source->calon_mahasiswa_id === $target->calon_mahasiswa_id);

            if (!$sameStudent) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Pengalihan pembayaran hanya dapat dilakukan antar tagihan milik mahasiswa yang sama.',
                ], 422);
            }

            // Validasi dana yang tersedia di tagihan sumber
            $availableSourceBayar = (float)$source->total_bayar;
            if ($availableSourceBayar <= 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Tagihan asal #{$source->nomor_tagihan} belum memiliki riwayat pembayaran yang dapat dialihkan.",
                ], 422);
            }

            $nominal = (float)$request->nominal;
            if ($nominal > $availableSourceBayar) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nominal pengalihan (Rp " . number_format($nominal, 0, ',', '.') . ") melebihi total dana terbayar pada tagihan asal (Rp " . number_format($availableSourceBayar, 0, ',', '.') . ").",
                ], 422);
            }

            // Validasi sisa tunggakan di tagihan target
            $targetBersih = max(0, (float)$target->total_tagihan + (float)($target->total_denda ?? 0) - (float)$target->total_potongan);
            $targetSisa = max(0, $targetBersih - (float)$target->total_bayar);

            if ($targetSisa <= 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Tagihan tujuan #{$target->nomor_tagihan} sudah lunas, tidak memerlukan pengalihan pembayaran.",
                ], 422);
            }

            if ($nominal > ($targetSisa + 100)) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nominal pengalihan (Rp " . number_format($nominal, 0, ',', '.') . ") melebihi sisa tunggakan tagihan tujuan (Rp " . number_format($targetSisa, 0, ',', '.') . ").",
                ], 422);
            }

            // 1. Kurangi total_bayar pada tagihan sumber
            $newSourceBayar = max(0, (float)$source->total_bayar - $nominal);
            $sourceBersih = max(0, (float)$source->total_tagihan + (float)($source->total_denda ?? 0) - (float)$source->total_potongan);
            $newSourceStatus = 'belum_bayar';
            if ($newSourceBayar >= $sourceBersih && $sourceBersih > 0) {
                $newSourceStatus = 'lunas';
            } elseif ($newSourceBayar > 0) {
                $newSourceStatus = 'sebagian';
            } elseif ($sourceBersih <= 0) {
                $newSourceStatus = 'lunas';
            }

            $source->update([
                'total_bayar' => $newSourceBayar,
                'status' => $newSourceStatus,
            ]);
            DetailTagihan::kurangi($source, $nominal);

            // 2. Tambah total_bayar pada tagihan tujuan dan catat record Pembayaran
            $newTargetBayar = (float)$target->total_bayar + $nominal;
            $newTargetStatus = ($newTargetBayar >= $targetBersih) ? 'lunas' : 'sebagian';

            $oldValuesTarget = $target->getOriginal();
            $target->update([
                'total_bayar' => $newTargetBayar,
                'status' => $newTargetStatus,
            ]);
            $newValuesTarget = $target->getChanges();
            DetailTagihan::alokasikan($target, $nominal);

            $kodeTrx = 'ALIKH-' . date('YmdHis') . '-' . rand(100, 999);
            $pembayaran = Pembayaran::create([
                'tagihan_id' => $target->id,
                'virtual_account_id' => null,
                'kode_transaksi' => $kodeTrx,
                'jumlah_bayar' => $nominal,
                'waktu_bayar' => now(),
                'channel_bayar' => 'PENGALIHAN_DANA',
                'bank_pengirim' => 'INTERNAL_KAMPUS',
                'catatan' => 'Dialihkan dari Tagihan #' . $source->nomor_tagihan . ' (' . $request->alasan . ')',
                'status' => 'success',
                'diverifikasi_oleh' => auth()->id(),
            ]);

            DB::commit();

            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'update',
                    tableName: 'sikeu_tagihan_mahasiswa',
                    recordId: $target->id,
                    oldValues: $oldValuesTarget,
                    newValues: array_merge($newValuesTarget, [
                        'source_tagihan_id' => $source->id,
                        'nominal_dialihkan' => $nominal,
                        'alasan' => $request->alasan,
                        'kode_transaksi' => $pembayaran->kode_transaksi,
                    ]),
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log alihkan pembayaran: ' . $e->getMessage());
            }

            return response()->json([
                'status' => 'success',
                'message' => "Berhasil mengalihkan dana sebesar Rp " . number_format($nominal, 0, ',', '.') . " dari tagihan #{$source->nomor_tagihan} ke tagihan #{$target->nomor_tagihan}.",
                'data' => [
                    'source_tagihan' => $source->fresh(),
                    'target_tagihan' => $target->fresh(),
                    'pembayaran' => $pembayaran,
                ],
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengalihkan pembayaran: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/tagihan/{id}/alih-periode
     * Memindahkan seluruh nominal terbayar dari tagihan periode lama ke tagihan periode baru
     * milik mahasiswa yang sama, sekaligus membatalkan tagihan asal (dan jurnal penerbitannya)
     * agar tidak menimbulkan piutang dobel.
     */
    public function alihPeriodeTagihan(AlihPeriodeTagihanRequest $request, int $id, AlihPeriodeTagihanService $service)
    {
        try {
            $result = $service->transfer(
                $id,
                (int) $request->validated('target_tagihan_id'),
                (string) $request->validated('alasan'),
                $request->user(),
            );
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 404);
        } catch (\DomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Alih periode tagihan gagal', ['exception' => $e]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses alih periode tagihan.',
            ], 500);
        }

        foreach ($result['audit_entries'] as $entry) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: $entry['action'],
                    tableName: $entry['table'],
                    recordId: (int) $entry['record_id'],
                    oldValues: $entry['old_values'],
                    newValues: $entry['new_values'],
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log alih periode tagihan: '.$e->getMessage());
            }
        }

        $source = $result['source_tagihan'];
        $target = $result['target_tagihan'];

        return response()->json([
            'status' => 'success',
            'message' => 'Berhasil mengalihkan seluruh pembayaran (Rp '
                .number_format($result['nominal_dialihkan'], 0, ',', '.')
                .') dari tagihan #'.$source->nomor_tagihan
                .' ke tagihan #'.$target->nomor_tagihan
                .'. Tagihan asal telah dibatalkan.',
            'data' => [
                'source_tagihan' => $source,
                'target_tagihan' => $target,
                'pembayaran' => $result['pembayaran'],
                'nominal_dialihkan' => $result['nominal_dialihkan'],
                'sisa_target' => $result['sisa_target'],
                'jurnal_pembatalan_id' => $result['jurnal_pembatalan_id'],
            ],
        ]);
    }
}
