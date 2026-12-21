<?php

namespace Tests\Feature\Sippm;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UnitKerja;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LuaranCrudAndDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $adminLppm;
    private User $ownerUser;
    private User $otherDosenUser;
    private Pegawai $ownerPegawai;
    private Pegawai $otherPegawai;
    private ProposalKegiatan $ownerProposal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        Storage::fake('local');
        Storage::fake('public');

        $readPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.luaran.read'],
            ['name' => 'Lihat Portofolio Luaran', 'module' => 'sippm', 'action' => 'read']
        );
        $createPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.luaran.create'],
            ['name' => 'Registrasi Luaran Baru', 'module' => 'sippm', 'action' => 'create']
        );
        $verifyPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.luaran.verify'],
            ['name' => 'Verifikasi Luaran Riset', 'module' => 'sippm', 'action' => 'update']
        );

        $adminRole = Role::firstOrCreate(['slug' => 'admin_lppm'], ['name' => 'Admin LPPM', 'is_active' => true]);
        $adminRole->permissions()->syncWithoutDetaching([$readPerm->id, $createPerm->id, $verifyPerm->id]);

        $dosenRole = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen', 'is_active' => true]);
        $dosenRole->permissions()->syncWithoutDetaching([$readPerm->id, $createPerm->id]);

        $this->adminLppm = User::factory()->create(['username' => 'lppm_admin_luaran']);
        $this->adminLppm->roles()->syncWithoutDetaching([$adminRole->id]);

        $unit = UnitKerja::create([
            'nama' => 'Prodi D3 Rekam Medis',
            'kode' => 'RMIK',
            'tipe' => 'prodi',
            'is_active' => true,
        ]);

        $this->ownerUser = User::factory()->create(['username' => 'dosen_owner_luaran']);
        $this->ownerUser->roles()->syncWithoutDetaching([$dosenRole->id]);

        $this->otherDosenUser = User::factory()->create(['username' => 'dosen_other_luaran']);
        $this->otherDosenUser->roles()->syncWithoutDetaching([$dosenRole->id]);

        $this->ownerPegawai = Pegawai::create([
            'user_id' => $this->ownerUser->id,
            'unit_kerja_id' => $unit->id,
            'nip' => '198801012018011001',
            'nidn' => '0601018801',
            'nama_lengkap' => 'Dr. Owner Luaran, M.Kom.',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->otherPegawai = Pegawai::create([
            'user_id' => $this->otherDosenUser->id,
            'unit_kerja_id' => $unit->id,
            'nip' => '198902022019011002',
            'nidn' => '0602028902',
            'nama_lengkap' => 'Dosen Lain, M.T.',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026',
            'nama_gelombang' => 'Gelombang 1',
            'tgl_buka_proposal' => '2026-01-01',
            'tgl_tutup_proposal' => '2026-03-01',
            'tgl_tutup_review' => '2026-04-01',
            'total_anggaran' => 100000000,
            'is_active' => true,
        ]);

        $skema = SkemaKegiatan::create([
            'nama' => 'Penelitian Dasar Institusi',
            'kode' => 'PDI',
            'tipe' => 'penelitian',
            'plafon_maksimal' => 15000000,
            'is_active' => true,
        ]);

        $this->ownerProposal = ProposalKegiatan::create([
            'periode_id' => $periode->id,
            'skema_id' => $skema->id,
            'ketua_pegawai_id' => $this->ownerPegawai->id,
            'kode_proposal' => 'PRP-2026-099',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Sistem Informasi Rekam Medis Terpadu',
            'abstrak' => 'Penelitian terapan',
            'anggaran_diajukan' => 10000000,
            'status' => 'lolos',
        ]);
    }

    public function test_owner_and_admin_can_view_update_documents_and_delete_publikasi_while_other_is_forbidden(): void
    {
        $pub = PublikasiIlmiah::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'judul_artikel' => 'Artikel Awal SISTER',
            'jenis_publikasi' => 'jurnal_non_akreditasi',
            'nama_jurnal_prosiding' => 'Publikasi SISTER',
            'indexing' => 'lainnya',
            'volume_issue_tahun' => 'Tahun 2025',
            'sumber_sinkronisasi' => 'sister',
        ]);

        // Pemilik bisa melihat detail & opsi proposal miliknya
        $this->actingAs($this->ownerUser, 'api')
            ->getJson("/api/sippm/luaran/publikasi/{$pub->id}")
            ->assertOk()
            ->assertJsonPath('data.judul_artikel', 'Artikel Awal SISTER');

        $this->actingAs($this->ownerUser, 'api')
            ->getJson('/api/sippm/luaran/proposal-options?search=Rekam')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->ownerProposal->id);

        // Dosen lain ditolak melihat, mengedit, maupun menghapus
        $this->actingAs($this->otherDosenUser, 'api')
            ->getJson("/api/sippm/luaran/publikasi/{$pub->id}")
            ->assertStatus(403);

        $this->actingAs($this->otherDosenUser, 'api')
            ->post("/api/sippm/luaran/publikasi/{$pub->id}", [
                'judul_artikel' => 'Percobaan Edit Orang Lain',
                'nama_jurnal_prosiding' => 'Jurnal XYZ',
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'volume_issue_tahun' => 'Vol. 1 (2026)',
            ], ['Accept' => 'application/json'])
            ->assertStatus(403);

        $this->actingAs($this->otherDosenUser, 'api')
            ->deleteJson("/api/sippm/luaran/publikasi/{$pub->id}")
            ->assertStatus(403);

        // Pemilik melengkapi data, menautkan proposal, dan mengunggah seluruh dokumen
        $updateRes = $this->actingAs($this->ownerUser, 'api')
            ->post("/api/sippm/luaran/publikasi/{$pub->id}", [
                'proposal_id' => $this->ownerProposal->id,
                'judul_artikel' => 'Artikel Terpadu Lengkap',
                'nama_jurnal_prosiding' => 'Jurnal Manajemen Informasi Kesehatan',
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'indexing' => 'sinta_2',
                'volume_issue_tahun' => 'Vol. 12 No. 1 (2026)',
                'doi' => '10.1234/jmik.2026.01',
                'keterangan' => 'Sudah dilengkapi naskah, proposal, laporan, dan LoA',
                'file_artikel' => UploadedFile::fake()->create('artikel.pdf', 120, 'application/pdf'),
                'file_proposal' => UploadedFile::fake()->create('proposal.pdf', 150, 'application/pdf'),
                'file_laporan' => UploadedFile::fake()->create('laporan.pdf', 180, 'application/pdf'),
                'file_pendukung' => UploadedFile::fake()->create('loa.pdf', 90, 'application/pdf'),
            ], ['Accept' => 'application/json']);

        $updateRes->assertOk()
            ->assertJsonPath('data.judul_artikel', 'Artikel Terpadu Lengkap')
            ->assertJsonPath('data.indexing', 'sinta_2')
            ->assertJsonPath('data.proposal_id', $this->ownerProposal->id);

        $this->assertNotNull($updateRes->json('data.file_artikel_url'));
        $this->assertNotNull($updateRes->json('data.file_proposal_url'));
        $this->assertNotNull($updateRes->json('data.file_laporan_url'));
        $this->assertNotNull($updateRes->json('data.file_pendukung_url'));

        // Admin LPPM juga dapat mengedit & menghapus
        $this->actingAs($this->adminLppm, 'api')
            ->putJson("/api/sippm/luaran/publikasi/{$pub->id}", [
                'judul_artikel' => 'Artikel Diverifikasi & Dirapikan Admin',
                'nama_jurnal_prosiding' => 'Jurnal Manajemen Informasi Kesehatan',
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'indexing' => 'sinta_2',
                'volume_issue_tahun' => 'Vol. 12 No. 1 (2026)',
                'remove_file_pendukung' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.judul_artikel', 'Artikel Diverifikasi & Dirapikan Admin')
            ->assertJsonPath('data.file_pendukung_url', null);

        $this->actingAs($this->ownerUser, 'api')
            ->deleteJson("/api/sippm/luaran/publikasi/{$pub->id}")
            ->assertOk();

        $this->assertSoftDeleted('sippm_publikasi_ilmiah', ['id' => $pub->id]);
    }

    public function test_owner_and_admin_can_view_update_documents_and_delete_hki_while_other_is_forbidden(): void
    {
        $hki = HkiDanBuku::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'Program Komputer Awal',
            'nomor_pencatatan_isbn' => 'EC00202600001',
            'penerbit_lembaga' => 'DJKI Kemenkumham',
            'tgl_terbit_catat' => '2026-05-10',
        ]);

        // Non-pemilik ditolak
        $this->actingAs($this->otherDosenUser, 'api')
            ->getJson("/api/sippm/luaran/hki/{$hki->id}")
            ->assertStatus(403);

        $this->actingAs($this->otherDosenUser, 'api')
            ->deleteJson("/api/sippm/luaran/hki/{$hki->id}")
            ->assertStatus(403);

        // Pemilik update metadata & unggah dokumen lengkap (tetap boleh pakai nomor_pencatatan_isbn milik sendiri)
        $res = $this->actingAs($this->ownerUser, 'api')
            ->post("/api/sippm/luaran/hki/{$hki->id}", [
                'proposal_id' => $this->ownerProposal->id,
                'jenis_luaran' => 'paten',
                'judul' => 'Sistem Otomasi Rekam Medis (Updated)',
                'nomor_pencatatan_isbn' => 'EC00202600001',
                'penerbit_lembaga' => 'DJKI Kemenkumham RI',
                'tgl_terbit_catat' => '2026-06-15',
                'keterangan' => 'Dilengkapi sertifikat, proposal, dan laporan akhir',
                'file_sertifikat_buku' => UploadedFile::fake()->create('sertifikat_hki.pdf', 140, 'application/pdf'),
                'file_proposal' => UploadedFile::fake()->create('proposal_hki.pdf', 130, 'application/pdf'),
                'file_laporan' => UploadedFile::fake()->create('laporan_hki.pdf', 160, 'application/pdf'),
                'file_pendukung' => UploadedFile::fake()->create('invensi.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('data.jenis_luaran', 'paten')
            ->assertJsonPath('data.judul', 'Sistem Otomasi Rekam Medis (Updated)')
            ->assertJsonPath('data.proposal_id', $this->ownerProposal->id);

        $this->assertNotNull($res->json('data.file_sertifikat_buku_url'));
        $this->assertNotNull($res->json('data.file_proposal_url'));
        $this->assertNotNull($res->json('data.file_laporan_url'));
        $this->assertNotNull($res->json('data.file_pendukung_url'));

        // Admin LPPM dapat menghapus HKI
        $this->actingAs($this->adminLppm, 'api')
            ->deleteJson("/api/sippm/luaran/hki/{$hki->id}")
            ->assertOk();

        $this->assertSoftDeleted('sippm_hki_dan_buku', ['id' => $hki->id]);
    }

    public function test_sdg_auto_classification_manual_override_and_verification_approve_reject_workflow(): void
    {
        // 1. Referensi SDG 1-17
        $this->actingAs($this->ownerUser, 'api')
            ->getJson('/api/sippm/luaran/sdg-options')
            ->assertOk()
            ->assertJsonCount(17, 'data');

        // 2. Klasifikasi otomatis awal saat membuat publikasi bertema kesehatan/rekam medis
        $createRes = $this->actingAs($this->ownerUser, 'api')
            ->postJson('/api/sippm/luaran/publikasi', [
                'pegawai_id' => $this->ownerPegawai->id,
                'judul_artikel' => 'Analisis Kelengkapan Rekam Medis Pasien di Rumah Sakit',
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'nama_jurnal_prosiding' => 'Jurnal Kesehatan Masyarakat',
                'indexing' => 'sinta_2',
                'volume_issue_tahun' => 'Vol. 10 (2026)',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.status_verifikasi', 'pending')
            ->assertJsonPath('data.is_verified_lppm', false);

        $pubId = (int) $createRes->json('data.id');
        $autoSdgs = $createRes->json('data.sdg_goals');
        $this->assertIsArray($autoSdgs);
        $this->assertContains(3, $autoSdgs);

        // 3. Penolakan verifikasi oleh Admin LPPM dengan catatan
        $rejectRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/luaran/publikasi/{$pubId}/verify", [
                'status' => 'rejected',
                'catatan_verifikasi' => 'Mohon lampirkan berkas artikel dan periksa nomor DOI.',
            ]);

        $rejectRes->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'rejected')
            ->assertJsonPath('data.is_verified_lppm', false)
            ->assertJsonPath('data.catatan_verifikasi', 'Mohon lampirkan berkas artikel dan periksa nomor DOI.');

        // Filter status rejected & filter sdg_goal=3 bekerja
        $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/luaran/publikasi?status_verifikasi=rejected&sdg_goal=3')
            ->assertOk()
            ->assertJsonFragment(['id' => $pubId]);

        // 4. Pemilik memperbaiki data sekaligus mengubah pilihan SDG secara manual
        $updateRes = $this->actingAs($this->ownerUser, 'api')
            ->post("/api/sippm/luaran/publikasi/{$pubId}", [
                'judul_artikel' => 'Analisis Kelengkapan Rekam Medis Pasien di Rumah Sakit (Revisi)',
                'nama_jurnal_prosiding' => 'Jurnal Kesehatan Masyarakat',
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'indexing' => 'sinta_2',
                'volume_issue_tahun' => 'Vol. 10 (2026)',
                'sdg_goals' => json_encode([3, 9]),
            ], ['Accept' => 'application/json']);

        $updateRes->assertOk()
            ->assertJsonPath('data.sdg_goals', [3, 9]);

        // 5. Persetujuan HKI oleh Admin LPPM + backfill endpoint
        $hki = HkiDanBuku::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'Aplikasi Pembelajaran Vokasi Mahasiswa berbasis Web',
            'nomor_pencatatan_isbn' => 'EC00202699911',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-07-01',
            'sumber_sinkronisasi' => 'sister',
        ]);

        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/luaran/classify-sdgs')
            ->assertOk();

        $hki->refresh();
        $this->assertNotEmpty($hki->sdg_goals);
        $this->assertContains(4, $hki->sdg_goals);

        $verifyHki = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/luaran/hki/{$hki->id}/verify", [
                'status' => 'verified',
                'catatan_verifikasi' => 'Dokumen dan sertifikat lengkap.',
            ]);

        $verifyHki->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'verified')
            ->assertJsonPath('data.is_verified_lppm', true);
    }

    public function test_bulk_verify_publikasi_and_hki_works_for_lppm_admin_and_rejects_unauthorized(): void
    {
        $pubA = PublikasiIlmiah::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'proposal_id' => $this->ownerProposal->id,
            'judul_artikel' => 'Artikel Massal Pertama',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal A',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Vol. 1 (2026)',
            'status_verifikasi' => 'pending',
            'is_verified_lppm' => false,
        ]);
        $pubB = PublikasiIlmiah::create([
            'pegawai_id' => $this->otherPegawai->id,
            'judul_artikel' => 'Artikel Massal Kedua',
            'jenis_publikasi' => 'prosiding_internasional',
            'nama_jurnal_prosiding' => 'Prosiding B',
            'indexing' => 'scopus_q3',
            'volume_issue_tahun' => '2026',
            'status_verifikasi' => 'pending',
            'is_verified_lppm' => false,
        ]);

        $hkiA = HkiDanBuku::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'proposal_id' => $this->ownerProposal->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'HKI Massal Pertama',
            'nomor_pencatatan_isbn' => 'EC0020261001',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-06-01',
            'status_verifikasi' => 'pending',
            'is_verified_lppm' => false,
        ]);
        $hkiB = HkiDanBuku::create([
            'pegawai_id' => $this->otherPegawai->id,
            'jenis_luaran' => 'buku_ajar',
            'judul' => 'Buku Ajar Massal Kedua',
            'nomor_pencatatan_isbn' => '978-602-0000-01-1',
            'penerbit_lembaga' => 'Penerbit Kampus',
            'tgl_terbit_catat' => '2026-06-15',
            'status_verifikasi' => 'pending',
            'is_verified_lppm' => false,
        ]);

        // Dosen tidak memiliki izin bulk verify
        $this->actingAs($this->ownerUser, 'api')
            ->postJson('/api/sippm/luaran/publikasi/bulk-verify', [
                'ids' => [$pubA->id, $pubB->id],
                'status' => 'verified',
            ])
            ->assertStatus(403);

        $this->actingAs($this->ownerUser, 'api')
            ->postJson('/api/sippm/luaran/hki/bulk-verify', [
                'ids' => [$hkiA->id, $hkiB->id],
                'status' => 'verified',
            ])
            ->assertStatus(403);

        // Validasi 422 jika ids kosong
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/luaran/publikasi/bulk-verify', [
                'ids' => [],
                'status' => 'verified',
            ])
            ->assertStatus(422);

        // Admin LPPM menyetujui massal publikasi
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/luaran/publikasi/bulk-verify', [
                'ids' => [$pubA->id, $pubB->id],
                'status' => 'verified',
                'catatan_verifikasi' => 'Validasi batch SINTA & Scopus.',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.status_verifikasi', 'verified');

        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'id' => $pubA->id,
            'status_verifikasi' => 'verified',
            'is_verified_lppm' => true,
            'verified_by' => $this->adminLppm->id,
            'catatan_verifikasi' => 'Validasi batch SINTA & Scopus.',
        ]);
        $this->assertDatabaseHas('sippm_publikasi_ilmiah', [
            'id' => $pubB->id,
            'status_verifikasi' => 'verified',
            'is_verified_lppm' => true,
            'verified_by' => $this->adminLppm->id,
        ]);

        // Admin LPPM menolak massal HKI
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/luaran/hki/bulk-verify', [
                'ids' => [$hkiA->id, $hkiB->id],
                'status' => 'rejected',
                'catatan_verifikasi' => 'Sertifikat HKI belum terlampir.',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.status_verifikasi', 'rejected');

        $this->assertDatabaseHas('sippm_hki_dan_buku', [
            'id' => $hkiA->id,
            'status_verifikasi' => 'rejected',
            'is_verified_lppm' => false,
            'catatan_verifikasi' => 'Sertifikat HKI belum terlampir.',
        ]);
        $this->assertDatabaseHas('sippm_hki_dan_buku', [
            'id' => $hkiB->id,
            'status_verifikasi' => 'rejected',
            'is_verified_lppm' => false,
        ]);
    }

    public function test_reviewer_sippm_can_view_luaran_and_dashboard_read_only_without_modify_or_verify(): void
    {
        $readPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.luaran.read'],
            ['name' => 'Lihat Portofolio Luaran', 'module' => 'sippm', 'action' => 'read']
        );
        $dashPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.dashboard.read'],
            ['name' => 'Lihat Dashboard SIPPM', 'module' => 'sippm', 'action' => 'read']
        );
        $propPerm = Permission::firstOrCreate(
            ['slug' => 'sippm.proposal.read'],
            ['name' => 'Lihat Proposal Usulan', 'module' => 'sippm', 'action' => 'read']
        );

        $reviewerRole = Role::firstOrCreate(['slug' => 'reviewer_sippm'], ['name' => 'Reviewer SIPPM', 'is_active' => true]);
        $reviewerRole->permissions()->syncWithoutDetaching([$readPerm->id, $dashPerm->id, $propPerm->id]);

        $reviewerUser = User::factory()->create(['username' => 'reviewer_luaran_scope']);
        $reviewerUser->roles()->syncWithoutDetaching([$reviewerRole->id]);

        $this->ownerProposal->update(['status' => 'diajukan']);

        $pub = PublikasiIlmiah::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'proposal_id' => $this->ownerProposal->id,
            'judul_artikel' => 'Artikel Reviewer Read Scope',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Scope',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Vol. 2 (2026)',
        ]);
        $hki = HkiDanBuku::create([
            'pegawai_id' => $this->ownerPegawai->id,
            'proposal_id' => $this->ownerProposal->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'HKI Reviewer Read Scope',
            'nomor_pencatatan_isbn' => 'EC0020262001',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-07-01',
        ]);

        // Reviewer dapat melihat list & detail publikasi/HKI serta dashboard reviewer
        $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/sippm/luaran/publikasi')
            ->assertOk()
            ->assertJsonFragment(['id' => $pub->id]);

        $this->actingAs($reviewerUser, 'api')
            ->getJson("/api/sippm/luaran/publikasi/{$pub->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $pub->id);

        $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/sippm/luaran/hki')
            ->assertOk()
            ->assertJsonFragment(['id' => $hki->id]);

        $this->actingAs($reviewerUser, 'api')
            ->getJson("/api/sippm/luaran/hki/{$hki->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $hki->id);

        $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/sippm/luaran/proposal-options')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->ownerProposal->id]);

        $this->actingAs($reviewerUser, 'api')
            ->getJson('/api/sippm/dashboard/analytics')
            ->assertOk()
            ->assertJsonPath('data.scope', 'reviewer')
            ->assertJsonPath('data.summary.total_publikasi', 1)
            ->assertJsonPath('data.summary.total_hki_buku', 1);

        // Reviewer tetap dilarang memodifikasi, menghapus, atau memverifikasi luaran milik orang lain
        $this->actingAs($reviewerUser, 'api')
            ->postJson('/api/sippm/luaran/publikasi/bulk-verify', ['ids' => [$pub->id]])
            ->assertStatus(403);

        $this->actingAs($reviewerUser, 'api')
            ->deleteJson("/api/sippm/luaran/publikasi/{$pub->id}")
            ->assertStatus(403);
    }
}
