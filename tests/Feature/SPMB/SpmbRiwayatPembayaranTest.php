<?php

namespace Tests\Feature\SPMB;

use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SpmbRiwayatPembayaranTest extends TestCase
{
    use RefreshDatabase;

    public function test_riwayat_hanya_memuat_transaksi_milik_akun_sendiri(): void
    {
        $this->setUpPassport();
        $prodi = ProgramStudi::create(['kode_prodi' => 'RWY', 'nama' => 'Riwayat', 'jenjang' => 'D3']);
        $gelombang = GelombangPenerimaan::create(['nama' => 'G', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'status' => 'aktif']);
        $akun = [];
        foreach (['A', 'B'] as $kode) {
            $user = User::factory()->create();
            $calon = PendaftaranCalonMhs::create([
                'user_id' => $user->id, 'gelombang_id' => $gelombang->id, 'program_studi_id' => $prodi->id,
                'no_pendaftaran' => 'RWY-'.$kode, 'nama_lengkap' => $kode, 'status' => 'draft', 'status_pembayaran' => 'belum_bayar',
            ]);
            $tagihan = TagihanMahasiswa::create([
                'calon_mahasiswa_id' => $calon->id, 'source_system' => 'SPMB', 'tipe_referensi' => TagihanMahasiswa::TIPE_SPMB_DAFTAR_ULANG,
                'tahun_akademik_id' => 1, 'nomor_tagihan' => 'INV-RWY-'.$kode, 'total_tagihan' => 5000000, 'total_potongan' => 0,
                'total_denda' => 0, 'total_bayar' => 2000000, 'status' => 'sebagian', 'jatuh_tempo' => '2027-01-31',
            ]);
            Pembayaran::create([
                'tagihan_id' => $tagihan->id, 'kode_transaksi' => 'TRX-RWY-'.$kode, 'jumlah_bayar' => 2000000,
                'waktu_bayar' => now(), 'channel_bayar' => 'VA', 'status' => 'success',
            ]);
            $akun[$kode] = $user;
        }

        $this->getJson('/api/spmb/pembayaran/riwayat')->assertUnauthorized();
        User::factory()->create(); // hindari akun id pertama yang dianggap superadmin
        Passport::actingAs(User::factory()->create());
        $this->getJson('/api/spmb/pembayaran/riwayat')->assertForbidden();

        Passport::actingAs($akun['A']);
        $this->getJson('/api/spmb/pembayaran/riwayat?sort_by=abc')->assertUnprocessable();
        $this->getJson('/api/spmb/pembayaran/riwayat')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kode_transaksi', 'TRX-RWY-A')
            ->assertJsonPath('data.0.tahap', 'daftar_ulang')
            ->assertJsonPath('data.0.status_label', 'Berhasil');
        $this->getJson('/api/spmb/pembayaran/riwayat?search=RWY-B')->assertOk()->assertJsonCount(0, 'data');

        // Parameter kosong memakai default, bukan error 500.
        $this->getJson('/api/spmb/pembayaran/riwayat?per_page=&page=&sort_by=&sort_order=')
            ->assertOk()->assertJsonPath('meta.per_page', 15)->assertJsonCount(1, 'data');
        $this->getJson('/api/spmb/pembayaran/riwayat?tahap=daftar_ulang&status=success&metode=va&nominal_min=2000000&nominal_max=2000000')
            ->assertOk()->assertJsonCount(1, 'data');
        foreach (['tahap=pendaftaran', 'status=expired', 'nominal_min=2000001', 'tanggal_sampai=2000-01-01'] as $filter) {
            $this->getJson('/api/spmb/pembayaran/riwayat?'.$filter)->assertOk()->assertJsonCount(0, 'data');
        }
    }
}
