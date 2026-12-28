<?php

namespace App\Services\Spmb;

use App\Models\Sikeu\JurnalUmum;
use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranBuktiPembayaran;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Pembatalan tagihan pendaftaran oleh calon mahasiswa sendiri, selama belum ada pembayaran. */
class SpmbPembatalanTagihanService
{
    public function __construct(
        private readonly SpmbBillingService $billing,
        private readonly SpmbTagihanGuard $guard,
        private readonly SpmbKodeDiskonService $kodeDiskon,
    ) {}

    public function batalkan(PendaftaranCalonMhs $pendaftaran, Request $request): void
    {
        DB::transaction(function () use ($pendaftaran, $request): void {
            $locked = PendaftaranCalonMhs::query()->lockForUpdate()->findOrFail($pendaftaran->id);
            $bills = $this->billing->stageQuery($locked->id)
                ->with(['detailTagihan', 'potonganTagihan', 'virtualAccounts', 'pembayarans'])
                ->orderBy('id')->lockForUpdate()->get();

            if ($bills->isEmpty()) {
                $this->invalid('Tidak ada tagihan pendaftaran yang dapat dibatalkan.');
            }
            $this->guard->assertBelumDibayar($locked, $bills);
            if (PendaftaranBuktiPembayaran::where('pendaftaran_id', $locked->id)->exists()) {
                $this->invalid('Sudah ada bukti transfer pada pendaftaran ini. Hubungi panitia SPMB.');
            }
            if (! $locked->gelombangPenerimaan?->pendaftaran_dibuka) {
                $this->invalid('Gelombang pendaftaran sudah ditutup, sehingga tagihan baru tidak dapat diterbitkan lagi.');
            }

            // Lepas tautan dulu agar kode diskon bisa dikembalikan setelah tagihan dihapus.
            $locked->kodeDiskonUsage()->update(['tagihan_id' => null]);
            foreach ($bills as $bill) {
                $this->hapus($bill, $request);
            }
            $this->kodeDiskon->releaseFromRegistration($locked);

            $old = $locked->status_pembayaran;
            $locked->update(['status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_BELUM]);
            if ($old !== $locked->status_pembayaran) {
                $this->audit('SPMB', 'update', $locked->getTable(), $locked->id, ['status_pembayaran' => $old], ['status_pembayaran' => $locked->status_pembayaran], $request);
            }
        });
    }

    private function hapus(TagihanMahasiswa $bill, Request $request): void
    {
        $snapshot = $bill->attributesToArray() + [
            'detail' => $bill->detailTagihan->toArray(),
            'potongan' => $bill->potonganTagihan->toArray(),
            'virtual_account' => $bill->virtualAccounts->toArray(),
            'dispensasi' => $bill->dispensasis()->get()->toArray(),
            'denda' => $bill->dendaTagihan()->get()->toArray(),
        ];

        // Hanya link kedaluwarsa/gagal yang tersisa di sini (yang aktif sudah ditolak guard).
        foreach (PaymentCheckout::where('tagihan_id', $bill->id)->get() as $checkout) {
            $this->audit('SIKEU', 'delete', $checkout->getTable(), $checkout->id, $checkout->only(['order_id', 'amount', 'status']), null, $request);
            $checkout->delete();
        }

        // Balik jurnal hanya bila penerbitannya pernah dibukukan.
        $adaPenerbitan = JurnalUmum::where('jenis_sumber', 'pembayaran_mahasiswa')
            ->where('referensi_id', $bill->id)->where('keterangan', 'like', 'Penerbitan tagihan%')->exists();
        if ($adaPenerbitan && (float) $bill->total_potongan > 0) {
            JurnalSikeuService::jurnalPembatalanPotongan($bill, (float) $bill->total_potongan, 'Pembatalan tagihan oleh calon mahasiswa');
        }
        JurnalSikeuService::jurnalPembatalanTagihan($bill);

        $bill->virtualAccounts()->delete();
        $bill->potonganTagihan()->delete();
        $bill->detailTagihan()->delete();
        $bill->dispensasis()->delete();
        $bill->dendaTagihan()->delete();
        $bill->delete();

        $this->audit('SIKEU', 'delete', $bill->getTable(), $bill->id, $snapshot, null, $request);
    }

    private function audit(string $module, string $action, string $table, int $id, ?array $old, ?array $new, Request $request): void
    {
        try {
            AuditLogService::record(module: $module, action: $action, tableName: $table, recordId: $id, oldValues: $old, newValues: $new, request: $request);
        } catch (\Throwable $exception) {
            Log::warning('Gagal mencatat audit pembatalan tagihan SPMB: '.$exception->getMessage());
        }
    }

    private function invalid(string $message): never
    {
        abort(400, $message);
    }
}
