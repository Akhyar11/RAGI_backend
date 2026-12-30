<?php

namespace Tests\Feature;

use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use App\Models\Sikeu\VirtualAccount;
use App\Services\Sikeu\BsnH2hService;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class H2hBankNativeTest extends TestCase
{
    use DatabaseTransactions;

    protected string $secretKey = 'test-btns-secret-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);
        config([
            'services.sikeu.btns_secret_key' => 'test-btns-secret-key',
        ]);

        PaymentGatewayConfig::create([
            'gateway_name' => PaymentGatewayConfig::H2H,
            'environment' => 'sandbox',
            'is_active' => true,
            'va_fee' => 2500,
            'vat_percent' => 10,
            'charge_fee_to_payer' => true,
            'webhook_token_encrypted' => $this->secretKey,
        ]);

        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_PIUTANG],
            ['nama_akun' => 'Piutang Mahasiswa', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_KAS_BANK],
            ['nama_akun' => 'Kas Bank', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
    }

    public function test_ping_endpoint_returns_ok(): void
    {
        $response = $this->getJson('/api/v1/h2h/btns/tes');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'rc' => 'OK',
            ]);
    }

    public function test_native_mode_issues_billing_in_rag_without_calling_legacy_bridge(): void
    {
        config(['services.sikeu.h2h.mode' => 'native']);
        Http::fake();

        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-NATIVE-'.uniqid(),
            'h2h_custid' => '13202110065',
            'total_tagihan' => 100000,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);

        $billing = BsnH2hService::terbitkanBilling($tagihan);

        $this->assertSame('native', $billing['mode']);
        $this->assertSame('13202110065', $billing['custid']);
        $this->assertSame(100000.0, (float) $tagihan->fresh()->h2h_base_amount);
        $this->assertSame(2750.0, (float) $tagihan->fresh()->h2h_admin_fee);
        Http::assertNothingSent();
    }

    public function test_inquiry_with_invalid_checksum_fails(): void
    {
        $payload = [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'TERM_01',
            'nomorPembayaran' => '13202110065',
            'totalNominal' => '0',
            'tanggalTransaksi' => '20261110100000',
            'idTransaksi' => 'TRX-TEST-001',
            'checksum' => str_repeat('0', 40),
        ];

        $response = $this->postJson('/api/v1/h2h/btns', $payload);

        $response->assertStatus(400)
            ->assertJson([
                'status' => 'error',
                'message' => 'Checksum invalid',
                'rc' => '30',
                'msg' => 'Checksum invalid',
            ]);
        $this->assertDatabaseHas('sikeu_h2h_request_logs', [
            'id_transaksi' => 'TRX-TEST-001',
            'http_status' => 400,
            'rc' => '30',
            'outcome' => \App\Models\Sikeu\H2hRequestLog::OUTCOME_AUTH_ERROR,
        ]);
    }

    public function test_inquiry_with_unknown_bank_fails(): void
    {
        $payload = [
            'action' => 'inquiry',
            'kodeBank' => 'MANDIRI',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'TERM_01',
            'nomorPembayaran' => '13202110065',
            'totalNominal' => '0',
            'tanggalTransaksi' => '20261111100000',
            'idTransaksi' => 'TRX-UNKNOWN-BANK',
            'checksum' => str_repeat('0', 40),
        ];

        $response = $this->postJson('/api/v1/h2h/btns', $payload);

        $response->assertStatus(400)
            ->assertJson([
                'status' => 'error',
                'rc' => '31',
            ]);
        $this->assertDatabaseHas('sikeu_h2h_request_logs', [
            'id_transaksi' => 'TRX-UNKNOWN-BANK',
            'http_status' => 400,
            'rc' => '31',
            'outcome' => \App\Models\Sikeu\H2hRequestLog::OUTCOME_BANK_ERROR,
        ]);
    }

    public function test_any_non_empty_channel_is_accepted_like_legacy_go_bridge(): void
    {
        $nomorPembayaran = '13202110065';
        TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-ANY-CHANNEL-'.uniqid(),
            'h2h_custid' => $nomorPembayaran,
            'total_tagihan' => 100000,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);
        $tanggal = '20261111100000';
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '9999',
            'kodeTerminal' => 'TERM_01',
            'nomorPembayaran' => $nomorPembayaran,
            'totalNominal' => '0',
            'tanggalTransaksi' => $tanggal,
            'idTransaksi' => 'INQ-ANY-CHANNEL',
            'checksum' => sha1($nomorPembayaran.$this->secretKey.$tanggal),
        ])->assertStatus(200)->assertJson(['rc' => '00']);
    }

    public function test_reversal_returns_rc63_when_payment_has_not_been_received(): void
    {
        $nomorPembayaran = '13202110068';
        $tanggal = '20261111120000';
        $journal = 'JRN-NOT-RECEIVED';
        $grossAmount = '102750';

        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'reversal',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'TERM_01',
            'nomorPembayaran' => $nomorPembayaran,
            'tanggalTransaksi' => $tanggal,
            'TanggalTransaksiAsal' => '20261111115900',
            'idTransaksi' => 'REV-NOT-RECEIVED',
            'idTagihan' => 'TAG-NOT-RECEIVED',
            'totalNominal' => $grossAmount,
            'nomorJurnalPembukuan' => $journal,
            'checksum' => sha1($nomorPembayaran.$this->secretKey.$tanggal.$grossAmount.$journal),
        ])->assertStatus(404)->assertJson(['rc' => '63']);
    }

    public function test_inquiry_rejects_tagihan_assigned_to_another_gateway(): void
    {
        $nomorPembayaran = '13202110065';
        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-OTHER-GATEWAY',
            'h2h_custid' => $nomorPembayaran,
            'total_tagihan' => 100000,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
            'payment_gateway_name' => PaymentGatewayConfig::MIDTRANS,
        ]);
        $tanggal = '20261111100000';

        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'TERM_01',
            'nomorPembayaran' => $nomorPembayaran,
            'totalNominal' => '0',
            'tanggalTransaksi' => $tanggal,
            'idTransaksi' => 'INQ-OTHER-GATEWAY',
            'checksum' => sha1($nomorPembayaran.$this->secretKey.$tanggal),
        ])->assertStatus(404)->assertJson(['rc' => '01']);

        $this->assertNull($tagihan->fresh()->h2h_id_tagihan);
    }

    public function test_inquiry_returns_maja_paid_code_for_already_paid_tagihan(): void
    {
        $nomorPembayaran = '13202110066';
        TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-PAID-'.uniqid(),
            'h2h_custid' => $nomorPembayaran,
            'total_tagihan' => 100000,
            'total_bayar' => 100000,
            'status' => 'lunas',
        ]);
        $tanggal = '20261111103000';

        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'TERM_01',
            'nomorPembayaran' => $nomorPembayaran,
            'totalNominal' => '0',
            'tanggalTransaksi' => $tanggal,
            'idTransaksi' => 'INQ-PAID-TAGIHAN',
            'checksum' => sha1($nomorPembayaran.$this->secretKey.$tanggal),
        ])->assertStatus(400)->assertJson(['rc' => '88']);
    }

    public function test_inquiry_uses_maja_codes_for_missing_identity_and_invoice(): void
    {
        $noInvoice = '13202110067';
        TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-NO-ACTIVE-'.uniqid(),
            'h2h_custid' => $noInvoice,
            'total_tagihan' => 100000,
            'total_bayar' => 0,
            'status' => 'dispensasi',
        ]);
        $missingIdentity = '13999999999';

        foreach ([
            [$noInvoice, '01'],
            [$missingIdentity, '14'],
        ] as [$nomorPembayaran, $responseCode]) {
            $tanggal = '20261111110000';
            $this->postJson('/api/v1/h2h/btns', [
                'action' => 'inquiry',
                'kodeBank' => 'BTNS',
                'kodeBiller' => '31310',
                'kodeChannel' => '6017',
                'kodeTerminal' => 'TERM_01',
                'nomorPembayaran' => $nomorPembayaran,
                'totalNominal' => '0',
                'tanggalTransaksi' => $tanggal,
                'idTransaksi' => 'INQ-'.$responseCode,
                'checksum' => sha1($nomorPembayaran.$this->secretKey.$tanggal),
            ])->assertStatus(404)->assertJson(['rc' => $responseCode]);
        }
    }

    public function test_inquiry_and_payment_successful_workflow(): void
    {
        // 1. Siapkan Unit Kas BSN
        $unitKas = UnitKas::firstOrCreate(
            ['bank_name' => 'BSN'],
            [
                'nama_kas' => 'Bank BSN Host-to-Host Kampus',
                'tipe_kas' => 'operasional',
                'kanal' => 'bank_h2h',
                'saldo_awal' => 0,
                'saldo_saat_ini' => 0,
                'status' => 1,
            ]
        );
        $unitKas->update(['akun_keuangan_id' => AkunKeuangan::where('kode_akun', JurnalSikeuService::AKUN_KAS_BANK)->value('id')]);
        $initialKasSaldo = (float) $unitKas->saldo_saat_ini;

        // 2. Siapkan Tagihan Mahasiswa untuk tes
        $nomorPembayaran = '13'.rand(202100000, 202199999);
        $nominalTagihan = 1500000;

        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-TEST-'.uniqid(),
            'total_tagihan' => $nominalTagihan,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'h2h_custid' => $nomorPembayaran,
            'source_system' => 'SIAKAD',
        ]);

        $masterBiaya = MasterBiaya::firstOrCreate(
            ['kode' => 'SPP'],
            [
                'nama' => 'Sumbangan Pembinaan Pendidikan',
                'tipe' => 'spp',
                'nominal_standar' => $nominalTagihan,
                'is_active' => true,
            ]
        );

        DetailTagihan::create([
            'tagihan_id' => $tagihan->id,
            'master_biaya_id' => $masterBiaya->id,
            'nominal' => $nominalTagihan,
            'terbayar' => 0,
            'keterangan' => 'SPP Semester 3',
        ]);

        // 3. Test INQUIRY
        $tglTransaksi = '20261110101500';
        $idTransaksiInquiry = 'INQ-'.uniqid();
        $inquiryChecksum = sha1($nomorPembayaran.$this->secretKey.$tglTransaksi);

        $inquiryPayload = [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_SOLO_01',
            'nomorPembayaran' => $nomorPembayaran,
            'totalNominal' => '0',
            'tanggalTransaksi' => $tglTransaksi,
            'idTransaksi' => $idTransaksiInquiry,
            'checksum' => $inquiryChecksum,
        ];

        $inquiryRes = $this->postJson('/api/v1/h2h/btns', $inquiryPayload);

        $inquiryRes->assertStatus(200)
            ->assertJson([
                'rc' => '00',
                'msg' => 'Inquiry Success',
                'nomorPembayaran' => $nomorPembayaran,
                'totalNominal' => (string) ($nominalTagihan + 2750),
                'apiBank' => 'BTNS',
                'tanggalTransaksi' => $tglTransaksi,
            ])
            ->assertJsonStructure([
                'rc', 'msg', 'id', 'nomorPembayaran', 'idPelanggan', 'idTagihan', 'nama',
                'apiBank', 'createdAt', 'tanggalTransaksi',
                'informasi' => [['label_key', 'label_value']],
                'rincian' => [['kode_rincian', 'nominal']],
                'totalNominal',
            ])
            ->assertJsonPath('data.rc', '00')
            ->assertJsonPath('status', 'success');

        $inquiryData = $inquiryRes->json();
        $idTagihan = $inquiryData['idTagihan'];
        $this->assertNotEmpty($idTagihan);
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', [
            'id' => $tagihan->id,
            'h2h_base_amount' => $nominalTagihan,
            'h2h_admin_fee' => 2750,
        ]);
        PaymentGatewayConfig::where('gateway_name', PaymentGatewayConfig::H2H)->update(['va_fee' => 9000]);

        // Verifikasi row tersimpan di sikeu_h2h_inquiries
        $this->assertDatabaseHas('sikeu_h2h_inquiries', [
            'id_transaksi' => $idTransaksiInquiry,
            'nomor_pembayaran' => $nomorPembayaran,
        ]);

        // 4. Test PAYMENT
        $tglPayment = '20261110101700';
        $idTransaksiPayment = 'PAY-'.uniqid();
        $nomorJurnal = 'JRN-BTNS-'.uniqid();
        $grossAmount = $nominalTagihan + 2750;
        $paymentChecksum = sha1($nomorPembayaran.$this->secretKey.$tglPayment.(string) $grossAmount.$nomorJurnal);

        $paymentPayload = [
            'action' => 'payment',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_SOLO_01',
            'nomorPembayaran' => $nomorPembayaran,
            'tanggalTransaksi' => $tglPayment,
            'idTransaksi' => $idTransaksiPayment,
            'idTagihan' => $idTagihan,
            'totalNominal' => (string) $grossAmount,
            'nomorJurnalPembukuan' => $nomorJurnal,
            'checksum' => $paymentChecksum,
        ];

        $wrongAmountPayload = $paymentPayload;
        $wrongAmountPayload['totalNominal'] = (string) $nominalTagihan;
        $wrongAmountPayload['checksum'] = sha1(
            $nomorPembayaran.$this->secretKey.$tglPayment.$wrongAmountPayload['totalNominal'].$nomorJurnal
        );
        $this->postJson('/api/v1/h2h/btns', $wrongAmountPayload)
            ->assertStatus(400)
            ->assertJson(['rc' => '13']);
        $this->assertDatabaseMissing('sikeu_pembayaran', ['kode_transaksi' => $nomorJurnal]);

        $paymentRes = $this->postJson('/api/v1/h2h/btns', $paymentPayload);

        $paymentRes->assertStatus(200)
            ->assertJson([
                'rc' => '00',
                'msg' => 'Payment Success',
                'totalNominal' => (string) $grossAmount,
                'apiBank' => 'BTNS',
                'tanggalTransaksi' => $tglPayment,
            ])
            ->assertJsonStructure(['id', 'apiBank', 'createdAt', 'tanggalTransaksi'])
            ->assertJsonPath('data.rc', '00')
            ->assertJsonPath('status', 'success');

        // Verifikasi tagihan LUNAS
        $tagihanFresh = $tagihan->fresh();
        $this->assertEquals('lunas', $tagihanFresh->status);
        $this->assertEquals($nominalTagihan, (float) $tagihanFresh->total_bayar);

        // Verifikasi tercatat di sikeu_pembayaran
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'tagihan_id' => $tagihan->id,
            'kode_transaksi' => $nomorJurnal,
            'channel_bayar' => 'VA_BSN',
            'jumlah_bayar' => $nominalTagihan,
            'fee_amount' => 2750,
            'status' => 'success',
        ]);
        $paymentId = (int) Pembayaran::where('kode_transaksi', $nomorJurnal)->value('id');
        $this->assertDatabaseHas('sikeu_jurnal_umum', [
            'jenis_sumber' => 'pembayaran_mahasiswa',
            'referensi_id' => $paymentId,
        ]);

        // Verifikasi saldo kas bertambah
        $unitKasFresh = $unitKas->fresh();
        $this->assertEquals($initialKasSaldo + $nominalTagihan, (float) $unitKasFresh->saldo_saat_ini);

        // 5. Test IDEMPOTENSI (Bayar ulang dengan jurnal sama tidak duplicate)
        $paymentRes2 = $this->postJson('/api/v1/h2h/btns', $paymentPayload);
        $paymentRes2->assertStatus(200)->assertJson(['rc' => '00']);
        $this->assertEquals(1, Pembayaran::where('kode_transaksi', $nomorJurnal)->count());

        // 6. Test REVERSAL
        $tglReversal = '20261110102000';
        $idTransaksiRev = 'REV-'.uniqid();
        $reversalChecksum = sha1($nomorPembayaran.$this->secretKey.$tglReversal.(string) $grossAmount.$nomorJurnal);

        $reversalPayload = [
            'action' => 'reversal',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_SOLO_01',
            'nomorPembayaran' => $nomorPembayaran,
            'tanggalTransaksi' => $tglReversal,
            'tanggalTransaksiAsal' => $tglPayment,
            'idTransaksi' => $idTransaksiRev,
            'idTagihan' => $idTagihan,
            'totalNominal' => (string) $grossAmount,
            'nomorJurnalPembukuan' => $nomorJurnal,
            'checksum' => $reversalChecksum,
        ];

        $wrongOriginDatePayload = $reversalPayload;
        $wrongOriginDatePayload['tanggalTransaksiAsal'] = '20261110100459';
        $this->postJson('/api/v1/h2h/btns', $wrongOriginDatePayload)
            ->assertStatus(400)
            ->assertJson(['rc' => '12']);
        $this->assertDatabaseMissing('sikeu_h2h_reversals', [
            'nomor_jurnal_pembukuan' => $nomorJurnal,
        ]);

        // Uji kompatibilitas legacy Go: TanggalTransaksiAsal (huruf T kapital)
        $capitalOriginReversal = $reversalPayload;
        unset($capitalOriginReversal['tanggalTransaksiAsal']);
        $capitalOriginReversal['TanggalTransaksiAsal'] = $tglPayment;

        $reversalRes = $this->postJson('/api/v1/h2h/btns', $capitalOriginReversal);

        $reversalRes->assertStatus(200)
            ->assertJson([
                'rc' => '00',
                'msg' => 'Reversal Success',
                'apiBank' => 'BTNS',
                'tanggalTransaksi' => $tglReversal,
            ])
            ->assertJsonStructure([
                'rc', 'msg', 'id', 'nomorPembayaran', 'idPelanggan', 'idTagihan', 'nama',
                'apiBank', 'createdAt', 'tanggalTransaksi',
                'informasi' => [['label_key', 'label_value']],
                'rincian' => [['kode_rincian', 'nominal']],
                'totalNominal',
            ])
            ->assertJsonPath('data.rc', '00')
            ->assertJsonPath('status', 'success');

        // Tagihan kembali belum lunas setelah reversal
        $tagihanAfterRev = $tagihan->fresh();
        $this->assertEquals('belum_bayar', $tagihanAfterRev->status);
        $this->assertEquals(0, (float) $tagihanAfterRev->total_bayar);

        // Saldo kas berkurang kembali
        $unitKasAfterRev = $unitKas->fresh();
        $this->assertEquals($initialKasSaldo, (float) $unitKasAfterRev->saldo_saat_ini);

        // Tercatat di sikeu_h2h_reversals
        $this->assertDatabaseHas('sikeu_h2h_reversals', [
            'nomor_jurnal_pembukuan' => $nomorJurnal,
        ]);
        $this->assertDatabaseHas('sikeu_jurnal_umum', [
            'jenis_sumber' => 'penyesuaian',
            'referensi_id' => $paymentId,
        ]);
        $this->postJson('/api/v1/h2h/btns', $reversalPayload)
            ->assertStatus(400)
            ->assertJson(['rc' => '94']);
    }

    public function test_xendit_and_h2h_coexist_in_same_database_and_tables(): void
    {
        // 1. Siapkan Unit Kas untuk kedua kanal
        $unitKasH2h = UnitKas::firstOrCreate(
            ['bank_name' => 'BSN'],
            [
                'nama_kas' => 'Bank BSN Host-to-Host Kampus',
                'tipe_kas' => 'operasional',
                'kanal' => 'bank_h2h',
                'saldo_awal' => 0,
                'saldo_saat_ini' => 0,
                'status' => 1,
            ]
        );
        $unitKasH2h->update(['akun_keuangan_id' => AkunKeuangan::where('kode_akun', JurnalSikeuService::AKUN_KAS_BANK)->value('id')]);

        $unitKasXendit = UnitKas::firstOrCreate(
            ['kanal' => 'xendit'],
            [
                'nama_kas' => 'Xendit Disbursement Kampus',
                'tipe_kas' => 'operasional',
                'bank_name' => 'Xendit',
                'saldo_awal' => 0,
                'saldo_saat_ini' => 0,
                'status' => 1,
            ]
        );
        $unitKasXendit->update(['akun_keuangan_id' => AkunKeuangan::where('kode_akun', JurnalSikeuService::AKUN_KAS_BANK)->value('id')]);

        // 2. Tagihan 1: Dibayar via H2H BTNS
        $tagihanH2h = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-H2H-'.uniqid(),
            'total_tagihan' => 2000000,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
            'h2h_custid' => '13202199001',
            'h2h_id_tagihan' => '2026111001',
            'h2h_base_amount' => 2000000,
            'h2h_admin_fee' => 0,
            'source_system' => 'SIAKAD',
        ]);

        $tgl = '20261110110000';
        $jurnalH2h = 'JRN-H2H-'.uniqid();
        $checksum = sha1('13202199001'.$this->secretKey.$tgl.'2000000'.$jurnalH2h);

        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'payment',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_SOLO_01',
            'nomorPembayaran' => '13202199001',
            'tanggalTransaksi' => $tgl,
            'idTransaksi' => 'PAY-H2H-1',
            'idTagihan' => '2026111001',
            'totalNominal' => '2000000',
            'nomorJurnalPembukuan' => $jurnalH2h,
            'checksum' => $checksum,
        ])->assertStatus(200)->assertJson(['rc' => '00']);

        // 3. Tagihan 2: Terbit VA Xendit dan dibayar via Callback VA
        $tagihanXendit = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-XND-'.uniqid(),
            'total_tagihan' => 3000000,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
            'source_system' => 'SIAKAD',
        ]);

        $vaXendit = VirtualAccount::create([
            'tagihan_id' => $tagihanXendit->id,
            'va_number' => '8808'.rand(10000000, 99999999),
            'bank_kode' => 'BRI',
            'bank_nama' => 'Bank BRI',
            'nominal' => 3000000,
            'status' => 'aktif',
            'xendit_va_id' => 'va_xnd_'.uniqid(),
        ]);

        // Simulasikan Callback VA Paid
        $this->postJson('/api/v1/sikeu/callback/va-paid', [
            'va_number' => $vaXendit->va_number,
            'order_id' => 'XND-PAY-'.uniqid(),
            'channel' => 'VA_XENDIT_BRI',
            'nominal' => 3000000,
            'bank_kode' => 'BRI',
            'status' => 'settlement',
        ], ['x-callback-token' => $this->secretKey])->assertStatus(200)->assertJson(['status' => 'success']);

        // 4. Verifikasi kedua pembayaran tersimpan di tabel yang sama (sikeu_pembayaran)
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'tagihan_id' => $tagihanH2h->id,
            'channel_bayar' => 'VA_BSN',
            'unit_kas_id' => $unitKasH2h->id,
            'jumlah_bayar' => 2000000,
            'status' => 'success',
        ]);

        $this->assertDatabaseHas('sikeu_pembayaran', [
            'tagihan_id' => $tagihanXendit->id,
            'channel_bayar' => 'VA_XENDIT_BRI',
            'unit_kas_id' => $unitKasXendit->id,
            'jumlah_bayar' => 3000000,
            'status' => 'success',
        ]);

        // Verifikasi kedua tagihan lunas secara harmonis
        $this->assertEquals('lunas', $tagihanH2h->fresh()->status);
        $this->assertEquals('lunas', $tagihanXendit->fresh()->status);
    }

    public function test_multi_channel_payment_channels_and_h2h_batch_1500_fee(): void
    {
        PaymentGatewayConfig::updateOrCreate(
            ['gateway_name' => PaymentGatewayConfig::H2H],
            [
                'environment' => 'sandbox',
                'is_active' => true,
                'is_default' => false,
                'va_fee' => 1500,
                'vat_percent' => 0,
                'charge_fee_to_payer' => true,
            ]
        );
        PaymentGatewayConfig::updateOrCreate(
            ['gateway_name' => PaymentGatewayConfig::XENDIT],
            [
                'environment' => 'sandbox',
                'is_active' => true,
                'is_default' => true,
                'api_key_encrypted' => 'xnd_test_key',
                'va_fee' => 4500,
                'vat_percent' => 0,
                'charge_fee_to_payer' => true,
            ]
        );

        $user = \App\Models\User::factory()->create();
        $prodi = \App\Models\Siakad\ProgramStudi::first() ?? \App\Models\Siakad\ProgramStudi::create([
            'kode_prodi' => 'TI-BATCH',
            'nama' => 'Teknik Informatika Batch',
            'jenjang' => 'S1',
        ]);
        $mhs = \App\Models\Siakad\Mahasiswa::create([
            'user_id' => $user->id,
            'program_studi_id' => $prodi->id,
            'nim' => '20269901',
            'nama_lengkap' => 'Mahasiswa Batch H2H',
            'angkatan' => 2026,
            'email' => $user->email,
            'status_mahasiswa' => 'aktif',
        ]);

        // 1. Endpoint payment-channels mengembalikan semua channel aktif beserta fee masing-masing
        \Laravel\Passport\Passport::actingAs($user);
        $channelsRes = $this->getJson('/api/v1/sikeu/mahasiswa/payment-channels');
        $channelsRes->assertStatus(200);
        $channels = collect($channelsRes->json('data'));
        $this->assertNotNull($channels->firstWhere('code', 'XENDIT'));
        $this->assertNotNull($channels->firstWhere('code', 'BSN'));
        $this->assertEquals(4500, $channels->firstWhere('code', 'XENDIT')['fee']);
        $this->assertEquals(1500, $channels->firstWhere('code', 'BSN')['fee']);
        $this->assertSame('VA BSN', $channels->firstWhere('code', 'BSN')['name']);
        $this->assertSame('Terbitkan VA BSN', $channels->firstWhere('code', 'BSN')['checkout_label']);

        // 2. Buat 2 tagihan terpisah lalu checkout batch lewat bsn_h2h
        $t1 = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'TAG-B1-'.uniqid(),
            'total_tagihan' => 1000000,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'source_system' => 'SIAKAD',
        ]);
        $t2 = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'TAG-B2-'.uniqid(),
            'total_tagihan' => 500000,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'source_system' => 'SIAKAD',
        ]);

        $checkoutService = app(\App\Services\Sikeu\MahasiswaCheckoutService::class);
        $batch = $checkoutService->checkoutGatewayBatch($mhs, [$t1->id, $t2->id], $user->email, 'bsn_h2h');

        $this->assertEquals('bsn_h2h', $batch['gateway_name']);
        $this->assertEquals(1500000, $batch['base_amount']);
        $this->assertEquals(1500, $batch['admin_fee']);
        $this->assertEquals(1501500, $batch['amount']);
        $custid = $batch['h2h']['hasil']['custid'];
        $idTagihan = $batch['h2h']['hasil']['id_tagihan'];

        // 3. Inquiry H2H mengembalikan total gabungan + 1x admin 1500
        $tgl = '20261210111000';
        $inqRes = $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_01',
            'nomorPembayaran' => $custid,
            'totalNominal' => '0',
            'tanggalTransaksi' => $tgl,
            'idTransaksi' => 'INQ-B-'.uniqid(),
            'checksum' => sha1($custid.$this->secretKey.$tgl),
        ]);
        $inqRes->assertStatus(200)
            ->assertJson([
                'rc' => '00',
                'idTagihan' => $idTagihan,
                'totalNominal' => '1501500',
            ]);

        UnitKas::firstOrCreate(
            ['bank_name' => 'BSN'],
            [
                'nama_kas' => 'Bank BTN Syariah H2H',
                'tipe_kas' => 'operasional',
                'kanal' => 'bank_h2h',
                'akun_keuangan_id' => AkunKeuangan::where('kode_akun', JurnalSikeuService::AKUN_KAS_BANK)->value('id'),
                'saldo_awal' => 0,
                'saldo_saat_ini' => 0,
                'status' => 1,
            ]
        );

        // 4. Payment H2H melunasi kedua tagihan dengan 1x fee 1500
        $jurnal = 'JRN-B-'.uniqid();
        $payRes = $this->postJson('/api/v1/h2h/btns', [
            'action' => 'payment',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_01',
            'nomorPembayaran' => $custid,
            'idTagihan' => $idTagihan,
            'totalNominal' => '1501500',
            'tanggalTransaksi' => $tgl,
            'idTransaksi' => 'PAY-B-'.uniqid(),
            'nomorJurnalPembukuan' => $jurnal,
            'checksum' => sha1($custid.$this->secretKey.$tgl.'1501500'.$jurnal),
        ]);
        $payRes->assertStatus(200)->assertJson(['rc' => '00']);

        $this->assertEquals('lunas', $t1->fresh()->status);
        $this->assertEquals('lunas', $t2->fresh()->status);
        $this->assertEquals(1500, (float) \App\Models\Sikeu\Pembayaran::whereIn('tagihan_id', [$t1->id, $t2->id])->sum('fee_amount'));

        // 5. Reversal H2H untuk pembayaran batch mengembalikan kedua tagihan & saldo kas
        $unitKasSaldoAfterPay = (float) UnitKas::where('bank_name', 'BSN')->value('saldo_saat_ini');
        $tglRev = '20261210111500';
        $revId = 'REV-B-'.uniqid();
        $revPayload = [
            'action' => 'reversal',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'ATM_01',
            'nomorPembayaran' => $custid,
            'idTagihan' => $idTagihan,
            'totalNominal' => '1501500',
            'tanggalTransaksi' => $tglRev,
            'tanggalTransaksiAsal' => $tgl,
            'idTransaksi' => $revId,
            'nomorJurnalPembukuan' => $jurnal,
            'checksum' => sha1($custid.$this->secretKey.$tglRev.'1501500'.$jurnal),
        ];

        $this->postJson('/api/v1/h2h/btns', $revPayload)
            ->assertStatus(200)
            ->assertJson([
                'rc' => '00',
                'idTagihan' => $idTagihan,
                'totalNominal' => '1501500',
            ]);

        $this->assertEquals('belum_bayar', $t1->fresh()->status);
        $this->assertEquals('belum_bayar', $t2->fresh()->status);
        $this->assertEquals(0.0, (float) $t1->fresh()->total_bayar);
        $this->assertEquals(0.0, (float) $t2->fresh()->total_bayar);
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'kode_transaksi' => $jurnal.'-'.$t1->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'kode_transaksi' => $jurnal.'-'.$t2->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('sikeu_h2h_reversals', [
            'id_transaksi' => $revId,
            'nomor_jurnal_pembukuan' => $jurnal,
        ]);
        $this->assertDatabaseHas('sikeu_payment_checkouts', [
            'provider_id' => $idTagihan,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_tagihan_mahasiswa',
            'record_id' => $t1->id,
            'action' => 'update',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_tagihan_mahasiswa',
            'record_id' => $t2->id,
            'action' => 'update',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_payment_checkouts',
            'action' => 'update',
        ]);
        $this->assertEquals(
            $unitKasSaldoAfterPay - 1500000,
            (float) UnitKas::where('bank_name', 'BSN')->value('saldo_saat_ini')
        );

        // 6. Reversal ulang mengembalikan rc 94
        $this->postJson('/api/v1/h2h/btns', $revPayload)
            ->assertStatus(400)
            ->assertJson(['rc' => '94']);
    }

    public function test_inquiry_accepts_maja_string_channels_and_omitted_total_nominal(): void
    {
        $nomorPembayaran = '13202199901';
        TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-STR-CH-'.uniqid(),
            'h2h_custid' => $nomorPembayaran,
            'total_tagihan' => 250000,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'source_system' => 'SIAKAD',
        ]);

        foreach (['ATM', 'TELLER', 'IBANK', 'FLAGGINGTOOLS'] as $idx => $channel) {
            $tanggal = sprintf('20261210120%d00', $idx);
            $payload = [
                'action' => 'inquiry',
                'kodeBank' => 'BTNS',
                'kodeBiller' => '31310',
                'kodeChannel' => $channel,
                'kodeTerminal' => 'TERM_STR',
                'nomorPembayaran' => $nomorPembayaran,
                'tanggalTransaksi' => $tanggal,
                'idTransaksi' => 'INQ-STR-'.$channel.'-'.uniqid(),
                'checksum' => sha1($nomorPembayaran.$this->secretKey.$tanggal),
            ];
            if ($idx === 1) {
                $payload['totalNominal'] = '';
            }

            $this->postJson('/api/v1/h2h/btns', $payload)
                ->assertStatus(200)
                ->assertJson([
                    'rc' => '00',
                    'nomorPembayaran' => $nomorPembayaran,
                ]);
        }

        // Pada action payment, channel string juga lolos ke pengecekan tagihan seperti Go bridge (bukan rc 58)
        $payTanggal = '20261210121000';
        $payJournal = 'JRN-STR-'.uniqid();
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'payment',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => 'FLAGGINGTOOLS',
            'kodeTerminal' => 'TERM_STR',
            'nomorPembayaran' => $nomorPembayaran,
            'tanggalTransaksi' => $payTanggal,
            'idTransaksi' => 'PAY-STR-'.uniqid(),
            'idTagihan' => 'TAG-DUMMY',
            'totalNominal' => '252750',
            'nomorJurnalPembukuan' => $payJournal,
            'checksum' => sha1($nomorPembayaran.$this->secretKey.$payTanggal.'252750'.$payJournal),
        ])->assertStatus(404)->assertJson(['rc' => '14']);
    }

    public function test_numeric_h2h_kode_bayar_generation_lookup_and_csv_backfill(): void
    {
        $user = \App\Models\User::factory()->create();
        $prodi = \App\Models\Siakad\ProgramStudi::first() ?? \App\Models\Siakad\ProgramStudi::create([
            'kode_prodi' => 'TI-H2H',
            'nama' => 'Teknik Informatika H2H',
            'jenjang' => 'D3',
        ]);

        // 1. Mahasiswa lama dengan NIM berhuruf B23064 (tanpa h2h_kode_bayar)
        $mhsLama = \App\Models\Siakad\Mahasiswa::create([
            'user_id' => $user->id,
            'program_studi_id' => $prodi->id,
            'nim' => 'B23064',
            'nama_lengkap' => 'Mahasiswa Migrasi',
            'angkatan' => 2023,
            'email' => $user->email,
            'status_mahasiswa' => 'aktif',
        ]);

        // 2. Mahasiswa baru tanpa data lama -> auto-generate YYYYXXXXX
        $user2 = \App\Models\User::factory()->create();
        $mhsBaru = \App\Models\Siakad\Mahasiswa::create([
            'user_id' => $user2->id,
            'program_studi_id' => $prodi->id,
            'nim' => 'B26001',
            'nama_lengkap' => 'Mahasiswa Baru',
            'angkatan' => 2026,
            'email' => $user2->email,
            'status_mahasiswa' => 'aktif',
        ]);

        // 3. Jalankan command backfill via CSV (pakai format Maja X 13202310376) + --generate-missing
        $csvPath = tempnam(sys_get_temp_dir(), 'h2h_map_');
        file_put_contents($csvPath, "nim,no_daftar\nB23064,13202310376\n");
        try {
            $this->artisan('sikeu:backfill-h2h-kode-bayar', [
                '--csv' => $csvPath,
                '--generate-missing' => true,
            ])->assertExitCode(0);
        } finally {
            @unlink($csvPath);
        }

        $this->assertSame('202310376', $mhsLama->fresh()->h2h_kode_bayar);
        $this->assertMatchesRegularExpression('/^2026\d{5}$/', (string) $mhsBaru->fresh()->h2h_kode_bayar);

        // 4. CUSTID untuk B23064 harus 13202310376 (bukan B23064)
        $tagihan = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhsLama->id,
            'nomor_tagihan' => 'TAG-B23064-'.uniqid(),
            'total_tagihan' => 250000,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'h2h_custid' => 'B23064',
            'source_system' => 'SIAKAD',
        ]);

        $identitas = BsnH2hService::custIdUntukTagihan($tagihan);
        $this->assertSame('13202310376', $identitas['custid']);

        // 5. Inquiry dengan 13202310376 menemukan tagihan mahasiswa B23064
        $tgl = '20261225101500';
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'MBANK_01',
            'nomorPembayaran' => '13202310376',
            'tanggalTransaksi' => $tgl,
            'idTransaksi' => 'INQ-MAP-'.uniqid(),
            'checksum' => sha1('13202310376'.$this->secretKey.$tgl),
        ])->assertStatus(200)->assertJson([
            'rc' => '00',
            'nomorPembayaran' => '13202310376',
        ]);

        // 6. Inquiry dengan full VA 73131013202310376 juga cocok
        $tgl2 = '20261225101600';
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'MBANK_01',
            'nomorPembayaran' => '73131013202310376',
            'tanggalTransaksi' => $tgl2,
            'idTransaksi' => 'INQ-VA-'.uniqid(),
            'checksum' => sha1('73131013202310376'.$this->secretKey.$tgl2),
        ])->assertStatus(200)->assertJson([
            'rc' => '00',
        ]);
    }

    public function test_backfill_link_tagihan_matches_pembayaran_catatan_with_extra_text_and_boundary(): void
    {
        $user = \App\Models\User::factory()->create();
        $prodi = \App\Models\Siakad\ProgramStudi::first() ?? \App\Models\Siakad\ProgramStudi::create([
            'kode_prodi' => 'TI-LINK',
            'nama' => 'Teknik Informatika Link',
            'jenjang' => 'D3',
        ]);

        $mhs = \App\Models\Siakad\Mahasiswa::create([
            'user_id' => $user->id,
            'program_studi_id' => $prodi->id,
            'nim' => 'B23099',
            'h2h_kode_bayar' => '202310537',
            'nama_lengkap' => 'Mahasiswa Catatan Legacy',
            'angkatan' => 2023,
            'email' => $user->email,
            'status_mahasiswa' => 'aktif',
        ]);

        $gelombang = \App\Models\Spmb\GelombangPenerimaan::first() ?? \App\Models\Spmb\GelombangPenerimaan::create([
            'nama' => 'Gelombang Link Test',
            'tanggal_buka' => now()->subDay()->toDateString(),
            'tanggal_tutup' => now()->addDay()->toDateString(),
            'status' => 'aktif',
        ]);

        $calonUser = \App\Models\User::factory()->create();
        $calon = \App\Models\Spmb\PendaftaranCalonMhs::create([
            'user_id' => $calonUser->id,
            'gelombang_id' => $gelombang->id,
            'program_studi_id' => $prodi->id,
            'no_pendaftaran' => 'REG-20261225-ZZ99',
            'h2h_kode_bayar' => '202600042',
            'nama_lengkap' => 'Calon Link Legacy',
            'nik' => '3301010101010099',
            'status' => 'submitted',
            'status_pembayaran' => 'lunas',
        ]);

        // Tagihan yatim 1: hanya tercatat di kolom catatan dengan teks tambahan
        $tagihanCatatan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-CATATAN-'.uniqid(),
            'total_tagihan' => 500000,
            'total_bayar' => 500000,
            'status' => 'lunas',
            'source_system' => 'SIAKAD',
        ]);
        Pembayaran::create([
            'tagihan_id' => $tagihanCatatan->id,
            'kode_transaksi' => 'MIG-CAT-'.uniqid(),
            'jumlah_bayar' => 500000,
            'waktu_bayar' => now(),
            'channel_bayar' => 'TRANSFER',
            'status' => 'success',
            'catatan' => 'NIM: 202310537 | BNI 20-12-2026 JAM 20.25',
        ]);

        // Tagihan yatim 2: kode lebih panjang (2023105370) -> TIDAK BOLEH salah cocok!
        $tagihanMirip = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-MIRIP-'.uniqid(),
            'total_tagihan' => 400000,
            'total_bayar' => 400000,
            'status' => 'lunas',
            'source_system' => 'SIAKAD',
        ]);
        Pembayaran::create([
            'tagihan_id' => $tagihanMirip->id,
            'kode_transaksi' => 'MIG-MIRIP-'.uniqid(),
            'jumlah_bayar' => 400000,
            'waktu_bayar' => now(),
            'channel_bayar' => 'TRANSFER',
            'status' => 'success',
            'catatan' => 'NIM: 2023105370 | BNI 20-12-2026 JAM 20.30',
        ]);

        // Tagihan yatim 3: h2h_custid memakai prefix 13
        $tagihanCustId = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-CUST13-'.uniqid(),
            'h2h_custid' => '13202310537',
            'total_tagihan' => 300000,
            'total_bayar' => 300000,
            'status' => 'lunas',
            'source_system' => 'SIAKAD',
        ]);

        // Tagihan yatim 4: milik calon SPMB tercatat via catatan
        $tagihanCalon = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-CALON-'.uniqid(),
            'total_tagihan' => 250000,
            'total_bayar' => 250000,
            'status' => 'lunas',
            'source_system' => 'SPMB',
        ]);
        Pembayaran::create([
            'tagihan_id' => $tagihanCalon->id,
            'kode_transaksi' => 'MIG-CALON-'.uniqid(),
            'jumlah_bayar' => 250000,
            'waktu_bayar' => now(),
            'channel_bayar' => 'TRANSFER',
            'status' => 'success',
            'catatan' => 'NIM: 202600042 | TRANSFER',
        ]);

        // Dry-run tidak boleh mengubah database
        $this->artisan('sikeu:backfill-h2h-kode-bayar', [
            '--link-tagihan' => true,
            '--dry-run' => true,
        ])->assertExitCode(0);
        $this->assertNull($tagihanCatatan->fresh()->mahasiswa_id);
        $this->assertNull($tagihanCalon->fresh()->calon_mahasiswa_id);

        // Eksekusi sebenarnya
        $this->artisan('sikeu:backfill-h2h-kode-bayar', [
            '--link-tagihan' => true,
        ])->assertExitCode(0);

        $this->assertSame($mhs->id, (int) $tagihanCatatan->fresh()->mahasiswa_id);
        $this->assertSame($mhs->id, (int) $tagihanCustId->fresh()->mahasiswa_id);
        $this->assertNull($tagihanMirip->fresh()->mahasiswa_id);
        $this->assertSame($calon->id, (int) $tagihanCalon->fresh()->calon_mahasiswa_id);

        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_tagihan_mahasiswa',
            'record_id' => $tagihanCatatan->id,
            'action' => 'update',
        ]);
    }

    public function test_reissue_native_billing_upgrades_non_numeric_custid_and_billing_id_and_options_work(): void
    {
        config(['services.sikeu.h2h.mode' => 'native']);

        $user = \App\Models\User::factory()->create();
        $prodi = \App\Models\Siakad\ProgramStudi::first() ?? \App\Models\Siakad\ProgramStudi::create([
            'kode_prodi' => 'TI-UPG',
            'nama' => 'Teknik Informatika Upgrade',
            'jenjang' => 'D3',
        ]);
        $mhs = \App\Models\Siakad\Mahasiswa::create([
            'user_id' => $user->id,
            'program_studi_id' => $prodi->id,
            'nim' => 'B23064',
            'h2h_kode_bayar' => '202310425',
            'nama_lengkap' => 'Silvi Test',
            'angkatan' => 2023,
            'email' => $user->email,
            'status_mahasiswa' => 'aktif',
        ]);

        $tagihan = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'INV-MHS-B23064-TEST',
            'total_tagihan' => 250000,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'h2h_custid' => 'B23064',
            'h2h_id_tagihan' => '20261225000000155094',
            'h2h_billing_id' => 'B2306420261225000000155094',
            'source_system' => 'SIAKAD',
        ]);

        $checkoutService = app(\App\Services\Sikeu\MahasiswaCheckoutService::class);
        $res = $checkoutService->terbitkanH2h($mhs, $tagihan->id);

        $this->assertSame('13202310425', $res['hasil']['custid']);
        $this->assertSame('1320231042520261225000000155094', $res['hasil']['id_billing']);
        $this->assertSame('13202310425', $tagihan->fresh()->h2h_custid);
        $this->assertSame('1320231042520261225000000155094', $tagihan->fresh()->h2h_billing_id);

        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_tagihan_mahasiswa',
            'record_id' => $tagihan->id,
            'action' => 'update',
        ]);

        // Pastikan studentOptions tidak error Unknown column 'mahasiswa_id'
        $options = app(\App\Services\Sikeu\PencocokanPembayaranService::class)->studentOptions($mhs->id, false);
        $this->assertIsArray($options);

        // Inquiry tanpa prefix 13 tidak boleh menimpa h2h_custid yang sudah ber-prefix
        $tgl = '20261225200500';
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => '6017',
            'kodeTerminal' => 'MBANK_01',
            'nomorPembayaran' => '202310425',
            'tanggalTransaksi' => $tgl,
            'idTransaksi' => 'INQ-NOPREFIX-'.uniqid(),
            'checksum' => sha1('202310425'.$this->secretKey.$tgl),
        ])->assertStatus(200)->assertJson(['rc' => '00']);

        $this->assertSame('13202310425', $tagihan->fresh()->h2h_custid);
        $this->assertSame('1320231042520261225000000155094', $tagihan->fresh()->h2h_billing_id);
    }

    public function test_mbank_channel_request_logging_and_14_digit_id_tagihan(): void
    {
        config(['services.sikeu.h2h.mode' => 'native']);

        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-MBANK-'.uniqid(),
            'h2h_custid' => '13202600123',
            'total_tagihan' => 300000,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => 'belum_bayar',
            'source_system' => 'SIAKAD',
        ]);

        // 1. Billing native baru harus menghasilkan idTagihan 14 digit (<= 15 karakter)
        $billing = BsnH2hService::terbitkanBilling($tagihan);
        $this->assertSame(14, strlen($billing['id_tagihan']));

        // 2. Inquiry dengan kodeChannel MBANK berhasil dan tercatat di sikeu_h2h_request_logs
        $tgl = '20261226083000';
        $idTrx = 'INQ-MBANK-'.uniqid();
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'kodeBiller' => '31310',
            'kodeChannel' => 'MBANK',
            'kodeTerminal' => 'MBANK_APP',
            'nomorPembayaran' => '13202600123',
            'tanggalTransaksi' => $tgl,
            'idTransaksi' => $idTrx,
            'checksum' => sha1('13202600123'.$this->secretKey.$tgl),
        ])->assertStatus(200)->assertJson(['rc' => '00']);

        $this->assertDatabaseHas('sikeu_h2h_request_logs', [
            'action' => 'inquiry',
            'kode_channel' => 'MBANK',
            'id_transaksi' => $idTrx,
            'http_status' => 200,
            'rc' => '00',
            'outcome' => \App\Models\Sikeu\H2hRequestLog::OUTCOME_SUCCESS,
        ]);

        // 3. Validasi 422 juga wajib tercatat ke sikeu_h2h_request_logs
        $this->postJson('/api/v1/h2h/btns', [
            'action' => 'inquiry',
            'kodeBank' => 'BTNS',
            'nomorPembayaran' => '13202600123',
        ])->assertStatus(422)->assertJson(['rc' => '30']);

        $this->assertDatabaseHas('sikeu_h2h_request_logs', [
            'action' => 'inquiry',
            'nomor_pembayaran' => '13202600123',
            'http_status' => 422,
            'rc' => '30',
            'outcome' => \App\Models\Sikeu\H2hRequestLog::OUTCOME_VALIDATION_ERROR,
        ]);

        // 4. Endpoint GET /api/v1/sikeu/h2h/logs mengembalikan 403 tanpa izin & 200 dengan izin
        $userNoPerm = \App\Models\User::factory()->create();
        $roleNoPerm = \App\Models\Role::firstOrCreate(
            ['slug' => 'mahasiswa'],
            ['name' => 'Mahasiswa', 'description' => 'Role tanpa izin payment gateway']
        );
        $userNoPerm->roles()->syncWithoutDetaching([$roleNoPerm->id]);
        \Laravel\Passport\Passport::actingAs($userNoPerm);
        $this->getJson('/api/v1/sikeu/h2h/logs')->assertStatus(403);

        $perm = \App\Models\Permission::firstOrCreate(
            ['slug' => 'sikeu.paymentgateway.manage'],
            ['name' => 'Kelola Payment Gateway', 'module' => 'sikeu', 'action' => 'update']
        );
        $role = \App\Models\Role::firstOrCreate(
            ['slug' => 'test_h2h_admin'],
            ['name' => 'Test H2H Admin']
        );
        $role->permissions()->syncWithoutDetaching([$perm->id]);
        $userNoPerm->roles()->sync([$role->id]);

        $this->getJson('/api/v1/sikeu/h2h/logs?action=inquiry')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'data',
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }
}
