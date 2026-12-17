<?php

namespace Tests\Feature\Sippm;

use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\PengajuanPencairanKas;
use App\Models\Sikeu\UnitKas;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\MonevHibah;
use App\Models\Sippm\PencairanDanaHibah;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PencairanBundleSikeuMonevTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $adminSikeu;
    protected UnitKas $unitKas;
    protected PeriodeHibah $periodeGanjil;
    protected PeriodeHibah $periodeGenap;
    protected ProposalKegiatan $proposalGanjil;
    protected ProposalKegiatan $proposalGenap;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\SIPPM\SippmMasterSeeder::class);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $superAdminRole = Role::where('slug', 'superadmin')->firstOrFail();

        $this->adminLppm = User::factory()->create(['username' => 'lppm_pencairan']);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->adminSikeu = User::factory()->create(['username' => 'sikeu_pencairan']);
        $this->adminSikeu->roles()->attach($superAdminRole);

        $akunKas = AkunKeuangan::firstOrCreate(
            ['kode_akun' => '101.01'],
            ['nama_akun' => 'Kas Operasional Kampus', 'kelompok' => 'aset', 'saldo_normal' => 'debet']
        );
        AkunKeuangan::firstOrCreate(
            ['kode_akun' => '502.01'],
            ['nama_akun' => 'Beban Operasional', 'kelompok' => 'beban', 'saldo_normal' => 'debet']
        );

        $this->unitKas = UnitKas::create([
            'nama_kas' => 'Kas Operasional Kampus',
            'tipe_kas' => 'bank',
            'akun_keuangan_id' => $akunKas->id,
            'saldo_awal' => 500000000,
            'saldo_saat_ini' => 500000000,
            'status' => true,
        ]);

        $prodi = ProgramStudi::create([
            'kode_prodi' => 'MI-D3',
            'nama' => 'Manajemen Informatika',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);

        $dosenUser = User::factory()->create(['username' => 'dosen_monev']);
        $pegawaiDosen = Pegawai::create([
            'user_id' => $dosenUser->id,
            'nip' => '0611223344',
            'nidn' => '0611223344',
            'nama_lengkap' => 'Wahyu Tri Hastiningsih, S.Pd., M.M.',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->periodeGanjil = PeriodeHibah::create([
            'tahun_anggaran' => '2025/2026',
            'nama_gelombang' => 'Hibah Internal Ganjil 2025/2026',
            'tgl_buka_proposal' => now()->subDays(10)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(20)->toDateString(),
            'is_active' => true,
        ]);

        $this->periodeGenap = PeriodeHibah::create([
            'tahun_anggaran' => '2025/2026',
            'nama_gelombang' => 'Hibah Internal Genap 2025/2026',
            'tgl_buka_proposal' => now()->subDays(5)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(25)->toDateString(),
            'is_active' => true,
        ]);

        $skemaPkm = SkemaKegiatan::create([
            'kode' => 'SKM-PKM-MNV',
            'nama' => 'Pengabdian kepada Masyarakat Internal',
            'tipe' => 'pengabdian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 10000000,
            'is_active' => true,
        ]);

        $this->proposalGanjil = ProposalKegiatan::create([
            'periode_id' => $this->periodeGanjil->id,
            'skema_id' => $skemaPkm->id,
            'ketua_pegawai_id' => $pegawaiDosen->id,
            'program_studi_id' => $prodi->id,
            'kode_proposal' => 'PKM-2026-MNV1',
            'jenis_kegiatan' => 'pengabdian',
            'judul' => 'Pendampingan Manajemen Pemasaran UMKM Desa Singopuran',
            'abstrak' => 'Abstrak pendampingan manajemen pemasaran digital bagi pelaku UMKM.',
            'rumpun_ilmu' => 'Pemasaran',
            'anggaran_diajukan' => 3000000,
            'anggaran_disetujui' => 3000000,
            'tempat_pengabdian' => 'Desa Singopuran, Kartasura, Sukoharjo',
            'status' => 'lolos',
        ]);

        $this->proposalGenap = ProposalKegiatan::create([
            'periode_id' => $this->periodeGenap->id,
            'skema_id' => $skemaPkm->id,
            'ketua_pegawai_id' => $pegawaiDosen->id,
            'program_studi_id' => $prodi->id,
            'kode_proposal' => 'PKM-2026-MNV2',
            'jenis_kegiatan' => 'pengabdian',
            'judul' => 'Digitalisasi Pembukuan BUMDes Sukoharjo',
            'abstrak' => 'Abstrak digitalisasi pembukuan berbasis cloud.',
            'rumpun_ilmu' => 'Akuntansi',
            'anggaran_diajukan' => 4000000,
            'anggaran_disetujui' => 4000000,
            'tempat_pengabdian' => 'BUMDes Sukoharjo',
            'status' => 'lolos',
        ]);
    }

    public function test_filtered_pencairan_kirim_bundle_ke_sikeu_cairkan_sync_and_auto_monev_pdf(): void
    {
        $this->withoutExceptionHandling();

        // 1. Filter by periodeGanjil on GET /api/sippm/pencairan -> returns ONLY 1 proposal from periodeGanjil
        $resFilter = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/pencairan?periode_id={$this->periodeGanjil->id}");

        $resFilter->assertOk();
        $filteredData = $resFilter->json('data');
        $this->assertCount(1, $filteredData);
        $this->assertEquals($this->proposalGanjil->id, $filteredData[0]['proposal_id']);

        $kontrakIdGanjil = $filteredData[0]['id'];

        // 2. Kirim pengajuan bundle ONLY for the filtered item to SIKEU (with edited nominal)
        $resBundle = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/pencairan/kirim-bundle', [
                'catatan_bundle' => 'Pengajuan Pencairan Termin 1 Periode Ganjil',
                'items' => [
                    [
                        'kontrak_id' => $kontrakIdGanjil,
                        'termin_ke' => 1,
                        'nominal' => 2100000,
                        'persen_pencairan' => 70,
                        'catatan' => 'Termin 1 diverifikasi admin SIPPM',
                    ],
                ],
            ]);

        $resBundle->assertCreated()
            ->assertJsonPath('status', 'success');

        $bundleId = $resBundle->json('data.0.id');
        $this->assertNotNull($bundleId);

        $this->assertDatabaseHas('sikeu_pengajuan_pencairan_kas', [
            'id' => $bundleId,
            'jenis_pengajuan' => PengajuanPencairanKas::JENIS_KEGIATAN,
            'kategori_pengajuan' => PengajuanPencairanKas::KATEGORI_NON_BARANG,
            'sumber_type' => PengajuanPencairanKas::SUMBER_HIBAH_SIPPM,
            'kanal' => 'sippm_hibah',
            'status' => 'disetujui',
            'nominal_diajukan' => 2100000,
        ]);

        $bundleRecord = PengajuanPencairanKas::findOrFail($bundleId);
        $this->assertContains($bundleRecord->kategori_pengajuan, PengajuanPencairanKas::ALL_KATEGORI);

        $this->assertDatabaseHas('sippm_pencairan_dana_hibah', [
            'kontrak_id' => $kontrakIdGanjil,
            'periode_id' => $this->periodeGanjil->id,
            'sikeu_pengajuan_id' => $bundleId,
            'termin_ke' => 1,
            'status' => 'pengajuan',
            'status_termin' => 'waiting_disburse',
        ]);

        // Pastikan proposalGenap TIDAK ikut terkirim ke bundle
        $this->assertDatabaseMissing('sippm_pencairan_dana_hibah', [
            'periode_id' => $this->periodeGenap->id,
        ]);

        // 3. SIKEU tab Hibah Internal (SIPPM) menampilkan bundle tersebut
        $resSikeuTab = $this->actingAs($this->adminSikeu, 'api')
            ->getJson('/api/v1/sikeu/pengajuan-operasional?tab=hibah_sippm');

        $resSikeuTab->assertOk();
        $this->assertCount(1, $resSikeuTab->json('data'));
        $this->assertEquals($bundleId, $resSikeuTab->json('data.0.id'));

        // 4. Admin SIKEU mencairkan bundle
        $resCair = $this->actingAs($this->adminSikeu, 'api')
            ->postJson("/api/v1/sikeu/pengajuan-operasional/{$bundleId}/pencairan", [
                'nominal_cair' => 2100000,
                'tanggal_pencairan' => now()->toDateString(),
                'unit_kas_id' => $this->unitKas->id,
            ]);

        $this->assertSame(200, $resCair->status(), (string) $resCair->getContent());
        $resCair->assertJsonPath('data.status', 'dicairkan');

        // 5. Status Pencairan SIPPM otomatis berubah menjadi Sudah Dicairkan ('cair' / 'already_disburse')
        $pencairan = PencairanDanaHibah::where('kontrak_id', $kontrakIdGanjil)
            ->where('termin_ke', 1)
            ->firstOrFail();

        $this->assertEquals('cair', $pencairan->status);
        $this->assertEquals('already_disburse', $pencairan->status_termin);

        // 6. Proposal Termin 1 cair otomatis masuk ke halaman Monev Hibah & bisa generate PDF F-INDO-PPM-14
        $resMonevList = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/monev');

        $resMonevList->assertOk();
        $this->assertCount(1, $resMonevList->json('data'));
        $monevId = $resMonevList->json('data.0.id');

        $this->assertDatabaseHas('sippm_monev_hibah', [
            'id' => $monevId,
            'kontrak_id' => $kontrakIdGanjil,
            'proposal_id' => $this->proposalGanjil->id,
        ]);

        // Update 17 butir instrumen monev
        $resUpdateMonev = $this->actingAs($this->adminLppm, 'api')
            ->putJson("/api/sippm/monev/{$monevId}", [
                'tanggal_pelaksanaan' => '2026-08-26',
                'bidang_keahlian' => 'Pemasaran',
                'lokasi_jenis' => 'lapangan',
                'nama_alamat_lokasi' => 'Desa Singopuran, Kartasura, Sukoharjo',
                'cara_pemantauan' => 'wawancara',
                'capaian_tahapan' => 'pelaksanaan',
                'persentase_capaian' => 85,
                'kesesuaian_waktu' => true,
                'publikasi_ada' => false,
                'potensi_hki' => 'tidak_ada',
                'status_bahan_ajar' => 'direncanakan',
                'penilaian_umum' => 'Kegiatan Pengabdian kepada Masyarakat sudah dilaksanakan sesuai dengan jadwal yang ditetapkan.',
                'pemonev_nama' => 'Wahyu Tri Hastiningsih. M.M.',
                'tanggal_monev' => '2026-08-26',
            ]);

        $resUpdateMonev->assertOk()
            ->assertJsonPath('data.persentase_capaian', 85)
            ->assertJsonPath('data.status_monev', 'selesai');

        // Unduh dokumen PDF Monev
        $resPdf = $this->actingAs($this->adminLppm, 'api')
            ->get("/api/sippm/monev/{$monevId}/pdf");

        $resPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $resPdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $resPdf->getContent());

        // Pastikan PDF path tersimpan di DB
        $monevFresh = MonevHibah::findOrFail($monevId);
        $this->assertNotEmpty($monevFresh->file_monev_pdf_path);
        $this->assertEquals('selesai', $monevFresh->status_monev);

        // 7. Setelah Monev selesai -> Termin 2 (30% = 900.000) otomatis berstatus "Siap Dicairkan" (waiting_disburse)
        $this->assertDatabaseHas('sippm_pencairan_dana_hibah', [
            'kontrak_id' => $kontrakIdGanjil,
            'termin_ke' => 2,
            'persen_pencairan' => 30.00,
            'nominal' => 900000,
            'status' => 'disetujui',
            'status_termin' => 'waiting_disburse',
        ]);

        // Filter status_pencairan=siap_dicairkan mengembalikan kontrak ini
        $resReadyT2 = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/pencairan?periode_id={$this->periodeGanjil->id}&status_pencairan=siap_dicairkan");
        $resReadyT2->assertOk();
        $this->assertCount(1, $resReadyT2->json('data'));

        // 8. Alur Termin 2 sama seperti Termin 1: kirim bundle -> SIKEU cairkan -> SIPPM Termin 2 Sudah Dicairkan
        $resBundleT2 = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/pencairan/kirim-bundle', [
                'catatan_bundle' => 'Pengajuan Pencairan Termin 2 setelah Monev',
                'items' => [
                    [
                        'kontrak_id' => $kontrakIdGanjil,
                        'termin_ke' => 2,
                        'nominal' => 900000,
                        'persen_pencairan' => 30,
                    ],
                ],
            ]);
        $resBundleT2->assertCreated();
        $bundleT2Id = $resBundleT2->json('data.0.id');

        $resCairT2 = $this->actingAs($this->adminSikeu, 'api')
            ->postJson("/api/v1/sikeu/pengajuan-operasional/{$bundleT2Id}/pencairan", [
                'nominal_cair' => 900000,
                'tanggal_pencairan' => now()->toDateString(),
                'unit_kas_id' => $this->unitKas->id,
            ]);
        $this->assertSame(200, $resCairT2->status(), (string) $resCairT2->getContent());

        $termin2Fresh = PencairanDanaHibah::where('kontrak_id', $kontrakIdGanjil)
            ->where('termin_ke', 2)
            ->firstOrFail();
        $this->assertEquals('cair', $termin2Fresh->status);
        $this->assertEquals('already_disburse', $termin2Fresh->status_termin);

        // 9. Setelah Termin 2 cair -> otomatis masuk ke halaman Laporan Akhir beserta detail lengkap & luaran
        $resLaporanList = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/laporan-akhir');
        $resLaporanList->assertOk();
        $this->assertCount(1, $resLaporanList->json('data'));
        $this->assertEquals($kontrakIdGanjil, $resLaporanList->json('data.0.id'));

        $resLaporanDetail = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/laporan-akhir/{$kontrakIdGanjil}");
        $resLaporanDetail->assertOk()
            ->assertJsonPath('data.proposal.judul', 'Pendampingan Manajemen Pemasaran UMKM Desa Singopuran')
            ->assertJsonPath('data.monev.persentase_capaian', 85);
        $this->assertIsArray($resLaporanDetail->json('data.proposal.publikasi'));
        $this->assertIsArray($resLaporanDetail->json('data.proposal.hki_dan_buku'));

        $pdfLaporan = UploadedFile::fake()->createWithContent('laporan_akhir.pdf', '%PDF-1.4 sample final report');
        $resUploadAkhir = $this->actingAs($this->adminLppm, 'api')
            ->post("/api/sippm/laporan-akhir/{$kontrakIdGanjil}/upload", [
                'persentase_capaian' => 100,
                'catatan_lppm' => 'Laporan akhir lengkap beserta luaran.',
                'file_laporan' => $pdfLaporan,
            ]);
        $resUploadAkhir->assertOk()
            ->assertJsonPath('data.jenis_laporan', 'akhir')
            ->assertJsonPath('data.status_verifikasi', 'diajukan');

        $resDownloadAkhir = $this->actingAs($this->adminLppm, 'api')
            ->get("/api/sippm/laporan-akhir/{$kontrakIdGanjil}/file/laporan");
        $resDownloadAkhir->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $resDownloadAkhir->getContent());

        $resVerifyAkhir = $this->actingAs($this->adminLppm, 'api')
            ->postJson("/api/sippm/laporan-akhir/{$kontrakIdGanjil}/verify", [
                'status_verifikasi' => 'disetujui',
                'catatan_lppm' => 'Seluruh rangkaian kegiatan dan luaran dinyatakan selesai.',
            ]);
        $resVerifyAkhir->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'disetujui');

        $this->assertDatabaseHas('sippm_proposal_kegiatan', [
            'id' => $this->proposalGanjil->id,
            'status' => 'selesai',
        ]);
    }

    public function test_bukti_pembayaran_sikeu_termin_1_and_2_visible_and_downloadable_in_sippm(): void
    {
        $resFilter = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/pencairan?periode_id={$this->periodeGanjil->id}");
        $resFilter->assertOk();
        $kontrakId = $resFilter->json('data.0.id');

        // Kirim bundle Termin 1 & cairkan dengan upload bukti pembayaran oleh SIKEU
        $bundleT1Id = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/pencairan/kirim-bundle', [
                'items' => [[
                    'kontrak_id' => $kontrakId,
                    'termin_ke' => 1,
                    'nominal' => 2100000,
                    'persen_pencairan' => 70,
                ]],
            ])
            ->assertCreated()
            ->json('data.0.id');

        $buktiT1File = UploadedFile::fake()->createWithContent('bukti_t1.pdf', '%PDF-1.4 bukti transfer termin 1');
        $this->actingAs($this->adminSikeu, 'api')
            ->post("/api/v1/sikeu/pengajuan-operasional/{$bundleT1Id}/pencairan", [
                'nominal_cair' => 2100000,
                'tanggal_pencairan' => now()->toDateString(),
                'unit_kas_id' => $this->unitKas->id,
                'bukti_pencairan' => $buktiT1File,
            ])
            ->assertOk();

        // Kirim bundle Termin 2 & cairkan dengan upload bukti pembayaran oleh SIKEU
        $bundleT2Id = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/pencairan/kirim-bundle', [
                'items' => [[
                    'kontrak_id' => $kontrakId,
                    'termin_ke' => 2,
                    'nominal' => 900000,
                    'persen_pencairan' => 30,
                ]],
            ])
            ->assertCreated()
            ->json('data.0.id');

        $buktiT2File = UploadedFile::fake()->createWithContent('bukti_t2.pdf', '%PDF-1.4 bukti transfer termin 2');
        $this->actingAs($this->adminSikeu, 'api')
            ->post("/api/v1/sikeu/pengajuan-operasional/{$bundleT2Id}/pencairan", [
                'nominal_cair' => 900000,
                'tanggal_pencairan' => now()->toDateString(),
                'unit_kas_id' => $this->unitKas->id,
                'bukti_pencairan' => $buktiT2File,
            ])
            ->assertOk();

        // Index pencairan SIPPM memuat bukti_transfer & bukti_transfer_url untuk Termin 1 dan Termin 2
        $resList = $this->actingAs($this->adminLppm, 'api')
            ->getJson("/api/sippm/pencairan?periode_id={$this->periodeGanjil->id}");
        $resList->assertOk();
        $terminList = collect($resList->json('data.0.pencairan_dana'));
        $t1 = $terminList->firstWhere('termin_ke', 1);
        $t2 = $terminList->firstWhere('termin_ke', 2);

        $this->assertNotEmpty($t1['bukti_transfer']);
        $this->assertNotEmpty($t1['bukti_transfer_url']);
        $this->assertNotEmpty($t2['bukti_transfer']);
        $this->assertNotEmpty($t2['bukti_transfer_url']);

        // Endpoint lihat & download bekerja untuk Termin 1 dan Termin 2
        $resViewT1 = $this->actingAs($this->adminLppm, 'api')
            ->get("/api/sippm/pencairan/{$t1['id']}/bukti-transfer");
        $resViewT1->assertOk();
        $this->assertStringContainsString('inline;', (string) $resViewT1->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-1.4 bukti transfer termin 1', (string) $resViewT1->getContent());

        $resDownloadT2 = $this->actingAs($this->adminLppm, 'api')
            ->get("/api/sippm/pencairan/{$t2['id']}/bukti-transfer?download=1");
        $resDownloadT2->assertOk();
        $this->assertStringContainsString('attachment;', (string) $resDownloadT2->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-1.4 bukti transfer termin 2', (string) $resDownloadT2->getContent());
    }
}
