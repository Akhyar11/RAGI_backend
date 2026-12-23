<?php

namespace Tests\Feature\SPMB;

use App\Models\Siakad\ProgramStudi;
use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SkVerifikasi;
use App\Models\User;
use App\Services\Spmb\SpmbSkVerifikasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpmbSkVerifikasiTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'nomor_sk' => '001/SK/2026', 'no_pendaftaran' => 'SPMB-1', 'nama' => 'BUDI', 'program_studi' => 'Informatika',
        'jenjang' => 'S1', 'hasil' => 'diterima', 'jalur' => 'Reguler', 'gelombang' => 'I',
        'tanggal_penetapan' => '23 Desember 2026', 'nama_penandatangan' => 'Rektor', 'jabatan_penandatangan' => 'Rektor',
    ];

    private function pendaftaran(): PendaftaranCalonMhs
    {
        $user = User::create(['username' => 'qr', 'email' => 'qr@test.com', 'password' => bcrypt('x'), 'is_active' => true]);

        $prodi = ProgramStudi::create(['kode_prodi' => 'S1-IF', 'nama' => 'Informatika', 'jenjang' => 'S1', 'is_active' => true]);

        return PendaftaranCalonMhs::create([
            'user_id' => $user->id, 'no_pendaftaran' => 'SPMB-1', 'nama_lengkap' => 'Budi', 'program_studi_id' => $prodi->id,
            'status' => PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI,
        ]);
    }

    private function terbitkan(PendaftaranCalonMhs $p, array $ubah = []): string
    {
        return basename(app(SpmbSkVerifikasiService::class)->urlUntuk($p, $ubah + self::SNAPSHOT));
    }

    public function test_qr_sah_menampilkan_data_dan_dipakai_ulang(): void
    {
        $p = $this->pendaftaran();
        $token = $this->terbitkan($p);

        $this->assertSame($token, $this->terbitkan($p, ['tanggal_penetapan' => '24 Desember 2026']));
        $this->assertSame(1, SkVerifikasi::count());
        $this->getJson("/api/v1/spmb/sk/validasi/{$token}")->assertOk()->assertJsonPath('data.nama', 'BUDI');
    }

    public function test_token_palsu_dan_data_yang_diubah_di_database_ditolak(): void
    {
        $token = $this->terbitkan($this->pendaftaran());

        $this->getJson('/api/v1/spmb/sk/validasi/'.str_repeat('a', 40))->assertNotFound();
        $this->getJson('/api/v1/spmb/sk/validasi/PRATINJAU')->assertNotFound();

        DB::table('spmb_sk_verifikasi')->update(['snapshot' => json_encode(['nama' => 'PALSU'] + self::SNAPSHOT)]);
        $this->getJson("/api/v1/spmb/sk/validasi/{$token}")->assertNotFound();
    }

    public function test_surat_pengganti_dan_status_batal_lulus_mencabut_qr(): void
    {
        $p = $this->pendaftaran();
        $lama = $this->terbitkan($p);
        $baru = $this->terbitkan($p, ['program_studi' => 'Akuntansi']);

        $this->getJson("/api/v1/spmb/sk/validasi/{$lama}")->assertNotFound();
        $this->getJson("/api/v1/spmb/sk/validasi/{$baru}")->assertOk();

        $this->assertDatabaseHas((new \App\Models\AuditLog)->getTable(), ['table_name' => 'spmb_sk_verifikasi', 'action' => 'update']);

        HasilSeleksi::create(['pendaftaran_id' => $p->id, 'status' => HasilSeleksi::STATUS_LULUS, 'program_studi_diterima_id' => $p->program_studi_id]);
        $p->update(['status' => PendaftaranCalonMhs::STATUS_GAGAL_ADMINISTRASI]);
        $this->getJson("/api/v1/spmb/sk/validasi/{$baru}")->assertNotFound();
    }
}
