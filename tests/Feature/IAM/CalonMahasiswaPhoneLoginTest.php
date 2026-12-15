<?php

namespace Tests\Feature\IAM;

use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CalonMahasiswaPhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    private function calon(string $username, string $noHp): User
    {
        $this->setUpPassport();
        $prodi = \App\Models\Siakad\ProgramStudi::firstOrCreate(['kode_prodi' => 'D3-FAR'], ['nama' => 'Farmasi', 'jenjang' => 'D3', 'is_active' => true]);
        $gelombang = \App\Models\Spmb\GelombangPenerimaan::firstOrCreate(['nama' => 'G1'], ['tanggal_buka' => '01-01', 'tanggal_tutup' => '12-31', 'kuota_total' => 10, 'status' => 'aktif']);
        $user = User::factory()->create(['username' => $username, 'email' => $username.'@test.com', 'password' => Hash::make('Secret123!')]);
        $pendaftaran = new PendaftaranCalonMhs([
            'user_id' => $user->id, 'program_studi_id' => $prodi->id, 'gelombang_id' => $gelombang->id, 'no_pendaftaran' => 'REG-'.$username, 'nama_lengkap' => strtoupper($username),
            'status' => 'draft', 'status_pembayaran' => 'belum_bayar', 'no_hp' => $noHp,
        ]);
        $pendaftaran->asal_lulusan = 'sekolah';
        $pendaftaran->save();

        return $user;
    }

    private function login(string $identifier, string $password = 'Secret123!')
    {
        return $this->postJson('/api/auth/login', ['identifier' => $identifier, 'password' => $password]);
    }

    public function test_calon_can_login_with_phone_in_any_common_format(): void
    {
        $user = $this->calon('calon1', '0812-3456-7890');

        foreach (['081234567890', '+62 812-3456-7890', '6281234567890', '0812 3456 7890'] as $identifier) {
            $this->login($identifier)->assertOk()->assertJsonPath('data.id', $user->id);
        }
    }

    public function test_phone_login_still_requires_correct_password_and_known_number(): void
    {
        $this->calon('calon1', '081234567890');

        $this->login('081234567890', 'Salah123!')->assertStatus(422);
        $this->login('081299999999')->assertStatus(422);
        $this->login('12345')->assertStatus(422);
    }

    public function test_shared_phone_number_does_not_log_into_any_account(): void
    {
        $this->calon('kakak', '081234567890');
        $this->calon('adik', '081234567890');

        $this->login('081234567890')->assertStatus(422);
        $this->login('kakak@test.com')->assertOk();
    }
}
