<?php

namespace Tests\Feature\Sippm;

use App\Models\Module;
use App\Models\Role;
use App\Models\Siakad\Fakultas;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\PencairanDanaHibah;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SippmDashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $adminLppm;
    private User $dosenUser;
    private Pegawai $pegawaiDosen;
    private Pegawai $pegawaiLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        app(RoleSeeder::class)->run();
        app(PermissionSeeder::class)->run();

        Module::create([
            'name' => 'SIPPM',
            'code' => 'sippm',
            'description' => 'Sistem Informasi Penelitian & PkM',
            'primary_color' => '#16a34a',
            'is_active' => true,
        ]);

        $fakultas = Fakultas::create(['kode' => 'FT', 'nama' => 'Fakultas Teknik', 'is_active' => true]);
        $prodi = ProgramStudi::create([
            'fakultas_id' => $fakultas->id,
            'kode_prodi' => 'TI',
            'nama' => 'Teknologi Informasi',
            'jenjang' => 'S1',
            'is_active' => true,
        ]);

        $this->adminLppm = User::create([
            'username' => 'lppm_dash',
            'email' => 'lppm_dash@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->adminLppm->roles()->sync([Role::where('slug', 'admin_lppm')->firstOrFail()->id]);

        $this->dosenUser = User::create([
            'username' => 'dosen_dash',
            'email' => 'dosen_dash@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->dosenUser->roles()->sync([Role::where('slug', 'dosen')->firstOrFail()->id]);

        $this->pegawaiDosen = Pegawai::create([
            'user_id' => $this->dosenUser->id,
            'program_studi_id' => $prodi->id,
            'nip' => '198801012015011001',
            'nidn' => '0601018801',
            'nama_lengkap' => 'Dr. Andi Peneliti',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'aktif',
        ]);

        $userLain = User::create([
            'username' => 'dosen_other_dash',
            'email' => 'dosen_other_dash@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->pegawaiLain = Pegawai::create([
            'user_id' => $userLain->id,
            'program_studi_id' => $prodi->id,
            'nip' => '198901012015011002',
            'nidn' => '0601018902',
            'nama_lengkap' => 'Dr. Budi Kolaborator',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'aktif',
        ]);

        $periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026',
            'nama_gelombang' => 'Gelombang 1 2026',
            'tgl_buka_proposal' => now()->subDays(10)->format('Y-m-d'),
            'tgl_tutup_proposal' => now()->addDays(20)->format('Y-m-d'),
            'is_active' => true,
        ]);

        $skema = SkemaKegiatan::create([
            'kode' => 'PDUPT-01',
            'nama' => 'Penelitian Dasar',
            'tipe' => 'penelitian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 25000000,
            'is_active' => true,
        ]);

        $propDosen = ProposalKegiatan::create([
            'periode_id' => $periode->id,
            'skema_id' => $skema->id,
            'ketua_pegawai_id' => $this->pegawaiDosen->id,
            'program_studi_id' => $prodi->id,
            'kode_proposal' => 'PROP-2026-001',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Riset AI Kampus',
            'abstrak' => 'Abstrak riset AI kampus.',
            'anggaran_diajukan' => 20000000,
            'anggaran_disetujui' => 18000000,
            'status' => 'berjalan',
        ]);

        ProposalKegiatan::create([
            'periode_id' => $periode->id,
            'skema_id' => $skema->id,
            'ketua_pegawai_id' => $this->pegawaiLain->id,
            'program_studi_id' => $prodi->id,
            'kode_proposal' => 'PROP-2026-002',
            'jenis_kegiatan' => 'pengabdian',
            'judul' => 'PkM UMKM Solo',
            'abstrak' => 'Abstrak pengabdian masyarakat UMKM Solo.',
            'anggaran_diajukan' => 12000000,
            'anggaran_disetujui' => 10000000,
            'status' => 'diajukan',
        ]);

        $kontrak = KontrakKegiatan::create([
            'proposal_id' => $propDosen->id,
            'nomor_kontrak' => 'KTR-001/LPPM/2026',
            'dana_disetujui' => 18000000,
            'tgl_mulai' => now()->format('Y-m-d'),
            'tgl_selesai' => now()->addMonths(6)->format('Y-m-d'),
            'status_spk' => 'approved',
            'status' => 'aktif',
        ]);

        PencairanDanaHibah::create([
            'kontrak_id' => $kontrak->id,
            'periode_id' => $periode->id,
            'termin_ke' => 1,
            'persen_pencairan' => 70,
            'nominal' => 12600000,
            'status' => 'cair',
            'status_termin' => 'already_disburse',
        ]);

        PublikasiIlmiah::create([
            'proposal_id' => $propDosen->id,
            'pegawai_id' => $this->pegawaiDosen->id,
            'judul_artikel' => 'Artikel Sinta 2',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal TI Indonesia',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Vol 5, 2026',
            'is_verified_lppm' => true,
        ]);

        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLain->id,
            'judul_artikel' => 'Artikel Scopus Q1',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'IEEE Access',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => '2026',
            'is_verified_lppm' => true,
        ]);

        HkiDanBuku::create([
            'proposal_id' => $propDosen->id,
            'pegawai_id' => $this->pegawaiDosen->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'Aplikasi Sistem Cerdas',
            'nomor_pencatatan_isbn' => 'EC0020260099',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-06-01',
            'is_verified_lppm' => true,
        ]);
    }

    public function test_public_module_themes_returns_configured_primary_colors(): void
    {
        $res = $this->getJson('/api/modules/themes');

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment([
                'code' => 'sippm',
                'primary_color' => '#16a34a',
            ]);
    }

    public function test_admin_lppm_gets_global_sippm_dashboard_analytics(): void
    {
        Passport::actingAs($this->adminLppm);

        $res = $this->getJson('/api/sippm/dashboard/analytics?tahun=2026');

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.scope', 'global')
            ->assertJsonPath('data.summary.total_proposal', 2)
            ->assertJsonPath('data.summary.total_publikasi', 2)
            ->assertJsonPath('data.summary.publikasi_bereputasi', 1)
            ->assertJsonPath('data.summary.publikasi_sinta', 1)
            ->assertJsonPath('data.summary.total_hki_buku', 1);

        $this->assertEquals(12600000.0, (float) $res->json('data.summary.total_dana_cair'));
    }

    public function test_dosen_gets_personal_scoped_sippm_dashboard_analytics(): void
    {
        Passport::actingAs($this->dosenUser);

        $res = $this->getJson('/api/sippm/dashboard/analytics?tahun=2026');

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.scope', 'personal')
            ->assertJsonPath('data.summary.total_proposal', 1)
            ->assertJsonPath('data.summary.total_publikasi', 1)
            ->assertJsonPath('data.summary.publikasi_sinta', 1)
            ->assertJsonPath('data.summary.publikasi_bereputasi', 0);
    }

    public function test_sippm_endpoints_support_enhanced_filters_and_sorting(): void
    {
        Passport::actingAs($this->adminLppm);

        // 1. Periode status + tahun_anggaran + sort
        PeriodeHibah::create([
            'tahun_anggaran' => '2025',
            'nama_gelombang' => 'Gelombang Tutup 2025',
            'tgl_buka_proposal' => '2025-01-01',
            'tgl_tutup_proposal' => '2025-03-01',
            'is_active' => false,
        ]);

        $this->getJson('/api/sippm/periode?status=active&sort_by=nama_gelombang&sort_order=asc')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tahun_anggaran', '2026');

        $this->getJson('/api/sippm/periode?status=closed&tahun_anggaran=2025')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nama_gelombang', 'Gelombang Tutup 2025');

        // 2. Publikasi jenis_publikasi + is_verified_lppm + tahun filter
        $this->getJson('/api/sippm/luaran/publikasi?jenis_publikasi=jurnal_nasional_terakreditasi&is_verified_lppm=verified&tahun=2026')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.judul_artikel', 'Artikel Sinta 2');

        // 3. HKI jenis_luaran + tahun + verifikasi filter
        $this->getJson('/api/sippm/luaran/hki?jenis_luaran=hak_cipta&is_verified_lppm=verified&tahun=2026')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.judul', 'Aplikasi Sistem Cerdas');

        $this->getJson('/api/sippm/luaran/hki?jenis_luaran=paten')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 0);
    }
}
