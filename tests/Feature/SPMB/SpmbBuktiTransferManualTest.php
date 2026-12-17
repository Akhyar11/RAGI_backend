<?php

namespace Tests\Feature\SPMB;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\MasterBiaya;
use App\Models\Spmb\MasterBiayaItem;
use App\Models\Spmb\MasterKomponenBiaya;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SpmbKodeDiskon;
use App\Models\User;
use App\Services\Spmb\MasterBiayaService;
use App\Services\Spmb\SpmbKodeDiskonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SpmbBuktiTransferManualTest extends TestCase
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
        $this->admin = User::create(['username' => 'admin_bt', 'email' => 'bt@test.com', 'password' => bcrypt('x'), 'is_active' => true, 'is_verified' => true]);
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

    private function manualPayload(array $extra = []): array
    {
        $wni = \App\Models\System\MasterReferensi::firstOrCreate(['tipe' => 'kewarganegaraan', 'kode' => 'WNI'], ['nama' => 'Warga Negara Indonesia', 'is_active' => true]);

        return [
            'email' => 'manual@test.com', 'jalur_masuk_id' => $this->jalur->id, 'gelombang_id' => $this->gelombang->id,
            'program_studi_id' => $this->prodi->id, 'nama_lengkap' => 'CALON MANUAL', 'nik' => '3372010101010001',
            'kewarganegaraan_id' => $wni->id, 'tanggal_lahir' => '2005-01-01', 'tempat_lahir' => 'Solo',
            'status_sipil' => 'belum_menikah', 'no_hp' => '081234567890', 'alamat' => 'Jl. Contoh 1',
            'provinsi' => 'Jawa Tengah', 'kota_kabupaten' => 'Surakarta', 'kecamatan' => 'Banjarsari',
        ] + $extra;
    }

    public function test_akun_calon_manual_memakai_password_default_dari_konfigurasi(): void
    {
        \App\Models\Role::firstOrCreate(['slug' => 'calon_mhs'], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        config(['spmb.import.default_password' => 'sandi-env-uji']);
        \Laravel\Passport\Passport::actingAs($this->admin);

        $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload())
            ->assertStatus(201)->assertJsonPath('data.akun.password_sementara', 'sandi-env-uji');

        $akun = User::where('email', 'manual@test.com')->firstOrFail();
        $this->assertSame('manual', $akun->username); // mengikuti email yang diinput
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('sandi-env-uji', $akun->password));
    }

    public function test_manual_registration_with_proof_records_payment_in_sikeu(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \App\Models\Role::firstOrCreate(['slug' => 'calon_mhs'], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        \Laravel\Passport\Passport::actingAs($this->admin);

        // Bukti tanpa nominal ditolak.
        $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload(['bukti_transfer' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg')]))
            ->assertStatus(422)->assertJsonValidationErrors('nominal_bukti_transfer');

        $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload([
            'bukti_transfer' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg'),
            'nominal_bukti_transfer' => 300000,
        ]))->assertStatus(201);

        $pendaftaran = PendaftaranCalonMhs::sole();
        $this->assertSame('lunas', $pendaftaran->status_pembayaran);

        $tagihan = \App\Models\Sikeu\TagihanMahasiswa::where('calon_mahasiswa_id', $pendaftaran->id)->sole();
        $this->assertSame('lunas', $tagihan->status);
        $this->assertSame('300000.00', $tagihan->total_bayar);

        $pembayaran = \App\Models\Sikeu\Pembayaran::where('tagihan_id', $tagihan->id)->sole();
        $this->assertSame('LOKET_TRANSFER', $pembayaran->channel_bayar);
        $this->assertSame($this->admin->id, $pembayaran->diverifikasi_oleh);
        $this->assertStringContainsString('Input manual admin SPMB', $pembayaran->catatan);
        $this->assertStringContainsString($this->admin->username, $pembayaran->catatan);
        $this->assertDatabaseHas('sikeu_jurnal_umum', ['referensi_id' => $pembayaran->id]);

        $this->assertDatabaseHas('core_audit_logs', ['table_name' => 'sikeu_pembayaran', 'record_id' => $pembayaran->id, 'action' => 'create']);
        $this->assertDatabaseHas('core_audit_logs', ['table_name' => 'sikeu_tagihan_mahasiswa', 'record_id' => $tagihan->id, 'action' => 'update']);

        $bukti = $pendaftaran->buktiPembayaranManual()->sole();
        $this->assertSame('diterima', $bukti->status);
        $this->assertSame('300000.00', $bukti->nominal);
        $this->assertSame($this->admin->id, $bukti->diunggah_oleh);
        $this->assertSame($pembayaran->id, $bukti->pembayaran_id);
    }

    public function test_nominal_must_match_the_bill_exactly_after_discount_code(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \App\Models\Role::firstOrCreate(['slug' => 'calon_mhs'], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        \Laravel\Passport\Passport::actingAs($this->admin);
        $this->postJson('/api/spmb/master/kode-diskon', [
            'kode' => 'HEMAT', 'nama' => 'Hemat', 'is_active' => true,
            'items' => [['komponen_biaya_id' => $this->daftar->id, 'tipe_diskon' => 'persen', 'nilai' => 50, 'maksimum_potongan' => null]],
        ])->assertStatus(201);
        $bukti = fn () => \Illuminate\Http\UploadedFile::fake()->image('b.jpg');

        // Tagihan 300.000 dipotong kode 50% menjadi 150.000: nominal lain ditolak dan tidak ada yang tersimpan.
        foreach ([300000, 100000, 999999] as $salah) {
            $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload(['kode_diskon' => 'HEMAT', 'bukti_transfer' => $bukti(), 'nominal_bukti_transfer' => $salah]))
                ->assertStatus(422)->assertJsonValidationErrors('nominal');
        }
        $this->assertSame(0, PendaftaranCalonMhs::count());
        $this->assertSame(0, \App\Models\Sikeu\TagihanMahasiswa::count());
        $this->assertSame(0, \App\Models\Sikeu\Pembayaran::count());

        // Tanpa bukti, nominal tidak diminta.
        $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload(['kode_diskon' => 'HEMAT']))->assertStatus(201);
        $pendaftaran = PendaftaranCalonMhs::sole();

        $this->getJson("/api/spmb/pendaftaran/{$pendaftaran->id}")->assertOk()
            ->assertJsonPath('data.tagihan_pendaftaran.bersih', 150000)
            ->assertJsonPath('data.tagihan_pendaftaran.potongan', 150000)
            ->assertJsonPath('data.tagihan_pendaftaran.sudah_terbit', false);

        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer", ['bukti_transfer' => $bukti()])
            ->assertStatus(422)->assertJsonValidationErrors('nominal');
        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer", ['bukti_transfer' => $bukti(), 'nominal' => 100000])
            ->assertStatus(422)->assertJsonValidationErrors('nominal');
        $this->assertSame(0, $pendaftaran->buktiPembayaranManual()->count());
        $this->assertSame(0, \App\Models\Sikeu\TagihanMahasiswa::count());

        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer", ['bukti_transfer' => $bukti(), 'nominal' => 150000])
            ->assertStatus(201)->assertJsonPath('data.status', 'diterima');
        $this->assertSame('lunas', $pendaftaran->fresh()->status_pembayaran);
        $this->assertSame('150000.00', \App\Models\Sikeu\TagihanMahasiswa::sole()->total_bayar);

        // Sudah lunas: bukti tambahan ditolak.
        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer", ['bukti_transfer' => $bukti(), 'nominal' => 150000])
            ->assertStatus(400)->assertJsonPath('status', 'error');
    }

    public function test_legacy_pending_proof_can_be_accepted_later(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \App\Models\Role::firstOrCreate(['slug' => 'calon_mhs'], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        \Laravel\Passport\Passport::actingAs($this->admin);
        $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload())->assertStatus(201);
        $pendaftaran = PendaftaranCalonMhs::sole();
        $proof = $pendaftaran->buktiPembayaranManual()->create(['file_path' => 'x/y.jpg', 'original_name' => 'y.jpg', 'status' => 'menunggu_verifikasi', 'diunggah_oleh' => $this->admin->id]);

        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer/{$proof->id}/terima", [])->assertStatus(422)->assertJsonValidationErrors('nominal');
        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer/{$proof->id}/terima", ['nominal' => 250000])->assertStatus(422)->assertJsonValidationErrors('nominal');
        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer/{$proof->id}/terima", ['nominal' => 300000])
            ->assertOk()->assertJsonPath('data.status', 'diterima');
        $this->assertSame('lunas', $pendaftaran->fresh()->status_pembayaran);
        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/bukti-transfer/{$proof->id}/terima", ['nominal' => 300000])->assertStatus(400)->assertJsonPath('status', 'error');
    }

    public function test_discount_code_can_be_added_on_edit_only_while_empty(): void
    {
        \App\Models\Role::firstOrCreate(['slug' => 'calon_mhs'], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        \Laravel\Passport\Passport::actingAs($this->admin);
        foreach (['HEMAT', 'LAIN'] as $kode) {
            $this->postJson('/api/spmb/master/kode-diskon', [
                'kode' => $kode, 'nama' => $kode, 'is_active' => true,
                'items' => [['komponen_biaya_id' => $this->daftar->id, 'tipe_diskon' => 'persen', 'nilai' => 50, 'maksimum_potongan' => null]],
            ])->assertStatus(201);
        }
        $this->postJson('/api/spmb/pendaftaran/manual', $this->manualPayload())->assertStatus(201);
        $pendaftaran = PendaftaranCalonMhs::sole();
        $this->assertNull($pendaftaran->kode_diskon);

        $this->putJson("/api/spmb/pendaftaran/{$pendaftaran->id}", ['kode_diskon' => 'SALAH'])->assertStatus(422)->assertJsonValidationErrors('kode_diskon');
        $this->putJson("/api/spmb/pendaftaran/{$pendaftaran->id}", ['kode_diskon' => ' hemat '])->assertOk();
        $this->assertSame('HEMAT', $pendaftaran->fresh()->kode_diskon);
        $this->assertSame('150000.00', $pendaftaran->kodeDiskonUsage()->sole()->nominal_diskon);

        // Sudah terisi: tidak dapat diganti, kode yang sama tidak berpengaruh.
        $this->putJson("/api/spmb/pendaftaran/{$pendaftaran->id}", ['kode_diskon' => 'LAIN'])->assertStatus(422)->assertJsonValidationErrors('kode_diskon');
        $this->putJson("/api/spmb/pendaftaran/{$pendaftaran->id}", ['kode_diskon' => 'HEMAT'])->assertOk();
        $this->assertSame('HEMAT', $pendaftaran->fresh()->kode_diskon);
    }
}
