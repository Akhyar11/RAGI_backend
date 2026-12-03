<?php

namespace Tests\Feature;

use App\Models\Lms\Quiz;
use App\Models\Lms\QuizAttempt;
use App\Models\Lms\QuizSoal;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\BankSoal;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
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
use Laravel\Passport\Passport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * GAP Phase 2 — Import soal XLSX/CSV/Aiken langsung di Quiz & Tryout ke Bank Soal OBE + attach lms_quiz_soal.
 */
class GapPhase2QuizImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $userDosen;
    protected User $userDosenLain;
    protected User $userMahasiswa;
    protected Dosen $dosen;
    protected Mahasiswa $mahasiswa;
    protected Kelas $kelas;
    protected Pertemuan $pertemuan;
    protected Rps $rps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->userDosen = User::factory()->create(['username' => 'dosen.gap2', 'email' => 'dosen.gap2@test.ac.id']);
        $this->userDosenLain = User::factory()->create(['username' => 'dosen.lain.gap2', 'email' => 'dosen.lain.gap2@test.ac.id']);
        $this->userMahasiswa = User::factory()->create(['username' => 'mhs.gap2', 'email' => 'mhs.gap2@test.ac.id']);

        $prodi = ProgramStudi::create(['kode_prodi' => 'IF-G2', 'nama' => 'Informatika Gap 2', 'jenjang' => 'S1']);
        $ta = TahunAkademik::create([
            'kode' => '20262', 'nama' => '2026/2027 Genap', 'semester' => 'genap',
            'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_aktif' => true,
        ]);
        $kurikulum = Kurikulum::create([
            'program_studi_id' => $prodi->id, 'kode' => 'KUR-G2',
            'nama' => 'Kurikulum Gap 2', 'tahun_berlaku' => 2026, 'is_active' => true,
        ]);
        $mk = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'IF802', 'nama' => 'Rekayasa Perangkat Lunak',
            'sks_teori' => 2, 'sks_praktik' => 1, 'total_sks' => 3, 'semester_anjuran' => 4, 'is_active' => true,
        ]);

        $this->rps = Rps::create(['mata_kuliah_id' => $mk->id, 'kode_rps' => 'RPS-IF802']);
        $this->dosen = Dosen::create([
            'user_id' => $this->userDosen->id, 'program_studi_id' => $prodi->id,
            'nidn' => '0088008801', 'nama_lengkap' => 'Dosen Gap 2', 'status_aktif' => 'aktif',
        ]);
        Dosen::create([
            'user_id' => $this->userDosenLain->id, 'program_studi_id' => $prodi->id,
            'nidn' => '0088008802', 'nama_lengkap' => 'Dosen Lain Gap 2', 'status_aktif' => 'aktif',
        ]);
        $this->mahasiswa = Mahasiswa::create([
            'user_id' => $this->userMahasiswa->id, 'program_studi_id' => $prodi->id,
            'nim' => '2026008001', 'nama_lengkap' => 'Mahasiswa Gap 2', 'angkatan' => 2026, 'status_akademik' => 'aktif',
        ]);

        $this->kelas = Kelas::create([
            'program_studi_id' => $prodi->id, 'mata_kuliah_id' => $mk->id,
            'tahun_akademik_id' => $ta->id, 'kode_kelas' => 'IF-G2-A',
            'nama_kelas' => 'Kelas RPL A', 'kapasitas' => 40,
        ]);
        DosenPengampu::create([
            'kelas_id' => $this->kelas->id, 'dosen_id' => $this->dosen->id, 'peran' => 'pengampu_utama',
        ]);

        $this->pertemuan = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-01',
            'materi' => 'Pengenalan Agile',
            'status_pertemuan' => 'berlangsung',
        ]);

        $roleDosen = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);
        $permManage = Permission::firstOrCreate(
            ['slug' => 'siakad.kelas.manage'],
            ['name' => 'Kelola Kelas LMS', 'module' => 'siakad', 'action' => 'update']
        );
        $roleDosen->permissions()->syncWithoutDetaching([$permManage->id]);
        $this->userDosen->roles()->attach($roleDosen->id);
        $this->userDosenLain->roles()->attach($roleDosen->id);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeXlsx(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');

        $tmp = tempnam(sys_get_temp_dir(), 'quizimp_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    public function test_dosen_pengampu_dapat_import_soal_xlsx_langsung_ke_quiz_dengan_auto_rps(): void
    {
        Passport::actingAs($this->userDosen);

        $quiz = Quiz::create([
            'pertemuan_id' => $this->pertemuan->id,
            'judul' => 'Kuis Pertemuan 1',
            'tipe' => Quiz::TIPE_KUIS,
            'durasi_menit' => 30,
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        $bytes = $this->makeXlsx([
            ['tipe', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'kunci', 'poin', 'tingkat_kesulitan'],
            ['pg', 'Prinsip utama Agile adalah …', 'Iterasi cepat', 'Dokumentasi kaku', 'Tanpa komunikasi', 'Kontrak tetap', 'A', 15, 'mudah'],
            ['isian', 'Singkatan dari Software Development Life Cycle', '', '', '', '', 'SDLC', 25, 'sedang'],
        ]);

        $res = $this->post("/api/v1/lms/quiz/{$quiz->id}/import-soal", [
            'file' => UploadedFile::fake()->createWithContent('kuis1.xlsx', $bytes),
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total_imported', 2)
            ->assertJsonPath('data.total_attached', 2)
            ->assertJsonPath('data.rps_id', $this->rps->id);

        $this->assertDatabaseCount('siakad_bank_soal', 2);
        $this->assertDatabaseCount('siakad_bank_soal_opsi', 4);
        $this->assertDatabaseCount('lms_quiz_soal', 2);

        $attached = QuizSoal::where('quiz_id', $quiz->id)->orderBy('urutan')->get();
        $this->assertEquals([1, 2], $attached->pluck('urutan')->all());
        $this->assertEquals([15.0, 25.0], $attached->pluck('poin')->map(fn ($p) => (float) $p)->all());

        $this->assertDatabaseHas('siakad_bank_soal', [
            'rps_id' => $this->rps->id,
            'tipe_soal' => BankSoal::TIPE_PILIHAN_GANDA,
            'dibuat_oleh' => $this->userDosen->id,
        ]);
        $this->assertDatabaseHas('siakad_bank_soal', [
            'rps_id' => $this->rps->id,
            'tipe_soal' => BankSoal::TIPE_ISIAN_SINGKAT,
            'kunci_jawaban' => 'SDLC',
        ]);
    }

    public function test_dosen_dapat_import_aiken_ke_tryout_standalone_dengan_explicit_rps_dan_poin_default(): void
    {
        Passport::actingAs($this->userDosen);

        $tryout = Quiz::create([
            'kelas_id' => null,
            'pertemuan_id' => null,
            'judul' => 'Tryout Ujian Khusus',
            'tipe' => Quiz::TIPE_TRYOUT,
            'durasi_menit' => 60,
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        $aiken = implode("\n", [
            'Ibukota Jawa Tengah adalah …',
            'A. Semarang',
            'B. Solo',
            'C. Magelang',
            'D. Tegal',
            'ANSWER: A',
            '',
            '2 + 3 * 4 =',
            'A. 20',
            'B. 14',
            'C. 24',
            'D. 12',
            'ANSWER: B',
            '',
        ]);

        $res = $this->post("/api/v1/lms/quiz/{$tryout->id}/import-soal", [
            'file' => UploadedFile::fake()->createWithContent('aiken.txt', $aiken),
            'rps_id' => $this->rps->id,
            'poin_default' => 20,
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201)
            ->assertJsonPath('data.total_imported', 2)
            ->assertJsonPath('data.total_attached', 2);

        $attached = QuizSoal::where('quiz_id', $tryout->id)->orderBy('urutan')->get();
        $this->assertCount(2, $attached);
        $this->assertSame([20.0, 20.0], $attached->pluck('poin')->map(fn ($p) => (float) $p)->all());
    }

    public function test_import_tryout_standalone_tanpa_rps_id_mengembalikan_422(): void
    {
        Passport::actingAs($this->userDosen);

        $tryout = Quiz::create([
            'kelas_id' => null,
            'pertemuan_id' => null,
            'judul' => 'Tryout Tanpa RPS',
            'tipe' => Quiz::TIPE_TRYOUT,
            'durasi_menit' => 60,
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        $bytes = $this->makeXlsx([
            ['tipe', 'pertanyaan', 'kunci'],
            ['isian', 'Apa itu REST?', 'Representational State Transfer'],
        ]);

        $this->post("/api/v1/lms/quiz/{$tryout->id}/import-soal", [
            'file' => UploadedFile::fake()->createWithContent('no_rps.xlsx', $bytes),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['rps_id']]);

        $this->assertDatabaseCount('siakad_bank_soal', 0);
        $this->assertDatabaseCount('lms_quiz_soal', 0);
    }

    public function test_import_ditolak_jika_quiz_sudah_memiliki_attempt_tanpa_menyisakan_bank_soal(): void
    {
        Passport::actingAs($this->userDosen);

        $quiz = Quiz::create([
            'pertemuan_id' => $this->pertemuan->id,
            'judul' => 'Kuis Terkunci',
            'tipe' => Quiz::TIPE_KUIS,
            'durasi_menit' => 30,
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'attempt_ke' => 1,
            'status' => 'selesai',
            'dimulai_at' => now()->subMinutes(15),
            'disubmit_at' => now(),
        ]);

        $bytes = $this->makeXlsx([
            ['tipe', 'pertanyaan', 'kunci'],
            ['isian', 'Pertanyaan terkunci', 'Ya'],
        ]);

        $this->post("/api/v1/lms/quiz/{$quiz->id}/import-soal", [
            'file' => UploadedFile::fake()->createWithContent('locked.xlsx', $bytes),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['quiz']]);

        $this->assertDatabaseCount('siakad_bank_soal', 0);
        $this->assertDatabaseCount('lms_quiz_soal', 0);
    }

    public function test_import_ditolak_403_untuk_dosen_bukan_pengampu_dan_mahasiswa(): void
    {
        $quiz = Quiz::create([
            'pertemuan_id' => $this->pertemuan->id,
            'judul' => 'Kuis RBAC',
            'tipe' => Quiz::TIPE_KUIS,
            'durasi_menit' => 30,
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        $bytes = $this->makeXlsx([
            ['tipe', 'pertanyaan', 'kunci'],
            ['isian', 'Soal RBAC', 'Jawaban'],
        ]);

        // Dosen lain bukan pengampu kelas (meski punya siakad.kelas.manage) -> 403
        Passport::actingAs($this->userDosenLain);
        $this->post("/api/v1/lms/quiz/{$quiz->id}/import-soal", [
            'file' => UploadedFile::fake()->createWithContent('rbac.xlsx', $bytes),
        ], ['Accept' => 'application/json'])->assertStatus(403);

        // Mahasiswa -> 403
        Passport::actingAs($this->userMahasiswa);
        $this->post("/api/v1/lms/quiz/{$quiz->id}/import-soal", [
            'file' => UploadedFile::fake()->createWithContent('rbac_mhs.xlsx', $bytes),
        ], ['Accept' => 'application/json'])->assertStatus(403);

        $this->assertEquals(0, BankSoal::count());
    }
}
