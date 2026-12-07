<?php

namespace Tests\Feature\Sippm;

use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\MasterJenisLuaran;
use App\Models\Sippm\MasterJenisMitra;
use App\Models\Sippm\MasterKategoriLuaran;
use App\Models\Sippm\MasterSumberDana;
use App\Models\Sippm\MasterTipeMitra;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProposalAndMasterTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminLppm;
    protected User $dosenA;
    protected User $dosenB;
    protected Pegawai $pegawaiA;
    protected Pegawai $pegawaiB;
    protected PeriodeHibah $periode;
    protected SkemaKegiatan $skemaPenelitian;
    protected ProgramStudi $prodi;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->seed(\Database\Seeders\IAM\RoleSeeder::class);
        $this->seed(\Database\Seeders\IAM\PermissionSeeder::class);
        $this->seed(\Database\Seeders\SIPPM\SippmMasterSeeder::class);

        $adminLppmRole = Role::where('slug', 'admin_lppm')->firstOrFail();
        $dosenRole = Role::where('slug', 'dosen')->firstOrFail();

        $this->adminLppm = User::factory()->create(['username' => 'admin_lppm_test', 'email' => 'lppm@test.ac.id']);
        $this->adminLppm->roles()->attach($adminLppmRole);

        $this->dosenA = User::factory()->create(['username' => 'dosen_a', 'email' => 'dosena@test.ac.id']);
        $this->dosenA->roles()->attach($dosenRole);
        $this->pegawaiA = Pegawai::create([
            'user_id' => $this->dosenA->id,
            'nip' => '199001012020011001',
            'nama_lengkap' => 'Dr. Dosen A',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->dosenB = User::factory()->create(['username' => 'dosen_b', 'email' => 'dosenb@test.ac.id']);
        $this->dosenB->roles()->attach($dosenRole);
        $this->pegawaiB = Pegawai::create([
            'user_id' => $this->dosenB->id,
            'nip' => '199101012020011002',
            'nama_lengkap' => 'Dr. Dosen B',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        $this->prodi = ProgramStudi::create([
            'kode_prodi' => 'TI-01',
            'nama' => 'Teknik Informatika',
            'jenjang' => 'S1',
            'is_active' => true,
        ]);

        $this->periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026/2027',
            'nama_gelombang' => 'Gelombang 1 2026',
            'tgl_buka_proposal' => now()->subDays(5)->toDateString(),
            'tgl_tutup_proposal' => now()->addDays(30)->toDateString(),
            'is_active' => true,
        ]);

        $this->skemaPenelitian = SkemaKegiatan::create([
            'kode' => 'SKM-PEN-01',
            'nama' => 'Penelitian Dosen Pemula',
            'tipe' => 'penelitian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 25000000,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_crud_master_referensi_and_template_dokumen(): void
    {
        // 1. Create Tipe Mitra
        $resTipe = $this->actingAs($this->adminLppm, 'api')
            ->postJson('/api/sippm/master/tipe-mitra', [
                'kode' => 'TM-TEST',
                'nama' => 'Mitra Pengujian',
                'deskripsi' => 'Deskripsi tipe mitra test',
                'is_active' => true,
            ]);
        $resTipe->assertStatus(201)->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('sippm_master_tipe_mitra', ['kode' => 'TM-TEST', 'nama' => 'Mitra Pengujian']);
        $tipeId = $resTipe->json('data.id');

        // 2. Update Tipe Mitra
        $this->actingAs($this->adminLppm, 'api')
            ->putJson("/api/sippm/master/tipe-mitra/{$tipeId}", [
                'nama' => 'Mitra Pengujian Updated',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.nama', 'Mitra Pengujian Updated');

        // 3. List with pagination & meta
        $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/master/tipe-mitra?search=Updated')
            ->assertStatus(200)
            ->assertJsonStructure(['status', 'message', 'data', 'meta' => ['current_page', 'per_page', 'total', 'last_page']]);

        // 4. Delete Tipe Mitra
        $this->actingAs($this->adminLppm, 'api')
            ->deleteJson("/api/sippm/master/tipe-mitra/{$tipeId}")
            ->assertStatus(200);
        $this->assertSoftDeleted('sippm_master_tipe_mitra', ['id' => $tipeId]);

        // 5. Dosen cannot create/delete master
        $this->actingAs($this->dosenA, 'api')
            ->postJson('/api/sippm/master/sumber-dana', ['nama' => 'Unauthorized'])
            ->assertStatus(403);

        // 6. Upload Template Dokumen
        $resTpl = $this->actingAs($this->adminLppm, 'api')
            ->post('/api/sippm/master/template-dokumen', [
                'jenis_kegiatan' => 'penelitian',
                'tipe_dokumen' => 'proposal',
                'nama' => 'Template Penelitian 2026',
                'kategori' => 'Internal',
                'file' => UploadedFile::fake()->create('template.pdf', 200, 'application/pdf'),
                'is_active' => true,
            ], ['Accept' => 'application/json']);
        $resTpl->assertStatus(201)->assertJsonPath('data.nama', 'Template Penelitian 2026');
        $this->assertDatabaseHas('sippm_master_template_dokumen', ['nama' => 'Template Penelitian 2026']);
    }

    public function test_create_penelitian_and_pengabdian_proposals_with_complete_legacy_fields(): void
    {
        $tipeMitra = MasterTipeMitra::firstOrFail();
        $jenisMitra = MasterJenisMitra::firstOrFail();
        $katLuaran = MasterKategoriLuaran::firstOrFail();
        $jenisLuaran = MasterJenisLuaran::where('kategori_luaran_id', $katLuaran->id)->firstOrFail();
        $sumberDana = MasterSumberDana::firstOrFail();

        // Create Penelitian
        $resPenelitian = $this->actingAs($this->dosenA, 'api')
            ->post('/api/sippm/proposal', [
                'periode_id' => $this->periode->id,
                'jenis_kegiatan' => 'penelitian',
                'skema_id' => $this->skemaPenelitian->id,
                'ketua_pegawai_id' => $this->pegawaiA->id,
                'program_studi_id' => $this->prodi->id,
                'judul' => 'Implementasi AI untuk Analisis Akademik',
                'abstrak' => 'Ringkasan penelitian pengembangan model prediksi kelulusan mahasiswa tepat waktu.',
                'rumpun_ilmu' => 'Ilmu Komputer',
                'target_tkt' => 4,
                'anggaran_diajukan' => 15000000,
                'tgl_mulai' => '2026-08-01',
                'tgl_selesai' => '2026-12-01',
                'file_proposal' => UploadedFile::fake()->create('proposal_ai.pdf', 300, 'application/pdf'),
                'anggota' => json_encode([
                    [
                        'jenis_tim' => 'dosen',
                        'pegawai_id' => $this->pegawaiB->id,
                        'peran_dalam_tim' => 'Anggota',
                        'tugas_kegiatan' => 'Pengujian Model',
                    ],
                ]),
                'target_luaran' => json_encode([
                    [
                        'kategori_luaran_id' => $katLuaran->id,
                        'jenis_luaran_id' => $jenisLuaran->id,
                        'deskripsi' => 'Publikasi Jurnal Terakreditasi SINTA 2',
                    ],
                ]),
                'sumber_dana' => json_encode([
                    [
                        'sumber_dana_id' => $sumberDana->id,
                        'jumlah' => 15000000,
                        'keterangan' => 'Hibah Internal',
                    ],
                ]),
                'mata_kuliah_integrasi' => json_encode([
                    [
                        'program_studi_id' => $this->prodi->id,
                        'kode_mata_kuliah' => 'TI-301',
                        'nama_mata_kuliah' => 'Kecerdasan Buatan',
                        'deskripsi' => 'Integrasi modul pembelajaran berbasis kasus nyata',
                    ],
                ]),
            ], ['Accept' => 'application/json']);

        $resPenelitian->assertStatus(201)
            ->assertJsonPath('data.jenis_kegiatan', 'penelitian')
            ->assertJsonPath('data.program_studi_id', $this->prodi->id);

        $penelitianId = $resPenelitian->json('data.id');
        $this->assertDatabaseHas('sippm_proposal_kegiatan', [
            'id' => $penelitianId,
            'jenis_kegiatan' => 'penelitian',
            'tgl_mulai' => '2026-08-01',
        ]);
        $this->assertDatabaseHas('sippm_proposal_luaran', ['proposal_id' => $penelitianId]);
        $this->assertDatabaseHas('sippm_proposal_dana', ['proposal_id' => $penelitianId, 'jumlah' => 15000000]);
        $this->assertDatabaseHas('sippm_proposal_mata_kuliah', ['proposal_id' => $penelitianId, 'kode_mata_kuliah' => 'TI-301']);

        // Create Pengabdian (with location + mitra, without skema)
        $resPengabdian = $this->actingAs($this->dosenB, 'api')
            ->postJson('/api/sippm/proposal', [
                'periode_id' => $this->periode->id,
                'jenis_kegiatan' => 'pengabdian',
                'ketua_pegawai_id' => $this->pegawaiB->id,
                'program_studi_id' => $this->prodi->id,
                'judul' => 'Pelatihan Digital Marketing untuk UMKM Batik',
                'abstrak' => 'Kegiatan pengabdian kepada masyarakat dalam meningkatkan pemasaran digital UMKM.',
                'anggaran_diajukan' => 8000000,
                'tgl_mulai' => '2026-09-01',
                'tgl_selesai' => '2026-11-30',
                'tempat_pengabdian' => 'Paguyuban UMKM Batik Sejahtera',
                'alamat_pengabdian' => 'Jl. Raya Solo No. 12',
                'provinsi' => 'Jawa Tengah',
                'kabupaten_kota' => 'Kota Surakarta',
                'kecamatan' => 'Laweyan',
                'kelurahan_desa' => 'Bumi',
                'mitra' => [
                    [
                        'tipe_mitra_id' => $tipeMitra->id,
                        'jenis_mitra_id' => $jenisMitra->id,
                        'nama_mitra' => 'UMKM Batik Sejahtera',
                        'nama_pimpinan' => 'Bapak Ahmad',
                        'jabatan_pimpinan' => 'Ketua Paguyuban',
                        'alamat_mitra' => 'Laweyan, Surakarta',
                        'jarak_mitra_pt' => 5.5,
                        'kontribusi_pendanaan' => 'Tempat & Konsumsi',
                        'bidang_masalah' => 'Pemasaran online belum optimal',
                    ],
                ],
            ]);

        $resPengabdian->assertStatus(201)->assertJsonPath('data.jenis_kegiatan', 'pengabdian');
        $pengabdianId = $resPengabdian->json('data.id');
        $this->assertDatabaseHas('sippm_proposal_mitra', [
            'proposal_id' => $pengabdianId,
            'nama_mitra' => 'UMKM Batik Sejahtera',
        ]);

        // Submit Pengabdian succeeds because mitra & lokasi are complete
        $this->actingAs($this->dosenB, 'api')
            ->postJson("/api/sippm/proposal/{$pengabdianId}/submit")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'diajukan');
    }

    public function test_proposal_list_scoping_admin_sees_all_and_dosen_sees_involved_only(): void
    {
        // Proposal 1: Ketua Dosen A (no Dosen B)
        $p1 = $this->actingAs($this->dosenA, 'api')->postJson('/api/sippm/proposal', [
            'periode_id' => $this->periode->id,
            'jenis_kegiatan' => 'penelitian',
            'skema_id' => $this->skemaPenelitian->id,
            'ketua_pegawai_id' => $this->pegawaiA->id,
            'judul' => 'Proposal Khusus Dosen A',
            'abstrak' => 'Abstrak proposal milik dosen A tanpa melibatkan dosen B.',
            'rumpun_ilmu' => 'Informatika',
            'anggaran_diajukan' => 5000000,
        ])->assertStatus(201)->json('data.id');

        // Proposal 2: Ketua Dosen B, Anggota Dosen A
        $p2 = $this->actingAs($this->dosenB, 'api')->postJson('/api/sippm/proposal', [
            'periode_id' => $this->periode->id,
            'jenis_kegiatan' => 'penelitian',
            'skema_id' => $this->skemaPenelitian->id,
            'ketua_pegawai_id' => $this->pegawaiB->id,
            'judul' => 'Proposal Bersama B dan A',
            'abstrak' => 'Abstrak proposal dengan ketua B dan anggota tim dosen A.',
            'rumpun_ilmu' => 'Informatika',
            'anggaran_diajukan' => 7000000,
            'anggota' => [
                [
                    'jenis_tim' => 'dosen',
                    'pegawai_id' => $this->pegawaiA->id,
                    'peran_dalam_tim' => 'Anggota',
                    'tugas_kegiatan' => 'Peneliti Anggota',
                ],
            ],
        ])->assertStatus(201)->json('data.id');

        // Proposal 3: Ketua Dosen B (no Dosen A)
        $p3 = $this->actingAs($this->dosenB, 'api')->postJson('/api/sippm/proposal', [
            'periode_id' => $this->periode->id,
            'jenis_kegiatan' => 'penelitian',
            'skema_id' => $this->skemaPenelitian->id,
            'ketua_pegawai_id' => $this->pegawaiB->id,
            'judul' => 'Proposal Khusus Dosen B',
            'abstrak' => 'Abstrak proposal milik dosen B tanpa melibatkan dosen A.',
            'rumpun_ilmu' => 'Sistem Informasi',
            'anggaran_diajukan' => 6000000,
        ])->assertStatus(201)->json('data.id');

        // Admin sees ALL 3 proposals
        $adminList = $this->actingAs($this->adminLppm, 'api')
            ->getJson('/api/sippm/proposal')
            ->assertStatus(200);
        $adminIds = collect($adminList->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$p1, $p2, $p3], $adminIds);

        // Dosen A sees p1 (Ketua) and p2 (Anggota), does NOT see p3
        $dosenAList = $this->actingAs($this->dosenA, 'api')
            ->getJson('/api/sippm/proposal')
            ->assertStatus(200);
        $dosenAIds = collect($dosenAList->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$p1, $p2], $dosenAIds);

        // Dosen B sees p2 (Ketua) and p3 (Ketua), does NOT see p1
        $dosenBList = $this->actingAs($this->dosenB, 'api')
            ->getJson('/api/sippm/proposal')
            ->assertStatus(200);
        $dosenBIds = collect($dosenBList->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$p2, $p3], $dosenBIds);
    }
}
