<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Khs;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\Sikeu\Beasiswa;
use App\Models\Sikeu\DispensasiTagihan;
use App\Models\Sikeu\MahasiswaBeasiswa;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Simpeg\PresensiPengajaranCutoff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class MobileMahasiswaApiTest extends TestCase
{
    use RefreshDatabase;

    private User $mahasiswaUser;

    private Mahasiswa $mahasiswa;

    private User $dosenUser;

    private User $superAdminUser;

    private TahunAkademik $taAktif;

    private Kelas $kelas;

    private Pertemuan $pertemuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $permManage = Permission::firstOrCreate(
            ['slug' => 'siakad.kelas.manage'],
            ['name' => 'siakad.kelas.manage', 'module' => 'siakad', 'action' => 'update']
        );
        $permRead = Permission::firstOrCreate(
            ['slug' => 'siakad.kelas.read'],
            ['name' => 'siakad.kelas.read', 'module' => 'siakad', 'action' => 'read']
        );
        $permKrsRead = Permission::firstOrCreate(
            ['slug' => 'siakad.krs.read'],
            ['name' => 'siakad.krs.read', 'module' => 'siakad', 'action' => 'read']
        );
        $permNilaiRead = Permission::firstOrCreate(
            ['slug' => 'siakad.nilai.read'],
            ['name' => 'siakad.nilai.read', 'module' => 'siakad', 'action' => 'read']
        );
        $permTagihanRead = Permission::firstOrCreate(
            ['slug' => 'sikeu.tagihan.read'],
            ['name' => 'sikeu.tagihan.read', 'module' => 'sikeu', 'action' => 'read']
        );
        $permDispensasiRead = Permission::firstOrCreate(
            ['slug' => 'sikeu.dispensasi.read'],
            ['name' => 'sikeu.dispensasi.read', 'module' => 'sikeu', 'action' => 'read']
        );
        $permPresensiCreate = Permission::firstOrCreate(
            ['slug' => 'lms.presensi.create'],
            ['name' => 'lms.presensi.create', 'module' => 'lms', 'action' => 'create']
        );
        $permForumRead = Permission::firstOrCreate(
            ['slug' => 'lms.forum.read'],
            ['name' => 'lms.forum.read', 'module' => 'lms', 'action' => 'read']
        );

        $roleMhs = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa']);
        $roleMhs->permissions()->syncWithoutDetaching([
            $permRead->id,
            $permKrsRead->id,
            $permNilaiRead->id,
            $permTagihanRead->id,
            $permDispensasiRead->id,
            $permPresensiCreate->id,
            $permForumRead->id,
        ]);

        $roleDosen = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen Pengajar']);
        $roleDosen->permissions()->syncWithoutDetaching([$permManage->id, $permRead->id]);

        $roleSuper = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);

        $this->mahasiswaUser = User::factory()->create([
            'username' => '2026009001',
            'email' => 'mhs.mobile@kampus.ac.id',
        ]);
        $this->mahasiswaUser->roles()->sync([$roleMhs->id]);

        $this->dosenUser = User::factory()->create([
            'username' => 'dosen.mobile',
            'email' => 'dosen.mobile@kampus.ac.id',
        ]);
        $this->dosenUser->roles()->sync([$roleDosen->id]);

        $this->superAdminUser = User::factory()->create([
            'username' => 'superadmin.mobile',
            'email' => 'super.mobile@kampus.ac.id',
        ]);
        $this->superAdminUser->roles()->sync([$roleSuper->id]);

        $prodi = ProgramStudi::create([
            'kode_prodi' => 'IF-MOB',
            'nama' => 'Informatika Mobile',
            'jenjang' => 'S1',
        ]);

        $kurikulum = Kurikulum::create([
            'program_studi_id' => $prodi->id,
            'kode' => 'KUR-MOB-2026',
            'nama' => 'Kurikulum Mobile 2026',
            'tahun_berlaku' => 2026,
            'is_active' => true,
        ]);

        $mk = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id,
            'kode_mk' => 'IF-MOB-101',
            'nama' => 'Pemrograman Mobile Terpadu',
            'sks_teori' => 2,
            'sks_praktik' => 1,
            'total_sks' => 3,
            'semester_anjuran' => 3,
            'is_active' => true,
        ]);

        $this->taAktif = TahunAkademik::create([
            'kode' => '20261',
            'nama' => 'Ganjil 2026/2027',
            'tahun_mulai' => 2026,
            'tahun_selesai' => 2027,
            'is_active' => true,
        ]);

        $dosen = Dosen::create([
            'user_id' => $this->dosenUser->id,
            'program_studi_id' => $prodi->id,
            'nidn' => '0411223344',
            'nama_lengkap' => 'Dr. Dosen Mobile, M.Kom.',
            'status_aktif' => 'aktif',
        ]);

        $this->mahasiswa = Mahasiswa::create([
            'user_id' => $this->mahasiswaUser->id,
            'program_studi_id' => $prodi->id,
            'dosen_wali_id' => $dosen->id,
            'nim' => '2026009001',
            'nama_lengkap' => 'Mahasiswa Mobile Satu',
            'email' => 'mhs.mobile@kampus.ac.id',
            'angkatan' => 2026,
            'kelas' => 'Reguler',
            'status' => 'A',
        ]);

        $this->kelas = Kelas::create([
            'mata_kuliah_id' => $mk->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'program_studi_id' => $prodi->id,
            'kode_kelas' => 'IF-MOB-A',
            'nama_kelas' => 'Kelas Mobile A',
            'kapasitas' => 40,
            'kuota_krs' => 40,
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:30',
        ]);

        DosenPengampu::create([
            'kelas_id' => $this->kelas->id,
            'dosen_id' => $dosen->id,
            'peran' => 'pengampu_utama',
        ]);

        $krs = Krs::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'status' => 'disetujui',
            'total_sks_diambil' => 3,
        ]);

        $krsDetail = KrsDetail::create([
            'krs_id' => $krs->id,
            'kelas_id' => $this->kelas->id,
            'status' => 'aktif',
        ]);

        NilaiMahasiswa::create([
            'krs_detail_id' => $krsDetail->id,
            'nilai_akhir' => 90,
            'nilai_huruf' => 'A',
            'bobot_mutu' => 4.00,
            'is_final' => true,
        ]);

        Khs::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'ips' => 4.00,
            'ipk' => 4.00,
            'total_sks_semester' => 3,
            'sks_kumulatif' => 3,
            'is_locked' => true,
        ]);

        $this->pertemuan = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-01',
            'materi' => 'Pengenalan Flutter & REST API',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:30',
            'status_pertemuan' => 'belum',
        ]);

        $now = now();
        DB::table('spmb_master_referensi')->updateOrInsert(
            ['modul' => 'siakad', 'tipe' => 'status_absensi', 'kode' => 'hadir'],
            ['modul' => 'siakad', 'tipe' => 'status_absensi', 'kode' => 'hadir', 'nama' => 'Hadir', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
        );

        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'INV-MOB-2026-001',
            'mahasiswa_id' => $this->mahasiswa->id,
            'tahun_akademik_id' => $this->taAktif->id,
            'total_tagihan' => 5000000,
            'total_potongan' => 1000000,
            'total_denda' => 0,
            'total_bayar' => 1500000,
            'status' => 'sebagian',
            'jatuh_tempo' => '2026-12-01',
        ]);

        $beasiswa = Beasiswa::create([
            'kode' => 'BEA-PRESTASI',
            'nama' => 'Beasiswa Prestasi Akademik',
            'tipe_potongan' => 'nominal',
            'nilai_potongan' => 1000000,
            'is_active' => true,
        ]);

        MahasiswaBeasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'beasiswa_id' => $beasiswa->id,
            'nim' => $this->mahasiswa->nim,
            'nama_mahasiswa' => $this->mahasiswa->nama_lengkap,
            'status' => 'aktif',
        ]);

        DispensasiTagihan::create([
            'tagihan_id' => $tagihan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'tipe_dispensasi' => 'cicilan',
            'jatuh_tempo_baru' => '2026-12-31',
            'jumlah_cicilan' => 2,
            'nominal_per_cicilan' => 1250000,
            'alasan' => 'Cicilan UKT Semester Ganjil',
            'allow_krs' => true,
            'status' => 'approved',
        ]);
    }

    public function test_mobile_mahasiswa_get_endpoints_home_lms_siakad_presensi_dan_sikeu(): void
    {
        // Dosen membuka sesi presensi 30 detik terlebih dahulu
        Passport::actingAs($this->dosenUser);
        $bukaSesiRes = $this->postJson("/api/v1/lms/pertemuan/{$this->pertemuan->id}/buka-sesi", [
            'materi' => 'Integrasi Mobile API & QR Scanner 30 Detik',
            'catatan_pertemuan' => 'Simulasi scan QR dari aplikasi mobile mahasiswa.',
        ]);
        $bukaSesiRes->assertStatus(200);
        $qrPayload = $bukaSesiRes->json('data.qr_payload');

        // Login sebagai Mahasiswa di Aplikasi Mobile
        Passport::actingAs($this->mahasiswaUser);

        // 1. GET /api/v1/mobile/mahasiswa/home
        $homeRes = $this->getJson('/api/v1/mobile/mahasiswa/home');
        $homeRes->assertStatus(200)
            ->assertJsonPath('data.mahasiswa.nim', '2026009001')
            ->assertJsonPath('data.periode_aktif.kode', '20261')
            ->assertJsonPath('data.sesi_presensi_aktif.0.pertemuan_id', $this->pertemuan->id)
            ->assertJsonPath('data.sikeu_ringkasan.total_tagihan', 5000000)
            ->assertJsonPath('data.sikeu_ringkasan.total_potongan_beasiswa', 1000000)
            ->assertJsonPath('data.sikeu_ringkasan.total_sisa_bayar', 2500000);

        // 2. GET /api/v1/mobile/mahasiswa/periode
        $this->getJson('/api/v1/mobile/mahasiswa/periode')
            ->assertStatus(200)
            ->assertJsonPath('data.periode_aktif.id', $this->taAktif->id);

        // 3. POST /api/v1/mobile/mahasiswa/presensi/scan & GET /api/v1/mobile/mahasiswa/presensi/rekap
        $this->postJson('/api/v1/mobile/mahasiswa/presensi/scan', [
            'qr_payload' => $qrPayload,
            'device_info' => 'RAG-Mobile/1.0 (Android 15)',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'hadir');

        $this->getJson('/api/v1/mobile/mahasiswa/presensi/rekap')
            ->assertStatus(200)
            ->assertJsonPath('data.rekap_kelas.0.hadir', 1);

        // 4. GET /api/v1/mobile/mahasiswa/lms/*
        $this->getJson('/api/v1/mobile/mahasiswa/lms/overview')
            ->assertStatus(200)
            ->assertJsonPath('data.role', 'mahasiswa');

        $this->getJson('/api/v1/mobile/mahasiswa/lms/kelas')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/mobile/mahasiswa/lms/kelas/{$this->kelas->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.viewer_context.viewer_mode', 'mahasiswa');

        $this->getJson("/api/v1/mobile/mahasiswa/lms/pertemuan/{$this->pertemuan->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.my_absensi.status', 'hadir');

        $this->getJson('/api/v1/mobile/mahasiswa/lms/tugas')->assertStatus(200);
        $this->getJson('/api/v1/mobile/mahasiswa/lms/tryout')->assertStatus(200);
        $this->getJson('/api/v1/mobile/mahasiswa/lms/forum')->assertStatus(200);

        // 5. GET /api/v1/mobile/mahasiswa/siakad/*
        $this->getJson('/api/v1/mobile/mahasiswa/siakad/profil')
            ->assertStatus(200)
            ->assertJsonPath('data.nim', '2026009001');

        $this->getJson('/api/v1/mobile/mahasiswa/siakad/jadwal')
            ->assertStatus(200)
            ->assertJsonPath('data.total_kelas', 1);

        $this->getJson('/api/v1/mobile/mahasiswa/siakad/krs')
            ->assertStatus(200)
            ->assertJsonPath('data.total_sks', 3);

        $this->getJson('/api/v1/mobile/mahasiswa/siakad/khs')
            ->assertStatus(200)
            ->assertJsonPath('data.ipk_terakhir', 4);

        $this->getJson('/api/v1/mobile/mahasiswa/siakad/transkrip')
            ->assertStatus(200)
            ->assertJsonPath('data.ringkasan.total_sks_lulus', 3);

        // 6. GET /api/v1/mobile/mahasiswa/sikeu/*
        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/ringkasan')
            ->assertStatus(200)
            ->assertJsonPath('data.total_sisa_bayar', 2500000);

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/tagihan')
            ->assertStatus(200)
            ->assertJsonPath('data.tagihan.0.nomor_tagihan', 'INV-MOB-2026-001')
            ->assertJsonPath('data.tagihan.0.source_system', 'SIAKAD')
            ->assertJsonPath('data.tagihan.0.can_pay', true);

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/pembayaran')
            ->assertStatus(200);

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/beasiswa')
            ->assertStatus(200)
            ->assertJsonPath('data.beasiswa.0.program_beasiswa.kode', 'BEA-PRESTASI');

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/dispensasi')
            ->assertStatus(200)
            ->assertJsonPath('data.memiliki_tunggakan_dispensasi_sebelumnya', true);
    }

    public function test_daftar_tagihan_portal_mengabaikan_identitas_mahasiswa_dari_request(): void
    {
        $mahasiswaLain = Mahasiswa::create([
            'program_studi_id' => $this->mahasiswa->program_studi_id,
            'nim' => '2026009002',
            'nama_lengkap' => 'Mahasiswa Lain',
            'angkatan' => 2026,
            'status' => 'A',
        ]);
        $tagihanLain = TagihanMahasiswa::create([
            'mahasiswa_id' => $mahasiswaLain->id,
            'nomor_tagihan' => 'INV-MAHASISWA-LAIN',
            'total_tagihan' => 100000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);

        Passport::actingAs($this->mahasiswaUser);
        $this->getJson('/api/v1/sikeu/mahasiswa/tagihan?mahasiswa_id=' . $mahasiswaLain->id . '&nim=' . $mahasiswaLain->nim)
            ->assertOk()
            ->assertJsonMissing(['id' => $tagihanLain->id])
            ->assertJsonFragment(['nomor_tagihan' => 'INV-MOB-2026-001']);
    }

    public function test_superadmin_tanpa_profil_mahasiswa_ditolak_mengakses_endpoint_mobile_mahasiswa(): void
    {
        Passport::actingAs($this->superAdminUser);

        $this->getJson('/api/v1/mobile/mahasiswa/home')
            ->assertStatus(403);
    }

    /**
     * Buka sesi presensi oleh dosen pengampu, lalu kembalikan payload QR dan token aktifnya.
     */
    private function bukaSesiCheckIn(string $materi): array
    {
        Passport::actingAs($this->dosenUser);
        $response = $this->postJson("/api/v1/lms/pertemuan/{$this->pertemuan->id}/buka-sesi", [
            'materi' => $materi,
            'catatan_pertemuan' => 'Simulasi self check-in mahasiswa.',
        ]);
        $response->assertOk();

        $qrPayload = (string) $response->json('data.qr_payload');

        return [
            'qr_payload' => $qrPayload,
            'token' => explode(':', $qrPayload)[2] ?? null,
        ];
    }

    public function test_alias_check_in_mobile_mencatat_hadir_dari_qr_payload(): void
    {
        $sesi = $this->bukaSesiCheckIn('Self check-in via alias mobile');

        Passport::actingAs($this->mahasiswaUser);
        $this->postJson('/api/v1/mobile/mahasiswa/presensi/check-in', [
            'qr_payload' => $sesi['qr_payload'],
            'device_info' => 'RAG-Mobile/2.0 (check-in alias)',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ])->assertOk()
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['pertemuan_id', 'pertemuan_ke', 'tanggal', 'kelas_id', 'status', 'waktu_absen'],
            ])
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pertemuan_id', $this->pertemuan->id)
            ->assertJsonPath('data.status', 'hadir');

        $this->assertDatabaseHas('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => 'hadir',
            'is_submitted' => true,
        ]);
    }

    public function test_alias_check_in_lms_mencatat_hadir_dari_pertemuan_id_dan_token(): void
    {
        $sesi = $this->bukaSesiCheckIn('Self check-in via alias LMS');

        Passport::actingAs($this->mahasiswaUser);
        $this->postJson('/api/v1/lms/presensi/check-in', [
            'pertemuan_id' => $this->pertemuan->id,
            'token' => $sesi['token'],
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pertemuan_id', $this->pertemuan->id)
            ->assertJsonPath('data.kelas_id', $this->kelas->id)
            ->assertJsonPath('data.status', 'hadir');

        $this->assertDatabaseHas('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => 'hadir',
            'is_submitted' => true,
        ]);
    }

    public function test_alias_check_in_menolak_token_salah_dan_mahasiswa_di_luar_krs(): void
    {
        $sesi = $this->bukaSesiCheckIn('Uji penolakan check-in');
        $tokenSalah = $sesi['token'] === '000000' ? '111111' : '000000';

        Passport::actingAs($this->mahasiswaUser);

        $this->postJson('/api/v1/mobile/mahasiswa/presensi/check-in', [
            'pertemuan_id' => $this->pertemuan->id,
            'token' => $tokenSalah,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.token.0', 'Token absensi tidak cocok atau tidak valid.');

        KrsDetail::query()->where('kelas_id', $this->kelas->id)->delete();

        $this->postJson('/api/v1/mobile/mahasiswa/presensi/check-in', [
            'qr_payload' => $sesi['qr_payload'],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.token.0', 'Anda tidak terdaftar pada kelas perkuliahan ini.');

        $this->assertDatabaseMissing('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => 'hadir',
        ]);
    }

    public function test_alias_check_in_menolak_akun_tanpa_profil_mahasiswa(): void
    {
        $sesi = $this->bukaSesiCheckIn('Uji akun non-mahasiswa');

        $role = Role::firstOrCreate(['slug' => 'staff-presensi-check-in'], ['name' => 'Staff Presensi Check-in']);
        $role->permissions()->syncWithoutDetaching([
            Permission::where('slug', 'lms.presensi.create')->firstOrFail()->id,
            Permission::where('slug', 'siakad.kelas.read')->firstOrFail()->id,
        ]);
        $staff = User::factory()->create([
            'username' => 'staff.checkin',
            'email' => 'staff.checkin@kampus.ac.id',
        ]);
        $staff->roles()->sync([$role->id]);

        Passport::actingAs($staff);

        $this->postJson('/api/v1/mobile/mahasiswa/presensi/check-in', [
            'qr_payload' => $sesi['qr_payload'],
        ])->assertStatus(403)
            ->assertJsonPath('message', 'Endpoint aplikasi mobile mahasiswa hanya dapat diakses oleh akun dengan profil Mahasiswa aktif.');

        $this->postJson('/api/v1/lms/presensi/check-in', [
            'pertemuan_id' => $this->pertemuan->id,
            'token' => $sesi['token'],
        ])->assertStatus(403)
            ->assertJsonPath('message', 'Fitur presensi token mandiri hanya dapat digunakan oleh Mahasiswa.');

        $this->assertDatabaseMissing('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => 'hadir',
        ]);
    }

    public function test_alias_check_in_diblokir_oleh_cutoff_presensi_simpeg(): void
    {
        $sesi = $this->bukaSesiCheckIn('Uji cutoff presensi');

        PresensiPengajaranCutoff::updateOrCreate(
            ['periode' => '2026-10'],
            [
                'cutoff_at' => now()->subDay(),
                'set_by' => $this->superAdminUser->id,
            ]
        );

        $pesanCutoff = 'Batas waktu pengisian presensi periode ini telah berakhir. Hubungi Admin SIMPEG jika memerlukan izin khusus.';

        Passport::actingAs($this->mahasiswaUser);

        $this->postJson('/api/v1/mobile/mahasiswa/presensi/check-in', [
            'qr_payload' => $sesi['qr_payload'],
        ])->assertUnprocessable()->assertJsonPath('errors.presensi.0', $pesanCutoff);

        $this->postJson('/api/v1/lms/presensi/check-in', [
            'pertemuan_id' => $this->pertemuan->id,
            'token' => $sesi['token'],
        ])->assertUnprocessable()->assertJsonPath('errors.presensi.0', $pesanCutoff);

        $this->assertDatabaseMissing('siakad_absensi_mahasiswa', [
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => 'hadir',
        ]);
    }

    public function test_mahasiswa_dapat_membuat_tagihan_mandiri_dan_membaca_biaya_admin_kanal(): void
    {
        $permCreate = Permission::firstOrCreate(
            ['slug' => 'sikeu.pembayaran.create'],
            ['name' => 'sikeu.pembayaran.create', 'module' => 'sikeu', 'action' => 'create']
        );
        $this->mahasiswaUser->roles()->first()->permissions()->syncWithoutDetaching([$permCreate->id]);

        $masterBiaya = \App\Models\Sikeu\MasterBiaya::create([
            'kode' => 'WISUDA-TEST',
            'nama' => 'Biaya Wisuda Test',
            'tipe' => 'wisuda',
            'is_active' => true,
        ]);

        $tarif = \App\Models\Sikeu\SettingTarif::create([
            'master_biaya_id' => $masterBiaya->id,
            'tahun_angkatan' => 2025,
            'nominal' => 500000,
            'semester' => 6,
            'is_active' => true,
        ]);

        \App\Models\Sikeu\PaymentGatewayConfig::create([
            'gateway_name' => 'midtrans',
            'environment' => 'sandbox',
            'is_active' => true,
            'is_default' => true,
            'va_fee' => 4000,
            'vat_percent' => 0,
            'charge_fee_to_payer' => true,
        ]);

        Passport::actingAs($this->mahasiswaUser);

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/payment-channels')
            ->assertOk()
            ->assertJsonPath('data.bsn_admin_fee', 1500)
            ->assertJsonPath('data.active_gateway.gateway_name', 'midtrans')
            ->assertJsonPath('data.active_gateway.admin_fee', 4000);

        $res = $this->postJson('/api/v1/mobile/mahasiswa/sikeu/buat-tagihan', [
            'setting_tarif_ids' => [$tarif->id],
            'bank_kode' => 'BSN',
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.virtual_account.bank_kode', 'BSN')
            ->assertJsonPath('data.virtual_account.admin_fee', 1500)
            ->assertJsonPath('data.virtual_account.nominal_instruksi', 500000)
            ->assertJsonPath('data.virtual_account.total_dengan_admin', 501500);

        $tagihanId = $res->json('data.tagihan_id');
        $this->assertDatabaseHas('sikeu_detail_tagihan', [
            'tagihan_id' => $tagihanId,
            'master_biaya_id' => $masterBiaya->id,
            'nominal' => 500000,
        ]);
    }

    public function test_mahasiswa_dapat_checkout_gateway_lebih_dari_satu_tagihan_sekaligus(): void
    {
        $permCreate = Permission::firstOrCreate(
            ['slug' => 'sikeu.pembayaran.create'],
            ['name' => 'sikeu.pembayaran.create', 'module' => 'sikeu', 'action' => 'create']
        );
        $this->mahasiswaUser->roles()->first()->permissions()->syncWithoutDetaching([$permCreate->id]);

        \App\Models\Sikeu\PaymentGatewayConfig::create([
            'gateway_name' => 'midtrans',
            'environment' => 'sandbox',
            'api_key_encrypted' => 'SB-Mid-server-test-key',
            'is_active' => true,
            'is_default' => true,
            'va_fee' => 4000,
            'vat_percent' => 0,
            'charge_fee_to_payer' => true,
        ]);

        $t1 = \App\Models\Sikeu\TagihanMahasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'nomor_tagihan' => 'TAG-BATCH-001',
            'total_tagihan' => 300000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);
        $t2 = \App\Models\Sikeu\TagihanMahasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'nomor_tagihan' => 'TAG-BATCH-002',
            'total_tagihan' => 200000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'app.sandbox.midtrans.com/*' => \Illuminate\Support\Facades\Http::response([
                'token' => 'snap-token-batch-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-batch-123',
            ], 201),
        ]);

        Passport::actingAs($this->mahasiswaUser);

        $res = $this->postJson('/api/v1/mobile/mahasiswa/sikeu/checkout-batch', [
            'tagihan_ids' => [$t1->id, $t2->id],
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.gateway_name', 'midtrans')
            ->assertJsonPath('data.base_amount', 500000)
            ->assertJsonPath('data.admin_fee', 4000)
            ->assertJsonPath('data.amount', 504000);
        $providerPayload = Http::recorded()->first()[0]->data();
        $this->assertSame(504000.0, (float) $providerPayload['transaction_details']['gross_amount']);
        $this->assertSame(
            4000.0,
            (float) collect($providerPayload['item_details'])->firstWhere('id', 'ADMIN-FEE')['price'],
        );

        $this->assertDatabaseHas('sikeu_payment_checkouts', [
            'tagihan_id' => $t1->id,
            'gateway_name' => 'midtrans',
            'amount' => 504000,
            'admin_fee' => 4000,
            'status' => 'pending',
        ]);

        $approvalRequired = TagihanMahasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'nomor_tagihan' => 'TAG-BATCH-PENDING-APPROVAL',
            'total_tagihan' => 100000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 0,
            'status' => 'pending_approval',
            'requires_approval' => true,
            'status_approval' => 'pending',
        ]);

        $this->postJson('/api/v1/mobile/mahasiswa/sikeu/checkout-batch', [
            'tagihan_ids' => [$approvalRequired->id],
        ])->assertUnprocessable();

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/tagihan')
            ->assertOk()
            ->assertJsonPath('data.tagihan.0.can_pay', false);

        $this->assertDatabaseMissing('sikeu_payment_checkouts', [
            'tagihan_id' => $approvalRequired->id,
        ]);
    }

    public function test_checkout_h2h_menggunakan_biaya_admin_yang_disetting_keuangan(): void
    {
        $permCreate = Permission::firstOrCreate(
            ['slug' => 'sikeu.pembayaran.create'],
            ['name' => 'sikeu.pembayaran.create', 'module' => 'sikeu', 'action' => 'create']
        );
        $this->mahasiswaUser->roles()->first()->permissions()->syncWithoutDetaching([$permCreate->id]);

        $gatewayConfig = \App\Models\Sikeu\PaymentGatewayConfig::create([
            'gateway_name' => 'bsn_h2h',
            'environment' => 'sandbox',
            'base_url' => 'https://bridge.example.test',
            'api_key_encrypted' => 'bridge-test-token',
            'is_active' => true,
            'is_default' => true,
            'va_fee' => 2500,
            'vat_percent' => 10,
            'charge_fee_to_payer' => true,
        ]);

        $tagihan = TagihanMahasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'nomor_tagihan' => 'TAG-H2H-CONFIG-001',
            'total_tagihan' => 500000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);

        Http::fake([
            'bridge.example.test/sikeu/billing' => Http::response([
                'rc' => 'OK',
                'data' => ['id' => 9911, 'id_tagihan' => 'BILL-9911'],
            ]),
        ]);

        Passport::actingAs($this->mahasiswaUser);
        $response = $this->postJson('/api/v1/mobile/mahasiswa/sikeu/checkout-batch', [
            'tagihan_ids' => [$tagihan->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.gateway_name', 'bsn_h2h')
            ->assertJsonPath('data.h2h.hasil.va_fee', 2750)
            ->assertJsonPath('data.h2h.hasil.total_bridge', 502750);

        $mobileBills = $this->getJson('/api/v1/mobile/mahasiswa/sikeu/tagihan')
            ->assertOk()
            ->json('data.tagihan');
        $mobileH2hBill = collect($mobileBills)->firstWhere('id', $tagihan->id);
        $this->assertNotNull($mobileH2hBill);
        $this->assertSame(500000.0, (float) $mobileH2hBill['h2h_base_amount']);
        $this->assertSame(2750.0, (float) $mobileH2hBill['h2h_admin_fee']);
        $this->assertSame(502750.0, (float) $mobileH2hBill['h2h_total_bridge']);

        $webBills = $this->getJson('/api/v1/sikeu/mahasiswa/tagihan')
            ->assertOk()
            ->json('data');
        $webH2hBill = collect($webBills)->firstWhere('id', $tagihan->id);
        $this->assertNotNull($webH2hBill);
        $this->assertSame(500000.0, (float) $webH2hBill['h2h_base_amount']);
        $this->assertSame(2750.0, (float) $webH2hBill['h2h_admin_fee']);
        $this->assertSame(502750.0, (float) $webH2hBill['h2h_total_bridge']);

        $bridgeRequest = Http::recorded()->first()[0];
        $this->assertSame('https://bridge.example.test/sikeu/billing', $bridgeRequest->url());
        $this->assertSame(502750.0, (float) $bridgeRequest->data()['total_nominal']);
        $this->assertSame(500000.0, (float) $tagihan->fresh()->total_tagihan);
        $this->assertSame(0.0, (float) $tagihan->fresh()->total_bayar);

        $gatewayConfig->update(['va_fee' => 0, 'charge_fee_to_payer' => false]);
        $this->postJson('/api/v1/mobile/mahasiswa/sikeu/checkout-batch', [
            'tagihan_ids' => [$tagihan->id],
        ])
            ->assertCreated()
            ->assertJsonPath('data.h2h.hasil.reused', true)
            ->assertJsonPath('data.h2h.hasil.va_fee', 2750)
            ->assertJsonPath('data.h2h.hasil.total_bridge', 502750);

        Http::assertSentCount(1);
    }

    public function test_checkout_snap_menggunakan_tagihan_mahasiswa_dan_fee_gateway_aktif(): void
    {
        \App\Models\Sikeu\PaymentGatewayConfig::create([
            'gateway_name' => 'midtrans',
            'environment' => 'sandbox',
            'api_key_encrypted' => 'midtrans-test-server-key',
            'public_key_encrypted' => 'midtrans-test-client-key',
            'is_active' => true,
            'is_default' => true,
            'va_fee' => 4000,
            'vat_percent' => 0,
            'charge_fee_to_payer' => true,
        ]);
        $tagihan = TagihanMahasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'nomor_tagihan' => 'TAG-SNAP-STUDENT-001',
            'total_tagihan' => 300000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);
        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'student-snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/student-snap-token',
            ], 201),
        ]);

        Passport::actingAs($this->mahasiswaUser);
        $this->postJson('/api/v1/sikeu/midtrans/snap-token', [
            'tagihan_id' => $tagihan->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.base_amount', 300000)
            ->assertJsonPath('data.admin_fee', 4000)
            ->assertJsonPath('data.amount', 304000)
            ->assertJsonPath('data.gross_amount', 304000);

        $this->assertDatabaseHas('sikeu_payment_checkouts', [
            'tagihan_id' => $tagihan->id,
            'amount' => 304000,
            'admin_fee' => 4000,
            'status' => 'pending',
        ]);
    }

    public function test_periode_aktif_memilih_kode_terbaru_dan_daftar_periode_krs_tersedia(): void
    {
        $taLamaAktif = TahunAkademik::updateOrCreate(
            ['kode' => '20252'],
            [
                'nama' => '2025/2026 Genap',
                'tahun_mulai' => 2025,
                'tahun_selesai' => 2026,
                'is_active' => true,
            ]
        );
        $taBaruAktif = TahunAkademik::updateOrCreate(
            ['kode' => '20261'],
            [
                'nama' => '2026/2027 Ganjil',
                'tahun_mulai' => 2026,
                'tahun_selesai' => 2027,
                'is_active' => true,
            ]
        );
        $taLampau = TahunAkademik::updateOrCreate(
            ['kode' => '20242'],
            [
                'nama' => '2024/2025 Genap',
                'tahun_mulai' => 2024,
                'tahun_selesai' => 2025,
                'is_active' => false,
            ]
        );

        Krs::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'tahun_akademik_id' => $taLampau->id,
            'status' => 'disetujui',
            'total_sks' => 20,
        ]);

        Passport::actingAs($this->mahasiswaUser);

        $home = $this->getJson('/api/v1/mobile/mahasiswa/home')->assertOk();
        $home->assertJsonPath('data.periode_aktif.id', $taBaruAktif->id)
            ->assertJsonPath('data.periode_aktif.nama', '2026/2027 Ganjil');

        $periodeRes = $this->getJson('/api/v1/mobile/mahasiswa/periode')->assertOk();
        $periodeRes->assertJsonPath('data.periode_aktif.id', $taBaruAktif->id);

        $ids = collect($periodeRes->json('data.daftar_periode'))->pluck('id')->all();
        $this->assertContains($taBaruAktif->id, $ids);
        $this->assertContains($taLampau->id, $ids);
        $this->assertNotContains($taLamaAktif->id, $ids);

        // Pastikan endpoint rekap presensi menyertakan detail per pertemuan pada MK tersebut.
        \App\Models\Siakad\AbsensiMahasiswa::create([
            'pertemuan_id' => $this->pertemuan->id,
            'mahasiswa_id' => $this->mahasiswa->id,
            'status' => 'hadir',
            'is_submitted' => true,
        ]);

        $rekap = $this->getJson('/api/v1/mobile/mahasiswa/presensi/rekap?tahun_akademik_id=' . $this->kelas->tahun_akademik_id)
            ->assertOk();
        $rekapKelas = collect($rekap->json('data.rekap_kelas'))->firstWhere('kelas_id', $this->kelas->id);
        $this->assertNotNull($rekapKelas);
        $this->assertSame(1, count($rekapKelas['pertemuan_detail'] ?? []));
        $this->assertSame('hadir', $rekapKelas['pertemuan_detail'][0]['status_presensi'] ?? null);
    }
}
