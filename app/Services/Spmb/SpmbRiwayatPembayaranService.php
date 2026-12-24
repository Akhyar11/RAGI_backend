<?php

namespace App\Services\Spmb;

use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Support\Collection;

/**
 * Riwayat transaksi SPMB milik satu akun pendaftar: pembayaran yang tercatat di SIKEU
 * ditambah checkout online yang belum selesai atau kedaluwarsa.
 */
class SpmbRiwayatPembayaranService
{
    private const LABEL_PEMBAYARAN = [
        'success' => 'Berhasil',
        'pending' => 'Menunggu verifikasi',
        'failed' => 'Gagal',
        'reversed' => 'Dibatalkan',
        'rejected' => 'Ditolak',
    ];

    public function untukAkun(int $userId): Collection
    {
        $tagihan = TagihanMahasiswa::query()
            ->whereIn('calon_mahasiswa_id', PendaftaranCalonMhs::where('user_id', $userId)->select('id'))
            ->where('source_system', 'SPMB')
            ->get(['id', 'nomor_tagihan', 'tipe_referensi'])
            ->keyBy('id');

        $pembayaran = Pembayaran::whereIn('tagihan_id', $tagihan->keys())->get()
            ->toBase()
            ->map(fn (Pembayaran $item): array => $this->baris($tagihan->get($item->tagihan_id), [
                'id' => 'bayar-'.$item->id,
                'kode_transaksi' => $item->kode_transaksi,
                'waktu' => ($item->waktu_bayar ?? $item->created_at)?->toIso8601String(),
                'nominal' => (float) $item->jumlah_bayar,
                'biaya_bank' => (float) $item->fee_amount,
                'metode' => $item->channel_bayar,
                'status' => $item->status,
                'status_label' => self::LABEL_PEMBAYARAN[$item->status] ?? $item->status,
                'punya_kwitansi' => $item->status === 'success',
            ]));

        // Checkout yang sudah dibayar terwakili oleh baris pembayarannya.
        $checkout = PaymentCheckout::whereIn('tagihan_id', $tagihan->keys())
            ->whereIn('status', ['pending', 'expired'])->get()
            ->toBase()
            ->map(function (PaymentCheckout $item) use ($tagihan): array {
                $kedaluwarsa = $item->status === 'expired' || $item->expires_at?->isPast();

                return $this->baris($tagihan->get($item->tagihan_id), [
                    'id' => 'checkout-'.$item->id,
                    'kode_transaksi' => $item->order_id,
                    'waktu' => $item->created_at?->toIso8601String(),
                    'nominal' => (float) $item->amount - (float) $item->admin_fee,
                    'biaya_bank' => (float) $item->admin_fee,
                    'metode' => strtoupper($item->gateway_name),
                    'status' => $kedaluwarsa ? 'expired' : 'menunggu',
                    'status_label' => $kedaluwarsa ? 'Kedaluwarsa' : 'Menunggu pembayaran',
                    'punya_kwitansi' => false,
                ]);
            });

        return $pembayaran->concat($checkout)->values();
    }

    /** Filter per kolom tabel riwayat; nilai kosong diabaikan. */
    public function filter(Collection $items, array $filters): Collection
    {
        $isi = fn (string $key): ?string => isset($filters[$key]) && $filters[$key] !== '' ? strtolower(trim((string) $filters[$key])) : null;
        $memuat = fn (?string $teks, string $cari): bool => str_contains(strtolower(str_replace('_', ' ', (string) $teks)), str_replace('_', ' ', $cari));

        return $items->filter(function (array $item) use ($isi, $memuat): bool {
            $tanggal = substr((string) $item['waktu'], 0, 10);

            return (! $isi('search') || $memuat($item['nomor_tagihan'].' '.$item['kode_transaksi'].' '.$item['metode'], $isi('search')))
                && (! $isi('tahap') || $item['tahap'] === $isi('tahap'))
                && (! $isi('status') || $item['status'] === $isi('status'))
                && (! $isi('metode') || $memuat($item['metode'], $isi('metode')))
                && (! $isi('tanggal_dari') || $tanggal >= $isi('tanggal_dari'))
                && (! $isi('tanggal_sampai') || $tanggal <= $isi('tanggal_sampai'))
                && ($isi('nominal_min') === null || $item['nominal'] >= (float) $isi('nominal_min'))
                && ($isi('nominal_max') === null || $item['nominal'] <= (float) $isi('nominal_max'));
        })->values();
    }

    private function baris(TagihanMahasiswa $tagihan, array $data): array
    {
        return $data + [
            'nomor_tagihan' => $tagihan->nomor_tagihan,
            'tahap' => $tagihan->tipe_referensi === TagihanMahasiswa::TIPE_SPMB_DAFTAR_ULANG ? 'daftar_ulang' : 'pendaftaran',
        ];
    }
}
