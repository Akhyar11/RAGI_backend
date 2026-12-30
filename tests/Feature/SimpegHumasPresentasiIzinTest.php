<?php

namespace Tests\Feature;

use App\Events\Simpeg\IzinJamKerjaDisetujui;
use App\Models\OfficeLocation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ShiftScheduleDay;
use App\Models\ShiftTemplate;
use App\Models\Simpeg\GajiDetail;
use App\Models\Simpeg\GajiPegawai;
use App\Models\Simpeg\IzinJamKerja;
use App\Models\Simpeg\MasterJenisIzinJamKerja;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PresensiPegawai;
use App\Models\Simpeg\PresensiPeriode;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use App\Services\AttendanceCutoffService;
use App\Services\AttendanceRecapService;
use App\Services\AttendanceService;
use App\Services\Simpeg\IzinJamKerjaService;
use App\Services\Simpeg\PayrollCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegHumasPresentasiIzinTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $humasUser;
    protected Pegawai $humasPegawai;
    protected Role $humasRole;
    protected MasterJenisIzinJamKerja $jenisPresentasiHumas;
    protected PresensiPeriode $periode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $adminRole = Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Administrator']
        );

        $this->admin = User::factory()->create([
            'username' => 'admin.humas.test',
            'email' => 'admin.humas.test@campus.ac.id',
        ]);
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        // Pastikan permission izin kerja & presensi tersedia (karena RefreshDatabase tidak menjalankan PermissionSeeder)
        $permSlugs = [
            ['slug' => 'simpeg.dashboard.read', 'name' => 'Dashboard SIMPEG', 'module' => 'simpeg', 'action' => 'read'],
            ['slug' => 'simpeg.presensi.read', 'name' => 'Lihat Presensi', 'module' => 'simpeg', 'action' => 'read'],
            ['slug' => 'simpeg.presensi.create', 'name' => 'Tambah Presensi', 'module' => 'simpeg', 'action' => 'create'],
            ['slug' => 'simpeg.izin_kerja.read', 'name' => 'Lihat Izin Kerja', 'module' => 'simpeg', 'action' => 'read'],
            ['slug' => 'simpeg.izin_kerja.create', 'name' => 'Ajukan Izin Kerja', 'module' => 'simpeg', 'action' => 'create'],
            ['slug' => 'simpeg.izin_kerja.update', 'name' => 'Ubah Izin Kerja', 'module' => 'simpeg', 'action' => 'update'],
            ['slug' => 'simpeg.izin_kerja.delete', 'name' => 'Hapus Izin Kerja', 'module' => 'simpeg', 'action' => 'delete'],
            ['slug' => 'simpeg.izin_kerja.approve', 'name' => 'Approve Izin Kerja', 'module' => 'simpeg', 'action' => 'approve'],
            ['slug' => 'simpeg.cuti.manage', 'name' => 'Kelola Cuti & Master Izin', 'module' => 'simpeg', 'action' => 'update'],
        ];
        foreach ($permSlugs as $p) {
            Permission::firstOrCreate(['slug' => $p['slug']], $p);
        }

        // Jalankan seeder humas_marketing & IZIN_PRESENTASI_HUMAS secara idempoten setelah permissions ada
        $this->seed(\Database\Seeders\Simpeg\SimpegHumasMarketingSeeder::class);

        $this->humasRole = Role::where('slug', \Database\Seeders\IAM\RoleSeeder::HUMAS_MARKETING)->firstOrFail();
        $this->jenisPresentasiHumas = MasterJenisIzinJamKerja::where('is_exempt_app_attendance', true)->firstOrFail();

        $unitHumas = UnitKerja::create([
            'nama' => 'Humas dan Marketing',
            'kode' => 'HUMAS',
            'tipe' => 'unit',
            'is_active' => true,
        ]);

        $office = OfficeLocation::create([
            'name' => 'Kampus Pusat',
            'address' => 'Jl. Pendidikan No. 1',
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $shift = ShiftTemplate::create([
            'name' => 'Shift Humas Uji',
            'is_active' => true,
            'late_tolerance_minutes' => 15,
            'early_leave_tolerance_minutes' => 0,
            'max_early_clock_in_minutes' => 60,
            'max_late_clock_in_minutes' => 120,
            'max_early_clock_out_minutes' => 0,
            'max_late_clock_out_minutes' => 240,
            'applies_national_holidays' => true,
        ]);

        foreach ([1, 2, 3, 4, 5] as $dow) {
            ShiftScheduleDay::create([
                'shift_template_id' => $shift->id,
                'day_of_week' => $dow,
                'start_time' => '08:00:00',
                'end_time' => '16:00:00',
                'is_day_off' => false,
            ]);
        }

        $this->humasUser = User::factory()->create([
            'username' => 'humas.staff.test',
            'email' => 'humas.staff.test@campus.ac.id',
        ]);
        $this->humasUser->roles()->syncWithoutDetaching([$this->humasRole->id]);

        $this->humasPegawai = Pegawai::create([
            'user_id' => $this->humasUser->id,
            'unit_kerja_id' => $unitHumas->id,
            'office_location_id' => $office->id,
            'shift_template_id' => $shift->id,
            'nip' => '199502022023012002',
            'nik' => '3372010202950002',
            'nama_lengkap' => 'Siti Aminah, S.I.Kom.',
            'tanggal_lahir' => '1995-02-02',
            'tempat_lahir' => 'Surakarta',
            'jenis_kelamin' => 'P',
            'agama' => 'Islam',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'tanggal_masuk' => '2023-01-01',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->periode = PresensiPeriode::create([
            'nama_periode' => 'Presensi Desember 2026',
            'tanggal_awal' => '2026-12-01',
            'tanggal_akhir' => '2026-12-31',
            'bulan_tahun' => '2026-12',
            'created_by' => $this->admin->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_humas_marketing_role_and_presentasi_humas_master_are_seeded_idempotently(): void
    {
        $this->assertTrue((bool) $this->jenisPresentasiHumas->is_exempt_app_attendance);
        $this->assertSame('tidak_potong', $this->jenisPresentasiHumas->tipe_potongan);
        $this->assertSame('Presentasi Humas', $this->jenisPresentasiHumas->nama);

        // Admin tidak otomatis mendapat role humas_marketing atau profil pegawai
        $this->assertFalse($this->admin->hasRole('humas_marketing'));
        $this->assertNull($this->admin->pegawai);

        // Hak akses role humas_marketing: boleh mengajukan izin, tidak boleh approve/kelola master
        $this->assertTrue($this->humasUser->hasPermission('simpeg.izin_kerja.create'));
        $this->assertFalse($this->humasUser->hasPermission('simpeg.izin_kerja.approve'));
        $this->assertFalse($this->humasUser->hasPermission('simpeg.cuti.manage'));

        // Re-run seeder tidak menduplikasi role atau jenis izin
        $this->seed(\Database\Seeders\Simpeg\SimpegHumasMarketingSeeder::class);

        $this->assertSame(1, Role::where('slug', \Database\Seeders\IAM\RoleSeeder::HUMAS_MARKETING)->count());
        $this->assertSame(1, MasterJenisIzinJamKerja::where('is_exempt_app_attendance', true)->count());
    }

    public function test_humas_user_cannot_approve_own_izin_or_manage_master_jenis_izin(): void
    {
        $createRes = $this->actingAs($this->humasUser, 'api')
            ->postJson('/api/simpeg/izin-kerja', [
                'master_jenis_izin_id' => $this->jenisPresentasiHumas->id,
                'tanggal' => '2026-12-08',
                'jam_mulai' => '09:00',
                'jam_selesai' => '12:00',
                'alasan' => 'Presentasi Humas di SMA Negeri 1',
            ]);

        $createRes->assertStatus(201);
        $izinId = $createRes->json('data.id');

        $this->actingAs($this->humasUser, 'api')
            ->postJson("/api/simpeg/izin-kerja/{$izinId}/approve", [
                'status' => 'disetujui',
            ])
            ->assertStatus(403);

        $this->actingAs($this->humasUser, 'api')
            ->postJson('/api/simpeg/master/jenis-izin-jam-kerja', [
                'nama' => 'Izin Ilegal',
                'kode' => 'IZIN_ILEGAL',
                'tipe_potongan' => 'tidak_potong',
                'is_exempt_app_attendance' => true,
            ])
            ->assertStatus(403);
    }

    public function test_approved_presentasi_humas_exempts_app_attendance_skips_cutoff_and_counts_in_recap_matrix_payroll(): void
    {
        // Hari Selasa 2026-12-08
        Carbon::setTestNow(Carbon::parse('2026-12-08 09:00:00'));

        $izin = IzinJamKerja::create([
            'pegawai_id' => $this->humasPegawai->id,
            'master_jenis_izin_id' => $this->jenisPresentasiHumas->id,
            'tanggal' => '2026-12-08',
            'jam_mulai' => '08:30:00',
            'jam_selesai' => '13:00:00',
            'alasan' => 'Presentasi Humas dan sosialisasi PMB di SMA Negeri 2',
            'status' => 'menunggu',
        ]);

        // Saat masih menunggu -> tetap wajib absen aplikasi
        $this->actingAs($this->humasUser, 'api')
            ->getJson('/api/simpeg/presensi/today')
            ->assertOk()
            ->assertJsonPath('data.is_app_attendance_required', true)
            ->assertJsonPath('data.attendance_exemption', null);

        // Admin menyetujui izin Presentasi Humas
        app(IzinJamKerjaService::class)->approve(
            (string) $izin->id,
            ['status' => 'disetujui', 'catatan_approval' => 'Disetujui untuk tugas presentasi'],
            $this->admin
        );

        // Verifikasi presensi otomatis tercatat sebagai dinas (approved) tanpa wajib scan
        $presensi = PresensiPegawai::where('pegawai_id', $this->humasPegawai->id)
            ->whereDate('tanggal', '2026-12-08')
            ->firstOrFail();

        $this->assertSame('dinas', $presensi->status_kehadiran);
        $this->assertSame('approved', $presensi->status);
        $this->assertSame('izin_jam_kerja', $presensi->source);
        $this->assertTrue((bool) $presensi->is_approved_by_admin);
        $this->assertStringContainsString('Bebas Absen Aplikasi', (string) $presensi->catatan);

        // Retry event bersifat idempoten (catatan tidak terduplikasi dan row tetap 1)
        $catatanAwal = $presensi->catatan;
        IzinJamKerjaDisetujui::dispatch($izin->fresh(['jenisIzin', 'pegawai']));
        $this->assertSame(1, PresensiPegawai::where('pegawai_id', $this->humasPegawai->id)->whereDate('tanggal', '2026-12-08')->count());
        $this->assertSame($catatanAwal, $presensi->fresh()->catatan);

        // Endpoint today menyatakan pegawai tidak wajib absen via aplikasi
        $this->actingAs($this->humasUser, 'api')
            ->getJson('/api/simpeg/presensi/today')
            ->assertOk()
            ->assertJsonPath('data.is_app_attendance_required', false)
            ->assertJsonPath('data.attendance_exemption.kode', 'IZIN_PRESENTASI_HUMAS');

        // Cutoff harian tidak menandai alfa
        $cutoff = app(AttendanceCutoffService::class)->runDailyCutoff('2026-12-08');
        $this->assertSame(0, $cutoff['total_marked_alfa']);
        $this->assertSame('dinas', $presensi->fresh()->status_kehadiran);

        // Matrix bundle menampilkan permission (kuning), bukan absent (hitam) pada 2026-12-08
        $singleDayPeriode = PresensiPeriode::create([
            'nama_periode' => 'Uji Harian Humas',
            'tanggal_awal' => '2026-12-08',
            'tanggal_akhir' => '2026-12-08',
            'bulan_tahun' => '2026-12-08',
            'created_by' => $this->admin->id,
        ]);
        $presensi->update(['presensi_periode_id' => $singleDayPeriode->id]);

        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$singleDayPeriode->id}?bundle=1&view=matrix");

        $matrixRes->assertOk()
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.in_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.out_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.status_kehadiran', 'dinas')
            ->assertJsonPath('data.matrix.0.summary.total_alfa', 0)
            ->assertJsonPath('data.matrix.0.summary.total_hadir', 1);

        // Rekap bulanan menampilkan dinas
        $recap = app(AttendanceRecapService::class)->generateRecap(
            $this->humasPegawai,
            Carbon::parse('2026-12-08'),
            Carbon::parse('2026-12-08')
        );
        $this->assertSame('dinas', $recap['rows'][0]['status_badge']);
        $this->assertSame(1, $recap['summary']['total_dinas']);
        $this->assertSame(0, $recap['summary']['total_alpa']);

        // Payroll tetap menghitung sebagai hadir valid tanpa potongan keterlambatan
        $this->seed(\Database\Seeders\Simpeg\SimpegPayrollFlexibleSeeder::class);
        app(PayrollCalculationService::class)->calculatePayroll('2026-12', $this->humasPegawai->id);
        $gaji = GajiPegawai::where('pegawai_id', $this->humasPegawai->id)
            ->where('periode_bulan_tahun', '2026-12')
            ->firstOrFail();
        $this->assertSame(1, (int) $gaji->jumlah_hari_hadir_tepat_waktu);
        $potonganTerlambat = GajiDetail::where('gaji_pegawai_id', $gaji->id)
            ->where('nominal', '>', 0)
            ->where(function ($q) {
                $q->where('kode_komponen', 'POT_KETERLAMBATAN')
                    ->orWhere('nama_komponen', 'like', '%Terlambat%')
                    ->orWhere('nama_komponen', 'like', '%Keterlambatan%');
            })
            ->sum('nominal');
        $this->assertSame(0.0, (float) $potonganTerlambat);
    }

    public function test_cutoff_skips_approved_exempt_izin_even_without_prior_presensi_row_and_rejected_izin_still_requires_attendance(): void
    {
        // 1. Izin Presentasi Humas disetujui langsung di DB (tanpa event listener sempat membuat presensi row)
        IzinJamKerja::create([
            'pegawai_id' => $this->humasPegawai->id,
            'master_jenis_izin_id' => $this->jenisPresentasiHumas->id,
            'tanggal' => '2026-12-09',
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '14:00:00',
            'alasan' => 'Presentasi Humas di SMK Nusantara',
            'status' => 'disetujui',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);

        $cutoffApproved = app(AttendanceCutoffService::class)->runDailyCutoff('2026-12-09');
        $this->assertSame(0, $cutoffApproved['total_marked_alfa']);
        $this->assertDatabaseHas('simpeg_presensi_pegawai', [
            'pegawai_id' => $this->humasPegawai->id,
            'tanggal' => '2026-12-09',
            'status_kehadiran' => 'dinas',
            'status' => 'approved',
        ]);

        // 2. Izin Presentasi Humas ditolak -> tetap wajib absen dan terkena cutoff alfa
        IzinJamKerja::create([
            'pegawai_id' => $this->humasPegawai->id,
            'master_jenis_izin_id' => $this->jenisPresentasiHumas->id,
            'tanggal' => '2026-12-10',
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '14:00:00',
            'alasan' => 'Presentasi Humas dibatalkan',
            'status' => 'ditolak',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));
        $this->actingAs($this->humasUser, 'api')
            ->getJson('/api/simpeg/presensi/today')
            ->assertOk()
            ->assertJsonPath('data.is_app_attendance_required', true);

        $cutoffRejected = app(AttendanceCutoffService::class)->runDailyCutoff('2026-12-10');
        $this->assertSame(1, $cutoffRejected['total_marked_alfa']);
        $rejectedRow = PresensiPegawai::where('pegawai_id', $this->humasPegawai->id)
            ->whereDate('tanggal', '2026-12-10')
            ->first();
        $this->assertNotNull($rejectedRow);
        $this->assertSame('alfa', $rejectedRow->status_kehadiran);
    }

    public function test_optional_clock_in_with_approved_presentasi_humas_excuses_lateness(): void
    {
        IzinJamKerja::create([
            'pegawai_id' => $this->humasPegawai->id,
            'master_jenis_izin_id' => $this->jenisPresentasiHumas->id,
            'tanggal' => '2026-12-11',
            'jam_mulai' => '09:00:00',
            'jam_selesai' => '13:00:00',
            'alasan' => 'Presentasi Humas pagi hari',
            'status' => 'disetujui',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-11 11:30:00'));

        $attendance = app(AttendanceService::class)->processClockIn($this->humasPegawai, [
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'accuracy' => 10,
            'face_score' => 0.94,
            'is_mock_location' => false,
        ]);

        $this->assertSame('hadir', $attendance->status);
        $this->assertSame(0, (int) $attendance->late_minutes);
    }
}
