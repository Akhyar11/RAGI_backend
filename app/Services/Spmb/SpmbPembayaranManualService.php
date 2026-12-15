<?php

namespace App\Services\Spmb;

use App\Events\Sikeu\PembayaranSpmbLunas;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranBuktiPembayaran;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Sikeu\JurnalSikeuService;
use App\Services\Sikeu\TutupKasService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Mencatat bukti transfer yang diinput admin SPMB sebagai pembayaran pendaftaran di SIKEU,
 * dengan jejak yang sama seperti pembayaran mandiri calon (tagihan, pembayaran, jurnal, status SPMB).
 */
class SpmbPembayaranManualService
{
    public const CHANNEL = 'LOKET_TRANSFER';

    public const SUMBER_TAGIHAN = 'SPMB';

    /** Selisih pembulatan yang masih dianggap pas (sen). */
    private const TOLERANSI = 0.01;

    public function __construct(
        private readonly SpmbBillingService $billing,
        private readonly SpmbKodeDiskonService $kodeDiskonService,
        private readonly MasterBiayaService $masterBiaya,
        private readonly SpmbPotonganCalonService $potonganCalon,
    ) {}

    /**
     * Menerima bukti transfer: tagihan pendaftaran diterbitkan bila belum ada, pembayaran dicatat ke SIKEU,
     * dan status pembayaran pendaftaran disinkronkan.
     */
    public function terima(PendaftaranCalonMhs $pendaftaran, PendaftaranBuktiPembayaran $proof, float $nominal, int $adminId, Request $request): PendaftaranBuktiPembayaran
    {
        if ($nominal <= 0) {
            throw ValidationException::withMessages(['nominal' => 'Nominal bukti transfer harus lebih dari 0.']);
        }

        $admin = User::query()->findOrFail($adminId);
        $lunasEvent = null;
        $auditSikeu = [];

        $result = DB::transaction(function () use ($pendaftaran, $proof, $nominal, $admin, $request, &$lunasEvent, &$auditSikeu): PendaftaranBuktiPembayaran {
            $locked = PendaftaranCalonMhs::query()->lockForUpdate()->findOrFail($pendaftaran->id);
            $lockedProof = PendaftaranBuktiPembayaran::query()->lockForUpdate()->findOrFail($proof->id);

            if ($lockedProof->pendaftaran_id !== $locked->id) {
                abort(400, 'Bukti transfer tidak sesuai dengan pendaftaran ini.');
            }
            if ($lockedProof->status === PendaftaranBuktiPembayaran::STATUS_DITERIMA) {
                abort(400, 'Bukti transfer ini sudah diterima dan dicatat sebagai pembayaran.');
            }

            $this->assertPeriodeTerbuka();

            $bills = $this->ensureRegistrationBills($locked, $admin);
            $sisaTotal = $bills->sum(fn (TagihanMahasiswa $bill) => $this->sisa($bill));
            if ($sisaTotal <= 0) {
                abort(400, 'Tagihan pendaftaran sudah lunas.');
            }
            // Nominal harus pas dengan tagihan (setelah potongan, termasuk kode diskon): tidak ada pembayaran sebagian.
            if (abs($nominal - $sisaTotal) > self::TOLERANSI) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal (Rp '.number_format($nominal, 0, ',', '.').') tidak sesuai tagihan pendaftaran. Nominal harus Rp '.number_format($sisaTotal, 0, ',', '.').' (sudah termasuk potongan kode diskon bila ada).',
                ]);
            }

            $unitKas = JurnalSikeuService::resolveUnitKasUntukChannel(self::CHANNEL, null);
            if ($unitKas && TutupKasService::isTerkunci((int) $unitKas->id, now()->toDateString())) {
                abort(400, 'Unit kas sudah tutup buku pada tanggal ini. Transaksi tidak dapat dicatat.');
            }

            $kode = 'TRX-SPMBMANUAL-'.date('Ymd').'-'.strtoupper(Str::random(5));
            $catatan = sprintf(
                'Input manual admin SPMB oleh %s (user #%d), bukti transfer %s (#%d).',
                $admin->name ?: $admin->username,
                $admin->id,
                $lockedProof->original_name,
                $lockedProof->id,
            );

            $remaining = $nominal;
            $firstPayment = null;
            $lastPayment = null;
            $lastBill = null;
            foreach ($bills as $index => $bill) {
                $alokasi = min($remaining, $this->sisa($bill));
                if ($alokasi <= 0) {
                    continue;
                }
                $pembayaran = Pembayaran::create([
                    'tagihan_id' => $bill->id,
                    'unit_kas_id' => $unitKas?->id,
                    'kode_transaksi' => $kode.'-'.($index + 1),
                    'jumlah_bayar' => $alokasi,
                    'waktu_bayar' => now(),
                    'channel_bayar' => self::CHANNEL,
                    'bukti_bayar_path' => $lockedProof->file_path,
                    'catatan' => $catatan,
                    'status' => Pembayaran::STATUS_SUCCESS,
                    'diverifikasi_oleh' => $admin->id,
                ]);
                $unitKas?->increment('saldo_saat_ini', $alokasi);

                $totalBayar = (float) $bill->total_bayar + $alokasi;
                $billOld = $bill->getOriginal();
                $bill->update([
                    'total_bayar' => $totalBayar,
                    'status' => $totalBayar >= $this->bersih($bill) - 0.005 ? TagihanMahasiswa::STATUS_LUNAS : TagihanMahasiswa::STATUS_SEBAGIAN,
                ]);
                $billChanges = $bill->getChanges();
                DetailTagihan::alokasikan($bill->fresh(), $alokasi);
                $auditSikeu[] = [
                    'pembayaran' => ['id' => $pembayaran->id, 'table' => $pembayaran->getTable(), 'new' => $pembayaran->getAttributes()],
                    'tagihan' => ['id' => $bill->id, 'table' => $bill->getTable(), 'old' => array_intersect_key($billOld, $billChanges), 'new' => $billChanges],
                ];
                JurnalSikeuService::jurnalPembayaranKasir($pembayaran, self::CHANNEL, $bill, $unitKas);

                $firstPayment ??= $pembayaran;
                $lastPayment = $pembayaran;
                $lastBill = $bill->fresh();
                $remaining -= $alokasi;
            }

            $oldProof = $lockedProof->getOriginal();
            $lockedProof->update([
                'status' => PendaftaranBuktiPembayaran::STATUS_DITERIMA,
                'nominal' => $nominal,
                'diverifikasi_oleh' => $admin->id,
                'diverifikasi_at' => now(),
                'pembayaran_id' => $firstPayment?->id,
                'catatan_verifikasi' => 'Diterima otomatis saat input manual admin SPMB.',
            ]);
            $proofChanges = $lockedProof->getChanges();

            app(SpmbPaymentStatusService::class)->sync($locked->id, false);

            if ($lastBill && $lastPayment && $locked->fresh()->status_pembayaran === PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS) {
                $lunasEvent = [$locked->id, $lastBill, $lastPayment];
            }

            $accepted = $lockedProof->fresh(['pengunggah:id,username,name', 'verifikator:id,username,name']);

            // Event dan audit hanya dikirim setelah seluruh transaksi (termasuk transaksi pemanggil) benar-benar commit.
            DB::afterCommit(function () use ($auditSikeu, $lunasEvent, $accepted, $oldProof, $proofChanges, $pendaftaran, $nominal, $admin, $request): void {
                if ($lunasEvent) {
                    event(new PembayaranSpmbLunas(...$lunasEvent));
                }
                $this->catatAuditSikeu($auditSikeu, $request);
                $this->catatAudit($accepted, $oldProof, $proofChanges, $pendaftaran->id, $nominal, $admin->id, $request);
            });

            return $accepted;
        });

        return $result;
    }

    /** @param array<int, array{pembayaran: array, tagihan: array}> $entries */
    private function catatAuditSikeu(array $entries, Request $request): void
    {
        foreach ($entries as $entry) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'create',
                    tableName: $entry['pembayaran']['table'],
                    recordId: $entry['pembayaran']['id'],
                    oldValues: null,
                    newValues: $entry['pembayaran']['new'],
                    request: $request,
                );
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'update',
                    tableName: $entry['tagihan']['table'],
                    recordId: $entry['tagihan']['id'],
                    oldValues: $entry['tagihan']['old'],
                    newValues: $entry['tagihan']['new'],
                    request: $request,
                );
            } catch (Throwable $exception) {
                Log::warning('Gagal mencatat audit log pembayaran SPMB manual: '.$exception->getMessage());
            }
        }
    }

    private function catatAudit(PendaftaranBuktiPembayaran $proof, array $oldProof, array $changes, int $pendaftaranId, float $nominal, int $adminId, Request $request): void
    {
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'bukti_transfer_diterima',
                tableName: $proof->getTable(),
                recordId: $proof->id,
                oldValues: array_intersect_key($oldProof, $changes),
                newValues: $changes + [
                    'pendaftaran_id' => $pendaftaranId,
                    'nominal' => $nominal,
                    'diinput_oleh' => $adminId,
                    'sumber' => 'input_manual_admin_spmb',
                ],
                request: $request,
            );
        } catch (Throwable $exception) {
            Log::warning('Gagal mencatat audit log penerimaan bukti transfer: '.$exception->getMessage());
        }
    }


    /**
     * Ringkasan tagihan pendaftaran untuk menentukan nominal yang harus dibayar, tanpa menerbitkan apa pun.
     *
     * @return array{sudah_terbit: bool, total: float, potongan: float, bersih: float, sisa: float, kode_diskon: ?string}|null
     */
    public function ringkasan(PendaftaranCalonMhs $pendaftaran): ?array
    {
        $kode = $pendaftaran->kodeDiskonUsage?->kode_diskon ?? $pendaftaran->kode_diskon;
        $bills = $this->billing->stageQuery($pendaftaran->id)->get();
        if ($bills->isNotEmpty()) {
            $total = (float) $bills->sum('total_tagihan');
            $potongan = (float) $bills->sum('total_potongan');

            return [
                'sudah_terbit' => true, 'total' => $total, 'potongan' => $potongan,
                'bersih' => $total - $potongan, 'sisa' => (float) $bills->sum(fn (TagihanMahasiswa $b) => $this->sisa($b)), 'kode_diskon' => $kode,
            ];
        }

        try {
            $details = $this->masterBiaya->buildDetailBebanPendaftaran($pendaftaran->resolveJalurMasukId(), $pendaftaran->program_studi_id, $pendaftaran->gelombang_id);
        } catch (ValidationException) {
            return null;
        }
        $potonganCalon = $this->potonganCalon->buildPotonganPayload($pendaftaran, 'pendaftaran', $details);
        $potongan = array_merge($potonganCalon, $this->kodeDiskonService->toTagihanPotongan($pendaftaran->kodeDiskonUsage, $details, $potonganCalon));
        $total = (float) array_sum(array_map(fn (array $d) => (float) ($d['nominal'] ?? 0), $details));
        $nilaiPotongan = (float) array_sum(array_column($potongan, 'nominal_potongan'));

        return [
            'sudah_terbit' => false, 'total' => $total, 'potongan' => $nilaiPotongan,
            'bersih' => max(0, $total - $nilaiPotongan), 'sisa' => max(0, $total - $nilaiPotongan), 'kode_diskon' => $kode,
        ];
    }

    /** Menerbitkan tagihan pendaftaran bila belum ada (input manual tidak menerbitkannya saat dibuat). */
    private function ensureRegistrationBills(PendaftaranCalonMhs $pendaftaran, User $admin)
    {
        $existing = $this->billing->stageQuery($pendaftaran->id)->orderBy('id')->get();
        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $details = $this->masterBiaya->buildDetailBebanPendaftaran(
            $pendaftaran->resolveJalurMasukId(),
            $pendaftaran->program_studi_id,
            $pendaftaran->gelombang_id,
        );
        $potonganCalon = $this->potonganCalon->buildPotonganPayload($pendaftaran, 'pendaftaran', $details);
        $penggunaan = $this->kodeDiskonService->applyToRegistration($pendaftaran, $pendaftaran->kode_diskon, $details, $potonganCalon);
        $potongan = array_merge($potonganCalon, $this->kodeDiskonService->toTagihanPotongan($penggunaan, $details, $potonganCalon));

        $result = $this->billing->issue([
            'calon_mahasiswa_id' => $pendaftaran->id,
            'tipe_referensi' => TagihanMahasiswa::TIPE_SPMB_PENDAFTARAN,
            'source_system' => self::SUMBER_TAGIHAN,
            'master_biaya_tipe' => \App\Models\Sikeu\MasterBiaya::TIPE_SPMB_ADM,
            'requires_approval' => false,
            'allow_local_va' => true,
            'tanpa_biaya_gateway' => true,
            'keterangan' => 'Pendaftaran SPMB (input manual admin '.($admin->name ?: $admin->username).') - '.($pendaftaran->nama_lengkap ?? 'Calon Mahasiswa'),
            'details' => $details,
            'potongan' => $potongan,
        ]);
        if ($penggunaan && ! empty($result['tagihan']?->id)) {
            $this->kodeDiskonService->attachTagihan($penggunaan, (int) $result['tagihan']->id);
        }

        return $this->billing->stageQuery($pendaftaran->id)->orderBy('id')->get();
    }

    private function assertPeriodeTerbuka(): void
    {
        $today = now()->toDateString();
        $tutup = PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
            ->where('tanggal_mulai', '<=', $today)
            ->where('tanggal_selesai', '>=', $today)
            ->first();
        if ($tutup) {
            abort(400, "Periode akuntansi \"{$tutup->nama_periode}\" sudah ditutup. Transaksi tidak dapat dicatat.");
        }
    }

    private function bersih(TagihanMahasiswa $bill): float
    {
        return (float) $bill->total_tagihan + (float) $bill->total_denda - (float) $bill->total_potongan;
    }

    private function sisa(TagihanMahasiswa $bill): float
    {
        return max(0, $this->bersih($bill) - (float) $bill->total_bayar);
    }
}
