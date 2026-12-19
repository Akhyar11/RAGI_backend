<?php

namespace Tests\Feature\SPMB;

use App\Models\Siakad\ProgramStudi;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\MasterBiaya;
use App\Models\Spmb\MasterBiayaItem;
use App\Models\Spmb\MasterKomponenBiaya;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\TemplateSuratSpmb;
use App\Models\User;
use App\Services\Spmb\SpmbPendaftaranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class SpmbSkLampiranBiayaTest extends TestCase
{
    use RefreshDatabase;

    private ProgramStudi $prodi;

    private JalurMasuk $jalur;

    private PendaftaranCalonMhs $pendaftaran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'D3-FAR', 'nama' => 'Farmasi', 'jenjang' => 'D3', 'is_active' => true]);
        $this->jalur = JalurMasuk::create(['kode' => 'JA', 'nama' => 'Jalur A', 'is_active' => true]);
        $gelombang = GelombangPenerimaan::create(['nama' => 'G1', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'kuota_total' => 10, 'status' => 'aktif']);
        $gelombang->daftarJalur()->sync([$this->jalur->id]);

        $user = User::create(['username' => 'calon_lamp', 'email' => 'lamp@test.com', 'password' => bcrypt('x'), 'is_active' => true, 'is_verified' => true]);
        $this->pendaftaran = PendaftaranCalonMhs::create([
            'user_id' => $user->id, 'no_pendaftaran' => 'REG-LAMP-1', 'gelombang_id' => $gelombang->id,
            'jalur_masuk_id' => $this->jalur->id, 'program_studi_id' => $this->prodi->id,
            'nama_lengkap' => 'CALON LAMPIRAN', 'nomor_sk' => '001/DI/INDO/XII/2026', 'status' => PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI,
        ]);
        HasilSeleksi::create(['pendaftaran_id' => $this->pendaftaran->id, 'status' => HasilSeleksi::STATUS_LULUS, 'program_studi_diterima_id' => $this->prodi->id]);
    }

    private function isiMasterBiaya(): void
    {
        $biaya = MasterBiaya::create(['jalur_masuk_id' => $this->jalur->id, 'program_studi_id' => $this->prodi->id, 'is_active' => true]);
        $daftar = MasterKomponenBiaya::create(['kode' => 'DFT', 'nama' => 'Pendaftaran']);
        $gedung = MasterKomponenBiaya::create(['kode' => 'DPI', 'nama' => 'Uang Gedung']);
        $spp = MasterKomponenBiaya::create(['kode' => 'SPP', 'nama' => 'SPP Semester 1']);
        MasterBiayaItem::create(['master_biaya_id' => $biaya->id, 'komponen_biaya_id' => $daftar->id, 'nominal' => 300000, 'dibebankan_saat_pendaftaran' => true]);
        MasterBiayaItem::create(['master_biaya_id' => $biaya->id, 'komponen_biaya_id' => $gedung->id, 'nominal' => 5000000, 'dibebankan_saat_pendaftaran' => false]);
        MasterBiayaItem::create(['master_biaya_id' => $biaya->id, 'komponen_biaya_id' => $spp->id, 'nominal' => 3000000, 'dibebankan_saat_pendaftaran' => false]);
    }

    private function dataView(?TemplateSuratSpmb $template = null, ?PendaftaranCalonMhs $pendaftaran = null): array
    {
        $data = [];
        View::composer('spmb.sk-tanda-lulus', function ($view) use (&$data) {
            $data = $view->getData();
        });
        $template ??= TemplateSuratSpmb::create(['kode' => 'SK_'.uniqid(), 'nama' => 'T', 'jenis_surat' => 'sk_lulus', 'hasil' => 'diterima', 'is_active' => false]);
        app(SpmbPendaftaranService::class)->generateSkLulusPdf($pendaftaran ?? $this->pendaftaran, $template);

        return $data;
    }

    public function test_lampiran_2_memuat_komponen_daftar_ulang_dari_master_biaya_tanpa_biaya_pendaftaran(): void
    {
        $this->isiMasterBiaya();

        $lampiran = $this->dataView()['lampiranBiaya'];

        $this->assertSame(['Uang Gedung', 'SPP Semester 1'], array_column($lampiran['items'], 'nama'));
        $this->assertSame([5000000.0, 3000000.0], array_column($lampiran['items'], 'nominal'));
        $this->assertSame([0.0, 0.0], array_column($lampiran['items'], 'potongan'));
        $this->assertSame(8000000.0, $lampiran['total']);
        $this->assertSame(0.0, $lampiran['total_potongan']);
        $this->assertSame(8000000.0, $lampiran['total_bayar']);
        $this->assertFalse($lampiran['contoh']);
        $this->assertSame('Farmasi', $lampiran['prodi']);
        $this->assertSame('Jalur A', $lampiran['jalur']);
    }

    public function test_lampiran_tidak_dicetak_bila_master_biaya_belum_dikonfigurasi_atau_surat_ditolak(): void
    {
        $this->assertNull($this->dataView()['lampiranBiaya']);

        $this->isiMasterBiaya();
        $ditolak = TemplateSuratSpmb::create(['kode' => 'SK_TOLAK', 'nama' => 'Tolak', 'jenis_surat' => 'sk_lulus', 'hasil' => 'ditolak', 'is_active' => false]);
        $this->assertNull($this->dataView($ditolak)['lampiranBiaya']);
    }

    public function test_pratinjau_templat_memakai_baris_contoh(): void
    {
        $mock = new PendaftaranCalonMhs();
        $mock->id = 9999;
        $mock->no_pendaftaran = 'SPMB-0001';
        $mock->nama_lengkap = 'CONTOH';
        $mock->nomor_sk = 'PREVIEW-ARSIP';

        $lampiran = $this->dataView(null, $mock)['lampiranBiaya'];

        $this->assertTrue($lampiran['contoh']);
        $this->assertCount(1, $lampiran['items']);
        $this->assertSame(0.0, $lampiran['total']);
    }

    public function test_templat_tanpa_nomor_sk_menerbitkan_pdf_tanpa_nomor_arsip(): void
    {
        $this->pendaftaran->update(['nomor_sk' => null]);
        $template = TemplateSuratSpmb::create(['kode' => 'SK_TANPA_NO', 'nama' => 'Tanpa Nomor', 'jenis_surat' => 'sk_lulus', 'hasil' => 'diterima', 'is_active' => true, 'tampilkan_nomor_sk' => false]);

        $data = $this->dataView($template);

        $this->assertFalse($data['tampilkanNomor']);
        $this->assertSame('', $data['nomorSurat']);
        $this->assertTrue(app(SpmbPendaftaranService::class)->skMemakaiNomor($this->pendaftaran->fresh()) === false);

        $hasil = app(SpmbPendaftaranService::class)->terbitkanDanArsipkanSk($this->pendaftaran->fresh(), 1);
        $this->assertSame('diterbitkan', $hasil['status']);
        $this->assertNull($hasil['nomor_sk']);
        $this->assertNotEmpty($hasil['sk_file_path']);
        $this->assertDatabaseCount('core_arsip_request_nomor', 0);
    }

    public function test_templat_dengan_nomor_sk_tetap_menolak_bila_nomor_arsip_belum_ada(): void
    {
        $this->pendaftaran->update(['nomor_sk' => null]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->dataView();
    }

    public function test_lampiran_memuat_potongan_gelombang_dan_kode_diskon_sama_dengan_menu_daftar_ulang(): void
    {
        $this->isiMasterBiaya();
        // Diskon gelombang 10% hanya untuk komponen yang berlaku_diskon (Uang Gedung).
        MasterBiayaItem::query()->whereHas('komponenBiaya', fn ($q) => $q->where('kode', 'DPI'))->update(['berlaku_diskon' => true]);
        $this->pendaftaran->gelombangPenerimaan->update(['potongan_biaya_daftar_ulang' => 10]);
        // Kode diskon nominal Rp 500.000 untuk SPP.
        $spp = MasterKomponenBiaya::where('kode', 'SPP')->firstOrFail();
        $kode = \App\Models\Spmb\SpmbKodeDiskon::create(['kode' => 'HEMAT', 'nama' => 'Hemat', 'is_active' => true]);
        \App\Models\Spmb\SpmbKodeDiskonPenggunaan::create([
            'kode_diskon_id' => $kode->id, 'pendaftaran_id' => $this->pendaftaran->id, 'kode_diskon' => 'HEMAT',
            'subtotal_komponen' => 3000000, 'nominal_diskon' => 500000, 'digunakan_at' => now(),
            'aturan' => [['komponen_biaya_id' => $spp->id, 'nama' => 'SPP Semester 1', 'tipe_diskon' => 'nominal', 'nilai' => 500000, 'maksimum_potongan' => null]],
        ]);

        $lampiran = $this->dataView()['lampiranBiaya'];

        $this->assertSame([500000.0, 500000.0], array_column($lampiran['items'], 'potongan'));
        $this->assertSame([4500000.0, 2500000.0], array_column($lampiran['items'], 'bersih'));
        $this->assertSame(1000000.0, $lampiran['total_potongan']);
        $this->assertSame(7000000.0, $lampiran['total_bayar']);
        $this->assertStringContainsString('Diskon Gelombang 10%', $lampiran['items'][0]['sumber_potongan'][0]['keterangan']);
        $this->assertStringContainsString('Kode diskon HEMAT', $lampiran['items'][1]['sumber_potongan'][0]['keterangan']);

        // Angka sama persis dengan rincian menu Daftar Ulang.
        $rincian = app(\App\Services\Spmb\SpmbDaftarUlangBiayaService::class);
        $hitung = $rincian->susun($this->pendaftaran->fresh(), null, false);
        $this->assertSame($lampiran['total_bayar'], $rincian->rincian($hitung['details'], $hitung['potongan'])['total_bayar']);
    }

    public function test_tahun_akademik_surat_naik_satu_tahun_dari_yang_aktif_tanpa_ganjil_genap(): void
    {
        $service = app(SpmbPendaftaranService::class);
        $ta = \App\Models\Siakad\TahunAkademik::create(['kode' => '20261', 'nama' => '2026/2027 Ganjil', 'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true]);

        $this->assertSame('2027/2028', $service->tahunAkademikPenerimaan());
        $this->assertSame('2027/2028', $this->dataView()['tahunAkademik']);

        // Otomatis maju bila tahun akademik aktif di SIAKAD berganti (Genap tahun yang sama tidak mengubah hasil).
        $ta->update(['is_active' => false]);
        \App\Models\Siakad\TahunAkademik::create(['kode' => '20272', 'nama' => '2027/2028 Genap', 'tahun_mulai' => 2027, 'tahun_selesai' => 2028, 'is_active' => true]);
        $this->assertSame('2028/2029', $service->tahunAkademikPenerimaan());
    }

    public function test_lampiran_memuat_komponen_daftar_ulang_bernominal_nol_tetapi_tagihan_tidak(): void
    {
        $this->isiMasterBiaya();
        $biaya = MasterBiaya::where('jalur_masuk_id', $this->jalur->id)->firstOrFail();
        $gratis = MasterKomponenBiaya::create(['kode' => 'DPI2', 'nama' => 'DPI Gratis']);
        MasterBiayaItem::create(['master_biaya_id' => $biaya->id, 'komponen_biaya_id' => $gratis->id, 'nominal' => 0, 'dibebankan_saat_pendaftaran' => false]);

        $lampiran = $this->dataView()['lampiranBiaya'];
        $this->assertContains('DPI Gratis', array_column($lampiran['items'], 'nama'));
        $this->assertSame(8000000.0, $lampiran['total']);

        // Tagihan (menu Daftar Ulang) tetap hanya memuat komponen bernominal > 0.
        $tagihan = app(\App\Services\Spmb\SpmbDaftarUlangBiayaService::class)->susun($this->pendaftaran->fresh(), null, false)['details'];
        $this->assertNotContains('DPI Gratis', array_column($tagihan, 'keterangan'));
    }

    public function test_jalur_masuk_pada_surat_dan_lampiran_mengikuti_jalur_pendaftar_bukan_reguler(): void
    {
        $kip = JalurMasuk::create(['kode' => 'KIPK', 'nama' => 'BEASISWA KIP K', 'is_active' => true]);
        $this->pendaftaran->update(['jalur_masuk_id' => $kip->id]);
        $this->jalur = $kip; // master biaya dibuat untuk jalur pendaftar
        $this->isiMasterBiaya();

        $data = $this->dataView(null, $this->pendaftaran->fresh());

        $this->assertSame('BEASISWA KIP K', $data['jalurNama']);
        $this->assertSame('BEASISWA KIP K', $data['lampiranBiaya']['jalur']);
    }
}
