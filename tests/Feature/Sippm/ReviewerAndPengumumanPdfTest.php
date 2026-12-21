<?php

namespace Tests\Feature\Sippm;

use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\MasterJenisMitra;
use App\Models\Sippm\MasterTipeMitra;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\ProposalMitra;
use App\Models\Sippm\RubrikIndikator;
use App\Models\Sippm\SippmAdminProdi;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewerAndPengumumanPdfTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $adminHotel;
    protected User $dosenHotel;
    protected Pegawai $pegawaiDosen;
    protected ProgramStudi $prodiHotel;
    protected PeriodeHibah $periode;
    protected SkemaKegiatan $skemaPengabdian;
    protected ProposalKegiatan $proposalPengabdian;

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

        $this->adminLppm = User::factory()->create([
            'name' => 'Ir. Suci Purwandari, M.M., Ph.D',
            'username' => 'lppm_penilai',
            'email' => 'lppm_penilai@test.ac.id',
        ]);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->adminHotel = User::factory()->create([
            'name' => 'Admin Prodi Hotel',
            'username' => 'admin_prodi_hotel',
            'email' => 'admin_prodi_hotel@test.ac.id',
        ]);
        $this->adminHotel->roles()->attach($adminProdiRole);

        SippmAdminProdi::create([
            'user_id' => $this->adminHotel->id,
            'program_studi_id' => $this->prodiHotel->id,
            'jabatan' => 'Admin SIPPM D3 Perhotelan',
            'is_active' => true,
            'assigned_by' => $this->adminLppm->id,
        ]);

        $this->dosenHotel = User::factory()->create([
            'name' => 'Wahyu Tri Hastiningsih, S.Pd.,M.M',
            'username' => 'wahyu_tri',
            'email' => 'wahyu@test.ac.id',
        ]);
        $this->dosenHotel->roles()->attach($dosenRole);

        $this->pegawaiDosen = Pegawai::create([
            'user_id' => $this->dosenHotel->id,
            'nip' => '0630088005',
            'nidn' => '0630088005',
            'nama_lengkap' => 'Wahyu Tri Hastiningsih, S.Pd.,M.M',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->periode = PeriodeHibah::create([
            'tahun_anggaran' => '2025/2026',
            'nama_gelombang' => 'Hibah Institusi 2025/2026 Ganjil',
            'tgl_buka_proposal' => now()->subDays(10)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(20)->toDateString(),
            'is_active' => true,
        ]);

        $this->skemaPengabdian = SkemaKegiatan::create([
            'kode' => 'SKM-PKM-01',
            'nama' => 'Pengabdian Kepada Masyarakat Internal',
            'tipe' => 'pengabdian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 10000000,
            'is_active' => true,
        ]);

        RubrikIndikator::create([
            'tipe_reviewer' => 'kaprodi',
            'nama_indikator' => 'Kesesuaian Roadmap Prodi',
            'bobot' => 100,
            'skor_minimal_default' => 80,
            'is_active' => true,
        ]);

        $this->proposalPengabdian = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skemaPengabdian->id,
            'ketua_pegawai_id' => $this->pegawaiDosen->id,
            'program_studi_id' => $this->prodiHotel->id,
            'kode_proposal' => 'PKM-2026-001',
            'jenis_kegiatan' => 'pengabdian',
            'judul' => 'Penguatan Transformasi Digital UMKM Kuliner Soloraya Melalui Pendampingan Pemasaran Digital, Branding, dan Pencatatan Usaha',
            'abstrak' => 'Program pendampingan digitalisasi bagi pelaku UMKM Kuliner.',
            'rumpun_ilmu' => 'Pariwisata & Kuliner',
            'target_tkt' => 3,
            'anggaran_diajukan' => 3600000,
            'tgl_mulai' => '2026-03-01',
            'tgl_selesai' => '2026-06-30',
            'file_proposal' => 'dokumen_proposal_usulan.pdf',
            'status' => 'diajukan',
        ]);

        ProposalMitra::create([
            'proposal_id' => $this->proposalPengabdian->id,
            'tipe_mitra_id' => MasterTipeMitra::value('id'),
            'jenis_mitra_id' => MasterJenisMitra::value('id'),
            'nama_mitra' => 'UMKM Kuliner Soloraya',
            'alamat_mitra' => 'Solo Raya',
            'jarak_mitra_pt' => 50,
        ]);
    }

    public function test_prodi_approval_generates_no_file_while_lppm_approval_generates_form_penilaian_pdf_and_feeds_pengumuman(): void
    {
        // 1. Tahap 1 Prodi: tidak menghasilkan file apapun
        $kaprodiRubrikId = RubrikIndikator::where('tipe_reviewer', 'kaprodi')->value('id');
        $tahap1Res = $this->actingAs($this->adminHotel, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalPengabdian->id}/evaluate", [
                'stage' => 'kaprodi',
                'scores' => [$kaprodiRubrikId => 90],
                'catatan' => 'Disetujui prodi.',
            ]);

        $tahap1Res->assertStatus(200)
            ->assertJsonPath('data.next_status', 'disetujui_kaprodi');

        $this->proposalPengabdian->refresh();
        $this->assertNull($this->proposalPengabdian->file_form_penilaian_path);

        $noFileRes = $this->actingAs($this->adminHotel, 'api')
            ->get("/api/sippm/proposal/{$this->proposalPengabdian->id}/form-penilaian");
        $noFileRes->assertStatus(404);

        // Belum muncul di Pengumuman Hibah Internal sebelum disetujui Tahap 2 LPPM
        $beforeLolosRes = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/pengumuman/lolos-proposals');
        $beforeLolosRes->assertStatus(200);
        $this->assertCount(0, $beforeLolosRes->json('data'));

        // 2. Tahap 2 Administrasi LPPM -> lolos_administrasi (belum terbit Form Penilaian & belum masuk Pengumuman)
        $tahap2Res = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalPengabdian->id}/evaluate", [
                'stage' => 'admin',
                'kelompok_ilmu' => 'soshum',
                'catatan' => 'Kelengkapan administrasi dan template sesuai.',
            ]);

        $tahap2Res->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos_administrasi');

        $this->proposalPengabdian->refresh();
        $this->assertNull($this->proposalPengabdian->file_form_penilaian_path);

        // 2B. Tahap 3 Reviewer Eksternal: menghasilkan file Form Penilaian Usulan (PDF)
        $extRubriks = RubrikIndikator::where('tipe_reviewer', 'eksternal')->orderBy('id')->get();
        $this->assertCount(6, $extRubriks);

        $sampleScores = [7, 6, 6, 5, 7, 7];
        $scoresPayload = [];
        foreach ($extRubriks as $idx => $rubrik) {
            $scoresPayload[$rubrik->id] = $sampleScores[$idx] ?? 6;
        }

        $tahap3Res = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposalPengabdian->id}/evaluate", [
                'stage' => 'eksternal',
                'scores' => $scoresPayload,
                'penilai_nama' => 'Ir. Suci Purwandari, M.M., Ph.D',
            ]);

        $tahap3Res->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos');

        $this->proposalPengabdian->refresh();
        $this->assertNotNull($this->proposalPengabdian->file_form_penilaian_path);
        $this->assertEquals('Ir. Suci Purwandari, M.M., Ph.D', $this->proposalPengabdian->penilai_lppm_nama);

        $formPdfRes = $this->actingAs($this->dosenHotel, 'api')
            ->get("/api/sippm/proposal/{$this->proposalPengabdian->id}/form-penilaian");
        $formPdfRes->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $formPdfRes->getContent());

        // 3. Otomatis muncul di halaman Pengumuman Hibah Internal
        $afterLolosRes = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/pengumuman/lolos-proposals');
        $afterLolosRes->assertStatus(200);
        $this->assertCount(1, $afterLolosRes->json('data'));
        $this->assertEquals($this->proposalPengabdian->id, $afterLolosRes->json('data.0.id'));

        // 4. Klik Terbitkan Pengumuman menghasilkan PDF Pengumuman Proposal Lolos beserta Lampiran
        $publishRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/pengumuman/publish-lolos', [
                'nomor_surat' => '0064/UPPM-INDO/IX/2025',
                'tgl_surat' => '2025-09-13',
                'tgl_batas_revisi' => '2025-09-14',
                'jenis_kegiatan' => 'pengabdian',
                'program_studi_id' => $this->prodiHotel->id,
                'hal_surat' => 'Pengumuman Proposal PPM Lolos Hibah Institusi 2025/2026 Ganjil',
                'nama_direktur' => 'Ir. Suci Purwandari, M.M. Ph.D',
                'nik_direktur' => '0630076601',
                'nama_ketua_uppm' => 'Dr. Ratna Susanti, S.S., M.Pd.',
                'nik_ketua_uppm' => '0617067301',
            ]);

        $publishRes->assertStatus(201)
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.jenis_pengumuman', 'hasil_lolos');

        $pengumumanId = $publishRes->json('data.id');
        $this->assertContains($this->proposalPengabdian->id, $publishRes->json('data.lampiran_proposal_ids'));

        $pengumumanPdfRes = $this->actingAs($this->dosenHotel, 'api')
            ->get("/api/sippm/pengumuman/{$pengumumanId}/pdf-lolos");
        $pengumumanPdfRes->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $pengumumanPdfRes->getContent());
    }
}
