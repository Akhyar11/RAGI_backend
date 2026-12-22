<?php

namespace Tests\Feature\SPMB;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Spmb\TemplateSuratSpmb;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SpmbTemplateSuratTandaTanganTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** PNG 1x1 valid. */
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $role = Role::firstOrCreate(['slug' => 'admin_spmb'], ['name' => 'Admin SPMB', 'is_active' => true]);
        $permission = Permission::firstOrCreate(['slug' => 'spmb.manage'], ['name' => 'Kelola SPMB', 'module' => 'spmb', 'action' => 'update']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $this->admin = User::create(['username' => 'admin_ttd2', 'email' => 'ttd2@test.com', 'password' => bcrypt('x'), 'is_active' => true, 'is_verified' => true]);
        $this->admin->roles()->syncWithoutDetaching([$role->id]);
    }

    private function template(): TemplateSuratSpmb
    {
        return TemplateSuratSpmb::create([
            'kode' => 'SK_GAMBAR_'.uniqid(), 'nama' => 'Template Uji', 'jenis_surat' => 'sk_lulus',
            'hasil' => 'diterima', 'is_active' => false,
        ]);
    }

    private function payload(TemplateSuratSpmb $t, array $extra = []): array
    {
        return $extra + ['kode' => $t->kode, 'nama' => 'Template Uji', 'jenis_surat' => 'sk_lulus', 'is_active' => false];
    }

    public function test_simpan_tampil_di_detail_tapi_tidak_di_daftar_dan_bisa_dihapus(): void
    {
        $t = $this->template();
        Passport::actingAs($this->admin);

        $this->putJson("/api/spmb/template-surat/{$t->id}", $this->payload($t, ['tanda_tangan_gambar' => self::PNG]))
            ->assertStatus(200)->assertJsonPath('data.tanda_tangan_gambar', self::PNG);

        $this->getJson("/api/spmb/template-surat/{$t->id}")->assertJsonPath('data.tanda_tangan_gambar', self::PNG);

        $daftar = $this->getJson('/api/spmb/template-surat')->assertStatus(200);
        $this->assertStringNotContainsString('tanda_tangan_gambar', $daftar->getContent());

        // Tidak dikirim -> nilai lama tetap.
        $this->putJson("/api/spmb/template-surat/{$t->id}", $this->payload($t))->assertStatus(200);
        $this->assertSame(self::PNG, $t->fresh()->tanda_tangan_gambar);

        // null -> dihapus.
        $this->putJson("/api/spmb/template-surat/{$t->id}", $this->payload($t, ['tanda_tangan_gambar' => null]))
            ->assertStatus(200)->assertJsonPath('data.tanda_tangan_gambar', null);
        $this->assertNull($t->fresh()->tanda_tangan_gambar);
    }

    public function test_menolak_data_yang_bukan_png_valid(): void
    {
        $t = $this->template();
        Passport::actingAs($this->admin);

        foreach ([
            'data:image/jpeg;base64,AAAA',
            'data:image/png;base64,'.base64_encode('bukan gambar'),
            '<script>alert(1)</script>',
            ['x'],
            'data:image/png;base64,'.str_repeat('A', 300001),
        ] as $buruk) {
            $this->putJson("/api/spmb/template-surat/{$t->id}", $this->payload($t, ['tanda_tangan_gambar' => $buruk]))
                ->assertStatus(422)->assertJsonValidationErrors('tanda_tangan_gambar');
        }
    }

    public function test_pratinjau_pdf_tetap_berjalan_dengan_gambar_tanda_tangan(): void
    {
        $t = $this->template();
        $t->update(['tanda_tangan_gambar' => self::PNG]);
        Passport::actingAs($this->admin);

        $respons = $this->get("/api/spmb/template-surat/{$t->id}/preview")->assertStatus(200);
        $this->assertStringStartsWith('%PDF', $respons->getContent());
    }
}
