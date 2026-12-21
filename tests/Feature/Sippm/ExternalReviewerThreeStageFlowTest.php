<?php

namespace Tests\Feature\Sippm;

use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\AnggotaKegiatan;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\RubrikIndikator;
use App\Models\Sippm\SippmAdminProdi;
use App\Models\Sippm\SippmReviewerEksternal;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExternalReviewerThreeStageFlowTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $adminProdi;
    protected User $dosen;
    protected Pegawai $pegawaiDosen;
    protected ProgramStudi $prodi;
    protected PeriodeHibah $periode;
    protected SkemaKegiatan $skema;
    protected ProposalKegiatan $proposalSainsSatu;
    protected ProposalKegiatan $proposalSainsDua;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->seed(\Database\Seeders\IAM\ModuleSeeder::class);
        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\IAM\MenuSeeder::class);
        $this->seed(\Database\Seeders\SIPPM\SippmMasterSeeder::class);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $adminProdiRole = Role::where('slug', 'admin_sippm_prodi')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();

        $this->prodi = ProgramStudi::create([
            'kode_prodi' => 'MIK-D4',
            'nama' => 'Manajemen Informasi Kesehatan',
            'jenjang' => 'D4',
            'is_active' => true,
        ]);

        $this->adminLppm = User::factory()->create([
            'name' => 'Ketua UPPM Test',
            'username' => 'admin_lppm_3stage',
            'email' => 'lppm3stage@test.ac.id',
        ]);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->adminProdi = User::factory()->create([
            'name' => 'Admin Prodi MIK',
            'username' => 'admin_prodi_mik',
            'email' => 'adminprodi@test.ac.id',
        ]);
        $this->adminProdi->roles()->attach($adminProdiRole);

        SippmAdminProdi::create([
            'user_id' => $this->adminProdi->id,
            'program_studi_id' => $this->prodi->id,
            'jabatan' => 'Admin SIPPM Prodi MIK',
            'is_active' => true,
            'assigned_by' => $this->adminLppm->id,
        ]);

        $this->dosen = User::factory()->create([
            'name' => 'Dosen Pengusul Sains',
            'username' => 'dosen_sains',
            'email' => 'dosensains@test.ac.id',
        ]);
        $this->dosen->roles()->attach($dosenRole);

        $this->pegawaiDosen = Pegawai::create([
            'user_id' => $this->dosen->id,
            'nip' => '0601019001',
            'nidn' => '0601019001',
            'nama_lengkap' => 'Dosen Pengusul Sains',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026/2027',
            'nama_gelombang' => 'Hibah Internal 2026/2027',
            'tgl_buka_proposal' => now()->subDays(5)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(25)->toDateString(),
            'is_active' => true,
        ]);

        $this->skema = SkemaKegiatan::create([
            'kode' => 'SKM-PEN-EXT',
            'nama' => 'Penelitian Terapan Internal',
            'tipe' => 'penelitian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 15000000,
            'is_active' => true,
        ]);

        RubrikIndikator::create([
            'tipe_reviewer' => 'kaprodi',
            'nama_indikator' => 'Kesesuaian Roadmap Dosen',
            'bobot' => 100,
            'skor_minimal_default' => 80,
            'is_active' => true,
        ]);

        $this->proposalSainsSatu = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skema->id,
            'ketua_pegawai_id' => $this->pegawaiDosen->id,
            'program_studi_id' => $this->prodi->id,
            'kode_proposal' => 'PEN-2026-001',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Implementasi AI Rekam Medis Elektronik',
            'abstrak' => 'Penelitian pengembangan modul klasifikasi ICD-10.',
            'rumpun_ilmu' => 'Informatika Kesehatan',
            'kelompok_ilmu' => 'sains',
            'target_tkt' => 4,
            'anggaran_diajukan' => 7500000,
            'tgl_mulai' => '2026-04-01',
            'tgl_selesai' => '2026-09-30',
            'file_proposal' => 'proposal_sains_1.pdf',
            'status' => 'diajukan',
        ]);

        AnggotaKegiatan::create([
            'proposal_id' => $this->proposalSainsSatu->id,
            'jenis_tim' => 'dosen',
            'pegawai_id' => $this->pegawaiDosen->id,
        ]);

        $this->proposalSainsDua = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skema->id,
            'ketua_pegawai_id' => $this->pegawaiDosen->id,
            'program_studi_id' => $this->prodi->id,
            'kode_proposal' => 'PEN-2026-002',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Deteksi Dini Retinopati Diabetik',
            'abstrak' => 'Penelitian visi komputer citra fundus.',
            'rumpun_ilmu' => 'Informatika Kesehatan',
            'kelompok_ilmu' => 'sains',
            'target_tkt' => 4,
            'anggaran_diajukan' => 6000000,
            'tgl_mulai' => '2026-04-01',
            'tgl_selesai' => '2026-09-30',
            'file_proposal' => 'proposal_sains_2.pdf',
            'status' => 'diajukan',
        ]);
    }

    public function test_external_reviewer_crud_and_strict_ui_api_isolation(): void
    {
        $createRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/reviewer-eksternal', [
                'nama_lengkap' => 'Prof. Dr. Reviewer Sains A',
                'email' => 'rev.sains.a@kampuslain.ac.id',
                'password' => 'SecretPass123!',
                'institusi_asal' => 'Universitas Mitra Nusantara',
                'nidn_nuptk' => '0011223344',
                'kelompok_ilmu' => 'sains',
                'bidang_keahlian' => 'Sistem Cerdas',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.kelompok_ilmu', 'sains')
            ->assertJsonPath('data.institusi_asal', 'Universitas Mitra Nusantara');

        $reviewerUser = User::where('email', 'rev.sains.a@kampuslain.ac.id')->firstOrFail();

        // Bukan pegawai internal SIMPEG & hanya punya role reviewer_eksternal_sippm
        $this->assertDatabaseMissing('simpeg_pegawai', ['user_id' => $reviewerUser->id]);
        $this->assertEquals(['reviewer_eksternal_sippm'], $reviewerUser->roles()->pluck('slug')->all());

        // Menu hanya Evaluasi Reviewer (/sippm/reviewer) & module hanya sippm
        $menuRes = $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/menus/my-menus?module=sippm');
        $menuRes->assertStatus(200);
        $flatRoutes = collect($menuRes->json('data'))
            ->flatMap(fn ($m) => array_merge([$m['url'] ?? null], collect($m['children'] ?? [])->pluck('url')->all()))
            ->filter()
            ->reject(fn ($url) => str_starts_with((string) $url, '#'))
            ->values()
            ->all();
        $this->assertEquals(['/sippm/reviewer'], $flatRoutes);

        // Modul SSO (dashboard/profil) pun kosong untuk reviewer eksternal terisolasi
        $ssoMenuRes = $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/menus/my-menus?module=sso');
        $ssoMenuRes->assertStatus(200);
        $this->assertEmpty($ssoMenuRes->json('data'));

        $moduleRes = $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/modules/my-modules');
        $moduleRes->assertStatus(200);
        $moduleCodes = collect($moduleRes->json('data'))->pluck('code')->all();
        $this->assertEquals(['sippm'], $moduleCodes);

        // Terblokir dari halaman SIPPM lain maupun modul SIMPEG
        $this->actingAs($reviewerUser, 'api')->getJson('/api/sippm/proposal')->assertStatus(403);
        $this->actingAs($reviewerUser, 'api')->getJson('/api/sippm/dashboard/analytics')->assertStatus(403);
        $this->actingAs($reviewerUser, 'api')->getJson('/api/sippm/luaran/publikasi')->assertStatus(403);
        $this->actingAs($reviewerUser, 'api')->getJson('/api/simpeg/pegawai')->assertStatus(403);
    }

    public function test_three_stage_workflow_assignment_revision_loop_and_pengumuman_budget_locking(): void
    {
        // Buat 2 reviewer eksternal sains (A & B) dan 1 soshum
        $revASains = SippmReviewerEksternal::create([
            'user_id' => User::factory()->create(['name' => 'Reviewer Sains A', 'email' => 'rev_a@eksternal.ac.id'])->id,
            'nama_lengkap' => 'Reviewer Sains A',
            'email' => 'rev_a@eksternal.ac.id',
            'kelompok_ilmu' => 'sains',
            'institusi_asal' => 'Kampus Eksternal A',
            'is_active' => true,
            'created_by' => $this->adminLppm->id,
        ]);
        $revASains->user->roles()->attach(Role::where('slug', 'reviewer_eksternal_sippm')->firstOrFail());

        $revBSains = SippmReviewerEksternal::create([
            'user_id' => User::factory()->create(['name' => 'Reviewer Sains B', 'email' => 'rev_b@eksternal.ac.id'])->id,
            'nama_lengkap' => 'Reviewer Sains B',
            'email' => 'rev_b@eksternal.ac.id',
            'kelompok_ilmu' => 'sains',
            'institusi_asal' => 'Kampus Eksternal B',
            'is_active' => true,
            'created_by' => $this->adminLppm->id,
        ]);
        $revBSains->user->roles()->attach(Role::where('slug', 'reviewer_eksternal_sippm')->firstOrFail());

        $revSoshum = SippmReviewerEksternal::create([
            'user_id' => User::factory()->create(['name' => 'Reviewer Soshum C', 'email' => 'rev_soshum@eksternal.ac.id'])->id,
            'nama_lengkap' => 'Reviewer Soshum C',
            'email' => 'rev_soshum@eksternal.ac.id',
            'kelompok_ilmu' => 'soshum',
            'institusi_asal' => 'Kampus Eksternal C',
            'is_active' => true,
            'created_by' => $this->adminLppm->id,
        ]);
        $revSoshum->user->roles()->attach(Role::where('slug', 'reviewer_eksternal_sippm')->firstOrFail());

        $kaprodiRubrikId = RubrikIndikator::where('tipe_reviewer', 'kaprodi')->value('id');
        $extRubriks = RubrikIndikator::where('tipe_reviewer', 'eksternal')->orderBy('id')->get();
        $this->assertGreaterThan(0, $extRubriks->count());

        $extScores = [];
        foreach ($extRubriks as $rubrik) {
            $extScores[$rubrik->id] = 7;
        }

        // Tahap 1 (Prodi): lolos untuk kedua proposal
        foreach ([$this->proposalSainsSatu, $this->proposalSainsDua] as $prop) {
            $this->actingAs($this->adminProdi, 'api')
                ->postJson("/api/sippm/reviewer/proposals/{$prop->id}/evaluate", [
                    'stage' => 'kaprodi',
                    'scores' => [$kaprodiRubrikId => 90],
                    'catatan' => 'Sesuai roadmap dosen.',
                ])
                ->assertStatus(200)
                ->assertJsonPath('data.next_status', 'disetujui_kaprodi');
        }

        // Tahap 2 (Admin LPPM): lolos_administrasi, tidak generate PDF/Kontrak, abaikan anggaran_disetujui
        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsSatu->id}/evaluate", [
                'stage' => 'admin',
                'kelompok_ilmu' => 'sains',
                'catatan' => 'Template lengkap.',
                'anggaran_disetujui' => 1234567,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos_administrasi');

        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsDua->id}/evaluate", [
                'stage' => 'admin',
                'kelompok_ilmu' => 'sains',
                'catatan' => 'Template lengkap.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos_administrasi');

        $this->proposalSainsSatu->refresh();
        $this->assertNull($this->proposalSainsSatu->file_form_penilaian_path);
        $this->assertEquals(0.0, (float) $this->proposalSainsSatu->anggaran_disetujui);
        $this->assertDatabaseMissing('sippm_kontrak_kegiatan', ['proposal_id' => $this->proposalSainsSatu->id]);

        // Plotting lintas kelompok ilmu ditolak (proposal sains tidak boleh ke reviewer soshum)
        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsSatu->id}/assign-external-reviewer", [
                'reviewer_eksternal_id' => $revSoshum->id,
            ])
            ->assertStatus(422);

        // Admin LPPM memplot Proposal 1 -> Reviewer A, Proposal 2 -> Reviewer B (meski sama-sama Sains!)
        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsSatu->id}/assign-external-reviewer", [
                'reviewer_eksternal_id' => $revASains->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.reviewer_eksternal_id', $revASains->id);

        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsDua->id}/assign-external-reviewer", [
                'reviewer_eksternal_id' => $revBSains->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.reviewer_eksternal_id', $revBSains->id);

        // Verifikasi isolasi daftar: Reviewer A HANYA melihat Proposal 1, TIDAK melihat Proposal 2
        $listRevA = $this->actingAs($revASains->user, 'api')
            ->getJson('/api/sippm/reviewer/proposals?stage=tahap3');
        $listRevA->assertStatus(200);
        $this->assertEquals([$this->proposalSainsSatu->id], collect($listRevA->json('data'))->pluck('id')->all());

        // Reviewer A mencoba menilai Proposal 2 (milik Reviewer B) -> 403 Forbidden
        $this->actingAs($revASains->user, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsDua->id}/evaluate", [
                'stage' => 'eksternal',
                'scores' => $extScores,
                'keputusan' => 'lanjut',
            ])
            ->assertStatus(403);

        // Reviewer A meminta REVISI di Tahap 3 -> status revisi, revisi_dari_stage = 'eksternal'
        $this->actingAs($revASains->user, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsSatu->id}/evaluate", [
                'stage' => 'eksternal',
                'scores' => $extScores,
                'keputusan' => 'revisi',
                'catatan' => 'Perbaiki metode evaluasi TKT pada bab 3.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.next_status', 'revisi');

        $this->proposalSainsSatu->refresh();
        $this->assertEquals('eksternal', $this->proposalSainsSatu->revisi_dari_stage);

        // Dosen mengirim ulang proposal revisi -> LANGSUNG ke Tahap 3 (lolos_administrasi) dengan reviewer eksternal tetap sama!
        $this->actingAs($this->dosen, 'api')
            ->postJson("/api/sippm/proposal/{$this->proposalSainsSatu->id}/submit")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'lolos_administrasi')
            ->assertJsonPath('data.reviewer_eksternal_id', $revASains->id);

        $this->proposalSainsSatu->refresh();
        $this->assertNull($this->proposalSainsSatu->revisi_dari_stage);

        // Reviewer A menyetujui Proposal 1 di Tahap 3 (lolos) -> generate Form Penilaian PDF + Kontrak
        $this->actingAs($revASains->user, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalSainsSatu->id}/evaluate", [
                'stage' => 'eksternal',
                'scores' => $extScores,
                'keputusan' => 'lanjut',
                'catatan' => 'Revisi metode sudah sangat baik.',
                'anggaran_disetujui' => 9999999, // wajib diabaikan pada tahap 3
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos');

        $this->proposalSainsSatu->refresh();
        $this->assertNotNull($this->proposalSainsSatu->file_form_penilaian_path);
        $this->assertEquals(7500000.0, (float) $this->proposalSainsSatu->anggaran_disetujui);

        $kontrak = KontrakKegiatan::where('proposal_id', $this->proposalSainsSatu->id)->first();
        $this->assertNotNull($kontrak);
        $this->assertEquals(7500000.0, (float) $kontrak->dana_disetujui);

        // Admin LPPM mengubah biaya disetujui dari halaman Pengumuman Hibah SEBELUM dokumen pengumuman diterbitkan
        $this->actingAs($this->adminLppm, 'api')
            ->patchJson("/api/sippm/pengumuman/lolos-proposals/{$this->proposalSainsSatu->id}/anggaran", [
                'anggaran_disetujui' => 5500000,
            ])
            ->assertStatus(200);

        $this->proposalSainsSatu->refresh();
        $kontrak->refresh();
        $this->assertEquals(5500000.0, (float) $this->proposalSainsSatu->anggaran_disetujui);
        $this->assertEquals(5500000.0, (float) $kontrak->dana_disetujui);

        // Terbitkan dokumen Pengumuman Proposal Lolos -> anggaran menjadi TERKUNCI
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/pengumuman/publish-lolos', [
                'nomor_surat' => '0100/UPPM-INDO/XII/2026',
                'tgl_surat' => '2026-12-21',
                'tgl_batas_revisi' => '2026-12-28',
                'jenis_kegiatan' => 'penelitian',
                'program_studi_id' => $this->prodi->id,
                'hal_surat' => 'Pengumuman Proposal Penelitian Lolos 2026/2027',
                'nama_direktur' => 'Direktur Test',
                'nik_direktur' => '111111',
                'nama_ketua_uppm' => 'Ketua UPPM Test',
                'nik_ketua_uppm' => '222222',
            ])
            ->assertStatus(201);

        // Cek status locked di GET /api/sippm/pengumuman/lolos-proposals
        $lockedList = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/pengumuman/lolos-proposals');
        $lockedList->assertStatus(200)
            ->assertJsonPath('data.0.is_pengumuman_locked', true);

        // Upaya mengubah anggaran setelah pengumuman diterbitkan wajib ditolak 422
        $this->actingAs($this->adminLppm, 'api')
            ->patchJson("/api/sippm/pengumuman/lolos-proposals/{$this->proposalSainsSatu->id}/anggaran", [
                'anggaran_disetujui' => 4000000,
            ])
            ->assertStatus(422);
    }
}
