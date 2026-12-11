<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AuthProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengguna_mengubah_nama_username_dan_email_sendiri(): void
    {
        $user = User::factory()->create(['is_active' => true, 'email' => 'lama@example.test', 'email_verified_at' => now(), 'is_verified' => true]);
        Passport::actingAs($user);

        $this->putJson('/api/auth/profile', ['name' => 'Nama Baru', 'username' => 'nama.baru', 'email' => 'baru@example.test', 'phone' => '0812'])
            ->assertStatus(200)->assertJsonPath('data.name', 'Nama Baru');

        $fresh = $user->fresh();
        $this->assertSame('nama.baru', $fresh->username);
        $this->assertSame('baru@example.test', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        $this->assertFalse((bool) $fresh->is_verified);
    }

    public function test_email_tidak_berubah_tidak_mereset_verifikasi(): void
    {
        $user = User::factory()->create(['is_active' => true, 'email' => 'sama@example.test', 'email_verified_at' => now()]);
        Passport::actingAs($user);

        $this->putJson('/api/auth/profile', ['name' => 'X', 'username' => 'userx', 'email' => 'SAMA@example.test'])->assertStatus(200);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_username_dan_email_milik_orang_lain_ditolak_serta_wajib_login(): void
    {
        $lain = User::factory()->create(['is_active' => true, 'username' => 'dipakai', 'email' => 'dipakai@example.test']);
        $user = User::factory()->create(['is_active' => true]);
        Passport::actingAs($user);

        $this->putJson('/api/auth/profile', ['name' => 'X', 'username' => 'dipakai', 'email' => 'dipakai@example.test'])
            ->assertStatus(422)->assertJsonValidationErrors(['username', 'email']);
        $this->assertNotSame($lain->id, $user->id);
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->putJson('/api/auth/profile', ['name' => 'X', 'username' => 'userx', 'email' => 'x@example.test'])->assertStatus(401);
    }
}
