<?php

namespace App\Services\Spmb;

use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\Sikeu\BsnH2hService;
use Illuminate\Support\Collection;

/**
 * Syarat sebelum nominal tagihan pendaftaran boleh diubah atau tagihannya dibatalkan:
 * belum ada uang masuk dan tidak ada kanal pembayaran yang masih memegang nominal lama.
 */
class SpmbTagihanGuard
{
    public function assertBelumDibayar(PendaftaranCalonMhs $pendaftaran, Collection $bills): void
    {
        // Precondition gagal (bukan kesalahan input) dikembalikan sebagai 400.
        $tolak = static fn (string $pesan) => abort(400, $pesan);

        $dibayar = $bills->contains(fn (TagihanMahasiswa $bill) => (float) $bill->total_bayar > 0
            || $bill->status !== 'belum_bayar'
            || $bill->pembayarans->whereIn('status', ['pending', 'success'])->isNotEmpty());
        if ($dibayar || $pendaftaran->status_pembayaran === PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS) {
            $tolak('Hanya tagihan yang belum dibayar yang dapat diubah atau dibatalkan.');
        }

        $ids = $bills->pluck('id')->all();
        $checkoutAktif = PaymentCheckout::query()
            ->whereIn('status', ['creating', 'pending'])
            ->where('expires_at', '>', now())
            ->where(function ($query) use ($ids): void {
                $query->whereIn('tagihan_id', $ids);
                foreach ($ids as $id) {
                    $query->orWhereJsonContains('tagihan_ids', $id);
                }
            })->exists();
        if ($checkoutAktif) {
            $tolak('Masih ada link pembayaran online yang aktif. Coba lagi setelah link kedaluwarsa (maksimal 24 jam).');
        }

        foreach ($bills as $bill) {
            if ($bill->virtualAccounts->contains(fn ($va) => ! empty($va->xendit_va_id))) {
                $tolak('Virtual Account Xendit sudah terbit untuk tagihan ini. Hubungi panitia SPMB.');
            }
            if (! empty($bill->h2h_billing_id) && ! BsnH2hService::isNativeMode()) {
                $tolak('Billing H2H sudah terkirim ke bank. Hubungi panitia SPMB.');
            }
        }

        $today = now()->toDateString();
        if (PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
            ->where('tanggal_mulai', '<=', $today)->where('tanggal_selesai', '>=', $today)->exists()) {
            $tolak('Periode akuntansi berjalan sudah ditutup.');
        }
    }
}
