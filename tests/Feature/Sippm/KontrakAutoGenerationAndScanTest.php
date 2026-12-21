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

class KontrakAutoGenerationAndScanTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $adminHotel;
    protected User $dosen;
    protected Pegawai $pegawaiDosen;
    protected ProgramStudi $prodiHotel;
    protected ProposalKegiatan $proposal;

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

        $this->adminLppm = User::factory()->create(['username' => 'lppm_kontrak']);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->adminHotel = User::factory()->create(['username' => 'prodi_kontrak']);
        $this->adminHotel->roles()->attach($adminProdiRole);

        SippmAdminProdi::create([
            'user_id' => $this->adminHotel->id,
            'program_studi_id' => $this->prodiHotel->id,
            'jabatan' => 'Admin SIPPM D3 Perhotelan',
            'is_active' => true,
        ]);

        $this->dosen = User::factory()->create(['username' => 'dosen_kontrak']);
        $this->dosen->roles()->attach($dosenRole);

        $this->pegawaiDosen = Pegawai::create([
            'user_id' => $this->dosen->id,
            'nip' => '0630088005',
            'nidn' => '0630088005',
            'nama_lengkap' => 'Wahyu Tri Hastiningsih, S.Pd.,M.M.',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $periode = PeriodeHibah::create([
            'tahun_anggaran' => '2025/2026',
            'nama_gelombang' => 'Hibah Institusi 2025/2026 Ganjil',
            'tgl_buka_proposal' => now()->subDays(5)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(20)->toDateString(),
            'is_active' => true,
        ]);

        $skema = SkemaKegiatan::create([
            'kode' => 'SKM-PKM-01',
            'nama' => 'Pengabdian Kepada Masyarakat Internal',
            'tipe' => 'pengabdian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 10000000,
            'is_active' => true,
        ]);

        RubrikIndikator::create([
            'tipe_reviewer' => 'kaprodi',
            'nama_indikator' => 'Linieritas Topik',
            'bobot' => 100,
            'skor_minimal_default' => 80,
            'is_active' => true,
        ]);

        $this->proposal = ProposalKegiatan::create([
            'periode_id' => $periode->id,
            'skema_id' => $skema->id,
            'ketua_pegawai_id' => $this->pegawaiDosen->id,
            'program_studi_id' => $this->prodiHotel->id,
            'kode_proposal' => 'PKM-2026-TEST',
            'jenis_kegiatan' => 'pengabdian',
            'judul' => 'Pendampingan Digitalisasi bagi UMKM Kuliner Soloraya',
            'abstrak' => 'Abstrak pengabdian masyarakat UMKM Kuliner Soloraya.',
            'rumpun_ilmu' => 'Pariwisata & Kuliner',
            'target_tkt' => 3,
            'anggaran_diajukan' => 3600000,
            'tgl_mulai' => '2025-09-05',
            'tgl_selesai' => '2026-02-05',
            'file_proposal' => 'dokumen_proposal_usulan.pdf',
            'status' => 'disetujui_kaprodi',
        ]);
    }

    public function test_passed_proposal_auto_generates_kontrak_and_pdf_and_supports_scan_upload(): void
    {
        $extUser = User::factory()->create(['username' => 'ext_kontrak_test']);
        $extRole = Role::firstOrCreate(['slug' => 'reviewer_eksternal_sippm'], ['name' => 'Reviewer Eksternal SIPPM', 'is_active' => true]);
        $extUser->roles()->syncWithoutDetaching([$extRole->id]);
        $extProfile = \App\Models\Sippm\SippmReviewerEksternal::create([
            'user_id' => $extUser->id,
            'nama_lengkap' => 'Prof. Eksternal Penguji',
            'email' => $extUser->email,
            'institusi_asal' => 'Universitas Mitra',
            'kelompok_ilmu' => 'soshum',
            'is_active' => true,
        ]);

        // Tahap 2 LPPM -> lolos_administrasi + plotting reviewer eksternal (belum terbit kontrak)
        $evalTahap2 = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposal->id}/evaluate", [
                'stage' => 'admin',
                'kelompok_ilmu' => 'soshum',
                'reviewer_eksternal_id' => $extProfile->id,
            ]);

        $evalTahap2->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos_administrasi');

        $extRubriks = RubrikIndikator::where('tipe_reviewer', 'eksternal')->orderBy('id')->get();
        $scores = [];
        foreach ($extRubriks as $rubrik) {
            $scores[$rubrik->id] = 6;
        }

        // Setujui Tahap 3 Reviewer Eksternal -> lolos + otomatis buat KontrakKegiatan + PDF + tetap muncul di Pengumuman
        $evalRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/reviewer/proposals/{$this->proposal->id}/evaluate", [
                'stage' => 'eksternal',
                'scores' => $scores,
            ]);

        $evalRes->assertStatus(200)
            ->assertJsonPath('data.next_status', 'lolos');

        // Muncul di halaman Kontrak Penelitian otomatis
        $kontrakListRes = $this->actingAs($this->dosen, 'api')
            ->getJson('/api/sippm/kontrak');

        $kontrakListRes->assertStatus(200);
        $this->assertCount(1, $kontrakListRes->json('data'));
        $kontrakId = $kontrakListRes->json('data.0.id');
        $this->assertEquals('Belum Upload Scan', $kontrakListRes->json('data.0.status_spk_label'));
        $this->assertFalse($kontrakListRes->json('data.0.is_signed'));

        // Tetap muncul di Pengumuman Hibah Internal
        $lolosRes = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/pengumuman/lolos-proposals');
        $lolosRes->assertStatus(200);
        $this->assertCount(1, $lolosRes->json('data'));

        // Unduh dokumen PDF Surat Perjanjian Kontrak yang dibuat otomatis
        $pdfRes = $this->actingAs($this->dosen, 'api')
            ->get("/api/sippm/kontrak/{$kontrakId}/pdf");
        $pdfRes->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        // Upload scan kontrak bertanda tangan -> status berubah menjadi "Sudah Upload Scan"
        $scanFile = UploadedFile::fake()->createWithContent('scan_kontrak_ttd.pdf', '%PDF-1.4 sample scanned signed contract bytes');
        $uploadRes = $this->actingAs($this->dosen, 'api')
            ->post("/api/sippm/kontrak/{$kontrakId}/upload-spk-ttd", [
                'file_scan' => $scanFile,
            ]);

        $uploadRes->assertStatus(200)
            ->assertJsonPath('data.status_spk', 'uploaded')
            ->assertJsonPath('data.status_spk_label', 'Sudah Upload Scan')
            ->assertJsonPath('data.is_signed', true);

        // Lihat dokumen scan kontrak
        $viewScanRes = $this->actingAs($this->dosen, 'api')
            ->get("/api/sippm/kontrak/{$kontrakId}/scan");
        $viewScanRes->assertStatus(200);
        $this->assertNotEmpty($viewScanRes->getContent());
    }

    public function test_proposal_sippm_menus_follow_requested_order(): void
    {
        $this->seed(\Database\Seeders\IAM\ModuleSeeder::class);
        $this->seed(\Database\Seeders\IAM\MenuSeeder::class);

        $parent = Menu::where('url', '#proposal_sippm')->firstOrFail();
        $children = Menu::where('parent_id', $parent->id)->orderBy('order_index')->pluck('url')->all();

        $this->assertEquals([
            '/sippm/proposal',
            '/sippm/reviewer',
            '/sippm/pengumuman',
            '/sippm/kontrak',
            '/sippm/pencairan',
            '/sippm/monev',
            '/sippm/laporan-akhir',
        ], $children);
    }
}
