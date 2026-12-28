<?php

namespace Tests\Feature\SPMB;

use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SpmbUnduhSkCalonTest extends TestCase
{
    use RefreshDatabase;

    public function test_applicant_passes_menu_check_only_for_own_sk(): void
    {
        User::factory()->create(); // id 1 diperlakukan sebagai superadmin
        $role = Role::firstOrCreate(['slug' => Role::SLUG_CALON_MAHASISWA], ['name' => 'Calon Mahasiswa', 'is_active' => true]);
        $prodi = ProgramStudi::create(['kode_prodi' => 'D3-FAR', 'nama' => 'Farmasi', 'jenjang' => 'D3', 'is_active' => true]);
        [$own, $other] = collect([1, 2])->map(function (int $i) use ($role, $prodi) {
            $user = User::factory()->create();
            $user->roles()->sync([$role->id]);

            return PendaftaranCalonMhs::create([
                'user_id' => $user->id, 'program_studi_id' => $prodi->id, 'no_pendaftaran' => "PG-SK-{$i}", 'nama_lengkap' => "CALON {$i}", 'email' => $user->email,
                'status' => PendaftaranCalonMhs::STATUS_DRAFT, 'status_pembayaran' => 'belum_bayar',
            ]);
        })->all();
        Passport::actingAs($own->user);

        // Belum lulus: ditolak controller (400), bukan pemeriksaan menu (403).
        $this->getJson("/api/spmb/pendaftaran/{$own->id}/sk-lulus")->assertStatus(400);
        $this->getJson("/api/spmb/pendaftaran/{$other->id}/sk-lulus")->assertStatus(403)
            ->assertJsonMissing(['message' => 'Unauthorized access. Menu ini belum diaktifkan untuk role Anda di database.']);
    }
}
