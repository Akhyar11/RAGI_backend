<?php

namespace Tests\Feature\Sippm;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\PengajuanPencairanKas;
use App\Models\Sikeu\UnitKas;
use App\Models\Simpeg\JabatanFungsionalAkademik;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HibahPublikasi;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HibahPublikasiTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $adminSikeu;
    protected User $dosenAsistenAhli;
    protected User $dosenLektor;
    protected User $dosenLektorKepala;
    protected User $dosenGuruBesar;

    protected Pegawai $pegawaiLektor;
    protected Pegawai $pegawaiLektorKepala;
    protected Pegawai $pegawaiGuruBesar;

    protected JabatanFungsionalAkademik $jafungAsistenAhli;
    protected JabatanFungsionalAkademik $jafungLektor;
    protected JabatanFungsionalAkademik $jafungLektorKepala;
    protected JabatanFungsionalAkademik $jafungGuruBesar;

    protected UnitKas $unitKas;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\IAM\MenuSeeder::class);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();
        $superAdminRole = Role::where('slug', 'superadmin')->firstOrFail();

        $this->jafungAsistenAhli = JabatanFungsionalAkademik::create(['nama' => 'Asisten Ahli', 'urutan' => 1]);
        $this->jafungLektor = JabatanFungsionalAkademik::create(['nama' => 'Lektor', 'urutan' => 2]);
        $this->jafungLektorKepala = JabatanFungsionalAkademik::create(['nama' => 'Lektor Kepala', 'urutan' => 3]);
        $this->jafungGuruBesar = JabatanFungsionalAkademik::create(['nama' => 'Guru Besar', 'urutan' => 4]);

        $this->adminLppm = User::factory()->create(['username' => 'admin_uppm_hp', 'name' => 'Admin UPPM']);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->adminSikeu = User::factory()->create(['username' => 'admin_sikeu_hp', 'name' => 'Admin SIKEU']);
        $this->adminSikeu->roles()->attach($superAdminRole);

        $this->dosenAsistenAhli = User::factory()->create(['username' => 'dosen_aa_hp', 'name' => 'Dosen AA']);
        $this->dosenAsistenAhli->roles()->attach($dosenRole);
        Pegawai::create([
            'user_id' => $this->dosenAsistenAhli->id,
            'nip' => '199201012020011001',
            'nama_lengkap' => 'Dosen Asisten Ahli, M.Kom.',
            'jenis_pegawai' => 'dosen',
            'jabatan_fungsional_id' => $this->jafungAsistenAhli->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->dosenLektor = User::factory()->create(['username' => 'dosen_lektor_hp', 'name' => 'Dosen Lektor']);
        $this->dosenLektor->roles()->attach($dosenRole);
        $this->pegawaiLektor = Pegawai::create([
            'user_id' => $this->dosenLektor->id,
            'nip' => '198701012015011002',
            'nama_lengkap' => 'Dr. Andi Lektor, M.T.',
            'jenis_pegawai' => 'dosen',
            'jabatan_fungsional_id' => $this->jafungLektor->id,
            'nama_bank' => 'BNI',
            'nomor_rekening' => '1122334455',
            'nama_rekening' => 'Dr. Andi Lektor, M.T.',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->dosenLektorKepala = User::factory()->create(['username' => 'dosen_lk_hp', 'name' => 'Dosen LK']);
        $this->dosenLektorKepala->roles()->attach($dosenRole);
        $this->pegawaiLektorKepala = Pegawai::create([
            'user_id' => $this->dosenLektorKepala->id,
            'nip' => '198001012010011003',
            'nama_lengkap' => 'Dr. Budi Lektor Kepala, M.Si.',
            'jenis_pegawai' => 'dosen',
            'jabatan_fungsional_id' => $this->jafungLektorKepala->id,
            'nama_bank' => 'Mandiri',
            'nomor_rekening' => '9988776655',
            'nama_rekening' => 'Dr. Budi Lektor Kepala, M.Si.',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->dosenGuruBesar = User::factory()->create(['username' => 'dosen_gb_hp', 'name' => 'Prof. Citra']);
        $this->dosenGuruBesar->roles()->attach($dosenRole);
        $this->pegawaiGuruBesar = Pegawai::create([
            'user_id' => $this->dosenGuruBesar->id,
            'nip' => '197501012005012004',
            'nama_lengkap' => 'Prof. Dr. Citra Guru Besar',
            'jenis_pegawai' => 'dosen',
            'jabatan_fungsional_id' => $this->jafungGuruBesar->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $akunKas = AkunKeuangan::firstOrCreate(
            ['kode_akun' => '101.01'],
            ['nama_akun' => 'Kas Operasional Kampus', 'kelompok' => 'aset', 'saldo_normal' => 'debet']
        );
        AkunKeuangan::firstOrCreate(
            ['kode_akun' => '502.01'],
            ['nama_akun' => 'Beban Hibah', 'kelompok' => 'beban', 'saldo_normal' => 'debet']
        );

        $this->unitKas = UnitKas::create([
            'nama_kas' => 'Kas Operasional Hibah',
            'tipe_kas' => 'bank',
            'akun_keuangan_id' => $akunKas->id,
            'saldo_awal' => 200000000,
            'saldo_saat_ini' => 200000000,
            'status' => true,
        ]);
    }

    private function extractChildMenuUrls(array $menus): array
    {
        $urls = [];
        foreach ($menus as $menu) {
            if (! empty($menu['url'])) {
                $urls[] = $menu['url'];
            }
            if (! empty($menu['children'])) {
                foreach ($menu['children'] as $child) {
                    if (! empty($child['url'])) {
                        $urls[] = $child['url'];
                    }
                }
            }
        }

        return $urls;
    }

    public function test_sippm_menu_renamed_and_hibah_publikasi_visibility_matches_jabatan_fungsional(): void
    {
        // Admin LPPM sees HIBAH PROPOSAL and both HIBAH PUBLIKASI child menus
        $adminMenus = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/menus/my-menus?module=sippm')
            ->assertStatus(200)
            ->json('data');

        $groupNames = array_column($adminMenus, 'name');
        $this->assertContains('HIBAH PROPOSAL', $groupNames);
        $this->assertNotContains('MANAJEMEN PROPOSAL', $groupNames);
        $this->assertContains('HIBAH PUBLIKASI', $groupNames);

        $adminUrls = $this->extractChildMenuUrls($adminMenus);
        $this->assertContains('/sippm/hibah-publikasi/syarat-lk-gb', $adminUrls);
        $this->assertContains('/sippm/hibah-publikasi/kewajiban-lk', $adminUrls);

        // Asisten Ahli sees neither Hibah Publikasi submenu
        $aaMenus = $this->actingAs($this->dosenAsistenAhli, 'api')
            ->getJson('/api/menus/my-menus?module=sippm')
            ->assertStatus(200)
            ->json('data');
        $aaUrls = $this->extractChildMenuUrls($aaMenus);
        $this->assertNotContains('/sippm/hibah-publikasi/syarat-lk-gb', $aaUrls);
        $this->assertNotContains('/sippm/hibah-publikasi/kewajiban-lk', $aaUrls);
        $this->assertNotContains('HIBAH PUBLIKASI', array_column($aaMenus, 'name'));

        // Lektor sees ONLY Syarat LK/GB
        $lektorMenus = $this->actingAs($this->dosenLektor, 'api')
            ->getJson('/api/menus/my-menus?module=sippm')
            ->assertStatus(200)
            ->json('data');
        $lektorUrls = $this->extractChildMenuUrls($lektorMenus);
        $this->assertContains('/sippm/hibah-publikasi/syarat-lk-gb', $lektorUrls);
        $this->assertNotContains('/sippm/hibah-publikasi/kewajiban-lk', $lektorUrls);

        // Lektor Kepala sees ONLY Kewajiban LK
        $lkMenus = $this->actingAs($this->dosenLektorKepala, 'api')
            ->getJson('/api/menus/my-menus?module=sippm')
            ->assertStatus(200)
            ->json('data');
        $lkUrls = $this->extractChildMenuUrls($lkMenus);
        $this->assertNotContains('/sippm/hibah-publikasi/syarat-lk-gb', $lkUrls);
        $this->assertContains('/sippm/hibah-publikasi/kewajiban-lk', $lkUrls);

        // Guru Besar also counts as Lektor Kepala ke atas -> sees ONLY Kewajiban LK
        $gbMenus = $this->actingAs($this->dosenGuruBesar, 'api')
            ->getJson('/api/menus/my-menus?module=sippm')
            ->assertStatus(200)
            ->json('data');
        $gbUrls = $this->extractChildMenuUrls($gbMenus);
        $this->assertNotContains('/sippm/hibah-publikasi/syarat-lk-gb', $gbUrls);
        $this->assertContains('/sippm/hibah-publikasi/kewajiban-lk', $gbUrls);
    }

    public function test_syarat_lk_gb_filters_verified_publications_and_locks_lifetime_after_approval_and_syncs_sikeu(): void
    {
        // Verified Sinta 2 (eligible)
        $pubEligibleSinta2 = PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektor->id,
            'judul_artikel' => 'Artikel Sinta 2 Verified',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Vokasi Indonesia',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Vol 5, 2026',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        // Unverified Scopus Q1 (MUST NOT appear)
        $pubUnverified = PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektor->id,
            'judul_artikel' => 'Artikel Scopus Unverified',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'IEEE Access',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => '2026',
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
        ]);

        // Verified Sinta 3 (MUST NOT appear)
        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektor->id,
            'judul_artikel' => 'Artikel Sinta 3 Verified',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Sinta 3',
            'indexing' => 'sinta_3',
            'volume_issue_tahun' => '2026',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        // Another lecturer's verified Scopus Q1 (MUST NOT appear)
        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektorKepala->id,
            'judul_artikel' => 'Artikel Milik Dosen Lain',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'Elsevier',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => '2026',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        $eligibleRes = $this->actingAs($this->dosenLektor, 'api')
            ->getJson('/api/sippm/hibah-publikasi/syarat-lk-gb/eligible-publikasi');
        $eligibleRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pubEligibleSinta2->id);

        // Unverified publication rejected on direct POST
        $this->actingAs($this->dosenLektor, 'api')
            ->post('/api/sippm/hibah-publikasi/syarat-lk-gb', [
                'publikasi_id' => $pubUnverified->id,
                'dokumen_pendukung' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Submit valid Sinta 2 application
        $submitRes = $this->actingAs($this->dosenLektor, 'api')
            ->post('/api/sippm/hibah-publikasi/syarat-lk-gb', [
                'publikasi_id' => $pubEligibleSinta2->id,
                'dokumen_pendukung' => UploadedFile::fake()->create('loa-sinta2.pdf', 150, 'application/pdf'),
                'catatan_pengusul' => 'Mohon diverifikasi.',
            ], ['Accept' => 'application/json']);

        $submitRes->assertStatus(201)
            ->assertJsonPath('data.status', 'menunggu_verifikasi')
            ->assertJsonPath('data.has_dokumen_pendukung', true);

        $hibahId = (int) $submitRes->json('data.id');

        // Admin UPPM receives notification
        $this->assertDatabaseHas('core_notifications', [
            'user_id' => $this->adminLppm->id,
            'type' => 'hibah_publikasi_menunggu_verifikasi',
            'entity_id' => $hibahId,
        ]);

        // Test rejection allows resubmitting without lifetime lock
        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/hibah-publikasi/{$hibahId}/verify", [
                'action' => 'tolak',
                'catatan_verifikasi' => 'Dokumen LoA kurang jelas.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ditolak');

        // After rejection, lecturer can resubmit the same publication
        $resubmitRes = $this->actingAs($this->dosenLektor, 'api')
            ->post('/api/sippm/hibah-publikasi/syarat-lk-gb', [
                'publikasi_id' => $pubEligibleSinta2->id,
                'dokumen_pendukung' => UploadedFile::fake()->create('loa-jelas.pdf', 180, 'application/pdf'),
            ], ['Accept' => 'application/json']);

        $resubmitRes->assertStatus(201);
        $hibahId2 = (int) $resubmitRes->json('data.id');

        // Admin UPPM approves with nominal -> creates 1-per-1 SIKEU Pengajuan (Tab Hibah Internal)
        $approveRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/hibah-publikasi/{$hibahId2}/verify", [
                'action' => 'setujui',
                'nominal_disetujui' => 8500000,
                'catatan_verifikasi' => 'Disetujui penuh.',
            ]);

        $approveRes->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.nominal_disetujui', '8500000.00');

        $sikeuId = (int) $approveRes->json('data.sikeu_pengajuan_id');
        $this->assertGreaterThan(0, $sikeuId);

        $this->assertDatabaseHas('sikeu_pengajuan_pencairan_kas', [
            'id' => $sikeuId,
            'sumber_type' => PengajuanPencairanKas::SUMBER_HIBAH_SIPPM,
            'kanal' => 'sippm_hibah_publikasi',
            'nominal_disetujui' => 8500000,
            'status' => 'disetujui',
            'nama_bank_penerima' => 'BNI',
            'nomor_rekening_penerima' => '1122334455',
        ]);

        // Appears in SIKEU Tab Hibah Internal (hibah_sippm)
        $sikeuListRes = $this->actingAs($this->adminSikeu, 'api')
            ->getJson('/api/v1/sikeu/pengajuan-operasional?tab=hibah_sippm');
        $sikeuListRes->assertStatus(200);
        $sikeuIds = collect($sikeuListRes->json('data'))->pluck('id')->all();
        $this->assertContains($sikeuId, $sikeuIds);

        // Lecturer notification on approval
        $this->assertDatabaseHas('core_notifications', [
            'user_id' => $this->dosenLektor->id,
            'type' => 'hibah_publikasi_disetujui',
            'entity_id' => $hibahId2,
        ]);

        // Now menu disappears and access is blocked permanently (1x seumur hidup)
        $menusAfter = $this->actingAs($this->dosenLektor, 'api')
            ->getJson('/api/menus/my-menus?module=sippm')
            ->assertStatus(200)
            ->json('data');
        $this->assertNotContains('/sippm/hibah-publikasi/syarat-lk-gb', $this->extractChildMenuUrls($menusAfter));

        $this->actingAs($this->dosenLektor, 'api')
            ->getJson('/api/sippm/hibah-publikasi/syarat-lk-gb')
            ->assertStatus(403);

        // When SIKEU disburses funds, HibahPublikasi status syncs to cair
        $this->actingAs($this->adminSikeu, 'api')
            ->post("/api/v1/sikeu/pengajuan-operasional/{$sikeuId}/pencairan", [
                'nominal_cair' => 8500000,
                'tanggal_pencairan' => now()->toDateString(),
                'unit_kas_id' => $this->unitKas->id,
                'bukti_pencairan' => UploadedFile::fake()->create('resi-transfer.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $this->assertDatabaseHas('sippm_hibah_publikasi', [
            'id' => $hibahId2,
            'status' => HibahPublikasi::STATUS_CAIR,
        ]);
    }

    public function test_kewajiban_lk_enforces_scopus_q1_q4_3_year_cooldown_and_blocks_reused_approved_title(): void
    {
        // Verified Sinta 1 (MUST NOT appear in Kewajiban LK, only Scopus Q1-Q4)
        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektorKepala->id,
            'judul_artikel' => 'Artikel Sinta 1 LK',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Sinta 1',
            'indexing' => 'sinta_1',
            'volume_issue_tahun' => '2026',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        $pubScopus1 = PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektorKepala->id,
            'judul_artikel' => 'Scopus Q1 Pertama',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'Nature Sci Rep',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => '2024',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        $pubScopus2 = PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiLektorKepala->id,
            'judul_artikel' => 'Scopus Q2 Kedua',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'IEEE IoT',
            'indexing' => 'scopus_q2',
            'volume_issue_tahun' => '2026',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        // Only Scopus Q1 & Q2 appear
        $this->actingAs($this->dosenLektorKepala, 'api')
            ->getJson('/api/sippm/hibah-publikasi/kewajiban-lk/eligible-publikasi')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Simulate previous approval 2 years ago (e.g., currentYear - 2 -> blocked until currentYear + 1)
        $twoYearsAgo = now()->year - 2;
        HibahPublikasi::create([
            'kode_pengajuan' => 'HP-KLK-OLD-0001',
            'jenis_hibah' => HibahPublikasi::JENIS_KEWAJIBAN_LK,
            'pegawai_id' => $this->pegawaiLektorKepala->id,
            'user_id' => $this->dosenLektorKepala->id,
            'publikasi_id' => $pubScopus1->id,
            'judul_publikasi_snapshot' => $pubScopus1->judul_artikel,
            'indexing_snapshot' => 'scopus_q1',
            'jabatan_fungsional_snapshot' => 'Lektor Kepala',
            'status' => HibahPublikasi::STATUS_DISETUJUI,
            'nominal_disetujui' => 15000000,
            'tahun_disetujui' => $twoYearsAgo,
            'verified_by' => $this->adminLppm->id,
            'verified_at' => now()->subYears(2),
        ]);

        $eligibilityDuringCooldown = $this->actingAs($this->dosenLektorKepala, 'api')
            ->getJson('/api/sippm/hibah-publikasi/kewajiban-lk/eligibility');
        $eligibilityDuringCooldown->assertStatus(200)
            ->assertJsonPath('data.can_submit', false)
            ->assertJsonPath('data.last_approved_year', $twoYearsAgo)
            ->assertJsonPath('data.next_eligible_year', $twoYearsAgo + 3);

        // Submission during cooldown fails with 422
        $this->actingAs($this->dosenLektorKepala, 'api')
            ->post('/api/sippm/hibah-publikasi/kewajiban-lk', [
                'publikasi_id' => $pubScopus2->id,
                'dokumen_pendukung' => UploadedFile::fake()->create('dok.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Backdate approved year to 3 years ago (e.g. 2027 -> 2030 = currentYear - 3) -> eligible!
        DB::table('sippm_hibah_publikasi')
            ->where('kode_pengajuan', 'HP-KLK-OLD-0001')
            ->update(['tahun_disetujui' => now()->year - 3]);

        // Even after 3 years, pubScopus1 (already approved) is NOT in eligible list
        $eligibleAfter3Years = $this->actingAs($this->dosenLektorKepala, 'api')
            ->getJson('/api/sippm/hibah-publikasi/kewajiban-lk/eligible-publikasi');
        $eligibleAfter3Years->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pubScopus2->id);

        // Trying to submit pubScopus1 directly is blocked
        $this->actingAs($this->dosenLektorKepala, 'api')
            ->post('/api/sippm/hibah-publikasi/kewajiban-lk', [
                'publikasi_id' => $pubScopus1->id,
                'dokumen_pendukung' => UploadedFile::fake()->create('dup.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Submitting pubScopus2 succeeds!
        $this->actingAs($this->dosenLektorKepala, 'api')
            ->post('/api/sippm/hibah-publikasi/kewajiban-lk', [
                'publikasi_id' => $pubScopus2->id,
                'dokumen_pendukung' => UploadedFile::fake()->create('scopus-q2.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.jenis_hibah', 'kewajiban_lk');
    }
}
