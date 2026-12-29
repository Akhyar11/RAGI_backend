<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\BatchDeletePembayaranLoketRequest;
use App\Http\Requests\Sikeu\DecideAuditorVoidRequest;
use App\Http\Requests\Sikeu\DeletePembayaranLoketRequest;
use App\Http\Requests\Sikeu\UploadBuktiLoketRequest;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\SettingTarif;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MahasiswaTipeTagihan;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\PotonganTagihan;
use App\Services\AuditLogService;
use App\Services\Sikeu\PembayaranLoketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PembayaranKasirController extends Controller
{
    /**
     * POST /api/v1/sikeu/pembayaran/kasir
     * Process an offline payment at the campus cashier counter (supports single and multi-bill batch).
     */
    public function processPayment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tagihan_id' => 'nullable|integer|exists:sikeu_tagihan_mahasiswa,id',
            'tagihan_ids' => 'nullable|array',
            'tagihan_ids.*' => 'integer|exists:sikeu_tagihan_mahasiswa,id',
            'jumlah_bayar' => 'required|numeric|min:1',
            'channel_bayar' => 'required|in:LOKET_TUNAI,LOKET_TRANSFER',
            'unit_kas_id' => 'nullable|integer|exists:sikeu_unit_kas,id',
            'potongan' => 'nullable|numeric|min:0',
            'alasan_potongan' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:500',
            'bukti_transfer' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi pembayaran kasir gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Tentukan daftar target tagihan
        $targetTagihanIds = [];
        if ($request->has('tagihan_ids') && is_array($request->tagihan_ids) && count($request->tagihan_ids) > 0) {
            $targetTagihanIds = $request->tagihan_ids;
        } elseif ($request->filled('tagihan_id')) {
            $targetTagihanIds = [(int)$request->tagihan_id];
        }

        if (empty($targetTagihanIds)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pilih minimal 1 tagihan untuk diproses.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $tagihans = TagihanMahasiswa::with(['details.masterBiaya'])
                ->whereIn('id', $targetTagihanIds)
                ->orderBy('id', 'asc')
                ->get();

            if ($tagihans->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tagihan tidak ditemukan.',
                ], 404);
            }

            // Validasi Tutup Buku
            $today = now()->toDateString();
            $periodeTutup = PeriodeAkuntansi::where('status', 'ditutup')
                ->where('tanggal_mulai', '<=', $today)
                ->where('tanggal_selesai', '>=', $today)
                ->first();

            if ($periodeTutup) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Periode akuntansi \"{$periodeTutup->nama_periode}\" sudah ditutup untuk tanggal ini. Tidak dapat memproses transaksi.",
                ], 403);
            }

            // Hitung total sisa seluruh tagihan terpilih
            $totalSisaAll = 0;
            $billBalances = [];
            foreach ($tagihans as $t) {
                $totalBersih = (float)($t->total_tagihan + $t->total_denda - $t->total_potongan);
                $sisa = max(0, $totalBersih - (float)$t->total_bayar);
                $billBalances[$t->id] = [
                    'tagihan' => $t,
                    'sisa' => $sisa,
                    'bersih' => $totalBersih,
                ];
                $totalSisaAll += $sisa;
            }

            $potonganTambahanTotal = (float)($request->potongan ?? 0);
            $totalSisaSetelahDiskon = max(0, $totalSisaAll - $potonganTambahanTotal);

            if ($request->jumlah_bayar > ($totalSisaAll + 100)) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Jumlah bayar (Rp " . number_format($request->jumlah_bayar, 0, ',', '.') . ") melebihi total sisa seluruh tagihan terpilih (Rp " . number_format($totalSisaAll, 0, ',', '.') . ").",
                ], 422);
            }

            // Generate kode transaksi unik kasir loket (shared batch code for kuitansi)
            $batchKodeTransaksi = 'TRX-LOKET-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            // Unit kas penerima: eksplisit dari kasir, atau resolve dari channel
            $unitKasKasir = null;
            if ($request->filled('unit_kas_id')) {
                $unitKasKasir = \App\Models\Sikeu\UnitKas::find($request->unit_kas_id);
            }
            if (!$unitKasKasir) {
                $unitKasKasir = \App\Services\Sikeu\JurnalSikeuService::resolveUnitKasUntukChannel(
                    $request->channel_bayar,
                    null
                );
            }

            if ($unitKasKasir && \App\Services\Sikeu\TutupKasService::isTerkunci((int) $unitKasKasir->id, $today)) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unit kas ini sudah tutup buku pada tanggal tersebut. Transaksi mundur tidak diizinkan.',
                ], 403);
            }

            $remainingBayar = (float)$request->jumlah_bayar;
            $remainingPotongan = $potonganTambahanTotal;
            $processedPembayarans = [];
            $paidBillNumbers = [];
            $rincianAlokasi = [];
            $totalSisaAkhir = 0;

            $allocationIndex = 0;
            $loketService = app(PembayaranLoketService::class);
            $uploadedBuktiPath = null;
            if ($request->hasFile('bukti_transfer')) {
                $uploadedBuktiPath = $loketService->storeBuktiTransfer($request->file('bukti_transfer'));
            }

            foreach ($tagihans as $tagihan) {
                $currentSisa = $billBalances[$tagihan->id]['sisa'];

                // 1. Alokasikan potongan diskon tambahan jika ada
                if ($remainingPotongan > 0 && $currentSisa > 0) {
                    $potonganItem = min($remainingPotongan, $currentSisa);
                    PotonganTagihan::create([
                        'tagihan_id' => $tagihan->id,
                        'tipe' => 'diskon',
                        'nominal_potongan' => $potonganItem,
                        'keterangan' => $request->alasan_potongan ?? 'Potongan Kasir Loket',
                        'diinput_oleh' => auth()->id(),
                    ]);
                    $tagihan->total_potongan = (float)$tagihan->total_potongan + $potonganItem;
                    $tagihan->save();
                    // Jurnal potongan: Dr Beban Beasiswa & Potongan / Cr Piutang
                    \App\Services\Sikeu\JurnalSikeuService::jurnalPotongan($tagihan, $potonganItem, $request->alasan_potongan ?? 'Potongan Kasir Loket');
                    $remainingPotongan -= $potonganItem;
                    $currentSisa = max(0, $currentSisa - $potonganItem);
                }

                // 2. Alokasikan pembayaran kasir
                $alokasiBayar = min($remainingBayar, $currentSisa);
                if ($alokasiBayar > 0) {
                    $allocationIndex++;
                    $kodeTransaksi = $batchKodeTransaksi . '-' . $allocationIndex;
                    $pembayaran = Pembayaran::create([
                        'tagihan_id' => $tagihan->id,
                        'unit_kas_id' => $unitKasKasir?->id,
                        'jumlah_bayar' => $alokasiBayar,
                        'waktu_bayar' => now(),
                        'channel_bayar' => $request->channel_bayar,
                        'status' => Pembayaran::STATUS_SUCCESS,
                        'kode_transaksi' => $kodeTransaksi,
                        'catatan' => $request->catatan,
                        'bukti_bayar_path' => $uploadedBuktiPath,
                        'bukti_uploaded_by' => $uploadedBuktiPath ? auth()->id() : null,
                        'bukti_uploaded_at' => $uploadedBuktiPath ? now() : null,
                        'diverifikasi_oleh' => auth()->id(),
                    ]);

                    if ($unitKasKasir) {
                        $unitKasKasir->increment('saldo_saat_ini', $alokasiBayar);
                    }

                    $newTotalBayar = (float)$tagihan->total_bayar + $alokasiBayar;
                    $totalBersihBaru = (float)($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);
                    $newStatus = $newTotalBayar >= $totalBersihBaru ? 'lunas' : ($newTotalBayar > 0 ? 'sebagian' : 'belum_bayar');

                    $tagihan->update([
                        'total_bayar' => $newTotalBayar,
                        'status' => $newStatus,
                    ]);

                    // Alokasikan pembayaran ke rincian komponen secara FIFO + siapkan rekap per komponen
                    \App\Models\Sikeu\DetailTagihan::alokasikan($tagihan, $alokasiBayar);
                    $rincianAlokasi[$tagihan->nomor_tagihan] = $tagihan->details->sortBy('id')->map(function ($d) {
                        return [
                            'komponen' => $d->keterangan ?: ($d->masterBiaya->nama ?? 'Komponen Biaya'),
                            'nominal' => (float) $d->nominal_bersih,
                            'terbayar' => (float) $d->terbayar,
                            'sisa' => max(0, (float) $d->nominal_bersih - (float) $d->terbayar),
                        ];
                    })->values()->all();

                    // Auto Jurnal Akuntansi (akrual: Dr Kas/Bank kanal / Cr Piutang)
                    if ($alokasiBayar > 0) {
                        \App\Services\Sikeu\JurnalSikeuService::jurnalPembayaranKasir($pembayaran, $request->channel_bayar, $tagihan, $unitKasKasir);
                    }

                    $remainingBayar -= $alokasiBayar;
                    $processedPembayarans[] = $pembayaran;
                    $paidBillNumbers[] = $tagihan->nomor_tagihan;
                }

                $totalBersihFinal = (float)($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);
                $totalSisaAkhir += max(0, $totalBersihFinal - (float)$tagihan->total_bayar);
            }

            DB::commit();

            try {
                \App\Services\AuditLogService::record(
    module: 'SIKEU',
    action: 'create',
    tableName: 'sikeu_pembayaran',
    recordId: $processedPembayarans[0]->id ?? 0,
    oldValues: null,
    newValues: [
                        'batch_kode' => $batchKodeTransaksi,
                        'jumlah_bayar' => (float) $request->jumlah_bayar,
                        'channel' => $request->channel_bayar,
                        'unit_kas_id' => $unitKasKasir?->id,
                        'tagihan' => $paidBillNumbers,
                        'bukti_bayar_path' => $uploadedBuktiPath,
                        'bukti_uploaded_by' => $uploadedBuktiPath ? auth()->id() : null,
                        'bukti_uploaded_at' => $uploadedBuktiPath ? now()->toDateTimeString() : null,
                    ]
);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log pembayaran kasir: ' . $e->getMessage());
            }

            \App\Services\Sikeu\KwitansiPembayaranService::kirimBatch(
                $processedPembayarans,
                $batchKodeTransaksi,
                (float) $request->jumlah_bayar,
                $totalSisaAkhir
            );

            $primaryTagihan = $tagihans->first();

            return response()->json([
                'status' => 'success',
                'message' => 'Pembayaran kasir loket berhasil diproses untuk ' . count($tagihans) . ' tagihan.',
                'data' => [
                    'pembayaran' => $processedPembayarans[0] ?? null,
                    'pembayarans' => $processedPembayarans,
                    'kuitansi' => [
                        'kode_transaksi' => $batchKodeTransaksi,
                        'tanggal' => now()->format('Y-m-d H:i:s'),
                        'mahasiswa_id' => $primaryTagihan->mahasiswa_id,
                        'nomor_tagihan' => implode(', ', $paidBillNumbers),
                        'nomor_tagihan_list' => $paidBillNumbers,
                        'jumlah_bayar' => (float)$request->jumlah_bayar,
                        'potongan_tambahan' => $potonganTambahanTotal,
                        'rincian_komponen' => $rincianAlokasi,
                        'channel' => $request->channel_bayar,
                        'bukti_bayar_url' => $loketService->resolveBuktiUrl($uploadedBuktiPath),
                        'sisa_setelah_bayar' => $totalSisaAkhir,
                        'status_tagihan' => $totalSisaAkhir <= 0 ? 'lunas' : 'sebagian',
                        'kasir' => auth()->user()->username ?? 'SYSTEM',
                    ],
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            if (! empty($uploadedBuktiPath) && isset($loketService)) {
                $loketService->deleteBuktiIfUnreferenced($uploadedBuktiPath);
            }
            \Log::error('Pembayaran Kasir Error: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses pembayaran: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran/{id}/approve-manual
     * Keuangan menyetujui bukti transfer manual mahasiswa:
     * tagihan terupdate, saldo unit kas bertambah, jurnal Dr Kas kanal / Cr Piutang.
     */
    public function approveManual(Request $request, $id)
    {
        $request->validate(['catatan' => 'nullable|string|max:500']);

        $pembayaran = Pembayaran::with(['tagihan', 'unitKas'])->findOrFail($id);
        if ($pembayaran->status !== 'pending' || $pembayaran->channel_bayar !== 'MANUAL_TRANSFER') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya bukti transfer manual berstatus pending yang bisa disetujui.',
            ], 422);
        }

        $today = now()->toDateString();
        $periodeTutup = PeriodeAkuntansi::where('status', 'ditutup')
            ->where('tanggal_mulai', '<=', $today)
            ->where('tanggal_selesai', '>=', $today)
            ->first();
        if ($periodeTutup) {
            return response()->json([
                'status' => 'error',
                'message' => "Periode akuntansi \"{$periodeTutup->nama_periode}\" sudah ditutup. Tidak dapat memvalidasi transaksi.",
            ], 403);
        }

        if ($pembayaran->unit_kas_id && \App\Services\Sikeu\TutupKasService::isTerkunci((int) $pembayaran->unit_kas_id, $today)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unit kas ini sudah tutup buku pada tanggal tersebut. Validasi tidak diizinkan.',
            ], 403);
        }

        try {
            DB::beginTransaction();

            $tagihan = $pembayaran->tagihan;
            $totalBersih = (float)($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);
            $sisa = max(0, $totalBersih - (float)$tagihan->total_bayar);
            if ((float)$pembayaran->jumlah_bayar > $sisa + 100) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Nominal bukti melebihi sisa tagihan terkini. Tolak dan minta bukti baru.',
                ], 422);
            }

            $newTotalBayar = (float)$tagihan->total_bayar + (float)$pembayaran->jumlah_bayar;
            $newStatus = $newTotalBayar >= $totalBersih ? 'lunas' : ($newTotalBayar > 0 ? 'sebagian' : 'belum_bayar');
            $tagihan->update(['total_bayar' => $newTotalBayar, 'status' => $newStatus]);
            \App\Models\Sikeu\DetailTagihan::alokasikan($tagihan, (float)$pembayaran->jumlah_bayar);

            $unitKas = $pembayaran->unitKas;
            if ($unitKas) {
                $unitKas->increment('saldo_saat_ini', (float)$pembayaran->jumlah_bayar);
            }

            \App\Services\Sikeu\JurnalSikeuService::jurnalPembayaranKasir($pembayaran, 'MANUAL_TRANSFER', $tagihan, $unitKas);

            $pembayaran->update([
                'status' => 'success',
                'diverifikasi_oleh' => auth()->id(),
                'catatan' => $request->catatan ?? $pembayaran->catatan,
            ]);

            \App\Services\AuditLogService::record(
                module: 'SIKEU',
                action: 'approve',
                tableName: 'sikeu_pembayaran',
                recordId: $pembayaran->id,
                oldValues: ['status' => 'pending'],
                newValues: ['status' => 'success', 'tagihan_status' => $newStatus],
                request: $request,
            );

            DB::commit();

            \App\Services\Sikeu\KwitansiPembayaranService::kirimSatuan(
                $pembayaran->fresh(['tagihan.mahasiswa', 'tagihan.calonMahasiswa']),
                max(0, $totalBersih - $newTotalBayar)
            );

            return response()->json([
                'status' => 'success',
                'message' => "Bukti disetujui. Tagihan {$tagihan->nomor_tagihan} kini {$newStatus}.",
                'data' => $pembayaran->fresh(['tagihan', 'unitKas']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Approve manual gagal: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyetujui: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran/{id}/reject-manual
     * Keuangan menolak bukti transfer manual (dana tidak ditemukan di rekening).
     */
    public function rejectManual(Request $request, $id)
    {
        $request->validate(['catatan' => 'required|string|min:5|max:500']);

        $pembayaran = Pembayaran::findOrFail($id);
        if ($pembayaran->status !== 'pending' || $pembayaran->channel_bayar !== 'MANUAL_TRANSFER') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya bukti transfer manual berstatus pending yang bisa ditolak.',
            ], 422);
        }

        $pembayaran->update([
            'status' => 'rejected',
            'diverifikasi_oleh' => auth()->id(),
            'catatan' => $request->catatan,
        ]);

        \App\Services\AuditLogService::record(
            module: 'SIKEU',
            action: 'reject',
            tableName: 'sikeu_pembayaran',
            recordId: $pembayaran->id,
            oldValues: ['status' => 'pending'],
            newValues: ['status' => 'rejected'],
            request: $request,
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Bukti transfer ditolak. Mahasiswa dapat mengunggah ulang.',
            'data' => $pembayaran->fresh(),
        ]);
    }

    /**
     * DELETE /api/v1/sikeu/pembayaran/loket/{id}
     * Hapus/batalkan transaksi pembayaran di loket.
     * Wajib masih dalam periode buku besar terbuka; jika sudah tutup buku, wajib konfirmasi Auditor Keuangan.
     */
    public function deleteLoketPayment(DeletePembayaranLoketRequest $request, $id, PembayaranLoketService $loketService)
    {
        $user = $request->user();
        if (! PembayaranLoketService::canManageLoket($user) && ! PembayaranLoketService::hasAuditorOverride($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk menghapus transaksi pembayaran loket.',
            ], 403);
        }

        $pembayaran = Pembayaran::with(['tagihan', 'unitKas'])->findOrFail($id);
        if (! PembayaranLoketService::isLoketChannel($pembayaran->channel_bayar)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya transaksi pembayaran di loket (tunai / transfer loket) yang dapat dihapus melalui fitur ini.',
            ], 400);
        }

        $closedPeriod = PembayaranLoketService::closedPeriodForPayment($pembayaran);
        if ($closedPeriod && ! PembayaranLoketService::hasAuditorOverride($user)) {
            return response()->json([
                'status' => 'error',
                'message' => "Periode buku besar \"{$closedPeriod->nama_periode}\" sudah tutup buku. Penghapusan transaksi memerlukan konfirmasi Auditor Keuangan.",
            ], 400);
        }

        try {
            $result = $loketService->voidPayment(
                $pembayaran,
                (string) $request->input('alasan'),
                $user,
                $request->input('auditor_catatan'),
            );

            $this->recordAuditEntries($result['audit_entries'], $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi pembayaran loket '.$pembayaran->kode_transaksi.' berhasil dihapus/dibatalkan dan saldo telah dikembalikan.',
                'data' => null,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            \Log::error('Delete Loket Payment Error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus transaksi pembayaran loket.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran/loket/batch-delete
     * Membatalkan/menghapus banyak transaksi pembayaran loket (tunai/transfer loket) secara atomik.
     */
    public function batchDeleteLoketPayment(BatchDeletePembayaranLoketRequest $request, PembayaranLoketService $loketService)
    {
        $user = $request->user();
        $hasAuditor = PembayaranLoketService::hasAuditorOverride($user);
        if (! PembayaranLoketService::canManageLoket($user) && ! $hasAuditor) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk menghapus transaksi pembayaran loket.',
            ], 403);
        }

        $pembayarans = Pembayaran::with(['tagihan', 'unitKas'])
            ->whereIn('id', $request->input('ids'))
            ->get();

        $nonLoketCount = $pembayarans->filter(fn ($p) => ! PembayaranLoketService::isLoketChannel($p->channel_bayar))->count();
        if ($nonLoketCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$nonLoketCount} transaksi non-loket (online/VA) yang tidak dapat dihapus melalui fitur ini.",
            ], 400);
        }

        $nonSuccessCount = $pembayarans->filter(fn ($p) => $p->status !== Pembayaran::STATUS_SUCCESS)->count();
        if ($nonSuccessCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$nonSuccessCount} transaksi yang tidak berstatus berhasil (sudah dibatalkan atau pending) sehingga tidak dapat dihapus.",
            ], 400);
        }

        $closedPeriodItems = $pembayarans->filter(fn ($p) => PembayaranLoketService::closedPeriodForPayment($p) !== null);
        if ($closedPeriodItems->isNotEmpty() && ! $hasAuditor) {
            return response()->json([
                'status' => 'error',
                'message' => "Terdapat {$closedPeriodItems->count()} transaksi pada periode buku besar yang sudah tutup buku. Gunakan alur Ajukan Hapus ke Auditor Keuangan secara satuan.",
            ], 400);
        }

        if ($closedPeriodItems->isNotEmpty() && $hasAuditor && strlen(trim((string) $request->input('auditor_catatan'))) < 5) {
            return response()->json([
                'status' => 'error',
                'message' => 'Catatan konfirmasi Auditor Keuangan wajib diisi minimal 5 karakter karena terdapat transaksi pada periode tutup buku.',
            ], 400);
        }

        try {
            $alasan = (string) $request->input('alasan');
            $auditorCatatan = $request->input('auditor_catatan');
            $allAuditEntries = [];
            $kodeTransaksis = [];

            DB::transaction(function () use ($pembayarans, $loketService, $alasan, $user, $auditorCatatan, &$allAuditEntries, &$kodeTransaksis) {
                foreach ($pembayarans as $pembayaran) {
                    $result = $loketService->voidPayment($pembayaran, $alasan, $user, $auditorCatatan);
                    $allAuditEntries = array_merge($allAuditEntries, $result['audit_entries']);
                    $kodeTransaksis[] = (string) $pembayaran->kode_transaksi;
                }
            });

            try {
                $this->recordAuditEntries($allAuditEntries, $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log batch delete pembayaran loket: '.$e->getMessage());
            }

            return response()->json([
                'status' => 'success',
                'message' => count($kodeTransaksis) . ' transaksi pembayaran loket berhasil dihapus/dibatalkan dan saldo telah dikembalikan.',
                'data' => null,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            \Log::error('Batch Delete Loket Payment Error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus transaksi pembayaran loket terpilih.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran/loket/{id}/ajukan-hapus-auditor
     * Admin loket mengajukan penghapusan transaksi pada periode tutup buku agar dikonfirmasi Auditor Keuangan.
     */
    public function requestAuditorVoidLoket(DeletePembayaranLoketRequest $request, $id, PembayaranLoketService $loketService)
    {
        $user = $request->user();
        if (! PembayaranLoketService::canManageLoket($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk mengajukan pembatalan transaksi loket.',
            ], 403);
        }

        $pembayaran = Pembayaran::findOrFail($id);
        if (! PembayaranLoketService::isLoketChannel($pembayaran->channel_bayar)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya transaksi pembayaran di loket yang dapat diajukan melalui alur ini.',
            ], 400);
        }

        if ($pembayaran->status === Pembayaran::STATUS_REVERSED) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi ini sudah pernah dibatalkan sebelumnya.',
            ], 400);
        }

        if ($pembayaran->auditor_status === Pembayaran::AUDITOR_STATUS_PENDING) {
            return response()->json([
                'status' => 'error',
                'message' => 'Permintaan konfirmasi Auditor Keuangan untuk transaksi ini sudah diajukan dan masih menunggu keputusan.',
            ], 400);
        }

        $closedPeriod = PembayaranLoketService::closedPeriodForPayment($pembayaran);
        if (! $closedPeriod) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan konfirmasi auditor hanya berlaku untuk transaksi pada periode buku besar yang sudah tutup buku.',
            ], 400);
        }

        $result = $loketService->requestAuditorVoid($pembayaran, (string) $request->input('alasan'), $user);
        $this->recordAuditEntries($result['audit_entries'], $request);

        return response()->json([
            'status' => 'success',
            'message' => 'Permintaan hapus transaksi telah dikirim untuk konfirmasi Auditor Keuangan.',
            'data' => $result['pembayaran'],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran/loket/{id}/keputusan-auditor
     * Auditor Keuangan menyetujui (mengeksekusi void) atau menolak permintaan hapus transaksi periode tutup buku.
     */
    public function decideAuditorVoidLoket(DecideAuditorVoidRequest $request, $id, PembayaranLoketService $loketService)
    {
        $user = $request->user();
        if (! PembayaranLoketService::hasAuditorOverride($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya Auditor Keuangan (dengan izin konfirmasi tutup buku) yang dapat memutuskan permintaan ini.',
            ], 403);
        }

        $pembayaran = Pembayaran::with(['tagihan', 'unitKas'])->findOrFail($id);
        if ($pembayaran->status === Pembayaran::STATUS_REVERSED) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi ini sudah pernah dibatalkan sebelumnya.',
            ], 400);
        }

        if ($pembayaran->auditor_status !== Pembayaran::AUDITOR_STATUS_PENDING) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada permintaan penghapusan yang menunggu keputusan Auditor Keuangan.',
            ], 400);
        }

        try {
            if ($request->input('decision') === Pembayaran::AUDITOR_DECISION_APPROVE) {
                $alasan = $pembayaran->alasan_batal ?: (string) $request->input('auditor_catatan');
                $result = $loketService->voidPayment(
                    $pembayaran,
                    $alasan,
                    $user,
                    (string) $request->input('auditor_catatan'),
                    true,
                );
                $this->recordAuditEntries($result['audit_entries'], $request);

                return response()->json([
                    'status' => 'success',
                    'message' => 'Konfirmasi Auditor Keuangan disetujui. Transaksi '.$pembayaran->kode_transaksi.' berhasil dihapus/dibatalkan.',
                    'data' => $result['pembayaran'],
                ]);
            }

            $result = $loketService->rejectAuditorVoid($pembayaran, (string) $request->input('auditor_catatan'), $user);
            $this->recordAuditEntries($result['audit_entries'], $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Permintaan hapus transaksi ditolak oleh Auditor Keuangan.',
                'data' => $result['pembayaran'],
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            \Log::error('Auditor Void Decision Error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses keputusan Auditor Keuangan.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran/loket/{id}/bukti-transfer
     * Unggah atau ganti bukti setoran/transfer bank untuk dokumentasi pembayaran loket.
     */
    public function uploadBuktiLoket(UploadBuktiLoketRequest $request, $id, PembayaranLoketService $loketService)
    {
        $user = $request->user();
        if (! PembayaranLoketService::canManageLoket($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk mengunggah bukti transfer loket.',
            ], 403);
        }

        $pembayaran = Pembayaran::findOrFail($id);
        if (! PembayaranLoketService::isLoketChannel($pembayaran->channel_bayar)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unggah bukti setoran bank hanya berlaku untuk transaksi pembayaran di loket.',
            ], 400);
        }

        if ($pembayaran->status === Pembayaran::STATUS_REVERSED) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak dapat mengunggah bukti pada transaksi yang sudah dibatalkan.',
            ], 400);
        }

        try {
            $result = $loketService->attachBuktiTransfer($pembayaran, $request->file('bukti_transfer'), (int) $user->id);

            $this->recordAuditEntries([
                [
                    'action' => 'update',
                    'table' => $pembayaran->getTable(),
                    'record_id' => (int) $pembayaran->id,
                    'old_values' => $result['old_values'],
                    'new_values' => $result['new_values'],
                ],
            ], $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Bukti transfer bank berhasil diunggah.',
                'data' => [
                    'id' => $result['pembayaran']->id,
                    'bukti_bayar_path' => $result['bukti_bayar_path'],
                    'bukti_bayar_url' => $result['bukti_bayar_url'],
                    'bukti_uploaded_at' => $result['pembayaran']->bukti_uploaded_at?->format('Y-m-d H:i:s'),
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('Upload Bukti Loket Error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengunggah bukti transfer bank.',
            ], 500);
        }
    }

    private function recordAuditEntries(array $entries, Request $request): void
    {
        foreach ($entries as $entry) {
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
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log pembayaran loket: '.$e->getMessage());
            }
        }
    }

    /**
     * POST /api/v1/sikeu/pembayaran/{id}/koreksi
     * Reverse/correct a previously recorded payment.
     */
    public function koreksiPayment(Request $request, $id, PembayaranLoketService $loketService)
    {
        $validator = Validator::make($request->all(), [
            'alasan_koreksi' => 'required|string|min:10',
            'auditor_catatan' => 'nullable|string|min:5|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi koreksi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        if (! PembayaranLoketService::canManageLoket($user) && ! PembayaranLoketService::hasAuditorOverride($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk mengoreksi pembayaran.',
            ], 403);
        }

        $pembayaran = Pembayaran::with(['tagihan', 'unitKas'])->findOrFail($id);
        $closedPeriod = PembayaranLoketService::closedPeriodForPayment($pembayaran);
        if ($closedPeriod && ! PembayaranLoketService::hasAuditorOverride($user)) {
            return response()->json([
                'status' => 'error',
                'message' => "Periode akuntansi \"{$closedPeriod->nama_periode}\" sudah ditutup. Koreksi memerlukan konfirmasi Auditor Keuangan.",
            ], 400);
        }

        try {
            $result = $loketService->voidPayment(
                $pembayaran,
                (string) $request->input('alasan_koreksi'),
                $user,
                $request->input('auditor_catatan'),
            );

            $this->recordAuditEntries($result['audit_entries'], $request);

            return response()->json([
                'status' => 'success',
                'message' => 'Koreksi pembayaran berhasil. Transaksi '.$pembayaran->kode_transaksi.' telah dibatalkan.',
                'data' => [
                    'pembayaran' => $result['pembayaran'],
                    'tagihan_status_baru' => $result['tagihan_status_baru'],
                    'total_bayar_baru' => $result['total_bayar_baru'],
                ],
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            \Log::error('Koreksi Pembayaran Error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal melakukan koreksi: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/v1/sikeu/tagihan/preview-mass-target
     * Preview count and sample of students targeted for mass bill activation.
     */
    public function previewMassTarget(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tahun_angkatan' => 'required|integer|min:2020|max:2040',
            'jalur_kelas' => 'required|string',
            'program_studi_id' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi preview target gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $tipeQuery = \App\Models\Sikeu\MahasiswaTipeTagihan::where('tahun_angkatan', $request->tahun_angkatan)
            ->where('jalur_kelas', $request->jalur_kelas)
            ->where('is_active', true);

        if ($request->filled('program_studi_id')) {
            $tipeQuery->whereHas('mahasiswa', function ($mq) use ($request) {
                $mq->where('program_studi_id', $request->program_studi_id);
            });
        }

        $tipeList = $tipeQuery->get();

        if ($tipeList->isNotEmpty()) {
            $mahasiswaList = $tipeList->map(function ($item) {
                return [
                    'mahasiswa_id' => $item->mahasiswa_id,
                    'nim' => $item->nim,
                    'nama_mahasiswa' => $item->nama_mahasiswa,
                ];
            });
        } else {
            $siakadQuery = \App\Models\Siakad\Mahasiswa::where('angkatan', $request->tahun_angkatan)
                ->where('status', 'aktif');

            if ($request->filled('program_studi_id')) {
                $siakadQuery->where('program_studi_id', $request->program_studi_id);
            }

            $siakadList = $siakadQuery->get();
            $mahasiswaList = $siakadList->map(function ($item) {
                return [
                    'mahasiswa_id' => $item->id,
                    'nim' => $item->nim,
                    'nama_mahasiswa' => $item->nama_lengkap,
                ];
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_mahasiswa' => $mahasiswaList->count(),
                'sample_mahasiswa' => $mahasiswaList->take(5)->values(),
            ]
        ]);
    }

    /**
     * POST /api/v1/sikeu/tagihan/generate-mass
     * Generate semester bills in bulk for all matching students with auto-beasiswa and Virtual Account.
     */
    public function generateMassTagihan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tahun_angkatan' => 'required|integer|min:2020|max:2040',
            'jalur_kelas' => 'required|string',
            'kelas' => 'nullable|string|max:10|regex:/^[0-9]{2}[A-Z]{1,3}$/',
            'semester' => 'nullable|integer|min:1|max:14',
            'program_studi_id' => 'nullable|integer',
            'jatuh_tempo' => 'required|date|after_or_equal:today',
            'semester_label' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi generate tagihan masal gagal: ' . implode(', ', $validator->errors()->all()),
                'errors' => $validator->errors(),
            ], 422);
        }

        $kelas = $request->filled('kelas')
            ? strtoupper(trim((string) $request->input('kelas')))
            : null;

        try {
            DB::beginTransaction();

            // Tentukan tahun akademik aktif jika tidak diinput
            $tahunAkademikId = $request->input('tahun_akademik_id');
            if (!$tahunAkademikId) {
                $activeTa = \App\Models\Spmb\MasterTahunAkademik::where('is_active', true)->first();
                $tahunAkademikId = $activeTa?->id ?? 1;
            }

            // 1. Load setting tarif yang aktif & cocok
            $tarifQuery = SettingTarif::with('masterBiaya')
                ->where('tahun_angkatan', $request->tahun_angkatan)
                ->where('jalur_kelas', $request->jalur_kelas)
                ->where('is_active', true);

            if ($request->filled('semester')) {
                $tarifQuery->where(function ($q) use ($request) {
                    $q->where('semester', $request->semester)
                      ->orWhereNull('semester');
                });
            }

            if ($request->filled('program_studi_id')) {
                $tarifQuery->where(function ($q) use ($request) {
                    $q->where('program_studi_id', $request->program_studi_id)
                      ->orWhereNull('program_studi_id');
                });
            }

            if ($request->filled('master_biaya_ids') && is_array($request->master_biaya_ids) && count($request->master_biaya_ids) > 0) {
                $tarifQuery->whereIn('master_biaya_id', $request->master_biaya_ids);
            }

            $settings = $tarifQuery->get();

            if ($settings->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tidak ditemukan setting tarif yang cocok untuk kombinasi Angkatan ' . $request->tahun_angkatan . ' / ' . $request->jalur_kelas . ($request->filled('semester') ? (' / Semester ' . $request->semester) : '') . '. Silakan atur setting tarif terlebih dahulu di menu Master.',
                ], 404);
            }

            // 2. Load mahasiswa yang cocok (dari MahasiswaTipeTagihan atau SIAKAD Mahasiswa)
            $mahasiswaList = collect();

            $tipeQuery = MahasiswaTipeTagihan::where('tahun_angkatan', $request->tahun_angkatan)
                ->where('jalur_kelas', $request->jalur_kelas);

            if ($request->filled('program_studi_id')) {
                $tipeQuery->whereHas('mahasiswa', function ($mq) use ($request) {
                    $mq->where('program_studi_id', $request->program_studi_id);
                });
            }

            if ($kelas) {
                $tipeQuery->whereHas('mahasiswa', function ($mq) use ($kelas) {
                    $mq->where('kelas', $kelas);
                });
            }

            $tipeList = $tipeQuery->get();

            if ($tipeList->isNotEmpty()) {
                $mahasiswaList = $tipeList->map(function ($item) {
                    return (object)[
                        'mahasiswa_id' => $item->mahasiswa_id,
                        'nim' => $item->nim,
                        'nama_mahasiswa' => $item->nama_mahasiswa,
                    ];
                });
            } else {
                // Fallback: Cari langsung ke tabel siakad_mahasiswa untuk angkatan tersebut
                $siakadQuery = \App\Models\Siakad\Mahasiswa::where('angkatan', $request->tahun_angkatan)
                    ->where('status', 'aktif');

                if ($request->filled('program_studi_id')) {
                    $siakadQuery->where('program_studi_id', $request->program_studi_id);
                }

                if ($kelas) {
                    $siakadQuery->where('kelas', $kelas);
                }

                $siakadList = $siakadQuery->get();
                if ($siakadList->isNotEmpty()) {
                    $mahasiswaList = $siakadList->map(function ($item) {
                        return (object)[
                            'mahasiswa_id' => $item->id,
                            'nim' => $item->nim,
                            'nama_mahasiswa' => $item->nama_lengkap,
                        ];
                    });
                }
            }

            if ($mahasiswaList->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tidak ditemukan mahasiswa aktif untuk Angkatan ' . $request->tahun_angkatan . ' dan Jalur ' . $request->jalur_kelas . ($kelas ? ' dan Kelas ' . $kelas : '') . '. Pastikan data mahasiswa / penetapan tipe tagihan sudah tersedia.',
                ], 404);
            }

            $semesterNum = $request->semester ?? 1;
            $rawLabel = $request->semester_label;
            if ($rawLabel && !str_contains(strtolower($rawLabel), 'semester ' . $semesterNum)) {
                $semesterLabel = 'Semester ' . $semesterNum . ' (' . $rawLabel . ')';
            } else {
                $semesterLabel = $rawLabel ?? ('Semester ' . $semesterNum . ' Angkatan ' . $request->tahun_angkatan);
            }
            $generatedCount = 0;
            $skippedCount = 0;

            // 3. Generate tagihan per mahasiswa dengan auto-potongan beasiswa dan VA
            foreach ($mahasiswaList as $mhs) {
                // Cek apakah sudah ada tagihan yang sama untuk semester ini (mencegah double billing baik status lunas maupun belum lunas)
                $nomorTagihan = 'INV-SIAKAD-' . $request->tahun_angkatan . '-SMT' . $semesterNum . '-' . str_pad($mhs->mahasiswa_id, 5, '0', STR_PAD_LEFT);

                $alreadyBilled = TagihanMahasiswa::where('mahasiswa_id', $mhs->mahasiswa_id)
                    ->where(function ($q) use ($nomorTagihan, $tahunAkademikId, $request, $semesterNum) {
                        $q->where('nomor_tagihan', $nomorTagihan)
                          ->orWhere(function ($sub) use ($tahunAkademikId, $semesterNum) {
                              $sub->where('tahun_akademik_id', $tahunAkademikId)
                                  ->where('catatan_approval', 'like', "%Semester {$semesterNum}%");
                          })
                          ->orWhere('nomor_tagihan', 'like', "%-{$request->tahun_angkatan}-SMT{$semesterNum}-%");
                    })
                    ->exists();

                if ($alreadyBilled) {
                    $skippedCount++;
                    continue;
                }

                // Cek beasiswa aktif mahasiswa
                $beasiswaMhs = \App\Models\Sikeu\MahasiswaBeasiswa::with('beasiswa')
                    ->where('mahasiswa_id', $mhs->mahasiswa_id)
                    ->where(function ($q) {
                        $q->where('status', 'aktif')
                          ->orWhereNull('status');
                    })
                    ->first();

                // Hitung total dari setting tarif
                $totalNominal = (float)$settings->sum('nominal');
                $totalPotonganBeasiswa = 0;
                $applicableMasterBiayaIds = [];
                $applicableNominal = $totalNominal;

                if ($beasiswaMhs && $beasiswaMhs->beasiswa) {
                    $b = $beasiswaMhs->beasiswa;
                    $b->loadMissing('jenisBiaya');
                    $applicableMasterBiayaIds = $b->jenisBiaya->pluck('id')->toArray();

                    if (!empty($applicableMasterBiayaIds)) {
                        $applicableNominal = (float)$settings->whereIn('master_biaya_id', $applicableMasterBiayaIds)->sum('nominal');
                    }

                    if ($b->tipe_potongan === 'persen' || $b->tipe_potongan === 'persentase') {
                        $totalPotonganBeasiswa = ($applicableNominal * (float)$b->nilai_potongan) / 100;
                    } elseif ($b->tipe_potongan === 'nominal') {
                        $totalPotonganBeasiswa = min($applicableNominal, (float)$b->nilai_potongan);
                    } else {
                        $totalPotonganBeasiswa = $applicableNominal;
                    }
                }

                // Cek apakah mahasiswa memiliki potongan tambahan khusus (di luar beasiswa)
                $activePotonganKhusus = \App\Models\Sikeu\PotonganMahasiswa::where('mahasiswa_id', $mhs->mahasiswa_id)
                    ->where('status', 'aktif')
                    ->where(function($q) {
                        $today = now()->toDateString();
                        $q->where(function($sub) use ($today) {
                            $sub->whereNull('berlaku_mulai')->orWhere('berlaku_mulai', '<=', $today);
                        })->where(function($sub) use ($today) {
                            $sub->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $today);
                        });
                    })
                    ->where(function($q) use ($request) {
                        if ($request->filled('semester')) {
                            $q->whereNull('semester')->orWhere('semester', (int)$request->semester);
                        }
                    })
                    ->get();

                $totalPotonganKhusus = 0;
                $potonganKhususRecords = [];

                foreach ($activePotonganKhusus as $potKhusus) {
                    $baseSisa = max(0, $totalNominal - $totalPotonganBeasiswa - $totalPotonganKhusus);
                    if ($baseSisa <= 0) break;

                    $nominalItem = 0;
                    if ($potKhusus->master_biaya_id) {
                        $match = $settings->firstWhere('master_biaya_id', $potKhusus->master_biaya_id);
                        $compNominal = $match ? (float)$match->nominal : 0;
                        if ($potKhusus->tipe_potongan === 'persen') {
                            $nominalItem = round(($compNominal * (float)$potKhusus->nilai_potongan) / 100, 2);
                        } else {
                            $nominalItem = min($compNominal, (float)$potKhusus->nilai_potongan);
                        }
                    } else {
                        if ($potKhusus->tipe_potongan === 'persen') {
                            $nominalItem = round(($baseSisa * (float)$potKhusus->nilai_potongan) / 100, 2);
                        } else {
                            $nominalItem = min($baseSisa, (float)$potKhusus->nilai_potongan);
                        }
                    }

                    if ($nominalItem > 0) {
                        $totalPotonganKhusus += $nominalItem;
                        $potonganKhususRecords[] = [
                            'nominal' => $nominalItem,
                            'data' => $potKhusus,
                        ];
                    }
                }

                $totalSemuaPotongan = $totalPotonganBeasiswa + $totalPotonganKhusus;

                $approvalNote = 'Tagihan masal ' . $semesterLabel;
                if ($beasiswaMhs) {
                    $approvalNote .= " (Beasiswa: {$beasiswaMhs->beasiswa->nama})";
                }
                if ($totalPotonganKhusus > 0) {
                    $approvalNote .= " (Potongan Khusus: Rp " . number_format($totalPotonganKhusus, 0, ',', '.') . ")";
                }

                $tagihan = TagihanMahasiswa::create([
                    'mahasiswa_id' => $mhs->mahasiswa_id,
                    'tahun_akademik_id' => $tahunAkademikId,
                    'nomor_tagihan' => $nomorTagihan,
                    'total_tagihan' => $totalNominal,
                    'total_potongan' => $totalSemuaPotongan,
                    'total_denda' => 0,
                    'total_bayar' => 0,
                    'status' => $totalSemuaPotongan >= $totalNominal ? 'lunas' : 'belum_bayar',
                    'source_system' => 'SIAKAD',
                    'jatuh_tempo' => $request->jatuh_tempo,
                    'catatan_approval' => $approvalNote,
                ]);

                // Insert detail per komponen biaya
                foreach ($settings as $st) {
                    $detailPotongan = 0;
                    $isApplicable = empty($applicableMasterBiayaIds) || in_array($st->master_biaya_id, $applicableMasterBiayaIds);

                    if ($isApplicable && $totalPotonganBeasiswa > 0 && $applicableNominal > 0) {
                        $detailPotongan += round(($st->nominal / $applicableNominal) * $totalPotonganBeasiswa, 2);
                    }

                    // Cek jika ada potongan khusus untuk master biaya ini
                    foreach ($potonganKhususRecords as $pRec) {
                        if ($pRec['data']->master_biaya_id == $st->master_biaya_id) {
                            $detailPotongan += $pRec['nominal'];
                        }
                    }

                    DetailTagihan::create([
                        'tagihan_id' => $tagihan->id,
                        'master_biaya_id' => $st->master_biaya_id,
                        'nominal' => $st->nominal,
                        'potongan' => min((float)$st->nominal, $detailPotongan),
                        'nominal_bersih' => max(0, (float)$st->nominal - $detailPotongan),
                        'keterangan' => ($st->masterBiaya->nama ?? 'Biaya Pendidikan') . ' - ' . $semesterLabel,
                    ]);
                }

                // Catat potongan beasiswa di PotonganTagihan jika ada
                if ($totalPotonganBeasiswa > 0 && $beasiswaMhs) {
                    PotonganTagihan::create([
                        'tagihan_id' => $tagihan->id,
                        'tipe' => 'subsidi',
                        'nominal_potongan' => $totalPotonganBeasiswa,
                        'keterangan' => 'Pemotongan otomatis beasiswa: ' . ($beasiswaMhs->beasiswa->nama ?? 'Beasiswa'),
                        'diinput_oleh' => auth()->id(),
                    ]);
                }

                // Catat masing-masing potongan khusus di PotonganTagihan jika ada
                foreach ($potonganKhususRecords as $pRec) {
                    $pData = $pRec['data'];
                    PotonganTagihan::create([
                        'tagihan_id' => $tagihan->id,
                        'tipe' => 'diskon',
                        'nominal_potongan' => $pRec['nominal'],
                        'keterangan' => 'Potongan khusus: ' . $pData->nama_potongan . ($pData->nomor_sk ? " (SK: {$pData->nomor_sk})" : ''),
                        'diinput_oleh' => $pData->diinput_oleh ?? auth()->id(),
                    ]);
                }

                // Auto-generate BNI Virtual Account untuk tagihan ini (status 'aktif' sesuai enum database)
                \App\Models\Sikeu\VirtualAccount::updateOrCreate(
                    ['tagihan_id' => $tagihan->id],
                    [
                        'va_number' => \App\Services\Sikeu\VaNumberService::generate($mhs->nim ?: $mhs->mahasiswa_id),
                        'bank_kode' => 'BNI',
                        'bank_nama' => 'Bank BNI',
                        'nominal' => max(0, $totalNominal - $totalSemuaPotongan),
                        'expired_at' => $request->jatuh_tempo . ' 23:59:59',
                        'status' => $totalSemuaPotongan >= $totalNominal ? 'nonaktif' : 'aktif',
                    ]
                );

                $generatedCount++;
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => "Berhasil menerbitkan {$generatedCount} tagihan masal untuk {$semesterLabel}." . ($skippedCount > 0 ? " ({$skippedCount} mahasiswa dilewati karena tagihan sudah ada)" : ''),
                'data' => [
                    'total_mahasiswa_eligible' => $mahasiswaList->count(),
                    'total_tagihan_generated' => $generatedCount,
                    'total_skipped' => $skippedCount,
                    'total_nominal_per_mahasiswa' => $settings->sum('nominal'),
                    'semester_label' => $semesterLabel,
                    'jatuh_tempo' => $request->jatuh_tempo,
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Generate Mass Tagihan Error: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menerbitkan tagihan masal: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Helper: Create auto journal entry for a payment.
     */
    /**
     * GET /api/v1/sikeu/mahasiswa/{id}/unpaid-bills
     * Get all active/unpaid bills for a specific student (Siakad or SPMB Calon Mahasiswa).
     */
    public function getStudentUnpaidBills($id)
    {
        $type = request()->query('type');
        $mhs = null;
        $calon = null;
        $isCalon = false;

        if ($type === 'calon') {
            try {
                $calon = \App\Models\Spmb\PendaftaranCalonMhs::with(['programStudi', 'gelombangPenerimaan'])->find($id);
                $isCalon = true;
            } catch (\Throwable $e) {}
        } else {
            try {
                $mhs = \App\Models\Siakad\Mahasiswa::with('programStudi')->find($id);
            } catch (\Throwable $e) {}

            if (!$mhs) {
                // Fallback check in SPMB Calon Mhs
                try {
                    $calon = \App\Models\Spmb\PendaftaranCalonMhs::with(['programStudi', 'gelombangPenerimaan'])->find($id);
                    if ($calon) {
                        $isCalon = true;
                    }
                } catch (\Throwable $e) {}
            }
        }

        $tipeMhs = null;
        if (!$isCalon) {
            $tipeMhs = MahasiswaTipeTagihan::where('mahasiswa_id', $id)->first();
        }

        $billsQuery = TagihanMahasiswa::with(['details.masterBiaya', 'potonganTagihan', 'dendaTagihan', 'virtualAccount', 'tahunAkademik'])
            ->where(function ($q) use ($id, $isCalon) {
                if ($isCalon) {
                    $q->where('calon_mahasiswa_id', $id);
                } else {
                    $q->where('mahasiswa_id', $id)
                      ->orWhere('calon_mahasiswa_id', $id);
                }
            });

        if (!request()->boolean('include_lunas')) {
            $billsQuery->whereIn('status', ['belum_bayar', 'sebagian', 'dispensasi']);
        }

        $bills = $billsQuery->orderBy('id', 'asc')->get();

        $mappedBills = $bills->map(function ($b) {
            $totalBersih = max(0, (float)($b->total_tagihan + (float)($b->total_denda ?? 0) - (float)$b->total_potongan));
            $sisa = max(0, $totalBersih - (float)$b->total_bayar);
            $kelebihanBayar = max(0, (float)$b->total_bayar - $totalBersih);
            $maxPotonganAvailable = max(0, (float)$b->total_tagihan - (float)$b->total_potongan);
            
            $namaKomponen = $b->details->map(function ($d) {
                return !empty($d->keterangan) ? $d->keterangan : ($d->masterBiaya->nama ?? 'Komponen Biaya');
            })->filter()->implode(', ');

            if (empty($namaKomponen)) {
                $namaKomponen = !empty($b->catatan_approval) ? str_replace('Tagihan masal ', '', $b->catatan_approval) : 'Tagihan Mahasiswa';
            }

            $jt = null;
            if ($b->jatuh_tempo) {
                $jt = (is_object($b->jatuh_tempo) && method_exists($b->jatuh_tempo, 'format'))
                    ? $b->jatuh_tempo->format('Y-m-d')
                    : (string)$b->jatuh_tempo;
            }

            return [
                'id' => $b->id,
                'nomor_tagihan' => $b->nomor_tagihan,
                'jenis' => $namaKomponen,
                'periode_label' => $b->tahunAkademik?->nama ?? (!empty($b->catatan_approval) ? str_replace('Tagihan masal ', '', $b->catatan_approval) : 'Tagihan Berjalan'),
                'total_tagihan' => (float)$b->total_tagihan,
                'total_potongan' => (float)$b->total_potongan,
                'total_denda' => (float)($b->total_denda ?? 0),
                'total_bayar' => (float)$b->total_bayar,
                'sisa' => $sisa,
                'kelebihan_bayar' => $kelebihanBayar,
                'max_potongan_available' => $maxPotonganAvailable,
                'status' => $b->status,
                'jatuh_tempo' => $jt,
                'details' => $b->details->map(fn($d) => [
                    'id' => $d->id,
                    'master_biaya' => $d->masterBiaya->nama ?? 'Komponen Biaya',
                    'nominal' => (float)$d->nominal,
                    'potongan' => (float)$d->potongan,
                    'nominal_bersih' => (float)$d->nominal_bersih,
                    'terbayar' => (float)$d->terbayar,
                    'sisa' => max(0, (float)$d->nominal_bersih - (float)$d->terbayar),
                    'keterangan' => $d->keterangan ?? ($d->masterBiaya->nama ?? 'Biaya Kuliah'),
                ]),
            ];
        });

        if ($isCalon && $calon) {
            $nim = $calon->nim ?: '-';
            $nama = $calon->nama_lengkap ?? ('Calon Mahasiswa #' . $id);
            $prodi = $calon->programStudi?->nama ?? '-';
            $angkatan = (int) ($calon->angkatan ?: \App\Models\Siakad\TahunAkademik::angkatanPmb());
            $jalur = 'SPMB Baru';
            $noPendaftaran = $calon->no_pendaftaran;
            $nik = $calon->nik;
        } else {
            $nim = $mhs?->nim ?? $tipeMhs?->nim ?? '-';
            $nama = $mhs?->nama_lengkap ?? $tipeMhs?->nama_mahasiswa ?? ('Mahasiswa #' . $id);
            $prodi = $mhs?->programStudi?->nama ?? $mhs?->programStudi?->nama_prodi ?? '-';
            $angkatan = (int)($mhs?->angkatan ?? $tipeMhs?->tahun_angkatan ?? date('Y'));
            $jalur = $tipeMhs?->jalur_kelas ?? ($mhs?->jalur_masuk ?? 'Reguler');
            $noPendaftaran = null;
            $nik = $mhs?->nik ?? null;
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'mahasiswa' => [
                    'id' => (int)$id,
                    'mahasiswa_id' => $isCalon ? null : (int)$id,
                    'calon_mahasiswa_id' => $isCalon ? (int)$id : null,
                    'is_calon_mahasiswa' => $isCalon,
                    'tipe_referensi' => $isCalon ? 'calon_mahasiswa' : 'mahasiswa',
                    'nim' => $nim,
                    'no_pendaftaran' => $noPendaftaran,
                    'nik' => $nik,
                    'nama_mahasiswa' => $nama,
                    'program_studi' => $prodi,
                    'tahun_angkatan' => $angkatan,
                    'jalur_kelas' => $jalur,
                    'program_khusus_id' => $isCalon ? null : $mhs?->program_khusus_id,
                    'program_khusus' => (!$isCalon && $mhs?->programKhusus) ? [
                        'id' => $mhs->programKhusus->id,
                        'kode' => $mhs->programKhusus->kode,
                        'nama' => $mhs->programKhusus->nama,
                    ] : null,
                    'is_nominal_hidden' => $isCalon ? false : (bool) ($mhs?->is_nominal_hidden ?? false),
                    'kelompok_ukt' => (int)($tipeMhs?->kelompok_ukt ?? 3),
                ],
                'bills' => $mappedBills,
                'total_unpaid' => $mappedBills->sum('sisa'),
                'count_unpaid' => $mappedBills->count(),
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/pembayaran/direct-cashier
     * Direct cashier billing & immediate payment on-the-spot.
     */
    public function directCashierPayment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mahasiswa_id' => 'nullable|integer|required_without:calon_mahasiswa_id',
            'calon_mahasiswa_id' => 'nullable|integer|required_without:mahasiswa_id',
            'tipe_referensi' => 'nullable|string|max:30',
            'items' => 'required|array|min:1',
            'items.*.master_biaya_id' => 'nullable|integer',
            'items.*.master_biaya_kode' => 'nullable|string',
            'items.*.nominal' => 'required|numeric|min:0',
            'items.*.keterangan' => 'nullable|string',
            'jumlah_bayar' => 'required|numeric|min:1',
            'potongan' => 'nullable|numeric|min:0',
            'alasan_potongan' => 'nullable|string',
            'channel_bayar' => 'required|in:LOKET_TUNAI,LOKET_TRANSFER',
            'unit_kas_id' => 'nullable|integer|exists:sikeu_unit_kas,id',
            'catatan' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi pembayaran langsung kasir gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Direct cashier selalu bertransaksi hari ini: hormati periode global.
            $todayLoket = now()->toDateString();
            $periodeTutupLoket = PeriodeAkuntansi::where('status', 'ditutup')
                ->where('tanggal_mulai', '<=', $todayLoket)
                ->where('tanggal_selesai', '>=', $todayLoket)
                ->first();
            if ($periodeTutupLoket) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => "Periode akuntansi \"{$periodeTutupLoket->nama_periode}\" sudah ditutup. Tidak dapat memproses transaksi.",
                ], 403);
            }

            $isCalon = $request->input('tipe_referensi') === 'calon_mahasiswa' || $request->filled('calon_mahasiswa_id') || $request->boolean('is_calon_mahasiswa');
            $mhsId = $request->input('mahasiswa_id');
            $calonId = $request->input('calon_mahasiswa_id');

            if ($isCalon && !$calonId) {
                $calonId = $mhsId;
                $mhsId = null;
            }

            $nim = '-';
            $nama = 'Mahasiswa';
            $prodi = '-';

            if ($isCalon) {
                $calon = null;
                try {
                    $calon = \App\Models\Spmb\PendaftaranCalonMhs::with('programStudi')->find($calonId);
                } catch (\Throwable $e) {}
                $nim = $calon?->nim ?: ($calon?->no_pendaftaran ?: '-');
                $nama = $calon?->nama_lengkap ?? ('Calon Mahasiswa #' . $calonId);
                $prodi = $calon?->programStudi?->nama ?? '-';
            } else {
                $siakad = null;
                try {
                    $siakad = \App\Models\Siakad\Mahasiswa::with('programStudi')->find($mhsId);
                } catch (\Throwable $e) {}
                $tipe = MahasiswaTipeTagihan::where('mahasiswa_id', $mhsId)->first();
                $nim = $siakad?->nim ?? $tipe?->nim ?? '-';
                $nama = $siakad?->nama_lengkap ?? $tipe?->nama_mahasiswa ?? ('Mahasiswa #' . $mhsId);
                $prodi = $siakad?->programStudi?->nama ?? $siakad?->programStudi?->nama_prodi ?? '-';
            }

            $totalNominal = collect($request->items)->sum('nominal');
            $potongan = (float)$request->input('potongan', 0);
            $totalBersih = max(0, $totalNominal - $potongan);
            $jumlahBayar = (float)$request->jumlah_bayar;

            $nomorTagihan = 'INV-LOKET-' . date('Ymd') . '-' . strtoupper(Str::random(4));
            $catatanTransaksi = $request->catatan ?: ('Pembayaran Kasir Loket ' . date('d/m/Y'));

            $tahunAkademikId = $request->input('tahun_akademik_id');
            if (!$tahunAkademikId) {
                $activeTa = \App\Models\Spmb\MasterTahunAkademik::where('is_active', true)->first();
                $tahunAkademikId = $activeTa?->id ?? 1;
            }

            // 1. Create Tagihan
            $tagihan = TagihanMahasiswa::create([
                'mahasiswa_id' => $isCalon ? null : $mhsId,
                'calon_mahasiswa_id' => $isCalon ? $calonId : null,
                'tipe_referensi' => $isCalon ? 'calon_mahasiswa' : 'mahasiswa',
                'tahun_akademik_id' => $tahunAkademikId,
                'nomor_tagihan' => $nomorTagihan,
                'total_tagihan' => $totalNominal,
                'total_potongan' => $potongan,
                'total_denda' => 0,
                'total_bayar' => $jumlahBayar,
                'status' => $jumlahBayar >= $totalBersih ? 'lunas' : 'sebagian',
                'source_system' => 'SIKEU_LOKET',
                'jatuh_tempo' => now()->toDateString(),
                'catatan_approval' => 'Pembayaran kasir: ' . $catatanTransaksi,
            ]);

            // 2. Insert Detail Tagihan
            foreach ($request->items as $item) {
                $mbId = $item['master_biaya_id'] ?? null;
                if (!$mbId && !empty($item['master_biaya_kode'])) {
                    $mb = MasterBiaya::where('kode', $item['master_biaya_kode'])->first();
                    $mbId = $mb?->id;
                }
                if (!$mbId) {
                    $mb = MasterBiaya::first();
                    if (!$mb) {
                        $mb = MasterBiaya::create([
                            'kode' => 'KASIR_LAIN',
                            'nama' => 'Biaya Operasional / Kasir Loket',
                            'tipe' => 'lainnya',
                            'nominal_standar' => 0,
                            'is_recurring' => false,
                            'is_active' => true,
                        ]);
                    }
                    $mbId = $mb->id;
                } else {
                    $mb = MasterBiaya::find($mbId);
                }

                $itemDesc = $item['keterangan'] ?? (($mb?->nama ?? 'Komponen Biaya') . ' - ' . $catatanTransaksi);

                DetailTagihan::create([
                    'tagihan_id' => $tagihan->id,
                    'master_biaya_id' => $mbId,
                    'nominal' => $item['nominal'],
                    'potongan' => 0,
                    'nominal_bersih' => $item['nominal'],
                    'keterangan' => $itemDesc,
                ]);
            }

            // Distribusikan pembayaran langsung ke rincian komponen secara FIFO
            DetailTagihan::alokasikan($tagihan, $jumlahBayar);

            // Jurnal akrual penerbitan (Dr Piutang / Cr Pendapatan) + pelunasan (Dr Kas / Cr Piutang)
            \App\Services\Sikeu\JurnalSikeuService::jurnalPenerbitanTagihan($tagihan);

            // 3. Potongan jika ada
            if ($potongan > 0) {
                PotonganTagihan::create([
                    'tagihan_id' => $tagihan->id,
                    'tipe' => 'diskon',
                    'nominal_potongan' => $potongan,
                    'keterangan' => $request->alasan_potongan ?: 'Potongan Kasir Loket',
                    'diinput_oleh' => auth()->id(),
                ]);
            }

            // 4. Catat Transaksi Pembayaran Kasir
            $kodeTransaksi = 'TRX-LOKET-' . date('Ymd') . '-' . strtoupper(Str::random(5));
            $unitKasLoket = null;
            if ($request->filled('unit_kas_id')) {
                $unitKasLoket = \App\Models\Sikeu\UnitKas::find($request->unit_kas_id);
            }
            if (!$unitKasLoket) {
                $unitKasLoket = \App\Services\Sikeu\JurnalSikeuService::resolveUnitKasUntukChannel(
                    $request->channel_bayar,
                    null
                );
            }
            if ($unitKasLoket && \App\Services\Sikeu\TutupKasService::isTerkunci((int) $unitKasLoket->id, $todayLoket)) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unit kas ini sudah tutup buku pada tanggal tersebut. Transaksi tidak diizinkan.',
                ], 403);
            }
            $pembayaran = Pembayaran::create([
                'tagihan_id' => $tagihan->id,
                'unit_kas_id' => $unitKasLoket?->id,
                'kode_transaksi' => $kodeTransaksi,
                'jumlah_bayar' => $jumlahBayar,
                'waktu_bayar' => now(),
                'channel_bayar' => $request->channel_bayar,
                'bank_pengirim' => $request->channel_bayar === 'LOKET_TUNAI' ? 'LOKET_TUNAI' : 'LOKET_TRANSFER',
                'catatan' => $catatanTransaksi,
                'status' => 'success',
                'diverifikasi_oleh' => auth()->id(),
            ]);

            if ($unitKasLoket) {
                $unitKasLoket->increment('saldo_saat_ini', $jumlahBayar);
            }

            // 5. Buat Jurnal Akuntansi Otomatis (akrual: Dr Kas/Bank / Cr Piutang)
            \App\Services\Sikeu\JurnalSikeuService::jurnalPembayaranKasir($pembayaran, $request->channel_bayar, $tagihan, $unitKasLoket);

            DB::commit();

            try {
                \App\Services\AuditLogService::record(
    module: 'SIKEU',
    action: 'create',
    tableName: 'sikeu_pembayaran',
    recordId: $pembayaran->id,
    oldValues: null,
    newValues: $pembayaran->toArray()
);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log direct cashier: ' . $e->getMessage());
            }

            \App\Services\Sikeu\KwitansiPembayaranService::kirimSatuan(
                $pembayaran->loadMissing(['tagihan.mahasiswa', 'tagihan.calonMahasiswa']),
                max(0, $totalBersih - $jumlahBayar)
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Pembayaran kasir loket berhasil diproses.',
                'data' => [
                    'tagihan_id' => $tagihan->id,
                    'nomor_tagihan' => $tagihan->nomor_tagihan,
                    'pembayaran_id' => $pembayaran->id,
                    'kode_transaksi' => $pembayaran->kode_transaksi,
                    'status' => $tagihan->status,
                    'total_tagihan' => (float)$tagihan->total_tagihan,
                    'total_potongan' => (float)$tagihan->total_potongan,
                    'total_bayar' => (float)$tagihan->total_bayar,
                    'sisa' => max(0, $totalBersih - $jumlahBayar),
                    'kuitansi' => [
                        'nomor_kuitansi' => $pembayaran->kode_transaksi,
                        'nama_mahasiswa' => $nama,
                        'nim' => $nim,
                        'program_studi' => $prodi,
                        'jumlah_dibayar' => $jumlahBayar,
                        'sisa_setelah_bayar' => max(0, $totalBersih - $jumlahBayar),
                        'channel_bayar' => $request->channel_bayar,
                        'waktu_transaksi' => now()->format('d M Y H:i:s'),
                        'petugas_kasir' => auth()->user()?->username ?? 'Kasir Loket',
                    ]
                ]
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Direct Cashier Payment Error: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses pembayaran langsung kasir: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/tagihan/{id}/potongan
     * Menambahkan potongan khusus/keringanan tambahan langsung pada tagihan mahasiswa yang sudah terbit.
     */
    public function addAdHocPotonganTagihan($tagihanId, Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_potongan' => 'required|string|max:200',
            'tipe' => 'nullable|string|max:50',
            'tipe_potongan' => 'nullable|in:nominal,persen',
            'nilai_potongan' => 'required|numeric|min:1',
            'keterangan' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $tagihan = TagihanMahasiswa::with(['potonganTagihan', 'virtualAccounts'])->findOrFail($tagihanId);

        if ($tagihan->status === 'batal') {
            return response()->json(['status' => 'error', 'message' => 'Tagihan yang sudah dibatalkan tidak dapat diberikan potongan.'], 422);
        }

        $totalTagihanKotor = (float)$tagihan->total_tagihan + (float)$tagihan->total_denda;
        $currentPotongan = (float)$tagihan->total_potongan;
        $currentBayar = (float)$tagihan->total_bayar;
        $sisaTagihan = max(0, $totalTagihanKotor - $currentPotongan - $currentBayar);

        if ($sisaTagihan <= 0) {
            return response()->json(['status' => 'error', 'message' => 'Tagihan ini sudah lunas, tidak dapat diberikan potongan tambahan.'], 422);
        }

        $inputNilai = (float)$request->nilai_potongan;
        $tipePotongan = $request->input('tipe_potongan', 'nominal');
        $nominalPotongan = 0;

        if ($tipePotongan === 'persen') {
            $nominalPotongan = round(($sisaTagihan * $inputNilai) / 100, 2);
        } else {
            $nominalPotongan = $inputNilai;
        }

        if ($nominalPotongan > $sisaTagihan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Nominal potongan (Rp ' . number_format($nominalPotongan, 0, ',', '.') . ') melebihi sisa tagihan (Rp ' . number_format($sisaTagihan, 0, ',', '.') . ').',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $potonganRecord = PotonganTagihan::create([
                'tagihan_id' => $tagihan->id,
                'tipe' => $request->input('tipe', 'diskon'),
                'nominal_potongan' => $nominalPotongan,
                'keterangan' => $request->nama_potongan . ($request->filled('keterangan') ? ' - ' . $request->keterangan : ''),
                'diinput_oleh' => auth()->id(),
            ]);

            $newTotalPotongan = (float)PotonganTagihan::where('tagihan_id', $tagihan->id)->sum('nominal_potongan');
            $tagihan->total_potongan = $newTotalPotongan;
            $newSisa = max(0, $totalTagihanKotor - $newTotalPotongan - $currentBayar);

            if ($newSisa <= 0) {
                $tagihan->status = 'lunas';
            } elseif ($currentBayar > 0) {
                $tagihan->status = 'sebagian';
            }

            $tagihan->save();

            // Update VA jika ada
            foreach ($tagihan->virtualAccounts as $va) {
                $va->nominal = $newSisa;
                if ($newSisa <= 0) {
                    $va->status = 'nonaktif';
                }
                $va->save();
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Potongan tambahan berhasil diterapkan pada tagihan.',
                'data' => [
                    'potongan' => $potonganRecord,
                    'sisa_tagihan' => $newSisa,
                    'total_potongan' => $newTotalPotongan,
                    'status' => $tagihan->status,
                ],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Error adding ad-hoc potongan tagihan: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Gagal menerapkan potongan tagihan: ' . $e->getMessage()], 500);
        }
    }

    /**
     * DELETE /api/v1/sikeu/tagihan/potongan/{potonganId}
     * Membatalkan / mencabut potongan pada tagihan mahasiswa.
     */
    public function deleteAdHocPotonganTagihan($potonganId)
    {
        $potongan = PotonganTagihan::with('tagihan.virtualAccounts')->findOrFail($potonganId);
        $tagihan = $potongan->tagihan;

        DB::beginTransaction();
        try {
            $potongan->delete();

            $newTotalPotongan = (float)PotonganTagihan::where('tagihan_id', $tagihan->id)->sum('nominal_potongan');
            $tagihan->total_potongan = $newTotalPotongan;

            $totalTagihanKotor = (float)$tagihan->total_tagihan + (float)$tagihan->total_denda;
            $currentBayar = (float)$tagihan->total_bayar;
            $newSisa = max(0, $totalTagihanKotor - $newTotalPotongan - $currentBayar);

            if ($newSisa <= 0) {
                $tagihan->status = 'lunas';
            } elseif ($currentBayar > 0) {
                $tagihan->status = 'sebagian';
            } else {
                $tagihan->status = 'belum_bayar';
            }

            $tagihan->save();

            // Update VA jika ada
            foreach ($tagihan->virtualAccounts as $va) {
                $va->nominal = $newSisa;
                if ($newSisa > 0 && $va->status === 'nonaktif') {
                    $va->status = 'aktif';
                }
                $va->save();
            }

            DB::commit();

            // Envelope delete: `data` null, sesuai standar API CRUD proyek.
            // Client cukup memuat ulang daftar tagihan/potongan.
            return response()->json([
                'status' => 'success',
                'message' => 'Potongan tagihan berhasil dicabut / dibatalkan.',
                'data' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Error deleting ad-hoc potongan tagihan: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Gagal membatalkan potongan: ' . $e->getMessage()], 500);
        }
    }
}
