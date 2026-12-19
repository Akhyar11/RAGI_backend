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

        $this->assertSame([
            ['nama' => 'Uang Gedung', 'nominal' => 5000000.0],
            ['nama' => 'SPP Semester 1', 'nominal' => 3000000.0],
        ], $lampiran['items']);
        $this->assertSame(8000000.0, $lampiran['total']);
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
}
