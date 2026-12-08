<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtKategori;
use App\Models\Spmb\CbtPeserta;
use App\Models\Spmb\CbtSoal;
use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\CbtUjianSoal;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\JalurMasuk;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SpmbCbtTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminSpmb;

    protected User $readerUser;

    protected User $outsiderUser;

    protected User $camabaA;

    protected User $camabaB;

    protected PendaftaranCalonMhs $pendaftaranA;

    protected PendaftaranCalonMhs $pendaftaranB;

    protected GelombangPenerimaan $gelombang;

    protected JalurMasuk $jalur;

    protected ProgramStudi $prodi;

    protected TahunAkademik $tahunAkademik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $permRead = Permission::firstOrCreate(
            ['slug' => 'spmb.cbt.read'],
            ['name' => 'Lihat CBT SPMB', 'module' => 'spmb', 'action' => 'read']
        );
        $permManage = Permission::firstOrCreate(
            ['slug' => 'spmb.cbt.manage'],
            ['name' => 'Kelola CBT SPMB', 'module' => 'spmb', 'action' => 'update']
        );

        $roleAdmin = Role::firstOrCreate(['slug' => 'admin_spmb'], ['name' => 'Admin SPMB']);
        $roleAdmin->permissions()->syncWithoutDetaching([$permRead->id, $permManage->id]);

        $roleReader = Role::firstOrCreate(['slug' => 'auditor_spmb'], ['name' => 'Auditor SPMB']);
        $roleReader->permissions()->syncWithoutDetaching([$permRead->id]);
        $spmbMenuIds = Menu::where('url', 'like', '/spmb%')->pluck('id');
        if ($spmbMenuIds->isNotEmpty()) {
            $roleReader->menus()->syncWithoutDetaching($spmbMenuIds);
        }

        $this->adminSpmb = User::factory()->create(['username' => 'admin.cbt', 'email' => 'admin.cbt@test.ac.id']);
        $this->adminSpmb->roles()->syncWithoutDetaching([$roleAdmin->id]);

        $this->readerUser = User::factory()->create(['username' => 'reader.cbt', 'email' => 'reader.cbt@test.ac.id']);
        $this->readerUser->roles()->syncWithoutDetaching([$roleReader->id]);

        $this->outsiderUser = User::factory()->create(['username' => 'outsider.cbt', 'email' => 'outsider.cbt@test.ac.id']);

        $this->prodi = ProgramStudi::create([
            'kode_prodi' => 'TRPL-CBT',
            'nama' => 'Teknologi Rekayasa Perangkat Lunak',
            'jenjang' => 'D4',
        ]);
        $this->tahunAkademik = TahunAkademik::create([
            'kode' => '20261',
            'nama' => '2026/2027 Ganjil',
            'tahun_mulai' => 2026,
            'tahun_selesai' => 2027,
            'is_active' => true,
        ]);
        $this->jalur = JalurMasuk::create([
            'kode' => 'REG-CBT',
            'nama' => 'Jalur Reguler CBT',
            'is_active' => true,
        ]);
        $this->gelombang = GelombangPenerimaan::create([
            'jalur_masuk_id' => $this->jalur->id,
            'nama' => 'Gelombang 1 CBT',
            'tanggal_buka' => '01-01',
            'tanggal_tutup' => '12-31',
            'kuota_total' => 100,
            'status' => GelombangPenerimaan::STATUS_AKTIF,
        ]);

        $this->camabaA = User::factory()->create(['username' => 'camaba.a', 'email' => 'camaba.a@test.ac.id']);
        $this->pendaftaranA = PendaftaranCalonMhs::create([
            'user_id' => $this->camabaA->id,
            'gelombang_id' => $this->gelombang->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id,
            'no_pendaftaran' => 'PMB-2026-0001',
            'nama_lengkap' => 'Andi Calon Mahasiswa',
            'asal_sekolah' => 'SMAN 1 Jakarta',
            'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);

        $this->camabaB = User::factory()->create(['username' => 'camaba.b', 'email' => 'camaba.b@test.ac.id']);
        $this->pendaftaranB = PendaftaranCalonMhs::create([
            'user_id' => $this->camabaB->id,
            'gelombang_id' => $this->gelombang->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id,
            'no_pendaftaran' => 'PMB-2026-0002',
            'nama_lengkap' => 'Budi Calon Mahasiswa',
            'asal_sekolah' => 'SMAN 2 Bandung',
            'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);
    }

    public function test_rbac_admin_reader_outsider_and_unauthenticated(): void
    {
        $this->getJson('/api/spmb/cbt/soal')->assertStatus(401);

        Passport::actingAs($this->outsiderUser);
        $this->getJson('/api/spmb/cbt/soal')->assertStatus(403);
        $this->getJson('/api/spmb/cbt/rekap')->assertStatus(403);

        Passport::actingAs($this->readerUser);
        $this->getJson('/api/spmb/cbt/soal')->assertStatus(200);
        $this->getJson('/api/spmb/cbt/ujian')->assertStatus(200);
        $this->getJson('/api/spmb/cbt/rekap')->assertStatus(200);
        $this->postJson('/api/spmb/cbt/kategori', ['nama' => 'TPA'])->assertStatus(403);

        Passport::actingAs($this->adminSpmb);
        $this->postJson('/api/spmb/cbt/kategori', ['kode' => 'TPA', 'nama' => 'Tes Potensi Akademik'])
            ->assertStatus(201)
            ->assertJsonPath('data.nama', 'Tes Potensi Akademik');
    }

    public function test_report_permission_reads_rekap_without_access_to_bank_soal(): void
    {
        $permission = Permission::firstOrCreate(
            ['slug' => 'spmb.laporan.read'],
            ['name' => 'Lihat Laporan SPMB', 'module' => 'spmb', 'action' => 'read']
        );
        $role = Role::firstOrCreate(['slug' => 'report_reader'], ['name' => 'Pembaca Laporan']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $role->menus()->syncWithoutDetaching(
            Menu::where('url', 'like', '/spmb%')->pluck('id')
        );
        $reportUser = User::factory()->create(['username' => 'report.cbt', 'email' => 'report.cbt@test.ac.id']);
        $reportUser->roles()->syncWithoutDetaching([$role->id]);

        Passport::actingAs($reportUser);

        $this->getJson('/api/spmb/cbt/rekap')->assertStatus(200);
        $this->getJson('/api/spmb/cbt/ujian')->assertStatus(200);
        $this->getJson('/api/spmb/cbt/soal')->assertStatus(403);
    }

    public function test_ujian_rejects_unknown_registration_status_requirement(): void
    {
        Passport::actingAs($this->adminSpmb);

        $this->postJson('/api/spmb/cbt/ujian', [
            'judul' => 'CBT Status Tidak Valid',
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'syarat_status_pendaftaran' => 'super_admin',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['syarat_status_pendaftaran']);
    }

    public function test_staff_without_pendaftaran_cannot_impersonate_applicant(): void
    {
        $ujian = CbtUjian::create([
            'kode_ujian' => 'CBT-TEST-01',
            'judul' => 'CBT Uji Coba',
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'status' => CbtUjian::STATUS_AKTIF,
        ]);

        Passport::actingAs($this->adminSpmb);

        $this->getJson('/api/spmb/cbt/saya')->assertStatus(403);

        $this->postJson("/api/spmb/cbt/saya/{$ujian->id}/mulai")
            ->assertStatus(403);
    }

    public function test_candidate_list_filters_attempts_across_periods_and_enforces_exam_scope(): void
    {
        $ujianLama = CbtUjian::create([
            'kode_ujian' => 'CBT-OLD-01',
            'judul' => 'CBT Periode Sebelumnya',
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'status' => CbtUjian::STATUS_DITUTUP,
        ]);
        $ujian = CbtUjian::create([
            'kode_ujian' => 'CBT-SCOPE-01',
            'judul' => 'CBT Sesuai Scope',
            'gelombang_id' => $this->gelombang->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id,
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_TERPILIH,
            'status' => CbtUjian::STATUS_AKTIF,
        ]);
        CbtAttempt::create([
            'cbt_ujian_id' => $ujianLama->id,
            'pendaftaran_id' => $this->pendaftaranA->id,
            'user_id' => $this->camabaA->id,
            'started_at' => now()->subDay(),
            'status' => CbtAttempt::STATUS_SELESAI,
        ]);
        CbtPeserta::create([
            'cbt_ujian_id' => $ujian->id,
            'pendaftaran_id' => $this->pendaftaranA->id,
            'status_undangan' => CbtPeserta::STATUS_DIUNDANG,
            'ditugaskan_oleh' => $this->adminSpmb->id,
        ]);

        $prodiLain = ProgramStudi::create([
            'kode_prodi' => 'TI-CBT',
            'nama' => 'Teknik Informatika CBT',
            'jenjang' => 'S1',
        ]);
        $pendaftarLuarScope = PendaftaranCalonMhs::create([
            'user_id' => $this->camabaB->id,
            'gelombang_id' => $this->gelombang->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $prodiLain->id,
            'no_pendaftaran' => 'PMB-2026-0999',
            'nama_lengkap' => 'Calon Mahasiswa Di Luar Prodi',
            'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);
        $jalurLain = JalurMasuk::create([
            'kode' => 'PREST-CBT',
            'nama' => 'Jalur Prestasi CBT',
            'is_active' => true,
        ]);
        PendaftaranCalonMhs::create([
            'user_id' => $this->camabaB->id,
            'gelombang_id' => $this->gelombang->id,
            'jalur_masuk_id' => $jalurLain->id,
            'program_studi_id' => $this->prodi->id,
            'no_pendaftaran' => 'PMB-2026-0998',
            'nama_lengkap' => 'Calon Mahasiswa Di Luar Jalur',
            'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);
        $gelombangLain = GelombangPenerimaan::create([
            'jalur_masuk_id' => $this->jalur->id,
            'nama' => 'Gelombang 2 CBT',
            'tanggal_buka' => '01-01',
            'tanggal_tutup' => '12-31',
            'kuota_total' => 100,
            'status' => GelombangPenerimaan::STATUS_AKTIF,
        ]);
        PendaftaranCalonMhs::create([
            'user_id' => $this->camabaB->id,
            'gelombang_id' => $gelombangLain->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id,
            'no_pendaftaran' => 'PMB-2026-0997',
            'nama_lengkap' => 'Calon Mahasiswa Di Luar Gelombang',
            'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);

        Passport::actingAs($this->readerUser);
        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?has_attempt=1")
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    ['id', 'no_pendaftaran', 'nama_lengkap', 'has_attempt', 'is_invited'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to'],
                'filters' => ['search', 'has_attempt', 'is_invited', 'status', 'sort_by', 'sort_order'],
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pendaftaranA->id)
            ->assertJsonPath('data.0.has_attempt', true)
            ->assertJsonPath('data.0.is_invited', true);

        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?has_attempt=0&per_page=1")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pendaftaranB->id)
            ->assertJsonPath('data.0.has_attempt', false)
            ->assertJsonPath('data.0.is_invited', false)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1);

        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?is_invited=1")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pendaftaranA->id);

        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?status=verified&is_invited=0")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pendaftaranB->id);

        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?per_page=1&page=2")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pendaftaranB->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2);

        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?search=Di%20Luar%20Prodi")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?search=Di%20Luar%20Jalur")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?search=Di%20Luar%20Gelombang")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        Passport::actingAs($this->adminSpmb);
        $this->postJson("/api/spmb/cbt/ujian/{$ujian->id}/peserta", [
            'pendaftaran_ids' => [$pendaftarLuarScope->id],
        ])->assertStatus(422);
        $this->assertDatabaseMissing('spmb_cbt_peserta', [
            'cbt_ujian_id' => $ujian->id,
            'pendaftaran_id' => $pendaftarLuarScope->id,
        ]);
    }

    public function test_candidate_list_filters_by_gelombang_and_program_studi(): void
    {
        $gelombang = GelombangPenerimaan::create([
            'jalur_masuk_id' => $this->jalur->id,
            'nama' => 'Gelombang Filter CBT',
            'tanggal_buka' => '01-01',
            'tanggal_tutup' => '12-31',
            'kuota_total' => 100,
            'status' => GelombangPenerimaan::STATUS_AKTIF,
        ]);
        $programStudi = ProgramStudi::create([
            'kode_prodi' => 'TIF-CBT',
            'nama' => 'Teknik Informatika CBT',
            'jenjang' => 'S1',
        ]);
        $pendaftaran = PendaftaranCalonMhs::create([
            'user_id' => $this->camabaB->id,
            'gelombang_id' => $gelombang->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $programStudi->id,
            'no_pendaftaran' => 'PMB-2026-FILTER',
            'nama_lengkap' => 'Pendaftar Filter CBT',
            'status' => PendaftaranCalonMhs::STATUS_VERIFIED,
            'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        ]);
        $ujian = CbtUjian::create([
            'kode_ujian' => 'CBT-FILTER-01',
            'judul' => 'CBT Filter Calon Peserta',
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'status' => CbtUjian::STATUS_AKTIF,
        ]);

        Passport::actingAs($this->readerUser);
        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?gelombang_id={$gelombang->id}&program_studi_id={$programStudi->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendaftaran->id);
    }

    public function test_question_list_filters_by_period_status(): void
    {
        $ujian = CbtUjian::create([
            'kode_ujian' => 'CBT-PERIOD-FILTER',
            'judul' => 'CBT Filter Status Periode',
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'status' => CbtUjian::STATUS_AKTIF,
        ]);
        $soalAktif = CbtSoal::create([
            'tipe_soal' => CbtSoal::TIPE_PILIHAN_GANDA,
            'tingkat_kesulitan' => CbtSoal::TINGKAT_MUDAH,
            'bobot' => 10,
            'pertanyaan' => 'Soal periode aktif',
        ]);
        $soalPause = CbtSoal::create([
            'tipe_soal' => CbtSoal::TIPE_PILIHAN_GANDA,
            'tingkat_kesulitan' => CbtSoal::TINGKAT_MUDAH,
            'bobot' => 10,
            'pertanyaan' => 'Soal periode pause',
        ]);
        $soalBelumDipilih = CbtSoal::create([
            'tipe_soal' => CbtSoal::TIPE_PILIHAN_GANDA,
            'tingkat_kesulitan' => CbtSoal::TINGKAT_MUDAH,
            'bobot' => 10,
            'pertanyaan' => 'Soal belum ditambahkan',
        ]);
        CbtUjianSoal::create([
            'cbt_ujian_id' => $ujian->id,
            'cbt_soal_id' => $soalAktif->id,
            'urutan' => 1,
            'is_active' => true,
        ]);
        CbtUjianSoal::create([
            'cbt_ujian_id' => $ujian->id,
            'cbt_soal_id' => $soalPause->id,
            'urutan' => 2,
            'is_active' => false,
        ]);

        Passport::actingAs($this->readerUser);
        foreach ([
            'aktif' => $soalAktif,
            'pause' => $soalPause,
            'belum_dipilih' => $soalBelumDipilih,
        ] as $status => $expectedSoal) {
            $this->getJson("/api/spmb/cbt/soal?cbt_ujian_id={$ujian->id}&status_periode={$status}")
                ->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $expectedSoal->id);
        }
    }

    public function test_candidate_and_question_filters_reject_invalid_references_and_period_status(): void
    {
        Passport::actingAs($this->readerUser);

        $ujian = CbtUjian::create([
            'kode_ujian' => 'CBT-INVALID-FILTER',
            'judul' => 'CBT Filter Tidak Valid',
            'durasi_menit' => 60,
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'status' => CbtUjian::STATUS_AKTIF,
        ]);
        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?gelombang_id=999999")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['gelombang_id']);
        $this->getJson("/api/spmb/cbt/ujian/{$ujian->id}/calon-peserta?program_studi_id=999999")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['program_studi_id']);

        $this->getJson('/api/spmb/cbt/soal?cbt_ujian_id=999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cbt_ujian_id']);

        $this->getJson('/api/spmb/cbt/soal?status_periode=aktif')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cbt_ujian_id']);

        $this->getJson("/api/spmb/cbt/soal?cbt_ujian_id={$ujian->id}&status_periode=invalid")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status_periode']);
    }

    public function test_full_cbt_lifecycle_period_sync_anticheat_scoring_manual_eval_and_export(): void
    {
        Passport::actingAs($this->adminSpmb);

        // 1. Buat Kategori & Soal Bank
        $katTpa = CbtKategori::create(['kode' => 'TPA', 'nama' => 'TPA Logika', 'is_active' => true]);
        $katEsai = CbtKategori::create(['kode' => 'MOT', 'nama' => 'Esai Motivasi', 'is_active' => true]);

        $soalPgRes = $this->postJson('/api/spmb/cbt/soal', [
            'kategori_id' => $katTpa->id,
            'tipe_soal' => CbtSoal::TIPE_PILIHAN_GANDA,
            'tingkat_kesulitan' => CbtSoal::TINGKAT_MUDAH,
            'bobot' => 50,
            'pertanyaan' => 'Berapa 2 + 3 * 4?',
            'pembahasan' => 'Perkalian didahulukan: 2 + 12 = 14',
            'opsi' => [
                ['teks' => '14', 'is_benar' => true],
                ['teks' => '20', 'is_benar' => false],
            ],
        ])->assertStatus(201);
        $soalPgId = (int) $soalPgRes->json('data.id');
        $opsiBenarId = (int) collect($soalPgRes->json('data.opsi'))->firstWhere('is_benar', true)['id'];

        $soalUraianRes = $this->postJson('/api/spmb/cbt/soal', [
            'kategori_id' => $katEsai->id,
            'tipe_soal' => CbtSoal::TIPE_URAIAN,
            'tingkat_kesulitan' => CbtSoal::TINGKAT_SEDANG,
            'bobot' => 50,
            'pertanyaan' => 'Jelaskan motivasi Anda memilih program studi ini.',
        ])->assertStatus(201);
        $soalUraianId = (int) $soalUraianRes->json('data.id');

        // Soal non-dipilih (tidak boleh muncul di runner periode ini)
        $soalLain = CbtSoal::create([
            'kategori_id' => $katTpa->id,
            'tipe_soal' => CbtSoal::TIPE_PILIHAN_GANDA,
            'bobot' => 10,
            'pertanyaan' => 'Soal periode lain yang tidak ditautkan',
            'is_active' => true,
        ]);

        // 2. Buat Periode Ujian (mode terpilih)
        $ujianRes = $this->postJson('/api/spmb/cbt/ujian', [
            'judul' => 'CBT Seleksi Beasiswa Gelombang 1',
            'gelombang_id' => $this->gelombang->id,
            'jalur_masuk_id' => $this->jalur->id,
            'program_studi_id' => $this->prodi->id,
            'tahun_akademik_id' => $this->tahunAkademik->id,
            'durasi_menit' => 60,
            'maks_percobaan' => 1,
            'acak_soal' => false,
            'acak_opsi' => false,
            'tampilkan_hasil_ke_peserta' => true,
            'mode_peserta' => CbtUjian::MODE_TERPILIH,
            'nilai_ambang_lulus' => 60,
            'nilai_ambang_beasiswa' => 85,
            'status' => CbtUjian::STATUS_AKTIF,
        ])->assertStatus(201);
        $ujianId = (int) $ujianRes->json('data.id');

        // 3. Sinkronkan soal aktif ke periode ini
        $this->postJson("/api/spmb/cbt/ujian/{$ujianId}/soal/sync", [
            'items' => [
                ['cbt_soal_id' => $soalPgId, 'urutan' => 1, 'is_active' => true],
                ['cbt_soal_id' => $soalUraianId, 'urutan' => 2, 'is_active' => true],
                ['cbt_soal_id' => $soalLain->id, 'urutan' => 3, 'is_active' => false],
            ],
        ])->assertStatus(200);

        // 4. Undang hanya camabaA
        $this->postJson("/api/spmb/cbt/ujian/{$ujianId}/peserta", [
            'pendaftaran_ids' => [$this->pendaftaranA->id],
            'catatan' => 'Kandidat Beasiswa',
        ])->assertStatus(200);

        // 5. camabaB tidak diundang -> ditolak 403
        Passport::actingAs($this->camabaB);
        $this->getJson('/api/spmb/cbt/saya')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data.ujian_list');
        $this->postJson("/api/spmb/cbt/saya/{$ujianId}/mulai")->assertStatus(403);

        // 6. camabaA mulai ujian
        Passport::actingAs($this->camabaA);
        $this->getJson('/api/spmb/cbt/saya')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.ujian_list');

        $attemptRes = $this->postJson("/api/spmb/cbt/saya/{$ujianId}/mulai")->assertStatus(200);
        $attemptId = (int) $attemptRes->json('data.id');

        // 7. Ambil soal runner -> pastikan hanya 2 soal aktif & TIDAK ADA kunci jawaban
        $runnerRes = $this->getJson("/api/spmb/cbt/attempt/{$attemptId}/soal")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.items');

        $rawContent = $runnerRes->getContent();
        $this->assertStringNotContainsString('is_benar', $rawContent);
        $this->assertStringNotContainsString('kunci_jawaban', $rawContent);
        $this->assertStringNotContainsString('pembahasan', $rawContent);

        // Cross-user access check: camabaB tidak bisa akses attempt milik camabaA
        Passport::actingAs($this->camabaB);
        $this->getJson("/api/spmb/cbt/attempt/{$attemptId}/soal")->assertStatus(403);
        $this->postJson("/api/spmb/cbt/attempt/{$attemptId}/submit")->assertStatus(403);

        // 8. Autosave & Submit oleh camabaA
        Passport::actingAs($this->camabaA);
        $this->putJson("/api/spmb/cbt/attempt/{$attemptId}/autosave", [
            'jawaban' => [
                ['cbt_soal_id' => $soalPgId, 'opsi_dipilih_id' => $opsiBenarId, 'is_ragu' => false],
                ['cbt_soal_id' => $soalUraianId, 'jawaban_teks' => 'Saya ingin berkontribusi di bidang teknologi.', 'is_ragu' => false],
            ],
        ])->assertStatus(200)->assertJsonPath('data.saved_count', 2);

        $submitRes = $this->postJson("/api/spmb/cbt/attempt/{$attemptId}/submit")
            ->assertStatus(200)
            ->assertJsonPath('data.status', CbtAttempt::STATUS_SELESAI)
            ->assertJsonPath('data.butuh_penilaian_manual', true)
            ->assertJsonPath('data.rekomendasi_hasil', CbtAttempt::REKOMENDASI_BELUM_DINILAI);

        $this->assertEquals(50.0, (float) $submitRes->json('data.nilai_akhir'));

        // 9. Admin melihat rekap & melakukan koreksi manual esai
        Passport::actingAs($this->adminSpmb);
        $this->getJson("/api/spmb/cbt/rekap?cbt_ujian_id={$ujianId}")
            ->assertStatus(200)
            ->assertJsonPath('summary.total_attempt', 1)
            ->assertJsonPath('summary.menunggu_evaluasi', 1);

        $detailRes = $this->getJson("/api/spmb/cbt/attempt/{$attemptId}/evaluasi")->assertStatus(200);
        $jawabanUraian = collect($detailRes->json('data.jawaban'))->firstWhere('cbt_soal_id', $soalUraianId);

        $this->patchJson("/api/spmb/cbt/attempt/{$attemptId}/evaluasi", [
            'koreksi' => [
                [
                    'jawaban_id' => $jawabanUraian['id'],
                    'skor_diperoleh' => 45,
                    'is_benar' => true,
                    'catatan_koreksi' => 'Motivasi sangat jelas',
                ],
            ],
            'catatan_panitia' => 'Direkomendasikan beasiswa prestasi.',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.rekomendasi_hasil', CbtAttempt::REKOMENDASI_LAYAK_BEASISWA)
            ->assertJsonPath('data.butuh_penilaian_manual', false);

        $this->assertEquals(95.0, (float) CbtAttempt::findOrFail($attemptId)->nilai_akhir);

        // 10. Ekspor mencatat audit log setelah file berhasil dibuat dan mengamankan formula CSV.
        $this->pendaftaranA->update(['nama_lengkap' => '=1+1']);
        $exportRes = $this->get("/api/spmb/cbt/rekap/export?cbt_ujian_id={$ujianId}")
            ->assertStatus(200);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $exportRes->headers->get('Content-Type')
        );
        $exportRes->streamedContent();

        $csvRes = $this->get("/api/spmb/cbt/rekap/export?cbt_ujian_id={$ujianId}&format=csv")
            ->assertStatus(200);
        $this->assertStringContainsString("'=1+1", $csvRes->streamedContent());

        $this->assertDatabaseHas('core_audit_logs', [
            'module' => 'SPMB',
            'action' => 'export',
            'table_name' => 'spmb_cbt_attempt',
            'user_id' => $this->adminSpmb->id,
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'module' => 'SPMB',
            'action' => 'create',
            'table_name' => 'spmb_cbt_ujian_soal',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'module' => 'SPMB',
            'action' => 'create',
            'table_name' => 'spmb_cbt_jawaban',
        ]);
    }

    /**
     * @return array{0: int, 1: int, 2: array<int, int>, 3: int} ujianId, soalId, opsiIds, attemptId
     */
    private function siapkanAttemptBerjalan(): array
    {
        Passport::actingAs($this->adminSpmb);
        $soal = $this->postJson('/api/spmb/cbt/soal', $this->payloadSoal())->assertStatus(201);
        $soalId = (int) $soal->json('data.id');
        $opsiIds = array_column($soal->json('data.opsi'), 'id');

        $ujianId = (int) $this->postJson('/api/spmb/cbt/ujian', [
            'judul' => 'CBT Integritas',
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'durasi_menit' => 60,
            'status' => CbtUjian::STATUS_AKTIF,
        ])->assertStatus(201)->json('data.id');
        $this->postJson("/api/spmb/cbt/ujian/{$ujianId}/soal/sync", [
            'items' => [['cbt_soal_id' => $soalId]],
        ])->assertStatus(200);

        Passport::actingAs($this->camabaA);
        $attemptId = (int) $this->postJson("/api/spmb/cbt/saya/{$ujianId}/mulai")->assertStatus(200)->json('data.id');
        $this->putJson("/api/spmb/cbt/attempt/{$attemptId}/autosave", [
            'jawaban' => [['cbt_soal_id' => $soalId, 'opsi_dipilih_id' => $opsiIds[0]]],
        ])->assertStatus(200);
        Passport::actingAs($this->adminSpmb);

        return [$ujianId, $soalId, $opsiIds, $attemptId];
    }

    private function payloadSoal(array $override = []): array
    {
        return array_merge([
            'tipe_soal' => CbtSoal::TIPE_PILIHAN_GANDA,
            'bobot' => 10,
            'pertanyaan' => 'Berapa 1 + 1?',
            'opsi' => [
                ['teks' => '2', 'is_benar' => true],
                ['teks' => '3', 'is_benar' => false],
            ],
        ], $override);
    }

    public function test_editing_typo_keeps_option_ids_and_selected_answers(): void
    {
        [, $soalId, $opsiIds, $attemptId] = $this->siapkanAttemptBerjalan();

        $res = $this->putJson("/api/spmb/cbt/soal/{$soalId}", $this->payloadSoal([
            'pertanyaan' => 'Berapakah 1 + 1?',
            'opsi' => [
                ['teks' => 'Dua', 'is_benar' => true],
                ['teks' => 'Tiga', 'is_benar' => false],
            ],
        ]))->assertStatus(200);

        $this->assertSame($opsiIds, array_column($res->json('data.opsi'), 'id'));
        $this->assertDatabaseHas('spmb_cbt_jawaban', ['attempt_id' => $attemptId, 'opsi_dipilih_id' => $opsiIds[0]]);
    }

    public function test_scoring_changes_are_rejected_once_question_has_attempts(): void
    {
        [$ujianId, $soalId, $opsiIds] = $this->siapkanAttemptBerjalan();
        $url = "/api/spmb/cbt/soal/{$soalId}";

        $this->putJson($url, $this->payloadSoal(['bobot' => 20]))->assertStatus(422);
        $this->putJson($url, $this->payloadSoal(['opsi' => [
            ['teks' => '2', 'is_benar' => false],
            ['teks' => '3', 'is_benar' => true],
        ]]))->assertStatus(422);
        $this->putJson($url, $this->payloadSoal(['opsi' => [
            ['teks' => '3', 'is_benar' => true],
            ['teks' => '2', 'is_benar' => false],
        ]]))->assertStatus(422);
        $this->postJson("{$url}/opsi", ['teks' => '4', 'is_benar' => false])->assertStatus(422);
        $this->putJson("{$url}/opsi/{$opsiIds[1]}", ['teks' => '3', 'is_benar' => true])->assertStatus(422);
        $this->deleteJson("{$url}/opsi/{$opsiIds[0]}")->assertStatus(422);

        $sync = "/api/spmb/cbt/ujian/{$ujianId}/soal/sync";
        $this->postJson($sync, ['items' => [['cbt_soal_id' => $soalId, 'bobot_override' => 25]]])->assertStatus(422);
        $this->postJson($sync, ['items' => [['cbt_soal_id' => $soalId, 'is_active' => false]]])->assertStatus(422);
        $this->postJson($sync, ['items' => [['cbt_soal_id' => $soalId, 'urutan' => 5]]])->assertStatus(200);

        $this->assertDatabaseHas('spmb_cbt_soal', ['id' => $soalId, 'bobot' => 10]);
        $this->assertDatabaseHas('spmb_cbt_soal_opsi', ['id' => $opsiIds[0], 'is_benar' => true, 'teks' => '2']);
    }

    public function test_unused_question_options_can_still_be_changed(): void
    {
        Passport::actingAs($this->adminSpmb);
        $soalId = (int) $this->postJson('/api/spmb/cbt/soal', $this->payloadSoal())->json('data.id');

        $this->putJson("/api/spmb/cbt/soal/{$soalId}", $this->payloadSoal(['bobot' => 20, 'opsi' => [
            ['teks' => '3', 'is_benar' => false],
            ['teks' => '2', 'is_benar' => true],
            ['teks' => '4', 'is_benar' => false],
        ]]))->assertStatus(200)->assertJsonCount(3, 'data.opsi');
    }

    public function test_command_closes_only_expired_attempts_and_scores_them(): void
    {
        [, , , $attemptId] = $this->siapkanAttemptBerjalan();

        $this->artisan('spmb:tutup-cbt-kadaluarsa')->assertSuccessful();
        $this->assertDatabaseHas('spmb_cbt_attempt', ['id' => $attemptId, 'status' => CbtAttempt::STATUS_BERLANGSUNG]);

        $this->travel(3)->hours();
        $this->artisan('spmb:tutup-cbt-kadaluarsa')->assertSuccessful();

        $attempt = CbtAttempt::findOrFail($attemptId);
        $this->assertSame(CbtAttempt::STATUS_KADALUARSA, $attempt->status);
        $this->assertEquals(100.0, (float) $attempt->nilai_akhir);
        $this->assertTrue($attempt->submitted_at->equalTo($attempt->deadline_at));
    }

    public function test_category_used_by_question_cannot_be_deleted(): void
    {
        Passport::actingAs($this->adminSpmb);
        $dipakai = CbtKategori::create(['nama' => 'Dipakai', 'is_active' => true]);
        $kosong = CbtKategori::create(['nama' => 'Kosong', 'is_active' => true]);
        $this->postJson('/api/spmb/cbt/soal', $this->payloadSoal(['kategori_id' => $dipakai->id]))->assertStatus(201);

        $this->deleteJson("/api/spmb/cbt/kategori/{$dipakai->id}")->assertStatus(422);
        $this->deleteJson("/api/spmb/cbt/kategori/{$kosong->id}")->assertStatus(200);

        $this->assertNotSoftDeleted('spmb_cbt_kategori', ['id' => $dipakai->id]);
        $this->assertSoftDeleted('spmb_cbt_kategori', ['id' => $kosong->id]);
    }

    public function test_question_list_accepts_textual_boolean_query(): void
    {
        Passport::actingAs($this->adminSpmb);
        $this->postJson('/api/spmb/cbt/soal', $this->payloadSoal())->assertStatus(201);

        $this->getJson('/api/spmb/cbt/soal?per_page=100&is_active=true')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->getJson('/api/spmb/cbt/soal?is_active=false')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson('/api/spmb/cbt/soal?is_active=mungkin')->assertStatus(422);
    }

    private function buatBatch(array $soal, string $judul = 'Batch TPA'): array
    {
        return $this->postJson('/api/spmb/cbt/batch', ['judul' => $judul, 'soal' => $soal])
            ->assertStatus(201)->json('data');
    }

    private function buatUjianDenganBatch(array $batchIds): int
    {
        $ujianId = (int) $this->postJson('/api/spmb/cbt/ujian', [
            'judul' => 'CBT Batch',
            'mode_peserta' => CbtUjian::MODE_SEMUA_PENDAFTAR,
            'durasi_menit' => 60,
            'status' => CbtUjian::STATUS_AKTIF,
        ])->assertStatus(201)->json('data.id');
        $this->putJson("/api/spmb/cbt/ujian/{$ujianId}/batch", ['batch_ids' => $batchIds])->assertStatus(200);

        return $ujianId;
    }

    public function test_batch_saves_all_questions_or_none(): void
    {
        Passport::actingAs($this->adminSpmb);
        $tanpaKunci = $this->payloadSoal(['opsi' => [['teks' => 'a', 'is_benar' => false], ['teks' => 'b', 'is_benar' => false]]]);

        $this->postJson('/api/spmb/cbt/batch', ['judul' => 'Gagal', 'soal' => [$this->payloadSoal(), $tanpaKunci]])
            ->assertStatus(422)->assertJsonValidationErrors(['soal.1']);
        $this->assertDatabaseCount('spmb_cbt_batch', 0);
        $this->assertDatabaseCount('spmb_cbt_soal', 0);

        $batch = $this->buatBatch([$this->payloadSoal(), $this->payloadSoal(['pertanyaan' => 'Kedua'])]);
        $this->assertCount(2, $batch['soal']);
    }

    public function test_period_questions_follow_selected_batches(): void
    {
        Passport::actingAs($this->adminSpmb);
        $a = $this->buatBatch([$this->payloadSoal()], 'A');
        $b = $this->buatBatch([$this->payloadSoal(['pertanyaan' => 'B1'])], 'B');
        $ujianId = $this->buatUjianDenganBatch([$a['id'], $b['id']]);
        $this->assertSame(2, CbtUjianSoal::where('cbt_ujian_id', $ujianId)->count());

        // Perubahan isi batch ikut ke periode yang belum dikerjakan.
        $this->putJson("/api/spmb/cbt/batch/{$a['id']}", ['judul' => 'A', 'soal' => [
            $a['soal'][0], $this->payloadSoal(['pertanyaan' => 'A2']),
        ]])->assertStatus(200);
        $this->assertSame(3, CbtUjianSoal::where('cbt_ujian_id', $ujianId)->count());

        $this->deleteJson("/api/spmb/cbt/batch/{$a['id']}")->assertStatus(422);
    }

    public function test_batch_is_locked_after_attempt_except_wording(): void
    {
        Passport::actingAs($this->adminSpmb);
        $batch = $this->buatBatch([$this->payloadSoal()]);
        $lain = $this->buatBatch([$this->payloadSoal()], 'Lain');
        $ujianId = $this->buatUjianDenganBatch([$batch['id']]);

        Passport::actingAs($this->camabaA);
        $this->postJson("/api/spmb/cbt/saya/{$ujianId}/mulai")->assertStatus(200);
        Passport::actingAs($this->adminSpmb);

        $url = "/api/spmb/cbt/batch/{$batch['id']}";
        $soal = $batch['soal'][0];
        $this->putJson($url, ['judul' => 'x', 'soal' => [$soal, $this->payloadSoal()]])->assertStatus(422);
        $this->putJson($url, ['judul' => 'x', 'soal' => [array_merge($soal, ['bobot' => 99])]])->assertStatus(422);
        $this->putJson($url, ['judul' => 'x', 'soal' => [array_merge($soal, ['pertanyaan' => 'Redaksi baru'])]])->assertStatus(200);
        $this->putJson("/api/spmb/cbt/ujian/{$ujianId}/batch", ['batch_ids' => [$lain['id']]])->assertStatus(422);
        $this->assertDatabaseHas('spmb_cbt_ujian_batch', ['cbt_ujian_id' => $ujianId, 'cbt_batch_id' => $batch['id']]);
    }
}
