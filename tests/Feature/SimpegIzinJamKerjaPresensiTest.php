<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Role;
use App\Models\ShiftScheduleDay;
use App\Models\ShiftTemplate;
use App\Models\Simpeg\GajiDetail;
use App\Models\Simpeg\GajiPegawai;
use App\Models\Simpeg\IzinJamKerja;
use App\Models\Simpeg\MasterJenisCuti;
use App\Models\Simpeg\MasterJenisIzinJamKerja;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PengajuanCuti;
use App\Models\Simpeg\PresensiPegawai;
use App\Models\Simpeg\PresensiPeriode;
use App\Models\Simpeg\UnitKerja;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AttendanceCutoffService;
use App\Services\AttendanceRecapService;
use App\Services\AttendanceService;
use App\Services\Simpeg\IzinJamKerjaService;
use App\Services\Simpeg\PayrollCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegIzinJamKerjaPresensiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Pegawai $pegawai;
    protected OfficeLocation $office;
    protected MasterJenisIzinJamKerja $jenisDatangTelat;
    protected MasterJenisIzinJamKerja $jenisPulangCepat;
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
            'username' => 'admin.simpeg.test',
            'email' => 'admin.simpeg.test@campus.ac.id',
        ]);
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $unitKerja = UnitKerja::create([
            'nama' => 'Fakultas Ilmu Komputer',
            'kode' => 'FIK',
            'tipe' => 'fakultas',
            'is_active' => true,
        ]);

        $this->office = OfficeLocation::create([
            'name' => 'Kampus Pusat',
            'address' => 'Jl. Pendidikan No. 1',
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $shift = ShiftTemplate::create([
            'name' => 'Shift Reguler Uji',
            'is_active' => true,
            'late_tolerance_minutes' => 15,
            'early_leave_tolerance_minutes' => 0,
            'max_early_clock_in_minutes' => 60,
            'max_late_clock_in_minutes' => 120,
            'max_early_clock_out_minutes' => 0,
            'max_late_clock_out_minutes' => 240,
            'applies_national_holidays' => true,
        ]);

        // Senin (1) s/d Jumat (5): 08:00 - 16:00
        foreach ([1, 2, 3, 4, 5] as $dow) {
            ShiftScheduleDay::create([
                'shift_template_id' => $shift->id,
                'day_of_week' => $dow,
                'start_time' => '08:00:00',
                'end_time' => '16:00:00',
                'is_day_off' => false,
            ]);
        }

        $userPegawai = User::factory()->create([
            'username' => 'pegawai.izin.test',
            'email' => 'pegawai.izin@campus.ac.id',
        ]);

        $this->pegawai = Pegawai::create([
            'user_id' => $userPegawai->id,
            'unit_kerja_id' => $unitKerja->id,
            'office_location_id' => $this->office->id,
            'shift_template_id' => $shift->id,
            'nip' => '199001012020011001',
            'nik' => '3372010101900001',
            'nama_lengkap' => 'Budi Santoso, S.Kom.',
            'tanggal_lahir' => '1990-01-01',
            'tempat_lahir' => 'Surakarta',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'tanggal_masuk' => '2020-01-01',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->jenisDatangTelat = MasterJenisIzinJamKerja::create([
            'kode' => 'IZN-DATANG-TELAT',
            'nama' => 'Izin Datang Terlambat',
            'tipe_potongan' => 'tidak_potong',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->jenisPulangCepat = MasterJenisIzinJamKerja::create([
            'kode' => 'IZN-PULANG-AWAL',
            'nama' => 'Izin Pulang Lebih Awal',
            'tipe_potongan' => 'tidak_potong',
            'urutan' => 2,
            'is_active' => true,
        ]);

        SystemSetting::set('min_work_duration_minutes', '15', 'presensi');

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

    public function test_clock_in_at_11am_with_approved_izin_datang_terlambat_is_green_hadir_and_not_diverted(): void
    {
        // Hari Senin 2026-12-07
        $izin = IzinJamKerja::create([
            'pegawai_id' => $this->pegawai->id,
            'master_jenis_izin_id' => $this->jenisDatangTelat->id,
            'tanggal' => '2026-12-07',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '11:30:00',
            'alasan' => 'Mengantar keluarga kontrol rumah sakit',
            'status' => 'menunggu',
        ]);

        // Disetujui sebelum pegawai datang jam 11:00
        app(IzinJamKerjaService::class)->approve(
            (string) $izin->id,
            ['status' => 'disetujui', 'catatan_approval' => 'Disetujui atasan'],
            $this->admin
        );

        // Pegawai clock-in jam 11:00 (melampaui cutoff normal max_late 120 mnt = 10:00)
        Carbon::setTestNow(Carbon::parse('2026-12-07 11:00:00'));

        $attendance = app(AttendanceService::class)->processClockIn($this->pegawai, [
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'accuracy' => 10,
            'face_score' => 0.92,
            'is_mock_location' => false,
        ]);

        // Harus tercatat sebagai clock-in hadir tepat waktu (bukan clock-out, bukan terlambat)
        $this->assertNotNull($attendance->clock_in);
        $this->assertNull($attendance->clock_out);
        $this->assertEquals('11:00:00', $attendance->jam_masuk);
        $this->assertEquals('hadir', $attendance->status);
        $this->assertEquals('hadir', $attendance->status_kehadiran);
        $this->assertEquals(0, (int) $attendance->late_minutes);
        $this->assertTrue((bool) $attendance->is_approved_by_admin);

        // Ikatkan ke bundle periode untuk menguji endpoint matriks bundle
        $attendance->update(['presensi_periode_id' => $this->periode->id]);

        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$this->periode->id}?bundle=1&view=matrix");

        $matrixRes->assertStatus(200)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-07.in_status', 'on_time')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-07.in_excused_by_izin', true)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-07.in_minutes_late', 0)
            ->assertJsonPath('data.matrix.0.summary.total_terlambat', 0);
    }

    public function test_clock_out_early_with_approved_izin_pulang_cepat_is_allowed_and_green(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:05:00'));

        $attendance = app(AttendanceService::class)->processClockIn($this->pegawai, [
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'accuracy' => 10,
            'face_score' => 0.91,
            'is_mock_location' => false,
        ]);

        $izinPulang = IzinJamKerja::create([
            'pegawai_id' => $this->pegawai->id,
            'master_jenis_izin_id' => $this->jenisPulangCepat->id,
            'tanggal' => '2026-12-08',
            'jam_mulai' => '14:00:00',
            'jam_selesai' => '16:00:00',
            'alasan' => 'Keperluan mendesak keluarga',
            'status' => 'menunggu',
        ]);

        app(IzinJamKerjaService::class)->approve(
            (string) $izinPulang->id,
            ['status' => 'disetujui'],
            $this->admin
        );

        // Clock-out jam 14:30 (sebelum jam pulang normal 16:00)
        Carbon::setTestNow(Carbon::parse('2026-12-08 14:30:00'));

        $clockOut = app(AttendanceService::class)->processClockOut($this->pegawai, [
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'accuracy' => 10,
            'face_score' => 0.90,
            'is_mock_location' => false,
        ]);

        $this->assertEquals('14:30:00', $clockOut->jam_keluar);
        $this->assertEquals(0, (int) $clockOut->early_leave_minutes);

        $clockOut->update(['presensi_periode_id' => $this->periode->id]);

        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$this->periode->id}?bundle=1&view=matrix");

        $matrixRes->assertStatus(200)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.in_status', 'on_time')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.out_status', 'on_time')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.out_excused_by_izin', true)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-08.out_minutes_early', 0)
            ->assertJsonPath('data.matrix.0.summary.total_pulang_cepat', 0);
    }

    public function test_post_clock_in_approval_zeros_late_minutes_updates_matrix_recap_and_payroll(): void
    {
        // Pegawai sudah terlanjur tercatat terlambat jam 10:45 sebelum izin di-approve
        $presensi = PresensiPegawai::create([
            'presensi_periode_id' => $this->periode->id,
            'pegawai_id' => $this->pegawai->id,
            'tanggal' => '2026-12-09',
            'jam_masuk' => '10:45:00',
            'jam_keluar' => '16:10:00',
            'status_kehadiran' => 'terlambat',
            'status' => 'terlambat',
            'late_minutes' => 165,
            'catatan' => 'Terlambat 165 menit',
        ]);

        // Set clock_in pada model Attendance agar AttendanceRecapService terbaca lengkap
        Attendance::where('id', $presensi->id)->update([
            'clock_in' => '2026-12-09 03:45:00',
            'clock_out' => '2026-12-09 09:10:00',
        ]);

        $izin = IzinJamKerja::create([
            'pegawai_id' => $this->pegawai->id,
            'master_jenis_izin_id' => $this->jenisDatangTelat->id,
            'tanggal' => '2026-12-09',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '11:00:00',
            'alasan' => 'Ban bocor dalam perjalanan',
            'status' => 'menunggu',
        ]);

        app(IzinJamKerjaService::class)->approve(
            (string) $izin->id,
            ['status' => 'disetujui'],
            $this->admin
        );

        $presensi->refresh();
        $this->assertEquals('approved', $presensi->status);
        $this->assertEquals('hadir', $presensi->status_kehadiran);
        $this->assertEquals(0, (int) $presensi->late_minutes);

        // Matrix bundle -> hijau on_time
        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$this->periode->id}?bundle=1&view=matrix");

        $matrixRes->assertStatus(200)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-09.in_status', 'on_time')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-09.in_excused_by_izin', true)
            ->assertJsonPath('data.matrix.0.summary.total_terlambat', 0);

        // Rekap bulanan -> hadir (bukan terlambat)
        $recap = app(AttendanceRecapService::class)->generateRecap(
            $this->pegawai,
            Carbon::parse('2026-12-09'),
            Carbon::parse('2026-12-09')
        );
        $this->assertEquals('hadir', $recap['rows'][0]['status_badge']);
        $this->assertEquals(0, $recap['summary']['total_terlambat']);
        $this->assertEquals(1, $recap['summary']['total_hadir']);

        // Payroll -> tidak ada potongan keterlambatan dan tetap dihitung hadir valid
        $this->seed(\Database\Seeders\Simpeg\SimpegPayrollFlexibleSeeder::class);
        app(PayrollCalculationService::class)->calculatePayroll('2026-12', $this->pegawai->id);
        $gaji = GajiPegawai::where('pegawai_id', $this->pegawai->id)
            ->where('periode_bulan_tahun', '2026-12')
            ->first();
        $this->assertNotNull($gaji);
        $this->assertEquals(1, (int) $gaji->jumlah_hari_hadir_tepat_waktu);
        $potonganTerlambat = GajiDetail::where('gaji_pegawai_id', $gaji->id)
            ->where('nominal', '>', 0)
            ->where(function ($q) {
                $q->where('kode_komponen', 'POT_KETERLAMBATAN')
                  ->orWhere('nama_komponen', 'like', '%Terlambat%')
                  ->orWhere('nama_komponen', 'like', '%Keterlambatan%');
            })
            ->sum('nominal');
        $this->assertEquals(0.0, (float) $potonganTerlambat);
    }

    public function test_late_clock_in_without_approved_izin_remains_terlambat_and_red_in_matrix(): void
    {
        // Pegawai tanpa izin datang pukul 09:00 tetap dihitung terlambat
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

        $attendance = app(AttendanceService::class)->processClockIn($this->pegawai, [
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'accuracy' => 10,
            'face_score' => 0.92,
            'is_mock_location' => false,
        ]);

        $this->assertEquals('terlambat', $attendance->status);
        $this->assertEquals(60, (int) $attendance->late_minutes);

        $attendance->update(['presensi_periode_id' => $this->periode->id]);

        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$this->periode->id}?bundle=1&view=matrix");

        $matrixRes->assertStatus(200)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-10.in_status', 'late')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-10.in_excused_by_izin', false)
            ->assertJsonPath('data.matrix.0.summary.total_terlambat', 1);
    }

    public function test_approved_izin_tidak_masuk_turns_matrix_yellow_and_overrides_prior_alfa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00'));

        $jenisAlasanPenting = MasterJenisCuti::create([
            'kode' => 'CUTI-ALASAN-PENTING',
            'nama' => 'Cuti Alasan Penting',
            'tipe_durasi' => 'fleksibel',
            'durasi_hari' => 1,
            'satuan' => 'hari',
            'lampiran_wajib' => false,
            'urutan' => 1,
            'is_active' => true,
        ]);

        // Hari 2026-12-11 (Jumat) sudah sempat ditandai alfa oleh cutoff harian sebelum izin disetujui
        PresensiPegawai::create([
            'presensi_periode_id' => $this->periode->id,
            'pegawai_id' => $this->pegawai->id,
            'tanggal' => '2026-12-11',
            'status_kehadiran' => 'alfa',
            'status' => 'alfa',
            'source' => 'system_cutoff',
        ]);

        // Pegawai mengajukan izin tidak masuk 2026-12-11 s/d 2026-12-14 (Jumat s/d Senin, Minggu 13 Des libur)
        $cuti = PengajuanCuti::create([
            'pegawai_id' => $this->pegawai->id,
            'master_jenis_cuti_id' => $jenisAlasanPenting->id,
            'jenis_cuti' => 'alasan_penting',
            'tanggal_mulai' => '2026-12-11',
            'tanggal_selesai' => '2026-12-14',
            'jumlah_hari' => 4,
            'alasan' => 'Keperluan keluarga di luar kota',
            'status_approval' => 'pending',
        ]);

        $this->actingAs($this->admin, 'api')
            ->patchJson("/api/simpeg/cuti/{$cuti->id}/status", [
                'status_approval' => 'approved',
                'catatan_approval' => 'Disetujui pimpinan',
            ])
            ->assertOk()
            ->assertJsonPath('data.status_approval', 'approved');

        // 2026-12-11 berubah dari alfa menjadi izin; 2026-12-14 terbuat sebagai izin; Minggu 2026-12-13 tidak dibuatkan izin
        $this->assertDatabaseHas('simpeg_presensi_pegawai', [
            'pegawai_id' => $this->pegawai->id,
            'tanggal' => '2026-12-11',
            'status_kehadiran' => 'izin',
            'source' => 'cuti_system',
        ]);
        $this->assertDatabaseHas('simpeg_presensi_pegawai', [
            'pegawai_id' => $this->pegawai->id,
            'tanggal' => '2026-12-14',
            'status_kehadiran' => 'izin',
            'source' => 'cuti_system',
        ]);

        // Data cuti disetujui historis tanpa row presensi juga harus terbaca kuning & dicegah dari cutoff alfa
        $jenisSakit = MasterJenisCuti::create([
            'kode' => 'IZIN_SAKIT',
            'nama' => 'Izin Sakit',
            'tipe_durasi' => 'fleksibel',
            'durasi_hari' => 1,
            'satuan' => 'hari',
            'lampiran_wajib' => false,
            'urutan' => 2,
            'is_active' => true,
        ]);

        PengajuanCuti::create([
            'pegawai_id' => $this->pegawai->id,
            'master_jenis_cuti_id' => $jenisSakit->id,
            'jenis_cuti' => 'sakit',
            'tanggal_mulai' => '2026-12-15',
            'tanggal_selesai' => '2026-12-15',
            'jumlah_hari' => 1,
            'alasan' => 'Demam tinggi',
            'status_approval' => 'approved',
            'approved_by' => $this->admin->id,
        ]);

        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$this->periode->id}?bundle=1&view=matrix");

        $matrixRes->assertStatus(200)
            ->assertJsonPath('data.matrix.0.matrix.2026-12-11.in_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-11.out_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-11.status_kehadiran', 'izin')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-14.in_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-14.out_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-15.in_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-15.out_status', 'permission')
            ->assertJsonPath('data.matrix.0.matrix.2026-12-15.status_kehadiran', 'sakit');

        // Cutoff harian pada 2026-12-15 tidak boleh menandai alfa karena cuti sakit sudah disetujui
        app(AttendanceCutoffService::class)->runDailyCutoff('2026-12-15');
        $this->assertDatabaseHas('simpeg_presensi_pegawai', [
            'pegawai_id' => $this->pegawai->id,
            'tanggal' => '2026-12-15',
            'status_kehadiran' => 'sakit',
            'source' => 'cuti_system',
        ]);
    }

    public function test_clock_out_tanpa_clock_in_menghasilkan_status_tidak_absen_masuk(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 16:05:00'));

        try {
            $attendance = app(AttendanceService::class)->processClockOut($this->pegawai, [
                'latitude' => -7.550000,
                'longitude' => 110.820000,
                'accuracy' => 10,
                'face_score' => 0.95,
                'source' => 'mobile_gps',
            ]);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertNull($attendance->clock_in);
        $this->assertNotNull($attendance->clock_out);
        $this->assertSame('tidak_absen_masuk', $attendance->status);
        $this->assertSame('tidak_absen_masuk', $attendance->status_kehadiran);

        $filteredMissing = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?status=tidak_absen_masuk&start_date=2026-12-14&end_date=2026-12-14');
        $filteredMissing->assertStatus(200);
        $this->assertCount(1, $filteredMissing->json('data'));
        $this->assertSame('tidak_absen_masuk', $filteredMissing->json('data.0.status_kehadiran'));

        $filteredHadir = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?status=hadir&start_date=2026-12-14&end_date=2026-12-14');
        $filteredHadir->assertStatus(200);
        $this->assertCount(0, $filteredHadir->json('data'));

        $recapRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/recap?start_date=2026-12-14&end_date=2026-12-14&pegawai_id={$this->pegawai->id}");
        $recapRes->assertStatus(200);
        $this->assertSame('tidak_absen_masuk', $recapRes->json('data.rows.0.status_badge'));
        $this->assertSame('tidak_absen_masuk', $recapRes->json('data.rows.0.status_kehadiran'));
    }
}
