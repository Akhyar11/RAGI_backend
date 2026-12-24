<?php

namespace Tests\Feature\SPMB;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\MasterBiaya;
use App\Models\Spmb\MasterBiayaItem;
use App\Models\Spmb\MasterKomponenBiaya;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SpmbKodeDiskon;
use App\Models\User;
use App\Services\Spmb\MasterBiayaService;
use App\Services\Spmb\SpmbBillingService;
use App\Services\Spmb\SpmbKodeDiskonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SpmbKodeDiskonKomponenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private JalurMasuk $jalur;

    private ProgramStudi $prodi;

    private GelombangPenerimaan $gelombang;

    private MasterKomponenBiaya $daftar;

    private MasterKomponenBiaya $gedung;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $role = Role::firstOrCreate(['slug' => 'admin_spmb'], ['name' => 'Admin SPMB', 'is_active' => true]);
        $permission = Permission::firstOrCreate(['slug' => 'spmb.manage'], ['name' => 'Kelola SPMB', 'module' => 'spmb', 'action' => 'update']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $this->admin = User::create(['username' => 'admin_kd', 'email' => 'kd@test.com', 'password' => bcrypt('x'), 'is_active' => true, 'is_verified' => true]);
        $this->admin->roles()->syncWithoutDetaching([$role->id]);

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'D3-FAR', 'nama' => 'Farmasi', 'jenjang' => 'D3', 'is_active' => true]);
        $this->jalur = JalurMasuk::create(['kode' => 'JA', 'nama' => 'Jalur A', 'is_active' => true]);
        // Gelombang dipetakan lewat tabel penghubung (kolom lama jalur_masuk_id kosong).
        $this->gelombang = GelombangPenerimaan::create(['nama' => 'G1', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'kuota_total' => 10, 'status' => 'aktif']);
        $this->gelombang->daftarJalur()->sync([$this->jalur->id]);

        $this->daftar = MasterKomponenBiaya::create(['kode' => 'DFT', 'nama' => 'Pendaftaran']);
        $this->gedung = MasterKomponenBiaya::create(['kode' => 'DPI', 'nama' => 'Uang Gedung']);
        $biaya = MasterBiaya::create(['jalur_masuk_id' => $this->jalur->id, 'program_studi_id' => $this->prodi->id, 'is_active' => true]);
        MasterBiayaItem::create(['master_biaya_id' => $biaya->id, 'komponen_biaya_id' => $this->daftar->id, 'nominal' => 300000, 'dibebankan_saat_pendaftaran' => true]);
        MasterBiayaItem::create(['master_biaya_id' => $biaya->id, 'komponen_biaya_id' => $this->gedung->id, 'nominal' => 5000000, 'dibebankan_saat_pendaftaran' => false]);
    }

    private function createCode(array $items, string $kode = 'HEMAT')
    {
        return $this->actingAs($this->admin, 'api')->postJson('/api/spmb/master/kode-diskon', [
            'kode' => $kode, 'nama' => 'Hemat', 'is_active' => true, 'items' => $items,
        ]);
    }

    private function rule(MasterKomponenBiaya $komponen, string $tipe, float $nilai, ?float $maks = null): array
    {
        return ['komponen_biaya_id' => $komponen->id, 'tipe_diskon' => $tipe, 'nilai' => $nilai, 'maksimum_potongan' => $maks];
    }

    public function test_rules_are_applied_per_component_for_registration_and_daftar_ulang(): void
    {
        $this->createCode([$this->rule($this->daftar, 'persen', 50), $this->rule($this->gedung, 'nominal', 1000000)])
            ->assertStatus(201)->assertJsonCount(2, 'data.items');

        $service = app(SpmbKodeDiskonService::class);
        $preview = $service->preview('HEMAT', $this->jalur->id, $this->prodi->id, $this->gelombang->id);
        $this->assertSame(150000.0, $preview['nominal_diskon']);
        $this->assertSame(1000000.0, $preview['nominal_diskon_daftar_ulang']);

        $pendaftaran = new PendaftaranCalonMhs([
            'user_id' => $this->admin->id, 'gelombang_id' => $this->gelombang->id, 'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id, 'no_pendaftaran' => 'REG-KD', 'nama_lengkap' => 'UJI',
            'status' => 'draft', 'status_pembayaran' => 'belum_bayar', 'sumber_pendaftaran' => 'online',
        ]);
        $pendaftaran->asal_lulusan = 'sekolah';
        $pendaftaran->save();

        $biaya = app(MasterBiayaService::class);
        $registration = $biaya->buildDetailTagihan($this->jalur->id, $this->prodi->id, true);
        $usage = $service->applyToRegistration($pendaftaran, 'HEMAT', $registration);
        $this->assertSame('150000.00', $usage->nominal_diskon);
        $this->assertSame([$this->daftar->id], array_column($service->toTagihanPotongan($usage, $registration), 'komponen_biaya_id'));

        // Perubahan master setelah klaim tidak mengubah hak pendaftar.
        SpmbKodeDiskon::first()->items()->delete();
        $later = $biaya->buildDetailTagihan($this->jalur->id, $this->prodi->id, false);
        $potongan = $service->daftarUlangPotongan($pendaftaran, $later);
        $this->assertSame([1000000.0], array_column($potongan, 'nominal_potongan'));
        // Potongan lain pada komponen yang sama membatasi sisa yang dapat dipotong.
        $capped = $service->daftarUlangPotongan($pendaftaran, $later, [['komponen_biaya_id' => $this->gedung->id, 'nominal_potongan' => 4500000]]);
        $this->assertSame([500000.0], array_column($capped, 'nominal_potongan'));
    }

    public function test_daftar_ulang_estimate_stacks_wave_discount_before_code(): void
    {
        $this->gelombang->update(['potongan_biaya_daftar_ulang' => 90]);
        MasterBiayaItem::where('komponen_biaya_id', $this->gedung->id)->update(['berlaku_diskon' => true]);
        $this->createCode([$this->rule($this->gedung, 'nominal', 1000000)])->assertStatus(201);

        $preview = app(SpmbKodeDiskonService::class)->preview('HEMAT', $this->jalur->id, $this->prodi->id, $this->gelombang->id);
        $this->assertSame(500000.0, $preview['nominal_diskon_daftar_ulang']);

        $this->getJson("/api/spmb/biaya-pendaftaran?jalur_masuk_id={$this->jalur->id}&program_studi_id={$this->prodi->id}&gelombang_id={$this->gelombang->id}")
            ->assertOk()->assertJsonPath('data.potongan_gelombang_daftar_ulang', 4500000);
    }

    public function test_endpoint_biaya_pendaftaran_menyertakan_biaya_admin_h2h(): void
    {
        $gateway = PaymentGatewayConfig::updateOrCreate(
            ['gateway_name' => PaymentGatewayConfig::H2H],
            ['va_fee' => 2500, 'vat_percent' => 11, 'charge_fee_to_payer' => true, 'environment' => 'sandbox', 'is_active' => true, 'is_default' => true],
        );
        $url = "/api/spmb/biaya-pendaftaran?jalur_masuk_id={$this->jalur->id}&program_studi_id={$this->prodi->id}";
        $this->getJson($url)->assertOk()->assertJsonPath('data.biaya_admin', 2775)->assertJsonPath('data.total_pendaftaran', 300000);

        $gateway->update(['charge_fee_to_payer' => false]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.biaya_admin', 0);
    }

    public function test_biaya_admin_midtrans_sama_antara_perkiraan_dan_invoice(): void
    {
        $gateway = PaymentGatewayConfig::updateOrCreate(
            ['gateway_name' => PaymentGatewayConfig::MIDTRANS],
            ['va_fee' => 4000, 'vat_percent' => 11, 'charge_fee_to_payer' => true, 'environment' => 'sandbox', 'is_active' => true, 'is_default' => true],
        );
        $this->getJson("/api/spmb/biaya-pendaftaran?jalur_masuk_id={$this->jalur->id}&program_studi_id={$this->prodi->id}")
            ->assertOk()->assertJsonPath('data.biaya_admin', 4440)->assertJsonPath('data.biaya_admin_tetap', 4440);

        $calon = new PendaftaranCalonMhs([
            'user_id' => $this->admin->id, 'gelombang_id' => $this->gelombang->id, 'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id, 'no_pendaftaran' => 'REG-FEE', 'nama_lengkap' => 'UJI',
            'status' => 'draft', 'status_pembayaran' => 'belum_bayar', 'sumber_pendaftaran' => 'online',
        ]);
        $calon->asal_lulusan = 'sekolah';
        $calon->save();
        $this->actingAs($this->admin, 'api');
        $issued = app(SpmbBillingService::class)->issue([
            'calon_mahasiswa_id' => $calon->id, 'tipe_referensi' => 'spmb_pendaftaran', 'source_system' => 'SPMB',
            'master_biaya_tipe' => \App\Models\Sikeu\MasterBiaya::TIPE_SPMB_ADM, 'requires_approval' => false,
            'details' => app(MasterBiayaService::class)->buildDetailBebanPendaftaran($this->jalur->id, $this->prodi->id),
        ]);

        $this->assertSame($gateway->id, $issued['tagihan']->payment_gateway_config_id);
        $this->assertSame(4440.0, $issued['tagihan_list'][0]['biaya_admin_termasuk']);
        $this->assertSame(304440.0, (float) $issued['tagihan']->total_tagihan);
    }

    public function test_maximum_and_target_total_are_respected(): void
    {
        $this->createCode([$this->rule($this->daftar, 'total_tetap', 100000), $this->rule($this->gedung, 'persen', 50, 750000)])->assertStatus(201);

        $preview = app(SpmbKodeDiskonService::class)->preview('HEMAT', $this->jalur->id, $this->prodi->id, $this->gelombang->id);

        $this->assertSame(200000.0, $preview['nominal_diskon']);
        $this->assertSame(750000.0, $preview['nominal_diskon_daftar_ulang']);
    }

    public function test_invalid_rules_are_rejected_and_unrelated_component_cannot_be_used(): void
    {
        $this->createCode([])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->createCode([$this->rule($this->daftar, 'persen', 120)])->assertStatus(422)->assertJsonValidationErrors('items.0.nilai');
        $this->createCode([$this->rule($this->daftar, 'nominal', 1), $this->rule($this->daftar, 'nominal', 2)])->assertStatus(422);

        $lain = MasterKomponenBiaya::create(['kode' => 'LAB', 'nama' => 'Lab']);
        $this->createCode([$this->rule($lain, 'nominal', 1000)])->assertStatus(201);

        $this->expectException(ValidationException::class);
        app(SpmbKodeDiskonService::class)->preview('HEMAT', $this->jalur->id, $this->prodi->id, $this->gelombang->id);
    }

    public function test_list_filters_by_component_and_type(): void
    {
        $this->createCode([$this->rule($this->daftar, 'persen', 10)], 'A')->assertStatus(201);
        $this->createCode([$this->rule($this->gedung, 'nominal', 10)], 'B')->assertStatus(201);
        $codes = fn (string $query) => collect($this->getJson('/api/spmb/master/kode-diskon?'.$query)->assertOk()->json('data'))->pluck('kode')->all();

        $this->assertSame(['B'], $codes('komponen_biaya_id='.$this->gedung->id));
        $this->assertSame(['A'], $codes('tipe_diskon=persen'));
        $this->assertSame([], $codes('tipe_diskon=persen&komponen_biaya_id='.$this->gedung->id));
    }

    public function test_code_can_be_limited_to_program_studi_like_jalur(): void
    {
        $lain = ProgramStudi::create(['kode_prodi' => 'D3-X', 'nama' => 'Lain', 'jenjang' => 'D3', 'is_active' => true]);
        $payload = ['kode' => 'PRODI', 'nama' => 'Prodi', 'is_active' => true, 'items' => [$this->rule($this->daftar, 'persen', 50)]];
        $id = $this->actingAs($this->admin, 'api')->postJson('/api/spmb/master/kode-diskon', $payload + ['program_studi_ids' => [$lain->id]])
            ->assertStatus(201)->assertJsonPath('data.program_studi.0.id', $lain->id)->json('data.id');
        $preview = fn () => app(SpmbKodeDiskonService::class)->preview('PRODI', $this->jalur->id, $this->prodi->id, $this->gelombang->id);

        try {
            $preview();
            $this->fail('Kode untuk prodi lain seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('program studi', $e->errors()['kode_diskon'][0]);
        }

        // Array kosong = semua prodi.
        $this->putJson('/api/spmb/master/kode-diskon/'.$id, $payload + ['program_studi_ids' => []])
            ->assertOk()->assertJsonPath('data.program_studi', []);
        $this->assertSame(150000.0, $preview()['nominal_diskon']);
    }

    public function test_manual_registration_claims_the_code_and_keeps_it_for_later_bills(): void
    {
        \App\Models\Role::firstOrCreate(['slug' => 'calon_mhs'], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        $wni = \App\Models\System\MasterReferensi::create(['tipe' => 'kewarganegaraan', 'kode' => 'WNI', 'nama' => 'Warga Negara Indonesia', 'is_active' => true]);
        $this->createCode([$this->rule($this->daftar, 'persen', 50), $this->rule($this->gedung, 'nominal', 1000000)])->assertStatus(201);
        $payload = [
            'email' => 'manual@test.com', 'jalur_masuk_id' => $this->jalur->id, 'gelombang_id' => $this->gelombang->id,
            'program_studi_id' => $this->prodi->id, 'nama_lengkap' => 'CALON MANUAL', 'nik' => '3372010101010001',
            'kewarganegaraan_id' => $wni->id, 'tanggal_lahir' => '2005-01-01', 'tempat_lahir' => 'Solo',
            'status_sipil' => 'belum_menikah', 'no_hp' => '081234567890', 'alamat' => 'Jl. Contoh 1',
            'provinsi' => 'Jawa Tengah', 'kota_kabupaten' => 'Surakarta', 'kecamatan' => 'Banjarsari',
        ];

        // Kode tidak dikenal: tidak ada akun maupun pendaftaran yang tersimpan.
        $this->postJson('/api/spmb/pendaftaran/manual', $payload + ['kode_diskon' => 'SALAH'])
            ->assertStatus(422)->assertJsonValidationErrors('kode_diskon');
        $this->assertDatabaseCount('spmb_pendaftaran_calon_mhs', 0);
        $this->assertDatabaseMissing('core_users', ['email' => 'manual@test.com']);

        $this->postJson('/api/spmb/pendaftaran/manual', $payload + ['kode_diskon' => ' hemat '])
            ->assertStatus(201)->assertJsonPath('data.pendaftaran.kode_diskon_usage.nominal_diskon', '150000.00');

        $pendaftaran = PendaftaranCalonMhs::sole();
        $service = app(SpmbKodeDiskonService::class);
        $later = app(MasterBiayaService::class)->buildDetailTagihan($this->jalur->id, $this->prodi->id, false);
        $this->assertSame('HEMAT', $pendaftaran->kode_diskon);
        $this->assertSame([1000000.0], array_column($service->daftarUlangPotongan($pendaftaran, $later), 'nominal_potongan'));

        // Mahasiswa hasil input manual membuat tagihan daftar ulang sendiri seperti biasa.
        $gateway = \App\Models\Sikeu\PaymentGatewayConfig::create([
            'gateway_name' => \App\Models\Sikeu\PaymentGatewayConfig::MIDTRANS, 'server_key' => 'uji', 'client_key' => 'uji',
            'environment' => 'sandbox', 'is_active' => true,
        ]);
        $this->gedung->update(['payment_gateway_config_id' => $gateway->id]);
        \App\Models\Spmb\HasilSeleksi::create(['pendaftaran_id' => $pendaftaran->id, 'status' => 'lulus', 'status_daftar_ulang' => 'belum']);
        \Laravel\Passport\Passport::actingAs($pendaftaran->user);

        $this->getJson("/api/spmb/daftar-ulang/{$pendaftaran->id}/rincian")->assertOk()->assertJsonPath('data.total_potongan', 1000000);
        $this->postJson("/api/spmb/daftar-ulang/{$pendaftaran->id}/generate-tagihan")->assertOk();
        $tagihan = \App\Models\Sikeu\TagihanMahasiswa::where('calon_mahasiswa_id', $pendaftaran->id)->sole();
        $this->assertSame(5000000.0, (float) $tagihan->total_tagihan);
        $this->assertSame(1000000.0, (float) $tagihan->total_potongan);
    }
}
