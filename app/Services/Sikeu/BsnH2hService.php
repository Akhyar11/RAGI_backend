<?php

namespace App\Services\Sikeu;

use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Integrasi H2H BTN Syariah melalui bridge Go atau API native RAG.
 *
 * Mode bridge menerbitkan billing ke Go dan menyinkronkan pembayaran dari
 * mysql_h2h. Mode native menerbitkan referensi lokal di RAG; MAJA memanggil
 * H2hBankController dan sinkronisasi database bridge dinonaktifkan.
 */
class BsnH2hService
{
    public const GATEWAY_NAME = 'bsn_h2h';

    /** Fallback VA fee for legacy H2H setups without a database gateway config. */
    public const VA_FEE = 1500;

    public static function isNativeMode(): bool
    {
        if (config('services.sikeu.h2h.mode', 'bridge') === 'native') {
            return true;
        }

        // Jika tidak ada base_url bridge di menu maupun konfigurasi bridge_url di services.php,
        // gunakan mode native agar tidak gagal menembak localhost:3002.
        $cfg = self::config();
        $hasDbBridge = $cfg && ! empty($cfg->base_url);
        $hasEnvBridge = ! empty(config('services.sikeu.h2h.bridge_url'));

        return ! $hasDbBridge && ! $hasEnvBridge;
    }

    /**
     * Baris konfigurasi dari menu Payment Gateway Bank (gateway_name = bsn_h2h).
     */
    public static function config(): ?PaymentGatewayConfig
    {
        try {
            return PaymentGatewayConfig::where('gateway_name', self::GATEWAY_NAME)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function configuredVaFee(): int
    {
        $config = self::config();
        if (! $config) {
            return self::VA_FEE;
        }

        return $config->charge_fee_to_payer
            ? (int) round($config->computeVaFee())
            : 0;
    }

    /**
     * Dari mana konfigurasi dibaca: 'menu' (DB) atau 'env' (fallback .env).
     */
    public static function configSource(): string
    {
        return self::config() ? 'menu' : 'env';
    }

    /**
     * H2H dianggap aktif jika: belum ada baris menu (mode env lama),
     * atau baris menu ada dan is_active = true.
     */
    public static function isEnabled(): bool
    {
        $cfg = self::config();

        return $cfg ? (bool) $cfg->is_active : true;
    }

    public static function bridgeUrl(): string
    {
        $cfg = self::config();
        if ($cfg && ! empty($cfg->base_url)) {
            return rtrim($cfg->base_url, '/');
        }

        return rtrim(env('H2H_BRIDGE_URL', 'http://localhost:3002'), '/');
    }

    public static function bridgeToken(): string
    {
        $cfg = self::config();
        if ($cfg && ! empty($cfg->api_key_encrypted)) {
            return (string) $cfg->api_key_encrypted;
        }

        return (string) env('H2H_BRIDGE_TOKEN', '');
    }

    /**
     * Terapkan kredensial DB bridge dari menu ke koneksi runtime 'mysql_h2h'.
     * Dipanggil sebelum setiap akses DB bridge agar setting menu langsung berlaku
     * tanpa restart / tanpa .env.
     */
    public static function applyDbConfig(): void
    {
        $cfg = self::config();

        $conn = [
            'driver' => 'mysql',
            'host' => $cfg?->db_host ?: env('H2H_DB_HOST', '127.0.0.1'),
            'port' => $cfg?->db_port ?: env('H2H_DB_PORT', '3306'),
            'database' => $cfg?->db_name ?: env('H2H_DB_DATABASE', 'sikeudb'),
            'username' => $cfg?->db_username ?: env('H2H_DB_USERNAME', 'root'),
            'password' => ($cfg && $cfg->db_password_encrypted !== null && $cfg->db_password_encrypted !== '')
                ? $cfg->db_password_encrypted
                : env('H2H_DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
        ];

        config()->set('database.connections.mysql_h2h', $conn);
        DB::purge('mysql_h2h');
    }

    /**
     * CUSTID untuk bank (format MAJA):
     *   - Calon SPMB: 01{h2h_kode_bayar}
     *   - Mahasiswa aktif: 13{h2h_kode_bayar}
     * Jika tagihan sudah memiliki h2h_custid numerik valid, nilai itu dipertahankan.
     * Jika belum atau masih non-numerik (mis. NIM berhuruf 'B23064' / 'REG-...'),
     * resolver memakai/men-generate h2h_kode_bayar numerik permanen (YYYYXXXXX).
     */
    public static function custIdUntukTagihan(TagihanMahasiswa $tagihan): array
    {
        $tagihan->loadMissing(['calonMahasiswa', 'mahasiswa.programStudi', 'tipeTagihanMahasiswa']);

        $existingCustId = trim((string) $tagihan->h2h_custid);
        $hasNumericExisting = H2hKodeBayarService::isNumericCode($existingCustId);

        if ($tagihan->calon_mahasiswa_id && $tagihan->calonMahasiswa) {
            $calon = $tagihan->calonMahasiswa;
            $kodeBayar = H2hKodeBayarService::ensureForCalon(
                $calon,
                $hasNumericExisting ? $existingCustId : null
            );
            $custid = $hasNumericExisting
                ? H2hKodeBayarService::formatCustId($existingCustId, true)
                : H2hKodeBayarService::formatCustId($kodeBayar, true);
            $nama = $calon->nama_lengkap;
            $nim = $calon->no_pendaftaran;
        } elseif ($tagihan->mahasiswa_id && $tagihan->mahasiswa) {
            $mhs = $tagihan->mahasiswa;
            $kodeBayar = H2hKodeBayarService::ensureForMahasiswa(
                $mhs,
                $hasNumericExisting ? $existingCustId : null
            );
            $custid = $hasNumericExisting
                ? H2hKodeBayarService::formatCustId($existingCustId, false)
                : H2hKodeBayarService::formatCustId($kodeBayar, false);
            $nama = $mhs->nama_lengkap
                ?? $tagihan->tipeTagihanMahasiswa?->nama_mahasiswa
                ?? ('Mahasiswa #'.$tagihan->mahasiswa_id);
            $nim = $mhs->nim ?? $tagihan->tipeTagihanMahasiswa?->nim ?? '';
        } else {
            $fallback = $hasNumericExisting
                ? H2hKodeBayarService::formatCustId($existingCustId, false)
                : ($existingCustId ?: ($tagihan->tipeTagihanMahasiswa?->nim ?? (string) $tagihan->mahasiswa_id));
            $custid = (string) $fallback;
            $nama = $tagihan->tipeTagihanMahasiswa?->nama_mahasiswa
                ?? ('Mahasiswa #'.$tagihan->mahasiswa_id);
            $nim = $tagihan->tipeTagihanMahasiswa?->nim ?? '';
        }

        $prodi = $tagihan->mahasiswa?->programStudi?->nama ?? '-';
        $fakultas = '-';

        return [
            'custid' => (string) $custid,
            'nim' => (string) $nim,
            'nama' => (string) $nama,
            'fakultas' => (string) $fakultas,
            'prodi' => (string) $prodi,
        ];
    }

    /**
     * Terbitkan billing ke bridge. Mengembalikan [id_billing, id_tagihan].
     *
     * Idempoten: tagihan yang sudah punya h2h_billing_id dan belum lunas
     * tidak diterbitkan ulang (mencegah billing ganda di bridge), kecuali
     * $force = true (mis. billing di bridge kedaluwarsa/terhapus).
     */
    public static function terbitkanBilling(TagihanMahasiswa $tagihan, bool $force = false): array
    {
        if ($tagihan->payment_gateway_config_id && $tagihan->payment_gateway_name !== PaymentGatewayConfig::H2H) {
            throw new \InvalidArgumentException('Tagihan ini menggunakan kanal pembayaran lain.');
        }
        if (! self::isEnabled()) {
            throw new \RuntimeException('Kanal H2H BTN Syariah belum diaktifkan di menu Payment Gateway Bank.');
        }
        if (self::isNativeMode() && ! self::config()) {
            throw new \RuntimeException('Konfigurasi gateway H2H BTN Syariah diperlukan pada mode native.');
        }

        $tagihan->loadMissing(['details.masterBiaya']);

        $identitas = self::custIdUntukTagihan($tagihan);

        $totalBersih = (float) ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);
        $sisa = max(0, $totalBersih - (float) $tagihan->total_bayar);
        if ($sisa <= 0) {
            throw new \InvalidArgumentException('Tagihan sudah lunas, tidak perlu billing H2H.');
        }

        if (self::isNativeMode()) {
            $idTagihan = $tagihan->h2h_id_tagihan
                ?: H2hKodeBayarService::generateIdTagihan((int) $tagihan->id);
            $existingBillingId = trim((string) $tagihan->h2h_billing_id);
            $idBilling = ($existingBillingId !== '' && H2hKodeBayarService::isNumericCode($existingBillingId))
                ? $existingBillingId
                : $identitas['custid'].$idTagihan;
            $fee = self::configuredVaFee();
            $oldValues = $tagihan->getOriginal();

            $tagihan->update([
                'h2h_billing_id' => $idBilling,
                'h2h_id_tagihan' => $idTagihan,
                'h2h_custid' => $identitas['custid'],
                'h2h_base_amount' => $sisa,
                'h2h_admin_fee' => $fee,
            ]);

            try {
                AuditLogService::record(
                    module: H2hKodeBayarService::auditModule(),
                    action: 'update',
                    tableName: $tagihan->getTable(),
                    recordId: (int) $tagihan->id,
                    oldValues: $oldValues,
                    newValues: $tagihan->getChanges(),
                    request: app()->runningInConsole() ? null : request(),
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit billing H2H native: '.$e->getMessage());
            }

            return [
                'id_billing' => $idBilling,
                'id_tagihan' => $idTagihan,
                'custid' => $identitas['custid'],
                'nominal' => $sisa,
                'va_fee' => $fee,
                'total_bridge' => $sisa + $fee,
                'reused' => ! empty($oldValues['h2h_billing_id']),
                'mode' => 'native',
            ];
        }

        if (! $force && ! empty($tagihan->h2h_billing_id)) {
            $baseAmount = $tagihan->h2h_base_amount !== null
                ? (float) $tagihan->h2h_base_amount
                : $sisa;
            $fee = $tagihan->h2h_admin_fee !== null
                ? (int) round((float) $tagihan->h2h_admin_fee)
                : self::VA_FEE;

            return [
                'id_billing' => $tagihan->h2h_billing_id,
                'id_tagihan' => $tagihan->h2h_id_tagihan,
                'custid' => $tagihan->h2h_custid ?: $identitas['custid'],
                'nominal' => $baseAmount,
                'va_fee' => $fee,
                'total_bridge' => $baseAmount + $fee,
                'reused' => true,
            ];
        }

        $details = [];
        foreach ($tagihan->details as $d) {
            $nominalBersih = (float) ($d->nominal_bersih ?? $d->nominal ?? 0);
            if ($nominalBersih <= 0) {
                continue;
            }
            $details[] = [
                'jenis_biaya' => substr((string) ($d->keterangan ?? 'UKT'), 0, 20),
                'id_tagihan' => (string) $d->id,
                'nama_biaya' => substr((string) ($d->masterBiaya->nama ?? $d->keterangan ?? 'Biaya Kuliah'), 0, 255),
                'tagihan' => (float) ($d->nominal ?? 0),
                'potongan' => (float) ($d->potongan ?? 0),
                'jumlah' => $nominalBersih,
                'kekurangan' => $nominalBersih,
                'keterangan' => substr((string) ($tagihan->nomor_tagihan ?? ''), 0, 30),
            ];
        }
        if (empty($details)) {
            $details[] = [
                'jenis_biaya' => 'UKT',
                'id_tagihan' => (string) $tagihan->id,
                'nama_biaya' => substr('Tagihan '.($tagihan->nomor_tagihan ?? ''), 0, 255),
                'tagihan' => $sisa,
                'potongan' => 0,
                'jumlah' => $sisa,
                'kekurangan' => $sisa,
                'keterangan' => substr((string) ($tagihan->nomor_tagihan ?? ''), 0, 30),
            ];
        }

        // Biaya layanan VA dibayar pembayar di kanal bank (di luar tagihan RAG).
        $fee = self::configuredVaFee();
        if ($fee > 0) {
            $details[] = [
                'jenis_biaya' => 'BIAYA LAYANAN',
                'id_tagihan' => 'FEE-'.(string) $tagihan->id,
                'nama_biaya' => 'Biaya layanan VA BTN Syariah',
                'tagihan' => $fee,
                'potongan' => 0,
                'jumlah' => $fee,
                'kekurangan' => $fee,
                'keterangan' => substr((string) ($tagihan->nomor_tagihan ?? ''), 0, 30),
            ];
        }
        $totalBridge = $sisa + $fee;

        $payload = [
            'nomor_pembayaran' => $identitas['custid'],
            'no_pend' => $identitas['custid'],
            'nim' => $identitas['nim'],
            'nama' => $identitas['nama'],
            'fakultas' => $identitas['fakultas'],
            'prodi' => $identitas['prodi'],
            'total_nominal' => $totalBridge,
            'api_bank' => 'BTN Syariah',
            'billing_detail' => $details,
        ];

        try {
            $res = Http::timeout(20)
                ->withHeaders(['sopingi-sikeu' => self::bridgeToken()])
                ->post(self::bridgeUrl().'/sikeu/billing', $payload);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'gateway' => 'Server Bridge H2H BTN Syariah tidak dapat dihubungi ('.self::bridgeUrl().'). Pastikan service bridge berjalan atau aktifkan mode native.',
            ]);
        }

        if (! $res->successful()) {
            throw new \RuntimeException('Bridge H2H menolak billing (HTTP '.$res->status().'): '.$res->body());
        }

        $body = $res->json();
        if (($body['rc'] ?? '') !== 'OK') {
            throw new \RuntimeException('Bridge H2H: '.($body['pesan'] ?? 'gagal membuat billing'));
        }

        $data = $body['data'] ?? [];
        if ($tagihan->payment_gateway_config_id && empty($data['id'])) {
            throw new \RuntimeException('Bridge H2H tidak mengembalikan identitas billing yang valid.');
        }
        $oldValues = array_intersect_key($tagihan->getOriginal(), array_flip([
            'h2h_billing_id',
            'h2h_id_tagihan',
            'h2h_custid',
            'h2h_base_amount',
            'h2h_admin_fee',
        ]));
        $tagihan->update([
            'h2h_billing_id' => $data['id'] ?? null,
            'h2h_id_tagihan' => $data['id_tagihan'] ?? null,
            'h2h_custid' => $identitas['custid'],
            'h2h_base_amount' => $sisa,
            'h2h_admin_fee' => $fee,
        ]);

        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'update',
                tableName: 'sikeu_tagihan_mahasiswa',
                recordId: (int) $tagihan->id,
                oldValues: $oldValues,
                newValues: $tagihan->getChanges(),
                request: request(),
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit billing H2H: '.$e->getMessage());
        }

        return [
            'id_billing' => $data['id'] ?? null,
            'id_tagihan' => $data['id_tagihan'] ?? null,
            'custid' => $identitas['custid'],
            'nominal' => $sisa,
            'va_fee' => $fee,
            'total_bridge' => $totalBridge,
            'reused' => false,
        ];
    }

    /**
     * Kode transaksi pengganti yang deterministik untuk baris bridge tanpa
     * id_transaksi: stabil lintas hari (pakai tanggal_transaksi bank),
     * sehingga polling ulang tidak mencatat pembayaran ganda.
     */
    public static function fallbackKode(object $row): string
    {
        $tgl = date('Ymd', strtotime((string) ($row->tanggal_transaksi ?? 'now')));

        return 'TRX-H2H-'.$tgl.'-'.$row->id;
    }

    protected static function sudahDiproses(object $row): bool
    {
        $kode = ! empty($row->id_transaksi) ? (string) $row->id_transaksi : self::fallbackKode($row);

        return Pembayaran::where('kode_transaksi', $kode)->exists();
    }

    /**
     * Polling va_billings terbayar yang belum masuk RAG.
     * Mengembalikan ringkasan [diproses, dilewati, gagal].
     */
    public static function sinkronTerbayar(int $limit = 100): array
    {
        $hasil = ['diproses' => 0, 'dilewati' => 0, 'gagal' => 0, 'detail' => []];

        if (self::isNativeMode()) {
            return $hasil + ['mode' => 'native'];
        }

        self::applyDbConfig();

        try {
            $rows = DB::connection('mysql_h2h')->table('va_billings')
                ->whereNotNull('tanggal_transaksi')
                ->whereNull('deleted_at')
                ->orderBy('tanggal_transaksi', 'asc')
                ->limit($limit)
                ->get();
        } catch (\Throwable $e) {
            Log::error('H2H sync: koneksi mysql_h2h gagal: '.$e->getMessage());
            $hasil['error'] = 'Koneksi database bridge H2H gagal: '.$e->getMessage();

            return $hasil;
        }

        foreach ($rows as $row) {
            // Idempotensi: pembayaran untuk billing ini sudah masuk RAG.
            if (self::sudahDiproses($row)) {
                $hasil['dilewati']++;

                continue;
            }

            $tagihan = TagihanMahasiswa::where('h2h_billing_id', $row->id)->first();
            if (! $tagihan) {
                $hasil['dilewati']++;
                $hasil['detail'][] = "Billing {$row->id} tidak terpetakan ke tagihan RAG.";

                continue;
            }

            // Tagihan sudah lunas via kanal lain (kasir/manual): pembayaran bank
            // yang telat datang tidak boleh dihitung gagal setiap polling.
            $sisaTagihan = max(0, (float) ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan) - (float) $tagihan->total_bayar);
            if ($sisaTagihan <= 0) {
                $hasil['dilewati']++;
                $hasil['detail'][] = "Billing {$row->id}: tagihan {$tagihan->nomor_tagihan} sudah lunas di RAG, perlu rekonsiliasi manual.";

                continue;
            }

            try {
                self::terapkanPembayaran($tagihan, $row);
                $hasil['diproses']++;
            } catch (\Throwable $e) {
                $hasil['gagal']++;
                $hasil['detail'][] = "Billing {$row->id}: ".$e->getMessage();
                Log::error('H2H sync gagal '.$row->id.': '.$e->getMessage());
            }
        }

        return $hasil;
    }

    protected static function terapkanPembayaran(TagihanMahasiswa $tagihan, object $row): void
    {
        DB::transaction(function () use ($tagihan, $row) {
            if ($tagihan->calon_mahasiswa_id) {
                PendaftaranCalonMhs::whereKey($tagihan->calon_mahasiswa_id)->lockForUpdate()->first();
            }
            $tagihan = TagihanMahasiswa::whereKey($tagihan->id)->lockForUpdate()->firstOrFail();
            $transactionCode = ! empty($row->id_transaksi) ? (string) $row->id_transaksi : self::fallbackKode($row);
            if (Pembayaran::where('kode_transaksi', $transactionCode)->exists()) {
                return;
            }
            if ($tagihan->payment_gateway_config_id && ($tagihan->payment_gateway_name !== PaymentGatewayConfig::H2H
                || (string) $tagihan->h2h_billing_id !== (string) $row->id)) {
                throw new \InvalidArgumentException('Billing H2H tidak sesuai dengan kanal tagihan.');
            }
            $nominal = (float) $row->total_nominal;

            $totalBersih = (float) ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);
            $sisa = max(0, $totalBersih - (float) $tagihan->total_bayar);
            $alokasi = min($nominal, $sisa);
            if ($alokasi <= 0) {
                throw new \RuntimeException("Tagihan {$tagihan->nomor_tagihan} sudah lunas di RAG.");
            }

            $resolvedUnitKas = JurnalSikeuService::resolveUnitKasUntukChannel(
                Pembayaran::CHANNEL_VA_BSN,
                Pembayaran::BANK_CODE_BSN
            );
            $unitKas = $resolvedUnitKas
                ? UnitKas::whereKey($resolvedUnitKas->id)->lockForUpdate()->first()
                : UnitKas::where('status', true)
                    ->where(function ($q) {
                        $q->where('bank_name', Pembayaran::BANK_CODE_BSN)
                            ->orWhere('kanal', UnitKas::KANAL_BANK_H2H);
                    })
                    ->lockForUpdate()
                    ->first();

            if (! $unitKas) {
                throw new \RuntimeException('Unit kas penerima pembayaran H2H belum dikonfigurasi.');
            }

            $pembayaran = Pembayaran::create([
                'tagihan_id' => $tagihan->id,
                'unit_kas_id' => $unitKas->id,
                'kode_transaksi' => ! empty($row->id_transaksi) ? (string) $row->id_transaksi : self::fallbackKode($row),
                'jumlah_bayar' => $alokasi,
                'waktu_bayar' => $row->tanggal_transaksi,
                'channel_bayar' => Pembayaran::CHANNEL_VA_BSN,
                'bank_pengirim' => Pembayaran::BANK_CODE_BSN,
                'status' => Pembayaran::STATUS_SUCCESS,
                'diverifikasi_oleh' => 1,
                'catatan' => 'Pelunasan H2H BTN Syariah (billing '.$row->id.', jurnal bank '.($row->nomor_jurnal_pembukuan ?? '-').')',
            ]);

            $oldUnitKasValues = $unitKas->getOriginal();
            $unitKas->saldo_saat_ini = (float) $unitKas->saldo_saat_ini + $alokasi;
            $unitKas->save();
            $newUnitKasChanges = $unitKas->getChanges();

            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'update',
                    tableName: $unitKas->getTable(),
                    recordId: (int) $unitKas->id,
                    oldValues: $oldUnitKasValues,
                    newValues: $newUnitKasChanges,
                    request: request(),
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit mutasi saldo UnitKas H2H: '.$e->getMessage());
            }

            $newTotalBayar = (float) $tagihan->total_bayar + $alokasi;
            $newStatus = $newTotalBayar >= $totalBersih ? 'lunas' : ($newTotalBayar > 0 ? 'sebagian' : 'belum_bayar');
            $oldTagihanValues = array_intersect_key($tagihan->getOriginal(), array_flip(['total_bayar', 'status']));
            $tagihan->update(['total_bayar' => $newTotalBayar, 'status' => $newStatus]);
            DetailTagihan::alokasikan($tagihan, $alokasi);

            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'update',
                    tableName: 'sikeu_tagihan_mahasiswa',
                    recordId: (int) $tagihan->id,
                    oldValues: $oldTagihanValues,
                    newValues: $tagihan->getChanges(),
                    request: request(),
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit status tagihan H2H: '.$e->getMessage());
            }

            $journal = AutoJournalService::recordStudentPaymentJournal($tagihan, $alokasi, $unitKas);
            if ($tagihan->payment_gateway_config_id && ! $journal) {
                throw new \RuntimeException('Pemetaan COA kanal H2H belum lengkap; pembayaran belum dapat dibukukan.');
            }

            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'create',
                    tableName: 'sikeu_pembayaran',
                    recordId: (int) $pembayaran->id,
                    oldValues: null,
                    newValues: $pembayaran->getAttributes(),
                    request: request(),
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit sinkronisasi H2H: '.$e->getMessage());
            }
        });
    }
}
