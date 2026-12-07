<?php

namespace Tests\Feature;

use App\Models\Gedung;
use App\Models\Lms\IzinAbsensi;
use App\Models\Lms\LmsNotifikasi;
use App\Models\Lms\MateriFile;
use App\Models\Lms\MateriPertemuan;
use App\Models\Lms\Quiz;
use App\Models\Lms\QuizSoal;
use App\Models\Lms\Tugas;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\BankSoal;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\Rps;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Pengujian Fase 1 ([GAP-01]):
 * - API Mobile Staff (referensi, buat/ubah/hapus jurnal BAP + bukti, approval izin, rekap absensi)
 * - API Mobile Mahasiswa (detail presensi per pertemuan & rekap kelas)
 * - Salin materi antar-pertemuan dalam kelas yang sama
 * - Notifikasi in-app antrean penilaian dosen (tugas masuk & quiz uraian)
 */
class GapPhase1LmsMobileTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $userDosen;
    protected User $userDosenLain;
    protected User $userMhs;
    protected User $userMhsLain;
    protected Dosen $dosen;
    protected Mahasiswa $mahasiswa;
    protected Kelas $kelas;
    protected Pertemuan $pertemuan1;
    protected Pertemuan $pertemuan2;
    protected Ruangan $ruangan;
    protected Rps $rps;
    protected int $statusDisetujuiId;
    protected int $tipeKontenTeksId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        Storage::fake('public');

        $this->superAdmin = User::factory()->create(['username' => 'sa.gap1', 'email' => 'sa.gap1@test.ac.id']);
        $this->userDosen = User::factory()->create(['username' => 'dosen.gap1', 'email' => 'dosen.gap1@test.ac.id']);
        $this->userDosenLain = User::factory()->create(['username' => 'dosen2.gap1', 'email' => 'dosen2.gap1@test.ac.id']);
        $this->userMhs = User::factory()->create(['username' => 'mhs.gap1', 'email' => 'mhs.gap1@test.ac.id']);
        $this->userMhsLain = User::factory()->create(['username' => 'mhs2.gap1', 'email' => 'mhs2.gap1@test.ac.id']);

        $prodi = ProgramStudi::create([
            'kode_prodi' => 'IF-G1',
            'nama' => 'Informatika Gap 1',
            'jenjang' => 'S1',
        ]);
        $ta = TahunAkademik::create([
            'kode' => '20261',
            'nama' => '2026/2027 Ganjil',
            'semester' => 'ganjil',
            'tahun_mulai' => 2026,
            'tahun_selesai' => 2027,
            'is_active' => true,
        ]);
        $kurikulum = Kurikulum::create([
            'program_studi_id' => $prodi->id,
            'kode' => 'KUR-G1',
            'nama' => 'Kurikulum G1',
            'tahun_berlaku' => 2026,
            'is_active' => true,
        ]);
        $mk = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id,
            'kode_mk' => 'IF101',
            'nama' => 'Pemrograman Web',
            'sks_teori' => 2,
            'sks_praktik' => 1,
            'total_sks' => 3,
            'semester_anjuran' => 1,
            'is_active' => true,
        ]);

        $this->dosen = Dosen::create([
            'user_id' => $this->userDosen->id,
            'program_studi_id' => $prodi->id,
            'nidn' => '0011220001',
            'nama_lengkap' => 'Dosen Gap Satu',
            'status_aktif' => 'aktif',
        ]);
        $dosenLain = Dosen::create([
            'user_id' => $this->userDosenLain->id,
            'program_studi_id' => $prodi->id,
            'nidn' => '0011220002',
            'nama_lengkap' => 'Dosen Bukan Pengampu',
            'status_aktif' => 'aktif',
        ]);

        $this->rps = Rps::create([
            'mata_kuliah_id' => $mk->id,
            'dosen_pengembang_id' => $this->dosen->id,
            'tahun_akademik_id' => $ta->id,
            'nomor_dokumen' => 'RPS-G1-01',
            'tanggal_penyusunan' => '2026-09-01',
            'status' => 'disetujui',
        ]);

        $this->mahasiswa = Mahasiswa::create([
            'user_id' => $this->userMhs->id,
            'program_studi_id' => $prodi->id,
            'nim' => '2026010001',
            'nama_lengkap' => 'Mahasiswa Terdaftar',
            'angkatan' => 2026,
            'status_akademik' => 'aktif',
        ]);
        Mahasiswa::create([
            'user_id' => $this->userMhsLain->id,
            'program_studi_id' => $prodi->id,
            'nim' => '2026010002',
            'nama_lengkap' => 'Mahasiswa Kelas Lain',
            'angkatan' => 2026,
            'status_akademik' => 'aktif',
        ]);

        $gedung = Gedung::create([
            'kode' => 'G-G1',
            'nama' => 'Gedung Utama',
            'jumlah_lantai' => 3,
            'status' => 'aktif',
        ]);
        $this->ruangan = Ruangan::create([
            'gedung_id' => $gedung->id,
            'kode' => 'R-101',
            'nama' => 'Ruang Teori 101',
            'status' => 'tersedia',
        ]);

        $this->kelas = Kelas::create([
            'program_studi_id' => $prodi->id,
            'mata_kuliah_id' => $mk->id,
            'tahun_akademik_id' => $ta->id,
            'kode_kelas' => 'IF-G1-A',
            'nama_kelas' => 'Kelas A',
            'kapasitas' => 40,
            'hari' => 'senin',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '10:30:00',
            'ruangan_id' => $this->ruangan->id,
        ]);

        DosenPengampu::create([
            'kelas_id' => $this->kelas->id,
            'dosen_id' => $this->dosen->id,
            'peran' => 'pengampu_utama',
        ]);

        $this->pertemuan1 = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-05',
            'materi' => 'Pengenalan Web',
            'status_pertemuan' => Pertemuan::STATUS_BELUM,
        ]);
        $this->pertemuan2 = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2026-10-12',
            'materi' => 'HTML & CSS',
            'status_pertemuan' => Pertemuan::STATUS_BELUM,
        ]);

        $krs = Krs::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'tahun_akademik_id' => $ta->id,
            'status' => 'disetujui',
            'total_sks' => 3,
        ]);
        KrsDetail::create([
            'krs_id' => $krs->id,
            'kelas_id' => $this->kelas->id,
            'status' => 'aktif',
        ]);

        $this->statusDisetujuiId = (int) DB::table('spmb_master_referensi')->insertGetId([
            'tipe' => 'status_persetujuan_izin',
            'kode' => 'disetujui',
            'nama' => 'Disetujui',
            'modul' => 'siakad',
            'is_active' => true,
            'urutan' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->tipeKontenTeksId = (int) DB::table('spmb_master_referensi')->insertGetId([
            'tipe' => 'tipe_konten_lms',
            'kode' => 'teks',
            'nama' => 'Teks',
            'modul' => 'siakad',
            'is_active' => true,
            'urutan' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleSuper = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);
        $roleDosen = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);
        $roleMhs = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa']);

        $permRead = Permission::firstOrCreate(['slug' => 'siakad.kelas.read'], ['name' => 'Baca Kelas', 'module' => 'siakad', 'action' => 'read']);
        $permManage = Permission::firstOrCreate(['slug' => 'siakad.kelas.manage'], ['name' => 'Kelola Kelas', 'module' => 'siakad', 'action' => 'update']);

        $roleDosen->permissions()->syncWithoutDetaching([$permRead->id, $permManage->id]);
        $roleMhs->permissions()->syncWithoutDetaching([$permRead->id]);

        $this->superAdmin->roles()->attach($roleSuper->id);
        $this->userDosen->roles()->attach($roleDosen->id);
        $this->userDosenLain->roles()->attach($roleDosen->id);
        $this->userMhs->roles()->attach($roleMhs->id);
        $this->userMhsLain->roles()->attach($roleMhs->id);
    }

    public function test_dosen_pengampu_dapat_menyalin_materi_antar_pertemuan_dan_non_pengampu_ditolak(): void
    {
        $materi = MateriPertemuan::create([
            'pertemuan_id' => $this->pertemuan1->id,
            'tipe_konten_id' => $this->tipeKontenTeksId,
            'judul' => 'Slide Pertemuan 1',
            'deskripsi' => 'Deskripsi lengkap modul 1',
            'tipe_konten' => 'teks',
            'urutan' => 1,
            'is_published' => true,
        ]);
        MateriFile::create([
            'materi_id' => $materi->id,
            'nama_file' => 'modul1.pdf',
            'file_path' => 'lms/materi/modul1.pdf',
            'disk' => 'public',
            'ukuran_bytes' => 1024,
            'mime_type' => 'application/pdf',
        ]);

        Passport::actingAs($this->userDosenLain);
        $this->postJson("/api/v1/lms/pertemuan/{$this->pertemuan2->id}/copy-materi", [
            'sumber_pertemuan_id' => $this->pertemuan1->id,
        ])->assertStatus(403);

        Passport::actingAs($this->userDosen);
        $this->postJson("/api/v1/lms/pertemuan/{$this->pertemuan1->id}/copy-materi", [
            'sumber_pertemuan_id' => $this->pertemuan1->id,
        ])->assertStatus(422);

        $res = $this->postJson("/api/v1/lms/pertemuan/{$this->pertemuan2->id}/copy-materi", [
            'sumber_pertemuan_id' => $this->pertemuan1->id,
            'copy_deskripsi' => true,
            'copy_files' => true,
        ]);

        $res->assertOk()
            ->assertJsonPath('data.disalin_materi', 1)
            ->assertJsonPath('data.disalin_berkas', 1);

        $this->assertDatabaseHas('lms_materi_pertemuan', [
            'pertemuan_id' => $this->pertemuan2->id,
            'judul' => 'Slide Pertemuan 1',
            'deskripsi' => 'Deskripsi lengkap modul 1',
        ]);
    }

    public function test_notifikasi_antrean_penilaian_dikirim_ke_dosen_saat_tugas_atau_esai_masuk(): void
    {
        $tugas = Tugas::create([
            'pertemuan_id' => $this->pertemuan1->id,
            'judul' => 'Tugas Analisis Web',
            'deskripsi' => 'Kerjakan analisis',
            'maks_nilai' => 100,
            'can_submit_late' => true,
            'is_published' => true,
        ]);

        Passport::actingAs($this->userMhs);
        $this->postJson("/api/v1/lms/tugas/{$tugas->id}/kumpul", [
            'catatan_mahasiswa' => 'Sudah selesai dikerjakan.',
        ])->assertOk();

        $this->assertDatabaseHas('lms_notifikasi', [
            'user_id' => $this->userDosen->id,
            'jenis' => LmsNotifikasi::JENIS_TUGAS_MASUK,
            'entitas_type' => 'lms_tugas',
            'entitas_id' => $tugas->id,
        ]);

        $bankUraian = BankSoal::create([
            'rps_id' => $this->rps->id,
            'tipe_soal' => BankSoal::TIPE_URAIAN,
            'pertanyaan' => 'Jelaskan arsitektur REST API!',
            'tingkat_kesulitan' => BankSoal::TINGKAT_SEDANG,
            'bobot' => 10,
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        $quiz = Quiz::create([
            'pertemuan_id' => $this->pertemuan1->id,
            'tipe' => Quiz::TIPE_KUIS,
            'judul' => 'Kuis Esai 1',
            'durasi_menit' => 30,
            'max_attempt' => 1,
            'is_published' => true,
            'dibuat_oleh' => $this->userDosen->id,
        ]);
        $qs = QuizSoal::create([
            'quiz_id' => $quiz->id,
            'bank_soal_id' => $bankUraian->id,
            'urutan' => 1,
            'poin' => 10,
        ]);

        $startRes = $this->postJson("/api/v1/lms/quiz/{$quiz->id}/start")->assertCreated();
        $attemptId = (int) $startRes->json('data.id');

        $this->postJson("/api/v1/lms/attempt/{$attemptId}/autosave", [
            'answers' => [
                ['quiz_soal_id' => $qs->id, 'jawaban_teks' => 'REST API menggunakan HTTP method dan resource URI.'],
            ],
        ])->assertOk();

        $this->postJson("/api/v1/lms/attempt/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('data.butuh_penilaian_manual', true);

        $this->assertDatabaseHas('lms_notifikasi', [
            'user_id' => $this->userDosen->id,
            'jenis' => LmsNotifikasi::JENIS_QUIZ_BUTUH_NILAI,
            'entitas_type' => 'lms_quiz',
            'entitas_id' => $quiz->id,
        ]);
    }

    public function test_mobile_staff_jurnal_referensi_izin_hapus_dan_rekap_berjalan_sesuai_rbac(): void
    {
        Passport::actingAs($this->userDosen);

        $this->getJson('/api/v1/mobile/staff/perkuliahan/referensi')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['ruangan', 'jenis_kegiatan_options', 'status_pertemuan_options', 'mode_presensi_options'],
            ]);

        // Buat jurnal pertemuan baru (pertemuan ke-3) via mobile staff beserta upload bukti privat
        $bukti = UploadedFile::fake()->create('bap_p3.pdf', 100, 'application/pdf');
        $storeRes = $this->post("/api/v1/mobile/staff/perkuliahan/kelas/{$this->kelas->id}/jurnal", [
            'pertemuan_ke' => 3,
            'tanggal' => '2026-10-19',
            'materi' => 'JavaScript Dasar',
            'catatan_pertemuan' => 'Diskusi interaktif',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:30',
            'jenis_kegiatan' => Pertemuan::JENIS_KEGIATAN_TEORI,
            'ruangan_id' => $this->ruangan->id,
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
            'bukti_pembelajaran' => $bukti,
        ]);
        $storeRes->assertCreated()
            ->assertJsonPath('data.jurnal.pertemuan_ke', 3)
            ->assertJsonPath('data.jurnal.materi', 'JavaScript Dasar');

        $pertemuan3Id = (int) $storeRes->json('data.jurnal.pertemuan_id');

        // Baca jurnal pertemuan 3 via mobile staff
        $this->getJson("/api/v1/mobile/staff/perkuliahan/kelas/{$this->kelas->id}/pertemuan/{$pertemuan3Id}/jurnal")
            ->assertOk()
            ->assertJsonPath('data.jurnal.ruangan_id', $this->ruangan->id)
            ->assertJsonPath('data.can_edit', true);

        // Update jurnal pertemuan 3 via mobile staff
        $this->putJson("/api/v1/mobile/staff/perkuliahan/pertemuan/{$pertemuan3Id}/jurnal", [
            'pertemuan_ke' => 3,
            'tanggal' => '2026-10-19',
            'materi' => 'JavaScript Lanjutan',
            'jenis_kegiatan' => Pertemuan::JENIS_KEGIATAN_PRAKTIKUM,
        ])->assertOk()
            ->assertJsonPath('data.jurnal.materi', 'JavaScript Lanjutan');

        // Dosen lain ditolak mengakses/mengubah kelas yang bukan miliknya
        Passport::actingAs($this->userDosenLain);
        $this->putJson("/api/v1/mobile/staff/perkuliahan/pertemuan/{$pertemuan3Id}/jurnal", [
            'pertemuan_ke' => 3,
            'tanggal' => '2026-10-19',
            'materi' => 'Bajakan',
        ])->assertStatus(403);

        // Hapus pertemuan 3 (belum ada absensi/materi/izin)
        Passport::actingAs($this->userDosen);
        $this->deleteJson("/api/v1/mobile/staff/perkuliahan/pertemuan/{$pertemuan3Id}")
            ->assertOk();
        $this->assertDatabaseMissing('siakad_pertemuan', ['id' => $pertemuan3Id]);

        // List & proses izin mahasiswa via mobile staff
        $izin = IzinAbsensi::create([
            'pertemuan_id' => $this->pertemuan1->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'tipe_izin' => 'sakit',
            'alasan' => 'Demam tinggi',
            'status' => 'pending',
        ]);

        $this->getJson("/api/v1/mobile/staff/perkuliahan/pertemuan/{$this->pertemuan1->id}/izin")
            ->assertOk()
            ->assertJsonCount(1, 'data.izin_list');

        $this->patchJson("/api/v1/mobile/staff/perkuliahan/izin/{$izin->id}/proses", [
            'status_id' => $this->statusDisetujuiId,
            'catatan_dosen' => 'Cepat sembuh',
        ])->assertOk()
            ->assertJsonPath('data.status', 'disetujui');

        $this->assertDatabaseHas('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan1->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => AbsensiMahasiswa::STATUS_SAKIT,
            'is_submitted' => true,
        ]);

        // Pertemuan 1 sekarang punya absensi → hapus harus ditolak 422
        $this->deleteJson("/api/v1/mobile/staff/perkuliahan/pertemuan/{$this->pertemuan1->id}")
            ->assertStatus(422);

        $this->getJson("/api/v1/mobile/staff/perkuliahan/kelas/{$this->kelas->id}/rekap-absensi")
            ->assertOk()
            ->assertJsonCount(1, 'data.rekapitulasi');
    }

    public function test_mobile_mahasiswa_detail_presensi_per_pertemuan_dan_rekap_kelas_terscoped(): void
    {
        AbsensiMahasiswa::create([
            'pertemuan_id' => $this->pertemuan1->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => AbsensiMahasiswa::STATUS_HADIR,
            'is_submitted' => true,
        ]);

        Passport::actingAs($this->userMhs);
        $this->getJson("/api/v1/mobile/mahasiswa/presensi/pertemuan/{$this->pertemuan1->id}")
            ->assertOk()
            ->assertJsonPath('data.pertemuan.pertemuan_ke', 1)
            ->assertJsonPath('data.absensi_saya.status', 'hadir');

        $this->getJson("/api/v1/mobile/mahasiswa/lms/kelas/{$this->kelas->id}/rekap-absensi")
            ->assertOk()
            ->assertJsonCount(1, 'data.rekapitulasi')
            ->assertJsonPath('data.rekapitulasi.0.mahasiswa_id', $this->mahasiswa->id);

        // Mahasiswa lain yang tidak mengambil kelas ini ditolak 403
        Passport::actingAs($this->userMhsLain);
        $this->getJson("/api/v1/mobile/mahasiswa/presensi/pertemuan/{$this->pertemuan1->id}")
            ->assertStatus(403);

        // Super Admin tanpa profil mahasiswa tidak diizinkan
        Passport::actingAs($this->superAdmin);
        $this->getJson("/api/v1/mobile/mahasiswa/presensi/pertemuan/{$this->pertemuan1->id}")
            ->assertStatus(403);
    }
}
