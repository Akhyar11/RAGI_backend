<?php

namespace Tests\Feature\SPMB;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\KeputusanMassal;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class KeputusanMassalTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/spmb/pendaftaran/keputusan-massal';

    private GelombangPenerimaan $gelombang;
    private MasterProgramStudi $prodi;
    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        // User pertama (id=1) dianggap superadmin.
        Passport::actingAs(User::factory()->create());

        $jalur = JalurMasuk::create(['kode' => 'REG', 'nama' => 'Reguler']);
        $this->gelombang = GelombangPenerimaan::create([
            'jalur_masuk_id' => $jalur->id, 'nama' => 'G1', 'tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'status' => 'aktif',
        ]);
        $this->prodi = MasterProgramStudi::create(['kode_prodi' => 'TI01', 'nama' => 'TI', 'jenjang' => 'S1', 'is_active' => true]);
    }

    private function pendaftar(string $status): PendaftaranCalonMhs
    {
        $this->urut++;

        return PendaftaranCalonMhs::create([
            'gelombang_id' => $this->gelombang->id, 'user_id' => User::factory()->create()->id, 'program_studi_id' => $this->prodi->id,
            'no_pendaftaran' => 'REG-' . $this->urut, 'nama_lengkap' => 'UJI ' . $this->urut, 'status' => $status,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);
    }

    public function test_lulus_administrasi_massal_melaporkan_hasil_per_pendaftar(): void
    {
        $submitted = $this->pendaftar(PendaftaranCalonMhs::STATUS_SUBMITTED);
        $draf = $this->pendaftar(PendaftaranCalonMhs::STATUS_DRAFT);
        $mahasiswa = $this->pendaftar(PendaftaranCalonMhs::STATUS_MAHASISWA_BARU);

        $respons = $this->postJson(self::URL, [
            'aksi' => 'lulus_administrasi', 'ids' => [$submitted->id, $draf->id, $mahasiswa->id], 'catatan' => 'Berkas lengkap',
        ])->assertStatus(201);

        $paket = KeputusanMassal::findOrFail($respons->json('data.id'));
        $this->assertSame('selesai', $paket->status); // antrean sinkron saat tes
        $this->assertSame([1, 2, 0], [$paket->berhasil, $paket->dilewati, $paket->gagal]);
        $this->assertSame(PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI, $submitted->fresh()->status);
        $this->assertSame('Berkas lengkap', $submitted->fresh()->catatan_verifikasi);
        $this->assertSame(PendaftaranCalonMhs::STATUS_DRAFT, $draf->fresh()->status);
        $this->assertSame(PendaftaranCalonMhs::STATUS_MAHASISWA_BARU, $mahasiswa->fresh()->status);

        $this->getJson(self::URL . '/' . $paket->id)->assertOk()
            ->assertJsonPath('data.diproses', 3)
            ->assertJsonPath('data.hasil.1.hasil', 'dilewati')
            ->assertJsonPath('data.hasil.1.pesan', 'Pendaftaran masih draf');
    }

    public function test_lulus_seleksi_massal_memakai_prodi_pilihan_pertama(): void
    {
        $pendaftar = $this->pendaftar(PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI);

        $this->postJson(self::URL, ['aksi' => 'lulus_seleksi', 'ids' => [$pendaftar->id]])->assertStatus(201);

        $hasil = HasilSeleksi::where('pendaftaran_id', $pendaftar->id)->firstOrFail();
        $this->assertSame('lulus', $hasil->status);
        $this->assertSame($this->prodi->id, (int) $hasil->program_studi_diterima_id);
    }

    public function test_konversi_massal_menolak_yang_daftar_ulangnya_belum_lunas(): void
    {
        $pendaftar = $this->pendaftar(PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI);
        HasilSeleksi::create([
            'pendaftaran_id' => $pendaftar->id, 'status' => 'lulus', 'status_daftar_ulang' => 'belum',
            'program_studi_diterima_id' => $this->prodi->id,
        ]);

        $respons = $this->postJson(self::URL, ['aksi' => 'konversi', 'ids' => [$pendaftar->id]])->assertStatus(201);

        $paket = KeputusanMassal::findOrFail($respons->json('data.id'));
        $this->assertSame(1, $paket->gagal);
        $this->assertStringContainsString('Daftar ulang belum lunas', $paket->hasil[0]['pesan']);
        $this->assertSame(PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI, $pendaftar->fresh()->status);
    }

    public function test_seleksi_membutuhkan_izin_seleksi_dan_paket_milik_orang_lain_tertutup(): void
    {
        $manage = Permission::firstOrCreate(['slug' => 'spmb.manage'], ['name' => 'Kelola SPMB', 'module' => 'spmb', 'action' => 'update']);
        $role = Role::firstOrCreate(['slug' => 'admin-spmb'], ['name' => 'Admin SPMB', 'is_active' => true]);
        $role->permissions()->syncWithoutDetaching([$manage->id]);
        $admin = User::factory()->create();
        $admin->roles()->sync([$role->id]);
        $pendaftar = $this->pendaftar(PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI);

        Passport::actingAs($admin);
        $this->postJson(self::URL, ['aksi' => 'lulus_seleksi', 'ids' => [$pendaftar->id]])->assertForbidden();
        $paket = $this->postJson(self::URL, ['aksi' => 'gagal_administrasi', 'ids' => [$pendaftar->id]])->assertStatus(201)->json('data.id');

        Passport::actingAs(User::factory()->create());
        $this->getJson(self::URL . '/' . $paket)->assertForbidden();
    }

    public function test_validasi_aksi_dan_ids(): void
    {
        $this->postJson(self::URL, ['aksi' => 'hapus', 'ids' => []])->assertStatus(422)->assertJsonValidationErrors(['aksi', 'ids']);
    }

    public function test_paket_aktif_memblokir_paket_baru_kecuali_sudah_macet(): void
    {
        $pendaftar = $this->pendaftar(PendaftaranCalonMhs::STATUS_SUBMITTED);
        $paket = KeputusanMassal::create([
            'user_id' => auth('api')->id() ?? User::first()->id, 'aksi' => 'lulus_administrasi', 'status' => 'berjalan',
            'total' => 1, 'pendaftaran_ids' => [$pendaftar->id],
        ]);

        $this->postJson(self::URL, ['aksi' => 'lulus_administrasi', 'ids' => [$pendaftar->id]])->assertStatus(400);

        KeputusanMassal::whereKey($paket->id)->update(['updated_at' => now()->subHour()]);
        $this->postJson(self::URL, ['aksi' => 'lulus_administrasi', 'ids' => [$pendaftar->id]])->assertStatus(201);
    }
}
