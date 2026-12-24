<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MahasiswaStatus;
use App\Models\Siakad\KonversiTransfer;
use App\Models\Siakad\KonversiTransferDetail;
use App\Http\Requests\Siakad\UpdateKonversiTransferRequest;
use App\Models\User;
use App\Models\Role;
use App\Services\Siakad\KonversiTransferService;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use App\Services\Siakad\NimService;

class MahasiswaController extends Controller
{
    private const BATAS_GENERATE_NIM = 1000;

    public function index(Request $request)
    {
        $perPage = min(100, $request->integer('per_page', 15));
        $query = Mahasiswa::with(['programStudi', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui', 'spmbKonversi.pendaftaranCalonMhs']);

        $this->terapkanFilterDaftar($query, $request);

        $allowedSortColumns = ['created_at', 'nim', 'nama_lengkap', 'angkatan', 'kelas'];
        $sortBy = in_array($request->sort_by, $allowedSortColumns) ? $request->sort_by : 'created_at';
        $sortOrder = $request->sort_order === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data mahasiswa berhasil dimuat',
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
                'search' => $request->search,
                'program_studi_id' => $request->program_studi_id,
                'angkatan' => $request->angkatan,
                'status' => $request->status,
                'kelas_id' => $request->kelas_id,
                'kelas' => $request->filled('kelas') ? strtoupper(trim((string) $request->kelas)) : $request->kelas,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $query = Mahasiswa::with(['programStudi', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui', 'krs.krsDetails.kelas.mataKuliah', 'krs.krsDetails.mataKuliah', 'khs']);
        $this->terapkanCakupanAkses($query, $request);
        $mhs = $query->findOrFail($id);
        $user = $request->user();
        abort_unless(
            $user && ($user->can('siakad.mahasiswa.manage') || $user->can('siakad.mahasiswa.read') || (int) $mhs->user_id === (int) $user->id),
            403,
            'Tidak berwenang melihat data mahasiswa.'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Detail mahasiswa berhasil dimuat',
            'data' => $mhs
        ]);
    }

    private function terapkanFilterDaftar(\Illuminate\Database\Eloquent\Builder $query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Pencarian global: nama/NIM/NIK/kelas (cth "25A" langsung ketemu).
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nim', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%")
                  ->orWhere('kelas', 'like', "%{$search}%");
            });
        }

        if ($request->filled('program_studi_id')) {
            $query->where('program_studi_id', $request->program_studi_id);
        }

        if ($request->filled('angkatan')) {
            $query->where('angkatan', $request->angkatan);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('kelas_id')) {
            $query->whereHas('krs.krsDetails', function ($q) use ($request) {
                $q->where('kelas_id', $request->kelas_id);
            });
        }

        if ($request->filled('dosen_wali_id')) {
            if ($request->dosen_wali_id === 'unassigned') {
                $query->whereNull('dosen_wali_id');
            } else {
                $query->where('dosen_wali_id', $request->dosen_wali_id);
            }
        }

        if ($request->filled('nim_status')) {
            if ($request->nim_status === 'unassigned') {
                $query->where(function ($q) {
                    $q->whereNull('nim')->orWhere('nim', '');
                });
            } elseif ($request->nim_status === 'assigned') {
                $query->whereNotNull('nim')->where('nim', '!=', '');
            }
        }

        if ($request->filled('kelas')) {
            $kelas = strtoupper(trim((string) $request->kelas));
            $query->where('kelas', $kelas);
        }

        $this->terapkanCakupanAkses($query, $request);
    }

    private function terapkanCakupanAkses(\Illuminate\Database\Eloquent\Builder $query, Request $request): void
    {
        // Dosen/PA hanya melihat mahasiswa bimbingannya (kecuali BAAK/kaprodi).
        // Catatan: isAdmin() true juga untuk dosen (permission update SIMPEG),
        // sehingga dipakai cek peran eksplisit.
        $user = $request->user();
        $isPriv = $user && ($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));
        $isDosenMurni = $user && $user->hasRole('dosen') && !$isPriv;
        if ($isDosenMurni || ($user && !$isPriv && $request->boolean('advisees_only'))) {
            $dosen = \App\Models\Siakad\Dosen::where('user_id', $user->id)->first();
            $query->where('dosen_wali_id', $dosen?->id ?? -1);
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'program_studi_id' => 'required|exists:siakad_program_studi,id',
            'nim' => 'required|string|unique:siakad_mahasiswa,nim',
            'nama_lengkap' => 'required|string|max:255',
            'nik' => 'nullable|string|max:20',
            'jenis_kelamin' => 'required|in:L,P',
            'angkatan' => 'required|integer',
            'dosen_wali_id' => 'nullable|exists:siakad_dosen,id',
            'status' => ['nullable', Rule::in(MahasiswaStatus::codes())],
            'kelas' => 'nullable|string|max:50',
        ]);

        return DB::transaction(function () use ($request) {
            $user = User::where('username', $request->nim)->first();
            if (!$user) {
                $email = $request->email ?: ($request->nim . '@campus.ac.id');
                $user = User::create([
                    'username' => $request->nim,
                    'email' => $email,
                    'password' => Hash::make('password'),
                    'is_active' => true,
                    'is_verified' => true,
                    'email_verified_at' => now(),
                ]);

                $role = Role::where('slug', 'mahasiswa')->first();
                if ($role) {
                    $user->roles()->attach($role->id);
                }
            }

            $mhs = Mahasiswa::create(array_merge($request->all(), [
                'user_id' => $user->id,
                'status' => $request->input('status', MahasiswaStatus::AKTIF),
                'tanggal_masuk' => now()->toDateString(),
                'kelas' => $request->filled('kelas') ? strtoupper(trim((string) $request->kelas)) : null,
            ]));

            return response()->json([
                'status' => 'success',
                'message' => 'Mahasiswa & Akun SSO IAM berhasil dibuat',
                'data' => $mhs
            ], 201);
        });
    }
    public function update(Request $request, $id)
    {
        $mhs = Mahasiswa::findOrFail($id);

        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:255',
            'nim' => 'nullable|string|max:50',
            'nik' => 'nullable|string|max:20',
            'telepon' => 'nullable|string|max:30',
            'alamat' => 'nullable|string',
            'dosen_wali_id' => 'nullable|exists:siakad_dosen,id',
            'status' => ['nullable', Rule::in(MahasiswaStatus::codes())],
            'kelas' => 'nullable|string|max:50',
            
            // Biodata fields
            'tempat_lahir' => 'nullable|string|max:100',
            'tanggal_lahir' => 'nullable|date',
            'jenis_kelamin' => 'nullable|in:L,P',
            'agama' => 'nullable|string|max:50',
            'nisn' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:100',
            'rt' => 'nullable|string|max:10',
            'rw' => 'nullable|string|max:10',
            'dusun' => 'nullable|string|max:100',
            'kelurahan' => 'nullable|string|max:100',
            'kecamatan' => 'nullable|string|max:100',
            'kota' => 'nullable|string|max:100',
            'provinsi' => 'nullable|string|max:100',
            'kode_pos' => 'nullable|string|max:10',
            'jenis_tinggal' => 'nullable|string|max:50',
            'alat_transportasi' => 'nullable|string|max:50',
            'nama_ibu_kandung' => 'nullable|string|max:150',
            'nik_ibu' => 'nullable|string|max:30',
            'nama_ayah' => 'nullable|string|max:150',
            'nik_ayah' => 'nullable|string|max:30',
            'nama_wali' => 'nullable|string|max:150',
        ]);

        if (array_key_exists('kelas', $validated)) {
            $validated['kelas'] = trim((string) $validated['kelas']) !== ''
                ? strtoupper(trim((string) $validated['kelas']))
                : null;
        }

        $mhs->update($validated);

        if (!empty($validated['email']) && $mhs->user) {
            $mhs->user->update(['email' => $validated['email']]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data mahasiswa berhasil diperbarui',
            'data' => $mhs->fresh(['programStudi', 'dosenWali', 'konversiTransfer'])
        ]);
    }

    /**
    * Ubah kode status PDDIKTI mahasiswa dan catat jejak perubahannya.
     */
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(MahasiswaStatus::codes())],
            'alasan' => 'nullable|string|max:500',
        ]);

        $mhs = Mahasiswa::findOrFail($id);
        if (!MahasiswaStatus::isActive($mhs->status) && !MahasiswaStatus::isActive($validated['status']) && empty($validated['alasan'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Alasan wajib diisi untuk perubahan status non-aktif.',
            ], 422);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $mhs, $validated) {
            $lama = $mhs->status;
            $mhs->update(['status' => $validated['status']]);

            \App\Models\Siakad\StatusAkademikLog::create([
                'mahasiswa_id' => $mhs->id,
                'status_lama' => $lama,
                'status_baru' => $validated['status'],
                'alasan' => $validated['alasan'] ?? null,
                'diubah_oleh' => $request->user()?->id,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => "Status mahasiswa diubah dari {$lama} menjadi {$validated['status']}.",
                'data' => $mhs->fresh()->load(['programStudi', 'dosenWali']),
            ]);
        });
    }

    /**
    * Ubah kode status PDDIKTI secara massal.
     */
    public function bulkUpdateStatus(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'exists:siakad_mahasiswa,id',
            'status' => ['required', Rule::in(MahasiswaStatus::codes())],
            'alasan' => 'nullable|string|max:500',
        ]);

        if (!MahasiswaStatus::isActive($validated['status']) && empty($validated['alasan'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Alasan wajib diisi untuk perubahan status massal non-aktif.',
            ], 422);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $validated) {
            $list = Mahasiswa::whereIn('id', $validated['ids'])->get();
            foreach ($list as $mhs) {
                if ($mhs->status === $validated['status']) continue;
                $lama = $mhs->status;
                $mhs->update(['status' => $validated['status']]);
                \App\Models\Siakad\StatusAkademikLog::create([
                    'mahasiswa_id' => $mhs->id,
                    'status_lama' => $lama,
                    'status_baru' => $validated['status'],
                    'alasan' => $validated['alasan'] ?? null,
                    'diubah_oleh' => $request->user()?->id,
                ]);
            }

            return response()->json([
                'status' => 'success',
                'message' => count($list) . " mahasiswa diubah statusnya menjadi {$validated['status']}.",
            ]);
        });
    }

    public function destroy($id)
    {
        $mhs = Mahasiswa::findOrFail($id);
        $mhs->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Mahasiswa berhasil dihapus (Soft Delete)'
        ]);
    }

    public function generateNim(Request $request)
    {
        return DB::transaction(fn () => $this->prosesGenerateNim($request));
    }

    private function prosesGenerateNim(Request $request)
    {
        abort_unless($request->user()?->can('siakad.mahasiswa.manage'), 403, 'Tidak berwenang mengelola NIM.');
        $request->validate([
            'program_studi_id' => 'required|exists:siakad_program_studi,id',
            'angkatan' => 'required|integer',
            'nama_lengkap' => 'required|string',
            'jenis_kelamin' => 'required|in:L,P',
            'id' => 'nullable|exists:siakad_mahasiswa,id',
            'kelas' => 'nullable|string|max:50',
            'custom_nim' => 'nullable|string|max:50',
            'use_no_pendaftaran' => 'nullable|boolean',
        ]);

        if ($request->filled('id')) {
            $existing = Mahasiswa::with('spmbKonversi.pendaftaranCalonMhs')->find($request->id);
            if ($existing && !empty($existing->nim) && !$request->filled('custom_nim') && !$request->boolean('use_no_pendaftaran')) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Mahasiswa sudah memiliki NIM resmi.',
                    'data' => $existing
                ]);
            }
        }

        $nim = null;
        if ($request->filled('custom_nim')) {
            // 1. NIM manual / format khusus dari kampus (bisa huruf, angka, kode khusus)
            $nim = trim($request->custom_nim);
        } elseif ($request->boolean('use_no_pendaftaran') && $request->filled('id')) {
            // 2. Menggunakan Nomor Pendaftaran SPMB sebagai NIM
            $mhsCheck = Mahasiswa::with('spmbKonversi.pendaftaranCalonMhs')->find($request->id);
            $noDaftar = $mhsCheck?->spmbKonversi?->pendaftaranCalonMhs?->no_pendaftaran;
            if ($noDaftar) {
                $nim = $noDaftar;
            }
        }

        // 3. Fallback jika tidak ada custom NIM atau no pendaftaran: generate standar
        if (empty($nim)) {
            $konversiService = app(\App\Services\Spmb\SpmbKonversiService::class);
            $nim = $konversiService->generateNIM((int)$request->angkatan, (int)$request->program_studi_id);
        }

        // Cek duplikasi NIM terhadap mahasiswa lain
        $duplicate = Mahasiswa::withTrashed()->where('nim', $nim)
            ->when($request->filled('id'), fn($q) => $q->where('id', '!=', $request->id))
            ->first();
        if ($duplicate) {
            return response()->json([
                'status' => 'error',
                'message' => "NIM '{$nim}' sudah digunakan oleh mahasiswa lain ({$duplicate->nama_lengkap}). Silakan gunakan NIM unik."
            ], 422);
        }

        if ($request->filled('id')) {
            $mhs = Mahasiswa::findOrFail($request->id);
            app(NimService::class)->terapkan($mhs, $nim);
        } else {
            $mhs = Mahasiswa::create([
                'program_studi_id' => $request->program_studi_id,
                'nim' => $nim,
                'nama_lengkap' => $request->nama_lengkap,
                'jenis_kelamin' => $request->jenis_kelamin,
                'angkatan' => $request->angkatan,
                'kelas' => $request->filled('kelas') ? strtoupper(trim((string) $request->kelas)) : null,
                'tanggal_masuk' => now()->toDateString(),
                'status' => MahasiswaStatus::AKTIF,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => "NIM {$nim} berhasil diterapkan untuk mahasiswa.",
            'data' => $mhs->fresh(['programStudi', 'dosenWali', 'spmbKonversi.pendaftaranCalonMhs'])
        ], 201);
    }

    /**
     * Generate NIM massal. Cakupan: mahasiswa yang dicentang (ids); bila kosong, seluruh hasil filter.
     * preview=true hanya mengembalikan rencana tanpa menyimpan.
     */
    public function generateMissingNims(Request $request, NimService $nimService)
    {
        abort_unless($request->user()?->can('siakad.mahasiswa.manage'), 403, 'Tidak berwenang mengelola NIM.');
        $request->validate([
            'ids' => 'nullable|array',
            'ids.*' => 'integer',
            'preview' => 'nullable|boolean',
            'ganti_nim_lama' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($request, $nimService) {
            $query = Mahasiswa::with('programStudi');
            if (!empty($request->input('ids'))) {
                // Centang mengabaikan filter, tetapi tidak pernah melampaui cakupan akses.
                $this->terapkanCakupanAkses($query, $request);
                $query->whereIn('id', $request->input('ids'));
            } else {
                $this->terapkanFilterDaftar($query, $request);
            }

            $total = (clone $query)->count();
            if ($total > self::BATAS_GENERATE_NIM) {
                return response()->json([
                    'status' => 'error',
                    'message' => "{$total} mahasiswa terpilih, melebihi batas " . self::BATAS_GENERATE_NIM . ". Persempit filter atau centang mahasiswa yang dituju.",
                ], 400);
            }

            $query->orderBy('program_studi_id')->orderBy('angkatan')->orderBy('nama_lengkap');
            if (!$request->boolean('preview')) {
                // Kunci sebelum membaca mahasiswa, agar klik ganda tidak menimpa NIM dari proses pertama.
                $nimService->kunciProdi((clone $query)->pluck('program_studi_id'));
                $query->lockForUpdate();
            }
            $mahasiswas = $query->get();
            $rencana = $nimService->rencana($mahasiswas, $request->boolean('ganti_nim_lama'));
            $akanDiproses = $rencana->whereIn('status', [NimService::STATUS_BARU, NimService::STATUS_GANTI]);
            $penghambat = $rencana->whereIn('status', [NimService::STATUS_TANPA_PREFIX, NimService::STATUS_TANPA_ANGKATAN]);
            $data = [
                'items' => $rencana,
                'total' => $total,
                'akan_diproses' => $akanDiproses->count(),
                'prodi_tanpa_prefix' => $penghambat->where('status', NimService::STATUS_TANPA_PREFIX)
                    ->map(fn ($item) => $item['program_studi'] ?? 'Tanpa Program Studi')->unique()->values(),
                'bisa_diproses' => $penghambat->isEmpty() && $akanDiproses->isNotEmpty(),
                'generated_count' => 0,
            ];

            if ($request->boolean('preview')) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Pratinjau generate NIM berhasil dimuat.',
                    'data' => $data,
                ]);
            }

            if ($penghambat->isNotEmpty()) {
                $prodi = $data['prodi_tanpa_prefix']->implode(', ');

                return response()->json([
                    'status' => 'error',
                    'message' => $prodi !== ''
                        ? "Generate NIM gagal: prodi berikut belum memiliki inisial (prefix NIM): {$prodi}."
                        : 'Generate NIM gagal: ada mahasiswa tanpa tahun angkatan.',
                    'errors' => ['prodi_tanpa_prefix' => $data['prodi_tanpa_prefix']],
                ], 400);
            }

            $byId = $mahasiswas->keyBy('id');
            foreach ($akanDiproses as $item) {
                $nimService->terapkan($byId[$item['id']], $item['nim_baru']);
            }
            $data['generated_count'] = $akanDiproses->count();

            return response()->json([
                'status' => 'success',
                'message' => "NIM berhasil ditetapkan untuk {$data['generated_count']} mahasiswa.",
                'data' => $data,
            ]);
        });
    }

    /**
     * Export template data mahasiswa (CSV) untuk pemetaan NIM manual / kombinasi karakter
     */
    public function exportNimData(Request $request)
    {
        $query = Mahasiswa::with(['programStudi', 'spmbKonversi.pendaftaranCalonMhs'])
            ->where('status', MahasiswaStatus::AKTIF);

        if ($request->filled('program_studi_id')) {
            $query->where('program_studi_id', $request->program_studi_id);
        }
        if ($request->filled('angkatan')) {
            $query->where('angkatan', $request->angkatan);
        }
        if ($request->input('status_nim') === 'unassigned') {
            $query->where(fn($q) => $q->whereNull('nim')->orWhere('nim', ''));
        }

        $list = $query->orderBy('nama_lengkap')->get();

        $rows = [];
        $rows[] = ['ID_MAHASISWA', 'NO_PENDAFTARAN_SPMB', 'NIM_SAAT_INI', 'NIM_BARU', 'NAMA_LENGKAP', 'PROGRAM_STUDI', 'ANGKATAN'];

        foreach ($list as $m) {
            $rows[] = [
                $m->id,
                $m->spmbKonversi?->pendaftaranCalonMhs?->no_pendaftaran ?? '',
                $m->nim ?? '',
                $m->nim ?? ($m->spmbKonversi?->pendaftaranCalonMhs?->no_pendaftaran ?? ''),
                $m->nama_lengkap,
                $m->programStudi?->nama ?? '',
                $m->angkatan ?? date('Y'),
            ];
        }

        $output = '';
        foreach ($rows as $row) {
            $output .= implode(',', array_map(function ($val) {
                return '"' . str_replace('"', '""', (string)$val) . '"';
            }, $row)) . "\n";
        }

        return response($output, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template_penetapan_nim_mahasiswa.csv"',
        ]);
    }

    /**
     * Export Buku Induk — rekapan data mahasiswa per angkatan & program studi (CSV).
     */
    public function exportBukuInduk(Request $request)
    {
        $request->validate([
            'program_studi_id' => 'nullable|exists:siakad_program_studi,id',
            'angkatan' => 'nullable|integer|min:2000|max:2100',
            'status' => ['nullable', Rule::in(MahasiswaStatus::codes())],
        ]);

        $query = Mahasiswa::with(['programStudi', 'dosenWali'])
            ->orderBy('angkatan')
            ->orderBy('nama_lengkap');

        if ($request->filled('program_studi_id')) {
            $query->where('program_studi_id', $request->program_studi_id);
        }
        if ($request->filled('angkatan')) {
            $query->where('angkatan', $request->angkatan);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $list = $query->get();

        $rows = [];
        $rows[] = ['NO', 'NIM', 'NAMA_LENGKAP', 'NIK', 'JENIS_KELAMIN', 'TEMPAT_LAHIR', 'TANGGAL_LAHIR', 'PROGRAM_STUDI', 'ANGKATAN', 'JALUR_MASUK', 'DOSEN_WALI', 'TELEPON', 'EMAIL', 'STATUS', 'IPK'];

        foreach ($list as $i => $m) {
            $rows[] = [
                $i + 1,
                $m->nim ?? '',
                $m->nama_lengkap,
                $m->nik ?? '',
                $m->jenis_kelamin ?? '',
                $m->tempat_lahir ?? '',
                $m->tanggal_lahir ? $m->tanggal_lahir->format('Y-m-d') : '',
                $m->programStudi?->nama ?? '',
                $m->angkatan ?? '',
                $m->jalur_masuk ?? '',
                $m->dosenWali?->nama_lengkap ?? '',
                $m->telepon ?? '',
                $m->email ?? '',
                $m->status ?? '',
                is_numeric($m->ipk) ? number_format((float) $m->ipk, 2) : '',
            ];
        }

        $output = "\xEF\xBB\xBF";
        foreach ($rows as $row) {
            $output .= implode(',', array_map(function ($val) {
                return '"' . str_replace('"', '""', (string)$val) . '"';
            }, $row)) . "\n";
        }

        $suffix = [];
        if ($request->filled('angkatan')) $suffix[] = $request->angkatan;
        if ($request->filled('status')) $suffix[] = $request->status;
        $filename = 'buku_induk_mahasiswa' . ($suffix ? '_' . implode('_', $suffix) : '') . '.csv';

        return response($output, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Import hasil pemetaan NIM dari file CSV
     */
    public function importNimData(Request $request)
    {
        abort_unless($request->user()?->can('siakad.mahasiswa.manage'), 403, 'Tidak berwenang mengelola NIM.');
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        if (!$handle) {
            return response()->json(['status' => 'error', 'message' => 'Gagal membaca file CSV.'], 422);
        }

        $firstLine = fgets($handle);
        if (!$firstLine) {
            fclose($handle);
            return response()->json(['status' => 'error', 'message' => 'Berkas CSV kosong.'], 422);
        }

        // Hapus BOM UTF-8 jika ada
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);

        // Auto-detect delimiter (, atau ;)
        $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
        $header = str_getcsv($firstLine, $delimiter);

        $updatedCount = 0;
        $errors = [];
        $line = 1;

        DB::beginTransaction();
        try {
            while (($data = fgetcsv($handle, 1000, $delimiter)) !== false) {
                $line++;
                if (count($data) < 4) {
                    continue;
                }

                $mhsId = trim($data[0] ?? '');
                $nimBaru = trim($data[3] ?? '');

                if (empty($mhsId) || empty($nimBaru)) {
                    continue;
                }

                $mhs = Mahasiswa::find($mhsId);
                if (!$mhs) {
                    $errors[] = "Baris {$line}: Mahasiswa ID {$mhsId} tidak ditemukan.";
                    continue;
                }

                // Periksa apakah NIM baru sudah dipakai oleh mahasiswa lain
                $existing = Mahasiswa::where('nim', $nimBaru)->where('id', '!=', $mhsId)->first();
                if ($existing) {
                    $errors[] = "Baris {$line}: NIM '{$nimBaru}' sudah digunakan oleh {$existing->nama_lengkap}.";
                    continue;
                }

                try {
                    app(NimService::class)->terapkan($mhs, $nimBaru);
                    $updatedCount++;
                } catch (\Illuminate\Validation\ValidationException $e) {
                    $errors[] = "Baris {$line}: {$e->getMessage()}";
                }
            }

            DB::commit();
            fclose($handle);

            return response()->json([
                'status' => 'success',
                'message' => "Berhasil memperbarui NIM untuk {$updatedCount} mahasiswa." . (count($errors) > 0 ? " (" . count($errors) . " baris dilewati karena duplikasi/data tidak valid)." : ""),
                'data' => [
                    'updated_count' => $updatedCount,
                    'errors' => array_slice($errors, 0, 10),
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            fclose($handle);
            return response()->json(['status' => 'error', 'message' => 'Terjadi kesalahan saat memproses data: ' . $e->getMessage()], 500);
        }
    }

    public function syncFromSpmb(Request $request)
    {
        abort_unless($request->user()?->can('siakad.mahasiswa.manage'), 403, 'Tidak berwenang mengelola NIM.');
        $pendaftarList = \App\Models\Spmb\PendaftaranCalonMhs::with(['hasilSeleksi', 'programStudi'])
            ->where(function ($q) {
                $q->where('status', \App\Models\Spmb\PendaftaranCalonMhs::STATUS_MAHASISWA_BARU)
                  // Selain yang sudah mahasiswa, hanya yang daftar ulangnya lunas boleh dikonversi.
                  ->orWhereHas('hasilSeleksi', function ($hq) {
                      $hq->where('status', 'lulus')->where('status_daftar_ulang', 'lunas');
                  });
            })
            ->get();

        if ($pendaftarList->isEmpty()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Tidak ada pendaftar SPMB yang perlu disinkronkan saat ini.',
                'data' => ['synced_count' => 0]
            ]);
        }

        $konversiService = app(\App\Services\Spmb\SpmbKonversiService::class);
        $synced = 0;

        $gagal = [];
        $dibuat = 0;
        $adaErrorSistem = false;
        foreach ($pendaftarList as $pendaftaran) {
            try {
                $sebelum = Mahasiswa::withTrashed()->count();
                $konversiService->prosesKonversi($pendaftaran, $request->user()?->id);
                $synced++;
                $dibuat += Mahasiswa::withTrashed()->count() > $sebelum ? 1 : 0;
            } catch (\Illuminate\Validation\ValidationException $e) {
                $gagal[] = "{$pendaftaran->nama_lengkap}: {$e->getMessage()}";
            } catch (\Throwable $e) {
                $adaErrorSistem = true;
                \Illuminate\Support\Facades\Log::warning("Sync SPMB gagal (pendaftaran {$pendaftaran->id}): {$e->getMessage()}");
                $gagal[] = "{$pendaftaran->nama_lengkap}: gagal diproses, periksa log server.";
            }
        }

        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: 'sync_from_spmb',
                tableName: 'siakad_mahasiswa',
                newValues: ['synced_count' => $synced, 'created_count' => $dibuat, 'skipped_count' => count($gagal)],
                request: $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Audit log sync_from_spmb gagal: ' . $e->getMessage());
        }

        if ($synced === 0 && $gagal !== []) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sinkronisasi gagal untuk ' . count($gagal) . ' pendaftar. ' . $gagal[0],
                'errors' => ['pendaftar' => $gagal],
            ], $adaErrorSistem ? 500 : 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Berhasil menyinkronkan {$synced} mahasiswa baru dari modul SPMB ke SIAKAD."
                . ($gagal ? ' ' . count($gagal) . ' gagal. ' . $gagal[0] : ''),
            'data' => [
                'fetched_count' => $pendaftarList->count(),
                'synced_count' => $synced,
                'created_count' => $dibuat,
                'updated_count' => $synced - $dibuat,
                'skipped_count' => count($gagal),
                'errors' => $gagal,
            ],
        ]);
    }

    public function listKonversi(Request $request)
    {
        $query = KonversiTransfer::with(['mahasiswa.programStudi', 'diprosesOleh', 'details.mataKuliahDiakui', 'arsipNomorSurat']);

        $user = $request->user();
        abort_unless($user, 401, 'Autentikasi diperlukan.');

        $mahasiswaLogin = Mahasiswa::where('user_id', $user->id)->first();
        $konversiService = app(KonversiTransferService::class);
        if ($mahasiswaLogin) {
            if ($request->filled('mahasiswa_id') && (int) $request->mahasiswa_id !== (int) $mahasiswaLogin->id) {
                abort(403, 'Mahasiswa hanya dapat melihat usulan konversi miliknya sendiri.');
            }
            $query->where('mahasiswa_id', $mahasiswaLogin->id);
        } elseif (!$konversiService->isGlobalManager($user)) {
            $managedProdiIds = $user->getSiakadProdiIds();
            $dosen = \App\Models\Siakad\Dosen::where('user_id', $user->id)->first();

            if ($dosen && $konversiService->canManageProgram(
                $user,
                new Mahasiswa(['program_studi_id' => $dosen->program_studi_id])
            )) {
                $managedProdiIds->push((int) $dosen->program_studi_id);
            }

            if ($managedProdiIds->isEmpty() && !$dosen) {
                abort(403, 'Anda tidak memiliki akses ke daftar konversi.');
            }

            $managedProdiIds = $managedProdiIds->unique()->values();
            $query->whereHas('mahasiswa', function ($q) use ($managedProdiIds, $dosen) {
                if ($managedProdiIds->isNotEmpty()) {
                    $q->whereIn('program_studi_id', $managedProdiIds);
                    if ($dosen) {
                        $q->orWhere('dosen_wali_id', $dosen->id);
                    }
                } elseif ($dosen) {
                    $q->where('dosen_wali_id', $dosen->id);
                }
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('mahasiswa_id')) {
            $query->where('mahasiswa_id', $request->mahasiswa_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('no_transaksi', 'like', "%{$search}%")
                  ->orWhere('kampus_asal', 'like', "%{$search}%")
                  ->orWhere('prodi_asal', 'like', "%{$search}%")
                  ->orWhere('nomor_sk', 'like', "%{$search}%")
                  ->orWhereHas('mahasiswa', function ($mq) use ($search) {
                      $mq->where('nama_lengkap', 'like', "%{$search}%")
                         ->orWhere('nim', 'like', "%{$search}%");
                  });
            });
        }

        $allowedSort = ['created_at', 'no_transaksi', 'status', 'kampus_asal', 'nomor_sk'];
        $sortBy = in_array($request->sort_by, $allowedSort) ? $request->sort_by : 'created_at';
        $sortOrder = strtolower($request->sort_order) === 'asc' ? 'asc' : 'desc';

        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $konversi = $query->orderBy($sortBy, $sortOrder)
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data konversi transfer berhasil dimuat',
            'data' => $konversi->items(),
            'meta' => [
                'current_page' => $konversi->currentPage(),
                'per_page' => $konversi->perPage(),
                'total' => $konversi->total(),
                'last_page' => $konversi->lastPage(),
            ]
        ]);
    }


    /**
     * Detail satu usulan konversi transfer beserta rincian MK.
     * Scope RBAC sama dengan listKonversi: dosen murni hanya bisa melihat
     * usulan mahasiswa bimbingannya (dosen_wali_id).
     */
    public function showKonversi(Request $request, $id, KonversiTransferService $konversiService)
    {
        $konversi = $konversiService->getDetail($id, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Detail konversi transfer berhasil dimuat',
            'data' => $konversi,
        ]);
    }

    public function storeKonversi(Request $request)
    {
        $validated = $request->validate([
            'mahasiswa_id' => 'nullable|exists:siakad_mahasiswa,id',
            'kampus_asal' => 'required|string|max:255',
            'prodi_asal' => 'required|string|max:255',
            'nomor_sk' => 'nullable|string|max:150',
            'catatan' => 'nullable|string',
            'status' => 'nullable|string|in:draft,diajukan',
            'details' => 'required|array|min:1',
            'details.*.mata_kuliah_diakui_id' => 'required|exists:siakad_mata_kuliah,id',
            'details.*.kode_mk_asal' => 'required|string|max:50',
            'details.*.nama_mk_asal' => 'required|string|max:255',
            'details.*.sks_asal' => 'required|integer|min:1',
            'details.*.nilai_huruf_asal' => 'required|string|max:5',
        ]);

        $user = $request->user();
        abort_unless($user, 401, 'Autentikasi diperlukan.');
        $mahasiswaLogin = Mahasiswa::where('user_id', $user->id)->first();
        $konversiService = app(KonversiTransferService::class);

        if ($mahasiswaLogin) {
            if ($request->filled('mahasiswa_id') && (int) $request->mahasiswa_id !== (int) $mahasiswaLogin->id) {
                abort(403, 'Mahasiswa hanya dapat mengajukan konversi untuk dirinya sendiri.');
            }
            $mhsId = $mahasiswaLogin->id;
            $isStudent = true;
        } else {
            $mhsId = $validated['mahasiswa_id'] ?? null;
            abort_unless($mhsId, 422, 'mahasiswa_id wajib diisi untuk pengajuan staf.');
            $mhsForAccess = Mahasiswa::findOrFail($mhsId);
            abort_unless(
                $konversiService->canManageProgram($user, $mhsForAccess),
                403,
                'Hanya BAAK atau pengelola program studi yang dapat membuat usulan untuk mahasiswa lain.'
            );
            $isStudent = false;
        }

        $nomorSk = trim((string) $request->input('nomor_sk'));
        if ($nomorSk !== '') {
            $surat = \App\Models\Arsip\NomorSurat::where('nomor_surat', $nomorSk)->first();
            if (!$surat) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nomor SK '{$nomorSk}' tidak terdaftar di modul Arsip.",
                    'errors' => ['nomor_sk' => ["Nomor SK '{$nomorSk}' tidak terdaftar di modul Arsip."]]
                ], 422);
            } elseif ($surat->status === 'dibatalkan') {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nomor SK '{$nomorSk}' berstatus DIBATALKAN.",
                    'errors' => ['nomor_sk' => ["Nomor SK '{$nomorSk}' berstatus DIBATALKAN."]]
                ], 422);
            } elseif (!$surat->has_dokumen) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nomor SK '{$nomorSk}' terdaftar di Arsip, tetapi dokumen fisik SK belum diunggah/kosong.",
                    'errors' => ['nomor_sk' => ["Nomor SK '{$nomorSk}' terdaftar di Arsip, tetapi dokumen fisik SK belum diunggah/kosong."]]
                ], 422);
            }
        }

        return DB::transaction(function () use ($request, $mhsId, $isStudent, $user) {
            $mhs = Mahasiswa::lockForUpdate()->findOrFail($mhsId);
            $status = $request->input('status', 'diajukan');
            
            $konversi = null;
            if ($mhs->konversi_id) {
                $konversi = KonversiTransfer::find($mhs->konversi_id);
            }

            if ($konversi && !in_array($konversi->status, ['draft', 'diajukan'], true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Usulan sudah masuk tahap verifikasi dan tidak dapat diajukan ulang.',
                ], 403);
            }

            if ($konversi) {
                $konversi->update([
                    'kampus_asal' => $request->kampus_asal,
                    'prodi_asal' => $request->prodi_asal,
                    'nomor_sk' => $request->has('nomor_sk') ? $request->nomor_sk : $konversi->nomor_sk,
                    'diproses_oleh' => $user?->id,
                    'status' => $status,
                    'catatan' => $request->catatan,
                ]);
                $konversi->details()->delete();
            } else {
                $noTransaksi = 'KNV-' . now()->format('Y') . '-' . strtoupper((string) \Illuminate\Support\Str::ulid());

                $konversi = KonversiTransfer::create([
                    'mahasiswa_id' => $mhsId,
                    'no_transaksi' => $noTransaksi,
                    'kampus_asal' => $request->kampus_asal,
                    'prodi_asal' => $request->prodi_asal,
                    'nomor_sk' => $request->nomor_sk,
                    'diproses_oleh' => $user?->id,
                    'status' => $status,
                    'catatan' => $request->catatan,
                ]);

                $mhs->update(['konversi_id' => $konversi->id]);
            }

            foreach ($request->details as $item) {
                KonversiTransferDetail::create([
                    'konversi_id' => $konversi->id,
                    'mata_kuliah_diakui_id' => $item['mata_kuliah_diakui_id'],
                    'kode_mk_asal' => $item['kode_mk_asal'],
                    'nama_mk_asal' => $item['nama_mk_asal'],
                    'sks_asal' => $item['sks_asal'],
                    'nilai_huruf_asal' => $item['nilai_huruf_asal'],
                    'status' => $isStudent ? 'menunggu' : 'diakui',
                ]);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Konversi transfer nilai mahasiswa berhasil disimpan',
                'data' => $konversi->load(['details.mataKuliahDiakui', 'arsipNomorSurat'])
            ], 201);
        });
    }

    /**
     * Update konversi via PUT /konversi/{id} (alias eksplisit agar tidak 405).
     * Didelegasikan ke KonversiTransferService.
     */
    public function updateKonversi(UpdateKonversiTransferRequest $request, $id, KonversiTransferService $konversiService)
    {
        $konversi = $konversiService->update($id, $request->validated(), $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Konversi transfer nilai mahasiswa berhasil disimpan',
            'data' => $konversi,
        ]);
    }

    public function destroyKonversi(Request $request, $id, KonversiTransferService $konversiService)
    {
        $konversi = KonversiTransfer::findOrFail($id);
        $mahasiswa = Mahasiswa::findOrFail($konversi->mahasiswa_id);
        $user = $request->user();
        $isOwner = $user && (int) $mahasiswa->user_id === (int) $user->id;
        if (!$isOwner) {
            Gate::authorize('siakad.konversi.manage');
            if (!$konversiService->canManageProgram($user, $mahasiswa)) {
                abort(403, 'Anda tidak memiliki akses untuk menghapus usulan konversi ini.');
            }
        }
        if (!in_array($konversi->status, ['draft', 'diajukan'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usulan yang sudah masuk tahap verifikasi tidak dapat dihapus.',
            ], 422);
        }
        $oldValues = $konversi->load('details')->toArray();
        Mahasiswa::where('konversi_id', $konversi->id)->update(['konversi_id' => null]);
        $konversi->delete();

        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: 'delete',
                tableName: 'siakad_konversi_transfer',
                recordId: (int) $konversi->id,
                oldValues: $oldValues,
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log penghapusan konversi transfer: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Konversi transfer berhasil dihapus'
        ]);
    }

    public function updateKonversiStatus(Request $request, $id, KonversiTransferService $konversiService)
    {
        Gate::authorize('siakad.konversi.manage');

        $validated = $request->validate([
            'status' => 'required|in:menunggu_pa,menunggu_kaprodi,disetujui,ditolak',
            'nomor_sk' => 'nullable|string|max:150',
            'catatan' => 'nullable|string',
            'details' => 'nullable|array',
            'details.*.id' => 'required|exists:siakad_konversi_transfer_detail,id',
            'details.*.status' => 'required|in:diakui,ditolak',
            'details.*.catatan_penolakan' => 'nullable|string|max:500',
        ]);

        $nomorSk = trim((string) $request->input('nomor_sk'));
        if ($nomorSk !== '') {
            $surat = \App\Models\Arsip\NomorSurat::where('nomor_surat', $nomorSk)->first();
            if (!$surat) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nomor SK '{$nomorSk}' tidak terdaftar di modul Arsip.",
                    'errors' => ['nomor_sk' => ["Nomor SK '{$nomorSk}' tidak terdaftar di modul Arsip."]]
                ], 422);
            } elseif ($surat->status === 'dibatalkan') {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nomor SK '{$nomorSk}' berstatus DIBATALKAN.",
                    'errors' => ['nomor_sk' => ["Nomor SK '{$nomorSk}' berstatus DIBATALKAN."]]
                ], 422);
            } elseif (!$surat->has_dokumen) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nomor SK '{$nomorSk}' terdaftar di Arsip, tetapi dokumen fisik SK belum diunggah/kosong.",
                    'errors' => ['nomor_sk' => ["Nomor SK '{$nomorSk}' terdaftar di Arsip, tetapi dokumen fisik SK belum diunggah/kosong."]]
                ], 422);
            }
        }

        $konversi = $konversiService->transition($id, $validated, $request->user());
        $diakui = $konversi->details->where('status', 'diakui')->count();
        $ditolak = $konversi->details->where('status', 'ditolak')->count();

        return response()->json([
            'status' => 'success',
            'message' => "Status konversi menjadi: {$konversi->status} ({$diakui} diakui, {$ditolak} ditolak).",
            'data' => $konversi,
        ]);
    }

    /**
     * Verifikasi massal per mahasiswa (checklist): setujui/tolak banyak usulan sekaligus.
     * Keputusan per-MK tetap lewat verifikasi satuan bila perlu parsial.
     */
    public function bulkUpdateKonversiStatus(Request $request)
    {
        Gate::authorize('siakad.konversi.manage');

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'exists:siakad_konversi_transfer,id',
            'status' => 'required|in:disetujui,ditolak',
            'catatan' => 'nullable|string',
        ]);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $validated) {
            $count = 0;
            $konversiService = app(KonversiTransferService::class);
            foreach ($validated['ids'] as $id) {
                $konversiService->transition($id, [
                    'status' => $validated['status'],
                    'catatan' => $validated['catatan'] ?? null,
                ], $request->user());
                $count++;
            }

            return response()->json([
                'status' => 'success',
                'message' => "{$count} usulan konversi diubah menjadi {$validated['status']}.",
            ]);
        });
    }

    public function bulkAssignPa(Request $request)
    {
        $request->validate([
            'mahasiswa_ids' => 'required|array|min:1',
            'mahasiswa_ids.*' => 'exists:siakad_mahasiswa,id',
            'dosen_wali_id' => 'required|exists:siakad_dosen,id',
        ]);

        // Plotting PA hanya pemegang permission siakad.pa.manage (BAAK/kaprodi)
        Gate::authorize('siakad.pa.manage');

        $dosen = \App\Models\Siakad\Dosen::findOrFail($request->dosen_wali_id);
        $count = Mahasiswa::whereIn('id', $request->mahasiswa_ids)
            ->update(['dosen_wali_id' => $dosen->id]);

        return response()->json([
            'status' => 'success',
            'message' => "Berhasil menetapkan {$dosen->nama_lengkap} sebagai Dosen PA untuk {$count} mahasiswa terpilih.",
            'data' => [
                'updated_count' => $count,
                'dosen_wali' => $dosen
            ]
        ]);
    }

    /**
     * Plotting PA per kelas: tetapkan satu Dosen PA untuk seluruh
     * mahasiswa aktif pada kelas (+prodi opsional) tertentu.
     */
    public function assignPaKelas(Request $request)
    {
        $validated = $request->validate([
            'kelas' => 'required|string|max:50',
            'program_studi_id' => 'nullable|exists:siakad_program_studi,id',
            'dosen_wali_id' => 'required|exists:siakad_dosen,id',
            'hanya_belum_punya_pa' => 'nullable|boolean',
        ]);

        // Otorisasi sama dengan plotting PA lainnya
        // Plotting PA hanya pemegang permission siakad.pa.manage (BAAK/kaprodi)
        Gate::authorize('siakad.pa.manage');

        $kelas = strtoupper(trim((string) $validated['kelas']));
        $hanyaBelumPunyaPa = $request->boolean('hanya_belum_punya_pa', true);

        $dosen = \App\Models\Siakad\Dosen::findOrFail($validated['dosen_wali_id']);

        $query = Mahasiswa::where('kelas', $kelas)->where('status', MahasiswaStatus::AKTIF);
        if (!empty($validated['program_studi_id'])) {
            $query->where('program_studi_id', $validated['program_studi_id']);
        }
        if ($hanyaBelumPunyaPa) {
            $query->whereNull('dosen_wali_id');
        }

        // Snapshot sebelum mass-update agar jejak audit memuat nilai lama.
        $sebelum = $query->pluck('dosen_wali_id', 'id')->all();

        $count = $query->update(['dosen_wali_id' => $dosen->id]);

        try {
            \App\Services\AuditLogService::record(
                module: 'SIAKAD',
                action: 'update',
                tableName: 'siakad_mahasiswa',
                recordId: null,
                oldValues: [
                    'kelas' => $kelas,
                    'dosen_wali_sebelum' => $sebelum,
                ],
                newValues: [
                    'kelas' => $kelas,
                    'program_studi_id' => $validated['program_studi_id'] ?? null,
                    'dosen_wali_id' => $dosen->id,
                    'updated_count' => $count,
                ],
                request: $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log plotting PA per kelas: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => "Berhasil menetapkan {$dosen->nama_lengkap} sebagai Dosen PA untuk {$count} mahasiswa kelas {$kelas}.",
            'data' => [
                'updated_count' => $count,
                'dosen_wali' => $dosen,
                'kelas' => $kelas,
            ]
        ]);
    }

    /**
     * Distribusi mahasiswa tanpa Dosen PA secara merata (Round-Robin) ke dosen terpilih
     */
    public function autoDistributePa(Request $request)
    {
        $request->validate([
            'dosen_ids' => 'required|array|min:1',
            'dosen_ids.*' => 'exists:siakad_dosen,id',
            'program_studi_id' => 'nullable|exists:siakad_program_studi,id',
            'angkatan' => 'nullable|integer',
            'kelas' => 'nullable|string|max:50',
        ]);

        // Plotting PA hanya pemegang permission siakad.pa.manage (BAAK/kaprodi)
        Gate::authorize('siakad.pa.manage');

        $query = Mahasiswa::whereNull('dosen_wali_id')->where('status', MahasiswaStatus::AKTIF);

        if ($request->filled('program_studi_id')) {
            $query->where('program_studi_id', $request->program_studi_id);
        }
        if ($request->filled('angkatan')) {
            $query->where('angkatan', $request->angkatan);
        }
        if ($request->filled('kelas')) {
            $query->where('kelas', strtoupper(trim((string) $request->kelas)));
        }

        $unassignedMahasiswas = $query->orderBy('nim')->get();
        if ($unassignedMahasiswas->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ditemukan mahasiswa aktif yang belum memiliki Dosen PA pada kriteria ini.'
            ], 422);
        }

        $dosenIds = $request->dosen_ids;
        $dosenCount = count($dosenIds);
        $assignedCount = 0;

        DB::transaction(function () use ($unassignedMahasiswas, $dosenIds, $dosenCount, &$assignedCount) {
            foreach ($unassignedMahasiswas as $index => $mhs) {
                $targetDosenId = $dosenIds[$index % $dosenCount];
                $mhs->update(['dosen_wali_id' => $targetDosenId]);
                $assignedCount++;
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => "Berhasil mendistribusikan {$assignedCount} mahasiswa secara merata kepada {$dosenCount} Dosen PA terpilih.",
            'data' => [
                'assigned_count' => $assignedCount,
                'dosen_count' => $dosenCount,
            ]
        ]);
    }

    private const PROFIL_RELATIONS = ['programStudi.fakultas', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui', 'user'];

    /**
     * Mahasiswa pemilik akun. Mahasiswa lain hanya dapat diakses lewat `mahasiswa_id` oleh pemegang
     * permission `siakad.mahasiswa.manage`; pengguna biasa tidak boleh membaca/mengubah biodata orang lain.
     */
    private function resolveProfilMahasiswa(Request $request, array $with = []): ?Mahasiswa
    {
        $user = $request->user();
        $own = null;
        if ($user) {
            $own = Mahasiswa::with($with)->where('user_id', $user->id)->first();
            if (!$own && !empty($user->username)) {
                $own = Mahasiswa::with($with)->where('nim', $user->username)->first();
            }
        }

        if ($request->filled('mahasiswa_id') && (!$own || (int) $request->input('mahasiswa_id') !== (int) $own->id)) {
            $this->authorize('siakad.mahasiswa.manage');

            return Mahasiswa::with($with)->find((int) $request->input('mahasiswa_id'));
        }

        return $own;
    }

    /**
     * Dapatkan profil & biodata lengkap mahasiswa (Self-Service)
     */
    public function getProfil(Request $request)
    {
        $mhs = $this->resolveProfilMahasiswa($request, self::PROFIL_RELATIONS);

        if (!$mhs) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data mahasiswa tidak ditemukan.'
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $mhs
        ]);
    }

    /**
     * Opsi master untuk form biodata (pendidikan, pekerjaan, penghasilan, kebutuhan khusus, dll).
     */
    public function getProfilReferensi(Request $request)
    {
        // Daftar pilihan hanya untuk mahasiswa pemilik profil atau pengelola data mahasiswa.
        if (!$this->resolveProfilMahasiswa($request)) {
            $this->authorize('siakad.mahasiswa.manage');
        }

        $options = \App\Models\Siakad\RefBiodata::query()
            ->where('is_active', true)
            ->orderBy('tipe')->orderBy('urutan')->orderBy('id')
            ->get(['tipe', 'kode', 'nama', 'nilai'])
            ->groupBy('tipe')
            ->map(fn ($rows) => $rows->map(fn ($row) => [
                'kode' => $row->kode,
                'nama' => $row->nama,
                'nilai' => $row->nilai,
            ])->values());

        return response()->json([
            'status' => 'success',
            'message' => 'Referensi biodata berhasil diambil.',
            'data' => $options,
        ]);
    }

    /**
     * Update biodata mahasiswa mandiri (Self-Service)
     */
    public function updateProfil(Request $request)
    {
        $mhs = $this->resolveProfilMahasiswa($request);

        if (!$mhs) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data mahasiswa tidak ditemukan.'
            ], 404);
        }

        // Bit yang sah untuk kebutuhan khusus diambil dari master, bukan dihardcode.
        $maskKebutuhanKhusus = (int) \App\Models\Siakad\RefBiodata::query()
            ->where('tipe', 'kebutuhan_khusus')->where('is_active', true)->sum('nilai');
        $kebutuhanKhusus = ['nullable', 'integer', 'min:0', function (string $attribute, mixed $value, \Closure $fail) use ($maskKebutuhanKhusus): void {
            if (((int) $value & ~$maskKebutuhanKhusus) !== 0) {
                $fail('Kode kebutuhan khusus tidak dikenal.');
            }
        }];

        $rules = [
            'tempat_lahir' => 'nullable|string|max:100',
            'tanggal_lahir' => 'nullable|date',
            'jenis_kelamin' => 'nullable|in:L,P',
            'agama' => 'nullable|string|max:50',
            'nik' => 'nullable|string|max:20',
            'nomor_kk' => 'nullable|string|max:30',
            'nisn' => 'nullable|string|max:30',
            'telepon' => 'nullable|string|max:30',
            'handphone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:100',
            'penerima_kps' => 'nullable|boolean',
            'nomor_kps' => 'nullable|string|max:50',
            'alamat' => 'nullable|string',
            'rt' => 'nullable|string|max:10',
            'rw' => 'nullable|string|max:10',
            'dusun' => 'nullable|string|max:100',
            'kelurahan' => 'nullable|string|max:100',
            'kecamatan' => 'nullable|string|max:100',
            'kota' => 'nullable|string|max:100',
            'provinsi' => 'nullable|string|max:100',
            'kode_pos' => 'nullable|string|max:10',
            'jenis_tinggal' => 'nullable|string|max:50',
            'alat_transportasi' => 'nullable|string|max:50',
            'nama_ibu_kandung' => 'nullable|string|max:150',
            'nik_ibu' => 'nullable|string|max:30',
            'nama_ayah' => 'nullable|string|max:150',
            'nik_ayah' => 'nullable|string|max:30',
            'nama_wali' => 'nullable|string|max:150',
            'kebutuhan_khusus_mahasiswa' => $kebutuhanKhusus,
            'kebutuhan_khusus_ayah' => $kebutuhanKhusus,
            'kebutuhan_khusus_ibu' => $kebutuhanKhusus,
        ];
        foreach (['ayah', 'ibu', 'wali'] as $anggota) {
            $rules["tanggal_lahir_{$anggota}"] = 'nullable|date';
            $rules["pendidikan_{$anggota}"] = 'nullable|string|max:100';
            $rules["pekerjaan_{$anggota}"] = 'nullable|string|max:100';
            $rules["penghasilan_{$anggota}"] = 'nullable|string|max:100';
        }
        $validated = $request->validate($rules);

        $oldValues = $mhs->getOriginal();
        $emailLama = $mhs->user?->email;
        DB::transaction(function () use ($mhs, $validated): void {
            $mhs->update($validated);
            if (!empty($validated['email']) && $mhs->user) {
                $mhs->user->update(['email' => $validated['email']]);
            }
        });
        $newValues = $mhs->getChanges();

        if ($mhs->user && $emailLama !== $mhs->user->email) {
            try {
                AuditLogService::record(
                    module: 'SIAKAD',
                    action: 'update',
                    tableName: 'core_users',
                    recordId: $mhs->user->id,
                    oldValues: ['email' => $emailLama],
                    newValues: ['email' => $mhs->user->email],
                    request: $request,
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit perubahan email akun mahasiswa.', ['user_id' => $mhs->user->id]);
            }
        }

        if ($newValues !== []) {
            try {
                AuditLogService::record(
                    module: 'SIAKAD',
                    action: 'update',
                    tableName: 'siakad_mahasiswa',
                    recordId: $mhs->id,
                    oldValues: array_intersect_key($oldValues, $newValues),
                    newValues: $newValues,
                    request: $request,
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit perubahan biodata mahasiswa.', ['mahasiswa_id' => $mhs->id]);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Biodata mahasiswa berhasil diperbarui.',
            'data' => $mhs->fresh(['programStudi.fakultas', 'dosenWali', 'konversiTransfer'])
        ]);
    }

    /**
     * Sinkronisasi data mahasiswa mandiri ke Neo Feeder PDDikti
     */
    public function syncProfilToFeeder(Request $request, \App\Services\Siakad\NeoFeederSyncService $syncService)
    {
        if (! config('services.neo_feeder.push_enabled')) {
            return response()->json(['status' => 'error', 'message' => \App\Services\Siakad\NeoFeederService::PESAN_PUSH_NONAKTIF], 400);
        }

        $user = $request->user();
        $mhs = null;

        if ($user) {
            $mhs = Mahasiswa::where('user_id', $user->id)->first();
            if (!$mhs && !empty($user->username)) {
                $mhs = Mahasiswa::where('nim', $user->username)->first();
            }
        }

        if (!$mhs && $request->filled('mahasiswa_id')) {
            $mhs = Mahasiswa::find($request->mahasiswa_id);
        }

        if (!$mhs) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data mahasiswa tidak ditemukan.'
            ], 404);
        }

        try {
            $result = $syncService->syncSingleMahasiswa($mhs->id, $user?->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Biodata & Riwayat Pendidikan berhasil disinkronkan ke Neo Feeder PDDikti.',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal sinkronisasi ke Neo Feeder: ' . $e->getMessage()
            ], 500);
        }
    }

    public function syncFromSiakad(Request $request)
    {
        abort_unless($request->user(), 401, 'Autentikasi diperlukan.');
        $this->authorize('siakad.mahasiswa.manage');

        $validated = $request->validate([
            'integration_id' => ['nullable', 'integer', 'exists:iam_api_integrations,id'],
            'status' => ['nullable', 'string'],
            'angkatan' => ['nullable'],
            'prodi' => ['nullable', 'string'],
            'nim' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'max_pages' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $integration = !empty($validated['integration_id'])
                ? \App\Models\IamApiIntegration::find($validated['integration_id'])
                : \App\Models\IamApiIntegration::where('key', 'siakad_mahasiswa')->first();

            if (!$integration) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Integrasi API "siakad_mahasiswa" belum terdaftar di modul IAM. Tambahkan/konfigurasi integrasi tersebut terlebih dahulu.',
                ], 422);
            }
            if (!$integration->is_active) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Integrasi API mahasiswa SIAKAD sedang dinonaktifkan di modul IAM.',
                ], 422);
            }
            if (empty($integration->url_api)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'URL API integrasi mahasiswa SIAKAD belum dikonfigurasi di modul IAM.',
                ], 422);
            }

            $apiToken = method_exists($integration, 'getDecryptedToken')
                ? $integration->getDecryptedToken()
                : (filled($integration->token) ? (string) $integration->token : '');
            if ($apiToken === '') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Token API integrasi mahasiswa SIAKAD belum dikonfigurasi di modul IAM.',
                ], 422);
            }

            $options = $validated;
            $options['url'] = $integration->url_api;
            $options['token'] = $apiToken;
            $options['auth_scheme'] = $integration->auth_type ?? 'bearer';

            $service = app(\App\Services\Siakad\SiakadMahasiswaSyncService::class);
            $result = $service->sync($options);

            $processed = ($result['created'] ?? 0) + ($result['updated'] ?? 0);

            try {
                AuditLogService::record(
                    module: 'SIAKAD',
                    action: 'sync',
                    tableName: 'siakad_mahasiswa',
                    recordId: null,
                    oldValues: null,
                    newValues: [
                        'source' => 'external_siakad_api',
                        'integration' => 'siakad_mahasiswa',
                        'created' => $result['created'] ?? 0,
                        'updated' => $result['updated'] ?? 0,
                        'skipped' => $result['skipped'] ?? 0,
                        'failed' => $result['failed'] ?? 0,
                        'fetched' => $result['fetched'] ?? 0,
                    ],
                    request: $request
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log sync mahasiswa siakad: ' . $e->getMessage());
            }

            return response()->json([
                'status' => 'success',
                'message' => "Sinkronisasi mahasiswa dari Siakad selesai. Diproses: {$processed} (dibuat: " . ($result['created'] ?? 0) . ", diperbarui: " . ($result['updated'] ?? 0) . "), dilewati: " . ($result['skipped'] ?? 0) . ", gagal: " . ($result['failed'] ?? 0) . ".",
                'data' => $result,
            ]);
        } catch (\App\Services\Siakad\SiakadMahasiswaSyncException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Sync mahasiswa dari siakad gagal: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal melakukan sinkronisasi data mahasiswa dari Siakad.',
            ], 500);
        }
    }
}
