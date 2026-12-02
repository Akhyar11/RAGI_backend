<?php

namespace Tests\Feature\Simpeg;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Simpeg\MasterKategoriKegiatanTugas;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\SuratTugas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PelaporanSuratTugasTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $dosenUser;
    protected User $tendikUser;
    protected Pegawai $dosen;
    protected Pegawai $tendik;
    protected MasterKategoriKegiatanTugas $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        Storage::fake('public');
        Storage::fake('local');

        $roleSuper = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Administrator', 'is_active' => true]);
        $roleDosen = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen', 'is_active' => true]);
        $roleTendik = Role::firstOrCreate(['slug' => 'tendik'], ['name' => 'Tendik', 'is_active' => true]);

        foreach (['simpeg.surat_tugas.read', 'simpeg.surat_tugas.create', 'simpeg.surat_tugas.update', 'simpeg.surat_tugas.delete'] as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'simpeg', 'action' => explode('.', $slug)[2]]);
            $roleDosen->permissions()->syncWithoutDetaching([$perm->id]);
            $roleTendik->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->admin = User::factory()->create([
            'username' => 'admin.simpeg',
            'email' => 'admin.simpeg@campus.ac.id',
        ]);
        $this->admin->roles()->attach($roleSuper->id);

        $this->dosenUser = User::factory()->create([
            'username' => 'dosen.pelapor',
            'email' => 'dosen.pelapor@campus.ac.id',
        ]);
        $this->dosenUser->roles()->attach($roleDosen->id);

        $this->tendikUser = User::factory()->create([
            'username' => 'tendik.anggota',
            'email' => 'tendik.anggota@campus.ac.id',
        ]);
        $this->tendikUser->roles()->attach($roleTendik->id);

        $this->dosen = Pegawai::create([
            'user_id' => $this->dosenUser->id,
            'nip' => 'DSN-001',
            'nama_lengkap' => 'Dr. Pelapor Utama',
            'jenis_pegawai' => 'dosen',
            'is_active' => true,
        ]);

        $this->tendik = Pegawai::create([
            'user_id' => $this->tendikUser->id,
            'nip' => 'TND-001',
            'nama_lengkap' => 'Budi Anggota Tendik',
            'jenis_pegawai' => 'tendik',
            'is_active' => true,
        ]);

        $this->kategori = MasterKategoriKegiatanTugas::create([
            'kode' => 'SEMNAS',
            'nama' => 'Seminar & Konferensi',
            'urutan' => 1,
            'is_active' => true,
        ]);
    }

    public function test_dosen_dapat_melaporkan_kegiatan_selesai_dengan_anggota_dan_lpj(): void
    {
        // Validasi: file_lpj wajib, file_surat_tugas opsional
        $this->actingAs($this->dosenUser, 'api')
            ->postJson('/api/simpeg/pelaporan-surat-tugas', [
                'pegawai_id' => $this->dosen->id,
                'kategori_kegiatan_id' => $this->kategori->id,
                'nomor_surat' => '012/ST/REK/XII/2026',
                'nama_kegiatan' => 'Seminar Nasional Teknologi',
                'lokasi_tujuan' => 'Surakarta',
                'tanggal_mulai' => '2026-11-20',
                'tanggal_selesai' => '2026-11-21',
                'laporan_kegiatan' => 'Kegiatan telah dilaksanakan dengan baik dan selesai.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file_lpj']);

        // Kirim pelaporan lengkap (tanpa scan surat tugas karena opsional, dengan anggota tendik)
        $res = $this->actingAs($this->dosenUser, 'api')
            ->post('/api/simpeg/pelaporan-surat-tugas', [
                'pegawai_id' => $this->dosen->id,
                'kategori_kegiatan_id' => $this->kategori->id,
                'nomor_surat' => '012/ST/REK/XII/2026',
                'nama_kegiatan' => 'Seminar Nasional Teknologi',
                'penyelenggara' => 'APTIKOM',
                'lokasi_tujuan' => 'Surakarta',
                'tanggal_mulai' => '2026-11-20',
                'tanggal_selesai' => '2026-11-21',
                'laporan_kegiatan' => 'Kegiatan telah dilaksanakan dengan baik dan selesai.',
                'file_lpj' => UploadedFile::fake()->create('lpj-semnas.pdf', 200, 'application/pdf'),
                'anggota' => [
                    ['pegawai_id' => $this->tendik->id, 'peran' => 'Anggota Teknis'],
                ],
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mode', 'pelaporan')
            ->assertJsonPath('data.status', 'menunggu_verifikasi')
            ->assertJsonPath('data.anggota.0.pegawai_id', $this->tendik->id);

        $id = $res->json('data.id');

        $this->assertDatabaseHas('simpeg_surat_tugas', [
            'id' => $id,
            'mode' => 'pelaporan',
            'status' => 'menunggu_verifikasi',
            'status_pencairan' => 'tidak_perlu',
            'sikeu_pencairan_id' => null,
        ]);

        // Tidak mencemari endpoint pengajuan surat tugas lama
        $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/surat-tugas')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Anggota tim (tendik) dapat melihat pelaporan di daftar miliknya, tapi tidak bisa mengubah
        $this->actingAs($this->tendikUser, 'api')
            ->getJson('/api/simpeg/pelaporan-surat-tugas')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->tendikUser, 'api')
            ->postJson("/api/simpeg/pelaporan-surat-tugas/{$id}", [
                'nama_kegiatan' => 'Coba Ubah Anggota',
            ])
            ->assertStatus(403);
    }

    public function test_admin_simpeg_dapat_menolak_dan_memverifikasi_pelaporan(): void
    {
        $createRes = $this->actingAs($this->dosenUser, 'api')
            ->post('/api/simpeg/pelaporan-surat-tugas', [
                'pegawai_id' => $this->dosen->id,
                'kategori_kegiatan_id' => $this->kategori->id,
                'nomor_surat' => '099/ST/REK/XII/2026',
                'nama_kegiatan' => 'Workshop Kurikulum OBE',
                'lokasi_tujuan' => 'Semarang',
                'tanggal_mulai' => '2026-11-10',
                'tanggal_selesai' => '2026-11-11',
                'laporan_kegiatan' => 'Workshop penyusunan RPS berbasis OBE selesai.',
                'file_lpj' => UploadedFile::fake()->create('lpj-obe.pdf', 150, 'application/pdf'),
            ]);
        $createRes->assertStatus(201);
        $id = $createRes->json('data.id');

        // Dosen biasa tidak boleh memverifikasi
        $this->actingAs($this->dosenUser, 'api')
            ->postJson("/api/simpeg/pelaporan-surat-tugas/{$id}/verifikasi", [
                'status' => 'selesai',
            ])
            ->assertStatus(403);

        // Tolak tanpa catatan harus 422
        $this->actingAs($this->admin, 'api')
            ->postJson("/api/simpeg/pelaporan-surat-tugas/{$id}/verifikasi", [
                'status' => 'ditolak',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['catatan_approval']);

        // Admin menolak dengan catatan
        $this->actingAs($this->admin, 'api')
            ->postJson("/api/simpeg/pelaporan-surat-tugas/{$id}/verifikasi", [
                'status' => 'ditolak',
                'catatan_approval' => 'Lampirkan daftar hadir pada file LPJ.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ditolak');

        // Dosen revisi & upload ulang LPJ -> status kembali ke menunggu_verifikasi
        $this->actingAs($this->dosenUser, 'api')
            ->post("/api/simpeg/pelaporan-surat-tugas/{$id}", [
                'laporan_kegiatan' => 'Workshop OBE selesai dan LPJ telah dilengkapi daftar hadir.',
                'file_lpj' => UploadedFile::fake()->create('lpj-obe-revisi.pdf', 180, 'application/pdf'),
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'menunggu_verifikasi');

        // Admin memverifikasi selesai
        $this->actingAs($this->admin, 'api')
            ->postJson("/api/simpeg/pelaporan-surat-tugas/{$id}/verifikasi", [
                'status' => 'selesai',
                'catatan_approval' => 'LPJ lengkap dan terverifikasi.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'selesai');

        // Setelah selesai, pelapor non-admin tidak boleh mengedit atau menghapus
        $this->actingAs($this->dosenUser, 'api')
            ->deleteJson("/api/simpeg/pelaporan-surat-tugas/{$id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('simpeg_surat_tugas', [
            'id' => $id,
            'status' => SuratTugas::STATUS_PELAPORAN_SELESAI,
        ]);
    }
}
