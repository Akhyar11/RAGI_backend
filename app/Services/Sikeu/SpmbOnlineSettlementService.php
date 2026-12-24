<?php

namespace App\Services\Sikeu;

use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\VirtualAccount;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SpmbOnlineSettlementService
{
    public function reconcileMidtransForApplicant(int $applicationId): void
    {
        $attempts = PaymentCheckout::query()
            ->where('gateway_name', PaymentGatewayConfig::MIDTRANS)
            ->where('status', 'pending')
            ->whereHas('tagihan', fn ($query) => $query->where('calon_mahasiswa_id', $applicationId)->where('source_system', 'SPMB'))
            ->get();

        foreach ($attempts as $attempt) {
            if (Cache::add('spmb-midtrans-reconcile:'.$attempt->id, true, now()->addSeconds(10))) {
                $this->reconcileMidtrans($attempt);
            }
        }
    }

    public function midtrans(array $payload): array
    {
        $attempt = PaymentCheckout::where('order_id', $payload['order_id'] ?? '')->firstOrFail();
        abort_unless($attempt->gateway_name === PaymentGatewayConfig::MIDTRANS, 400, 'Provider pembayaran tidak sesuai.');
        $key = $attempt->gateway?->api_key_encrypted;
        $signature = hash('sha512', ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$key);
        abort_unless($key && hash_equals($signature, (string) ($payload['signature_key'] ?? '')), 400, 'Signature key tidak valid.');
        $status = $payload['transaction_status'] ?? '';
        $paid = $status === 'settlement' || ($status === 'capture' && ($payload['fraud_status'] ?? '') === 'accept');

        return $this->apply($attempt, $paid, $payload['gross_amount'] ?? 0, 'MIDTRANS_'.strtoupper($payload['payment_type'] ?? 'ONLINE'), $status);
    }

    private function reconcileMidtrans(PaymentCheckout $attempt): void
    {
        $serverKey = $attempt->gateway?->api_key_encrypted;
        if (! $serverKey) {
            return;
        }

        $host = $attempt->environment === 'production' ? 'api.midtrans.com' : 'api.sandbox.midtrans.com';
        try {
            $response = Http::withBasicAuth($serverKey, '')->acceptJson()->timeout(8)
                ->get('https://'.$host.'/v2/'.rawurlencode($attempt->order_id).'/status');
        } catch (\Throwable $exception) {
            Log::warning('Gagal merekonsiliasi status checkout Midtrans SPMB.', ['checkout_id' => $attempt->id]);
            return;
        }

        $payload = $response->json();
        if (! $response->successful() || ! is_array($payload)
            || ($payload['order_id'] ?? null) !== $attempt->order_id
            || ($payload['currency'] ?? null) !== 'IDR'
            || ! is_numeric($payload['gross_amount'] ?? null)
            || (int) round((float) $payload['gross_amount'] * 100) !== (int) round((float) $attempt->amount * 100)) {
            return;
        }

        $status = (string) ($payload['transaction_status'] ?? '');
        $paid = $status === 'settlement' || ($status === 'capture' && ($payload['fraud_status'] ?? '') === 'accept');
        if ($paid) {
            if (($payload['status_code'] ?? null) === '200') {
                $this->apply($attempt, true, $payload['gross_amount'], 'MIDTRANS_'.strtoupper($payload['payment_type'] ?? 'ONLINE'), $status);
            }
        } elseif (in_array($status, ['expire', 'cancel', 'deny', 'failure'], true)) {
            $attempt->update(['status' => 'expired']);
        }
    }

    public function xendit(array $payload, string $token): array
    {
        $attempt = PaymentCheckout::where('order_id', $payload['external_id'] ?? '')->firstOrFail();
        abort_unless($attempt->gateway_name === PaymentGatewayConfig::XENDIT, 400, 'Provider pembayaran tidak sesuai.');
        $expected = $attempt->gateway?->webhook_token_encrypted;
        abort_unless($expected && hash_equals($expected, $token), 401, 'Token callback tidak valid.');
        abort_unless(($payload['id'] ?? null) === $attempt->provider_id, 400, 'Identitas invoice tidak sesuai.');
        abort_unless(($payload['currency'] ?? '') === 'IDR', 400, 'Mata uang pembayaran tidak sesuai.');
        $paid = ($payload['status'] ?? '') === 'PAID';

        return $this->apply($attempt, $paid, $paid ? ($payload['paid_amount'] ?? $payload['amount'] ?? 0) : ($payload['amount'] ?? 0),
            'XENDIT_'.strtoupper($payload['payment_method'] ?? 'ONLINE'), strtolower($payload['status'] ?? 'pending'));
    }

    private function apply(PaymentCheckout $attempt, bool $paid, mixed $amount, string $channel, string $status): array
    {
        if (! is_numeric($amount) || (int) round((float) $amount * 100) !== (int) round((float) $attempt->amount * 100)) {
            throw ValidationException::withMessages(['amount' => 'Nominal pembayaran tidak sesuai dengan checkout yang diterbitkan.']);
        }

        return DB::transaction(function () use ($attempt, $paid, $channel, $status): array {
            $bill = $attempt->tagihan;
            if ($bill->calon_mahasiswa_id) {
                PendaftaranCalonMhs::whereKey($bill->calon_mahasiswa_id)->lockForUpdate()->firstOrFail();
            } elseif ($bill->mahasiswa_id) {
                Mahasiswa::whereKey($bill->mahasiswa_id)->lockForUpdate()->firstOrFail();
            }

            $attempt = PaymentCheckout::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $targetIds = is_array($attempt->tagihan_ids) && count($attempt->tagihan_ids) > 1
                ? array_values(array_unique(array_map('intval', $attempt->tagihan_ids)))
                : [(int) $bill->id];
            $isBatch = count($targetIds) > 1;

            $bills = TagihanMahasiswa::whereIn('id', $targetIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($bills->count() !== count($targetIds)) {
                throw ValidationException::withMessages(['tagihan' => 'Sebagian tagihan dalam checkout tidak ditemukan.']);
            }

            $transactionCode = 'SPMB-CHECKOUT-'.$attempt->id;
            if ($attempt->status === 'paid' || Pembayaran::where('kode_transaksi', $transactionCode)->exists()) {
                return ['processed' => false, 'status' => 'paid'];
            }
            if (! $paid) {
                if (in_array($status, ['expire', 'expired', 'cancel', 'deny', 'failed'], true)) {
                    $attempt->update(['status' => 'expired']);
                }

                return ['processed' => false, 'status' => $status];
            }

            $adminFee = (float) ($attempt->admin_fee ?? 0);
            $billPortion = max(0, (float) $attempt->amount - $adminFee);
            $totalRemainingCents = 0;
            $billRemainders = [];
            foreach ($bills as $b) {
                if ($b->status === 'lunas') {
                    throw ValidationException::withMessages(['tagihan' => 'Tagihan telah berubah atau sudah dibayar melalui transaksi lain; pembayaran memerlukan rekonsiliasi.']);
                }
                $remCents = (int) round(((float) $b->total_tagihan + (float) $b->total_denda - (float) $b->total_potongan - (float) $b->total_bayar) * 100);
                $totalRemainingCents += $remCents;
                $billRemainders[$b->id] = max(0.0, $remCents / 100);
            }

            $portionCents = (int) round($billPortion * 100);
            // Pembayaran sebagian hanya sah untuk satu tagihan daftar ulang; selain itu harus melunasi seluruh sisa.
            $partialAllowed = ! $isBatch && $bills->first()->tipe_referensi === TagihanMahasiswa::TIPE_SPMB_DAFTAR_ULANG
                && $portionCents > 0 && $portionCents < $totalRemainingCents;
            if ($totalRemainingCents !== $portionCents && ! $partialAllowed) {
                throw ValidationException::withMessages(['tagihan' => 'Tagihan telah berubah atau sudah dibayar melalui transaksi lain; pembayaran memerlukan rekonsiliasi.']);
            }

            $unitKas = JurnalSikeuService::resolveUnitKasUntukChannel($channel, null);
            $note = 'Pembayaran checkout '.$attempt->order_id;
            if ($adminFee > 0) {
                $note .= ' (termasuk biaya admin Rp '.number_format($adminFee, 0, ',', '.').')';
            }

            $pembayaranIds = [];
            foreach ($bills as $b) {
                $amount = $partialAllowed ? $portionCents / 100 : $billRemainders[$b->id];
                $lunasSetelah = ! $partialAllowed;
                $kodeTx = $isBatch ? ($transactionCode.'-'.$b->id) : $transactionCode;
                if (Pembayaran::where('kode_transaksi', $kodeTx)->exists()) {
                    continue;
                }
                $oldBill = $b->getOriginal();
                $payment = Pembayaran::create([
                    'tagihan_id' => $b->id, 'unit_kas_id' => $unitKas?->id, 'kode_transaksi' => $kodeTx,
                    'jumlah_bayar' => $amount, 'waktu_bayar' => now(), 'channel_bayar' => $channel, 'status' => 'success',
                    'catatan' => $note, 'fee_amount' => $isBatch ? 0 : $adminFee,
                ]);
                $pembayaranIds[] = $payment->id;
                if ($unitKas) {
                    $unitKas->increment('saldo_saat_ini', $amount);
                }
                $b->update(['total_bayar' => (float) $b->total_bayar + $amount, 'status' => $lunasSetelah ? 'lunas' : 'sebagian']);
                DetailTagihan::alokasikan($b, $amount);
                if ($lunasSetelah) {
                    VirtualAccount::where('tagihan_id', $b->id)->where('status', 'aktif')->update(['status' => 'dibayar']);
                }
                $journal = AutoJournalService::recordStudentPaymentJournal($b, $amount, $unitKas);
                if (! $journal) {
                    throw new \RuntimeException('Jurnal pembayaran belum dapat dibukukan. Periksa pemetaan COA dan unit kas kanal pembayaran.');
                }
                try {
                    AuditLogService::record(module: 'SIKEU', action: 'create', tableName: $payment->getTable(), recordId: $payment->id,
                        newValues: $payment->getAttributes());
                    AuditLogService::record(module: 'SIKEU', action: 'update', tableName: $b->getTable(), recordId: $b->id,
                        oldValues: $oldBill, newValues: $b->getChanges());
                } catch (\Throwable $exception) {
                    Log::warning('Gagal mencatat audit pelunasan checkout: '.$exception->getMessage());
                }
            }

            $attempt->update(['status' => 'paid']);

            return [
                'processed' => true,
                'status' => 'paid',
                'pembayaran_id' => $pembayaranIds[0] ?? null,
                'pembayaran_ids' => $pembayaranIds,
            ];
        });
    }
}
