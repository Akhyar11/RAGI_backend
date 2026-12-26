<?php

namespace App\Services\Sikeu;

use App\Exceptions\Sikeu\H2hBankException;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\H2hInquiry;
use App\Models\Sikeu\H2hReversal;
use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class H2hBankService
{
    public const API_BANK = 'BTNS';

    private const CHANNEL_VA_BSN = 'VA_BSN';

    private const STATUS_PENDING = 'pending';

    private const STATUS_SUCCESS = 'success';

    private const STATUS_CANCELLED = 'cancelled';

    public static function resolveBillingId(TagihanMahasiswa $tagihan, string $nomorPembayaran, string $idTagihan): string
    {
        $existing = trim((string) $tagihan->h2h_billing_id);

        return $existing !== '' ? $existing : sprintf('%s:%s', $nomorPembayaran, $idTagihan);
    }

    public function inquiry(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $nomorPembayaran = trim((string) $payload['nomorPembayaran']);

            $batchCheckout = PaymentCheckout::query()
                ->where('gateway_name', PaymentGatewayConfig::H2H)
                ->where('token', $nomorPembayaran)
                ->where('status', 'pending')
                ->whereNotNull('provider_id')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($batchCheckout && is_array($batchCheckout->tagihan_ids) && count($batchCheckout->tagihan_ids) > 1) {
                return $this->inquiryBatch($payload, $batchCheckout);
            }

            $tagihan = $this->resolveActiveTagihan($nomorPembayaran);

            if (! $tagihan) {
                $sudahLunas = $this->hasPaidTagihanForCustomer($nomorPembayaran);
                $identitasDitemukan = $this->customerExists($nomorPembayaran);
                throw new H2hBankException(
                    $sudahLunas
                        ? 'Tagihan sudah dibayar'
                        : ($identitasDitemukan ? 'Identitas ditemukan namun belum ada tagihan baru' : 'Nomor pembayaran tidak ditemukan'),
                    $sudahLunas ? '88' : ($identitasDitemukan ? '01' : '14'),
                    $sudahLunas ? 400 : 404,
                );
            }

            $this->assertPayable($tagihan);
            $baseAmount = $this->sisaTagihan($tagihan);
            if ($baseAmount <= 0) {
                throw new H2hBankException('Tagihan sudah dibayar', '88', 400);
            }

            $fee = $this->feeForTagihan($tagihan, true);
            $idTagihan = $tagihan->h2h_id_tagihan ?: H2hKodeBayarService::generateIdTagihan((int) $tagihan->id);
            $isCalon = ! empty($tagihan->calon_mahasiswa_id) && empty($tagihan->mahasiswa_id);
            $canonicalCustId = $this->resolveCanonicalCustId($tagihan, $nomorPembayaran, $isCalon);
            $existingBillingId = trim((string) $tagihan->h2h_billing_id);
            $idBilling = ($existingBillingId !== '' && H2hKodeBayarService::isNumericCode($existingBillingId))
                ? $existingBillingId
                : $canonicalCustId.$idTagihan;
            $existingInquiry = H2hInquiry::where('id_transaksi', (string) $payload['idTransaksi'])
                ->lockForUpdate()
                ->first();
            if ($existingInquiry
                && ($existingInquiry->nomor_pembayaran !== $nomorPembayaran || $existingInquiry->id_tagihan !== $idTagihan)) {
                throw new H2hBankException('ID transaksi inquiry telah digunakan untuk referensi lain', '30', 400);
            }
            $oldValues = array_intersect_key($tagihan->getOriginal(), array_flip([
                'h2h_billing_id',
                'h2h_id_tagihan',
                'h2h_custid',
                'h2h_base_amount',
                'h2h_admin_fee',
            ]));

            $tagihan->update([
                'h2h_billing_id' => $idBilling,
                'h2h_id_tagihan' => $idTagihan,
                'h2h_custid' => $canonicalCustId,
                'h2h_base_amount' => $baseAmount,
                'h2h_admin_fee' => $fee,
            ]);

            H2hInquiry::updateOrCreate(
                ['id_transaksi' => (string) $payload['idTransaksi']],
                [
                    'tanggal_transaksi' => $this->bankDate((string) $payload['tanggalTransaksi']),
                    'id_tagihan' => $idTagihan,
                    'nomor_pembayaran' => $nomorPembayaran,
                    'kode_bank' => (string) $payload['kodeBank'],
                    'kode_biller' => (string) $payload['kodeBiller'],
                    'kode_channel' => (string) $payload['kodeChannel'],
                    'kode_terminal' => (string) $payload['kodeTerminal'],
                    'checksum' => (string) $payload['checksum'],
                ]
            );

            return [
                'id' => $idBilling,
                'nomorPembayaran' => $nomorPembayaran,
                'idPelanggan' => $nomorPembayaran,
                'nama' => $this->resolveIdentitasMahasiswa($tagihan)['nama'],
                'idTagihan' => $idTagihan,
                'totalNominal' => (string) (int) round($baseAmount + $fee),
                'apiBank' => self::API_BANK,
                'createdAt' => $tagihan->created_at?->format('Y-m-d H:i:s') ?? now()->format('Y-m-d H:i:s'),
                'tanggalTransaksi' => (string) ($payload['tanggalTransaksi'] ?? ''),
                'rc' => '00',
                'msg' => 'Inquiry Success',
                'informasi' => $this->informasiMahasiswa($tagihan),
                'rincian' => $this->rincianTagihan($tagihan, $baseAmount, $fee),
                '_audit' => [
                    'record_id' => (int) $tagihan->id,
                    'old_values' => $oldValues,
                    'new_values' => $tagihan->getChanges(),
                ],
            ];
        });
    }

    public function applyPayment(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $nomorPembayaran = trim((string) $payload['nomorPembayaran']);
            $idTagihan = (string) $payload['idTagihan'];
            $nomorJurnal = (string) $payload['nomorJurnalPembukuan'];
            $grossAmount = (float) $payload['totalNominal'];

            $batchCheckout = PaymentCheckout::query()
                ->where('gateway_name', PaymentGatewayConfig::H2H)
                ->where('token', $nomorPembayaran)
                ->where('provider_id', $idTagihan)
                ->lockForUpdate()
                ->first();

            if ($batchCheckout && is_array($batchCheckout->tagihan_ids) && count($batchCheckout->tagihan_ids) > 1) {
                return $this->applyBatchPayment($payload, $batchCheckout);
            }

            $candidates = H2hKodeBayarService::extractLookupCandidates($nomorPembayaran);
            $tagihan = TagihanMahasiswa::query()
                ->whereIn('h2h_custid', $candidates)
                ->where('h2h_id_tagihan', $idTagihan)
                ->lockForUpdate()
                ->first();

            if (! $tagihan) {
                throw new H2hBankException('Tagihan tidak ditemukan atau ID tagihan tidak sesuai', '14', 404);
            }

            $existingPayment = Pembayaran::where('kode_transaksi', $nomorJurnal)->lockForUpdate()->first();
            if ($existingPayment) {
                if ((int) $existingPayment->tagihan_id !== (int) $tagihan->id
                    || abs($grossAmount - ((float) $existingPayment->jumlah_bayar + (float) $existingPayment->fee_amount)) > 0.009) {
                    throw new H2hBankException('Nominal atau referensi transaksi tidak sesuai', '13', 400);
                }
                if ($existingPayment->status !== 'success') {
                    throw new H2hBankException('Transaksi pembayaran sudah dibatalkan', '88', 400);
                }

                return [
                    'payment' => $existingPayment,
                    'tagihan' => $tagihan,
                    'principal' => (float) $existingPayment->jumlah_bayar,
                    'fee' => (float) $existingPayment->fee_amount,
                    'gross' => $grossAmount,
                    'already_processed' => true,
                ];
            }

            $this->assertPayable($tagihan);
            $baseAmount = $tagihan->h2h_base_amount !== null
                ? (float) $tagihan->h2h_base_amount
                : $this->sisaTagihan($tagihan);
            $fee = $this->feeForTagihan($tagihan);
            $sisaTagihan = $this->sisaTagihan($tagihan);

            if (abs($baseAmount - $sisaTagihan) > 0.009
                || abs($grossAmount - ($baseAmount + $fee)) > 0.009) {
                throw new H2hBankException('Nominal pembayaran tidak sesuai dengan tagihan', '13', 400);
            }

            $unitKas = JurnalSikeuService::resolveUnitKasUntukChannel('VA_BSN', 'BSN')
                ?? UnitKas::where('bank_name', 'BSN')->orWhere('kanal', 'bank_h2h')->lockForUpdate()->first();
            if (! $unitKas) {
                throw new \RuntimeException('Unit kas penerima pembayaran H2H belum dikonfigurasi.');
            }

            $oldTagihan = array_intersect_key($tagihan->getOriginal(), array_flip(['total_bayar', 'status']));
            $payment = Pembayaran::create([
                'tagihan_id' => $tagihan->id,
                'unit_kas_id' => $unitKas->id,
                'kode_transaksi' => $nomorJurnal,
                'jumlah_bayar' => $baseAmount,
                'fee_amount' => $fee,
                'waktu_bayar' => $this->bankDate((string) $payload['tanggalTransaksi']),
                'channel_bayar' => 'VA_BSN',
                'bank_pengirim' => 'BSN',
                'status' => 'success',
                'diverifikasi_oleh' => null,
                'catatan' => 'H2H BTNS; id_transaksi '.(string) $payload['idTransaksi'].'; fee bank '.$fee,
            ]);

            $newTotalBayar = (float) $tagihan->total_bayar + $baseAmount;
            $tagihan->update([
                'total_bayar' => $newTotalBayar,
                'status' => $this->statusTagihan($newTotalBayar, (float) $tagihan->total_tagihan + (float) $tagihan->total_denda - (float) $tagihan->total_potongan),
            ]);
            $unallocated = DetailTagihan::alokasikan($tagihan, $baseAmount);
            if ($unallocated > 0.009 && $tagihan->details()->exists()) {
                throw new \RuntimeException('Detail tagihan tidak mencukupi untuk mengalokasikan pembayaran.');
            }
            $unitKas->increment('saldo_saat_ini', $baseAmount);
            JurnalSikeuService::jurnalPembayaranKasir($payment, 'VA_BSN', $tagihan, $unitKas);

            H2hInquiry::where('nomor_pembayaran', $nomorPembayaran)
                ->where('id_tagihan', $idTagihan)
                ->whereNull('paid_at')
                ->latest()
                ->first()
                ?->update(['paid_at' => $this->bankDate((string) $payload['tanggalTransaksi'])]);

            return [
                'payment' => $payment,
                'tagihan' => $tagihan,
                'old_tagihan' => $oldTagihan,
                'principal' => $baseAmount,
                'fee' => $fee,
                'gross' => $grossAmount,
                'already_processed' => false,
            ];
        });
    }

    public function reversePayment(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $nomorPembayaran = trim((string) $payload['nomorPembayaran']);
            $idTagihan = (string) $payload['idTagihan'];
            $nomorJurnal = (string) $payload['nomorJurnalPembukuan'];
            $grossAmount = (float) $payload['totalNominal'];

            $existingReversal = H2hReversal::where(function ($query) use ($nomorJurnal, $payload) {
                $query->where('nomor_jurnal_pembukuan', $nomorJurnal)
                    ->orWhere('id_transaksi', (string) $payload['idTransaksi']);
            })->lockForUpdate()->first();
            if ($existingReversal) {
                $sameReversal = $existingReversal->nomor_jurnal_pembukuan === $nomorJurnal
                    && $existingReversal->id_transaksi === (string) $payload['idTransaksi'];
                throw new H2hBankException(
                    $sameReversal ? 'Transaksi sudah pernah di-reversal' : 'ID transaksi reversal telah digunakan',
                    $sameReversal ? '94' : '30',
                    400,
                );
            }

            $batchCheckout = PaymentCheckout::query()
                ->where('gateway_name', PaymentGatewayConfig::H2H)
                ->where('token', $nomorPembayaran)
                ->where('provider_id', $idTagihan)
                ->lockForUpdate()
                ->first();

            if ($batchCheckout && is_array($batchCheckout->tagihan_ids) && count($batchCheckout->tagihan_ids) > 1) {
                return $this->reverseBatchPayment($payload, $batchCheckout);
            }

            $payment = Pembayaran::where('kode_transaksi', $nomorJurnal)->lockForUpdate()->first();
            if (! $payment || $payment->channel_bayar !== self::CHANNEL_VA_BSN) {
                throw new H2hBankException('Pembayaran asal belum diterima oleh biller', '63', 404);
            }
            if ($payment->status !== self::STATUS_SUCCESS) {
                throw new H2hBankException('Transaksi sudah pernah di-reversal', '94', 400);
            }

            $tagihan = TagihanMahasiswa::whereKey($payment->tagihan_id)->lockForUpdate()->firstOrFail();
            $candidates = H2hKodeBayarService::extractLookupCandidates($nomorPembayaran);
            if (! in_array((string) $tagihan->h2h_custid, $candidates, true) || $tagihan->h2h_id_tagihan !== $idTagihan) {
                throw new H2hBankException('Referensi pembayaran tidak sesuai', '12', 404);
            }
            $tanggalAsal = $this->bankDate((string) $payload['tanggalTransaksiAsal']);
            if (! $payment->waktu_bayar || $payment->waktu_bayar->format('Y-m-d H:i:s') !== $tanggalAsal) {
                throw new H2hBankException('Tanggal transaksi asal tidak sesuai dengan pembayaran', '12', 400);
            }

            $principal = (float) $payment->jumlah_bayar;
            $fee = (float) $payment->fee_amount;
            if (abs($grossAmount - ($principal + $fee)) > 0.009) {
                throw new H2hBankException('Nominal reversal tidak sesuai dengan pembayaran', '13', 400);
            }

            $oldTagihan = array_intersect_key($tagihan->getOriginal(), array_flip(['total_bayar', 'status']));
            $oldPayment = $payment->getOriginal();
            $unitKas = $payment->unitKas
                ? UnitKas::whereKey($payment->unit_kas_id)->lockForUpdate()->first()
                : null;

            $newTotalBayar = max(0, (float) $tagihan->total_bayar - $principal);
            $totalBersih = (float) $tagihan->total_tagihan + (float) $tagihan->total_denda - (float) $tagihan->total_potongan;
            if ($tagihan->details()->exists() && DetailTagihan::kurangi($tagihan, $principal) > 0.009) {
                throw new \RuntimeException('Alokasi pembayaran tidak dapat dikoreksi sepenuhnya.');
            }
            $tagihan->update([
                'total_bayar' => $newTotalBayar,
                'status' => $this->statusTagihan($newTotalBayar, $totalBersih),
            ]);
            if ($unitKas) {
                $unitKas->decrement('saldo_saat_ini', $principal);
            }

            $payment->update([
                'status' => 'cancelled',
                'catatan' => trim((string) $payment->catatan.' [REVERSAL BANK: '.(string) $payload['idTransaksi'].']'),
            ]);
            JurnalSikeuService::jurnalKoreksiPembayaran($payment, 'Reversal H2H BTNS '.$nomorJurnal);

            $reversal = H2hReversal::create([
                'id_transaksi' => (string) $payload['idTransaksi'],
                'tanggal_transaksi' => $this->bankDate((string) $payload['tanggalTransaksi']),
                'tanggal_transaksi_asal' => $tanggalAsal,
                'nomor_pembayaran' => $nomorPembayaran,
                'nomor_jurnal_pembukuan' => $nomorJurnal,
                'total_nominal' => $grossAmount,
                'kode_bank' => (string) $payload['kodeBank'],
                'checksum' => (string) $payload['checksum'],
            ]);

            H2hInquiry::where('nomor_pembayaran', $nomorPembayaran)
                ->where('id_tagihan', $idTagihan)
                ->update(['paid_at' => null]);

            return [
                'payment' => $payment,
                'tagihan' => $tagihan,
                'old_payment' => $oldPayment,
                'new_payment' => $payment->getChanges(),
                'old_tagihan' => $oldTagihan,
                'reversal' => $reversal,
                'principal' => $principal,
                'fee' => $fee,
                'gross' => $grossAmount,
            ];
        });
    }

    private function resolveActiveTagihan(string $nomorPembayaran): ?TagihanMahasiswa
    {
        $candidates = H2hKodeBayarService::extractLookupCandidates($nomorPembayaran);

        $tagihan = TagihanMahasiswa::where(function ($query) use ($nomorPembayaran, $candidates) {
            $query->whereIn('h2h_custid', $candidates)
                ->orWhere('h2h_billing_id', 'like', "{$nomorPembayaran}%");
        })->whereNotIn('status', ['lunas', 'dispensasi'])->orderByDesc('id')->first();

        if ($tagihan) {
            return $tagihan;
        }

        $mhsQuery = DB::table('siakad_mahasiswa');
        $hasKodeBayarCol = \Illuminate\Support\Facades\Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar');
        $mhs = $mhsQuery->where(function ($query) use ($candidates, $hasKodeBayarCol) {
            $query->whereIn('nim', $candidates);
            if ($hasKodeBayarCol) {
                $query->orWhereIn('h2h_kode_bayar', $candidates);
            }
        })->first();

        if (! $mhs && \Illuminate\Support\Facades\Schema::hasTable('sikeu_mig_mahasiswa_mapping')) {
            $mappedId = DB::table('sikeu_mig_mahasiswa_mapping')
                ->whereIn('nim_lama', $candidates)
                ->value('mahasiswa_id_baru');
            if ($mappedId) {
                $mhs = DB::table('siakad_mahasiswa')->where('id', $mappedId)->first();
            }
        }

        if ($mhs) {
            $tagihan = TagihanMahasiswa::where('mahasiswa_id', $mhs->id)
                ->whereNotIn('status', ['lunas', 'dispensasi'])
                ->orderByDesc('created_at')
                ->first();
            if ($tagihan) {
                return $tagihan;
            }
        }

        $hasCalonKodeBayarCol = \Illuminate\Support\Facades\Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar');
        $calon = DB::table('spmb_pendaftaran_calon_mhs')
            ->where(function ($query) use ($candidates, $hasCalonKodeBayarCol) {
                $query->whereIn('no_pendaftaran', $candidates);
                if ($hasCalonKodeBayarCol) {
                    $query->orWhereIn('h2h_kode_bayar', $candidates);
                }
            })
            ->first();

        return $calon
            ? TagihanMahasiswa::where('calon_mahasiswa_id', $calon->id)
                ->whereNotIn('status', ['lunas', 'dispensasi'])
                ->orderByDesc('created_at')
                ->first()
            : null;
    }

    private function customerExists(string $nomorPembayaran): bool
    {
        $customerIds = H2hKodeBayarService::extractLookupCandidates($nomorPembayaran);
        if (TagihanMahasiswa::whereIn('h2h_custid', $customerIds)->exists()) {
            return true;
        }

        $hasMhsKodeBayar = \Illuminate\Support\Facades\Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar');
        $mhsExists = DB::table('siakad_mahasiswa')->where(function ($q) use ($customerIds, $hasMhsKodeBayar) {
            $q->whereIn('nim', $customerIds);
            if ($hasMhsKodeBayar) {
                $q->orWhereIn('h2h_kode_bayar', $customerIds);
            }
        })->exists();
        if ($mhsExists) {
            return true;
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('sikeu_mig_mahasiswa_mapping')
            && DB::table('sikeu_mig_mahasiswa_mapping')->whereIn('nim_lama', $customerIds)->exists()) {
            return true;
        }

        $hasCalonKodeBayar = \Illuminate\Support\Facades\Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar');

        return DB::table('spmb_pendaftaran_calon_mhs')->where(function ($q) use ($customerIds, $hasCalonKodeBayar) {
            $q->whereIn('no_pendaftaran', $customerIds);
            if ($hasCalonKodeBayar) {
                $q->orWhereIn('h2h_kode_bayar', $customerIds);
            }
        })->exists();
    }

    private function hasPaidTagihanForCustomer(string $nomorPembayaran): bool
    {
        $candidates = H2hKodeBayarService::extractLookupCandidates($nomorPembayaran);
        if (TagihanMahasiswa::whereIn('h2h_custid', $candidates)->where('status', TagihanMahasiswa::STATUS_LUNAS)->exists()) {
            return true;
        }

        $hasMhsKodeBayar = \Illuminate\Support\Facades\Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar');
        $mahasiswaIds = DB::table('siakad_mahasiswa')
            ->where(function ($q) use ($candidates, $hasMhsKodeBayar) {
                $q->whereIn('nim', $candidates);
                if ($hasMhsKodeBayar) {
                    $q->orWhereIn('h2h_kode_bayar', $candidates);
                }
            })
            ->pluck('id');
        if (\Illuminate\Support\Facades\Schema::hasTable('sikeu_mig_mahasiswa_mapping')) {
            $mappedIds = DB::table('sikeu_mig_mahasiswa_mapping')
                ->whereIn('nim_lama', $candidates)
                ->pluck('mahasiswa_id_baru');
            $mahasiswaIds = $mahasiswaIds->merge($mappedIds)->filter()->unique();
        }
        if ($mahasiswaIds->isNotEmpty()
            && TagihanMahasiswa::whereIn('mahasiswa_id', $mahasiswaIds)->where('status', TagihanMahasiswa::STATUS_LUNAS)->exists()) {
            return true;
        }

        $hasCalonKodeBayar = \Illuminate\Support\Facades\Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar');
        $calon = DB::table('spmb_pendaftaran_calon_mhs')
            ->where(function ($q) use ($candidates, $hasCalonKodeBayar) {
                $q->whereIn('no_pendaftaran', $candidates);
                if ($hasCalonKodeBayar) {
                    $q->orWhereIn('h2h_kode_bayar', $candidates);
                }
            })
            ->first();

        return $calon
            ? TagihanMahasiswa::where('calon_mahasiswa_id', $calon->id)->where('status', TagihanMahasiswa::STATUS_LUNAS)->exists()
            : false;
    }

    private function assertPayable(TagihanMahasiswa $tagihan): void
    {
        if (($tagihan->payment_gateway_config_id || $tagihan->payment_gateway_name)
            && $tagihan->payment_gateway_name !== PaymentGatewayConfig::H2H) {
            throw new H2hBankException('Tagihan tidak menggunakan kanal pembayaran H2H BTNS', '01', 404);
        }
        if ($tagihan->status === 'lunas') {
            throw new H2hBankException('Tagihan sudah dibayar', '88', 400);
        }
        if ($tagihan->status === 'dispensasi'
            || $tagihan->status === 'pending_approval'
            || ($tagihan->requires_approval && $tagihan->status_approval !== 'approved')) {
            throw new H2hBankException('Tagihan belum disetujui untuk dibayar', '01', 404);
        }
    }

    private function sisaTagihan(TagihanMahasiswa $tagihan): float
    {
        return max(0, (float) $tagihan->total_tagihan + (float) $tagihan->total_denda
            - (float) $tagihan->total_potongan - (float) $tagihan->total_bayar);
    }

    private function resolveCanonicalCustId(TagihanMahasiswa $tagihan, string $nomorPembayaran, bool $isCalon): string
    {
        $existing = trim((string) $tagihan->h2h_custid);
        if (H2hKodeBayarService::isNumericCode($existing)) {
            $existingBase = H2hKodeBayarService::stripPrefixes($existing);
            if (H2hKodeBayarService::isNumericCode($existingBase)) {
                return H2hKodeBayarService::formatCustId($existingBase, $isCalon);
            }
        }

        $clean = H2hKodeBayarService::stripPrefixes($nomorPembayaran);
        if (H2hKodeBayarService::isNumericCode($clean)) {
            return H2hKodeBayarService::formatCustId($clean, $isCalon);
        }

        return $nomorPembayaran;
    }

    private function feeForTagihan(TagihanMahasiswa $tagihan, bool $preferLiveConfig = false): float
    {
        if (! $preferLiveConfig && $tagihan->h2h_admin_fee !== null) {
            return (float) $tagihan->h2h_admin_fee;
        }

        $config = PaymentGatewayConfig::where('gateway_name', PaymentGatewayConfig::H2H)->first();
        if ($config) {
            return $config->charge_fee_to_payer ? round($config->computeVaFee()) : 0.0;
        }

        if ($tagihan->h2h_admin_fee !== null) {
            return (float) $tagihan->h2h_admin_fee;
        }

        return (float) BsnH2hService::VA_FEE;
    }

    private function statusTagihan(float $terbayar, float $total): string
    {
        return $terbayar >= $total ? 'lunas' : ($terbayar > 0 ? 'sebagian' : 'belum_bayar');
    }

    private function bankDate(string $value): string
    {
        try {
            $date = preg_match('/^\d{14}$/', $value)
                ? Carbon::createFromFormat('YmdHis', $value)
                : Carbon::createFromFormat('Y-m-d H:i:s', $value);
        } catch (\Throwable $exception) {
            throw new H2hBankException('Format tanggal transaksi tidak valid', '30', 400);
        }

        if (! $date) {
            throw new H2hBankException('Format tanggal transaksi tidak valid', '30', 400);
        }

        return $date->format('Y-m-d H:i:s');
    }

    private function resolveIdentitasMahasiswa(TagihanMahasiswa $tagihan): array
    {
        $tagihan->loadMissing(['calonMahasiswa', 'mahasiswa.programStudi', 'tipeTagihanMahasiswa']);
        if ($tagihan->calon_mahasiswa_id && $tagihan->calonMahasiswa) {
            return [
                'nama' => $tagihan->calonMahasiswa->nama_lengkap,
                'nim' => $tagihan->calonMahasiswa->no_pendaftaran,
                'prodi' => 'PMB - Calon Mahasiswa',
            ];
        }

        return [
            'nama' => $tagihan->mahasiswa?->nama_lengkap
                ?? $tagihan->tipeTagihanMahasiswa?->nama_mahasiswa
                ?? ('Mahasiswa #'.$tagihan->mahasiswa_id),
            'nim' => trim((string) ($tagihan->mahasiswa?->nim ?? $tagihan->tipeTagihanMahasiswa?->nim ?? ''), "'\" "),
            'prodi' => $tagihan->mahasiswa?->programStudi?->nama ?? 'Politeknik Indonusa Surakarta',
        ];
    }

    private function informasiMahasiswa(TagihanMahasiswa $tagihan): array
    {
        $identitas = $this->resolveIdentitasMahasiswa($tagihan);

        return [
            ['label_key' => 'NIM', 'label_value' => $identitas['nim']],
            ['label_key' => 'Program Studi', 'label_value' => $identitas['prodi']],
        ];
    }

    private function rincianTagihan(TagihanMahasiswa $tagihan, float $baseAmount, float $fee): array
    {
        $tagihan->loadMissing('details.masterBiaya');
        $remaining = $baseAmount;
        $rincian = [];
        foreach ($tagihan->details->sortBy('id') as $detail) {
            if ($remaining <= 0) {
                break;
            }
            $amount = min($remaining, max(0, (float) $detail->sisa));
            if ($amount <= 0) {
                continue;
            }
            $rincian[] = [
                'kode_rincian' => $detail->masterBiaya?->nama
                    ?: ($detail->masterBiaya?->nama_biaya ?: ($detail->keterangan ?: 'Biaya Pendidikan')),
                'nominal' => (string) (int) round($amount),
            ];
            $remaining -= $amount;
        }

        if ($remaining > 0.009) {
            $rincian[] = [
                'kode_rincian' => 'Tagihan '.$tagihan->nomor_tagihan,
                'nominal' => (string) (int) round($remaining),
            ];
        }
        if ($fee > 0) {
            $rincian[] = [
                'kode_rincian' => 'Biaya Administrasi H2H',
                'nominal' => (string) (int) round($fee),
            ];
        }

        return $rincian;
    }

    private function inquiryBatch(array $payload, PaymentCheckout $batchCheckout): array
    {
        $nomorPembayaran = trim((string) $payload['nomorPembayaran']);
        $tagihanIds = array_values(array_unique(array_map('intval', $batchCheckout->tagihan_ids)));
        $tagihans = TagihanMahasiswa::whereIn('id', $tagihanIds)->orderBy('id')->lockForUpdate()->get();

        if ($tagihans->count() !== count($tagihanIds)) {
            throw new H2hBankException('Sebagian tagihan dalam billing gabungan tidak ditemukan', '14', 404);
        }

        $totalBase = 0.0;
        $rincian = [];
        foreach ($tagihans as $tagihan) {
            $this->assertPayable($tagihan);
            $sisa = $this->sisaTagihan($tagihan);
            if ($sisa <= 0) {
                throw new H2hBankException('Sebagian tagihan sudah dibayar', '88', 400);
            }
            $totalBase += $sisa;
            $rincian[] = [
                'kode_rincian' => 'Tagihan '.$tagihan->nomor_tagihan,
                'nominal' => (string) (int) round($sisa),
            ];
        }

        $fee = (float) ($batchCheckout->admin_fee ?? BsnH2hService::VA_FEE);
        if ($fee > 0) {
            $rincian[] = [
                'kode_rincian' => 'Biaya Administrasi H2H',
                'nominal' => (string) (int) round($fee),
            ];
        }

        $idTagihan = (string) $batchCheckout->provider_id;
        $existingInquiry = H2hInquiry::where('id_transaksi', (string) $payload['idTransaksi'])
            ->lockForUpdate()
            ->first();
        if ($existingInquiry
            && ($existingInquiry->nomor_pembayaran !== $nomorPembayaran || $existingInquiry->id_tagihan !== $idTagihan)) {
            throw new H2hBankException('ID transaksi inquiry telah digunakan untuk referensi lain', '30', 400);
        }

        H2hInquiry::updateOrCreate(
            ['id_transaksi' => (string) $payload['idTransaksi']],
            [
                'tanggal_transaksi' => $this->bankDate((string) $payload['tanggalTransaksi']),
                'id_tagihan' => $idTagihan,
                'nomor_pembayaran' => $nomorPembayaran,
                'kode_bank' => (string) $payload['kodeBank'],
                'kode_biller' => (string) $payload['kodeBiller'],
                'kode_channel' => (string) $payload['kodeChannel'],
                'kode_terminal' => (string) $payload['kodeTerminal'],
                'checksum' => (string) $payload['checksum'],
            ]
        );

        $firstTagihan = $tagihans->first();

        return [
            'id' => sprintf('%s:%s', (string) $batchCheckout->token, $idTagihan),
            'nomorPembayaran' => $nomorPembayaran,
            'idPelanggan' => $nomorPembayaran,
            'nama' => $this->resolveIdentitasMahasiswa($firstTagihan)['nama'],
            'idTagihan' => $idTagihan,
            'totalNominal' => (string) (int) round($totalBase + $fee),
            'apiBank' => self::API_BANK,
            'createdAt' => $batchCheckout->created_at?->format('Y-m-d H:i:s') ?? now()->format('Y-m-d H:i:s'),
            'tanggalTransaksi' => (string) ($payload['tanggalTransaksi'] ?? ''),
            'rc' => '00',
            'msg' => 'Inquiry Success',
            'informasi' => $this->informasiMahasiswa($firstTagihan),
            'rincian' => $rincian,
            '_audit' => [
                'record_id' => (int) $firstTagihan->id,
                'old_values' => [],
                'new_values' => ['batch_checkout_id' => $batchCheckout->id],
            ],
        ];
    }

    private function applyBatchPayment(array $payload, PaymentCheckout $batchCheckout): array
    {
        $nomorPembayaran = trim((string) $payload['nomorPembayaran']);
        $idTagihan = (string) $payload['idTagihan'];
        $nomorJurnal = (string) $payload['nomorJurnalPembukuan'];
        $grossAmount = (float) $payload['totalNominal'];

        $tagihanIds = array_values(array_unique(array_map('intval', $batchCheckout->tagihan_ids)));
        $tagihans = TagihanMahasiswa::whereIn('id', $tagihanIds)->orderBy('id')->lockForUpdate()->get();

        if ($tagihans->count() !== count($tagihanIds)) {
            throw new H2hBankException('Sebagian tagihan dalam billing gabungan tidak ditemukan', '14', 404);
        }

        $firstKode = $nomorJurnal.'-'.$tagihans->first()->id;
        $existingPayment = Pembayaran::whereIn('kode_transaksi', [$nomorJurnal, $firstKode])->lockForUpdate()->first();
        if ($existingPayment) {
            if ($batchCheckout->status === 'paid') {
                return [
                    'payment' => $existingPayment,
                    'tagihan' => $tagihans->first(),
                    'principal' => max(0, (float) $batchCheckout->amount - (float) $batchCheckout->admin_fee),
                    'fee' => (float) $batchCheckout->admin_fee,
                    'gross' => $grossAmount,
                    'already_processed' => true,
                ];
            }
            throw new H2hBankException('Transaksi pembayaran sudah dibatalkan', '88', 400);
        }

        $totalSisa = 0.0;
        $sisaPerTagihan = [];
        foreach ($tagihans as $tagihan) {
            $this->assertPayable($tagihan);
            $sisa = $this->sisaTagihan($tagihan);
            if ($sisa <= 0) {
                throw new H2hBankException('Sebagian tagihan sudah dibayar', '88', 400);
            }
            $sisaPerTagihan[$tagihan->id] = $sisa;
            $totalSisa += $sisa;
        }

        $fee = (float) ($batchCheckout->admin_fee ?? BsnH2hService::VA_FEE);
        if (abs($grossAmount - ($totalSisa + $fee)) > 0.009) {
            throw new H2hBankException('Nominal pembayaran tidak sesuai dengan tagihan gabungan', '13', 400);
        }

        $unitKas = JurnalSikeuService::resolveUnitKasUntukChannel('VA_BSN', 'BSN')
            ?? UnitKas::where('bank_name', 'BSN')->orWhere('kanal', 'bank_h2h')->lockForUpdate()->first();
        if (! $unitKas) {
            throw new \RuntimeException('Unit kas penerima pembayaran H2H belum dikonfigurasi.');
        }

        $waktuBayar = $this->bankDate((string) $payload['tanggalTransaksi']);
        $firstPayment = null;

        foreach ($tagihans->values() as $idx => $tagihan) {
            $baseAmount = $sisaPerTagihan[$tagihan->id];
            $itemFee = $idx === 0 ? $fee : 0.0;
            $payment = Pembayaran::create([
                'tagihan_id' => $tagihan->id,
                'unit_kas_id' => $unitKas->id,
                'kode_transaksi' => $nomorJurnal.'-'.$tagihan->id,
                'jumlah_bayar' => $baseAmount,
                'fee_amount' => $itemFee,
                'waktu_bayar' => $waktuBayar,
                'channel_bayar' => 'VA_BSN',
                'bank_pengirim' => 'BSN',
                'status' => 'success',
                'diverifikasi_oleh' => null,
                'catatan' => 'H2H BTNS Batch ('.$batchCheckout->order_id.'); id_transaksi '.(string) $payload['idTransaksi'].'; fee bank '.$itemFee,
            ]);
            if ($idx === 0) {
                $firstPayment = $payment;
            }

            $newTotalBayar = (float) $tagihan->total_bayar + $baseAmount;
            $tagihan->update([
                'total_bayar' => $newTotalBayar,
                'status' => $this->statusTagihan($newTotalBayar, (float) $tagihan->total_tagihan + (float) $tagihan->total_denda - (float) $tagihan->total_potongan),
            ]);
            $unallocated = DetailTagihan::alokasikan($tagihan, $baseAmount);
            if ($unallocated > 0.009 && $tagihan->details()->exists()) {
                throw new \RuntimeException('Detail tagihan tidak mencukupi untuk mengalokasikan pembayaran.');
            }
            $unitKas->increment('saldo_saat_ini', $baseAmount);
            JurnalSikeuService::jurnalPembayaranKasir($payment, 'VA_BSN', $tagihan, $unitKas);
        }

        $batchCheckout->update(['status' => 'paid']);

        H2hInquiry::where('nomor_pembayaran', $nomorPembayaran)
            ->where('id_tagihan', $idTagihan)
            ->whereNull('paid_at')
            ->latest()
            ->first()
            ?->update(['paid_at' => $waktuBayar]);

        return [
            'payment' => $firstPayment,
            'tagihan' => $tagihans->first(),
            'old_tagihan' => [],
            'principal' => $totalSisa,
            'fee' => $fee,
            'gross' => $grossAmount,
            'already_processed' => false,
        ];
    }

    private function reverseBatchPayment(array $payload, PaymentCheckout $batchCheckout): array
    {
        $nomorPembayaran = trim((string) $payload['nomorPembayaran']);
        $idTagihan = (string) $payload['idTagihan'];
        $nomorJurnal = (string) $payload['nomorJurnalPembukuan'];
        $grossAmount = (float) $payload['totalNominal'];
        $tanggalAsal = $this->bankDate((string) $payload['tanggalTransaksiAsal']);

        $tagihanIds = array_values(array_unique(array_map('intval', $batchCheckout->tagihan_ids)));
        $tagihans = TagihanMahasiswa::whereIn('id', $tagihanIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        if ($tagihans->count() !== count($tagihanIds)) {
            throw new H2hBankException('Sebagian tagihan dalam billing gabungan tidak ditemukan', '12', 404);
        }

        $expectedCodes = array_map(fn (int $id) => $nomorJurnal.'-'.$id, $tagihanIds);
        $payments = Pembayaran::whereIn('kode_transaksi', $expectedCodes)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('tagihan_id');

        if ($payments->count() !== count($tagihanIds)) {
            throw new H2hBankException('Pembayaran asal belum diterima oleh biller', '63', 404);
        }

        $totalPrincipal = 0.0;
        $totalFee = 0.0;
        foreach ($tagihanIds as $tid) {
            $payment = $payments->get($tid);
            if (! $payment || $payment->channel_bayar !== self::CHANNEL_VA_BSN) {
                throw new H2hBankException('Pembayaran asal belum diterima oleh biller', '63', 404);
            }
            if ($payment->status !== self::STATUS_SUCCESS) {
                throw new H2hBankException('Transaksi sudah pernah di-reversal', '94', 400);
            }
            if (! $payment->waktu_bayar || $payment->waktu_bayar->format('Y-m-d H:i:s') !== $tanggalAsal) {
                throw new H2hBankException('Tanggal transaksi asal tidak sesuai dengan pembayaran', '12', 400);
            }
            $totalPrincipal += (float) $payment->jumlah_bayar;
            $totalFee += (float) $payment->fee_amount;
        }

        if (abs($grossAmount - ($totalPrincipal + $totalFee)) > 0.009) {
            throw new H2hBankException('Nominal reversal tidak sesuai dengan pembayaran', '13', 400);
        }

        $firstTagihan = $tagihans->get($tagihanIds[0]);
        $firstPayment = $payments->get($tagihanIds[0]);
        $oldFirstTagihan = array_intersect_key($firstTagihan->getOriginal(), array_flip(['total_bayar', 'status']));
        $oldFirstPayment = $firstPayment->getOriginal();
        $oldCheckout = $batchCheckout->getOriginal();
        $auditEntries = [];

        foreach ($tagihanIds as $tid) {
            $tagihan = $tagihans->get($tid);
            $payment = $payments->get($tid);
            $principal = (float) $payment->jumlah_bayar;
            $oldTagihan = array_intersect_key($tagihan->getOriginal(), array_flip(['total_bayar', 'status']));
            $oldPayment = $payment->getOriginal();

            $unitKas = $payment->unitKas
                ? UnitKas::whereKey($payment->unit_kas_id)->lockForUpdate()->first()
                : null;

            $newTotalBayar = max(0, (float) $tagihan->total_bayar - $principal);
            $totalBersih = (float) $tagihan->total_tagihan + (float) $tagihan->total_denda - (float) $tagihan->total_potongan;
            $oldDetailSnapshots = $tagihan->details()->get(['id', 'terbayar'])->keyBy('id');
            if ($oldDetailSnapshots->isNotEmpty() && DetailTagihan::kurangi($tagihan, $principal) > 0.009) {
                throw new \RuntimeException('Alokasi pembayaran tidak dapat dikoreksi sepenuhnya.');
            }
            if ($oldDetailSnapshots->isNotEmpty()) {
                $updatedDetails = $tagihan->details()->get(['id', 'terbayar']);
                foreach ($updatedDetails as $detail) {
                    $oldTerbayar = $oldDetailSnapshots->get($detail->id)?->terbayar;
                    if ((float) $oldTerbayar !== (float) $detail->terbayar) {
                        $auditEntries[] = [
                            'action' => 'update',
                            'table' => $detail->getTable(),
                            'record_id' => (int) $detail->id,
                            'old_values' => ['terbayar' => $oldTerbayar],
                            'new_values' => ['terbayar' => $detail->terbayar],
                        ];
                    }
                }
            }
            $tagihan->update([
                'total_bayar' => $newTotalBayar,
                'status' => $this->statusTagihan($newTotalBayar, $totalBersih),
            ]);
            if ($unitKas) {
                $oldUnitKasSaldo = $unitKas->saldo_saat_ini;
                $unitKas->decrement('saldo_saat_ini', $principal);
                $auditEntries[] = [
                    'action' => 'update',
                    'table' => $unitKas->getTable(),
                    'record_id' => (int) $unitKas->id,
                    'old_values' => ['saldo_saat_ini' => $oldUnitKasSaldo],
                    'new_values' => ['saldo_saat_ini' => $unitKas->fresh()->saldo_saat_ini],
                ];
            }

            $payment->update([
                'status' => self::STATUS_CANCELLED,
                'catatan' => trim((string) $payment->catatan.' [REVERSAL BANK: '.(string) $payload['idTransaksi'].']'),
            ]);
            $jurnalKoreksi = JurnalSikeuService::jurnalKoreksiPembayaran($payment, 'Reversal H2H BTNS Batch '.$nomorJurnal);
            $auditEntries[] = [
                'action' => 'create',
                'table' => $jurnalKoreksi->getTable(),
                'record_id' => (int) $jurnalKoreksi->id,
                'old_values' => null,
                'new_values' => $jurnalKoreksi->toArray(),
            ];

            $auditEntries[] = [
                'action' => 'update',
                'table' => 'sikeu_pembayaran',
                'record_id' => (int) $payment->id,
                'old_values' => $oldPayment,
                'new_values' => $payment->getChanges(),
            ];
            $auditEntries[] = [
                'action' => 'update',
                'table' => 'sikeu_tagihan_mahasiswa',
                'record_id' => (int) $tagihan->id,
                'old_values' => $oldTagihan,
                'new_values' => $tagihan->getChanges(),
            ];
        }

        $batchCheckout->update(['status' => self::STATUS_PENDING]);
        $auditEntries[] = [
            'action' => 'update',
            'table' => 'sikeu_payment_checkouts',
            'record_id' => (int) $batchCheckout->id,
            'old_values' => ['status' => $oldCheckout['status'] ?? null],
            'new_values' => $batchCheckout->getChanges(),
        ];

        $reversal = H2hReversal::create([
            'id_transaksi' => (string) $payload['idTransaksi'],
            'tanggal_transaksi' => $this->bankDate((string) $payload['tanggalTransaksi']),
            'tanggal_transaksi_asal' => $tanggalAsal,
            'nomor_pembayaran' => $nomorPembayaran,
            'nomor_jurnal_pembukuan' => $nomorJurnal,
            'total_nominal' => $grossAmount,
            'kode_bank' => (string) $payload['kodeBank'],
            'checksum' => (string) $payload['checksum'],
        ]);
        array_unshift($auditEntries, [
            'action' => 'create',
            'table' => 'sikeu_h2h_reversals',
            'record_id' => (int) $reversal->id,
            'old_values' => null,
            'new_values' => $reversal->toArray(),
        ]);

        $inquiries = H2hInquiry::where('nomor_pembayaran', $nomorPembayaran)
            ->where('id_tagihan', $idTagihan)
            ->whereNotNull('paid_at')
            ->lockForUpdate()
            ->get();
        foreach ($inquiries as $inquiry) {
            $oldPaidAt = $inquiry->paid_at;
            $inquiry->update(['paid_at' => null]);
            $auditEntries[] = [
                'action' => 'update',
                'table' => 'sikeu_h2h_inquiries',
                'record_id' => (int) $inquiry->id,
                'old_values' => ['paid_at' => $oldPaidAt],
                'new_values' => $inquiry->getChanges(),
            ];
        }

        return [
            'payment' => $firstPayment,
            'tagihan' => $firstTagihan,
            'old_payment' => $oldFirstPayment,
            'new_payment' => $firstPayment->getChanges(),
            'old_tagihan' => $oldFirstTagihan,
            'reversal' => $reversal,
            'principal' => $totalPrincipal,
            'fee' => $totalFee,
            'gross' => $grossAmount,
            'audit_entries' => $auditEntries,
        ];
    }
}
