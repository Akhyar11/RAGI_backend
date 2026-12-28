<?php

namespace App\Services\Sikeu;

use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\VirtualAccount;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MahasiswaCheckoutService
{
    /**
     * Kanal pembayaran aktif yang dikonfigurasi admin (Midtrans / Xendit / BSN H2H).
     */
    public function getPaymentChannels(): array
    {
        $activeGateway = PaymentGatewayConfig::active();
        $bsnConfig = PaymentGatewayConfig::where('gateway_name', 'bsn_h2h')
            ->where('is_active', true)
            ->first();

        $bsnAdminFee = $bsnConfig
            ? ($bsnConfig->charge_fee_to_payer ? round($bsnConfig->computeVaFee()) : 0.0)
            : (float) BsnH2hService::VA_FEE;

        $activeData = null;
        if ($activeGateway) {
            $computedAdmin = ($activeGateway->charge_fee_to_payer && (float) $activeGateway->va_fee > 0)
                ? (float) round($activeGateway->computeVaFee())
                : 0.0;
            $activeData = $activeGateway->only([
                'id', 'gateway_name', 'environment', 'is_active', 'is_default',
                'va_fee', 'vat_percent', 'charge_fee_to_payer',
            ]) + [
                'va_fee' => (float) ($activeGateway->va_fee ?? 0),
                'vat_percent' => (float) ($activeGateway->vat_percent ?? 0),
                'charge_fee_to_payer' => (bool) $activeGateway->charge_fee_to_payer,
                'admin_fee' => $computedAdmin,
            ];
        }

        return [
            'active_gateway' => $activeData,
            'bsn_h2h_active' => (bool) $bsnConfig,
            'bsn_admin_fee' => $bsnAdminFee,
        ];
    }

    /**
     * Hitung nomor VA dinamis berdasarkan bank & identifier.
     */
    public function computeVaNumber(string $bankCode, string $identifier): string
    {
        $cleanId = preg_replace('/[^0-9]/', '', $identifier);
        if (empty($cleanId)) {
            $cleanId = '20240001';
        }

        switch (strtoupper($bankCode)) {
            case 'MANDIRI':
                return VaNumberService::generate($cleanId, '70012');
            case 'BSN':
                $institutionCode = (string) config('services.bsn.va_prefix', '73131013');
                return $institutionCode . preg_replace('/\s+/', '', trim($identifier));
            case 'BRI':
                return VaNumberService::generate($cleanId, '12345');
            case 'BSI':
                return VaNumberService::generate($cleanId, '70012');
            case 'BCA':
                return VaNumberService::generate($cleanId, '10204');
            case 'PERMATA':
                return VaNumberService::generate($cleanId, '85220');
            case 'QRIS':
                return 'QRIS-' . date('ymd') . '-' . str_pad($cleanId, 6, '0', STR_PAD_LEFT);
            case 'BNI':
            default:
                return VaNumberService::generate($cleanId);
        }
    }

    /**
     * Terbitkan consolidated official invoice & VA untuk tagihan yang dipilih.
     */
    public function generateBatchInvoice(int $mahasiswaId, array $tagihanIds = [], string $bankCode = 'BSN'): array
    {
        $bankCode = strtoupper($bankCode ?: 'BSN');

        $query = TagihanMahasiswa::with(['details.masterBiaya', 'virtualAccount', 'mahasiswa.programStudi', 'tipeTagihanMahasiswa'])
            ->where('mahasiswa_id', $mahasiswaId);

        if (!empty($tagihanIds)) {
            $query->whereIn('id', $tagihanIds);
        }

        $tagihans = $query->orderBy('id', 'asc')->get();

        if ($tagihans->isEmpty()) {
            throw ValidationException::withMessages([
                'tagihan_ids' => 'Tidak ada tagihan yang dipilih atau tagihan tidak ditemukan.',
            ]);
        }

        $firstTagihan = $tagihans->first();
        $mhs = $firstTagihan->mahasiswa;
        $tipeMhs = $firstTagihan->tipeTagihanMahasiswa;

        $nim = $mhs?->nim ?? $tipeMhs?->nim ?? ($mahasiswaId ? (string) $mahasiswaId : '-');
        $nama = $mhs?->nama_lengkap ?? $tipeMhs?->nama_mahasiswa ?? ('Mahasiswa #' . $mahasiswaId);
        $prodi = $mhs?->programStudi?->nama ?? $mhs?->programStudi?->nama_prodi ?? '-';
        $angkatan = $mhs?->angkatan ?? $tipeMhs?->tahun_angkatan ?? null;

        $totalTagihan = 0;
        $totalPotongan = 0;
        $totalDenda = 0;
        $totalBayar = 0;
        $allItems = [];
        $periodeLabels = [];

        foreach ($tagihans as $t) {
            $totalTagihan += (float) $t->total_tagihan;
            $totalPotongan += (float) $t->total_potongan;
            $totalDenda += (float) $t->total_denda;
            $totalBayar += (float) $t->total_bayar;

            $lbl = $t->semester ? ('Semester ' . $t->semester) : 'Tagihan Kampus';
            if (!in_array($lbl, $periodeLabels, true)) {
                $periodeLabels[] = $lbl;
            }

            foreach ($t->details as $d) {
                $allItems[] = [
                    'deskripsi' => $d->keterangan ?: ($d->masterBiaya->nama ?? 'Komponen Biaya'),
                    'nama_biaya' => $d->masterBiaya->nama ?? 'Biaya Kuliah',
                    'tagihan_nomor' => $t->nomor_tagihan,
                    'nominal' => (float) $d->nominal,
                    'potongan' => (float) $d->potongan,
                    'nominal_bersih' => (float) $d->nominal_bersih,
                ];
            }
        }

        $totalSisa = max(0, ($totalTagihan + $totalDenda - $totalPotongan) - $totalBayar);
        $vaNumber = $this->computeVaNumber($bankCode, $nim);

        $bsnConfig = PaymentGatewayConfig::where('gateway_name', PaymentGatewayConfig::H2H)->first();
        $adminFee = $bankCode === 'BSN'
            ? ($bsnConfig
                ? ($bsnConfig->charge_fee_to_payer ? round($bsnConfig->computeVaFee()) : 0.0)
                : (float) BsnH2hService::VA_FEE)
            : 0.0;
        $totalDenganAdmin = $totalSisa > 0 ? ($totalSisa + $adminFee) : 0.0;

        $invoiceNumber = count($tagihans) === 1
            ? 'INV-' . $firstTagihan->nomor_tagihan
            : 'INV-GABUNGAN-' . date('Ymd') . '-' . Str::upper(Str::random(4));

        $invoiceData = [
            'invoice_number' => $invoiceNumber,
            'tanggal_terbit' => date('Y-m-d'),
            'jatuh_tempo' => date('Y-m-d', strtotime('+30 days')),
            'periode' => implode(', ', $periodeLabels),
            'mahasiswa' => [
                'nama' => $nama,
                'nim' => $nim,
                'prodi' => $prodi,
                'angkatan' => $angkatan,
            ],
            'virtual_account' => [
                'bank' => $bankCode === 'QRIS' ? 'QRIS Indonesia' : ('Bank ' . $bankCode . ' (Virtual Account)'),
                'bank_kode' => $bankCode,
                'va_number' => $vaNumber,
                'nominal_instruksi' => (float) $totalSisa,
                'admin_fee' => $adminFee,
                'total_dengan_admin' => $totalDenganAdmin,
                'expired_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
            ],
            'ringkasan' => [
                'subtotal' => (float) $totalTagihan,
                'potongan' => (float) $totalPotongan,
                'denda' => (float) $totalDenda,
                'total_dibayar' => (float) $totalBayar,
                'sisa_tagihan' => (float) $totalSisa,
                'admin_fee' => $adminFee,
                'total_dengan_admin' => $totalDenganAdmin,
                'status' => $totalSisa <= 0 ? 'lunas' : ($totalBayar > 0 ? 'sebagian' : 'belum_bayar'),
                'jumlah_tagihan_terpilih' => count($tagihans),
            ],
            'items' => $allItems,
        ];

        try {
            AuditLogService::record(
                module: H2hKodeBayarService::auditModule(),
                action: 'create',
                tableName: $firstTagihan->getTable(),
                recordId: (int) $firstTagihan->id,
                oldValues: null,
                newValues: [
                    'invoice_number' => $invoiceNumber,
                    'va_number' => $vaNumber,
                    'bank_kode' => $bankCode,
                    'total_sisa' => $totalSisa,
                    'tagihan_ids' => $tagihans->pluck('id')->all(),
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log generateBatchInvoice: ' . $e->getMessage());
        }

        return $invoiceData;
    }

    /**
     * Terbitkan billing H2H BSN untuk tagihan mahasiswa dan catat audit log.
     */
    public function terbitkanH2h(Mahasiswa $mhs, int $tagihanId, bool $force = false): array
    {
        $tagihan = TagihanMahasiswa::where('mahasiswa_id', $mhs->id)->findOrFail($tagihanId);
        $oldValues = $tagihan->getOriginal();

        // Jika sebelumnya tagihan pernah diarahkan ke gateway lain (Xendit/Midtrans) dan belum lunas,
        // izinkan berpindah ke kanal H2H.
        if ($tagihan->payment_gateway_config_id && $tagihan->payment_gateway_name !== PaymentGatewayConfig::H2H) {
            $h2hConfig = PaymentGatewayConfig::where('gateway_name', PaymentGatewayConfig::H2H)->first();
            $tagihan->update([
                'payment_gateway_config_id' => $h2hConfig?->id,
                'payment_gateway_name' => PaymentGatewayConfig::H2H,
                'payment_gateway_environment' => $h2hConfig?->environment,
            ]);
        }

        $hasil = BsnH2hService::terbitkanBilling($tagihan, $force);
        $tagihanFresh = $tagihan->fresh();
        $newValues = array_intersect_key($tagihanFresh->getAttributes(), array_diff_assoc($tagihanFresh->getAttributes(), $oldValues));

        try {
            AuditLogService::record(
                module: H2hKodeBayarService::auditModule(),
                action: 'update',
                tableName: $tagihan->getTable(),
                recordId: (int) $tagihan->id,
                oldValues: $oldValues,
                newValues: $newValues ?: ['h2h_custid' => $hasil['custid'] ?? null],
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log terbitkan billing H2H: ' . $e->getMessage());
        }

        return [
            'hasil' => $hasil,
            'tagihan' => $tagihanFresh,
        ];
    }

    /**
     * Buat transaksi Payment Gateway aktif (Midtrans Snap / Xendit) untuk 1 tagihan mahasiswa.
     */
    public function checkoutGateway(Mahasiswa $mhs, int $tagihanId, ?string $userEmail = null): array
    {
        $tagihan = TagihanMahasiswa::where('mahasiswa_id', $mhs->id)->findOrFail($tagihanId);

        return $this->executeGatewayCheckout($mhs, collect([$tagihan]), $userEmail);
    }

    /**
     * Buat transaksi Payment Gateway gabungan (Midtrans Snap / Xendit) untuk >= 1 tagihan mahasiswa.
     */
    public function checkoutGatewayBatch(Mahasiswa $mhs, array $tagihanIds, ?string $userEmail = null, ?string $gatewayName = null): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $tagihanIds), fn ($id) => $id > 0)));
        if (empty($cleanIds)) {
            throw ValidationException::withMessages(['tagihan_ids' => 'Pilih minimal 1 tagihan untuk dibayar.']);
        }

        $tagihans = TagihanMahasiswa::where('mahasiswa_id', $mhs->id)
            ->whereIn('id', $cleanIds)
            ->orderBy('id')
            ->get();

        if ($tagihans->count() !== count($cleanIds)) {
            throw ValidationException::withMessages(['tagihan_ids' => 'Sebagian tagihan yang dipilih tidak ditemukan.']);
        }

        return $this->executeGatewayCheckout($mhs, $tagihans, $userEmail, $gatewayName);
    }

    /**
     * Eksekusi checkout Payment Gateway untuk 1 atau lebih tagihan mahasiswa.
     */
    protected function executeGatewayCheckout(Mahasiswa $mhs, \Illuminate\Support\Collection $tagihans, ?string $userEmail = null, ?string $gatewayName = null): array
    {
        $itemDetails = [];
        $sortedIds = [];
        $totalSisa = 0;

        foreach ($tagihans as $tagihan) {
            if ($tagihan->status === 'lunas' || $tagihan->status === 'pending_approval'
                || ($tagihan->requires_approval && $tagihan->status_approval !== 'approved')) {
                throw ValidationException::withMessages(['tagihan' => "Tagihan #{$tagihan->nomor_tagihan} belum dapat dibayar atau sudah lunas."]);
            }
            if (Pembayaran::query()
                ->where('tagihan_id', $tagihan->id)
                ->where('status', 'pending')
                ->whereNotNull('bukti_bayar_path')
                ->exists()) {
                throw ValidationException::withMessages(['tagihan' => "Tagihan #{$tagihan->nomor_tagihan} sedang menunggu verifikasi pembayaran manual."]);
            }
            $sisaTagihan = (int) round(max(0, ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan) - $tagihan->total_bayar));
            if ($sisaTagihan <= 0) {
                throw ValidationException::withMessages(['tagihan' => "Sisa tagihan #{$tagihan->nomor_tagihan} adalah Rp 0."]);
            }
            $totalSisa += $sisaTagihan;
            $sortedIds[] = (int) $tagihan->id;
            $itemDetails[] = [
                'id' => 'TAG-' . $tagihan->id,
                'price' => $sisaTagihan,
                'quantity' => 1,
                'name' => Str::limit('Tagihan ' . ($tagihan->nomor_tagihan ?? 'Kampus'), 50, ''),
            ];
        }

        sort($sortedIds);
        $firstTagihan = $tagihans->first();
        $isBatch = count($sortedIds) > 1;

        $active = $this->resolveActiveGateway($gatewayName);

        if ($active->gateway_name === PaymentGatewayConfig::H2H) {
            if ($isBatch) {
                return $this->terbitkanH2hBatch($mhs, $tagihans, $active, $totalSisa, $sortedIds);
            }
            $h2hResult = $this->terbitkanH2h($mhs, $firstTagihan->id);
            return [
                'gateway_name' => PaymentGatewayConfig::H2H,
                'h2h' => $h2hResult,
            ];
        }

        if (! in_array($active->gateway_name, [PaymentGatewayConfig::MIDTRANS, PaymentGatewayConfig::XENDIT], true)) {
            throw ValidationException::withMessages(['gateway' => 'Gateway aktif belum didukung untuk checkout tagihan mahasiswa.']);
        }

        $rawEncryptedKey = $active->getRawOriginal('api_key_encrypted');
        if (empty($rawEncryptedKey)) {
            throw ValidationException::withMessages(['gateway' => 'Kredensial Payment Gateway aktif belum dikonfigurasi admin.']);
        }

        try {
            $apiKey = Crypt::decryptString($rawEncryptedKey);
        } catch (\Throwable $e) {
            try {
                $apiKey = $active->api_key_encrypted;
            } catch (\Throwable $inner) {
                Log::error('Gagal mendekripsi API key payment gateway', [
                    'gateway_id' => $active->id,
                    'gateway_name' => $active->gateway_name,
                    'error' => $inner->getMessage(),
                ]);
                throw ValidationException::withMessages([
                    'gateway' => 'Kredensial Payment Gateway tidak dapat didekripsi. Silakan simpan ulang Server Key di pengaturan Payment Gateway admin.',
                ]);
            }
        }

        if (empty($apiKey)) {
            throw ValidationException::withMessages(['gateway' => 'Kredensial Payment Gateway aktif belum dikonfigurasi admin.']);
        }

        $adminFee = ($active->charge_fee_to_payer && (float) $active->va_fee > 0)
            ? (int) round($active->computeVaFee())
            : 0;
        $grossAmount = $totalSisa + $adminFee;

        $existingCandidates = PaymentCheckout::where('tagihan_id', $firstTagihan->id)
            ->where('gateway_name', $active->gateway_name)
            ->where('status', 'pending')
            ->where('amount', $grossAmount)
            ->where('expires_at', '>', now())
            ->whereNotNull('redirect_url')
            ->latest('id')
            ->get();

        $existing = $existingCandidates->first(function (PaymentCheckout $c) use ($sortedIds, $isBatch) {
            $storedIds = is_array($c->tagihan_ids) ? array_map('intval', $c->tagihan_ids) : [];
            sort($storedIds);
            if ($isBatch) {
                return $storedIds === $sortedIds;
            }

            return empty($storedIds) || $storedIds === $sortedIds;
        });

        if ($existing) {
            return [
                'gateway_name' => $existing->gateway_name,
                'order_id' => $existing->order_id,
                'tagihan_ids' => $sortedIds,
                'base_amount' => (float) $totalSisa,
                'admin_fee' => (float) ($existing->admin_fee ?? $adminFee),
                'amount' => (float) $existing->amount,
                'token' => $existing->token,
                'redirect_url' => $existing->redirect_url,
                'expires_at' => $existing->expires_at,
            ];
        }

        $orderId = ($isBatch ? 'TAGB-' . $mhs->id : 'TAG-' . $firstTagihan->id) . '-' . time();
        $attempt = PaymentCheckout::create([
            'tagihan_id' => $firstTagihan->id,
            'tagihan_ids' => $sortedIds,
            'payment_gateway_config_id' => $active->id,
            'gateway_name' => $active->gateway_name,
            'environment' => $active->environment,
            'order_id' => $orderId,
            'amount' => $grossAmount,
            'admin_fee' => $adminFee,
            'status' => 'creating',
            'expires_at' => now()->addDay(),
        ]);

        $nomorLabel = $tagihans->pluck('nomor_tagihan')->implode(', ');

        try {
            AuditLogService::record(
                module: H2hKodeBayarService::auditModule(),
                action: 'create',
                tableName: $attempt->getTable(),
                recordId: (int) $attempt->id,
                oldValues: null,
                newValues: $attempt->toArray(),
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log create checkout attempt: ' . $e->getMessage());
        }

        $client = Http::withBasicAuth($apiKey, '')
            ->acceptJson()
            ->timeout(20);
        $returnUrl = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        if ($adminFee > 0) {
            $itemDetails[] = [
                'id' => 'ADMIN-FEE',
                'price' => $adminFee,
                'quantity' => 1,
                'name' => 'Biaya Admin Transaksi',
            ];
        }

        try {
            if ($active->gateway_name === PaymentGatewayConfig::MIDTRANS) {
                $endpoint = $active->environment === 'production'
                    ? 'https://app.midtrans.com/snap/v1/transactions'
                    : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
                $midtransPayload = [
                    'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $grossAmount],
                    'item_details' => $itemDetails,
                    'customer_details' => array_filter([
                        'first_name' => Str::limit($mhs->nama_lengkap ?? 'Mahasiswa', 50, ''),
                        'email' => $mhs->email ?: $userEmail,
                        'phone' => $mhs->telepon,
                    ]),
                    'expiry' => ['unit' => 'hours', 'duration' => 24],
                    'callbacks' => ['finish' => $returnUrl],
                ];
                $response = $client->withHeaders([
                    'X-Override-Notification' => rtrim((string) config('app.url'), '/') . '/api/v1/sikeu/callback/midtrans',
                ])->post($endpoint, $midtransPayload);
                $url = $response->json('redirect_url');
                $token = $response->json('token');
                $providerId = null;
            } else {
                $response = $client->post('https://api.xendit.co/v2/invoices', [
                    'external_id' => $orderId,
                    'amount' => $grossAmount,
                    'currency' => 'IDR',
                    'invoice_duration' => 86400,
                    'description' => Str::limit('Pembayaran ' . $nomorLabel, 250, ''),
                    'payer_email' => $mhs->email ?: $userEmail ?: 'mahasiswa@poltekindonusa.ac.id',
                    'success_redirect_url' => $returnUrl,
                    'failure_redirect_url' => $returnUrl,
                ]);
                $url = $response->json('invoice_url');
                $token = null;
                $providerId = $response->json('id');
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $attempt->update(['status' => 'failed']);
            Log::error('Koneksi ke gateway pembayaran terputus', ['tagihan_ids' => $sortedIds, 'error' => $e->getMessage()]);
            throw new HttpException(502, 'Koneksi ke penyedia payment gateway terputus. Silakan coba lagi.');
        }

        if (! $response->successful() || empty($url)) {
            $oldValues = $attempt->getOriginal();
            $attempt->update(['status' => 'failed']);
            $newValues = $attempt->getChanges();

            try {
                AuditLogService::record(
                    module: H2hKodeBayarService::auditModule(),
                    action: 'update',
                    tableName: $attempt->getTable(),
                    recordId: (int) $attempt->id,
                    oldValues: $oldValues,
                    newValues: $newValues,
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log checkout failed: ' . $e->getMessage());
            }

            Log::error('Checkout mahasiswa gagal', [
                'tagihan_ids' => $sortedIds,
                'gateway' => $active->gateway_name,
                'status' => $response->status(),
            ]);
            throw new HttpException(502, 'Layanan pembayaran belum dapat membuat transaksi. Silakan coba kembali.');
        }

        $oldValues = $attempt->getOriginal();
        $attempt->update([
            'status' => 'pending',
            'token' => $token,
            'redirect_url' => $url,
            'provider_id' => $providerId,
        ]);
        $newValues = $attempt->getChanges();

        try {
            AuditLogService::record(
                module: H2hKodeBayarService::auditModule(),
                action: 'update',
                tableName: $attempt->getTable(),
                recordId: (int) $attempt->id,
                oldValues: $oldValues,
                newValues: $newValues,
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log checkout: ' . $e->getMessage());
        }

        return [
            'gateway_name' => $active->gateway_name,
            'order_id' => $orderId,
            'tagihan_ids' => $sortedIds,
            'base_amount' => (float) $totalSisa,
            'admin_fee' => (float) $adminFee,
            'amount' => (float) $grossAmount,
            'token' => $token,
            'redirect_url' => $url,
            'expires_at' => $attempt->expires_at,
        ];
    }

    protected function resolveActiveGateway(?string $gatewayName): PaymentGatewayConfig
    {
        if ($gatewayName !== null && trim($gatewayName) !== '') {
            $normalized = match (strtoupper(trim($gatewayName))) {
                'BSN', 'BSN_H2H', 'H2H' => PaymentGatewayConfig::H2H,
                'XENDIT' => PaymentGatewayConfig::XENDIT,
                'MIDTRANS' => PaymentGatewayConfig::MIDTRANS,
                default => strtolower(trim($gatewayName)),
            };

            $selected = PaymentGatewayConfig::where('gateway_name', $normalized)
                ->where('is_active', true)
                ->first();

            if (! $selected) {
                throw ValidationException::withMessages([
                    'gateway' => 'Kanal pembayaran yang dipilih sedang tidak aktif atau belum dikonfigurasi.',
                ]);
            }

            return $selected;
        }

        $active = PaymentGatewayConfig::active();
        if (! $active) {
            throw ValidationException::withMessages(['gateway' => 'Belum ada Payment Gateway aktif yang dikonfigurasi admin.']);
        }

        return $active;
    }

    /**
     * Terbitkan billing H2H BTN Syariah untuk gabungan beberapa tagihan (1x biaya admin per transaksi).
     */
    protected function terbitkanH2hBatch(
        Mahasiswa $mhs,
        \Illuminate\Support\Collection $tagihans,
        PaymentGatewayConfig $active,
        int $totalSisa,
        array $sortedIds
    ): array {
        $firstTagihan = $tagihans->first();
        $fee = $active->charge_fee_to_payer
            ? (int) round($active->computeVaFee())
            : 0;
        $grossAmount = $totalSisa + $fee;

        $existingCandidates = PaymentCheckout::where('tagihan_id', $firstTagihan->id)
            ->where('gateway_name', PaymentGatewayConfig::H2H)
            ->where('status', 'pending')
            ->where('amount', $grossAmount)
            ->where('expires_at', '>', now())
            ->whereNotNull('provider_id')
            ->latest('id')
            ->get();

        $existing = $existingCandidates->first(function (PaymentCheckout $c) use ($sortedIds) {
            $storedIds = is_array($c->tagihan_ids) ? array_map('intval', $c->tagihan_ids) : [];
            sort($storedIds);

            return $storedIds === $sortedIds;
        });

        if ($existing) {
            $custid = (string) $existing->token;
            $idTagihan = (string) $existing->provider_id;

            return [
                'gateway_name' => PaymentGatewayConfig::H2H,
                'order_id' => $existing->order_id,
                'tagihan_ids' => $sortedIds,
                'base_amount' => (float) $totalSisa,
                'admin_fee' => (float) ($existing->admin_fee ?? $fee),
                'amount' => (float) $existing->amount,
                'expires_at' => $existing->expires_at,
                'h2h' => [
                    'hasil' => [
                        'id_billing' => $custid.$idTagihan,
                        'id_tagihan' => $idTagihan,
                        'custid' => $custid,
                        'nominal' => (float) $totalSisa,
                        'va_fee' => (int) round((float) ($existing->admin_fee ?? $fee)),
                        'total_bridge' => (float) $existing->amount,
                        'reused' => true,
                        'mode' => BsnH2hService::isNativeMode() ? 'native' : 'bridge',
                        'is_batch' => true,
                    ],
                ],
            ];
        }

        $identitas = BsnH2hService::custIdUntukTagihan($firstTagihan);
        $custid = $identitas['custid'];
        $orderId = 'H2HB-'.$mhs->id.'-'.time();

        $attempt = PaymentCheckout::create([
            'tagihan_id' => $firstTagihan->id,
            'tagihan_ids' => $sortedIds,
            'payment_gateway_config_id' => $active->id,
            'gateway_name' => PaymentGatewayConfig::H2H,
            'environment' => $active->environment,
            'order_id' => $orderId,
            'amount' => $grossAmount,
            'admin_fee' => $fee,
            'token' => $custid,
            'status' => 'pending',
            'expires_at' => now()->addDay(),
        ]);

        $idTagihan = H2hKodeBayarService::generateIdTagihan((int) $attempt->id);
        $idBilling = $custid.$idTagihan;
        $attempt->update(['provider_id' => $idTagihan]);

        $nomorLabel = $tagihans->pluck('nomor_tagihan')->implode(', ');
        try {
            AuditLogService::record(
                action: 'terbitkan_billing_h2h_batch',
                module: 'sikeu',
                tableName: $attempt->getTable(),
                recordId: $attempt->id,
                oldValues: null,
                newValues: $attempt->getAttributes(),
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log terbitkan billing H2H batch: '.$e->getMessage());
        }

        return [
            'gateway_name' => PaymentGatewayConfig::H2H,
            'order_id' => $orderId,
            'tagihan_ids' => $sortedIds,
            'base_amount' => (float) $totalSisa,
            'admin_fee' => (float) $fee,
            'amount' => (float) $grossAmount,
            'expires_at' => $attempt->expires_at,
            'h2h' => [
                'hasil' => [
                    'id_billing' => $idBilling,
                    'id_tagihan' => $idTagihan,
                    'custid' => $custid,
                    'nominal' => (float) $totalSisa,
                    'va_fee' => $fee,
                    'total_bridge' => (float) $grossAmount,
                    'reused' => false,
                    'mode' => BsnH2hService::isNativeMode() ? 'native' : 'bridge',
                    'is_batch' => true,
                ],
            ],
        ];
    }

    /**
     * Buat tagihan & invoice mandiri dari daftar SettingTarif yang dipilih mahasiswa.
     */
    public function createTagihanMandiri(Mahasiswa $mhs, array $settingTarifIds, string $bankCode = 'BSN'): array
    {
        $tarifs = \App\Models\Sikeu\SettingTarif::with(['masterBiaya', 'programKhusus'])
            ->whereIn('id', $settingTarifIds)
            ->where('is_active', true)
            ->get();

        if ($tarifs->isEmpty()) {
            throw ValidationException::withMessages([
                'setting_tarif_ids' => ['Komponen tarif yang dipilih tidak ditemukan.'],
            ]);
        }

        // Validasi kesesuaian jalur program_khusus_id mahasiswa.
        // Tarif global/umum (program_khusus_id IS NULL) tetap diperbolehkan (mis. Skripsi, Ukomnas, Perpanjangan),
        // sedangkan tarif milik program khusus lain wajib ditolak (422).
        $studentPkId = $mhs->program_khusus_id ? (int) $mhs->program_khusus_id : null;
        $mismatchedTarif = $tarifs->first(function ($t) use ($studentPkId) {
            $tarifPkId = $t->program_khusus_id ? (int) $t->program_khusus_id : null;

            return $tarifPkId !== null && $tarifPkId !== $studentPkId;
        });
        if ($mismatchedTarif) {
            $komponenNama = $mismatchedTarif->masterBiaya?->nama ?? "#{$mismatchedTarif->id}";
            $jalurTarif = $mismatchedTarif->programKhusus?->nama ?? $mismatchedTarif->jalur_kelas ?? 'jalur khusus lain';
            throw ValidationException::withMessages([
                'setting_tarif_ids' => ["Komponen tarif '{$komponenNama}' hanya diperuntukkan bagi jalur {$jalurTarif} dan tidak sesuai dengan jalur mahasiswa."],
            ]);
        }

        // Validasi pembatasan semester pembayaran yang diatur Bagian Keuangan
        if (! (bool) ($mhs->izinkan_bayar_mendatang ?? false)) {
            $maxSem = $mhs->batas_semester_bayar !== null
                ? (int) $mhs->batas_semester_bayar
                : max(1, (((int) date('Y') - (int) ($mhs->angkatan ?: date('Y'))) * 2) + 1);
            $restricted = $tarifs->first(fn ($t) => $t->semester !== null && (int) $t->semester > $maxSem);
            if ($restricted) {
                throw ValidationException::withMessages([
                    'setting_tarif_ids' => ["Komponen semester {$restricted->semester} belum dibuka oleh Bagian Keuangan (batas aktif: Semester {$maxSem})."],
                ]);
            }
        }

        $totalNominal = (float) $tarifs->sum('nominal');
        $nomorTagihan = 'INV-MHS-' . $mhs->nim . '-' . date('YmdHis') . '-' . Str::upper(Str::random(3));

        $tagihan = \Illuminate\Support\Facades\DB::transaction(function () use ($mhs, $tarifs, $totalNominal, $nomorTagihan) {
            $t = TagihanMahasiswa::create([
                'mahasiswa_id'     => $mhs->id,
                'nomor_tagihan'    => $nomorTagihan,
                'total_tagihan'    => $totalNominal,
                'total_potongan'   => 0,
                'total_denda'      => 0,
                'total_bayar'      => 0,
                'status'           => 'belum_bayar',
                'source_system'    => 'SIAKAD',
                'jatuh_tempo'      => now()->addDays(30)->format('Y-m-d'),
                'catatan_approval' => $tarifs->map(fn ($x) => $x->masterBiaya?->nama)->filter()->implode(', '),
            ]);

            foreach ($tarifs as $tr) {
                DetailTagihan::create([
                    'tagihan_id'      => $t->id,
                    'master_biaya_id' => $tr->master_biaya_id,
                    'keterangan'      => $tr->masterBiaya?->nama ?? 'Komponen Biaya',
                    'nominal'         => (float) $tr->nominal,
                    'potongan'        => 0,
                    'nominal_bersih'  => (float) $tr->nominal,
                ]);
            }

            return $t;
        });

        try {
            AuditLogService::record(
                module: H2hKodeBayarService::auditModule(),
                action: 'create',
                tableName: $tagihan->getTable(),
                recordId: (int) $tagihan->id,
                oldValues: null,
                newValues: [
                    'nomor_tagihan' => $tagihan->nomor_tagihan,
                    'mahasiswa_id'  => $tagihan->mahasiswa_id,
                    'total_tagihan' => $tagihan->total_tagihan,
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log buat tagihan mandiri: ' . $e->getMessage());
        }

        $invoice = $this->generateBatchInvoice($mhs->id, [$tagihan->id], strtoupper($bankCode));

        return $invoice + ['tagihan_id' => $tagihan->id];
    }

    /**
     * Batalkan tagihan/invoice mandiri yang belum dibayar oleh mahasiswa.
     */
    public function cancelTagihanMandiri(Mahasiswa $mhs, int $tagihanId): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($mhs, $tagihanId) {
            $tagihan = TagihanMahasiswa::where('mahasiswa_id', $mhs->id)
                ->lockForUpdate()
                ->findOrFail($tagihanId);

            $isCancellable = str_starts_with((string) $tagihan->nomor_tagihan, 'INV-MHS-')
                || str_starts_with((string) $tagihan->nomor_tagihan, 'VA-')
                || ! empty($tagihan->h2h_billing_id);

            if (! $isCancellable) {
                throw ValidationException::withMessages([
                    'tagihan' => 'Hanya invoice mandiri atau billing H2H yang belum dibayar yang dapat dibatalkan.',
                ]);
            }

            if ($tagihan->status !== 'belum_bayar' || (float) $tagihan->total_bayar > 0) {
                throw ValidationException::withMessages([
                    'tagihan' => 'Invoice yang sudah dibayar atau sedang diproses tidak dapat dibatalkan.',
                ]);
            }

            if (Pembayaran::where('tagihan_id', $tagihan->id)->whereIn('status', ['success', 'pending'])->exists()) {
                throw ValidationException::withMessages([
                    'tagihan' => 'Invoice sedang menunggu verifikasi atau sudah memiliki pembayaran.',
                ]);
            }

            $oldValues = $tagihan->getOriginal();

            PaymentCheckout::where('tagihan_id', $tagihan->id)
                ->where('status', '!=', 'paid')
                ->delete();

            // Jika tagihan ini termasuk dalam checkout batch lain yang masih pending, batalkan checkout tersebut
            PaymentCheckout::whereIn('status', ['pending', 'creating'])
                ->whereJsonContains('tagihan_ids', (int) $tagihan->id)
                ->update(['status' => 'cancelled']);

            VirtualAccount::where('tagihan_id', $tagihan->id)->delete();
            DetailTagihan::where('tagihan_id', $tagihan->id)->delete();
            $tagihan->delete();

            try {
                AuditLogService::record(
                    action: 'cancel_tagihan_mandiri',
                    module: 'sikeu',
                    tableName: 'sikeu_tagihan_mahasiswa',
                    recordId: $tagihanId,
                    oldValues: $oldValues,
                    newValues: null,
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log pembatalan tagihan mandiri: '.$e->getMessage());
            }
        });
    }
}
