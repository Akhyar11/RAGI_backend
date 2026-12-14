<?php

namespace Tests\Feature\Sippm;

use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Fakultas;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\Sippm\SippmAdminProdi;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Iku5ProdiMonitoringAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $adminProdiA;
    protected User $dosenProdiA;
    protected User $dosenProdiB;
    protected Pegawai $pegawaiA;
    protected Pegawai $pegawaiB;
    protected Fakultas $fakultas;
    protected ProgramStudi $prodiA;
    protected ProgramStudi $prodiB;
    protected PeriodeHibah $periode;
    protected SkemaKegiatan $skemaInternal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\SIPPM\SippmMasterSeeder::class);

        $this->fakultas = Fakultas::create([
            'kode' => 'FTI',
            'nama' => 'Fakultas Teknologi Informasi',
        ]);

        $this->prodiA = ProgramStudi::create([
            'kode_prodi' => 'TRPL',
            'nama' => 'D4 Teknologi Rekayasa Perangkat Lunak',
            'jenjang' => 'D4',
            'fakultas_id' => $this->fakultas->id,
            'is_active' => true,
        ]);

        $this->prodiB = ProgramStudi::create([
            'kode_prodi' => 'HTL',
            'nama' => 'D3 Perhotelan',
            'jenjang' => 'D3',
            'fakultas_id' => $this->fakultas->id,
            'is_active' => true,
        ]);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $adminProdiRole = Role::where('slug', 'admin_sippm_prodi')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();

        $this->adminLppm = User::factory()->create(['username' => 'lppm_iku5']);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->adminProdiA = User::factory()->create(['username' => 'prodi_trpl']);
        $this->adminProdiA->roles()->attach($adminProdiRole);
        SippmAdminProdi::create([
            'user_id' => $this->adminProdiA->id,
            'program_studi_id' => $this->prodiA->id,
            'jabatan' => 'Admin SIPPM Prodi TRPL',
            'is_active' => true,
        ]);

        $this->dosenProdiA = User::factory()->create(['username' => 'dosen_trpl']);
        $this->dosenProdiA->roles()->attach($dosenRole);
        $this->pegawaiA = Pegawai::create([
            'user_id' => $this->dosenProdiA->id,
            'nip' => '199101012020011001',
            'nama_lengkap' => 'Dosen TRPL Satu',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);
        Dosen::create([
            'user_id' => $this->dosenProdiA->id,
            'pegawai_id' => $this->pegawaiA->id,
            'nidn' => '0601019101',
            'nama_lengkap' => 'Dosen TRPL Satu',
            'program_studi_id' => $this->prodiA->id,
            'is_active' => true,
        ]);

        $this->dosenProdiB = User::factory()->create(['username' => 'dosen_htl']);
        $this->dosenProdiB->roles()->attach($dosenRole);
        $this->pegawaiB = Pegawai::create([
            'user_id' => $this->dosenProdiB->id,
            'nip' => '199202022020011002',
            'nama_lengkap' => 'Dosen Perhotelan Satu',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);
        Dosen::create([
            'user_id' => $this->dosenProdiB->id,
            'pegawai_id' => $this->pegawaiB->id,
            'nidn' => '0602029202',
            'nama_lengkap' => 'Dosen Perhotelan Satu',
            'program_studi_id' => $this->prodiB->id,
            'is_active' => true,
        ]);

        $this->periode = PeriodeHibah::firstOrCreate(
            ['tahun_anggaran' => '2026', 'nama_gelombang' => 'Gelombang I 2026'],
            ['tgl_buka_proposal' => '2026-01-01', 'tgl_tutup_proposal' => '2026-12-31', 'is_active' => true]
        );

        $this->skemaInternal = SkemaKegiatan::firstOrCreate(
            ['kode' => 'SKM-IKU5'],
            ['nama' => 'Penelitian Internal Uji', 'tipe' => 'penelitian', 'sumber_dana' => 'internal', 'plafon_maksimal' => 15000000]
        );
    }

    public function test_bundle_auto_populates_siakad_prodis_enforces_publish_gate_and_exposes_published_readonly_to_all_prodi_admins(): void
    {
        // 1. Admin LPPM membuat bundle tahun 2025/2026 -> otomatis berisi 2 Prodi SIAKAD dengan is_configured = false
        $createRes = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/iku5-bundles', [
                'tahun_akademik' => '2025/2026',
                'nama_bundle' => 'Target IKU 5 TA 2025/2026',
                'keterangan' => 'Standar target resmi LPPM',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.total_prodi_count', 2)
            ->assertJsonPath('data.configured_prodi_count', 0);

        $bundleId = (int) $createRes->json('data.id');

        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sippm_iku5_bundles',
            'action' => 'create',
            'record_id' => $bundleId,
        ]);

        // 2. Selama Draft: tidak boleh dipublish jika target prodi belum lengkap (422)
        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/iku5-bundles/{$bundleId}/publish")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bundle']);

        // Selama Draft: Admin Prodi tidak melihat bundle di list dan ditolak (403) saat akses detail
        $this->actingAs($this->adminProdiA, 'api')
            ->getJson('/api/sippm/iku5-bundles')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->adminProdiA, 'api')
            ->getJson("/api/sippm/iku5-bundles/{$bundleId}")
            ->assertStatus(403);

        // 3. LPPM mengatur target Prodi A saja -> masih belum lengkap (1/2), tetap 422 saat publish
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/iku5-standards', [
                'bundle_id' => $bundleId,
                'program_studi_id' => $this->prodiA->id,
                'target_publikasi_scopus' => 2,
                'target_publikasi_sinta' => 1,
                'target_hki_paten' => 1,
                'target_buku_isbn' => 1,
                'target_hibah_dikti' => 0,
                'target_hibah_internal' => 1,
                'min_capaian_iku' => 100,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.is_configured', true);

        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/iku5-bundles/{$bundleId}/publish")
            ->assertStatus(422);

        // 4. LPPM melengkapi target Prodi B -> sekarang 2/2 lengkap -> Publish berhasil (200)
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/iku5-standards', [
                'bundle_id' => $bundleId,
                'program_studi_id' => $this->prodiB->id,
                'target_publikasi_scopus' => 3,
                'target_publikasi_sinta' => 4,
                'target_hki_paten' => 2,
                'target_buku_isbn' => 1,
                'target_hibah_dikti' => 1,
                'target_hibah_internal' => 2,
                'min_capaian_iku' => 90,
            ])
            ->assertStatus(201);

        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/iku5-bundles/{$bundleId}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.configured_prodi_count', 2);

        // Tambah data luaran & hibah Prodi A + Prodi B
        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiA->id,
            'judul_artikel' => 'AI Verification Study',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'IEEE Access',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => 'Vol. 10 (2026)',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        $pendingPub = PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiA->id,
            'judul_artikel' => 'Pending SISTER Article',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'Sensors',
            'indexing' => 'scopus_q2',
            'volume_issue_tahun' => 'Vol. 12 (2026)',
            'is_verified_lppm' => false,
            'status_verifikasi' => 'pending',
            'sumber_sinkronisasi' => 'sister',
        ]);

        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiB->id,
            'judul_artikel' => 'Hospitality Management',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Pariwisata',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Vol. 3 (2026)',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        HkiDanBuku::create([
            'pegawai_id' => $this->pegawaiA->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'Aplikasi Monitoring IKU 5',
            'nomor_pencatatan_isbn' => 'EC0020260001',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-03-10',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        ProposalKegiatan::create([
            'kode_proposal' => 'PRP-IKU5-01',
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skemaInternal->id,
            'program_studi_id' => $this->prodiA->id,
            'ketua_pegawai_id' => $this->pegawaiA->id,
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Riset Terapan TRPL',
            'abstrak' => 'Abstrak riset terapan program studi TRPL tahun 2026.',
            'rumpun_ilmu' => 'Informatika',
            'anggaran_diajukan' => 10000000,
            'anggaran_disetujui' => 9000000,
            'status' => 'didanai',
        ]);

        // 5. Setelah Published: Admin Prodi A melihat bundle di list & bisa melihat target SEMUA prodi (read-only)
        $listRes = $this->actingAs($this->adminProdiA, 'api')
            ->getJson('/api/sippm/iku5-bundles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bundleId);

        $availableYears = $listRes->json('available_years');
        $this->assertIsArray($availableYears);
        $this->assertContains('2024/2025', $availableYears);
        $this->assertContains('2035/2036', $availableYears);
        $this->assertContains('2025/2026', $listRes->json('existing_years') ?? []);

        $bundleDetailRes = $this->actingAs($this->adminProdiA, 'api')
            ->getJson("/api/sippm/iku5-bundles/{$bundleId}?sort_by=nama_prodi&sort_order=asc");

        $bundleDetailRes->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.id', $this->prodiB->id)
            ->assertJsonPath('items.0.is_own_prodi', false)
            ->assertJsonPath('items.1.id', $this->prodiA->id)
            ->assertJsonPath('items.1.is_own_prodi', true)
            ->assertJsonPath('items.1.actual_scopus', 1)
            ->assertJsonPath('items.1.pending_scopus', 1)
            ->assertJsonPath('items.1.capaian_iku', 50);

        // Monitoring global & detail lintas prodi juga terbuka read-only untuk menumbuhkan jiwa kompetitif
        $this->actingAs($this->adminProdiA, 'api')
            ->getJson('/api/sippm/iku5-monitoring?tahun_akademik=2025/2026')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->adminProdiA, 'api')
            ->getJson("/api/sippm/iku5-monitoring/{$this->prodiB->id}?tahun_akademik=2025/2026")
            ->assertOk()
            ->assertJsonPath('data.prodi.id', $this->prodiB->id);

        // 6. Admin Prodi A TETAP DILARANG mengubah bundle, sync prodi, publish, atau ubah target (403)
        $this->actingAs($this->adminProdiA, 'api')
            ->postJson('/api/sippm/iku5-bundles', [
                'tahun_akademik' => '2026/2027',
                'nama_bundle' => 'Illegal Prodi Bundle',
            ])
            ->assertStatus(403);

        $this->actingAs($this->adminProdiA, 'api')
            ->postJson("/api/sippm/iku5-bundles/{$bundleId}/unpublish")
            ->assertStatus(403);

        $this->actingAs($this->adminProdiA, 'api')
            ->postJson('/api/sippm/iku5-standards', [
                'bundle_id' => $bundleId,
                'program_studi_id' => $this->prodiA->id,
                'target_publikasi_scopus' => 0,
                'target_publikasi_sinta' => 0,
                'target_hki_paten' => 0,
                'target_buku_isbn' => 0,
            ])
            ->assertStatus(403);

        // 7. Dashboard menampilkan iku5_overview (memprioritaskan prodi binaan di urutan pertama)
        $this->actingAs($this->adminProdiA, 'api')
            ->getJson('/api/sippm/dashboard/analytics')
            ->assertOk()
            ->assertJsonPath('data.iku5_overview.scope', 'prodi')
            ->assertJsonCount(2, 'data.iku5_overview.prodi_items')
            ->assertJsonPath('data.iku5_overview.prodi_items.0.id', $this->prodiA->id)
            ->assertJsonPath('data.iku5_overview.prodi_items.0.is_own_prodi', true);

        // 8. Real-time update saat publikasi pending diverifikasi LPPM
        $pendingPub->update(['is_verified_lppm' => true, 'status_verifikasi' => 'verified']);

        $this->actingAs($this->adminProdiA, 'api')
            ->getJson("/api/sippm/iku5-monitoring/{$this->prodiA->id}?tahun_akademik=2025/2026")
            ->assertOk()
            ->assertJsonPath('data.prodi.actual_scopus', 2)
            ->assertJsonPath('data.prodi.pending_scopus', 0)
            ->assertJsonPath('data.prodi.total_actual', 4)
            ->assertJsonPath('data.prodi.capaian_iku', 67);

        // 9. Sinkronkan Prodi SIAKAD baru ke dalam bundle
        $prodiC = ProgramStudi::create([
            'kode_prodi' => 'PM',
            'nama' => 'D4 Produksi Media',
            'jenjang' => 'D4',
            'fakultas_id' => $this->fakultas->id,
            'is_active' => true,
        ]);

        $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/iku5-bundles/{$bundleId}/sync-prodi")
            ->assertOk()
            ->assertJsonPath('data.added_count', 1)
            ->assertJsonPath('data.total_prodi_count', 3)
            ->assertJsonPath('data.configured_prodi_count', 2);

        $this->assertDatabaseHas('sippm_standar_iku5_prodi', [
            'bundle_id' => $bundleId,
            'program_studi_id' => $prodiC->id,
            'is_configured' => false,
        ]);

        // 10. Dosen biasa tetap ditolak mengakses bundle & monitoring IKU 5 (403)
        $this->actingAs($this->dosenProdiA, 'api')
            ->getJson('/api/sippm/iku5-bundles')
            ->assertStatus(403);
    }

    public function test_custom_periode_akademik_prevents_overlap_and_eliminates_double_counting_across_bundles(): void
    {
        // 1. Admin LPPM mengatur Periode Akademik Khusus 2025/2026 (2025-09-01 s.d. 2026-08-31)
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/periode-akademik', [
                'tahun_akademik' => '2025/2026',
                'semester' => 'tahunan',
                'nama_periode' => 'Periode Khusus TA 2025/2026',
                'tanggal_mulai' => '2025-09-01',
                'tanggal_selesai' => '2026-08-31',
                'is_active' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.tahun_akademik', '2025/2026');

        // 2. Overlap tanggal untuk periode aktif kedua (2026-08-15 s.d. 2027-08-31) WAJIB ditolak (422)
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/periode-akademik', [
                'tahun_akademik' => '2026/2027',
                'semester' => 'tahunan',
                'nama_periode' => 'Periode Bertabrakan',
                'tanggal_mulai' => '2026-08-15',
                'tanggal_selesai' => '2027-08-31',
                'is_active' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_mulai']);

        // 3. Buat Periode Akademik Khusus 2026/2027 non-overlap (2026-09-01 s.d. 2027-08-31) -> sukses
        $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/periode-akademik', [
                'tahun_akademik' => '2026/2027',
                'semester' => 'tahunan',
                'nama_periode' => 'Periode Khusus TA 2026/2027',
                'tanggal_mulai' => '2026-09-01',
                'tanggal_selesai' => '2027-08-31',
                'is_active' => true,
            ])
            ->assertStatus(201);

        // 4. Buat dua bundle berturut-turut (2025/2026 dan 2026/2027)
        $bundle1Id = (int) $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/iku5-bundles', [
                'tahun_akademik' => '2025/2026',
                'nama_bundle' => 'Target IKU 5 TA 2025/2026',
            ])
            ->assertStatus(201)
            ->json('data.id');

        $bundle2Id = (int) $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/iku5-bundles', [
                'tahun_akademik' => '2026/2027',
                'nama_bundle' => 'Target IKU 5 TA 2026/2027',
            ])
            ->assertStatus(201)
            ->json('data.id');

        // 5. Tambahkan luaran dengan tahun kalender sama (2026), tetapi tanggal jatuh di periode berbeda:
        //    - Tanggal 2026-03-10 -> masuk TA 2025/2026 saja
        //    - Tanggal 2026-10-15 -> masuk TA 2026/2027 saja
        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiA->id,
            'judul_artikel' => 'Artikel Periode 2025/2026',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'IEEE',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => 'Vol. 1 (2026)',
            'tgl_terbit' => '2026-03-10',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiA->id,
            'judul_artikel' => 'Artikel Periode 2026/2027',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'ACM',
            'indexing' => 'scopus_q2',
            'volume_issue_tahun' => 'Vol. 2 (2026)',
            'tgl_terbit' => '2026-10-15',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        HkiDanBuku::create([
            'pegawai_id' => $this->pegawaiA->id,
            'jenis_luaran' => 'paten',
            'judul' => 'Paten Periode 2025/2026',
            'nomor_pencatatan_isbn' => 'P00202601',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-04-05',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        HkiDanBuku::create([
            'pegawai_id' => $this->pegawaiA->id,
            'jenis_luaran' => 'buku_ajar',
            'judul' => 'Buku Periode 2026/2027',
            'nomor_pencatatan_isbn' => '978-602-0001-01-1',
            'penerbit_lembaga' => 'Penerbit Kampus',
            'tgl_terbit_catat' => '2026-11-20',
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
        ]);

        // Publikasi SISTER tanpa tanggal & tanpa tahun ('Tahun Tidak Diketahui') tidak boleh ikut terhitung via created_at
        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiA->id,
            'sister_id' => 'pub-iku5-undated-unknown',
            'judul_artikel' => 'Artikel SISTER Tanpa Tahun',
            'jenis_publikasi' => 'jurnal_internasional_bereputasi',
            'nama_jurnal_prosiding' => 'IEEE',
            'indexing' => 'scopus_q1',
            'volume_issue_tahun' => 'Tahun Tidak Diketahui',
            'tgl_terbit' => null,
            'is_verified_lppm' => true,
            'status_verifikasi' => 'verified',
            'sumber_sinkronisasi' => 'sister',
        ]);

        // 6. Verifikasi Bundle 2025/2026 HANYA menghitung luaran bertanggal 2025-09-01..2026-08-31 (1 Scopus, 1 HKI, 0 Buku)
        $b1Res = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/iku5-bundles/{$bundle1Id}?sort_by=nama_prodi&sort_order=asc");
        $b1Res->assertOk()
            ->assertJsonPath('periode_akademik_ranges.0.tanggal_mulai', '2025-09-01')
            ->assertJsonPath('periode_akademik_ranges.0.tanggal_selesai', '2026-08-31');

        $prodiABundle1 = collect($b1Res->json('items'))->firstWhere('id', $this->prodiA->id);
        $this->assertSame(1, $prodiABundle1['actual_scopus']);
        $this->assertSame(1, $prodiABundle1['actual_hki']);
        $this->assertSame(0, $prodiABundle1['actual_buku']);

        // 7. Verifikasi Bundle 2026/2027 HANYA menghitung luaran bertanggal 2026-09-01..2027-08-31 (1 Scopus, 0 HKI, 1 Buku)
        $b2Res = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/iku5-bundles/{$bundle2Id}?sort_by=nama_prodi&sort_order=asc");
        $b2Res->assertOk()
            ->assertJsonPath('periode_akademik_ranges.0.tanggal_mulai', '2026-09-01')
            ->assertJsonPath('periode_akademik_ranges.0.tanggal_selesai', '2027-08-31');

        $prodiABundle2 = collect($b2Res->json('items'))->firstWhere('id', $this->prodiA->id);
        $this->assertSame(1, $prodiABundle2['actual_scopus']);
        $this->assertSame(0, $prodiABundle2['actual_hki']);
        $this->assertSame(1, $prodiABundle2['actual_buku']);
    }
}
