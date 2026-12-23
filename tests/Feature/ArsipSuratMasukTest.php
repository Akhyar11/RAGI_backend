<?php

namespace Tests\Feature;

use App\Models\Arsip\SuratMasuk;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArsipSuratMasukTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminArsip;
    protected User $pimpinan;
    protected User $dosenUser1;
    protected User $dosenUser2;
    protected Pegawai $pegawai1;
    protected Pegawai $pegawai2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);

        $adminArsipRole = Role::where('slug', 'admin_arsip')->firstOrFail();
        $pimpinanRole = Role::where('slug', 'pimpinan')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();

        // Pastikan permission simpeg.nomor_surat.read terpasang ke dosen (seperti migration 2026_10_13_150700)
        $permSimpegNomorRead = Permission::firstOrCreate(
            ['slug' => 'simpeg.nomor_surat.read'],
            ['name' => 'Lihat Penomoran Surat Pegawai', 'module' => 'simpeg', 'action' => 'read']
        );
        $dosenRole->permissions()->syncWithoutDetaching([$permSimpegNomorRead->id]);

        $this->adminArsip = User::factory()->create([
            'email' => 'admin.arsip.sm@test.com',
            'username' => 'admin_arsip_sm',
        ]);
        $this->adminArsip->roles()->attach($adminArsipRole);

        $this->pimpinan = User::factory()->create([
            'name' => 'Direktur Kampus',
            'email' => 'direktur.sm@test.com',
            'username' => 'direktur_sm',
        ]);
        $this->pimpinan->roles()->attach($pimpinanRole);

        $this->dosenUser1 = User::factory()->create([
            'name' => 'Dr. Andi Dosen',
            'email' => 'andi.dosen@test.com',
            'username' => 'andi_dosen',
        ]);
        $this->dosenUser1->roles()->attach($dosenRole);

        $this->dosenUser2 = User::factory()->create([
            'name' => 'Dr. Bella Dosen',
            'email' => 'bella.dosen@test.com',
            'username' => 'bella_dosen',
        ]);
        $this->dosenUser2->roles()->attach($dosenRole);

        $this->pegawai1 = Pegawai::create([
            'user_id' => $this->dosenUser1->id,
            'nip' => '198801012015041001',
            'nidn' => '0601018801',
            'nama_lengkap' => 'Dr. Andi Dosen, M.Kom.',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->pegawai2 = Pegawai::create([
            'user_id' => $this->dosenUser2->id,
            'nip' => '199002022018012002',
            'nidn' => '0602029002',
            'nama_lengkap' => 'Dr. Bella Dosen, M.T.',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
            'is_active' => true,
        ]);
    }

    public function test_admin_arsip_can_create_surat_masuk_and_fetch_pegawai_options(): void
    {
        Storage::fake('public');

        $optionsResponse = $this->actingAs($this->adminArsip, 'api')
            ->getJson('/api/arsip/surat-masuk/pegawai-options?search=Andi');

        $optionsResponse->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pegawai1->id);

        $file = UploadedFile::fake()->create('undangan-lldikti.pdf', 200, 'application/pdf');

        $createResponse = $this->actingAs($this->adminArsip, 'api')
            ->post('/api/arsip/surat-masuk', [
                'nomor_surat_asal' => '123/LL6/UND/2026',
                'asal_surat' => 'LLDIKTI Wilayah VI',
                'tanggal_surat' => '2026-12-08',
                'tanggal_terima' => '2026-12-09',
                'perihal' => 'Undangan Sosialisasi Akreditasi',
                'sifat_surat' => 'penting',
                'isi_ringkas' => 'Undangan kegiatan di Semarang.',
                'file_surat' => $file,
            ], ['Accept' => 'application/json']);

        $createResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status_disposisi', 'belum_disposisi')
            ->assertJsonPath('data.has_file', true);

        $this->assertDatabaseHas('core_arsip_surat_masuk', [
            'nomor_surat_asal' => '123/LL6/UND/2026',
            'asal_surat' => 'LLDIKTI Wilayah VI',
            'status_disposisi' => 'belum_disposisi',
            'disposisi_pegawai_id' => null,
        ]);
    }

    public function test_admin_arsip_cannot_disposisi_and_pimpinan_disposisi_notifies_admin_and_pegawai(): void
    {
        $createResponse = $this->actingAs($this->adminArsip, 'api')
            ->postJson('/api/arsip/surat-masuk', [
                'nomor_surat_asal' => '456/KEMENDIKBUD/2026',
                'asal_surat' => 'Kemendikbudristek',
                'tanggal_surat' => '2026-12-08',
                'tanggal_terima' => '2026-12-09',
                'perihal' => 'Penugasan Asesor BKD',
                'sifat_surat' => 'segera',
                // Sekalipun dikirim manual via API, admin_arsip tidak bisa langsung menetapkan disposisi
                'disposisi_pegawai_id' => $this->pegawai1->id,
                'disposisi_catatan' => 'Bypass test',
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.status_disposisi', 'belum_disposisi')
            ->assertJsonPath('data.disposisi_pegawai_id', null);

        $suratId = (int) $createResponse->json('data.id');
        $surat = SuratMasuk::findOrFail($suratId);

        // Pimpinan menerima notifikasi bahwa ada surat masuk menunggu disposisi
        $this->assertDatabaseHas('core_notifications', [
            'user_id' => $this->pimpinan->id,
            'type' => 'surat_masuk_menunggu_disposisi',
            'entity_type' => 'surat_masuk',
            'entity_id' => $surat->id,
        ]);

        // Sebelum disposisi disetujui pimpinan, download Lembar Disposisi mengembalikan 400
        $this->actingAs($this->adminArsip, 'api')
            ->getJson("/api/arsip/surat-masuk/{$surat->id}/download-lembar-disposisi")
            ->assertStatus(400);

        // Admin Arsip ditolak (403) jika mencoba memanggil endpoint disposisi langsung
        $this->actingAs($this->adminArsip, 'api')
            ->postJson("/api/arsip/surat-masuk/{$surat->id}/disposisi", [
                'disposisi_pegawai_id' => $this->pegawai1->id,
                'disposisi_catatan' => 'Tidak boleh dari admin arsip',
            ])
            ->assertStatus(403);

        // 1. Pimpinan mengambil daftar pegawai & menunjuk lebih dari 1 pegawai untuk disposisi
        $this->actingAs($this->pimpinan, 'api')
            ->getJson('/api/arsip/surat-masuk/pegawai-options?search=Andi')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $disposisiResponse = $this->actingAs($this->pimpinan, 'api')
            ->postJson("/api/arsip/surat-masuk/{$surat->id}/disposisi", [
                'disposisi_pegawai_ids' => [$this->pegawai1->id, $this->pegawai2->id],
                'tanggal_acara' => '2026-12-04',
                'disposisi_catatan' => 'Mohon segera ditindaklanjuti sesuai jadwal terlampir.',
                'disposisi_catatan_lain' => 'Pengajuan WP 2 -> 15 orang.',
            ]);

        $disposisiResponse->assertStatus(200)
            ->assertJsonPath('data.disposisi_pegawai_id', $this->pegawai1->id)
            ->assertJsonPath('data.disposisi_pegawai_ids', [$this->pegawai1->id, $this->pegawai2->id])
            ->assertJsonCount(2, 'data.disposisi_pegawais')
            ->assertJsonPath('data.disposisi_by.id', $this->pimpinan->id)
            ->assertJsonPath('data.status_disposisi', 'didisposisikan')
            ->assertJsonPath('data.disposisi_catatan_lain', 'Pengajuan WP 2 -> 15 orang.')
            ->assertJsonPath('data.has_lembar_disposisi', true);

        $suratFresh = $surat->fresh();
        $this->assertNotNull($suratFresh->lembar_disposisi_path);
        $this->assertNotNull($suratFresh->lembar_disposisi_generated_at);

        // Admin ARSIP, Pimpinan, dan Pegawai penerima dapat mengunduh PDF Lembar Disposisi
        $pdfArsipResponse = $this->actingAs($this->adminArsip, 'api')
            ->get("/api/arsip/surat-masuk/{$surat->id}/download-lembar-disposisi");
        $pdfArsipResponse->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfArsipResponse->getContent());

        $pdfSimpegResponse = $this->actingAs($this->dosenUser1, 'api')
            ->get("/api/simpeg/nomor-surat/surat-masuk/{$surat->id}/download-lembar-disposisi");
        $pdfSimpegResponse->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfSimpegResponse->getContent());

        // Notifikasi kembali ke Admin Arsip dan ke kedua Pegawai yang ditunjuk
        $this->assertDatabaseHas('core_notifications', [
            'user_id' => $this->adminArsip->id,
            'type' => 'disposisi_surat_masuk_selesai',
            'entity_type' => 'surat_masuk',
            'entity_id' => $surat->id,
        ]);
        $this->assertDatabaseHas('core_notifications', [
            'user_id' => $this->dosenUser1->id,
            'type' => 'disposisi_surat_masuk',
            'entity_type' => 'surat_masuk',
            'entity_id' => $surat->id,
        ]);
        $this->assertDatabaseHas('core_notifications', [
            'user_id' => $this->dosenUser2->id,
            'type' => 'disposisi_surat_masuk',
            'entity_type' => 'surat_masuk',
            'entity_id' => $surat->id,
        ]);

        // 2. Pegawai 1 & Pegawai 2 sama-sama melihat disposisi di halaman SIMPEG Penomoran Surat (tab Surat Masuk)
        $pegawai1List = $this->actingAs($this->dosenUser1, 'api')
            ->getJson('/api/simpeg/nomor-surat/surat-masuk');

        $pegawai1List->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $surat->id)
            ->assertJsonPath('data.0.disposisi_catatan', 'Mohon segera ditindaklanjuti sesuai jadwal terlampir.');

        $pegawai2List = $this->actingAs($this->dosenUser2, 'api')
            ->getJson('/api/simpeg/nomor-surat/surat-masuk');

        $pegawai2List->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $surat->id);

        // 3. Pegawai ke-3 yang TIDAK ditunjuk tidak melihat disposisi dan ditolak saat akses detail
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();
        $dosenUser3 = User::factory()->create([
            'name' => 'Dr. Citra Dosen',
            'email' => 'citra.dosen@test.com',
            'username' => 'citra_dosen',
        ]);
        $dosenUser3->roles()->attach($dosenRole);
        Pegawai::create([
            'user_id' => $dosenUser3->id,
            'nip' => '199103032019012003',
            'nidn' => '0603039103',
            'nama_lengkap' => 'Dr. Citra Dosen, M.Pd.',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->actingAs($dosenUser3, 'api')
            ->getJson('/api/simpeg/nomor-surat/surat-masuk')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->actingAs($dosenUser3, 'api')
            ->getJson("/api/simpeg/nomor-surat/surat-masuk/{$surat->id}")
            ->assertStatus(403);

        $this->actingAs($dosenUser3, 'api')
            ->getJson("/api/simpeg/nomor-surat/surat-masuk/{$surat->id}/download-lembar-disposisi")
            ->assertStatus(403);

        // 4. Pegawai 2 (yang ikut ditunjuk) membuka detail (menandai dibaca) & Pegawai 1 memperbarui tindak lanjut
        $this->actingAs($this->dosenUser2, 'api')
            ->getJson("/api/simpeg/nomor-surat/surat-masuk/{$surat->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $surat->id);

        $this->assertNotNull($surat->fresh()->pegawai_dibaca_at);

        $tindakLanjut = $this->actingAs($this->dosenUser1, 'api')
            ->postJson("/api/simpeg/nomor-surat/surat-masuk/{$surat->id}/tindak-lanjut", [
                'status_disposisi' => 'selesai',
                'catatan_tindak_lanjut' => 'Kegiatan telah dilaksanakan dan laporan selesai.',
            ]);

        $tindakLanjut->assertStatus(200)
            ->assertJsonPath('data.status_disposisi', 'selesai')
            ->assertJsonPath('data.catatan_tindak_lanjut', 'Kegiatan telah dilaksanakan dan laporan selesai.');
    }

    public function test_unauthorized_user_cannot_manage_arsip_surat_masuk(): void
    {
        $this->actingAs($this->dosenUser1, 'api')
            ->postJson('/api/arsip/surat-masuk', [
                'nomor_surat_asal' => '999/TEST/2026',
                'asal_surat' => 'Eksternal',
                'tanggal_surat' => '2026-12-09',
                'tanggal_terima' => '2026-12-09',
                'perihal' => 'Uji Akses Ditolak',
            ])
            ->assertStatus(403);
    }

    public function test_admin_arsip_can_update_and_soft_delete_surat_masuk(): void
    {
        $surat = SuratMasuk::create([
            'nomor_agenda' => 'SM/ARSIP/2026/0002',
            'nomor_surat_asal' => '777/PEMKOT/2026',
            'asal_surat' => 'Pemkot Surakarta',
            'tanggal_surat' => '2026-12-09',
            'tanggal_terima' => '2026-12-09',
            'perihal' => 'Perihal Awal',
            'sifat_surat' => 'biasa',
            'status_disposisi' => 'belum_disposisi',
            'created_by' => $this->adminArsip->id,
        ]);

        $this->actingAs($this->adminArsip, 'api')
            ->putJson("/api/arsip/surat-masuk/{$surat->id}", [
                'perihal' => 'Perihal Revisi Undangan',
                'sifat_surat' => 'penting',
                'disposisi_pegawai_id' => $this->pegawai2->id,
                'disposisi_catatan' => 'Harap diwakili',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.perihal', 'Perihal Revisi Undangan')
            ->assertJsonPath('data.status_disposisi', 'belum_disposisi')
            ->assertJsonPath('data.disposisi_pegawai_id', null);

        $this->actingAs($this->adminArsip, 'api')
            ->deleteJson("/api/arsip/surat-masuk/{$surat->id}")
            ->assertStatus(200);

        $this->assertSoftDeleted('core_arsip_surat_masuk', ['id' => $surat->id]);
    }

    public function test_bulk_nomor_surat_accepts_status_pegawai_and_optional_penerima(): void
    {
        \App\Models\Arsip\KlasifikasiSurat::firstOrCreate(
            ['kode' => 'REK'],
            ['nama' => 'Rektorat', 'kategori' => 'unit', 'is_active' => true]
        );
        \App\Models\Arsip\KlasifikasiSurat::firstOrCreate(
            ['kode' => 'DII'],
            ['nama' => 'Surat Keputusan / Tugas', 'kategori' => 'klasifikasi', 'is_active' => true]
        );

        $bulkResponse = $this->actingAs($this->adminArsip, 'api')
            ->postJson('/api/arsip/nomor-surat', [
                'mode' => 'bulk',
                'tanggal_surat' => now()->toDateString(),
                'kode_unit' => 'REK',
                'kode_klasifikasi' => 'DII',
                'perihal' => 'Uji Terbit Sekaligus Direservasi',
                'status' => 'direservasi',
                'jumlah_nomor' => 3,
                'pegawai_id' => $this->pegawai1->id,
            ]);

        $bulkResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.status', 'direservasi')
            ->assertJsonPath('data.0.pegawai_id', $this->pegawai1->id)
            ->assertJsonPath('data.0.tujuan', null);
    }

    public function test_lembar_disposisi_renders_template_fields_and_direktur_ttd(): void
    {
        Storage::fake('public');

        $pngPixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $ttdPath = 'simpeg/tanda-tangan/2026/12/test-direktur-ttd.png';
        Storage::disk('public')->put($ttdPath, $pngPixel);

        \App\Models\Simpeg\TandaTanganPegawai::create([
            'user_id' => $this->pimpinan->id,
            'file_path' => $ttdPath,
            'tipe' => 'gambar_spesimen',
            'judul' => 'TTD Direktur',
            'qr_token' => 'test-qr-token-direktur',
            'is_active' => true,
        ]);

        $createResponse = $this->actingAs($this->adminArsip, 'api')
            ->postJson('/api/arsip/surat-masuk', [
                'nomor_surat_asal' => '1854/UDB/XI/2026',
                'asal_surat' => 'UPB',
                'tanggal_surat' => '2026-11-30',
                'tanggal_terima' => '2026-12-01',
                'tanggal_acara' => '2026-12-04',
                'perihal' => 'Undangan',
                'sifat_surat' => 'rutin',
            ]);

        $createResponse->assertStatus(201);
        $suratId = (int) $createResponse->json('data.id');

        $disposisiResponse = $this->actingAs($this->pimpinan, 'api')
            ->postJson("/api/arsip/surat-masuk/{$suratId}/disposisi", [
                'disposisi_pegawai_ids' => [$this->pegawai1->id],
                'disposisi_catatan' => 'Mohon mewakili Direktur menghadiri undangan.',
                'disposisi_catatan_lain' => 'Pengajuan WP 2 -> 15 orang.',
            ]);

        $disposisiResponse->assertStatus(200)
            ->assertJsonPath('data.has_lembar_disposisi', true);

        $surat = SuratMasuk::with(['disposisiPegawais.unitKerja', 'disposisiBy.pegawai'])->findOrFail($suratId);
        $html = view('pdf.lembar_disposisi', [
            'surat' => $surat,
            'isPenting' => false,
            'isRutin' => true,
            'isBiasa' => false,
            'tanggalTerimaFormatted' => '1 / 12 / 2026',
            'hariTanggalKegiatan' => 'Jumat / 4-12-2026',
            'recipients' => $surat->disposisiPegawais,
            'direkturNama' => $this->pimpinan->name,
            'disposisiAtFormatted' => '01/12/2026 09:00',
            'direkturTtdBase64' => app(\App\Services\Storage\FileStorageService::class)->dataUri($ttdPath, private: true),
            'perintahInformasi' => (string) $surat->disposisi_catatan,
            'catatanLain' => (string) $surat->disposisi_catatan_lain,
        ])->render();

        $this->assertStringContainsString('LEMBAR DISPOSISI', $html);
        $this->assertStringContainsString('1854/UDB/XI/2026', $html);
        $this->assertStringContainsString('UPB', $html);
        $this->assertStringContainsString('Jumat / 4-12-2026', $html);
        $this->assertStringContainsString('Pengajuan WP 2 -&gt; 15 orang.', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        $pdfResp = $this->actingAs($this->pimpinan, 'api')
            ->get("/api/arsip/surat-masuk/{$suratId}/download-lembar-disposisi");
        $pdfResp->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());
    }

    public function test_pimpinan_can_sign_disposisi_directly_via_canvas_signature_with_multiple_pegawai(): void
    {
        Storage::fake('public');

        $createResponse = $this->actingAs($this->adminArsip, 'api')
            ->postJson('/api/arsip/surat-masuk', [
                'nomor_surat_asal' => '901/UDB/XII/2026',
                'asal_surat' => 'LLDIKTI Wilayah VI',
                'tanggal_surat' => '2026-12-20',
                'tanggal_terima' => '2026-12-23',
                'tanggal_acara' => '2026-12-28',
                'perihal' => 'Rapat Koordinasi Akhir Tahun',
                'sifat_surat' => 'penting',
            ]);

        $createResponse->assertStatus(201);
        $suratId = (int) $createResponse->json('data.id');

        $pngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $disposisiResponse = $this->actingAs($this->pimpinan, 'api')
            ->postJson("/api/arsip/surat-masuk/{$suratId}/disposisi", [
                'disposisi_pegawai_ids' => [$this->pegawai1->id, $this->pegawai2->id],
                'disposisi_catatan' => 'Harap hadir bersama.',
                'disposisi_catatan_lain' => 'Koordinasikan dengan bagian umum.',
                'disposisi_ttd_signature' => $pngBase64,
            ]);

        $disposisiResponse->assertStatus(200)
            ->assertJsonPath('data.has_disposisi_ttd', true)
            ->assertJsonPath('data.has_lembar_disposisi', true)
            ->assertJsonPath('data.disposisi_pegawai_ids', [$this->pegawai1->id, $this->pegawai2->id]);

        $surat = SuratMasuk::findOrFail($suratId);
        $this->assertNotNull($surat->disposisi_ttd_path);
        Storage::disk('public')->assertExists($surat->disposisi_ttd_path);
        Storage::disk('public')->assertExists($surat->lembar_disposisi_path);

        $pdfResp = $this->actingAs($this->pimpinan, 'api')
            ->get("/api/arsip/surat-masuk/{$suratId}/download-lembar-disposisi");
        $pdfResp->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());
    }
}
