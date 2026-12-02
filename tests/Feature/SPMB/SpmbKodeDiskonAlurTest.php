<?php

namespace Tests\Feature\SPMB;

use App\Events\Spmb\MahasiswaDiterima;
use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\MasterBiaya;
use App\Models\Spmb\MasterKomponenBiaya;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SpmbKodeDiskon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** Alur kode diskon sebagai calon mahasiswa: cek kode, invoice pendaftaran, lalu daftar ulang. */
class SpmbKodeDiskonAlurTest extends TestCase
{
    use RefreshDatabase;

    public function test_applicant_uses_component_discount_from_registration_until_daftar_ulang(): void
    {
        Notification::fake();
        Event::fake([MahasiswaDiterima::class]);
        Http::preventStrayRequests();

        User::factory()->create(); // id 1 diperlakukan sebagai superadmin
        $user = User::factory()->create();
        // Hanya role calon mahasiswa, tanpa izin tambahan.
        $role = Role::firstOrCreate(['slug' => Role::SLUG_CALON_MAHASISWA], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        $user->roles()->sync([$role->id]);

        $jalur = JalurMasuk::create(['kode' => 'JA', 'nama' => 'Jalur A', 'is_active' => true]);
        $prodi = ProgramStudi::create(['kode_prodi' => 'D3-FAR', 'nama' => 'Farmasi', 'jenjang' => 'D3', 'is_active' => true]);
        $gelombang = GelombangPenerimaan::create(['nama' => 'G1', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'kuota_total' => 10, 'status' => 'aktif']);
        $gelombang->daftarJalur()->sync([$jalur->id]);
        $application = PendaftaranCalonMhs::create([
            'user_id' => $user->id, 'gelombang_id' => $gelombang->id, 'jalur_masuk_id' => $jalur->id, 'program_studi_id' => $prodi->id,
            'no_pendaftaran' => 'PG-ALUR', 'nama_lengkap' => 'CALON ALUR', 'email' => $user->email,
            'status' => PendaftaranCalonMhs::STATUS_DRAFT, 'status_pembayaran' => 'belum_bayar',
        ]);

        $gateway = PaymentGatewayConfig::create([
            'gateway_name' => PaymentGatewayConfig::MIDTRANS, 'server_key' => 'uji', 'client_key' => 'uji',
            'environment' => 'sandbox', 'is_active' => true,
        ]);
        $daftar = MasterKomponenBiaya::create(['kode' => 'DFT', 'nama' => 'Pendaftaran', 'payment_gateway_config_id' => $gateway->id]);
        $gedung = MasterKomponenBiaya::create(['kode' => 'DPI', 'nama' => 'Uang Gedung', 'payment_gateway_config_id' => $gateway->id]);
        $master = MasterBiaya::create(['jalur_masuk_id' => $jalur->id, 'program_studi_id' => $prodi->id, 'is_active' => true]);
        $master->items()->create(['komponen_biaya_id' => $daftar->id, 'nominal' => 300000, 'dibebankan_saat_pendaftaran' => true]);
        $master->items()->create(['komponen_biaya_id' => $gedung->id, 'nominal' => 5000000, 'dibebankan_saat_pendaftaran' => false]);

        $kode = SpmbKodeDiskon::create(['kode' => 'HEMAT', 'nama' => 'Hemat', 'is_active' => true]);
        $kode->items()->create(['komponen_biaya_id' => $daftar->id, 'tipe_diskon' => 'persen', 'nilai' => 50]);
        $kode->items()->create(['komponen_biaya_id' => $gedung->id, 'tipe_diskon' => 'nominal', 'nilai' => 1000000]);

        Passport::actingAs($user);

        $this->postJson('/api/spmb/kode-diskon/validate', [
            'kode' => 'hemat', 'jalur_masuk_id' => $jalur->id, 'program_studi_id' => $prodi->id, 'gelombang_id' => $gelombang->id,
        ])->assertOk()
            ->assertJsonPath('data.nominal_diskon', 150000)
            ->assertJsonPath('data.nominal_diskon_daftar_ulang', 1000000);

        $this->postJson('/api/spmb/pendaftaran/terbitkan-tagihan', ['kode_diskon' => 'HEMAT'])->assertCreated();
        $registration = TagihanMahasiswa::where('calon_mahasiswa_id', $application->id)->sole();
        $this->assertSame(300000.0, (float) $registration->total_tagihan);
        $this->assertSame(150000.0, (float) $registration->total_potongan);

        HasilSeleksi::create(['pendaftaran_id' => $application->id, 'status' => 'lulus', 'status_daftar_ulang' => 'belum']);
        // Pratinjau tidak membuat tagihan dan angkanya sama dengan tagihan yang diterbitkan.
        $this->getJson("/api/spmb/daftar-ulang/{$application->id}/rincian")->assertOk()
            ->assertJsonPath('data.total_biaya', 5000000)
            ->assertJsonPath('data.total_potongan', 1000000)
            ->assertJsonPath('data.total_bayar', 4000000)
            ->assertJsonPath('data.items.0.sumber_potongan.0.keterangan', 'Kode diskon HEMAT — Uang Gedung');
        $this->assertSame(1, TagihanMahasiswa::where('calon_mahasiswa_id', $application->id)->count());

        $this->postJson("/api/spmb/daftar-ulang/{$application->id}/generate-tagihan")->assertOk();
        $this->postJson("/api/spmb/daftar-ulang/{$application->id}/generate-tagihan")->assertOk();

        $daftarUlang = TagihanMahasiswa::where('calon_mahasiswa_id', $application->id)
            ->where('tipe_referensi', TagihanMahasiswa::TIPE_SPMB_DAFTAR_ULANG)->sole();
        $this->assertSame(5000000.0, (float) $daftarUlang->total_tagihan);
        $this->assertSame(1000000.0, (float) $daftarUlang->total_potongan);
    }
}
