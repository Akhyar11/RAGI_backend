<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Models\Sikeu\PotonganMahasiswa;
use App\Models\Sikeu\PotonganTagihan;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Siakad\Mahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PembayaranMahasiswaPotonganController extends Controller
{
    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/potongan
     * List potongan mahasiswa dengan pagination, search, filter status, dan summary.
     */
    public function index(Request $request)
    {
        $perPage = min(100, $request->integer('per_page', 15));
        $query = PotonganMahasiswa::with([
            'mahasiswa.programStudi',
            'calonMahasiswa.programStudi',
            'potonganTagihan.tagihan',
            'inputter',
        ]);

        // Filter Pencarian (Nama Potongan, Nama Mahasiswa, NIM, No SK)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama_potongan', 'like', "%{$search}%")
                  ->orWhere('nama_mahasiswa', 'like', "%{$search}%")
                  ->orWhere('nim', 'like', "%{$search}%")
                  ->orWhere('nomor_sk', 'like', "%{$search}%")
                  ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        // Filter Status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter Tipe Referensi (SIAKAD vs SPMB)
        if ($request->filled('tipe_referensi') && $request->tipe_referensi !== 'all') {
            $query->where('tipe_referensi', $request->tipe_referensi);
        }

        // Sorting
        $allowedSort = ['id', 'created_at', 'nilai_potongan', 'nama_mahasiswa', 'nama_potongan'];
        $sortBy = in_array($request->sort_by, $allowedSort) ? $request->sort_by : 'created_at';
        $sortOrder = strtolower($request->sort_order) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $paginated = $query->paginate($perPage);

        $items = collect($paginated->items())->map(function ($item) {
            $isCalon = $item->tipe_referensi === 'calon_mahasiswa' || (bool)$item->calon_mahasiswa_id;
            $mhs = $isCalon ? $item->calonMahasiswa : $item->mahasiswa;
            $prodi = $mhs?->programStudi?->nama ?? '-';

            // Hitung total potongan real yang tersinkron ke tagihan
            $totalApplied = $item->potonganTagihan->sum('nominal_potongan');

            return [
                'id' => $item->id,
                'mahasiswa_id' => $item->mahasiswa_id,
                'calon_mahasiswa_id' => $item->calon_mahasiswa_id,
                'is_calon_mahasiswa' => $isCalon,
                'tipe_referensi' => $item->tipe_referensi ?? ($isCalon ? 'calon_mahasiswa' : 'mahasiswa'),
                'nim' => $item->nim ?? '-',
                'nama_mahasiswa' => $item->nama_mahasiswa ?? ($mhs?->nama_lengkap ?? 'Mahasiswa #' . $item->id),
                'prodi' => $prodi,
                'nama_potongan' => $item->nama_potongan,
                'tipe_potongan' => $item->tipe_potongan,
                'nilai_potongan' => (float)$item->nilai_potongan,
                'total_terpotong_tagihan' => (float)($totalApplied > 0 ? $totalApplied : $item->nilai_potongan),
                'jumlah_tagihan_dipotong' => $item->potonganTagihan->count(),
                'nomor_sk' => $item->nomor_sk,
                'nomor_surat_arsip_id' => $item->nomor_surat_arsip_id,
                'nomor_surat_arsip' => $item->nomor_surat_arsip,
                'keterangan' => $item->keterangan,
                'status' => $item->status,
                'diinput_oleh_nama' => $item->inputter?->name ?? 'Admin Keuangan',
                'created_at' => $item->created_at ? $item->created_at->format('Y-m-d H:i') : null,
                'tagihan_list' => $item->potonganTagihan->map(function ($pt) {
                    return [
                        'tagihan_id' => $pt->tagihan_id,
                        'nomor_tagihan' => $pt->tagihan?->nomor_tagihan ?? '-',
                        'nominal_potongan' => (float)$pt->nominal_potongan,
                        'status_tagihan' => $pt->tagihan?->status ?? '-',
                    ];
                }),
            ];
        });

        // Summary KPI counts
        $totalPotongan = PotonganMahasiswa::count();
        $totalAktif = PotonganMahasiswa::where('status', 'aktif')->count();
        $totalNominal = (float)PotonganTagihan::sum('nominal_potongan');
        $totalMhsUnik = PotonganMahasiswa::distinct('mahasiswa_id')->count('mahasiswa_id')
            + PotonganMahasiswa::whereNull('mahasiswa_id')->distinct('calon_mahasiswa_id')->count('calon_mahasiswa_id');

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar potongan mahasiswa berhasil dimuat',
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'summary' => [
                'total_potongan' => $totalPotongan,
                'total_aktif' => $totalAktif,
                'total_nominal_terpotong' => $totalNominal,
                'total_mahasiswa' => $totalMhsUnik,
            ],
            'filters' => [
                'search' => $request->search,
                'status' => $request->status,
                'tipe_referensi' => $request->tipe_referensi,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    /**
     * GET /api/v1/sikeu/pembayaran-mahasiswa/potongan/{id}
     * Menampilkan detail potongan beserta rincian tagihan yang dipotong.
     */
    public function show($id)
    {
        $item = PotonganMahasiswa::with([
            'mahasiswa.programStudi',
            'calonMahasiswa.programStudi',
            'potonganTagihan.tagihan.details.masterBiaya',
            'inputter',
        ])->findOrFail($id);

        $isCalon = $item->tipe_referensi === 'calon_mahasiswa' || (bool)$item->calon_mahasiswa_id;
        $mhs = $isCalon ? $item->calonMahasiswa : $item->mahasiswa;

        return response()->json([
            'status' => 'success',
            'message' => 'Detail potongan mahasiswa berhasil dimuat',
            'data' => [
                'id' => $item->id,
                'mahasiswa_id' => $item->mahasiswa_id,
                'calon_mahasiswa_id' => $item->calon_mahasiswa_id,
                'is_calon_mahasiswa' => $isCalon,
                'tipe_referensi' => $item->tipe_referensi ?? ($isCalon ? 'calon_mahasiswa' : 'mahasiswa'),
                'nim' => $item->nim ?? '-',
                'nama_mahasiswa' => $item->nama_mahasiswa ?? ($mhs?->nama_lengkap ?? '-'),
                'prodi' => $mhs?->programStudi?->nama ?? '-',
                'nama_potongan' => $item->nama_potongan,
                'tipe_potongan' => $item->tipe_potongan,
                'nilai_potongan' => (float)$item->nilai_potongan,
                'nomor_sk' => $item->nomor_sk,
                'nomor_surat_arsip_id' => $item->nomor_surat_arsip_id,
                'nomor_surat_arsip' => $item->nomor_surat_arsip,
                'keterangan' => $item->keterangan,
                'status' => $item->status,
                'diinput_oleh_nama' => $item->inputter?->name ?? 'Admin Keuangan',
                'created_at' => $item->created_at ? $item->created_at->format('Y-m-d H:i:s') : null,
                'tagihan_list' => $item->potonganTagihan->map(function ($pt) {
                    $tagihan = $pt->tagihan;
                    $totalBersih = $tagihan ? (float)($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan) : 0;
                    $sisa = $tagihan ? max(0, $totalBersih - (float)$tagihan->total_bayar) : 0;
                    return [
                        'id' => $pt->id,
                        'tagihan_id' => $pt->tagihan_id,
                        'nomor_tagihan' => $tagihan?->nomor_tagihan ?? '-',
                        'nominal_potongan' => (float)$pt->nominal_potongan,
                        'total_tagihan' => (float)($tagihan?->total_tagihan ?? 0),
                        'total_bayar' => (float)($tagihan?->total_bayar ?? 0),
                        'sisa' => $sisa,
                        'status_tagihan' => $tagihan?->status ?? '-',
                        'jatuh_tempo' => $tagihan?->jatuh_tempo ? (is_object($tagihan->jatuh_tempo) && method_exists($tagihan->jatuh_tempo, 'format') ? $tagihan->jatuh_tempo->format('Y-m-d') : (string)$tagihan->jatuh_tempo) : null,
                        'created_at' => $pt->created_at ? $pt->created_at->format('Y-m-d H:i') : null,
                    ];
                }),
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/potongan
     * Menambahkan potongan baru dan mengaplikasikannya langsung ke tagihan terpilih.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mahasiswa_id' => 'nullable|integer|required_without:calon_mahasiswa_id',
            'calon_mahasiswa_id' => 'nullable|integer|required_without:mahasiswa_id',
            'is_calon_mahasiswa' => 'nullable|boolean',
            'tipe_referensi' => 'nullable|string|in:mahasiswa,calon_mahasiswa',
            'nama_potongan' => 'required|string|max:150',
            'nomor_sk' => 'required|string|max:100',
            'nomor_surat_arsip_id' => 'nullable|integer|exists:core_arsip_nomor_surat,id',
            'nomor_surat_arsip' => 'nullable|string|max:150',
            'keterangan' => 'nullable|string|max:500',
            'status' => 'nullable|in:aktif,nonaktif',
            'target_bills' => 'required|array|min:1',
            'target_bills.*.tagihan_id' => 'required|integer|exists:sikeu_tagihan_mahasiswa,id',
            'target_bills.*.nominal_potongan' => 'required|numeric|min:1',
            'target_bills.*.mode_potongan' => 'nullable|string|in:seluruhnya,nominal',
        ], [
            'nomor_surat_arsip_id.required' => 'Nomor surat dari Modul Arsip wajib diisi untuk potongan wajib.',
            'nomor_surat_arsip_id.exists' => 'Nomor surat arsip yang dipilih tidak valid atau tidak ditemukan.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi data potongan mahasiswa gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $isCalon = $request->boolean('is_calon_mahasiswa') || $request->input('tipe_referensi') === 'calon_mahasiswa' || $request->filled('calon_mahasiswa_id');
        $mhsId = $request->input('mahasiswa_id');
        $calonId = $request->input('calon_mahasiswa_id');

        if ($isCalon && !$calonId) {
            $calonId = $mhsId;
            $mhsId = null;
        }

        // Ambil identitas mahasiswa
        $nim = '-';
        $namaMahasiswa = 'Mahasiswa';
        if ($isCalon && $calonId) {
            $calon = PendaftaranCalonMhs::find($calonId);
            if (!$calon) {
                return response()->json(['status' => 'error', 'message' => 'Calon mahasiswa SPMB tidak ditemukan.'], 404);
            }
            $nim = $calon->nim ?: ($calon->no_pendaftaran ?: ('SPMB-' . $calonId));
            $namaMahasiswa = $calon->nama_lengkap ?? ('Calon Mahasiswa #' . $calonId);
        } elseif ($mhsId) {
            $mhs = Mahasiswa::find($mhsId);
            if (!$mhs) {
                return response()->json(['status' => 'error', 'message' => 'Mahasiswa SIAKAD tidak ditemukan.'], 404);
            }
            $nim = $mhs->nim ?: ('MHS-' . $mhsId);
            $namaMahasiswa = $mhs->nama_lengkap ?? ('Mahasiswa #' . $mhsId);
        }

        $targetBillsInput = $request->input('target_bills', []);

        // Validasi kepemilikan tagihan dan batasan sisa tagihan
        $validatedBills = [];
        $totalNominalSemuaPotongan = 0;

        foreach ($targetBillsInput as $billInput) {
            $tagihan = TagihanMahasiswa::with(['virtualAccount'])->find($billInput['tagihan_id']);
            if (!$tagihan) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Tagihan dengan ID {$billInput['tagihan_id']} tidak ditemukan.",
                ], 404);
            }

            // Pastikan tagihan adalah milik mahasiswa yang dipilih
            if ($isCalon) {
                if ($tagihan->calon_mahasiswa_id != $calonId && $tagihan->mahasiswa_id != $calonId) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Tagihan #{$tagihan->nomor_tagihan} bukan milik calon mahasiswa yang dipilih.",
                    ], 422);
                }
            } else {
                if ($tagihan->mahasiswa_id != $mhsId) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Tagihan #{$tagihan->nomor_tagihan} bukan milik mahasiswa yang dipilih.",
                    ], 422);
                }
            }

            $maxPotonganAvailable = max(0, (float)$tagihan->total_tagihan - (float)$tagihan->total_potongan);
            if ($maxPotonganAvailable <= 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Tagihan #{$tagihan->nomor_tagihan} sudah mendapatkan potongan maksimal (100%).",
                ], 422);
            }

            $totalBersih = max(0, (float)($tagihan->total_tagihan + (float)($tagihan->total_denda ?? 0) - (float)$tagihan->total_potongan));
            $sisaTagihan = max(0, $totalBersih - (float)$tagihan->total_bayar);

            $mode = $billInput['mode_potongan'] ?? 'nominal';
            // Jika tagihan sudah lunas (misal mahasiswa sudah bayar namun kemudian dapat beasiswa), 
            // potongan penuh dihitung dari sisa plafon tagihan, sehingga menciptakan saldo lebih bayar yang dapat dialihkan.
            $nominalPotongan = ($mode === 'seluruhnya')
                ? ($sisaTagihan > 0 ? $sisaTagihan : $maxPotonganAvailable)
                : (float)$billInput['nominal_potongan'];

            if ($nominalPotongan > $maxPotonganAvailable) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Nominal potongan (Rp " . number_format($nominalPotongan, 0, ',', '.') . ") pada tagihan #{$tagihan->nomor_tagihan} melebihi batas plafon tagihan yang belum terpotong (Rp " . number_format($maxPotonganAvailable, 0, ',', '.') . ").",
                ], 422);
            }

            $validatedBills[] = [
                'tagihan' => $tagihan,
                'nominal_potongan' => $nominalPotongan,
                'sisa_awal' => $sisaTagihan,
            ];

            $totalNominalSemuaPotongan += $nominalPotongan;
        }

        try {
            DB::beginTransaction();

            // 1. Simpan Master Record Potongan Mahasiswa
            $nomorSuratArsipPotong = null;
            if ($request->filled('nomor_surat_arsip_id')) {
                $nomorSuratArsipPotong = \App\Models\Arsip\NomorSurat::find($request->nomor_surat_arsip_id);
                if (!$nomorSuratArsipPotong) {
                    DB::rollBack();
                    return response()->json(['status' => 'error', 'message' => 'Nomor surat arsip yang dipilih tidak valid.'], 422);
                }
            }

            $potongan = PotonganMahasiswa::create([
                'mahasiswa_id' => $isCalon ? null : $mhsId,
                'calon_mahasiswa_id' => $isCalon ? $calonId : null,
                'tipe_referensi' => $isCalon ? 'calon_mahasiswa' : 'mahasiswa',
                'nim' => $nim,
                'nama_mahasiswa' => $namaMahasiswa,
                'nama_potongan' => $request->nama_potongan,
                'tipe_potongan' => 'nominal',
                'nilai_potongan' => $totalNominalSemuaPotongan,
                'nomor_sk' => $request->nomor_sk,
                'nomor_surat_arsip_id' => $request->nomor_surat_arsip_id,
                'nomor_surat_arsip' => $request->nomor_surat_arsip ?? ($nomorSuratArsipPotong?->nomor_surat),
                'keterangan' => $request->keterangan,
                'status' => $request->input('status', 'aktif'),
                'diinput_oleh' => auth()->id(),
            ]);

            // 2. Terapkan Potongan pada Masing-Masing Tagihan Terpilih
            $impactedBills = [];

            foreach ($validatedBills as $vb) {
                $tagihan = $vb['tagihan'];
                $nomPotongan = $vb['nominal_potongan'];

                // Buat item potongan tagihan
                $pt = PotonganTagihan::create([
                    'tagihan_id' => $tagihan->id,
                    'potongan_mahasiswa_id' => $potongan->id,
                    'tipe' => 'diskon',
                    'nominal_potongan' => $nomPotongan,
                    'keterangan' => 'Potongan: ' . $potongan->nama_potongan . ($potongan->nomor_sk ? " (SK: {$potongan->nomor_sk})" : ''),
                    'diinput_oleh' => auth()->id(),
                ]);

                // Update total potongan pada tagihan
                $newTotalPotongan = (float)PotonganTagihan::where('tagihan_id', $tagihan->id)->sum('nominal_potongan');
                $tagihan->total_potongan = $newTotalPotongan;

                $totalBersihBaru = (float)($tagihan->total_tagihan + $tagihan->total_denda - $newTotalPotongan);
                $newSisa = max(0, $totalBersihBaru - (float)$tagihan->total_bayar);

                // Update status tagihan
                if ($newSisa <= 0) {
                    $tagihan->status = 'lunas';
                } elseif ((float)$tagihan->total_bayar > 0) {
                    $tagihan->status = 'sebagian';
                }
                $tagihan->save();

                // Update nominal Virtual Account aktif
                foreach ($tagihan->virtualAccounts as $va) {
                    $va->nominal = $newSisa;
                    if ($newSisa <= 0) {
                        $va->status = 'dibayar';
                    }
                    $va->save();
                }

                $impactedBills[] = [
                    'tagihan_id' => $tagihan->id,
                    'nomor_tagihan' => $tagihan->nomor_tagihan,
                    'nominal_potongan' => $nomPotongan,
                    'sisa_akhir' => $newSisa,
                    'status_akhir' => $tagihan->status,
                ];

                // Jurnal potongan: Dr Beban Beasiswa & Potongan / Cr Piutang
                \App\Services\Sikeu\JurnalSikeuService::jurnalPotongan($tagihan, $nomPotongan, 'Potongan: ' . $potongan->nama_potongan);
            }

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'create',
                tableName: 'sikeu_potongan_mahasiswa',
                recordId: $potongan->id,
                newValues: [
                    'nama_potongan' => $potongan->nama_potongan,
                    'total_nominal_potongan' => $totalNominalSemuaPotongan,
                    'impacted_bills' => $impactedBills,
                ],
                request: $request,
            );

            return response()->json([
                'status' => 'success',
                'message' => "Potongan \"{$potongan->nama_potongan}\" berhasil disimpan dan diterapkan pada " . count($impactedBills) . " tagihan.",
                'data' => [
                    'potongan' => $potongan->load(['potonganTagihan']),
                    'total_nominal_potongan' => $totalNominalSemuaPotongan,
                    'impacted_bills' => $impactedBills,
                ],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses potongan mahasiswa: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * DELETE /api/v1/sikeu/pembayaran-mahasiswa/potongan/{id}
     * Menghapus potongan mahasiswa dan mereverse nilai tagihan & Virtual Account.
     */
    public function destroy($id)
    {
        $item = PotonganMahasiswa::with(['potonganTagihan.tagihan.virtualAccount'])->findOrFail($id);

        try {
            DB::beginTransaction();

            $potonganTagihans = $item->potonganTagihan;

            foreach ($potonganTagihans as $pt) {
                $tagihan = $pt->tagihan;
                $reversedNominal = (float)$pt->nominal_potongan;
                $pt->delete();

                if ($tagihan) {
                    $newTotalPotongan = (float)PotonganTagihan::where('tagihan_id', $tagihan->id)->sum('nominal_potongan');
                    $tagihan->total_potongan = $newTotalPotongan;

                    $totalBersih = (float)($tagihan->total_tagihan + $tagihan->total_denda - $newTotalPotongan);
                    $newSisa = max(0, $totalBersih - (float)$tagihan->total_bayar);

                    // Revert status tagihan
                    if ($newSisa <= 0) {
                        $tagihan->status = 'lunas';
                    } elseif ((float)$tagihan->total_bayar > 0) {
                        $tagihan->status = 'sebagian';
                    } else {
                        $tagihan->status = 'belum_bayar';
                    }
                    $tagihan->save();

                    // Revert active Virtual Accounts
                    foreach ($tagihan->virtualAccounts as $va) {
                        $va->nominal = $newSisa;
                        if ($newSisa > 0 && $va->status === 'dibayar') {
                            $va->status = 'aktif';
                        }
                        $va->save();
                    }

                    // Pembalik jurnal potongan: Dr Piutang / Cr Beban
                    \App\Services\Sikeu\JurnalSikeuService::jurnalPembatalanPotongan($tagihan, $reversedNominal, 'Pembatalan potongan ' . $item->nama_potongan);
                }
            }

            $item->delete();

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'delete',
                tableName: 'sikeu_potongan_mahasiswa',
                recordId: $id,
                oldValues: ['nama_potongan' => $item->nama_potongan, 'nilai_potongan' => (float) $item->nilai_potongan],
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Potongan mahasiswa berhasil dibatalkan dan saldo tagihan telah disesuaikan kembali.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus potongan mahasiswa: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran-mahasiswa/potongan/batch-delete
     * Membatalkan banyak potongan mahasiswa sekaligus & membalik saldo/jurnal tagihan.
     */
    public function batchDestroy(Request $request)
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdmin() && ! $user->hasPermission('sikeu.master.manage'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin menghapus potongan mahasiswa.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer|distinct|exists:sikeu_potongan_mahasiswa,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi penghapusan potongan gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $items = PotonganMahasiswa::with(['potonganTagihan.tagihan.virtualAccounts'])
            ->whereIn('id', $request->input('ids'))
            ->get();

        $oldValues = $items
            ->mapWithKeys(fn ($item) => [$item->id => $item->getOriginal()])
            ->all();
        $sideEffectAudits = [];

        try {
            DB::beginTransaction();

            $deletedCount = $items->count();
            foreach ($items as $item) {
                foreach ($item->potonganTagihan as $pt) {
                    $tagihan = $pt->tagihan;
                    $reversedNominal = (float) $pt->nominal_potongan;
                    $ptOld = $pt->getOriginal();
                    $ptId = (int) $pt->id;
                    $pt->delete();
                    $sideEffectAudits[] = [
                        'action' => 'delete',
                        'table' => 'sikeu_potongan_tagihan',
                        'id' => $ptId,
                        'old' => $ptOld,
                        'new' => null,
                    ];

                    if ($tagihan) {
                        $tagihanOld = $tagihan->getOriginal();
                        $newTotalPotongan = (float) PotonganTagihan::where('tagihan_id', $tagihan->id)->sum('nominal_potongan');
                        $tagihan->total_potongan = $newTotalPotongan;

                        $totalBersih = (float) ($tagihan->total_tagihan + $tagihan->total_denda - $newTotalPotongan);
                        $newSisa = max(0, $totalBersih - (float) $tagihan->total_bayar);

                        if ($newSisa <= 0) {
                            $tagihan->status = TagihanMahasiswa::STATUS_LUNAS;
                        } elseif ((float) $tagihan->total_bayar > 0) {
                            $tagihan->status = TagihanMahasiswa::STATUS_SEBAGIAN;
                        } else {
                            $tagihan->status = TagihanMahasiswa::STATUS_BELUM_BAYAR;
                        }
                        $tagihan->save();
                        $sideEffectAudits[] = [
                            'action' => 'update',
                            'table' => 'sikeu_tagihan_mahasiswa',
                            'id' => (int) $tagihan->id,
                            'old' => $tagihanOld,
                            'new' => $tagihan->getChanges(),
                        ];

                        foreach ($tagihan->virtualAccounts as $va) {
                            $vaOld = $va->getOriginal();
                            $va->nominal = $newSisa;
                            if ($newSisa > 0 && $va->status === \App\Models\Sikeu\VirtualAccount::STATUS_DIBAYAR) {
                                $va->status = \App\Models\Sikeu\VirtualAccount::STATUS_AKTIF;
                            }
                            $va->save();
                            $sideEffectAudits[] = [
                                'action' => 'update',
                                'table' => 'sikeu_virtual_account',
                                'id' => (int) $va->id,
                                'old' => $vaOld,
                                'new' => $va->getChanges(),
                            ];
                        }

                        $jurnal = \App\Services\Sikeu\JurnalSikeuService::jurnalPembatalanPotongan(
                            $tagihan,
                            $reversedNominal,
                            'Pembatalan potongan ' . $item->nama_potongan
                        );
                        if ($jurnal) {
                            $sideEffectAudits[] = [
                                'action' => 'create',
                                'table' => $jurnal->getTable(),
                                'id' => (int) $jurnal->id,
                                'old' => null,
                                'new' => $jurnal->toArray(),
                            ];
                        }
                    }
                }

                $item->delete();
            }

            DB::commit();

            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'delete',
                    tableName: 'sikeu_potongan_mahasiswa',
                    recordId: null,
                    oldValues: $oldValues,
                    request: $request,
                );
                foreach ($sideEffectAudits as $entry) {
                    AuditLogService::record(
                        module: 'SIKEU',
                        action: $entry['action'],
                        tableName: $entry['table'],
                        recordId: $entry['id'],
                        oldValues: $entry['old'],
                        newValues: $entry['new'],
                        request: $request,
                    );
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log batch delete potongan: ' . $e->getMessage());
            }

            return response()->json([
                'status' => 'success',
                'message' => $deletedCount . ' potongan mahasiswa berhasil dibatalkan dan saldo tagihan telah disesuaikan kembali.',
                'data' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Gagal menghapus potongan mahasiswa terpilih: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus potongan mahasiswa terpilih.',
            ], 500);
        }
    }
}
