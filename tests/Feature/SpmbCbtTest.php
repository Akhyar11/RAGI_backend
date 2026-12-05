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
}
