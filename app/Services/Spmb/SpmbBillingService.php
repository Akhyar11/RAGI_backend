<?php

namespace App\Services\Spmb;

use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\Sikeu\BsnH2hService;
use App\Services\Sikeu\ExternalTagihanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpmbBillingService
{
    /** Sama dengan keterangan rincian biaya gateway di ExternalTagihanService. */
    public const KETERANGAN_BIAYA_GATEWAY = 'Biaya Layanan Virtual Account (fee + PPN)';

    public function __construct(private readonly ExternalTagihanService $issuer, private readonly SpmbBillAllocator $allocator) {}

    public function stageQuery(int $applicationId, bool $reenrollment = false): Builder
    {
        return TagihanMahasiswa::spmbStage($applicationId, $reenrollment);
    }

    public function issue(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $application = PendaftaranCalonMhs::query()->lockForUpdate()->findOrFail($payload['calon_mahasiswa_id']);
            $reenrollment = $payload['tipe_referensi'] === TagihanMahasiswa::TIPE_SPMB_DAFTAR_ULANG;
            $existing = $this->stageQuery($application->id, $reenrollment)->with(['virtualAccount', 'detailTagihan'])->orderBy('id')->get();
            if ($existing->isNotEmpty()) {
                return $this->envelope($existing->all());
            }
            $details = $payload['details'];
            $default = PaymentGatewayConfig::activeSpmb();
            $allowLocalVa = (bool) ($payload['allow_local_va'] ?? false);
            foreach ($details as &$detail) {
                $selectedName = $detail['payment_gateway_name'] ?? null;
                $id = $detail['payment_gateway_config_id'] ?? null;
                $gateway = $id ? PaymentGatewayConfig::find($id) : ($selectedName
                    ? PaymentGatewayConfig::query()->where('gateway_name', $selectedName)->where('is_active', true)->first()
                    : $default);
                if ($selectedName && ! in_array($selectedName, PaymentGatewayConfig::SPMB_CHANNELS, true)) {
                    throw ValidationException::withMessages(['payment_gateway_name' => 'Kanal yang dipilih belum didukung untuk pembayaran SPMB.']);
                }
                if ($selectedName && (! $gateway || ! $gateway->is_active || $gateway->gateway_name !== $selectedName)) {
                    throw ValidationException::withMessages(['payment_gateway_name' => 'Kanal yang dipilih belum dikonfigurasi aktif di SIKEU.']);
                }
                if (! $id && ! $selectedName && (! $gateway || ! $gateway->is_active || ! in_array($gateway->gateway_name, PaymentGatewayConfig::SPMB_CHANNELS, true)) && ! $allowLocalVa) {
                    throw ValidationException::withMessages(['payment_gateway_config_id' => 'Kanal default pembayaran SPMB belum dikonfigurasi. Pilih kanal aktif pada komponen biaya atau atur default SIKEU.']);
                }
                if ($id && (! $gateway || ! $gateway->is_active || ! in_array($gateway->gateway_name, PaymentGatewayConfig::SPMB_CHANNELS, true)
                    || ($selectedName && $gateway->gateway_name !== $selectedName))) {
                    throw ValidationException::withMessages(['payment_gateway_config_id' => 'Kanal pembayaran komponen biaya tidak aktif atau tidak didukung. Hubungi panitia SPMB.']);
                }
                $detail['payment_gateway_config_id'] = $gateway && in_array($gateway->gateway_name, PaymentGatewayConfig::SPMB_CHANNELS, true) ? $gateway->id : null;
            }
            unset($detail);
            $bills = [];
            $zeroBills = [];
            foreach ($this->allocator->split($details, $payload['potongan'] ?? []) as $group) {
                $group['force_local_va'] = $allowLocalVa && empty($group['payment_gateway_config_id']);
                $issued = $this->issuer->issueExternalBill(array_merge($payload, $group));
                $bill = $issued['tagihan'];
                $net = (float) $bill->total_tagihan - (float) $bill->total_potongan;
                if ($net <= 0) {
                    $zeroBills[] = $bill;
                }
                $bills[] = $bill;
            }
            foreach ($zeroBills as $bill) {
                $bill->update(['status' => 'lunas']);
            }
            app(SpmbPaymentStatusService::class)->sync($application->id, $reenrollment);

            return $this->envelope($bills);
        });
    }

    /**
     * Perkiraan biaya admin payment gateway yang ditanggung pendaftar, per kanal tagihan.
     * Midtrans/Xendit: ditambahkan ke tagihan saat invoice terbit, walau nominal habis terpotong.
     * H2H: ditambahkan saat billing bank, hanya bila masih ada yang harus dibayar.
     *
     * @return array{total: float, tetap: float} `tetap` = bagian yang tetap ditagih bila nominal habis.
     */
    public function biayaAdmin(array $details): array
    {
        $default = PaymentGatewayConfig::activeSpmb();
        $kanal = [];
        foreach ($details as $detail) {
            $id = $detail['payment_gateway_config_id'] ?? null;
            $name = $detail['payment_gateway_name'] ?? null;
            $gateway = $id ? PaymentGatewayConfig::find($id) : ($name
                ? PaymentGatewayConfig::query()->where('gateway_name', $name)->where('is_active', true)->first()
                : $default);
            if ($gateway?->is_active && in_array($gateway->gateway_name, PaymentGatewayConfig::SPMB_CHANNELS, true)) {
                $kanal[$gateway->id] = $gateway;
            }
        }

        $tetap = 0.0;
        $h2h = 0.0;
        foreach ($kanal as $gateway) {
            if ($gateway->gateway_name === PaymentGatewayConfig::H2H) {
                $h2h = (float) BsnH2hService::configuredVaFee();
            } elseif ($gateway->charge_fee_to_payer) {
                $tetap += $gateway->computeVaFee();
            }
        }

        return ['total' => round($tetap + $h2h, 2), 'tetap' => round($tetap, 2)];
    }

    /** Biaya gateway yang sudah termasuk di dalam total tagihan. */
    public function biayaAdminTermasuk(TagihanMahasiswa $bill): float
    {
        return (float) $bill->detailTagihan->where('keterangan', self::KETERANGAN_BIAYA_GATEWAY)->sum('nominal');
    }

    public function envelope(array $bills): array
    {
        $items = array_map(function (TagihanMahasiswa $bill): array {
            $bill->loadMissing(['virtualAccount', 'detailTagihan']);

            // Biaya gateway yang sudah termasuk di total_tagihan, agar bisa dirinci terpisah.
            $biayaAdmin = $this->biayaAdminTermasuk($bill);

            return ['tagihan' => $bill, 'virtual_account' => $bill->virtualAccount, 'biaya_admin_termasuk' => $biayaAdmin];
        }, $bills);

        return array_merge($items[0] ?? ['tagihan' => null, 'virtual_account' => null], ['tagihan_list' => $items]);
    }
}
