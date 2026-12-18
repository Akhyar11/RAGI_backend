<?php

namespace Tests\Feature\SPMB;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\Jabatan;
use App\Models\Simpeg\JabatanFungsionalAkademik;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\RiwayatJabatan;
use App\Models\Spmb\TemplateSuratSpmb;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SpmbTemplateSuratPenandatanganTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $role = Role::firstOrCreate(['slug' => 'admin_spmb'], ['name' => 'Admin SPMB', 'is_active' => true]);
        $permission = Permission::firstOrCreate(['slug' => 'spmb.manage'], ['name' => 'Kelola SPMB', 'module' => 'spmb', 'action' => 'update']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $this->admin = User::create(['username' => 'admin_ttd', 'email' => 'ttd@test.com', 'password' => bcrypt('x'), 'is_active' => true, 'is_verified' => true]);
        $this->admin->roles()->syncWithoutDetaching([$role->id]);
    }

    private function pegawai(array $extra = []): Pegawai
    {
        static $urut = 0;
        $urut++;

        return Pegawai::create($extra + [
            'nama_lengkap' => 'Budi Santoso',
            'nik' => '33710123456700'.str_pad((string) $urut, 2, '0', STR_PAD_LEFT),
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);
    }

    private function template(array $extra = []): TemplateSuratSpmb
    {
        return TemplateSuratSpmb::create($extra + [
            'kode' => 'SK_TTD_'.uniqid(),
            'nama' => 'Template Uji',
            'jenis_surat' => 'sk_lulus',
            'hasil' => 'diterima',
            'is_active' => false,
        ]);
    }

    public function test_opsi_pegawai_hanya_aktif_bisa_dicari_dan_tanpa_data_pribadi(): void
    {
        $this->pegawai(['nama_lengkap' => 'Budi Santoso', 'gelar_depan' => 'Dr.', 'gelar_belakang' => 'M.Kom.', 'nip' => '198501012010121001']);
        $this->pegawai(['nama_lengkap' => 'Citra Dewi', 'nidn' => '0611108801']);
        $this->pegawai(['nama_lengkap' => 'Budi Pensiun', 'status' => 'pensiun']);

        Passport::actingAs($this->admin);
        $semua = $this->getJson('/api/spmb/template-surat-pegawai-opsi')->assertStatus(200)->json('data');
        $this->assertCount(2, $semua);

        $cari = $this->getJson('/api/spmb/template-surat-pegawai-opsi?search=Budi')->assertStatus(200)->json('data');
        $this->assertCount(1, $cari);
        $this->assertSame('Dr. Budi Santoso, M.Kom.', $cari[0]['nama']);
        $this->assertSame('198501012010121001', $cari[0]['nomor_induk']);
        $this->assertEqualsCanonicalizing(['id', 'nama', 'jabatan', 'nomor_induk'], array_keys($cari[0]));

        // Dosen tanpa NIP memakai NIDN.
        $nidn = $this->getJson('/api/spmb/template-surat-pegawai-opsi?search=0611')->json('data');
        $this->assertSame('0611108801', $nidn[0]['nomor_induk']);
    }

    public function test_opsi_pegawai_menolak_pengguna_tanpa_izin(): void
    {
        $tanpaIzin = User::create(['username' => 'biasa', 'email' => 'biasa@test.com', 'password' => bcrypt('x'), 'is_active' => true, 'is_verified' => true]);
        Passport::actingAs($tanpaIzin);

        $this->getJson('/api/spmb/template-surat-pegawai-opsi')->assertStatus(403);
    }

    public function test_jabatan_diambil_dari_simpeg_struktural_aktif_lalu_fungsional(): void
    {
        $jafung = JabatanFungsionalAkademik::create(['nama' => 'Lektor', 'golongan' => 'lektor']);
        $pegawai = $this->pegawai(['jabatan_fungsional_id' => $jafung->id]);

        $this->assertSame('Lektor', $pegawai->jabatanUntukSurat());

        $lama = Jabatan::create(['nama' => 'Kaprodi', 'tipe' => 'struktural']);
        $baru = Jabatan::create(['nama' => 'Direktur', 'tipe' => 'struktural']);
        RiwayatJabatan::create(['pegawai_id' => $pegawai->id, 'jabatan_id' => $lama->id, 'mulai_jabatan' => '2020-01-01', 'selesai_jabatan' => '2023-12-31', 'is_active' => false]);
        RiwayatJabatan::create(['pegawai_id' => $pegawai->id, 'jabatan_id' => $baru->id, 'mulai_jabatan' => '2024-01-01', 'is_active' => true]);

        $this->assertSame('Direktur', $pegawai->fresh()->jabatanUntukSurat());
        $this->assertNull($this->pegawai()->jabatanUntukSurat());
    }

    public function test_template_menyimpan_penandatangan_dan_respons_hanya_berisi_ringkasan(): void
    {
        $pegawai = $this->pegawai(['gelar_depan' => 'Dr.', 'nip' => '198501012010121001']);
        $template = $this->template();

        Passport::actingAs($this->admin);
        $respons = $this->putJson("/api/spmb/template-surat/{$template->id}", [
            'kode' => $template->kode, 'nama' => 'Template Uji', 'jenis_surat' => 'sk_lulus', 'is_active' => false,
            'penandatangan_pegawai_id' => $pegawai->id,
        ])->assertStatus(200);

        $respons->assertJsonPath('data.penandatangan_pegawai_id', $pegawai->id)
            ->assertJsonPath('data.penandatangan.nama', 'Dr. Budi Santoso')
            ->assertJsonPath('data.penandatangan.nomor_induk', '198501012010121001');
        $this->assertArrayNotHasKey('penandatangan_pegawai', $respons->json('data'));
        $this->assertStringNotContainsString($pegawai->nik, $respons->getContent());

        $this->getJson("/api/spmb/template-surat/{$template->id}")
            ->assertStatus(200)->assertJsonPath('data.penandatangan.nama', 'Dr. Budi Santoso');
    }

    public function test_penandatangan_pegawai_tidak_aktif_atau_tidak_ada_ditolak(): void
    {
        $pensiun = $this->pegawai(['status' => 'pensiun']);
        $template = $this->template();
        $payload = ['kode' => $template->kode, 'nama' => 'T', 'jenis_surat' => 'sk_lulus', 'is_active' => false];

        Passport::actingAs($this->admin);
        $this->putJson("/api/spmb/template-surat/{$template->id}", $payload + ['penandatangan_pegawai_id' => $pensiun->id])
            ->assertStatus(422)->assertJsonValidationErrors('penandatangan_pegawai_id');
        $this->putJson("/api/spmb/template-surat/{$template->id}", $payload + ['penandatangan_pegawai_id' => 999999])
            ->assertStatus(422)->assertJsonValidationErrors('penandatangan_pegawai_id');
    }

    public function test_pratinjau_pdf_memakai_data_pegawai_dan_templat_lama_tetap_berjalan(): void
    {
        Passport::actingAs($this->admin);

        $data = [];
        \Illuminate\Support\Facades\View::composer('spmb.sk-tanda-lulus', function ($view) use (&$data) {
            $data = $view->getData();
        });

        $lama = $this->template(['nama_penandatangan' => 'Panitia Lama', 'jabatan_penandatangan' => 'Ketua Lama', 'nip_penandatangan' => '1']);
        $this->get("/api/spmb/template-surat/{$lama->id}/preview")->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(['Panitia Lama', 'Ketua Lama', '1'], [$data['namaPenandatangan'], $data['jabatanPenandatangan'], $data['nipPenandatangan']]);

        $jafung = JabatanFungsionalAkademik::create(['nama' => 'Lektor Kepala', 'golongan' => 'lektor_kepala']);
        $pegawai = $this->pegawai(['gelar_depan' => 'Prof.', 'nidn' => '0611108801', 'jabatan_fungsional_id' => $jafung->id]);
        $baru = $this->template(['nama_penandatangan' => 'Teks Lama', 'penandatangan_pegawai_id' => $pegawai->id]);
        $this->get("/api/spmb/template-surat/{$baru->id}/preview")->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
        // Data pegawai SIMPEG menggantikan teks manual; dosen tanpa NIP memakai NIDN; jabatan dari SIMPEG.
        $this->assertSame(['Prof. Budi Santoso', 'Lektor Kepala', '0611108801'], [$data['namaPenandatangan'], $data['jabatanPenandatangan'], $data['nipPenandatangan']]);
    }
}
