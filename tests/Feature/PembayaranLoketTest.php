<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use App\Models\User;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class PembayaranLoketTest extends TestCase
{
    use DatabaseTransactions;

    private UnitKas $unitKas;

    private UnitKas $unitKasBankManual;

    private string $privateDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);
        $this->privateDisk = app(\App\Services\Storage\FileStorageService::class)->privateDiskName();
        Storage::fake($this->privateDisk);

        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_PIUTANG],
            ['nama_akun' => 'Piutang Mahasiswa', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        $kasBankAkun = AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_KAS_BANK],
            ['nama_akun' => 'Kas Bank', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        $kasTunaiAkun = AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_KAS_TUNAI],
            ['nama_akun' => 'Kas Tunai', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_PENDAPATAN_UKT],
            ['nama_akun' => 'Pendapatan UKT', 'kelompok' => 'pendapatan', 'saldo_normal' => 'kredit', 'is_active' => true]
        );

        $this->unitKas = UnitKas::create([
            'nama_kas' => 'Kas Loket Test '.uniqid(),
            'tipe_kas' => 'operasional',
            'kanal' => 'tunai',
            'akun_keuangan_id' => $kasTunaiAkun->id,
            'saldo_awal' => 0,
            'saldo_saat_ini' => 0,
            'status' => 1,
        ]);

        // Pastikan kanal bank_manual aktif dan terpetakan COA agar resolusi LOKET_TRANSFER deterministik.
        $this->unitKasBankManual = UnitKas::updateOrCreate(
            ['kanal' => 'bank_manual'],
            [
                'nama_kas' => 'Bank Manual Loket Test',
                'tipe_kas' => 'operasional',
                'bank_name' => 'BNI',
                'akun_keuangan_id' => $kasBankAkun->id,
                'saldo_awal' => 0,
                'saldo_saat_ini' => 0,
                'status' => 1,
            ]
        );

        // Ensure today is not inside a pre-existing closed period
        PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
            ->where('tanggal_mulai', '<=', now()->toDateString())
            ->where('tanggal_selesai', '>=', now()->toDateString())
            ->update(['status' => 'terbuka']);
    }

    private function makeUserWithPermission(string $slug, string $roleSlug): User
    {
        $user = User::factory()->create();
        $perm = Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => 'sikeu', 'action' => 'update']
        );
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => $roleSlug]
        );
        $role->permissions()->syncWithoutDetaching([$perm->id]);
        $menus = \App\Models\Menu::whereIn('url', ['/sikeu', '/sikeu/pembayaran-mahasiswa/bayar'])->pluck('id');
        if ($menus->isEmpty()) {
            $menu = \App\Models\Menu::create(['url' => '/sikeu', 'name' => 'Dashboard Keuangan', 'module' => 'sikeu', 'is_active' => true]);
            $menus = collect([$menu->id]);
        }
        $role->menus()->syncWithoutDetaching($menus->all());
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeTagihan(float $nominal = 500000): TagihanMahasiswa
    {
        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-LKT-'.uniqid(),
            'total_tagihan' => $nominal,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => TagihanMahasiswa::STATUS_BELUM_BAYAR,
            'source_system' => 'SIAKAD',
        ]);

        $biaya = MasterBiaya::firstOrCreate(
            ['kode' => 'SPP-LKT'],
            ['nama' => 'SPP Loket Test', 'tipe' => 'spp', 'nominal_standar' => $nominal, 'is_active' => true]
        );

        DetailTagihan::create([
            'tagihan_id' => $tagihan->id,
            'master_biaya_id' => $biaya->id,
            'nominal' => $nominal,
            'terbayar' => 0,
            'keterangan' => 'SPP Loket Test',
        ]);

        return $tagihan;
    }

    public function test_loket_payment_with_bukti_upload_replacement_and_open_period_delete(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_loket');
        Passport::actingAs($kasir);

        $tagihan = $this->makeTagihan(500000);
        $file1 = UploadedFile::fake()->image('slip-setor-1.jpg', 300, 300);

        // 1. Proses pembayaran loket dengan lampiran bukti transfer
        $payRes = $this->post('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan->id],
            'jumlah_bayar' => 500000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TUNAI,
            'unit_kas_id' => $this->unitKas->id,
            'catatan' => 'Setoran loket awal',
            'bukti_transfer' => $file1,
        ], ['Accept' => 'application/json']);

        $payRes->assertStatus(201)->assertJson(['status' => 'success']);
        $pembayaranId = (int) $payRes->json('data.pembayaran.id');
        $oldPath = (string) Pembayaran::findOrFail($pembayaranId)->bukti_bayar_path;
        $this->assertNotEmpty($oldPath);
        $this->assertMatchesRegularExpression('#^sikeu/bukti_loket/\d{4}/\d{2}/[^/]+\.jpg$#', $oldPath);
        $this->assertStringNotContainsString(date('Y/m').'/'.date('Y/m'), $oldPath);
        $payBuktiUrl = (string) $payRes->json('data.kuitansi.bukti_bayar_url');
        $this->assertStringContainsString('/api/files/view', $payBuktiUrl);
        $this->assertStringContainsString('signature=', $payBuktiUrl);
        Storage::disk($this->privateDisk)->assertExists($oldPath);
        $this->assertSame('lunas', $tagihan->fresh()->status);
        $this->assertEquals(500000.0, (float) $this->unitKas->fresh()->saldo_saat_ini);

        // 2. Ganti bukti transfer dengan file PDF baru (file lama terhapus)
        $file2 = UploadedFile::fake()->create('slip-setor-2.pdf', 120, 'application/pdf');
        $uploadRes = $this->post('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/bukti-transfer', [
            'bukti_transfer' => $file2,
        ], ['Accept' => 'application/json']);

        $uploadRes->assertStatus(200)->assertJson(['status' => 'success']);
        $newPath = (string) $uploadRes->json('data.bukti_bayar_path');
        $this->assertNotSame($oldPath, $newPath);
        $this->assertMatchesRegularExpression('#^sikeu/bukti_loket/\d{4}/\d{2}/[^/]+\.pdf$#', $newPath);
        $this->assertStringNotContainsString(date('Y/m').'/'.date('Y/m'), $newPath);
        $newBuktiUrl = (string) $uploadRes->json('data.bukti_bayar_url');
        $this->assertStringContainsString('/api/files/view', $newBuktiUrl);
        $this->assertStringContainsString('signature=', $newBuktiUrl);
        Storage::disk($this->privateDisk)->assertMissing($oldPath);
        Storage::disk($this->privateDisk)->assertExists($newPath);

        // 3. Hapus transaksi loket saat periode buku besar masih terbuka
        $delRes = $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Salah input mahasiswa saat transaksi loket',
        ]);

        $delRes->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => null,
            ]);

        $this->assertDatabaseHas('sikeu_pembayaran', [
            'id' => $pembayaranId,
            'status' => Pembayaran::STATUS_REVERSED,
            'dibatalkan_oleh' => $kasir->id,
        ]);
        $this->assertEquals(0.0, (float) $this->unitKas->fresh()->saldo_saat_ini);
        $this->assertSame(TagihanMahasiswa::STATUS_BELUM_BAYAR, $tagihan->fresh()->status);
        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_pembayaran',
            'record_id' => $pembayaranId,
            'action' => 'update',
        ]);
    }

    public function test_closed_period_delete_requires_auditor_keuangan_confirmation(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_closed');
        $auditor = $this->makeUserWithPermission('sikeu.pembayaran.auditor_override', 'test_auditor_closed');
        $mahasiswa = $this->makeUserWithPermission('sikeu.dashboard.read', 'test_mhs_denied');

        $tagihan = $this->makeTagihan(350000);

        Passport::actingAs($kasir);
        $payRes = $this->postJson('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan->id],
            'jumlah_bayar' => 350000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TRANSFER,
            'unit_kas_id' => $this->unitKas->id,
        ]);
        $payRes->assertStatus(201);
        $pembayaranId = (int) $payRes->json('data.pembayaran.id');

        // Tutup periode akuntansi mencakup hari ini
        PeriodeAkuntansi::create([
            'nama_periode' => 'Tutup Buku Test '.uniqid(),
            'tahun' => (int) now()->format('Y'),
            'bulan' => (int) now()->format('n'),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(5)->toDateString(),
            'status' => PeriodeAkuntansi::STATUS_DITUTUP,
            'ditutup_oleh' => $auditor->id,
            'ditutup_pada' => now(),
        ]);

        // 1. Mahasiswa / role tanpa izin ditolak 403
        Passport::actingAs($mahasiswa);
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Coba hapus tanpa hak akses',
        ])->assertStatus(403);

        // 2. Kasir biasa ditolak 400 (periode tutup buku) tanpa field data
        Passport::actingAs($kasir);
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Salah input setelah tutup buku',
        ])->assertStatus(400)
            ->assertJson(['status' => 'error']);

        // 3. Kasir mengajukan permintaan konfirmasi auditor
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/ajukan-hapus-auditor', [
            'alasan' => 'Salah input setelah tutup buku',
        ])->assertStatus(200)
            ->assertJsonPath('data.auditor_status', Pembayaran::AUDITOR_STATUS_PENDING);

        // 4. Kasir tidak boleh menyetujui sendiri
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/keputusan-auditor', [
            'decision' => 'approve',
            'auditor_catatan' => 'Coba approve sendiri',
        ])->assertStatus(403);

        // 5. Auditor Keuangan menyetujui dan transaksi langsung dibatalkan
        Passport::actingAs($auditor);
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/keputusan-auditor', [
            'decision' => 'approve',
            'auditor_catatan' => 'Disetujui berdasarkan bukti mutasi bank.',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', Pembayaran::STATUS_REVERSED)
            ->assertJsonPath('data.auditor_status', Pembayaran::AUDITOR_STATUS_APPROVED);

        $this->assertEquals(0.0, (float) $this->unitKas->fresh()->saldo_saat_ini);
        $this->assertSame(TagihanMahasiswa::STATUS_BELUM_BAYAR, $tagihan->fresh()->status);
    }

    public function test_mahasiswa_with_pembayaran_create_cannot_void_or_upload_bukti_loket(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_mhs_guard');
        $mahasiswa = $this->makeUserWithPermission('sikeu.pembayaran.create', 'mahasiswa');

        $tagihan = $this->makeTagihan(250000);
        Passport::actingAs($kasir);
        $payRes = $this->postJson('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan->id],
            'jumlah_bayar' => 250000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TUNAI,
            'unit_kas_id' => $this->unitKas->id,
        ]);
        $payRes->assertStatus(201);
        $pembayaranId = (int) $payRes->json('data.pembayaran.id');

        Passport::actingAs($mahasiswa);
        $file = UploadedFile::fake()->image('bukti-mhs.jpg', 200, 200);
        $this->post('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/bukti-transfer', [
            'bukti_transfer' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(403);

        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Mahasiswa mencoba hapus pembayaran loket',
        ])->assertStatus(403);

        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/ajukan-hapus-auditor', [
            'alasan' => 'Mahasiswa mencoba ajukan hapus auditor',
        ])->assertStatus(403);

        $this->assertSame(Pembayaran::STATUS_SUCCESS, Pembayaran::findOrFail($pembayaranId)->status);
    }

    public function test_admin_sdm_and_other_admins_without_auditor_override_are_denied_403(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_admin_guard');
        $adminSdm = $this->makeUserWithPermission('simpeg.pegawai.read', 'admin_sdm');
        $operatorSdm = $this->makeUserWithPermission('simpeg.pegawai.read', 'operator_sdm');
        $adminSiakad = $this->makeUserWithPermission('siakad.dashboard.read', 'admin_siakad');
        $superadmin = $this->makeUserWithPermission('sikeu.dashboard.read', 'superadmin');

        $tagihan = $this->makeTagihan(300000);
        Passport::actingAs($kasir);
        $payRes = $this->postJson('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan->id],
            'jumlah_bayar' => 300000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TRANSFER,
            'unit_kas_id' => $this->unitKasBankManual->id,
        ]);
        $payRes->assertStatus(201);
        $pembayaranId = (int) $payRes->json('data.pembayaran.id');

        PeriodeAkuntansi::create([
            'nama_periode' => 'Tutup Buku Admin Guard '.uniqid(),
            'tahun' => (int) now()->format('Y'),
            'bulan' => (int) now()->format('n'),
            'tanggal_mulai' => now()->subDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(2)->toDateString(),
            'status' => PeriodeAkuntansi::STATUS_DITUTUP,
            'ditutup_oleh' => $superadmin->id,
            'ditutup_pada' => now(),
        ]);

        // Kasir ajukan penghapusan tutup buku
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/ajukan-hapus-auditor', [
            'alasan' => 'Koreksi salah nominal pada periode tutup buku',
        ])->assertStatus(200);

        // Semua role admin non-superadmin tanpa sikeu.pembayaran.auditor_override ditolak 403
        foreach ([$adminSdm, $operatorSdm, $adminSiakad] as $nonAuditorAdmin) {
            Passport::actingAs($nonAuditorAdmin);
            $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/keputusan-auditor', [
                'decision' => 'approve',
                'auditor_catatan' => 'Mencoba override tanpa permission auditor.',
            ])->assertStatus(403);

            $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
                'alasan' => 'Mencoba void langsung pada periode tutup buku.',
            ])->assertStatus(403);
        }

        // Superadmin tetap berwenang mengeksekusi keputusan auditor
        Passport::actingAs($superadmin);
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/keputusan-auditor', [
            'decision' => 'approve',
            'auditor_catatan' => 'Disetujui superadmin berdasarkan rekonsiliasi.',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', Pembayaran::STATUS_REVERSED)
            ->assertJsonPath('data.auditor_status', Pembayaran::AUDITOR_STATUS_APPROVED);
    }

    public function test_void_loket_with_null_unit_kas_and_with_resolved_unit_kas_bank_manual(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_unit_kas');
        $tagihanMenu = \App\Models\Menu::where('url', '/sikeu/pembayaran-mahasiswa/tagihan')->first();
        if ($tagihanMenu) {
            $kasir->roles()->first()?->menus()->syncWithoutDetaching([$tagihanMenu->id]);
        }
        Passport::actingAs($kasir);

        // Kasus 1: transaksi legacy KASIR-* dengan unit_kas_id = null
        $tagihanNull = $this->makeTagihan(400000);
        $tagihanNull->update(['total_bayar' => 400000, 'status' => TagihanMahasiswa::STATUS_LUNAS]);
        $pembayaranNull = Pembayaran::create([
            'tagihan_id' => $tagihanNull->id,
            'unit_kas_id' => null,
            'kode_transaksi' => 'KASIR-'.date('YmdHis').'-999',
            'jumlah_bayar' => 400000,
            'waktu_bayar' => now(),
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TRANSFER,
            'status' => Pembayaran::STATUS_SUCCESS,
            'diverifikasi_oleh' => $kasir->id,
        ]);

        $saldoBankAwal = (float) $this->unitKasBankManual->fresh()->saldo_saat_ini;
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranNull->id, [
            'alasan' => 'Void transaksi KASIR lama dengan unit kas null',
        ])->assertStatus(200);

        $this->assertSame(Pembayaran::STATUS_REVERSED, $pembayaranNull->fresh()->status);
        $this->assertSame(TagihanMahasiswa::STATUS_BELUM_BAYAR, $tagihanNull->fresh()->status);
        $this->assertEquals($saldoBankAwal, (float) $this->unitKasBankManual->fresh()->saldo_saat_ini);

        // Kasus 2: transaksi storeTagihan (KASIR-*) mode bayar_loket_transfer mengisi unit_kas_id otomatis
        $biaya = MasterBiaya::firstOrCreate(
            ['kode' => 'SPP-LKT'],
            ['nama' => 'SPP Loket Test', 'tipe' => 'spp', 'nominal_standar' => 600000, 'is_active' => true]
        );
        $storeRes = $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan', [
            'mahasiswa_id' => 99991,
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'mode_pembayaran' => 'bayar_loket_transfer',
            'items' => [
                [
                    'master_biaya_id' => $biaya->id,
                    'nominal' => 600000,
                    'keterangan' => 'SPP Transfer Loket',
                ],
            ],
        ]);
        $storeRes->assertStatus(201)->assertJson(['status' => 'success']);
        $kasirPaymentId = (int) $storeRes->json('data.pembayaran.id');
        $kasirPayment = Pembayaran::findOrFail($kasirPaymentId);
        $this->assertSame($this->unitKasBankManual->id, (int) $kasirPayment->unit_kas_id);
        $this->assertEquals($saldoBankAwal + 600000.0, (float) $this->unitKasBankManual->fresh()->saldo_saat_ini);

        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$kasirPaymentId, [
            'alasan' => 'Void transaksi KASIR baru dengan unit kas terisi',
        ])->assertStatus(200);

        $this->assertSame(Pembayaran::STATUS_REVERSED, $kasirPayment->fresh()->status);
        $this->assertEquals($saldoBankAwal, (float) $this->unitKasBankManual->fresh()->saldo_saat_ini);

        // Kasus 3: directCashierPayment LOKET_TRANSFER mengisi unit_kas_id otomatis
        $directRes = $this->postJson('/api/v1/sikeu/pembayaran/direct-cashier', [
            'mahasiswa_id' => 99992,
            'items' => [
                [
                    'master_biaya_id' => $biaya->id,
                    'nominal' => 200000,
                    'keterangan' => 'Biaya Administrasi Loket',
                ],
            ],
            'jumlah_bayar' => 200000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TRANSFER,
            'catatan' => 'Direct cashier transfer test',
        ]);
        $directRes->assertStatus(201)->assertJson(['status' => 'success']);
        $directPaymentId = (int) $directRes->json('data.pembayaran_id');
        $directPayment = Pembayaran::findOrFail($directPaymentId);
        $this->assertSame($this->unitKasBankManual->id, (int) $directPayment->unit_kas_id);
        $this->assertEquals($saldoBankAwal + 200000.0, (float) $this->unitKasBankManual->fresh()->saldo_saat_ini);
    }

    public function test_legacy_offline_channel_and_invalid_bukti_upload_are_rejected_consistently(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_validation');
        Passport::actingAs($kasir);

        $tagihan = $this->makeTagihan(150000);
        $offlinePayment = Pembayaran::create([
            'tagihan_id' => $tagihan->id,
            'kode_transaksi' => 'BYR-MIG-'.uniqid(),
            'jumlah_bayar' => 150000,
            'waktu_bayar' => now(),
            'channel_bayar' => 'OFFLINE',
            'status' => Pembayaran::STATUS_SUCCESS,
        ]);

        // Legacy OFFLINE sengaja tidak termasuk LOKET_CHANNELS -> 400
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$offlinePayment->id, [
            'alasan' => 'Mencoba hapus transaksi legacy offline lewat endpoint loket',
        ])->assertStatus(400)->assertJson(['status' => 'error']);

        $file = UploadedFile::fake()->image('slip.jpg', 200, 200);
        $this->post('/api/v1/sikeu/pembayaran/loket/'.$offlinePayment->id.'/bukti-transfer', [
            'bukti_transfer' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(400)->assertJson(['status' => 'error']);

        // Format file tidak valid pada transaksi loket -> 422
        $loketPayment = Pembayaran::create([
            'tagihan_id' => $tagihan->id,
            'kode_transaksi' => 'TRX-LOKET-'.uniqid(),
            'jumlah_bayar' => 150000,
            'waktu_bayar' => now(),
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TUNAI,
            'status' => Pembayaran::STATUS_SUCCESS,
        ]);
        $invalidFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $this->post('/api/v1/sikeu/pembayaran/loket/'.$loketPayment->id.'/bukti-transfer', [
            'bukti_transfer' => $invalidFile,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonStructure(['status', 'message', 'errors' => ['bukti_transfer']]);
    }

    public function test_public_validation_supports_batch_kode_and_reports_reversed_status(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_public_valid');
        Passport::actingAs($kasir);

        $tagihan1 = $this->makeTagihan(200000);
        $tagihan2 = $this->makeTagihan(300000);

        $payRes = $this->postJson('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan1->id, $tagihan2->id],
            'jumlah_bayar' => 500000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TUNAI,
            'unit_kas_id' => $this->unitKas->id,
        ]);
        $payRes->assertStatus(201);

        $batchKode = (string) $payRes->json('data.kuitansi.kode_transaksi');
        $row1Id = (int) $payRes->json('data.pembayarans.0.id');
        $row1Kode = (string) $payRes->json('data.pembayarans.0.kode_transaksi');

        // Kode batch (tanpa -1/-2) harus ditemukan dan menjumlahkan nominal seluruh baris batch
        $this->getJson('/api/v1/sikeu/pembayaran/validasi/'.rawurlencode($batchKode))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.is_valid', true)
            ->assertJsonPath('data.jumlah_bayar', 500000);

        // Batalkan baris pertama -> verifikasi publik tidak 404, melainkan is_valid = false
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$row1Id, [
            'alasan' => 'Salah input alokasi pembayaran batch',
        ])->assertOk();

        $this->getJson('/api/v1/sikeu/pembayaran/validasi/'.rawurlencode($row1Kode))
            ->assertOk()
            ->assertJsonPath('data.is_valid', false)
            ->assertJsonPath('data.status', Pembayaran::STATUS_REVERSED)
            ->assertJsonPath('data.alasan_batal', 'Salah input alokasi pembayaran batch');

        $this->getJson('/api/v1/sikeu/pembayaran/validasi/'.rawurlencode($batchKode))
            ->assertOk()
            ->assertJsonPath('data.is_valid', false)
            ->assertJsonPath('data.status', 'partial_reversed');

        // Kode acak yang memang tidak ada tetap 404
        $this->getJson('/api/v1/sikeu/pembayaran/validasi/TRX-TIDAK-ADA-999')
            ->assertStatus(404);
    }
}
