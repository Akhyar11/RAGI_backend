<?php

namespace App\Services\Spmb;

use App\Models\Sikeu\JurnalUmum;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\PotonganTagihan;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use App\Services\Sikeu\BsnH2hService;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kode diskon susulan: diterapkan admin pada tagihan pendaftaran yang sudah terbit tetapi belum dibayar.
 * Ditolak bila ada kanal pembayaran yang masih memegang nominal lama, agar calon tidak membayar lebih.
 */
class SpmbKodeDiskonSusulanService
{
    public function __construct(
        private readonly SpmbKodeDiskonService $kodeDiskon,
        private readonly SpmbBillingService $billing,
        private readonly MasterBiayaService $masterBiaya,
        private readonly SpmbPotonganCalonService $potonganCalon,
        private readonly SpmbTagihanGuard $guard,
    ) {}

    /** @return array{kode_diskon:string,nominal_diskon:float,sisa_tagihan:float} */
    public function terapkan(PendaftaranCalonMhs $pendaftaran, string $kode, Request $request): array
    {
        return DB::transaction(function () use ($pendaftaran, $kode, $request): array {
            $locked = PendaftaranCalonMhs::query()->lockForUpdate()->findOrFail($pendaftaran->id);
            $bills = $this->billing->stageQuery($locked->id)
                ->with(['detailTagihan', 'virtualAccounts', 'pembayarans'])
                ->orderBy('id')->lockForUpdate()->get();

            $this->assertBolehDiubah($locked, $bills);

            [$details, $billPerKomponen] = $this->rincianTagihan($locked, $bills);
            $potonganCalon = $this->potonganCalon->buildPotonganPayload($locked, 'pendaftaran', $details);
            $potonganSeharusnya = (float) array_sum(array_column($potonganCalon, 'nominal_potongan'));
            if (abs((float) $bills->sum('total_potongan') - $potonganSeharusnya) > 0.01) {
                $this->invalid('Potongan pada tagihan tidak sama dengan potongan calon saat ini, sehingga kode tidak dapat dihitung otomatis.');
            }

            $penggunaan = $this->kodeDiskon->applyToRegistration($locked, $kode, $details, $potonganCalon, true);
            $potonganPerBill = [];
            foreach ($this->kodeDiskon->toTagihanPotongan($penggunaan, $details, $potonganCalon) as $line) {
                $potonganPerBill[$billPerKomponen[$line['komponen_biaya_id']]][] = $line;
            }

            foreach ($bills as $bill) {
                if (isset($potonganPerBill[$bill->id])) {
                    $this->potongTagihan($bill, $potonganPerBill[$bill->id], $penggunaan->kode_diskon, $request);
                }
            }

            $this->kodeDiskon->attachTagihan($penggunaan, (int) $bills->first()->id);
            $oldKode = $locked->kode_diskon;
            $locked->update(['kode_diskon' => $penggunaan->kode_diskon]);
            $this->audit('SPMB', $locked->getTable(), $locked->id, ['kode_diskon' => $oldKode], ['kode_diskon' => $penggunaan->kode_diskon], $request);
            app(SpmbPaymentStatusService::class)->sync($locked->id, false);

            return [
                'kode_diskon' => $penggunaan->kode_diskon,
                'nominal_diskon' => (float) $penggunaan->nominal_diskon,
                'sisa_tagihan' => (float) $bills->sum(fn (TagihanMahasiswa $bill) => $this->bersih($bill)),
            ];
        });
    }

    private function assertBolehDiubah(PendaftaranCalonMhs $pendaftaran, Collection $bills): void
    {
        if ($bills->isEmpty()) {
            $this->invalid('Tagihan pendaftaran belum terbit. Isi kode diskon lewat edit pendaftaran.');
        }
        if ($pendaftaran->kodeDiskonUsage()->exists()) {
            $this->invalid('Pendaftaran ini sudah memakai kode diskon.');
        }

        $this->guard->assertBelumDibayar($pendaftaran, $bills);
    }

    /**
     * Susun ulang rincian tagihan beserta komponen Master Biaya-nya.
     *
     * @return array{0:list<array<string,mixed>>,1:array<int,int>} rincian, dan id tagihan per komponen
     */
    private function rincianTagihan(PendaftaranCalonMhs $pendaftaran, Collection $bills): array
    {
        $master = $this->masterBiaya->buildDetailTagihan(
            $pendaftaran->resolveJalurMasukId(),
            $pendaftaran->program_studi_id,
            true,
        );
        $details = [];
        $billPerKomponen = [];

        foreach ($bills as $bill) {
            foreach ($bill->detailTagihan as $line) {
                if ($line->keterangan === SpmbBillingService::KETERANGAN_BIAYA_GATEWAY) {
                    continue;
                }
                $match = null;
                foreach ($master as $index => $item) {
                    if ($item['keterangan'] === $line->keterangan && abs($item['nominal'] - (float) $line->nominal) < 0.01) {
                        $match = $item;
                        unset($master[$index]);
                        break;
                    }
                }
                if (! $match) {
                    $this->invalid('Rincian tagihan tidak lagi sama dengan Master Biaya, sehingga kode tidak dapat dihitung otomatis.');
                }
                $details[] = $match;
                $billPerKomponen[$match['komponen_biaya_id']] = (int) $bill->id;
            }
        }

        return [$details, $billPerKomponen];
    }

    private function potongTagihan(TagihanMahasiswa $bill, array $lines, string $kode, Request $request): void
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $potongan = PotonganTagihan::create([
                'tagihan_id' => $bill->id,
                'tipe' => $line['tipe'],
                'nominal_potongan' => $line['nominal_potongan'],
                'keterangan' => $line['keterangan'],
                'diinput_oleh' => $request->user()->id,
            ]);
            $total += (float) $line['nominal_potongan'];
            $this->audit('SIKEU', $potongan->getTable(), $potongan->id, null, $potongan->getAttributes(), $request);
        }

        $old = $bill->getOriginal();
        $bill->total_potongan = (float) $bill->total_potongan + $total;
        $sisa = $this->bersih($bill);
        if ($sisa <= 0) {
            $bill->status = TagihanMahasiswa::STATUS_LUNAS;
        }
        $bill->save();
        $this->audit('SIKEU', $bill->getTable(), $bill->id, array_intersect_key($old, $bill->getChanges()), $bill->getChanges(), $request);

        foreach ($bill->virtualAccounts as $va) {
            $oldVa = $va->getOriginal();
            $va->update(['nominal' => $sisa, 'status' => $sisa <= 0 ? 'nonaktif' : $va->status]);
            if ($changes = $va->getChanges()) {
                $this->audit('SIKEU', $va->getTable(), $va->id, array_intersect_key($oldVa, $changes), $changes, $request);
            }
        }
        // H2H native menyimpan nominal billing di tagihan; hitung ulang agar inquiry bank memakai nominal baru.
        if (! empty($bill->h2h_billing_id) && $bill->payment_gateway_name === PaymentGatewayConfig::H2H && $sisa > 0) {
            BsnH2hService::terbitkanBilling($bill);
        }

        // Jurnal potongan hanya sah bila piutangnya pernah dibukukan saat penerbitan.
        $adaPenerbitan = JurnalUmum::where('jenis_sumber', 'pembayaran_mahasiswa')
            ->where('referensi_id', $bill->id)
            ->where('keterangan', 'like', 'Penerbitan tagihan%')
            ->exists();
        if ($adaPenerbitan) {
            JurnalSikeuService::jurnalPotongan($bill, $total, 'Kode diskon '.$kode);
        }
    }

    private function bersih(TagihanMahasiswa $bill): float
    {
        return max(0, round((float) $bill->total_tagihan + (float) $bill->total_denda - (float) $bill->total_potongan, 2));
    }

    private function audit(string $module, string $table, int $id, ?array $old, ?array $new, Request $request): void
    {
        try {
            AuditLogService::record(module: $module, action: $old === null ? 'create' : 'update', tableName: $table, recordId: $id, oldValues: $old, newValues: $new, request: $request);
        } catch (\Throwable $exception) {
            Log::warning('Gagal mencatat audit kode diskon susulan: '.$exception->getMessage());
        }
    }

    private function invalid(string $message): never
    {
        abort(400, $message);
    }
}
