<?php

namespace Tests\Feature\Simpeg;

use App\Models\Role;
use App\Models\Simpeg\MasterJenisSertifikasi;
use App\Models\Simpeg\MasterJenisTes;
use App\Models\Simpeg\MasterPeranPelatihan;
use App\Models\Simpeg\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SimpegKompetensiDanDokumenTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $roleSuper = Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Administrator', 'is_active' => true]
        );

        $this->admin = User::factory()->create([
            'id' => 1,
            'username' => 'superadmin',
            'email' => 'admin@campus.ac.id',
        ]);
        $this->admin->roles()->attach($roleSuper->id);

        $this->pegawai = Pegawai::create([
            'user_id' => $this->admin->id,
            'nip' => 'PEG-KOMP-001',
            'nama_lengkap' => 'Dr. Dosen Penguji',
            'is_active' => true,
        ]);
    }

    public function test_dokumen_efile_hanya_menerima_ijazah_ktp_dan_kk(): void
    {
        Storage::fake('local');

        foreach (['ijazah', 'ktp', 'kk'] as $jenis) {
            $res = $this->actingAs($this->admin, 'api')
                ->postJson('/api/simpeg/dokumen', [
                    'pegawai_id' => $this->pegawai->id,
                    'nama_dokumen' => "Dokumen {$jenis}",
                    'jenis_dokumen' => $jenis,
                    'file' => UploadedFile::fake()->create("{$jenis}.pdf", 100, 'application/pdf'),
                ]);

            $res->assertStatus(201)
                ->assertJsonPath('data.jenis_dokumen', $jenis);
        }

        foreach (['sk', 'serdos', 'sertifikat', 'lainnya'] as $ditolak) {
            $res = $this->actingAs($this->admin, 'api')
                ->postJson('/api/simpeg/dokumen', [
                    'pegawai_id' => $this->pegawai->id,
                    'nama_dokumen' => "Dokumen {$ditolak}",
                    'jenis_dokumen' => $ditolak,
                    'file' => UploadedFile::fake()->create("{$ditolak}.pdf", 100, 'application/pdf'),
                ]);

            $res->assertStatus(422)
                ->assertJsonValidationErrors(['jenis_dokumen']);
        }
    }

    public function test_sertifikasi_dosen_wajib_tanggal_terbit_dan_masa_berlaku_valid(): void
    {
        $jenis = MasterJenisSertifikasi::create([
            'nama' => 'Sertifikasi Pendidik',
            'kode' => 'SERDOS',
            'is_active' => true,
        ]);

        // Gagal bila tanggal_terbit & masa_berlaku kosong
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/sertifikasi', [
                'pegawai_id' => $this->pegawai->id,
                'jenis_sertifikasi_id' => $jenis->id,
                'nama_sertifikat' => 'Serdos Profesional',
                'bidang_studi' => 'Informatika',
                'tahun_sertifikasi' => 2026,
                'penyelenggara' => 'Kemendikbud',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_terbit', 'masa_berlaku']);

        // Gagal bila masa_berlaku < tanggal_terbit
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/sertifikasi', [
                'pegawai_id' => $this->pegawai->id,
                'jenis_sertifikasi_id' => $jenis->id,
                'nama_sertifikat' => 'Serdos Profesional',
                'bidang_studi' => 'Informatika',
                'tahun_sertifikasi' => 2026,
                'tanggal_terbit' => '2026-06-01',
                'masa_berlaku' => '2026-05-01',
                'penyelenggara' => 'Kemendikbud',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['masa_berlaku']);

        // Berhasil bila valid
        $createRes = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/sertifikasi', [
                'pegawai_id' => $this->pegawai->id,
                'jenis_sertifikasi_id' => $jenis->id,
                'nama_sertifikat' => 'Serdos Profesional',
                'bidang_studi' => 'Informatika',
                'tahun_sertifikasi' => 2026,
                'tanggal_terbit' => '2026-06-01',
                'masa_berlaku' => '2031-06-01',
                'penyelenggara' => 'Kemendikbud',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.tanggal_terbit', '2026-06-01')
            ->assertJsonPath('data.masa_berlaku', '2031-06-01');

        $id = $createRes->json('data.id');

        // Update parsial dengan masa_berlaku < tanggal_terbit eksisting juga ditolak
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/simpeg/kompetensi/sertifikasi/{$id}", [
                'masa_berlaku' => '2026-01-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['masa_berlaku']);
    }

    public function test_riwayat_tes_wajib_tanggal_terbit_dan_masa_berlaku_valid(): void
    {
        $jenisTes = MasterJenisTes::create([
            'nama' => 'TOEFL ITP',
            'kode' => 'TOEFL',
            'kategori' => 'bahasa',
            'skor_min' => 310,
            'skor_max' => 677,
            'is_active' => true,
        ]);

        // Gagal bila tanggal_terbit & masa_berlaku kosong
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/tes', [
                'pegawai_id' => $this->pegawai->id,
                'jenis_tes_id' => $jenisTes->id,
                'nama_tes' => 'TOEFL Prediction',
                'penyelenggara' => 'IIEF',
                'tahun' => 2026,
                'skor' => 550,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_terbit', 'masa_berlaku']);

        // Gagal bila masa_berlaku < tanggal_terbit
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/tes', [
                'pegawai_id' => $this->pegawai->id,
                'jenis_tes_id' => $jenisTes->id,
                'nama_tes' => 'TOEFL Prediction',
                'penyelenggara' => 'IIEF',
                'tahun' => 2026,
                'skor' => 550,
                'tanggal_terbit' => '2026-06-01',
                'masa_berlaku' => '2026-05-31',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['masa_berlaku']);

        // Berhasil bila valid
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/tes', [
                'pegawai_id' => $this->pegawai->id,
                'jenis_tes_id' => $jenisTes->id,
                'nama_tes' => 'TOEFL Prediction',
                'penyelenggara' => 'IIEF',
                'tahun' => 2026,
                'skor' => 550,
                'tanggal_terbit' => '2026-06-01',
                'masa_berlaku' => '2028-06-01',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.tanggal_terbit', '2026-06-01')
            ->assertJsonPath('data.masa_berlaku', '2028-06-01');
    }

    public function test_riwayat_pelatihan_wajib_tanggal_terbit_dan_masa_berlaku_valid(): void
    {
        $peran = MasterPeranPelatihan::create([
            'nama' => 'Peserta',
            'is_active' => true,
        ]);

        // Gagal bila tanggal_terbit & masa_berlaku kosong
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/pelatihan', [
                'pegawai_id' => $this->pegawai->id,
                'nama_kegiatan' => 'Pelatihan PEKERTI',
                'peran_id' => $peran->id,
                'tanggal_mulai' => '2026-05-01',
                'penyelenggara' => 'LP3M',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_terbit', 'masa_berlaku']);

        // Gagal bila masa_berlaku < tanggal_terbit
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/pelatihan', [
                'pegawai_id' => $this->pegawai->id,
                'nama_kegiatan' => 'Pelatihan PEKERTI',
                'peran_id' => $peran->id,
                'tanggal_mulai' => '2026-05-01',
                'tanggal_terbit' => '2026-05-10',
                'masa_berlaku' => '2026-05-09',
                'penyelenggara' => 'LP3M',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['masa_berlaku']);

        // Berhasil bila valid
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/kompetensi/pelatihan', [
                'pegawai_id' => $this->pegawai->id,
                'nama_kegiatan' => 'Pelatihan PEKERTI',
                'peran_id' => $peran->id,
                'tanggal_mulai' => '2026-05-01',
                'tanggal_selesai' => '2026-05-05',
                'tanggal_terbit' => '2026-05-10',
                'masa_berlaku' => '2030-05-10',
                'penyelenggara' => 'LP3M',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.tanggal_terbit', '2026-05-10')
            ->assertJsonPath('data.masa_berlaku', '2030-05-10');
    }

    public function test_usulan_jafung_dapat_disimpan_tanpa_tanggal_selesai_berlaku(): void
    {
        \App\Models\Simpeg\MasterGolonganPangkat::firstOrCreate(
            ['kode' => 'lektor'],
            ['nama' => 'Lektor', 'urutan' => 3, 'is_active' => true]
        );

        $jafung = \App\Models\Simpeg\JabatanFungsionalAkademik::create([
            'nama' => 'Lektor (200)',
            'angka_kredit_min' => 200,
            'angka_kredit_max' => 300,
            'golongan' => 'lektor',
            'urutan' => 1,
        ]);

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/usulan-jafung', [
                'pegawai_id' => $this->pegawai->id,
                'jafung_tujuan_id' => $jafung->id,
                'nomor_sk' => 'SK/JAD/2026/001',
                'tanggal_mulai_berlaku' => '2026-07-01',
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.nomor_sk', 'SK/JAD/2026/001');

        $this->assertDatabaseHas('simpeg_usulan_jafung', [
            'pegawai_id' => $this->pegawai->id,
            'jafung_tujuan_id' => $jafung->id,
            'nomor_sk' => 'SK/JAD/2026/001',
            'tanggal_selesai_berlaku' => null,
        ]);
    }
}
