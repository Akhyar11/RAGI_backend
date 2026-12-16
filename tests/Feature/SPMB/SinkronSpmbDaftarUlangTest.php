<?php

namespace Tests\Feature\SPMB;

use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SinkronSpmbDaftarUlangTest extends TestCase
{
    use RefreshDatabase;

    public function test_sinkron_tidak_mengonversi_yang_daftar_ulangnya_belum_lunas(): void
    {
        // User pertama (id=1) dianggap superadmin.
        Passport::actingAs(User::factory()->create());

        $jalur = JalurMasuk::create(['kode' => 'REG', 'nama' => 'Reguler']);
        $gelombang = GelombangPenerimaan::create([
            'jalur_masuk_id' => $jalur->id, 'nama' => 'G1', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'status' => 'aktif',
        ]);
        $prodi = MasterProgramStudi::create(['kode_prodi' => 'TI01', 'nama' => 'TI', 'jenjang' => 'S1', 'is_active' => true]);
        $pendaftaran = PendaftaranCalonMhs::create([
            'gelombang_id' => $gelombang->id, 'user_id' => User::factory()->create()->id, 'program_studi_id' => $prodi->id,
            'no_pendaftaran' => 'REG-SYNC', 'nama_lengkap' => 'UJI', 'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);
        $this->assertGreaterThan(2000, $pendaftaran->angkatan);
        HasilSeleksi::create([
            'pendaftaran_id' => $pendaftaran->id, 'status' => 'lulus', 'status_daftar_ulang' => 'belum',
            'program_studi_diterima_id' => $prodi->id,
        ]);

        $this->postJson('/api/v1/siakad/mahasiswa/sync-from-spmb')->assertOk()->assertJsonPath('data.synced_count', 0);
        $this->assertSame(PendaftaranCalonMhs::STATUS_VERIFIED, $pendaftaran->fresh()->status);

        // Konversi manual tanpa paksa juga ditolak, termasuk saat belum ada tagihan daftar ulang.
        $pendaftaran->update(['status' => PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI]);
        $this->postJson("/api/spmb/pendaftaran/{$pendaftaran->id}/konversi-mahasiswa")
            ->assertStatus(422)->assertJsonValidationErrors('daftar_ulang');
    }
}
