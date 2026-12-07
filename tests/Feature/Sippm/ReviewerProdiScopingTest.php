<?php

namespace Tests\Feature\Sippm;

use App\Models\Menu;
use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\RubrikIndikator;
use App\Models\Sippm\SippmAdminProdi;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewerProdiScopingTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $dosenHotel;
    protected User $adminHotel;
    protected User $adminKuliner;
    protected Pegawai $pegawaiDosen;
    protected ProgramStudi $prodiHotel;
    protected ProgramStudi $prodiKuliner;
    protected PeriodeHibah $periode;
    protected SkemaKegiatan $skemaPenelitian;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\SIPPM\SippmMasterSeeder::class);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $adminProdiRole = Role::where('slug', 'admin_sippm_prodi')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();

        $this->prodiHotel = ProgramStudi::create([
            'kode_prodi' => 'HTL-D3',
            'nama' => 'Perhotelan',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);

        $this->prodiKuliner = ProgramStudi::create([
            'kode_prodi' => 'KUL-D3',
            'nama' => 'Seni Kuliner',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);

        $this->adminLppm = User::factory()->create([
            'username' => 'lppm_global',
            'email' => 'lppm_global@test.ac.id',
        ]);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->dosenHotel = User::factory()->create([
            'username' => 'dosen_hotel',
            'email' => 'dosen_hotel@test.ac.id',
        ]);
        $this->dosenHotel->roles()->attach($dosenRole);
        $this->pegawaiDosen = Pegawai::create([
            'user_id' => $this->dosenHotel->id,
            'nip' => '199202022021011001',
            'nama_lengkap' => 'Dosen Perhotelan M.Par',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->adminHotel = User::factory()->create([
            'username' => 'admin_sippm_hotel',
            'email' => 'admin_hotel@test.ac.id',
        ]);
        $this->adminHotel->roles()->attach($adminProdiRole);

        $this->adminKuliner = User::factory()->create([
            'username' => 'admin_sippm_kuliner',
            'email' => 'admin_kuliner@test.ac.id',
        ]);
        $this->adminKuliner->roles()->attach($adminProdiRole);

        SippmAdminProdi::create([
            'user_id' => $this->adminHotel->id,
            'program_studi_id' => $this->prodiHotel->id,
            'jabatan' => 'Admin SIPPM D3 Perhotelan',
            'is_active' => true,
            'assigned_by' => $this->adminLppm->id,
        ]);

        SippmAdminProdi::create([
            'user_id' => $this->adminKuliner->id,
            'program_studi_id' => $this->prodiKuliner->id,
            'jabatan' => 'Admin SIPPM D3 Seni Kuliner',
            'is_active' => true,
            'assigned_by' => $this->adminLppm->id,
        ]);

        $this->periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026/2027',
            'nama_gelombang' => 'Gelombang 1 2026',
            'tgl_buka_proposal' => now()->subDays(5)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(30)->toDateString(),
            'is_active' => true,
        ]);

        $this->skemaPenelitian = SkemaKegiatan::create([
            'kode' => 'SKM-TEST-01',
            'nama' => 'Penelitian Terapan',
            'tipe' => 'penelitian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 30000000,
            'is_active' => true,
        ]);

        RubrikIndikator::create([
            'tipe_reviewer' => 'kaprodi',
            'nama_indikator' => 'Kebaruan & Kesesuaian Roadmap Prodi',
            'bobot' => 100,
            'skor_minimal_default' => 80,
            'is_active' => true,
        ]);
    }

    public function test_submitted_proposal_automatically_appears_in_matching_prodi_evaluasi_reviewer_only(): void
    {
        $createRes = $this->actingAs($this->dosenHotel, 'api')
            ->post('/api/sippm/proposal', [
                'periode_id' => $this->periode->id,
                'skema_id' => $this->skemaPenelitian->id,
                'ketua_pegawai_id' => $this->pegawaiDosen->id,
                'program_studi_id' => $this->prodiHotel->id,
                'jenis_kegiatan' => 'penelitian',
                'judul' => 'Optimalisasi Layanan Room Division D3 Perhotelan',
                'abstrak' => 'Penelitian terapan kualitas layanan perhotelan.',
                'rumpun_ilmu' => 'Pariwisata & Perhotelan',
                'target_tkt' => 4,
                'anggaran_diajukan' => 12000000,
                'status' => 'diajukan',
                'file_proposal' => UploadedFile::fake()->create('proposal_hotel.pdf', 200, 'application/pdf'),
            ]);

        $createRes->assertStatus(201);
        $proposalId = $createRes->json('data.id');
        $this->assertEquals('diajukan', $createRes->json('data.status'));
        $this->assertEquals($this->prodiHotel->id, $createRes->json('data.program_studi_id'));

        // Proposal untuk prodi lain (Seni Kuliner)
        ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skemaPenelitian->id,
            'ketua_pegawai_id' => $this->pegawaiDosen->id,
            'program_studi_id' => $this->prodiKuliner->id,
            'kode_proposal' => 'PROP-KUL-001',
            'jenis_kegiatan' => 'pengabdian',
            'judul' => 'Pelatihan Higienitas Dapur Seni Kuliner',
            'abstrak' => 'Pengabdian masyarakat bidang kuliner.',
            'rumpun_ilmu' => 'Tata Boga',
            'target_tkt' => 3,
            'anggaran_diajukan' => 8000000,
            'file_proposal' => 'dokumen_proposal_usulan.pdf',
            'status' => 'diajukan',
        ]);

        // Admin SIPPM Prodi D3 Perhotelan hanya melihat proposal Perhotelan
        $hotelView = $this->actingAs($this->adminHotel, 'api')
            ->getJson('/api/sippm/reviewer/proposals?stage=tahap1');
        $hotelView->assertStatus(200)
            ->assertJsonPath('is_prodi_scoped', true);
        $this->assertCount(1, $hotelView->json('data'));
        $this->assertEquals($proposalId, $hotelView->json('data.0.id'));

        // Admin SIPPM Prodi Seni Kuliner tidak melihat proposal Perhotelan
        $kulinerView = $this->actingAs($this->adminKuliner, 'api')
            ->getJson('/api/sippm/reviewer/proposals?stage=tahap1');
        $kulinerView->assertStatus(200);
        $this->assertCount(1, $kulinerView->json('data'));
        $this->assertEquals($this->prodiKuliner->id, $kulinerView->json('data.0.program_studi_id'));

        // Global Admin LPPM melihat semua prodi
        $lppmView = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/reviewer/proposals?stage=tahap1');
        $lppmView->assertStatus(200)
            ->assertJsonPath('is_prodi_scoped', false);
        $this->assertCount(2, $lppmView->json('data'));

        // Admin Kuliner tidak boleh mengevaluasi proposal Perhotelan (403)
        $forbiddenEval = $this->actingAs($this->adminKuliner, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$proposalId}/evaluate", [
                'stage' => 'kaprodi',
                'scores' => [],
                'catatan' => 'Coba akses lintas prodi',
            ]);
        $forbiddenEval->assertStatus(403);

        // Admin Perhotelan boleh mengevaluasi proposal Perhotelan dan memindahkan ke tahap 2
        $rubrikId = RubrikIndikator::where('tipe_reviewer', 'kaprodi')->value('id');
        $okEval = $this->actingAs($this->adminHotel, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$proposalId}/evaluate", [
                'stage' => 'kaprodi',
                'scores' => [$rubrikId => 88],
                'catatan' => 'Layak dilanjutkan ke LPPM.',
            ]);
        $okEval->assertStatus(200)
            ->assertJsonPath('data.next_status', 'disetujui_kaprodi');
    }

    public function test_admin_lppm_can_crud_sippm_admin_prodi_and_syncs_role(): void
    {
        $newDosen = User::factory()->create(['username' => 'kandidat_prodi']);
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();
        $newDosen->roles()->attach($dosenRole);

        $storeRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/admin-prodi', [
                'user_id' => $newDosen->id,
                'program_studi_id' => $this->prodiHotel->id,
                'jabatan' => 'Admin Reviewer Perhotelan 2',
                'is_active' => true,
            ]);

        $storeRes->assertStatus(201)
            ->assertJsonPath('data.program_studi_id', $this->prodiHotel->id);

        $this->assertTrue($newDosen->fresh()->hasRole('admin_sippm_prodi'));

        $id = $storeRes->json('data.id');

        $listRes = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/master/admin-prodi?search=Reviewer');
        $listRes->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, count($listRes->json('data')));

        $updateRes = $this->actingAs($this->adminLppm, 'api')
            ->putJson("/api/sippm/master/admin-prodi/{$id}", [
                'jabatan' => 'Koordinator SIPPM D3 Perhotelan',
                'is_active' => false,
            ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $delRes = $this->actingAs($this->adminLppm, 'api')
            ->deleteJson("/api/sippm/master/admin-prodi/{$id}");
        $delRes->assertStatus(200);
    }

    public function test_reviewer_menu_is_moved_under_proposal_sippm_at_order_index_2(): void
    {
        $this->seed(\Database\Seeders\IAM\ModuleSeeder::class);
        $this->seed(\Database\Seeders\IAM\MenuSeeder::class);

        $reviewerMenu = Menu::where('url', '/sippm/reviewer')->first();
        $proposalParent = Menu::where('url', '#proposal_sippm')->first();
        $daftarProposal = Menu::where('url', '/sippm/proposal')->first();
        $adminProdiMenu = Menu::where('url', '/sippm/master/admin-prodi')->first();

        $this->assertNotNull($proposalParent);
        $this->assertNotNull($reviewerMenu);
        $this->assertNotNull($daftarProposal);
        $this->assertEquals($proposalParent->id, $reviewerMenu->parent_id);
        $this->assertEquals($daftarProposal->order_index + 1, $reviewerMenu->order_index);
        $this->assertNotNull($adminProdiMenu);
    }
}
