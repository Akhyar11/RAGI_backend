<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\SkalaNilai;
use App\Models\Siakad\Khs;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\KonversiTransferDetail;
use App\Models\Siakad\TahunAkademik;
use App\Services\Siakad\SiakadAkademikService;
use App\Services\Siakad\KrsService;
use App\Services\Siakad\KelasSumberService;
use App\Http\Requests\Siakad\StoreKelasRequest;
use App\Http\Requests\Siakad\UpdateKelasRequest;
use App\Http\Requests\Siakad\StoreAbsensiRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PerkuliahanController extends Controller
{
    protected SiakadAkademikService $akademikService;
    protected KrsService $krsService;

    /**
     * Dosen non-admin hanya boleh melihat mahasiswa bimbingannya
     * atau peserta kelas yang diampunya.
     */
    private function assertDosenBolehLihatMahasiswa($user, int $mahasiswaId): ?\Illuminate\Http\JsonResponse
    {
        $priv = $user && ($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));
        if (!$user || $priv) {
            return null;
        }
        $dosen = Dosen::where('user_id', $user->id)->first();
        if (!$dosen) {
            return null;
        }
        $mhs = Mahasiswa::find($mahasiswaId);
        if (!$mhs) {
            return response()->json(['status' => 'error', 'message' => 'Mahasiswa tidak ditemukan.'], 404);
        }
        $isAdvisee = (int) $mhs->dosen_wali_id === (int) $dosen->id;
        $isPeserta = KrsDetail::whereHas('krs', fn($q) => $q->where('mahasiswa_id', $mahasiswaId))
            ->whereHas('kelas.dosenPengampu', fn($q) => $q->where('dosen_id', $dosen->id))
            ->exists();
        if (!$isAdvisee && !$isPeserta) {
            return response()->json(['status' => 'error', 'message' => 'Anda hanya dapat melihat mahasiswa bimbingan atau peserta kelas Anda.'], 403);
        }
        return null;
    }

    public function __construct(SiakadAkademikService $akademikService, KrsService $krsService)
    {
        $this->akademikService = $akademikService;
        $this->krsService = $krsService;
    }

    public function listKelas(Request $request)
    {
        Gate::authorize('siakad.kelas.read');
        $validatedKelas = $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'mode_penilaian' => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Models\Siakad\TahunAkademik::MODE_PENILAIAN_OPTIONS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $taId = $validatedKelas['tahun_akademik_id'] ?? TahunAkademik::where('is_active', true)->value('id');

        $query = Kelas::with(['mataKuliah', 'ruangan.gedung', 'programStudi', 'programStudis', 'dosenPengampu.dosen', 'parent.mataKuliah', 'children', 'rombels.programStudi'])
            ->withCount(['krsDetails', 'krsDetails as krs_details_aktif_count' => fn($q) => $q->where('status', 'aktif')])
            ->when($taId, fn($q) => $q->where('tahun_akademik_id', $taId));

        // Jika user adalah dosen, filter jadwal mengajar mereka
        $dosen = $user ? Dosen::where('user_id', $user->id)->first() : null;
        $isPrivKelas = $user && ($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));
        if ($dosen && (!$isPrivKelas || $request->boolean('my_teaching_only'))) {
            $query->whereHas('dosenPengampu', fn($dp) => $dp->where('dosen_id', $dosen->id));
        }

        // Jika user adalah mahasiswa, filter kelas yang diambil
        if ($request->boolean('my_enrolled_only') && $user) {
            $mhs = Mahasiswa::where('user_id', $user->id)->first();
            if ($mhs) {
                $query->whereHas('krsDetails.krs', fn($kq) => $kq->where('mahasiswa_id', $mhs->id));
            }
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('nama_kelas', 'like', "%{$s}%")
                  ->orWhere('kode_kelas', 'like', "%{$s}%")
                  ->orWhereHas('mataKuliah', fn($mq) => $mq->where('nama', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('hari')) {
            $query->where('hari', $request->hari);
        }

        if (isset($validatedKelas['program_studi_id'])) {
            $prodiId = $validatedKelas['program_studi_id'];
            $query->where(function ($q) use ($prodiId) {
                $q->where('program_studi_id', $prodiId)
                  ->orWhereHas('mataKuliah.kurikulum', fn($kq) => $kq->where('program_studi_id', $prodiId))
                  ->orWhereHas('programStudis', fn($pq) => $pq->where('siakad_program_studi.id', $prodiId));
            });
        }

        if ($request->filled('is_gabungan')) {
            $query->where('is_gabungan', $request->boolean('is_gabungan'));
        }

        if ($request->filled('tipe_sesi')) {
            $query->where('tipe_sesi', $request->input('tipe_sesi'));
        }

        if ($request->filled('parent_kelas_id')) {
            $query->where('parent_kelas_id', $request->input('parent_kelas_id'));
        }

        if ($request->filled('rombel_id')) {
            $query->whereHas('rombels', fn($q) => $q->where('siakad_master_kelas.id', $request->input('rombel_id')));
        }

        if (!empty($validatedKelas['mode_penilaian'])) {
            $mode = $validatedKelas['mode_penilaian'];
            $query->whereHas('tahunAkademik', fn($q) => $q->where('mode_penilaian', $mode));
        }

        $perPage = (int) ($validatedKelas['per_page'] ?? 25);
        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
            ]
        ]);
    }

    public function storeKelas(StoreKelasRequest $request)
    {
        $validated = $request->validated();

        // Validasi relasi induk-anak: anak praktik wajib menunjuk induk teori yang valid
        $parent = null;
        if (!empty($validated['parent_kelas_id'])) {
            $parent = Kelas::find($validated['parent_kelas_id']);
            if (!$parent) {
                return response()->json(['status' => 'error', 'message' => 'Kelas induk tidak ditemukan.'], 422);
            }
            if ($parent->parent_kelas_id) {
                return response()->json(['status' => 'error', 'message' => 'Kelas induk tidak boleh berupa kelas anak (maksimal 1 level).'], 422);
            }
            // Teori dan praktik boleh beda MK (mis. "Basis Data" + "Praktikum Basis Data");
            // yang wajib sama hanya periode akademik. Nilai & absensi ikut OBE per kelas masing-masing.
            if ((int) $parent->tahun_akademik_id !== (int) $validated['tahun_akademik_id']) {
                return response()->json(['status' => 'error', 'message' => 'Kelas anak wajib satu periode dengan kelas induknya.'], 422);
            }
        }
        $tipeSesi = $validated['tipe_sesi'] ?? ($parent ? 'praktik' : 'gabungan');
        if ($parent && $tipeSesi !== 'praktik') {
            return response()->json(['status' => 'error', 'message' => 'Kelas anak pecahan praktik wajib bertipe sesi praktik.'], 422);
        }

        // Dosen mengikuti RPS tahun ajaran yang sama, lalu Distribusi Mengajar; isian pengguna hanya dipakai bila keduanya kosong.
        $validated = array_merge($validated, app(KelasSumberService::class)->dosenWajib(
            (int) $validated['mata_kuliah_id'], (int) $validated['tahun_akademik_id'],
            array_merge([(int) $validated['program_studi_id']], ! empty($validated['is_gabungan']) ? $validated['gabungan_program_studi_ids'] ?? [] : []), $validated['rombel_ids']
        ) ?? []);

        return DB::transaction(function () use ($validated, $parent, $tipeSesi) {
            $mk = MataKuliah::find($validated['mata_kuliah_id']);

            $kelas = Kelas::create([
                'mata_kuliah_id' => $validated['mata_kuliah_id'],
                'tahun_akademik_id' => $validated['tahun_akademik_id'],
                'program_studi_id' => $validated['program_studi_id'],
                'ruangan_id' => $validated['ruangan_id'] ?? null,
                'kode_kelas' => $validated['kode_kelas'],
                'nama_kelas' => $validated['nama_kelas'],
                'kapasitas' => $validated['kapasitas'],
                'kuota_krs' => $validated['kuota_krs'],
                'hari' => $validated['hari'],
                'jam_mulai' => $validated['jam_mulai'],
                'jam_selesai' => $validated['jam_selesai'],
                'status' => 'draft',
                'is_gabungan' => $validated['is_gabungan'] ?? false,
                'parent_kelas_id' => $validated['parent_kelas_id'] ?? null,
                'tipe_sesi' => $tipeSesi,
            ]);

            // Prodi peserta kelas gabungan (selalu mencakup homebase)
            $gabunganIds = collect($validated['gabungan_program_studi_ids'] ?? [])
                ->push($validated['program_studi_id'])->unique()->values()->toArray();
            if ($kelas->is_gabungan) {
                $kelas->programStudis()->sync($gabunganIds);
            }

            // Rombel peserta (cth. 24A/24B): anak praktik biasanya 1 rombel, induk teori bisa banyak rombel
            if (!empty($validated['rombel_ids']) && is_array($validated['rombel_ids'])) {
                $kelas->rombels()->sync(array_values(array_unique(array_map('intval', $validated['rombel_ids']))));
            }

            // Dosen Pengampu Utama (yang dilaporkan resmi ke Feeder)
            if (!empty($validated['dosen_id'])) {
                DosenPengampu::create([
                    'kelas_id' => $kelas->id,
                    'dosen_id' => $validated['dosen_id'],
                    'peran' => 'pengampu_utama',
                    'sks_substansi_total' => $validated['sks_dosen'][$validated['dosen_id']] ?? $mk?->total_sks ?? 3,
                    'rencana_tatap_muka' => 16,
                ]);
            }

            // Dosen Team Teaching (Anggota Pengajar Tambahan)
            if (!empty($validated['team_teaching_dosen_ids']) && is_array($validated['team_teaching_dosen_ids'])) {
                foreach ($validated['team_teaching_dosen_ids'] as $ttDosenId) {
                    if ($ttDosenId && $ttDosenId != ($validated['dosen_id'] ?? null)) {
                        DosenPengampu::create([
                            'kelas_id' => $kelas->id,
                            'dosen_id' => $ttDosenId,
                            'peran' => 'co_pengampu',
                            'sks_substansi_total' => $validated['sks_dosen'][$ttDosenId] ?? $mk?->total_sks ?? 3,
                            'rencana_tatap_muka' => 16,
                        ]);
                    }
                }
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Kelas perkuliahan berhasil dibuat dengan tim pengajar terdaftar',
                'data' => $kelas->load(['mataKuliah', 'ruangan', 'dosenPengampu.dosen', 'programStudis', 'parent', 'children', 'rombels'])
            ], 201);
        });
    }

    public function sumberKelas(Request $request, KelasSumberService $sumber)
    {
        Gate::authorize('siakad.kelas.manage');
        $input = $request->validate([
            'tahun_akademik_id' => ['required', 'integer', 'exists:siakad_tahun_akademik,id'],
            'program_studi_id' => ['required', 'integer', 'exists:siakad_program_studi,id'],
            'gabungan_program_studi_ids' => ['nullable', 'array', 'max:20'],
            'gabungan_program_studi_ids.*' => ['integer', 'exists:siakad_program_studi,id'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Sumber pembukaan kelas berhasil dimuat',
            'data' => $sumber->daftar((int) $input['tahun_akademik_id'], (int) $input['program_studi_id'], $input['gabungan_program_studi_ids'] ?? []),
        ]);
    }

    public function showKelas($id)
    {
        $kelas = Kelas::with([
            'mataKuliah.kurikulum.programStudi',
            'tahunAkademik',
            'programStudi',
            'programStudis',
            'ruangan.gedung',
            'dosenPengampu.dosen.programStudi',
            'parent.mataKuliah',
            'children.ruangan',
            'children.dosenPengampu.dosen',
            'children.rombels',
            'rombels.programStudi',
        ])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail kelas perkuliahan berhasil dimuat',
            'data' => $kelas,
        ]);
    }

    public function updateKelas(UpdateKelasRequest $request, $id)
    {
        $kelas = Kelas::findOrFail($id);
        $validated = $request->validated();

        // Validasi relasi induk-anak saat update
        if (array_key_exists('parent_kelas_id', $validated) && !empty($validated['parent_kelas_id'])) {
            if ((int) $validated['parent_kelas_id'] === (int) $kelas->id) {
                return response()->json(['status' => 'error', 'message' => 'Kelas tidak dapat menjadi induk bagi dirinya sendiri.'], 422);
            }
            $parent = Kelas::find($validated['parent_kelas_id']);
            if ($parent && $parent->parent_kelas_id) {
                return response()->json(['status' => 'error', 'message' => 'Kelas induk tidak boleh berupa kelas anak (maksimal 1 level).'], 422);
            }
            if ($parent && (int) $parent->tahun_akademik_id !== (int) $kelas->tahun_akademik_id) {
                return response()->json(['status' => 'error', 'message' => 'Kelas anak wajib satu periode dengan kelas induknya.'], 422);
            }
            if ($kelas->children()->exists()) {
                return response()->json(['status' => 'error', 'message' => 'Kelas induk yang sudah memiliki anak tidak dapat dijadikan anak.'], 422);
            }
        }

        $validated = array_merge($validated, app(KelasSumberService::class)->dosenWajib(
            (int) $kelas->mata_kuliah_id, (int) $kelas->tahun_akademik_id,
            array_merge([(int) $kelas->program_studi_id], ($validated['is_gabungan'] ?? $kelas->is_gabungan)
                ? $validated['gabungan_program_studi_ids'] ?? $kelas->programStudis->modelKeys()
                : []), $validated['rombel_ids']
        ) ?? []);

        return DB::transaction(function () use ($validated, $kelas) {
            $parentId = array_key_exists('parent_kelas_id', $validated) ? $validated['parent_kelas_id'] : $kelas->parent_kelas_id;
            $tipeSesi = $validated['tipe_sesi'] ?? $kelas->tipe_sesi ?? 'gabungan';
            if ($parentId && $tipeSesi === 'gabungan') {
                $tipeSesi = 'praktik';
            }
            $kelas->update([
                'nama_kelas' => $validated['nama_kelas'],
                'ruangan_id' => $validated['ruangan_id'] ?? null,
                'kapasitas' => $validated['kapasitas'],
                'kuota_krs' => $validated['kuota_krs'],
                'hari' => $validated['hari'],
                'jam_mulai' => $validated['jam_mulai'],
                'jam_selesai' => $validated['jam_selesai'],
                'is_gabungan' => $validated['is_gabungan'] ?? $kelas->is_gabungan,
                'parent_kelas_id' => $parentId,
                'tipe_sesi' => $tipeSesi,
            ]);

            if (array_key_exists('rombel_ids', $validated)) {
                $kelas->rombels()->sync(array_values(array_unique(array_map('intval', $validated['rombel_ids'] ?? []))));
            }

            if (array_key_exists('gabungan_program_studi_ids', $validated)) {
                if ($kelas->is_gabungan) {
                    $ids = collect($validated['gabungan_program_studi_ids'] ?? [])
                        ->push($kelas->program_studi_id)->unique()->values()->toArray();
                    $kelas->programStudis()->sync($ids);
                } else {
                    $kelas->programStudis()->detach();
                }
            }

            if (array_key_exists('dosen_id', $validated) || array_key_exists('team_teaching_dosen_ids', $validated)) {
                DosenPengampu::where('kelas_id', $kelas->id)->delete();
                $mk = $kelas->mataKuliah;

                if (!empty($validated['dosen_id'])) {
                    DosenPengampu::create([
                        'kelas_id' => $kelas->id,
                        'dosen_id' => $validated['dosen_id'],
                        'peran' => 'pengampu_utama',
                        'sks_substansi_total' => $validated['sks_dosen'][$validated['dosen_id']] ?? $mk?->total_sks ?? 3,
                        'rencana_tatap_muka' => 16,
                    ]);
                }

                if (!empty($validated['team_teaching_dosen_ids']) && is_array($validated['team_teaching_dosen_ids'])) {
                    foreach ($validated['team_teaching_dosen_ids'] as $ttDosenId) {
                        if ($ttDosenId && $ttDosenId != ($validated['dosen_id'] ?? null)) {
                            DosenPengampu::create([
                                'kelas_id' => $kelas->id,
                                'dosen_id' => $ttDosenId,
                                'peran' => 'co_pengampu',
                                'sks_substansi_total' => $validated['sks_dosen'][$ttDosenId] ?? $mk?->total_sks ?? 3,
                                'rencana_tatap_muka' => 16,
                            ]);
                        }
                    }
                }
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Kelas perkuliahan berhasil diperbarui',
                'data' => $kelas->load(['mataKuliah', 'ruangan', 'dosenPengampu.dosen'])
            ]);
        });
    }

    public function destroyKelas($id)
    {
        $kelas = Kelas::findOrFail($id);
        $kelas->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Kelas perkuliahan berhasil dihapus'
        ]);
    }

    // --- KRS LIST & FILTER ---
    public function listKrs(Request $request)
    {
        $user = $request->user();
        $query = Krs::with([
            'mahasiswa.programStudi',
            'mahasiswa.dosenWali',
            'dosenPembimbing',
            'tahunAkademik',
            'krsDetails.kelas.mataKuliah',
            'krsDetails.kelas.ruangan',
            'krsDetails.kelas.dosenPengampu.dosen',
            'krsDetails.nilaiMahasiswa',
            // KRS historis (hasil sync PDDIKTI) berbasis mata kuliah, tanpa kelas jadwal.
            'krsDetails.mataKuliah',
            'krsDetails.masterKelas',
        ]);

        // Cek jika login sebagai Mahasiswa: bypass hanya dengan permission SIAKAD eksplisit
        // (tanpa isAdmin(), agar role admin non-SIAKAD seperti admin_lppm tetap ter-scope).
        $mhs = $user ? Mahasiswa::where('user_id', $user->id)->first() : null;
        $canBypassMahasiswaScope = $user && (
            $user->isSuperAdmin()
            || $user->hasPermission('siakad.mahasiswa.manage')
            || $user->hasPermission('siakad.krs.approve')
        );
        if ($mhs && !$canBypassMahasiswaScope) {
            $query->where('mahasiswa_id', $mhs->id);
        }

        // Detail satu KRS (halaman detail terpisah); tetap melewati pembatasan akses di atas.
        if ($request->filled('id')) {
            $query->where('id', $request->integer('id'));
        }

        // Cek jika login sebagai Dosen Wali
        $dosen = $user ? Dosen::where('user_id', $user->id)->first() : null;
        $isDosenMurni = $dosen && !($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));
        if ($isDosenMurni && $request->boolean('advisees_only')) {
            $query->whereHas('mahasiswa', fn($mq) => $mq->where('dosen_wali_id', $dosen->id));
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->whereHas('mahasiswa', fn($mq) => 
                $mq->where('nama_lengkap', 'like', "%{$s}%")
                   ->orWhere('nim', 'like', "%{$s}%")
                   ->orWhereHas('dosenWali', fn($dq) => $dq->where('nama_lengkap', 'like', "%{$s}%"))
            );
        }

        if ($request->filled('mahasiswa_id') && (!$mhs || $canBypassMahasiswaScope)) {
            $query->where('mahasiswa_id', $request->mahasiswa_id);
        }

        if ($request->filled('program_studi_id')) {
            $query->whereHas('mahasiswa', fn($mq) => $mq->where('program_studi_id', $request->program_studi_id));
        }

        if ($request->filled('angkatan')) {
            $query->whereHas('mahasiswa', fn($mq) => $mq->where('angkatan', $request->angkatan));
        }

        if ($request->filled('tahun_akademik_id')) {
            $query->where('tahun_akademik_id', $request->tahun_akademik_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('sks_min')) {
            $query->where('total_sks_diambil', '>=', $request->integer('sks_min'));
        }
        if ($request->filled('sks_max')) {
            $query->where('total_sks_diambil', '<=', $request->integer('sks_max'));
        }

        if ($request->filled('status_spp')) {
            if ($request->status_spp === 'lunas') {
                $query->where('locked_by_keuangan', false);
            } elseif ($request->status_spp === 'belum_lunas') {
                $query->where('locked_by_keuangan', true);
            }
        }

        // Filter khusus mahasiswa konversi / transfer yang memerlukan review DPA
        if ($request->boolean('only_konversi')) {
            $query->whereHas('mahasiswa', function ($mq) {
                $mq->whereNotNull('konversi_id')
                   ->orWhereHas('konversiTransfer');
            });
        }

        $sortBy = in_array($request->input('sort_by'), ['created_at', 'total_sks_diambil', 'status', 'tahun_akademik_id'], true)
            ? $request->input('sort_by')
            : 'created_at';
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        $data = $query->orderBy($sortBy, $sortOrder)->paginate(min(100, $request->integer('per_page', 25)));

        return response()->json([
            'status' => 'success',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ]
        ]);
    }

    public function bulkApproveKrs(Request $request)
    {
        $request->validate([
            'krs_ids' => 'required|array|min:1',
            'krs_ids.*' => 'exists:siakad_krs,id',
        ]);

        $user = $request->user();
        $dosen = Dosen::where('user_id', $user?->id)->first();
        $isPrivileged = $user && ($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));

        $approvedCount = 0;
        $skippedCount = 0;

        $krsList = Krs::with('mahasiswa')->whereIn('id', $request->krs_ids)->get();

        foreach ($krsList as $krs) {
            if ($krs->locked_by_keuangan || $krs->status !== 'diajukan') {
                $skippedCount++;
                continue;
            }
            if (!$isPrivileged) {
                if (!$dosen || (int) $krs->mahasiswa?->dosen_wali_id !== (int) $dosen->id) {
                    $skippedCount++;
                    continue;
                }
            }
            $krs->status = 'disetujui';
            $krs->disetujui_oleh = $dosen?->id ?? $krs->disetujui_oleh;
            $krs->disetujui_at = now();
            $krs->save();
            $approvedCount++;
        }

        return response()->json([
            'status' => 'success',
            'message' => "Berhasil menyetujui {$approvedCount} KRS mahasiswa." . ($skippedCount > 0 ? " ({$skippedCount} KRS dilewati karena belum lunas SPP SIKEU)." : ""),
            'data' => [
                'approved_count' => $approvedCount,
                'skipped_count' => $skippedCount,
            ]
        ]);
    }

    public const STATUS_KRS_LENGKAP = 'lengkap';
    public const STATUS_KRS_ADA_BELUM = 'ada_belum';

    public const STATUS_KEUANGAN_ADA_TERKUNCI = 'ada_terkunci';
    public const STATUS_KEUANGAN_LUNAS = 'lunas';

    public const PROGRES_KRS_TINGGI = 'tinggi';
    public const PROGRES_KRS_SEDANG = 'sedang';
    public const PROGRES_KRS_RENDAH = 'rendah';
    public const PROGRES_KRS_TINGGI_MIN = 80;
    public const PROGRES_KRS_SEDANG_MIN = 50;

    /**
     * Monitoring & Rekapitulasi Progres Pengisian KRS BAAK per Program Studi
     */
    public function monitoringKrsProdi(Request $request)
    {
        Gate::authorize('siakad.krs.read');

        $user = $request->user();
        abort_unless($user, 401);

        $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'status_krs' => ['nullable', 'string', \Illuminate\Validation\Rule::in([self::STATUS_KRS_LENGKAP, self::STATUS_KRS_ADA_BELUM])],
            'status_keuangan' => ['nullable', 'string', \Illuminate\Validation\Rule::in([self::STATUS_KEUANGAN_ADA_TERKUNCI, self::STATUS_KEUANGAN_LUNAS])],
            'progres_krs' => ['nullable', 'string', \Illuminate\Validation\Rule::in([self::PROGRES_KRS_TINGGI, self::PROGRES_KRS_SEDANG, self::PROGRES_KRS_RENDAH])],
            'sort_by' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['nama_prodi', 'kode_prodi', 'total_mahasiswa_aktif', 'sudah_krs', 'mahasiswa_ber_krs', 'jumlah_krs', 'total_sks', 'rata_sks', 'jumlah_mk', 'disetujui', 'belum_krs', 'terkunci_keuangan', 'persentase_krs'])],
            'sort_order' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $taId = $request->input('tahun_akademik_id') ?? TahunAkademik::where('is_active', true)->value('id');
        $tahunAkademik = $taId ? TahunAkademik::find($taId) : null;
        abort_if(!$tahunAkademik, 404, 'Tahun akademik tidak ditemukan.');

        $prodiQuery = \App\Models\Spmb\MasterProgramStudi::with('fakultas')
            ->where('is_active', true);

        // RBAC Scoping: fail-closed jika non-superadmin
        if (!$user->isSuperAdmin()) {
            $allowedProdiIds = $user->getSiakadProdiIds();
            abort_if($allowedProdiIds->isEmpty(), 403, 'Anda tidak memiliki penugasan program studi aktif.');
            $prodiQuery->whereIn('id', $allowedProdiIds);
        }

        if ($request->filled('program_studi_id')) {
            $prodiQuery->where('id', $request->program_studi_id);
        }

        $prodis = $prodiQuery->orderBy('nama')->get();

        $prodiIds = $prodis->pluck('id')->all();
        // Pembanding "mahasiswa aktif" dan "belum KRS" hanya bermakna pada periode berjalan;
        // untuk periode lampau status aktif saat ini tidak mencerminkan cakupan saat itu.
        $periodeBerjalan = (bool) $tahunAkademik->is_active;

        // Rekap KRS periode ini dari SEMUA mahasiswa ber-KRS (bukan hanya yang aktif sekarang).
        $krsAgg = DB::table('siakad_krs as k')
            ->join('siakad_mahasiswa as m', 'm.id', '=', 'k.mahasiswa_id')
            ->whereNull('k.deleted_at')
            ->where('k.tahun_akademik_id', $taId)
            ->whereIn('m.program_studi_id', $prodiIds)
            ->groupBy('m.program_studi_id')
            ->selectRaw(
                "m.program_studi_id as pid,
                 COUNT(*) as jumlah_krs,
                 COUNT(DISTINCT k.mahasiswa_id) as mhs_krs,
                 COALESCE(SUM(k.total_sks_diambil), 0) as total_sks,
                 SUM(k.status = 'draft') as draft,
                 SUM(k.status = 'diajukan') as diajukan,
                 SUM(k.status = 'disetujui') as disetujui,
                 SUM(k.status = 'dikunci') as dikunci,
                 SUM(k.locked_by_keuangan = 1) as terkunci_keuangan"
            )
            ->get()
            ->keyBy('pid');

        // Jumlah mata kuliah berbeda yang dibuka (KRS historis lewat mata_kuliah_id, KRS lama lewat kelas).
        $mkAgg = DB::table('siakad_krs_detail as d')
            ->join('siakad_krs as k', 'k.id', '=', 'd.krs_id')
            ->join('siakad_mahasiswa as m', 'm.id', '=', 'k.mahasiswa_id')
            ->leftJoin('siakad_jadwal_kelas as kl', 'kl.id', '=', 'd.kelas_id')
            ->whereNull('k.deleted_at')
            ->where('k.tahun_akademik_id', $taId)
            ->whereIn('m.program_studi_id', $prodiIds)
            ->groupBy('m.program_studi_id')
            ->selectRaw('m.program_studi_id as pid, COUNT(DISTINCT COALESCE(d.mata_kuliah_id, kl.mata_kuliah_id)) as jumlah_mk')
            ->pluck('jumlah_mk', 'pid');

        $aktifAgg = collect();
        $belumAgg = collect();
        if ($periodeBerjalan) {
            $aktifAgg = Mahasiswa::whereIn('program_studi_id', $prodiIds)
                ->where('status', \App\Models\Siakad\MahasiswaStatus::AKTIF)
                ->groupBy('program_studi_id')
                ->selectRaw('program_studi_id as pid, COUNT(*) as c')
                ->pluck('c', 'pid');
            $belumAgg = Mahasiswa::whereIn('program_studi_id', $prodiIds)
                ->where('status', \App\Models\Siakad\MahasiswaStatus::AKTIF)
                ->whereNotExists(function ($q) use ($taId) {
                    $q->select(DB::raw(1))
                        ->from('siakad_krs as kx')
                        ->whereColumn('kx.mahasiswa_id', 'siakad_mahasiswa.id')
                        ->where('kx.tahun_akademik_id', $taId)
                        ->whereNull('kx.deleted_at');
                })
                ->groupBy('program_studi_id')
                ->selectRaw('program_studi_id as pid, COUNT(*) as c')
                ->pluck('c', 'pid');
        }

        $rekapProdi = [];

        foreach ($prodis as $prodi) {
            $a = $krsAgg->get($prodi->id);
            $mhsKrs = (int) ($a->mhs_krs ?? 0);
            $jumlahKrs = (int) ($a->jumlah_krs ?? 0);
            $totalSks = (int) ($a->total_sks ?? 0);
            $terkunciKeuanganCount = (int) ($a->terkunci_keuangan ?? 0);

            $mhsAktifCount = $periodeBerjalan ? (int) $aktifAgg->get($prodi->id, 0) : null;
            $belumKrsCount = $periodeBerjalan ? (int) $belumAgg->get($prodi->id, 0) : null;
            $persentaseKrs = $periodeBerjalan && $mhsAktifCount > 0
                ? round((($mhsAktifCount - $belumKrsCount) / $mhsAktifCount) * 100, 1)
                : null;
            $persentaseDisetujui = $periodeBerjalan && $mhsAktifCount > 0
                ? round(((int) ($a->disetujui ?? 0) / $mhsAktifCount) * 100, 1)
                : null;

            // Filter berbasis pembanding mahasiswa aktif hanya berlaku pada periode berjalan.
            if ($periodeBerjalan) {
                if ($request->input('status_krs') === self::STATUS_KRS_LENGKAP && $belumKrsCount > 0) {
                    continue;
                }
                if ($request->input('status_krs') === self::STATUS_KRS_ADA_BELUM && $belumKrsCount === 0) {
                    continue;
                }
                if ($request->input('progres_krs') === self::PROGRES_KRS_TINGGI && $persentaseKrs < self::PROGRES_KRS_TINGGI_MIN) {
                    continue;
                }
                if ($request->input('progres_krs') === self::PROGRES_KRS_SEDANG && ($persentaseKrs < self::PROGRES_KRS_SEDANG_MIN || $persentaseKrs >= self::PROGRES_KRS_TINGGI_MIN)) {
                    continue;
                }
                if ($request->input('progres_krs') === self::PROGRES_KRS_RENDAH && $persentaseKrs >= self::PROGRES_KRS_SEDANG_MIN) {
                    continue;
                }
            }

            if ($request->input('status_keuangan') === self::STATUS_KEUANGAN_ADA_TERKUNCI && $terkunciKeuanganCount === 0) {
                continue;
            }
            if ($request->input('status_keuangan') === self::STATUS_KEUANGAN_LUNAS && $terkunciKeuanganCount > 0) {
                continue;
            }

            $rekapProdi[] = [
                'prodi_id' => $prodi->id,
                'kode_prodi' => $prodi->kode_prodi,
                'nama_prodi' => $prodi->nama,
                'jenjang' => $prodi->jenjang,
                'fakultas' => $prodi->fakultas?->nama ?? '-',
                'mahasiswa_ber_krs' => $mhsKrs,
                'jumlah_krs' => $jumlahKrs,
                'total_sks' => $totalSks,
                'rata_sks' => $mhsKrs > 0 ? round($totalSks / $mhsKrs, 1) : 0,
                'jumlah_mk' => (int) $mkAgg->get($prodi->id, 0),
                'draft' => (int) ($a->draft ?? 0),
                'diajukan' => (int) ($a->diajukan ?? 0),
                'disetujui' => (int) ($a->disetujui ?? 0),
                'dikunci' => (int) ($a->dikunci ?? 0),
                'terkunci_keuangan' => $terkunciKeuanganCount,
                // Hanya periode berjalan; null untuk periode lampau.
                'total_mahasiswa_aktif' => $mhsAktifCount,
                'sudah_krs' => $mhsKrs,
                'belum_krs' => $belumKrsCount,
                'persentase_krs' => $persentaseKrs,
                'persentase_disetujui' => $persentaseDisetujui,
            ];
        }

        // Summary konsisten dihitung dari data hasil filter
        $col = collect($rekapProdi);
        $totalSemuaMahasiswa = $periodeBerjalan ? (int) $col->sum('total_mahasiswa_aktif') : null;
        $totalSemuaSudahKrs = (int) $col->sum('mahasiswa_ber_krs');
        $totalSemuaDisetujui = (int) $col->sum('disetujui');
        $totalSemuaDiajukan = (int) $col->sum('diajukan');
        $totalSemuaDraft = (int) $col->sum('draft');
        $totalSemuaDikunci = (int) $col->sum('dikunci');
        $totalSemuaBelumKrs = $periodeBerjalan ? (int) $col->sum('belum_krs') : null;
        $totalSemuaTerkunciKeuangan = (int) $col->sum('terkunci_keuangan');
        $totalSemuaKrs = (int) $col->sum('jumlah_krs');
        $totalSemuaSks = (int) $col->sum('total_sks');

        $overallPersentaseKrs = $periodeBerjalan && $totalSemuaMahasiswa > 0
            ? round((($totalSemuaMahasiswa - $totalSemuaBelumKrs) / $totalSemuaMahasiswa) * 100, 1)
            : null;
        $overallPersentaseDisetujui = $periodeBerjalan && $totalSemuaMahasiswa > 0
            ? round(($totalSemuaDisetujui / $totalSemuaMahasiswa) * 100, 1)
            : null;

        // Sorting sebelum array_slice
        $sortOrder = $request->input('sort_order') === 'desc' ? 'desc' : 'asc';
        $sortBy = $request->input('sort_by', 'nama_prodi');
        $rekapProdi = collect($rekapProdi)
            ->sortBy($sortBy, SORT_REGULAR, $sortOrder === 'desc')
            ->values()
            ->all();

        // Safe pagination
        $totalFiltered = count($rekapProdi);
        $perPage = max(1, min(100, $request->integer('per_page', $request->integer('limit', 15))));
        $page = max(1, $request->integer('page', 1));
        $offset = ($page - 1) * $perPage;
        $paginatedProdi = array_slice($rekapProdi, $offset, $perPage);
        $lastPage = max(1, (int) ceil($totalFiltered / $perPage));

        return response()->json([
            'status' => 'success',
            'message' => 'Data monitoring KRS berhasil dimuat',
            'data' => [
                'tahun_akademik' => $tahunAkademik,
                'summary' => [
                    'total_mahasiswa_aktif' => $totalSemuaMahasiswa,
                    'total_sudah_krs' => $totalSemuaSudahKrs,
                    'total_disetujui' => $totalSemuaDisetujui,
                    'total_diajukan' => $totalSemuaDiajukan,
                    'total_draft' => $totalSemuaDraft,
                    'total_belum_krs' => $totalSemuaBelumKrs,
                    'total_terkunci_keuangan' => $totalSemuaTerkunciKeuangan,
                    'periode_berjalan' => $periodeBerjalan,
                    'total_krs' => $totalSemuaKrs,
                    'total_dikunci' => $totalSemuaDikunci,
                    'total_sks' => $totalSemuaSks,
                    'rata_sks' => $totalSemuaSudahKrs > 0 ? round($totalSemuaSks / $totalSemuaSudahKrs, 1) : 0,
                    'persentase_krs' => $overallPersentaseKrs,
                    'persentase_disetujui' => $overallPersentaseDisetujui,
                ],
                'prodi' => $paginatedProdi,
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $totalFiltered,
                    'last_page' => $lastPage,
                ],
            ],
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalFiltered,
                'last_page' => $lastPage,
            ],
        ]);
    }

    /**
     * Daftar mahasiswa aktif beserta status KRS pada satu periode, untuk menjawab
     * "siapa yang belum mengambil KRS". Pembatasan prodi sama dengan monitoring rekap.
     */
    public function monitoringKrsMahasiswa(Request $request)
    {
        Gate::authorize('siakad.krs.read');

        $user = $request->user();
        abort_unless($user, 401);

        $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'status_krs' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['belum', 'sudah', 'draft', 'diajukan', 'disetujui', 'dikunci'])],
            'angkatan' => ['nullable', 'string', 'max:10'],
            'search' => ['nullable', 'string', 'max:100'],
            'terkunci_keuangan' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['ya', 'tidak'])],
            'sks_min' => ['nullable', 'integer', 'min:0'],
            'sks_max' => ['nullable', 'integer', 'min:0'],
            'sort_by' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['nim', 'nama_lengkap', 'angkatan', 'krs_sks'])],
            'sort_order' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tahunAkademik = $this->resolveMonitoringTahunAkademik($request);
        $allowedProdiIds = $this->resolveMonitoringProdiScope($user);

        $query = Mahasiswa::query()
            ->with(['programStudi:id,nama,jenjang', 'dosenWali:id,nama_lengkap'])
            ->leftJoin('siakad_krs as k', function ($j) use ($tahunAkademik) {
                $j->on('k.mahasiswa_id', '=', 'siakad_mahasiswa.id')
                    ->where('k.tahun_akademik_id', $tahunAkademik->id)
                    ->whereNull('k.deleted_at');
            })
            ->select('siakad_mahasiswa.*')
            ->addSelect([
                'k.id as krs_id',
                'k.status as krs_status',
                'k.total_sks_diambil as krs_sks',
                'k.locked_by_keuangan as krs_locked',
                DB::raw('(select count(*) from siakad_krs_detail d where d.krs_id = k.id) as krs_jumlah_mk'),
            ]);

        // Periode berjalan: populasi = mahasiswa aktif (agar yang belum mengisi terlihat).
        // Periode lampau: populasi = mahasiswa yang punya KRS pada periode itu, apa pun status sekarang.
        if ($tahunAkademik->is_active) {
            $query->where('siakad_mahasiswa.status', \App\Models\Siakad\MahasiswaStatus::AKTIF);
        } else {
            $query->whereNotNull('k.id');
        }

        if ($allowedProdiIds !== null) {
            $query->whereIn('siakad_mahasiswa.program_studi_id', $allowedProdiIds);
        }
        if ($request->filled('program_studi_id')) {
            $query->where('siakad_mahasiswa.program_studi_id', $request->integer('program_studi_id'));
        }
        if ($request->filled('angkatan')) {
            $query->where('siakad_mahasiswa.angkatan', $request->input('angkatan'));
        }
        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('siakad_mahasiswa.nama_lengkap', 'like', "%{$term}%")
                    ->orWhere('siakad_mahasiswa.nim', 'like', "%{$term}%")
                    ->orWhereHas('dosenWali', fn ($dq) => $dq->where('nama_lengkap', 'like', "%{$term}%"));
            });
        }
        if ($request->input('terkunci_keuangan') === 'ya') {
            $query->where('k.locked_by_keuangan', true);
        } elseif ($request->input('terkunci_keuangan') === 'tidak') {
            $query->where(fn ($q) => $q->whereNull('k.id')->orWhere('k.locked_by_keuangan', false));
        }
        if ($request->filled('sks_min')) {
            $query->where('k.total_sks_diambil', '>=', $request->integer('sks_min'));
        }
        if ($request->filled('sks_max')) {
            $query->where('k.total_sks_diambil', '<=', $request->integer('sks_max'));
        }

        $statusKrs = $request->input('status_krs');
        if ($statusKrs === 'belum') {
            $query->whereNull('k.id');
        } elseif ($statusKrs === 'sudah') {
            $query->whereNotNull('k.id');
        } elseif ($statusKrs) {
            $query->where('k.status', $statusKrs);
        }

        $sortBy = $request->input('sort_by', 'nim');
        $sortColumn = $sortBy === 'krs_sks' ? 'k.total_sks_diambil' : "siakad_mahasiswa.{$sortBy}";
        $sortOrder = $request->input('sort_order') === 'desc' ? 'desc' : 'asc';

        $paginator = $query->orderBy($sortColumn, $sortOrder)
            ->paginate(min(100, $request->integer('per_page', 15)));

        $rows = collect($paginator->items())->map(fn ($m) => [
            'id' => $m->id,
            'nim' => $m->nim,
            'nama_lengkap' => $m->nama_lengkap,
            'angkatan' => $m->angkatan,
            'program_studi' => $m->programStudi ? ['id' => $m->programStudi->id, 'nama' => $m->programStudi->nama, 'jenjang' => $m->programStudi->jenjang] : null,
            'dosen_wali' => $m->dosenWali?->nama_lengkap,
            'semester_ke' => $this->hitungSemesterKe($m->angkatan, $tahunAkademik),
            'krs_id' => $m->krs_id,
            'krs_status' => $m->krs_status,
            'krs_sks' => $m->krs_id ? (int) $m->krs_sks : 0,
            'krs_jumlah_mk' => $m->krs_id ? (int) $m->krs_jumlah_mk : 0,
            'terkunci_keuangan' => (bool) $m->krs_locked,
        ])->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar mahasiswa monitoring KRS berhasil dimuat',
            'data' => [
                'tahun_akademik' => $tahunAkademik,
                'periode_berjalan' => (bool) $tahunAkademik->is_active,
                'items' => $rows,
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    /**
     * Rincian satu mahasiswa: mata kuliah yang sudah diambil pada periode, serta mata kuliah
     * kurikulumnya yang belum diambil (semester berjalan dan yang tertinggal). Acuan "seharusnya"
     * diturunkan dari kurikulum prodi sehingga bersifat perkiraan.
     */
    public function monitoringKrsMahasiswaDetail(Request $request, $mahasiswaId)
    {
        Gate::authorize('siakad.krs.read');

        $user = $request->user();
        abort_unless($user, 401);

        $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
        ]);

        $tahunAkademik = $this->resolveMonitoringTahunAkademik($request);
        $allowedProdiIds = $this->resolveMonitoringProdiScope($user);

        $mhs = Mahasiswa::with(['programStudi:id,nama,jenjang', 'dosenWali:id,nama_lengkap'])->findOrFail($mahasiswaId);
        abort_if($allowedProdiIds !== null && !in_array((int) $mhs->program_studi_id, array_map('intval', $allowedProdiIds), true), 403, 'Mahasiswa di luar program studi yang ditugaskan.');

        $semesterKe = $this->hitungSemesterKe($mhs->angkatan, $tahunAkademik);

        // Seluruh mata kuliah yang pernah diambil mahasiswa (semua periode) beserta periode asalnya.
        $diambil = DB::table('siakad_krs_detail as d')
            ->join('siakad_krs as k', 'k.id', '=', 'd.krs_id')
            ->leftJoin('siakad_jadwal_kelas as kl', 'kl.id', '=', 'd.kelas_id')
            ->join('siakad_mata_kuliah as mk', 'mk.id', '=', DB::raw('COALESCE(d.mata_kuliah_id, kl.mata_kuliah_id)'))
            ->whereNull('k.deleted_at')
            ->where('k.mahasiswa_id', $mhs->id)
            ->select('mk.id', 'mk.kode_mk', 'mk.nama', 'mk.total_sks', 'mk.semester_anjuran', 'mk.kategori', 'mk.kurikulum_id', 'k.tahun_akademik_id', 'k.status as krs_status')
            ->get();

        $periodeIni = $diambil->where('tahun_akademik_id', $tahunAkademik->id)->unique('id')->values();
        $pernahIds = $diambil->pluck('id')->unique()->all();

        // Kurikulum mahasiswa: yang paling banyak dipakai pada KRS-nya; cadangan kurikulum prodi terbaru yang berlaku.
        $kurikulumId = $diambil->groupBy('kurikulum_id')->map->count()->sortDesc()->keys()->first();
        if (!$kurikulumId) {
            $kurikulumId = DB::table('siakad_kurikulum')
                ->where('program_studi_id', $mhs->program_studi_id)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->orderByRaw('CASE WHEN tahun_berlaku <= ? THEN 0 ELSE 1 END', [(int) $mhs->angkatan])
                ->orderByDesc('tahun_berlaku')
                ->value('id');
        }

        $belum = collect();
        if ($kurikulumId) {
            $belum = DB::table('siakad_mata_kuliah')
                ->where('kurikulum_id', $kurikulumId)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->whereNotNull('semester_anjuran')
                ->where('semester_anjuran', '<=', $semesterKe)
                ->whereNotIn('id', $pernahIds ?: [0])
                ->orderBy('semester_anjuran')
                ->orderBy('kode_mk')
                ->get(['id', 'kode_mk', 'nama', 'total_sks', 'semester_anjuran', 'kategori'])
                ->map(fn ($mk) => [
                    'id' => $mk->id,
                    'kode_mk' => $mk->kode_mk,
                    'nama' => $mk->nama,
                    'total_sks' => (int) $mk->total_sks,
                    'semester_anjuran' => (int) $mk->semester_anjuran,
                    'kategori' => $mk->kategori,
                    'jenis' => (int) $mk->semester_anjuran === $semesterKe ? 'semester_ini' : 'tertinggal',
                ]);
        }

        $krs = Krs::where('mahasiswa_id', $mhs->id)->where('tahun_akademik_id', $tahunAkademik->id)->first();

        return response()->json([
            'status' => 'success',
            'message' => 'Rincian monitoring KRS mahasiswa berhasil dimuat',
            'data' => [
                'tahun_akademik' => $tahunAkademik,
                'mahasiswa' => [
                    'id' => $mhs->id,
                    'nim' => $mhs->nim,
                    'nama_lengkap' => $mhs->nama_lengkap,
                    'angkatan' => $mhs->angkatan,
                    'program_studi' => $mhs->programStudi,
                    'dosen_wali' => $mhs->dosenWali?->nama_lengkap,
                ],
                'semester_ke' => $semesterKe,
                'krs' => $krs ? [
                    'id' => $krs->id,
                    'status' => $krs->status,
                    'total_sks_diambil' => (int) $krs->total_sks_diambil,
                    'terkunci_keuangan' => (bool) $krs->locked_by_keuangan,
                ] : null,
                'sudah_diambil' => $periodeIni->map(fn ($mk) => [
                    'id' => $mk->id,
                    'kode_mk' => $mk->kode_mk,
                    'nama' => $mk->nama,
                    'total_sks' => (int) $mk->total_sks,
                    'semester_anjuran' => $mk->semester_anjuran !== null ? (int) $mk->semester_anjuran : null,
                    'kategori' => $mk->kategori,
                ])->values(),
                'belum_diambil' => $belum->values(),
                'kurikulum_id' => $kurikulumId,
            ],
        ]);
    }

    private function resolveMonitoringTahunAkademik(Request $request): TahunAkademik
    {
        $taId = $request->input('tahun_akademik_id') ?? TahunAkademik::where('is_active', true)->value('id');
        $tahunAkademik = $taId ? TahunAkademik::find($taId) : null;
        abort_if(!$tahunAkademik, 404, 'Tahun akademik tidak ditemukan.');

        return $tahunAkademik;
    }

    /** Null = tanpa pembatasan (superadmin); selain itu daftar id prodi yang boleh diakses (fail-closed). */
    private function resolveMonitoringProdiScope($user): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }
        $allowed = $user->getSiakadProdiIds();
        abort_if($allowed->isEmpty(), 403, 'Anda tidak memiliki penugasan program studi aktif.');

        return $allowed->all();
    }

    /** Semester ke-N mahasiswa pada periode: kode periode "TTTTS" (S=1 ganjil, 2 genap, 3 pendek). */
    private function hitungSemesterKe($angkatan, TahunAkademik $ta): int
    {
        $tahun = (int) substr((string) $ta->kode, 0, 4);
        $jenis = (int) substr((string) $ta->kode, 4, 1);
        if (!$tahun || !$angkatan) {
            return 1;
        }
        $n = ($tahun - (int) $angkatan) * 2 + ($jenis === 1 ? 1 : 2);

        return max(1, $n);
    }

    // --- PENGAMBILAN KRS MAHASISWA & MAHASISWA TRANSFER ---
    public function getActiveKrs(Request $request)
    {
        $user = $request->user();
        $mhs = Mahasiswa::with(['programStudi', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui'])
            ->where('user_id', $user?->id)
            ->first();

        if (!$mhs && $request->filled('mahasiswa_id')) {
            $mhs = Mahasiswa::with(['programStudi', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui'])
                ->find($request->mahasiswa_id);
        }

        if (!$mhs) {
            return response()->json(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }

        $taId = $request->query('tahun_akademik_id');
        $ta = $taId ? TahunAkademik::find($taId) : TahunAkademik::where('is_active', true)->first();
        if (!$ta) {
            return response()->json(['status' => 'error', 'message' => 'Tahun akademik aktif belum ditetapkan.'], 422);
        }

        // Cari atau buat draf KRS semester terpilih
        $krs = Krs::with([
            'tahunAkademik',
            'dosenPembimbing',
            'krsDetails.kelas.mataKuliah',
            'krsDetails.kelas.ruangan',
            'krsDetails.kelas.dosenPengampu.dosen'
        ])
        ->firstOrCreate(
            ['mahasiswa_id' => $mhs->id, 'tahun_akademik_id' => $ta?->id ?? 1],
            ['status' => 'draft', 'total_sks_diambil' => 0, 'locked_by_keuangan' => false]
        );

        // Evaluasi sinkronisasi penguncian keuangan riil vs dispensasi
        $hasUnpaidBills = \App\Models\Sikeu\TagihanMahasiswa::where('mahasiswa_id', $mhs->id)
            ->whereIn('status', ['belum_bayar', 'sebagian'])
            ->exists();

        $hasApprovedKrsDispensasi = false;
        if ($hasUnpaidBills) {
            $hasApprovedKrsDispensasi = \App\Models\Sikeu\DispensasiTagihan::where('mahasiswa_id', $mhs->id)
                ->where('status', 'approved')
                ->where('allow_krs', true)
                ->whereHas('tagihan', fn($q) => $q->whereIn('status', ['belum_bayar', 'sebagian', 'dispensasi']))
                ->exists();
        }

        $shouldLock = $hasUnpaidBills && !$hasApprovedKrsDispensasi;
        if ((bool)$krs->locked_by_keuangan !== $shouldLock) {
            $krs->locked_by_keuangan = $shouldLock;
            $krs->save();
        }

        // Hitung nilai IPK, IPS, dan Total SKS Lulus riil
        $transkripNilai = NilaiMahasiswa::with(['krsDetail.kelas.mataKuliah', 'krsDetail.mataKuliah'])
            ->whereHas('krsDetail.krs', fn($q) => $q->where('mahasiswa_id', $mhs->id))
            ->where('is_final', true)
            ->get();

        $totalSksLulus = 0;
        $totalMutu = 0;

        if ($mhs->konversiTransfer && $mhs->konversiTransfer->status === 'disetujui' && $mhs->konversiTransfer->details) {
            foreach ($mhs->konversiTransfer->details as $konv) {
                if (($konv->status ?? 'diakui') === 'ditolak') {
                    continue;
                }
                $mk = $konv->mataKuliahDiakui;
                $sks = $mk ? $mk->total_sks : $konv->sks_asal;
                $huruf = strtoupper(trim((string) $konv->nilai_huruf_asal));
                $mutu = match ($huruf) {
                    'A' => 4.00,
                    'A-' => 3.75,
                    'B+' => 3.25,
                    'B' => 3.00,
                    'B-' => 2.75,
                    'C+' => 2.25,
                    'C' => 2.00,
                    'D' => 1.00,
                    'E' => 0.00,
                    default => 0.00,
                };

                // Hanya MK lulus (bukan D/E) yang menambah SKS lulus, tapi mutu tetap dihitung proporsional
                if ($huruf !== 'D' && $huruf !== 'E' && $huruf !== '') {
                    $totalSksLulus += $sks;
                    $totalMutu += ($mutu * $sks);
                }
            }
        }

        foreach ($transkripNilai as $tn) {
            $sks = $tn->krsDetail?->mata_kuliah_efektif?->total_sks ?? 3;
            $mutu = (float) $tn->bobot_mutu;
            if ($tn->nilai_huruf !== 'E' && $tn->nilai_huruf !== 'D') {
                $totalSksLulus += $sks;
                $totalMutu += ($mutu * $sks);
            }
        }

        $ipk = $totalSksLulus > 0 ? round($totalMutu / $totalSksLulus, 2) : 0.00;

        // Samakan IPK & SKS lulus dengan halaman Nilai/Transkrip (sumber kebenaran tunggal)
        $transkrip = $this->buildTranskrip($request);
        if (is_array($transkrip)) {
            $ipk = (float) $transkrip['ringkasan']['ipk'];
            $totalSksLulus = (int) $transkrip['ringkasan']['total_sks_lulus'];
        }
        $maxSks = $ipk >= 3.00 ? 24 : ($ipk >= 2.50 ? 22 : ($ipk >= 2.00 ? 20 : 18));

        // Hitung IPS semester ini (jika ada nilai final di KRS ini)
        $krsNilai = NilaiMahasiswa::whereHas('krsDetail', fn($q) => $q->where('krs_id', $krs->id))
            ->where('is_final', true)
            ->get();
        $krsSks = 0;
        $krsMutu = 0;
        foreach ($krsNilai as $kn) {
            $sks = $kn->krsDetail?->mata_kuliah_efektif?->total_sks ?? 3;
            $mutu = (float) $kn->bobot_mutu;
            $krsSks += $sks;
            $krsMutu += ($mutu * $sks);
        }
        $ips = $krsSks > 0 ? round($krsMutu / $krsSks, 2) : 0.00;

        // Target SKS kelulusan dari kurikulum aktif prodi (angkatan terdekat yang berlaku)
        $kurikulumQuery = \App\Models\Siakad\Kurikulum::where('program_studi_id', $mhs->program_studi_id)
            ->where('is_active', true)
            ->whereNotNull('total_sks_lulus');
        $kurikulum = (clone $kurikulumQuery)->where('tahun_berlaku', '<=', (int) $mhs->angkatan)
            ->orderByDesc('tahun_berlaku')->first()
            ?? $kurikulumQuery->orderByDesc('tahun_berlaku')->first();

        $this->lengkapiKrsTanpaKelas($krs);

        return response()->json([
            'status' => 'success',
            'data' => [
                'mahasiswa' => $mhs,
                'krs' => $krs,
                'max_sks' => $maxSks,
                'target_sks_lulus' => $kurikulum?->total_sks_lulus,
                'keuangan_status' => [
                    'has_unpaid_bills' => $hasUnpaidBills,
                    'has_approved_dispensasi' => $hasApprovedKrsDispensasi,
                    'is_locked' => $shouldLock,
                ],
                'akademik_summary' => [
                    'ipk' => number_format($ipk, 2),
                    'ips' => number_format($ips, 2),
                    'total_sks_lulus' => $totalSksLulus,
                    'total_sks_diambil' => $krs->total_sks_diambil,
                ]
            ]
        ]);
    }

    /**
     * Baris KRS impor PDDIKTI tidak punya kelas: sertakan mata kuliah, rombel, dan dosennya
     * dari distribusi mengajar pada periode KRS.
     */
    private function lengkapiKrsTanpaKelas(Krs $krs): void
    {
        $krs->loadMissing(['krsDetails.mataKuliah', 'krsDetails.masterKelas']);
        $distribusi = \App\Models\Siakad\DistribusiMengajar::where('tahun_akademik_id', $krs->tahun_akademik_id)
            ->whereIn('mata_kuliah_id', $krs->krsDetails->whereNull('kelas_id')->pluck('mata_kuliah_id')->filter())
            ->get()->groupBy('mata_kuliah_id');

        foreach ($krs->krsDetails->whereNull('kelas_id') as $detail) {
            $nama = ($distribusi[$detail->mata_kuliah_id] ?? collect())
                ->flatMap(fn($d) => $d->dosen_anggota_details ?? [])
                ->filter(fn($d) => in_array((int) $detail->master_kelas_id, array_map('intval', $d['kelas_ids'] ?? []), true))
                ->pluck('dosen_nama')->filter()->unique()->implode(', ');
            $detail->setAttribute('dosen_nama', $nama ?: null);
        }
    }

    public function getAvailableClasses(Request $request)
    {
        $user = $request->user();
        $konversiService = app(\App\Services\Siakad\KonversiTransferService::class);
        $mahasiswaLogin = Mahasiswa::where('user_id', $user?->id)->first();
        if ($mahasiswaLogin) {
            if ($request->filled('mahasiswa_id') && (int) $request->mahasiswa_id !== (int) $mahasiswaLogin->id) {
                abort(403, 'Mahasiswa hanya dapat melihat kelas untuk dirinya sendiri.');
            }
            $mhs = Mahasiswa::with(['konversiTransfer.details'])->findOrFail($mahasiswaLogin->id);
        } elseif ($request->filled('mahasiswa_id')) {
            $mhs = Mahasiswa::with(['konversiTransfer.details'])->findOrFail($request->mahasiswa_id);
            abort_unless($konversiService->canManageProgram($user, $mhs), 403, 'Anda tidak memiliki akses ke data mahasiswa ini.');
        } elseif ($request->filled('program_studi_id')) {
            abort_unless(
                $konversiService->canManageProgram(
                    $user,
                    new Mahasiswa(['program_studi_id' => (int) $request->program_studi_id])
                ),
                403,
                'Hanya pengelola program studi tersebut yang dapat melihat daftar kelas.'
            );
            $mhs = null;
        } else {
            return response()->json(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }

        $taId = $request->query('tahun_akademik_id');
        $ta = $taId ? TahunAkademik::find($taId) : TahunAkademik::where('is_active', true)->first();
        if (!$ta) {
            return response()->json(['status' => 'error', 'message' => 'Tahun akademik aktif belum ditetapkan.'], 422);
        }
        $targetTaId = $ta->id;

        $prodiId = $mhs ? $mhs->program_studi_id : $request->program_studi_id;

        // Dapatkan daftar ID MK yang sudah diakui konversi transfer
        $convertedMkIds = [];
        if ($mhs && $mhs->konversiTransfer && $mhs->konversiTransfer->status === 'disetujui') {
            $convertedMkIds = $mhs->konversiTransfer->details
                ->where('status', 'diakui')
                ->pluck('mata_kuliah_diakui_id')
                ->filter()
                ->map(fn($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        // Dapatkan daftar ID kelas yang sudah diambil di KRS aktif
        $enrolledKelasIds = [];
        $activeKrs = Krs::where('mahasiswa_id', $mhs?->id)->where('tahun_akademik_id', $targetTaId)->first();
        if ($activeKrs) {
            $enrolledKelasIds = $activeKrs->krsDetails()->pluck('kelas_id')->toArray();
        }

        $kelases = Kelas::with(['mataKuliah.prasyarats.prasyarat', 'ruangan', 'dosenPengampu.dosen', 'programStudis'])
            ->where('tahun_akademik_id', $targetTaId)
            ->when($prodiId, fn($q) => $q->where(function ($qq) use ($prodiId) {
                $qq->where('program_studi_id', $prodiId)
                   ->orWhereHas('programStudis', fn($pq) => $pq->where('siakad_program_studi.id', $prodiId));
            }))
            ->where('status', 'aktif')
            ->get();

        $results = $kelases->map(function ($k) use ($convertedMkIds, $enrolledKelasIds) {
            $isConverted = in_array($k->mata_kuliah_id, $convertedMkIds);
            $isEnrolled = in_array($k->id, $enrolledKelasIds);
            $isFull = $k->kuota_krs <= 0;

            return [
                'id' => $k->id,
                'kode_kelas' => $k->kode_kelas,
                'nama_kelas' => $k->nama_kelas,
                'mata_kuliah' => $k->mataKuliah,
                'ruangan' => $k->ruangan ? $k->ruangan->nama : null,
                'dosen_pengampu' => $k->dosenPengampu?->first()?->dosen?->nama_lengkap,
                'jadwal' => ($k->hari ? ucfirst($k->hari) : null) . ($k->jam_mulai && $k->jam_selesai ? ', ' . substr($k->jam_mulai, 0, 5) . ' - ' . substr($k->jam_selesai, 0, 5) : ''),
                'sisa_kuota' => $k->kuota_krs,
                'is_gabungan' => (bool) $k->is_gabungan,
                'is_converted' => $isConverted,
                'is_enrolled' => $isEnrolled,
                'is_full' => $isFull,
                'can_take' => !$isConverted && !$isEnrolled && !$isFull,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $results
        ]);
    }

    public function addClassToKrs(Request $request)
    {
        $request->validate([
            'kelas_id' => 'required|exists:siakad_jadwal_kelas,id',
            'mahasiswa_id' => 'nullable|exists:siakad_mahasiswa,id',
            'tahun_akademik_id' => 'nullable|exists:siakad_tahun_akademik,id',
        ]);

        $user = $request->user();
        $konversiService = app(\App\Services\Siakad\KonversiTransferService::class);
        $mahasiswaLogin = Mahasiswa::where('user_id', $user?->id)->first();
        if ($mahasiswaLogin) {
            if ($request->filled('mahasiswa_id') && (int) $request->mahasiswa_id !== (int) $mahasiswaLogin->id) {
                abort(403, 'Mahasiswa hanya dapat menambah kelas ke KRS miliknya sendiri.');
            }
            $mhs = $mahasiswaLogin;
        } else {
            $mhs = $this->krsService->resolveMahasiswa($user?->id, $request->input('mahasiswa_id'));
            abort_unless($konversiService->canManageProgram($user, $mhs), 403, 'Anda tidak memiliki akses untuk mengubah KRS mahasiswa ini.');
        }

        $taId = $request->tahun_akademik_id;
        $ta = $taId ? TahunAkademik::find($taId) : TahunAkademik::where('is_active', true)->first();
        if (!$ta) {
            return response()->json(['status' => 'error', 'message' => 'Tahun akademik aktif belum ditetapkan.'], 422);
        }

        $kelas = Kelas::with('mataKuliah')->findOrFail($request->kelas_id);

        if ($kelas->kuota_krs <= 0) {
            return response()->json(['status' => 'error', 'message' => 'Kuota kelas ini sudah penuh.'], 422);
        }

        // Gate keuangan SIKEU (tetap sebelum validasi akademik agar pesan tagihan jelas)
        $krsAwal = Krs::firstOrCreate(
            ['mahasiswa_id' => $mhs->id, 'tahun_akademik_id' => $ta->id],
            ['status' => 'draft', 'total_sks_diambil' => 0, 'locked_by_keuangan' => false]
        );
        $hasUnpaidBills = \App\Models\Sikeu\TagihanMahasiswa::where('mahasiswa_id', $mhs->id)
            ->whereIn('status', ['belum_bayar', 'sebagian'])
            ->exists();
        if ($hasUnpaidBills) {
            $hasApprovedKrsDispensasi = \App\Models\Sikeu\DispensasiTagihan::where('mahasiswa_id', $mhs->id)
                ->where('status', 'approved')
                ->where('allow_krs', true)
                ->whereHas('tagihan', fn($q) => $q->whereIn('status', ['belum_bayar', 'sebagian', 'dispensasi']))
                ->exists();
            if (!$hasApprovedKrsDispensasi) {
                $krsAwal->locked_by_keuangan = true;
                $krsAwal->save();
                return response()->json([
                    'status' => 'error',
                    'message' => 'KRS terkunci karena Anda memiliki tagihan pembayaran SPP/UKT di SIKEU yang belum diselesaikan. Silakan lunasi tagihan atau ajukan dispensasi keuangan dengan izin bypass KRS.'
                ], 422);
            }
            $krsAwal->locked_by_keuangan = false;
            $krsAwal->save();
        } elseif ($krsAwal->locked_by_keuangan) {
            $krsAwal->locked_by_keuangan = false;
            $krsAwal->save();
        }

        [$krs, $kelas] = $this->krsService->addClass($mhs, (int) $ta->id, (int) $request->kelas_id, (float) ($mhs->ipk ?? 0));

        return response()->json([
            'status' => 'success',
            'message' => "Mata kuliah {$kelas->mataKuliah->nama} ({$kelas->mataKuliah->total_sks} SKS) berhasil ditambahkan ke KRS.",
            'data' => $krs->load('krsDetails.kelas.mataKuliah')
        ]);
    }

    public function dropClassFromKrs(Request $request, $detailId)
    {
        $detail = KrsDetail::with(['krs', 'kelas.mataKuliah'])->findOrFail($detailId);
        $krs = $detail->krs;

        return DB::transaction(function () use ($detail, $krs) {
            $kelas = $detail->kelas;
            $detail->delete();

            if ($kelas) {
                $kelas->increment('kuota_krs');
            }

            // Hitung ulang total SKS
            $totalSks = $krs->krsDetails()->with('kelas.mataKuliah')->get()->sum(fn($d) => $d->kelas?->mataKuliah?->total_sks ?? 0);
            $krs->total_sks_diambil = $totalSks;
            if ($krs->status === 'disetujui') {
                $krs->status = 'draft';
            }
            $krs->save();

            return response()->json([
                'status' => 'success',
                'message' => 'Mata kuliah berhasil dihapus dari KRS.',
                'data' => $krs->load('krsDetails.kelas.mataKuliah')
            ]);
        });
    }

    public function reopenKrs(Request $request)
    {
        $user = $request->user();
        $mhs = Mahasiswa::where('user_id', $user?->id)->first();
        if (!$mhs && $request->filled('mahasiswa_id')) {
            $mhs = Mahasiswa::find($request->mahasiswa_id);
        }
        if (!$mhs) {
            return response()->json(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }
        $taId = $request->tahun_akademik_id;
        $ta = $taId ? TahunAkademik::find($taId) : TahunAkademik::where('is_active', true)->first();
        if (!$ta) {
            return response()->json(['status' => 'error', 'message' => 'Tahun akademik aktif belum ditetapkan.'], 422);
        }

        $krs = Krs::where('mahasiswa_id', $mhs->id)->where('tahun_akademik_id', $ta->id)->first();
        if (!$krs) {
            return response()->json(['status' => 'error', 'message' => 'KRS tidak ditemukan.'], 404);
        }

        $krs->status = 'draft';
        $krs->save();

        return response()->json([
            'status' => 'success',
            'message' => 'KRS telah dibuka kembali ke status DRAFT. Anda dapat menambah atau mengubah mata kuliah.',
            'data' => $krs
        ]);
    }

    public function submitKrs(Request $request)
    {
        $user = $request->user();
        $mhs = Mahasiswa::where('user_id', $user?->id)->first();
        if (!$mhs && $request->filled('mahasiswa_id')) {
            $mhs = Mahasiswa::find($request->mahasiswa_id);
        }
        if (!$mhs) {
            return response()->json(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }

        $taAktif = TahunAkademik::where('is_active', true)->first();
        if (!$taAktif) {
            return response()->json(['status' => 'error', 'message' => 'Tahun akademik aktif belum ditetapkan.'], 422);
        }
        $krs = Krs::where('mahasiswa_id', $mhs->id)->where('tahun_akademik_id', $taAktif->id)->firstOrFail();

        if ($krs->total_sks_diambil <= 0) {
            return response()->json(['status' => 'error', 'message' => 'KRS masih kosong. Silakan pilih mata kuliah terlebih dahulu.'], 422);
        }

        // Cek apakah mahasiswa merupakan mahasiswa transfer / memiliki usulan konversi
        $hasKonversi = !empty($mhs->konversi_id) || \App\Models\Siakad\KonversiTransfer::where('mahasiswa_id', $mhs->id)->exists();

        if (!$hasKonversi) {
            // Mahasiswa Reguler: Otomatis Disetujui Sistem jika tidak ada tunggakan keuangan
            if ($krs->locked_by_keuangan) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'KRS tidak dapat diajukan/disetujui karena masih terkunci oleh tagihan keuangan (SIKEU).'
                ], 422);
            }

            $krs->status = 'disetujui';
            $krs->disetujui_oleh = $mhs->dosen_wali_id;
            $krs->disetujui_at = now();
            $krs->save();

            return response()->json([
                'status' => 'success',
                'message' => 'KRS mahasiswa reguler berhasil diverifikasi dan disetujui secara otomatis oleh sistem.',
                'data' => $krs
            ]);
        }

        // Mahasiswa Konversi / Transfer: Memerlukan validasi & persetujuan Dosen PA
        $krs->status = 'diajukan';
        $krs->save();

        return response()->json([
            'status' => 'success',
            'message' => 'KRS mahasiswa transfer berhasil diajukan ke Dosen Pembimbing Akademik (DPA) untuk peninjauan konversi nilai.',
            'data' => $krs
        ]);
    }

    public function approveKrs(Request $request, $id)
    {
        $krs = Krs::with('mahasiswa')->findOrFail($id);

        if ($krs->locked_by_keuangan) {
            return response()->json([
                'status' => 'error',
                'message' => 'KRS terkunci karena tagihan mahasiswa di SIKEU belum diselesaikan.'
            ], 422);
        }
        if ($krs->status !== 'diajukan') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya KRS berstatus diajukan yang dapat disetujui.',
            ], 422);
        }

        $user = $request->user();
        $dosen = Dosen::where('user_id', $user?->id)->first();
        $isPrivileged = $user && ($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));

        if (!$isPrivileged) {
            if (!$dosen) {
                return response()->json(['status' => 'error', 'message' => 'Hanya Dosen PA / Kaprodi yang dapat menyetujui KRS.'], 403);
            }
            if ((int) $krs->mahasiswa?->dosen_wali_id !== (int) $dosen->id) {
                return response()->json(['status' => 'error', 'message' => 'Anda bukan Dosen PA mahasiswa ini. Persetujuan ditolak.'], 403);
            }
        }

        $krs->update([
            'status' => 'disetujui',
            'disetujui_oleh' => $dosen?->id,
            'disetujui_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'KRS mahasiswa berhasil disetujui.',
            'data' => $krs
        ]);
    }

    // --- NILAI & KHS CRUD ---
    public function listNilai(Request $request)
    {
        Gate::authorize('siakad.nilai.read');

        $filters = $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'kelas_id' => ['nullable', 'integer', 'exists:siakad_jadwal_kelas,id'],
            'mahasiswa_id' => ['nullable', 'integer', 'exists:siakad_mahasiswa,id'],
            'angkatan' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'sumber' => ['nullable', 'string', \Illuminate\Validation\Rule::in(NilaiMahasiswa::SUMBER_OPTIONS)],
            'nilai_huruf' => ['nullable', 'string', \Illuminate\Validation\Rule::in(NilaiMahasiswa::HURUF_MUTU_OPTIONS)],
            'nilai_min' => ['nullable', 'numeric', 'between:0,100'],
            'nilai_max' => array_values(array_filter(['nullable', 'numeric', 'between:0,100', $request->filled('nilai_min') ? 'gte:nilai_min' : null])),
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'search' => ['nullable', 'string', 'max:150'],
        ]);

        $user = $request->user();
        $nilaiTable = (new NilaiMahasiswa())->getTable();
        $query = NilaiMahasiswa::with([
            'krsDetail.krs.mahasiswa.programStudi',
            'krsDetail.krs.tahunAkademik',
            'krsDetail.kelas.mataKuliah',
            'krsDetail.mataKuliah',
            'krsDetail.kelas.dosenPengampu.dosen',
            'krsDetail.kelas.ruangan'
        ]);

        // Cek jika login sebagai Mahasiswa: bypass hanya dengan permission SIAKAD eksplisit
        // (tanpa isAdmin(), agar role admin non-SIAKAD seperti admin_lppm tetap ter-scope).
        $mhs = $user ? Mahasiswa::where('user_id', $user->id)->first() : null;
        $canBypassMahasiswaScope = $user && (
            $user->isSuperAdmin()
            || $user->hasPermission('siakad.mahasiswa.manage')
            || $user->hasPermission('siakad.nilai.manage')
        );
        if ($mhs && !$canBypassMahasiswaScope) {
            $query->whereHas('krsDetail.krs', fn($kq) => $kq->where('mahasiswa_id', $mhs->id));
        }

        // Cek jika login sebagai Dosen: wajib terbatas ke kelas yang diampunya kecuali memiliki peran pengelola
        $dosen = $user ? Dosen::where('user_id', $user->id)->first() : null;
        $isDosenMurniNilai = $dosen && !($user->isSuperAdmin() || $user->hasRole('admin') || $user->hasRole('kaprodi') || $user->hasRole('wakil_prodi'));
        if ($isDosenMurniNilai) {
            $query->whereHas('krsDetail.kelas.dosenPengampu', fn($dq) => $dq->where('dosen_id', $dosen->id));
        }

        $taId = $filters['tahun_akademik_id'] ?? null;
        if ($taId !== null) {
            $query->whereHas('krsDetail.krs', fn($kq) => $kq->where('tahun_akademik_id', $taId));
        }

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($wq) use ($s) {
                $wq->whereHas('krsDetail.krs.mahasiswa', fn($mq) => $mq->where('nama_lengkap', 'like', "%{$s}%")->orWhere('nim', 'like', "%{$s}%"))
                   ->orWhereHas('krsDetail.kelas.mataKuliah', fn($mkq) => $mkq->where('nama', 'like', "%{$s}%")->orWhere('kode_mk', 'like', "%{$s}%"))
                   ->orWhereHas('krsDetail.mataKuliah', fn($mkq) => $mkq->where('nama', 'like', "%{$s}%")->orWhere('kode_mk', 'like', "%{$s}%"));
            });
        }

        if (isset($filters['kelas_id'])) {
            $query->whereHas('krsDetail', fn($q) => $q->where('kelas_id', $filters['kelas_id']));
        }

        if (isset($filters['angkatan'])) {
            $query->whereHas('krsDetail.krs.mahasiswa', fn($mq) => $mq->where('angkatan', $filters['angkatan']));
        }

        if (isset($filters['program_studi_id'])) {
            $query->whereHas('krsDetail.krs.mahasiswa', fn($mq) => $mq->where('program_studi_id', $filters['program_studi_id']));
        }

        if (!empty($filters['sumber'])) {
            $query->where('sumber', $filters['sumber']);
        }

        if (!empty($filters['nilai_huruf'])) {
            $query->where('nilai_huruf', $filters['nilai_huruf']);
        }

        if (isset($filters['nilai_min'])) {
            $query->where('nilai_akhir', '>=', (float) $filters['nilai_min']);
        }

        if (isset($filters['nilai_max'])) {
            $query->where('nilai_akhir', '<=', (float) $filters['nilai_max']);
        }

        if (isset($filters['mahasiswa_id']) && (!$mhs || $canBypassMahasiswaScope)) {
            if ($guard = $this->assertDosenBolehLihatMahasiswa($user, (int) $filters['mahasiswa_id'])) {
                return $guard;
            }
            $query->whereHas('krsDetail.krs', fn($q) => $q->where('mahasiswa_id', $filters['mahasiswa_id']));
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $data = $query->orderBy("{$nilaiTable}.id", $sortOrder)->paginate($perPage);

        // Hitung KHS / Ringkasan IPK jika diminta untuk mahasiswa
        $summary = null;
        $summaryMhs = $mhs;
        if (!$summaryMhs && $request->filled('mahasiswa_id')) {
            $summaryMhs = Mahasiswa::find($request->mahasiswa_id);
        }
        if ($summaryMhs) {
            $khs = Khs::where('mahasiswa_id', $summaryMhs->id)
                ->when($taId, fn($q) => $q->where('tahun_akademik_id', $taId))
                ->latest()
                ->first();

            $totalSksTransfer = 0;
            if (!$khs && $summaryMhs->konversiTransfer && $summaryMhs->konversiTransfer->status === 'disetujui' && $summaryMhs->konversiTransfer->details) {
                foreach ($summaryMhs->konversiTransfer->details as $konv) {
                    if (($konv->status ?? 'diakui') === 'ditolak') {
                        continue;
                    }
                    $mk = $konv->mataKuliahDiakui;
                    $totalSksTransfer += $mk ? $mk->total_sks : $konv->sks_asal;
                }
            }

            $summary = [
                'mahasiswa' => $summaryMhs->load('programStudi.fakultas', 'dosenWali'),
                'ips' => (float) ($khs?->ips ?? 0.00),
                'ipk' => (float) ($khs?->ipk ?? $summaryMhs->ipk),
                'sks_semester' => (int) ($khs?->total_sks_semester ?? 0),
                'sks_total' => (int) ($khs?->sks_kumulatif ?? $totalSksTransfer),
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => $data->items(),
            'summary' => $summary,
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
            ]
        ]);
    }

    public function updateNilai(Request $request, $id)
    {
        $request->validate([
            'nilai_harian' => 'nullable|numeric|min:0|max:100',
            'nilai_uts' => 'nullable|numeric|min:0|max:100',
            'nilai_uas' => 'nullable|numeric|min:0|max:100',
            'nilai_praktik' => 'nullable|numeric|min:0|max:100',
            'is_final' => 'nullable|boolean',
        ]);

        $nilai = NilaiMahasiswa::with('krsDetail.kelas.tahunAkademik', 'krsDetail.kelas.mataKuliah.kurikulum', 'krsDetail.mataKuliah.kurikulum')->findOrFail($id);
        if ($nilai->sumber === 'pddikti') {
            // Nilai impor Feeder hanya berisi nilai akhir; menghitung ulang dari komponen (0) akan menolkan nilai.
            return response()->json([
                'status' => 'error',
                'message' => 'Nilai ini berasal dari PDDikti dan tidak memiliki komponen nilai. Perbaiki di Neo Feeder lalu jalankan sinkronisasi nilai ulang.',
            ], 422);
        }
        $mode = $nilai->krsDetail?->kelas?->tahunAkademik?->mode_penilaian ?? 'konvensional';
        if ($mode !== 'konvensional') {
            return response()->json([
                'status' => 'error',
                'message' => 'Nilai kelas ini dikelola via asesmen OBE (mode: ' . $mode . '). Gunakan menu Penilaian & KHS Kelas (OBE) agar sinkron dengan komponen dan CPMK.'
            ], 422);
        }
        $harian = $request->input('nilai_harian', $nilai->nilai_harian);
        $uts = $request->input('nilai_uts', $nilai->nilai_uts);
        $uas = $request->input('nilai_uas', $nilai->nilai_uas);
        $praktik = $request->input('nilai_praktik', $nilai->nilai_praktik);

        $bobot = $nilai->krsDetail?->kelas?->getBobotPenilaian()
            ?? \App\Models\Siakad\Kelas::defaultBobotPenilaian();
        $akhir = ($harian * $bobot['harian'])
            + ($uts * $bobot['uts'])
            + ($uas * $bobot['uas'])
            + ($praktik * $bobot['praktik']);

        $prodiId = $nilai->krsDetail?->mata_kuliah_efektif?->kurikulum?->program_studi_id;
        $skala = SkalaNilai::konversiNilai((float) $akhir, $prodiId);
        if ($skala) {
            $huruf = $skala->nilai_huruf;
            $mutu = (float) $skala->bobot_indeks;
        } else {
            $huruf = 'E';
            $mutu = 0.00;
            if ($akhir >= 85) { $huruf = 'A'; $mutu = 4.00; }
            elseif ($akhir >= 80) { $huruf = 'A-'; $mutu = 3.75; }
            elseif ($akhir >= 75) { $huruf = 'B+'; $mutu = 3.25; }
            elseif ($akhir >= 70) { $huruf = 'B'; $mutu = 3.00; }
            elseif ($akhir >= 65) { $huruf = 'B-'; $mutu = 2.75; }
            elseif ($akhir >= 60) { $huruf = 'C+'; $mutu = 2.25; }
            elseif ($akhir >= 55) { $huruf = 'C'; $mutu = 2.00; }
            elseif ($akhir >= 40) { $huruf = 'D'; $mutu = 1.00; }
        }

        $nilai->update([
            'nilai_harian' => $harian,
            'nilai_uts' => $uts,
            'nilai_uas' => $uas,
            'nilai_praktik' => $praktik,
            'nilai_akhir' => $akhir,
            'nilai_huruf' => $huruf,
            'bobot_mutu' => $mutu,
            'is_final' => $request->boolean('is_final', $nilai->is_final),
            'diinput_oleh' => $request->user()?->id,
        ]);

        if ($nilai->is_final && $nilai->krsDetail && $nilai->krsDetail->krs) {
            $this->akademikService->hitungKhsDanIpk(
                $nilai->krsDetail->krs->mahasiswa_id,
                $nilai->krsDetail->krs->tahun_akademik_id
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Nilai berhasil disimpan',
            'data' => $nilai
        ]);
    }

    public function getTranskrip(Request $request)
    {
        $data = $this->buildTranskrip($request);
        if ($data instanceof \Illuminate\Http\JsonResponse) {
            return $data;
        }

        // Hanya untuk pemilik; tidak ikut transkrip resmi, IPK, maupun PDF.
        $data['berlangsung'] = (int) $data['mahasiswa']->user_id === (int) $request->user()->id
            ? $this->penilaianBerlangsung($data['mahasiswa']->id)
            : [];

        return response()->json(['status' => 'success', 'message' => 'Transkrip akademik berhasil diambil.', 'data' => $data]);
    }

    /**
     * Unduh transkrip akademik (PDF) mahasiswa yang login; pengelola dapat memakai `mahasiswa_id`
     * dengan pembatasan akses yang sama seperti `getTranskrip`.
     */
    public function downloadTranskripPdf(Request $request)
    {
        $data = $this->buildTranskrip($request);
        if ($data instanceof \Illuminate\Http\JsonResponse) {
            return $data;
        }

        $items = collect($data['items'])
            ->sortBy([['semester_label', 'asc'], ['kode_mk', 'asc']])
            ->values()
            ->all();

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml(view('pdf.transkrip_akademik', [
            'mahasiswa' => $data['mahasiswa'],
            'items' => $items,
            'ringkasan' => $data['ringkasan'],
            'kop' => $this->resolveKopTranskrip(),
        ])->render());
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $nim = preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $data['mahasiswa']->nim) ?: 'mahasiswa';

        try {
            \App\Services\AuditLogService::record(
                module: 'SIAKAD',
                action: 'export',
                tableName: 'siakad_mahasiswa',
                recordId: $data['mahasiswa']->id,
                oldValues: [],
                newValues: ['dokumen' => 'transkrip_akademik', 'format' => 'pdf'],
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit unduh transkrip.', ['mahasiswa_id' => $data['mahasiswa']->id ?? null]);
        }

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Transkrip_' . $nim . '.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Kop surat aktif dari sistem Arsip untuk dokumen transkrip: gambar (logo/kop) sebagai data URI
     * beserta identitas institusi. `wide` = gambar berbentuk banner kop penuh, bukan logo persegi.
     *
     * @return array{image: ?string, logo: ?string, wide: bool, nama: ?string, alamat: ?string, kontak: ?string, website: ?string}
     */
    private function resolveKopTranskrip(): array
    {
        $kop = app(\App\Services\Arsip\KopSuratService::class)->getKopSuratByTahun((int) now()->year);
        $image = $kop?->file_path
            ? app(\App\Services\Storage\FileStorageService::class)->dataUri($kop->file_path, null, true)
            : null;

        // Buang ruang putih di sekeliling kop agar proporsional terhadap lebar tabel.
        if ($image) {
            $image = \App\Support\ImageWhitespaceTrimmer::trimDataUri($image);
        }

        $wide = false;
        if ($image && str_contains($image, ',')) {
            $size = @getimagesizefromstring((string) base64_decode(substr($image, strpos($image, ',') + 1), true));
            $wide = $size !== false && $size[1] > 0 && ($size[0] / $size[1]) > 3;
        }

        // Watermark memakai logo sistem (pengaturan IAM), bukan gambar kop.
        $logoPath = (string) \App\Models\SystemSetting::get('system_logo_path', '');
        $logo = $logoPath !== '' ? app(\App\Services\Storage\FileStorageService::class)->dataUri($logoPath) : null;

        return [
            'image' => $image,
            'logo' => $logo,
            'wide' => $wide,
            'nama' => $kop?->nama_institusi,
            'alamat' => $kop?->alamat_institusi,
            'kontak' => $kop?->kontak_institusi,
            'website' => $kop?->website_institusi,
        ];
    }

    /** Mata kuliah yang nilainya belum dipublikasikan: semester aktif, atau sudah punya nilai komponen. */
    private function penilaianBerlangsung(int $mahasiswaId): array
    {
        return \App\Models\Siakad\KrsDetail::with(['krs.tahunAkademik', 'kelas.mataKuliah', 'mataKuliah'])
            ->where('status', 'aktif')
            ->whereHas('krs', fn($q) => $q->where('mahasiswa_id', $mahasiswaId)->whereIn('status', ['disetujui', 'dikunci']))
            ->whereDoesntHave('nilai', fn($q) => $q->where('is_final', true))
            ->where(fn($q) => $q->whereHas('krs.tahunAkademik', fn($t) => $t->where('is_active', true))
                ->orWhereIn('id', \App\Models\Siakad\NilaiKomponenMahasiswa::select('krs_detail_id')))
            ->withExists(['nilaiKomponens as ada_nilai'])
            ->get()
            ->map(fn($d) => [
                'krs_detail_id' => $d->id,
                'ada_nilai' => (bool) $d->ada_nilai,
                'semester_label' => $d->krs->tahunAkademik?->nama,
                'kode_mk' => $d->mata_kuliah_efektif?->kode_mk,
                'nama_mk' => $d->mata_kuliah_efektif?->nama,
                'sks' => (int) $d->mata_kuliah_efektif?->total_sks,
            ])
            ->sortBy('nama_mk')->values()->all();
    }

    /**
     * Rincian indikator penilaian satu mata kuliah milik mahasiswa yang sedang login.
     * Kolom mengikuti komponen yang dipakai dosen; bila belum ada, memakai rencana mingguan RPS.
     */
    public function getTranskripDetail(Request $request, $krsDetailId)
    {
        Gate::authorize('siakad.nilai.read');

        $detail = \App\Models\Siakad\KrsDetail::with(['krs', 'nilai', 'kelas.mataKuliah', 'mataKuliah'])
            ->whereHas('krs.mahasiswa', fn($q) => $q->where('user_id', $request->user()->id))
            ->where(fn($q) => $q->whereHas('nilai', fn($n) => $n->where('is_final', true))
                ->orWhere(fn($a) => $a->where('status', 'aktif')
                    ->whereHas('krs', fn($k) => $k->whereIn('status', ['disetujui', 'dikunci']))))
            ->find($krsDetailId);

        if (!$detail) {
            return response()->json(['status' => 'error', 'message' => 'Nilai mata kuliah tidak ditemukan.'], 404);
        }

        $mk = $detail->mata_kuliah_efektif;
        $tahunAkademik = \App\Models\Siakad\TahunAkademik::find($detail->krs->tahun_akademik_id);

        $komponen = \App\Models\Siakad\KomponenPenilaian::with('cpmk')
            ->whereIn('distribusi_mengajar_id', \App\Models\Siakad\DistribusiMengajar::where('mata_kuliah_id', $mk?->id)
                ->where('tahun_akademik_id', $detail->krs->tahun_akademik_id)->pluck('id'))
            ->where('master_kelas_id', $detail->master_kelas_id)
            ->orderBy('urutan')->orderBy('id')->get();

        if ($komponen->isNotEmpty()) {
            $skor = \App\Models\Siakad\NilaiKomponenMahasiswa::where('krs_detail_id', $detail->id)
                ->pluck('nilai_angka', 'komponen_penilaian_id');
            $indikator = \App\Models\Siakad\RpsMingguan::whereIn('id', $komponen->pluck('rps_mingguan_id'))
                ->pluck('indikator_penilaian', 'id');
            $rincian = $komponen->map(fn($k) => [
                'minggu_ke' => $k->urutan,
                'kode_cpmk' => $k->cpmk?->kode_cpmk,
                'indikator' => $indikator[$k->rps_mingguan_id] ?? null,
                'teknik' => $k->uraian_penilaian,
                'bobot' => (float) $k->bobot,
                'nilai' => isset($skor[$k->id]) ? (float) $skor[$k->id] : null,
            ]);
        } else {
            $rps = \App\Models\Siakad\Rps::where('mata_kuliah_id', $mk?->id)
                ->when($tahunAkademik?->tahun_mulai, fn($q, $tahun) => $q->where('tahun_ajaran', 'like', $tahun . '%'))
                ->orderByDesc('id')->first();
            $rincian = $rps
                ? $rps->mingguan()->with('subCpmk.cpmk')->orderBy('minggu_ke')->get()->map(fn($m) => [
                    'minggu_ke' => $m->minggu_ke,
                    'kode_cpmk' => $m->subCpmk?->cpmk?->kode_cpmk,
                    'indikator' => $m->indikator_penilaian,
                    'teknik' => $m->teknik_penilaian,
                    'bobot' => (float) $m->bobot_penilaian,
                    'nilai' => null,
                ])
                : collect();
        }

        return response()->json(['status' => 'success', 'message' => 'Detail penilaian berhasil diambil.', 'data' => [
            'kode_mk' => $mk?->kode_mk,
            'nama_mk' => $mk?->nama,
            // Sebelum publikasi angka masih sementara dan huruf belum ditampilkan.
            'final' => (bool) $detail->nilai?->is_final,
            'nilai_angka' => $detail->nilai?->nilai_akhir === null ? null : (float) $detail->nilai->nilai_akhir,
            'nilai_huruf' => $detail->nilai?->is_final ? $detail->nilai->nilai_huruf : null,
            'rincian' => $rincian->values(),
        ]]);
    }

    /**
     * Susun transkrip mahasiswa; mengembalikan array data atau JsonResponse bila akses/ data ditolak.
     *
     * @return array<string, mixed>|\Illuminate\Http\JsonResponse
     */
    private function buildTranskrip(Request $request): array|\Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $mhs = Mahasiswa::with(['programStudi.fakultas', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui'])
            ->where('user_id', $user?->id)
            ->first();

        if (!$mhs && $request->filled('mahasiswa_id')) {
            $checkId = (int) $request->mahasiswa_id;
            $maybeMhs = Mahasiswa::find($checkId);
            if ($maybeMhs) {
                if ($guard = $this->assertDosenBolehLihatMahasiswa($user, $checkId)) {
                    return $guard;
                }
            }
            $mhs = Mahasiswa::with(['programStudi.fakultas', 'dosenWali', 'konversiTransfer.details.mataKuliahDiakui'])->find($request->mahasiswa_id);
        }

        if (!$mhs) {
            return response()->json(['status' => 'error', 'message' => 'Mahasiswa tidak ditemukan.'], 404);
        }

        // Ambil seluruh nilai final mahasiswa lintas semester
        $nilaiList = NilaiMahasiswa::with([
            'krsDetail.krs.tahunAkademik',
            'krsDetail.kelas.mataKuliah',
            'krsDetail.mataKuliah',
        ])
        ->whereHas('krsDetail.krs', fn($q) => $q->where('mahasiswa_id', $mhs->id))
        ->where('is_final', true)
        ->get();

        $items = [];
        $totalSksDiambil = 0;
        $totalSksLulus = 0;
        $totalBobotMutu = 0;

        // Masukkan data konversi transfer jika ada — mutu via master skala nilai
        if ($mhs->konversiTransfer && $mhs->konversiTransfer->status === 'disetujui' && $mhs->konversiTransfer->details) {
            foreach ($mhs->konversiTransfer->details as $konv) {
                if (($konv->status ?? 'diakui') === 'ditolak') {
                    continue;
                }
                $mk = $konv->mataKuliahDiakui;
                $sks = $mk ? $mk->total_sks : $konv->sks_asal;
                $huruf = strtoupper(trim((string) $konv->nilai_huruf_asal));
                $skalaTransfer = SkalaNilai::where('is_active', true)
                    ->where('nilai_huruf', $huruf)
                    ->orderByRaw('program_studi_id IS NULL')
                    ->first();
                $mutu = $skalaTransfer ? (float) $skalaTransfer->bobot_indeks : match ($huruf) {
                    'A' => 4.00,
                    'A-' => 3.75,
                    'B+' => 3.25,
                    'B' => 3.00,
                    'B-' => 2.75,
                    'C+' => 2.25,
                    'C' => 2.00,
                    'D' => 1.00,
                    'E' => 0.00,
                    default => 0.00,
                };

                if ($huruf === 'D' || $huruf === 'E' || $huruf === '') {
                    continue;
                }
                $bobot = $mutu * $sks;
                $totalSksDiambil += $sks;
                $totalSksLulus += $sks;
                $totalBobotMutu += $bobot;

                $items[] = [
                    'semester_label' => 'Transfer Penyetaraan',
                    'semester' => $mk?->semester_anjuran,
                    'kode_mk' => $mk ? $mk->kode_mk : $konv->kode_mk_asal,
                    'nama_mk' => $mk ? $mk->nama : $konv->nama_mk_asal,
                    'sks' => $sks,
                    'nilai_huruf' => $huruf,
                    'bobot_mutu' => $mutu,
                    'mutu_x_sks' => $bobot,
                    'is_transfer' => true,
                ];
            }
        }

        // Masukkan mata kuliah reguler — ambil nilai terbaik per MK (mengulang)
        $bestByMk = [];
        foreach ($nilaiList as $n) {
            // Baris KRS historis (Feeder) tidak punya kelas; mata kuliah efektif membaca kelas atau mata_kuliah_id.
            $mk = $n->krsDetail?->mata_kuliah_efektif;
            $mkKey = $mk?->id ?? ('krs-' . $n->krs_detail_id);
            if (!isset($bestByMk[$mkKey]) || (float) $n->bobot_mutu > (float) $bestByMk[$mkKey]->bobot_mutu) {
                $bestByMk[$mkKey] = $n;
            }
        }
        foreach ($bestByMk as $n) {
            $krs = $n->krsDetail?->krs;
            $mk = $n->krsDetail?->mata_kuliah_efektif;
            $sks = $mk?->total_sks ?? 3;
            $mutu = (float) $n->bobot_mutu;
            $bobot = $mutu * $sks;

            $totalSksDiambil += $sks;
            if (($n->nilai_huruf ?? 'E') !== 'E') {
                $totalSksLulus += $sks;
            }
            $totalBobotMutu += $bobot;

            $items[] = [
                'krs_detail_id' => $n->krs_detail_id,
                'semester_label' => $krs?->tahunAkademik?->nama ?? 'Semester Reguler',
                'semester' => $mk?->semester_anjuran,
                'tahun_akademik_id' => $krs?->tahun_akademik_id,
                'kode_mk' => $mk?->kode_mk ?? 'MK',
                'nama_mk' => $mk?->nama ?? 'Mata Kuliah',
                'sks' => $sks,
                'nilai_huruf' => $n->nilai_huruf ?? 'E',
                'bobot_mutu' => $mutu,
                'mutu_x_sks' => $bobot,
                'is_transfer' => false,
            ];
        }

        $ipk = $totalSksDiambil > 0 ? round($totalBobotMutu / $totalSksDiambil, 2) : 0.00;

        $predikat = 'Memuaskan';
        if ($ipk >= 3.51) {
            $predikat = 'Dengan Pujian (Cum Laude)';
        } elseif ($ipk >= 3.01) {
            $predikat = 'Sangat Memuaskan';
        }

        return [
            'mahasiswa' => $mhs,
            'items' => $items,
            'ringkasan' => [
                'total_sks' => $totalSksDiambil,
                'total_sks_lulus' => $totalSksLulus,
                'total_mutu' => round($totalBobotMutu, 2),
                'ipk' => $ipk,
                'predikat' => $predikat,
                'tanggal_cetak' => now()->translatedFormat('d F Y'),
            ],
        ];
    }

    /**
     * Mengambil daftar ruangan aktif dari modul SINAPRA beserta informasi Gedung & Fasilitas
     */
    public function getRefRuanganSinapra(Request $request)
    {
        $query = \App\Models\Ruangan::with('gedung')
            ->where('status', 'aktif');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('nama', 'like', "%{$s}%")
                  ->orWhere('kode', 'like', "%{$s}%")
                  ->orWhereHas('gedung', fn($gq) => $gq->where('nama', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('tipe')) {
            $query->where('tipe', $request->tipe);
        }

        $ruangan = $query->orderBy('gedung_id')->orderBy('nama')->get();

        return response()->json([
            'status' => 'success',
            'data' => $ruangan,
            'message' => 'Daftar ruangan SINAPRA berhasil dimuat'
        ]);
    }

    private function checkRpsApproved(Kelas $kelas)
    {
        $hasApprovedRps = \App\Models\Siakad\Rps::where('mata_kuliah_id', $kelas->mata_kuliah_id)
            ->where('status', 'disetujui')
            ->exists();

        if (!$hasApprovedRps) {
            abort(response()->json([
                'status' => 'error',
                'message' => 'Aksi ditolak. Rencana Pembelajaran Semester (RPS) mata kuliah ini belum disetujui oleh Kaprodi/Wakil Kaprodi.'
            ], 403));
        }
    }

    public function listPertemuan(Request $request, $kelasId)
    {
        $kelas = Kelas::findOrFail($kelasId);
        $pertemuans = \App\Models\Siakad\Pertemuan::where('kelas_id', $kelasId)
            ->orderBy('pertemuan_ke')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $pertemuans
        ]);
    }

    public function storePertemuan(Request $request, $kelasId)
    {
        $kelas = Kelas::findOrFail($kelasId);
        $this->checkRpsApproved($kelas);

        $request->validate([
            'pertemuan_ke' => 'required|integer|min:1|max:16',
            'tanggal' => 'required|date',
            'materi' => 'nullable|string|max:255',
            'jam_mulai' => 'nullable|string',
            'jam_selesai' => 'nullable|string',
        ]);

        $pertemuan = \App\Models\Siakad\Pertemuan::updateOrCreate(
            ['kelas_id' => $kelasId, 'pertemuan_ke' => $request->pertemuan_ke],
            $request->only(['tanggal', 'materi', 'jam_mulai', 'jam_selesai'])
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Pertemuan berhasil disimpan. Daftar peserta ditampilkan dari KRS saat presensi dibuka.',
            'data' => $pertemuan
        ]);
    }

    public function listAbsensi(Request $request, $pertemuanId)
    {
        $pertemuan = \App\Models\Siakad\Pertemuan::with('kelas.mataKuliah')->findOrFail($pertemuanId);
        $attendanceByMahasiswa = \App\Models\Siakad\AbsensiMahasiswa::with('mahasiswa:id,nim,nama_lengkap')
            ->where('pertemuan_id', $pertemuanId)
            ->where('is_submitted', true)
            ->get();
        $attendanceByMahasiswa = $attendanceByMahasiswa->keyBy('mahasiswa_id');
        $absensi = KrsDetail::query()
            ->where('kelas_id', $pertemuan->kelas_id)
            ->whereHas('krs', fn ($krs) => $krs->whereIn('status', ['disetujui', 'diajukan']))
            ->with('krs.mahasiswa:id,nim,nama_lengkap')
            ->get()
            ->map(function (KrsDetail $detail) use ($attendanceByMahasiswa, $pertemuanId) {
                $mahasiswa = $detail->krs?->mahasiswa;
                if (!$mahasiswa) {
                    return null;
                }

                $attendance = $attendanceByMahasiswa->get($mahasiswa->id);

                return [
                    'id' => $attendance?->id,
                    'pertemuan_id' => (int) $pertemuanId,
                    'mahasiswa_id' => $mahasiswa->id,
                    'status' => $attendance?->status,
                    'catatan' => $attendance?->catatan,
                    'is_submitted' => $attendance !== null,
                    'mahasiswa' => $mahasiswa,
                ];
            })
            ->filter()
            ->unique('mahasiswa_id')
            ->sortBy(fn (array $row) => mb_strtolower($row['mahasiswa']->nama_lengkap))
            ->values();
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $absensi = $absensi->filter(fn (array $row) => str_contains(
                mb_strtolower($row['mahasiswa']->nama_lengkap.' '.$row['mahasiswa']->nim),
                mb_strtolower($search)
            ))->values();
        }

        $total = $absensi->count();
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);
        $pageRows = $absensi->forPage($page, $perPage)->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar absensi mahasiswa berhasil dimuat.',
            'data' => [
                'pertemuan' => $pertemuan,
                'absensi' => $pageRows,
            ],
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total > 0 ? (($page - 1) * $perPage) + 1 : 0,
                'to' => min($page * $perPage, $total),
            ],
        ]);
    }

    public function storeAbsensi(StoreAbsensiRequest $request, $pertemuanId)
    {
        $pertemuan = \App\Models\Siakad\Pertemuan::findOrFail($pertemuanId);
        app(\App\Services\Simpeg\PresensiPengajaranService::class)->assertWriteAllowed(
            $pertemuan,
            (int) $request->user()->id
        );
        $kelas = Kelas::findOrFail($pertemuan->kelas_id);
        $this->checkRpsApproved($kelas);

        $validated = $request->validated();

        foreach ($validated['absensi'] as $item) {
            \App\Models\Siakad\AbsensiMahasiswa::updateOrCreate(
                ['pertemuan_id' => $pertemuanId, 'mahasiswa_id' => $item['mahasiswa_id']],
                [
                    'status' => $item['status'],
                    'is_submitted' => true,
                    'catatan' => $item['catatan'] ?? null,
                ]
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data absensi mahasiswa berhasil disimpan.'
        ]);
    }
}
