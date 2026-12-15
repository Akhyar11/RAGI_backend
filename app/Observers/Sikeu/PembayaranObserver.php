<?php

namespace App\Observers\Sikeu;

use App\Models\Sikeu\Pembayaran;
use App\Services\AuditLogService;
use App\Services\Notification\MobilePushService;
use App\Services\Notifications\SystemNotificationService;
use App\Services\Sikeu\PaymentReceiptUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PembayaranObserver
{
    public function created(Pembayaran $pembayaran): void
    {
        try {
            AuditLogService::record(
                action: 'create',
                module: 'sikeu',
                tableName: $pembayaran->getTable(),
                recordId: $pembayaran->id,
                oldValues: null,
                newValues: $pembayaran->getAttributes(),
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log pembayaran: ' . $e->getMessage());
        }

        if ($this->isSuccessfulStatus($pembayaran->status)) {
            $this->dispatchPaymentSuccessNotification($pembayaran);
        }
    }

    public function updated(Pembayaran $pembayaran): void
    {
        if ($pembayaran->wasChanged('status') && $this->isSuccessfulStatus($pembayaran->status)) {
            $this->dispatchPaymentSuccessNotification($pembayaran);
        }
    }

    private function isSuccessfulStatus(?string $status): bool
    {
        return in_array(strtolower((string) $status), ['success', 'valid', 'lunas', 'verified'], true);
    }

    private function dispatchPaymentSuccessNotification(Pembayaran $pembayaran): void
    {
        DB::afterCommit(function () use ($pembayaran): void {
            try {
                $pembayaran->loadMissing('tagihan.mahasiswa.user');
                $tagihan = $pembayaran->tagihan;
                $user = $tagihan?->mahasiswa?->user;

                if (! $user) {
                    return;
                }

                $nominalStr = 'Rp ' . number_format((float) $pembayaran->jumlah_bayar, 0, ',', '.');
                $nomorTagihan = $tagihan->nomor_tagihan ?? ('#' . $pembayaran->tagihan_id);
                $kodeTransaksi = $pembayaran->kode_transaksi ?: ('PAY-' . $pembayaran->id);
                $receiptUrl = PaymentReceiptUrl::forTransaction($kodeTransaksi);
                $title = 'Pembayaran Berhasil Diterima';
                $message = "Pembayaran sebesar {$nominalStr} untuk tagihan {$nomorTagihan} telah berhasil diverifikasi. Kode kuitansi: {$kodeTransaksi}.";

                app(SystemNotificationService::class)->create($user, [
                    'type' => 'sikeu_pembayaran_sukses',
                    'title' => $title,
                    'message' => $message,
                    'url' => $receiptUrl,
                    'entity_type' => 'sikeu_pembayaran',
                    'entity_id' => $pembayaran->id,
                    'priority' => 'high',
                    'dedup_key' => "sikeu_pembayaran_sukses:{$pembayaran->id}",
                    'email' => false,
                ]);

                app(MobilePushService::class)->sendToUsers([$user->id], $title, $message, [
                    'type' => 'sikeu_pembayaran_sukses',
                    'pembayaran_id' => $pembayaran->id,
                    'tagihan_id' => $pembayaran->tagihan_id,
                    'kode_transaksi' => $kodeTransaksi,
                    'nomor_tagihan' => $nomorTagihan,
                    'jumlah_bayar' => (float) $pembayaran->jumlah_bayar,
                    'receipt_url' => $receiptUrl,
                    'route' => '/keuangan?tab=history',
                    'action' => 'receipt',
                ]);
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi pembayaran mahasiswa: ' . $e->getMessage(), [
                    'pembayaran_id' => $pembayaran->id,
                ]);
            }
        });
    }
}
