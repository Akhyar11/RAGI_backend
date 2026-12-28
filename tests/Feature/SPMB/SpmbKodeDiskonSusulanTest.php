<?php

namespace Tests\Feature\SPMB;

use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\PaymentCheckout;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\MasterBiaya;
use App\Models\Spmb\MasterKomponenBiaya;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SpmbKodeDiskon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SpmbKodeDiskonSusulanTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_applies_code_to_unpaid_bill_once(): void
    {
        [$application, $bill] = $this->issuedBill();
        $url = "/api/spmb/pendaftaran/{$application->id}/kode-diskon";

        $this->postJson($url, ['kode_diskon' => 'susulan'])->assertOk()
            ->assertJsonPath('data.nominal_diskon', 100000)
            ->assertJsonPath('data.sisa_tagihan', 200000);

        $this->assertEquals(100000, (float) $bill->fresh()->total_potongan);
        $this->assertEquals(200000, (float) $bill->fresh()->virtualAccount->nominal);
        $this->assertDatabaseHas('spmb_kode_diskon_penggunaan', ['pendaftaran_id' => $application->id, 'tagihan_id' => $bill->id]);
        $this->postJson($url, ['kode_diskon' => 'SUSULAN'])->assertStatus(400);
    }

    public function test_rejected_when_bill_is_paid_or_has_active_checkout(): void
    {
        [$application, $bill] = $this->issuedBill();
        $url = "/api/spmb/pendaftaran/{$application->id}/kode-diskon";

        $bill->update(['total_bayar' => 1000, 'status' => 'sebagian']);
        $this->postJson($url, ['kode_diskon' => 'SUSULAN'])->assertStatus(400)->assertJsonPath('status', 'error');

        $bill->update(['total_bayar' => 0, 'status' => 'belum_bayar']);
        $gateway = PaymentGatewayConfig::create([
            'gateway_name' => PaymentGatewayConfig::MIDTRANS, 'server_key' => 'uji', 'client_key' => 'uji',
            'environment' => 'sandbox', 'is_active' => true,
        ]);
        PaymentCheckout::create([
            'tagihan_id' => $bill->id, 'payment_gateway_config_id' => $gateway->id, 'gateway_name' => 'midtrans', 'environment' => 'sandbox', 'order_id' => 'UJI-1',
            'amount' => 300000, 'status' => 'pending', 'expires_at' => now()->addDay(),
        ]);
        $this->postJson($url, ['kode_diskon' => 'SUSULAN'])->assertStatus(400)->assertJsonPath('status', 'error');

        $this->assertEquals(0, (float) $bill->fresh()->total_potongan);
        $this->assertDatabaseCount('spmb_kode_diskon_penggunaan', 0);
    }

    public function test_applicant_cancels_unpaid_bill_and_can_issue_again(): void
    {
        [$application, $bill] = $this->issuedBill();
        $this->postJson("/api/spmb/pendaftaran/{$application->id}/kode-diskon", ['kode_diskon' => 'SUSULAN'])->assertOk();
        Passport::actingAs($application->user);

        $this->postJson('/api/spmb/pendaftaran/batalkan-tagihan')->assertOk();

        $this->assertDatabaseMissing('sikeu_tagihan_mahasiswa', ['id' => $bill->id]);
        $this->assertDatabaseCount('spmb_kode_diskon_penggunaan', 0);
        $this->postJson('/api/spmb/pendaftaran/terbitkan-tagihan', ['kode_diskon' => 'SUSULAN'])->assertSuccessful();
        $this->assertDatabaseCount('spmb_kode_diskon_penggunaan', 1);
    }

    public function test_applicant_cannot_cancel_paid_bill(): void
    {
        [$application, $bill] = $this->issuedBill();
        $bill->update(['total_bayar' => 1000, 'status' => 'sebagian']);
        Passport::actingAs($application->user);

        $this->postJson('/api/spmb/pendaftaran/batalkan-tagihan')->assertStatus(400)->assertJsonPath('status', 'error');
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', ['id' => $bill->id]);
    }

    /** @return array{0:PendaftaranCalonMhs,1:TagihanMahasiswa} */
    private function issuedBill(): array
    {
        Notification::fake();
        Http::preventStrayRequests();

        $admin = User::factory()->create(); // id 1 diperlakukan sebagai superadmin
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['slug' => Role::SLUG_CALON_MAHASISWA], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        $user->roles()->sync([$role->id]);

        $jalur = JalurMasuk::create(['kode' => 'JA', 'nama' => 'Jalur A', 'is_active' => true]);
        $prodi = ProgramStudi::create(['kode_prodi' => 'D3-FAR', 'nama' => 'Farmasi', 'jenjang' => 'D3', 'is_active' => true]);
        $gelombang = GelombangPenerimaan::create(['nama' => 'G1', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'kuota_total' => 10, 'status' => 'aktif']);
        $gelombang->daftarJalur()->sync([$jalur->id]);
        $application = PendaftaranCalonMhs::create([
            'user_id' => $user->id, 'gelombang_id' => $gelombang->id, 'jalur_masuk_id' => $jalur->id, 'program_studi_id' => $prodi->id,
            'no_pendaftaran' => 'PG-SUSUL', 'nama_lengkap' => 'CALON SUSULAN', 'email' => $user->email,
            'status' => PendaftaranCalonMhs::STATUS_DRAFT, 'status_pembayaran' => 'belum_bayar',
        ]);

        $komponen = MasterKomponenBiaya::create(['kode' => 'DFT', 'nama' => 'Pendaftaran']);
        $master = MasterBiaya::create(['jalur_masuk_id' => $jalur->id, 'program_studi_id' => $prodi->id, 'is_active' => true]);
        $master->items()->create(['komponen_biaya_id' => $komponen->id, 'nominal' => 300000, 'dibebankan_saat_pendaftaran' => true]);
        $code = SpmbKodeDiskon::create(['kode' => 'SUSULAN', 'nama' => 'Susulan', 'is_active' => true]);
        $code->items()->create(['komponen_biaya_id' => $komponen->id, 'tipe_diskon' => 'nominal', 'nilai' => 100000]);

        Passport::actingAs($user);
        $this->postJson('/api/spmb/pendaftaran/terbitkan-tagihan')->assertSuccessful();
        Passport::actingAs($admin);

        return [$application, TagihanMahasiswa::spmbStage($application->id)->firstOrFail()];
    }
}
