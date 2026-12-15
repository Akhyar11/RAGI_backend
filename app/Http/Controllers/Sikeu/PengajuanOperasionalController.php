<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\StoreLpjOperasionalRequest;
use App\Http\Requests\Sikeu\StorePengajuanOperasionalRequest;
use App\Models\Sikeu\LaporanBuktiPelaksanaan;
use App\Models\Sikeu\PengajuanPencairanKas;
use App\Services\Sikeu\PengajuanOperasionalService;
use Illuminate\Http\Request;

class PengajuanOperasionalController extends Controller
{
    public function __construct(private PengajuanOperasionalService $service) {}

    private function authorizeAnyPermission(Request $request, array $permissions, string $message = 'Anda tidak memiliki hak akses untuk fitur pengajuan operasional.'): ?\Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Token tidak valid atau sesi telah berakhir.'], 401);
        }
        if ($user->isSuperAdmin() || $user->isAdmin()) {
            return null;
        }
        foreach ($permissions as $perm) {
            if ($user->hasPermission($perm)) {
                return null;
            }
        }

        return response()->json(['status' => 'error', 'message' => $message], 403);
    }

    /**
     * GET /api/v1/sikeu/pengajuan-operasional
     */
    public function index(Request $request)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.read', 'sikeu.pengajuan.create', 'sikeu.pengajuan.approve', 'sikeu.kas.manage', 'sikeu.pengajuan.finance.read'])) {
            return $denied;
        }
        $user = $request->user();
        $canViewAllPengajuan = $user && (
            $user->isSuperAdmin()
            || $user->hasPermission('sikeu.pengajuan.finance.read')
        );

        $query = PengajuanPencairanKas::with([
            'items',
            'fakultas',
            'ruangan',
            'unitKas',
            'lpj',
            'parent',
            'reimbursements',
            'suratTugas.pegawai.unitKerja',
            'pemohon',
        ]);

        if (!$canViewAllPengajuan && $user) {
            $query->where('pemohon_id', $user->id);
        }

        if ($request->filled('tab')) {
            if ($request->tab === 'simpeg') {
                $query->where('kanal', 'simpeg_surat_tugas');
            } elseif ($request->tab === 'hibah_sippm') {
                $query->where('sumber_type', PengajuanPencairanKas::SUMBER_HIBAH_SIPPM);
            } elseif ($request->tab === 'operasional') {
                // Tab operasional murni: tanpa panjar dinas DAN tanpa batch sumber
                // (batch gaji dkk. lewat filter `sumber` / antrean terpadu).
                $query->where(function ($q) {
                    $q->whereNull('kanal')->orWhere('kanal', '!=', 'simpeg_surat_tugas');
                })->whereNull('sumber_type');
            }
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('nomor_pengajuan', 'like', "%{$s}%")
                    ->orWhere('judul_pengajuan', 'like', "%{$s}%")
                    ->orWhere('deskripsi', 'like', "%{$s}%");
            });
        }
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }
        if ($request->filled('status_in')) {
            $statusList = collect(explode(',', (string) $request->status_in))
                ->map(fn ($s) => trim($s))
                ->filter()
                ->values()
                ->all();
            if (!empty($statusList)) {
                $query->whereIn('status', $statusList);
            }
        }
        if ($request->filled('kategori') && $request->kategori !== 'all') {
            $query->where('kategori_pengajuan', $request->kategori);
        }
        // Antrean terpadu: saring berdasarkan sumber dokumen (mis. gaji_simpeg).
        if ($request->filled('sumber') && $request->sumber !== 'all') {
            $query->where('sumber_type', $request->sumber);
        }
        if ($request->filled('jenis_pengajuan') && $request->jenis_pengajuan !== 'all') {
            $query->where('jenis_pengajuan', $request->jenis_pengajuan);
        }
        if ($request->filled('parent_pengajuan_id')) {
            $query->where('parent_pengajuan_id', $request->parent_pengajuan_id);
        }
        // Belum dicairkan: sudah disetujui direktur tapi dana belum keluar.
        if ($request->boolean('belum_cair')) {
            $query->where('status', 'disetujui');
        }
        // Butuh reimburse: realisasi LPJ melebihi pencairan (sisa negatif).
        if ($request->boolean('butuh_reimburse')) {
            $query->where('sisa_nominal', '<', 0);
        }
        // LPJ defisit tapi belum ada pengajuan reimbursement aktif.
        if ($request->boolean('belum_diajukan_reimburse')) {
            $query->where('sisa_nominal', '<', 0)
                ->whereDoesntHave('reimbursements', fn ($q) => $q->whereNotIn('status', ['ditolak']));
        }
        if ($request->filled('dari')) {
            $query->whereDate('created_at', '>=', $request->dari);
        }
        if ($request->filled('sampai')) {
            $query->whereDate('created_at', '<=', $request->sampai);
        }

        $allowed = ['created_at', 'nominal_diajukan', 'judul_pengajuan', 'status'];
        $sortBy = in_array($request->sort_by, $allowed) ? $request->sort_by : 'created_at';
        $sortOrder = $request->sort_order === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $perPage = min(100, $request->integer('per_page', 15));
        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Data pengajuan operasional berhasil dimuat',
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
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional
     */
    public function store(StorePengajuanOperasionalRequest $request)
    {
        try {
            $pengajuan = $this->service->create($request->validated(), $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Pengajuan operasional berhasil dibuat',
                'data' => $pengajuan,
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            \Log::error('Gagal membuat pengajuan operasional: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Gagal membuat pengajuan: ' . $e->getMessage()], 500);
        }
    }

    /**
     * GET /api/v1/sikeu/pengajuan-operasional/{id}
     */
    public function show(Request $request, $id)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.read', 'sikeu.pengajuan.create', 'sikeu.pengajuan.approve', 'sikeu.kas.manage', 'sikeu.pengajuan.finance.read'])) {
            return $denied;
        }
        $item = PengajuanPencairanKas::with(['items', 'items.gajiPegawai.pegawai', 'fakultas', 'ruangan', 'unitKas', 'historyApproval', 'lpj.details', 'parent', 'reimbursements.unitKas'])->findOrFail($id);
        $user = $request->user();
        $canViewAllPengajuan = $user && (
            $user->isSuperAdmin()
            || $user->hasPermission('sikeu.pengajuan.finance.read')
        );
        if (!$canViewAllPengajuan && (int) $item->pemohon_id !== (int) $user->id) {
            abort(404);
        }

        // Ref akuntansi: semua jurnal yang merujuk pengajuan ini maupun
        // anak reimbursement-nya (pencairan JRN-EXP + reimbursement JRN-RMB + realisasi + penggajian JRN-GAJI).
        $refIds = array_merge([$item->id], $item->reimbursements->pluck('id')->all());
        $jurnal = \App\Models\Sikeu\JurnalUmum::with(['details.akun'])
            ->whereIn('jenis_sumber', ['pencairan_kas', 'reimbursement'])
            ->whereIn('referensi_id', $refIds)
            ->orderBy('id', 'asc')
            ->get();
        $jurnalGajiIds = $item->items->pluck('gajiPegawai.jurnal_id')->filter()->all();
        if (!empty($jurnalGajiIds)) {
            $jurnal = $jurnal->concat(
                \App\Models\Sikeu\JurnalUmum::with(['details.akun'])->whereIn('id', $jurnalGajiIds)->orderBy('id', 'asc')->get()
            );
        }
        $item->setRelation('jurnal', $jurnal);

        return response()->json(['status' => 'success', 'data' => $item]);
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional/{id}/approve
     * Body: { aksi: approve|reject, catatan?: string }
     */
    public function approve(Request $request, $id)
    {
        $request->validate([
            'aksi' => 'required|in:approve,reject',
            'catatan' => 'nullable|string|max:1000',
            'unit_kas_id' => 'nullable|integer|exists:sikeu_unit_kas,id',
            'nominal_disetujui' => 'nullable|numeric|min:1',
        ]);

        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.approve', 'sikeu.kas.manage'], 'Anda tidak memiliki hak akses untuk memproses persetujuan pengajuan.')) {
            return $denied;
        }

        try {
            $pengajuan = PengajuanPencairanKas::findOrFail($id);
            $result = $this->service->approve(
                $pengajuan,
                $request->aksi,
                $request->catatan,
                $request,
                $request->only(['unit_kas_id', 'nominal_disetujui'])
            );

            return response()->json([
                'status' => 'success',
                'message' => $request->aksi === 'approve' ? 'Pengajuan disetujui ke tahap berikutnya' : 'Pengajuan ditolak',
                'data' => $result,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Gagal memproses approval: ' . $e->getMessage()], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional/{id}/pencairan
     */
    public function pencairan(Request $request, $id)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.approve', 'sikeu.kas.manage'], 'Anda tidak memiliki hak akses untuk mencairkan dana pengajuan.')) {
            return $denied;
        }

        $request->validate([
            'nominal_cair' => 'nullable|numeric|min:1',
            'tanggal_pencairan' => 'nullable|date',
            'bukti_pencairan' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'referensi_eksternal' => 'nullable|string|max:100',
            'unit_kas_id' => 'nullable|integer|exists:sikeu_unit_kas,id',
            'nama_bank_penerima' => 'nullable|string|max:50',
            'nomor_rekening_penerima' => 'nullable|string|max:50',
            'nama_rekening_penerima' => 'nullable|string|max:100',
        ]);

        try {
            $pengajuan = PengajuanPencairanKas::findOrFail($id);
            $result = $this->service->cairkan($pengajuan, $request->only(['nominal_cair', 'tanggal_pencairan', 'referensi_eksternal', 'unit_kas_id', 'nama_bank_penerima', 'nomor_rekening_penerima', 'nama_rekening_penerima']), $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Dana berhasil dicairkan dan jurnal otomatis diterbitkan',
                'data' => $result,
            ]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Gagal mencairkan: ' . $e->getMessage()], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional/{id}/lpj
     */
    public function simpanLpj(StoreLpjOperasionalRequest $request, $id)
    {
        try {
            $pengajuan = PengajuanPencairanKas::findOrFail($id);
            $user = $request->user();
            $isOwner = $user && (int) $pengajuan->pemohon_id === (int) $user->id;
            if (!$isOwner && ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.create', 'sikeu.pengajuan.approve', 'sikeu.kas.manage'], 'Anda tidak memiliki hak akses untuk mengirim LPJ pengajuan ini.'))) {
                return $denied;
            }
            $payload = $request->validated();
            // Normalisasi tambahan dari multipart (tambahan[0][keterangan] dst.)
            if ($request->has('tambahan')) {
                $payload['tambahan'] = array_values($request->input('tambahan', []));
            }
            $lpj = $this->service->simpanLpj($pengajuan, $payload, $request);

            return response()->json([
                'status' => 'success',
                'message' => 'LPJ berhasil disimpan, menunggu verifikasi keuangan',
                'data' => $lpj,
            ], 201);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            \Log::error('Gagal simpan LPJ: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Gagal menyimpan LPJ: ' . $e->getMessage()], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional/{id}/reimburse
     * Buat pengajuan reimbursement (RMB-*) atas selisih kurang bayar LPJ.
     */
    public function ajukanReimburse(Request $request, $id)
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->hasPermission('sikeu.pengajuan.create')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk mengajukan reimbursement keuangan.',
            ], 403);
        }

        $request->validate([
            'nominal_diajukan' => 'nullable|numeric|min:1',
            'unit_kas_id' => 'nullable|integer|exists:sikeu_unit_kas,id',
            'deskripsi' => 'nullable|string|min:10|max:2000',
            'file_lampiran' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'nama_bank_penerima' => 'nullable|string|max:50',
            'nomor_rekening_penerima' => 'nullable|string|max:50',
            'nama_rekening_penerima' => 'nullable|string|max:100',
        ]);

        try {
            $asal = PengajuanPencairanKas::findOrFail($id);
            $result = $this->service->ajukanReimbursement(
                $asal,
                $request->only(['nominal_diajukan', 'unit_kas_id', 'deskripsi', 'nama_bank_penerima', 'nomor_rekening_penerima', 'nama_rekening_penerima']),
                $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Pengajuan reimbursement berhasil dibuat dan menunggu verifikasi keuangan',
                'data' => $result,
            ], 201);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            \Log::error('Gagal ajukan reimbursement: ' . $e->getMessage());

            return response()->json(['status' => 'error', 'message' => 'Gagal mengajukan reimbursement: ' . $e->getMessage()], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/lpj/{id}/verifikasi
     * Body: { aksi: approve|reject, catatan?: string }
     */
    public function verifikasiLpj(Request $request, $id)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.approve', 'sikeu.kas.manage'], 'Anda tidak memiliki hak akses untuk memverifikasi LPJ.')) {
            return $denied;
        }

        $request->validate([
            'aksi' => 'required|in:approve,reject',
            'catatan' => 'nullable|string|max:1000',
        ]);

        try {
            $lpj = LaporanBuktiPelaksanaan::with('pengajuan')->findOrFail($id);
            $result = $this->service->verifikasiLpj($lpj, $request->aksi, $request->catatan, $request);

            return response()->json([
                'status' => 'success',
                'message' => $request->aksi === 'approve' ? 'LPJ disetujui dan jurnal realisasi otomatis diterbitkan' : 'LPJ ditolak, pengaju perlu revisi',
                'data' => $result,
            ]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Gagal verifikasi LPJ: ' . $e->getMessage()], 500);
        }
    }

    /**
     * GET /api/v1/sikeu/referensi/fakultas & ruangan untuk dropdown pengajuan.
     */
    public function listFakultas()
    {
        $data = \App\Models\Siakad\Fakultas::where('is_active', true)->orderBy('nama')->get(['id', 'kode', 'nama']);

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    public function listRuangan()
    {
        $data = \App\Models\Ruangan::orderBy('nama')->get(['id', 'kode', 'nama']);

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    public function listKategoriPengajuan(Request $request)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.read', 'sikeu.pengajuan.create', 'sikeu.pengajuan.approve', 'sikeu.kas.manage'])) {
            return $denied;
        }

        $data = [
            ['id' => 'pengadaan_barang', 'nama' => 'Pengadaan Barang'],
            ['id' => 'non_barang', 'nama' => 'Non-Barang'],
        ];

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional/{id}/setujui-panjar-simpeg
     */
    public function setujuiPanjarSimpeg(Request $request, $id)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.approve', 'sikeu.kas.manage'], 'Anda tidak memiliki hak akses untuk menyetujui panjar dinas.')) {
            return $denied;
        }

        $request->validate([
            'unit_kas_id' => 'required|integer|exists:sikeu_unit_kas,id',
            'nominal_disetujui' => 'required|numeric|min:1',
            'catatan' => 'nullable|string|max:1000',
        ]);

        try {
            $pengajuan = PengajuanPencairanKas::findOrFail($id);
            $result = $this->service->setujuiPanjarSimpeg($pengajuan, $request->only(['unit_kas_id', 'nominal_disetujui', 'catatan']), $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Panjar perjalanan dinas berhasil disetujui, menunggu konfirmasi pegawai',
                'data' => $result,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Gagal menyetujui panjar: ' . $e->getMessage()], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pengajuan-operasional/{id}/tutup-lpj-simpeg
     */
    public function tutupLpjSimpeg(Request $request, $id)
    {
        if ($denied = $this->authorizeAnyPermission($request, ['sikeu.pengajuan.approve', 'sikeu.kas.manage'], 'Anda tidak memiliki hak akses untuk menutup LPJ dinas.')) {
            return $denied;
        }

        $request->validate([
            'catatan' => 'nullable|string|max:1000',
            'nominal_pelunasan' => 'nullable|numeric|min:0',
            'file_bukti_pelunasan' => 'nullable|file|mimes:jpeg,png,jpg,pdf|max:10240',
        ]);

        try {
            $pengajuan = PengajuanPencairanKas::findOrFail($id);
            $result = $this->service->tutupLpjSimpeg($pengajuan, $request->only(['catatan', 'nominal_pelunasan']), $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi perjalanan dinas berhasil diverifikasi dan diselesaikan',
                'data' => $result,
            ]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Gagal menutup LPJ: ' . $e->getMessage()], 500);
        }
    }
}
