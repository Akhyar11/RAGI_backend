<?php

namespace Tests\Feature\Sippm;

use App\Models\Menu;
use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\RubrikIndikator;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SippmReviewerAndAdminSsoSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $dosenReviewer;
    protected User $dosenPengusul;
    protected Pegawai $pegawaiReviewer;
    protected Pegawai $pegawaiPengusul;
    protected ProgramStudi $prodiTrpl;
    protected PeriodeHibah $periode;
    protected SkemaKegiatan $skema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\IAM\ModuleSeeder::class);
        $this->seed(\Database\Seeders\IAM\MenuSeeder::class);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();

        $this->prodiTrpl = ProgramStudi::create([
            'kode_prodi' => 'TRPL-D4',
            'nama' => 'Teknologi Rekayasa Perangkat Lunak',
            'jenjang' => 'D4',
            'is_active' => true,
        ]);

        $this->adminLppm = User::factory()->create(['username' => 'admin_lppm_sync']);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->dosenReviewer = User::factory()->create(['name' => 'Dr. Reviewer Dosen', 'username' => 'dosen_reviewer']);
        $this->dosenReviewer->roles()->attach($dosenRole);
        $this->pegawaiReviewer = Pegawai::create([
            'user_id' => $this->dosenReviewer->id,
            'nip' => '198801012015011001',
            'nama_lengkap' => 'Dr. Reviewer Dosen',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->dosenPengusul = User::factory()->create(['name' => 'Pengusul Dosen', 'username' => 'dosen_pengusul']);
        $this->dosenPengusul->roles()->attach($dosenRole);
        $this->pegawaiPengusul = Pegawai::create([
            'user_id' => $this->dosenPengusul->id,
            'nip' => '199101012018011002',
            'nama_lengkap' => 'Pengusul Dosen',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026/2027',
            'nama_gelombang' => 'Gelombang 1 2026',
            'tgl_buka_proposal' => now()->subDays(5)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(20)->toDateString(),
            'is_active' => true,
        ]);

        $this->skema = SkemaKegiatan::create([
            'kode' => 'SKM-REV-01',
            'nama' => 'Penelitian Internal',
            'tipe' => 'penelitian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 25000000,
            'is_active' => true,
        ]);

        RubrikIndikator::create([
            'tipe_reviewer' => 'kaprodi',
            'nama_indikator' => 'Relevansi Topik',
            'bobot' => 100,
            'skor_minimal_default' => 80,
            'is_active' => true,
        ]);
    }

    public function test_reviewer_sippm_role_has_default_permissions_and_evaluasi_menu(): void
    {
        $role = Role::where('slug', 'reviewer_sippm')->firstOrFail();

        $this->assertTrue($role->permissions()->where('slug', 'sippm.reviewer.read')->exists());
        $this->assertTrue($role->permissions()->where('slug', 'sippm.reviewer.evaluate')->exists());
        $this->assertTrue($role->permissions()->where('slug', 'sippm.proposal.read')->exists());

        $evalMenu = Menu::where('url', '/sippm/reviewer')->firstOrFail();
        $this->assertTrue($role->menus()->where('core_menus.id', $evalMenu->id)->exists());
    }

    public function test_master_reviewer_crud_syncs_and_detaches_sso_role_preserving_dosen(): void
    {
        $storeRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/reviewers', [
                'user_id' => $this->dosenReviewer->id,
            ]);

        $storeRes->assertStatus(201);
        $fresh = $this->dosenReviewer->fresh();
        $this->assertTrue($fresh->hasRole('dosen'));
        $this->assertTrue($fresh->hasRole('reviewer_sippm'));

        $listRes = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/master/reviewers?search=dosen_reviewer');
        $listRes->assertStatus(200);
        $this->assertCount(1, $listRes->json('data'));

        $delRes = $this->actingAs($this->adminLppm, 'api')
            ->deleteJson("/api/sippm/master/reviewers/{$this->dosenReviewer->id}");
        $delRes->assertStatus(200);

        $afterDelete = $this->dosenReviewer->fresh();
        $this->assertTrue($afterDelete->hasRole('dosen'));
        $this->assertFalse($afterDelete->hasRole('reviewer_sippm'));
    }

    public function test_reviewer_sippm_user_can_view_and_evaluate_non_draft_proposals(): void
    {
        $reviewerRole = Role::where('slug', 'reviewer_sippm')->firstOrFail();
        $this->dosenReviewer->roles()->syncWithoutDetaching([$reviewerRole->id]);

        $proposal = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skema->id,
            'ketua_pegawai_id' => $this->pegawaiPengusul->id,
            'program_studi_id' => $this->prodiTrpl->id,
            'kode_proposal' => 'PROP-REV-001',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Pengembangan Sistem Evaluasi Riset Kampus',
            'abstrak' => 'Abstrak uji reviewer SIPPM.',
            'rumpun_ilmu' => 'Informatika',
            'target_tkt' => 4,
            'anggaran_diajukan' => 10000000,
            'file_proposal' => 'proposal.pdf',
            'status' => 'diajukan',
        ]);

        $queueRes = $this->actingAs($this->dosenReviewer, 'api')
            ->getJson('/api/sippm/reviewer/proposals?stage=tahap1');
        $queueRes->assertStatus(200)
            ->assertJsonPath('is_prodi_scoped', false);
        $this->assertCount(1, $queueRes->json('data'));

        $rubrikId = RubrikIndikator::where('tipe_reviewer', 'kaprodi')->value('id');
        $evalRes = $this->actingAs($this->dosenReviewer, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$proposal->id}/evaluate", [
                'stage' => 'kaprodi',
                'scores' => [$rubrikId => 85],
                'catatan' => 'Disetujui oleh Reviewer SIPPM.',
            ]);
        $evalRes->assertStatus(200)
            ->assertJsonPath('data.next_status', 'disetujui_kaprodi');
    }

    public function test_assign_reviewer_on_proposal_auto_syncs_reviewer_sippm_sso_role(): void
    {
        $proposal = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skema->id,
            'ketua_pegawai_id' => $this->pegawaiPengusul->id,
            'program_studi_id' => $this->prodiTrpl->id,
            'kode_proposal' => 'PROP-REV-002',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Proposal Plot Reviewer Otomatis SSO',
            'abstrak' => 'Abstrak plot reviewer.',
            'rumpun_ilmu' => 'Informatika',
            'target_tkt' => 3,
            'anggaran_diajukan' => 8000000,
            'file_proposal' => 'proposal.pdf',
            'status' => 'diajukan',
        ]);

        $res = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/proposal/{$proposal->id}/assign-reviewer", [
                'reviewer_pegawai_id' => $this->pegawaiReviewer->id,
            ]);

        $res->assertStatus(200);
        $fresh = $this->dosenReviewer->fresh();
        $this->assertTrue($fresh->hasRole('dosen'));
        $this->assertTrue($fresh->hasRole('reviewer_sippm'));
    }

    public function test_admin_prodi_update_inactive_and_delete_detaches_sso_role_preserving_dosen(): void
    {
        $storeRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/admin-prodi', [
                'user_id' => $this->dosenReviewer->id,
                'program_studi_id' => $this->prodiTrpl->id,
                'jabatan' => 'Admin SIPPM TRPL',
                'is_active' => true,
            ]);
        $storeRes->assertStatus(201);
        $id = $storeRes->json('data.id');

        $this->assertTrue($this->dosenReviewer->fresh()->hasRole('dosen'));
        $this->assertTrue($this->dosenReviewer->fresh()->hasRole('admin_sippm_prodi'));

        $deactivateRes = $this->actingAs($this->adminLppm, 'api')
            ->putJson("/api/sippm/master/admin-prodi/{$id}", [
                'is_active' => false,
            ]);
        $deactivateRes->assertStatus(200);

        $afterDeactivate = $this->dosenReviewer->fresh();
        $this->assertTrue($afterDeactivate->hasRole('dosen'));
        $this->assertFalse($afterDeactivate->hasRole('admin_sippm_prodi'));

        $reactivateRes = $this->actingAs($this->adminLppm, 'api')
            ->putJson("/api/sippm/master/admin-prodi/{$id}", [
                'is_active' => true,
            ]);
        $reactivateRes->assertStatus(200);
        $this->assertTrue($this->dosenReviewer->fresh()->hasRole('admin_sippm_prodi'));

        $delRes = $this->actingAs($this->adminLppm, 'api')
            ->deleteJson("/api/sippm/master/admin-prodi/{$id}");
        $delRes->assertStatus(200);

        $afterDelete = $this->dosenReviewer->fresh();
        $this->assertTrue($afterDelete->hasRole('dosen'));
        $this->assertFalse($afterDelete->hasRole('admin_sippm_prodi'));
    }
}
