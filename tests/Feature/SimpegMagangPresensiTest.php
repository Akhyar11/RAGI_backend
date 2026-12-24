<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ShiftScheduleDay;
use App\Models\ShiftTemplate;
use App\Models\Simpeg\GajiPegawai;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PresensiPeriode;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AttendanceCutoffService;
use App\Services\IAM\UserService;
use App\Services\Simpeg\PayrollCalculationService;
use App\Services\Simpeg\PresensiBundleService;
use App\Services\Simpeg\SuratPeringatanService;
use Carbon\Carbon;
use Database\Seeders\Simpeg\SimpegPayrollFlexibleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SimpegMagangPresensiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Role $magangRole;
    protected Role $mahasiswaRole;
    protected OfficeLocation $office;
    protected ShiftTemplate $shift;
    protected Pegawai $pegawaiTetap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        SystemSetting::set('face_score_threshold', '0.60');
        SystemSetting::set('gps_accuracy_threshold_meters', '100');

        $adminRole = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Administrator', 'is_active' => true]);
        $perms = [
            'simpeg.dashboard.read' => 'read',
            'simpeg.pegawai.read' => 'read',
            'simpeg.presensi.read' => 'read',
            'simpeg.presensi.create' => 'create',
            'simpeg.presensi.manage' => 'update',
            'simpeg.payroll.manage' => 'update',
        ];
        foreach ($perms as $slug => $action) {
            $p = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => 'simpeg', 'action' => $action]
            );
            $adminRole->permissions()->syncWithoutDetaching([$p->id]);
        }

        $this->magangRole = Role::firstOrCreate(
            ['slug' => 'magang'],
            ['name' => 'Magang', 'is_active' => true]
        );
        $magangPerms = Permission::whereIn('slug', ['simpeg.dashboard.read', 'simpeg.presensi.read', 'simpeg.presensi.create'])->get();
        $this->magangRole->permissions()->sync($magangPerms->pluck('id'));

        $this->mahasiswaRole = Role::firstOrCreate(
            ['slug' => 'mahasiswa'],
            ['name' => 'Mahasiswa', 'is_active' => true]
        );

        $this->admin = User::factory()->create([
            'username' => 'admin.magang.test',
            'email' => 'admin.magang@campus.ac.id',
        ]);
        $this->admin->roles()->sync([$adminRole->id]);

        $this->office = OfficeLocation::create([
            'name' => 'Kampus Utama',
            'latitude' => -7.5675000,
            'longitude' => 110.8036000,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $this->shift = ShiftTemplate::create([
            'name' => 'Shift Reguler Test',
            'is_active' => true,
            'late_tolerance_minutes' => 15,
            'early_leave_tolerance_minutes' => 15,
            'max_early_clock_in_minutes' => 60,
            'max_late_clock_in_minutes' => 240,
            'max_late_clock_out_minutes' => 240,
            'applies_national_holidays' => true,
        ]);
        foreach ([1, 2, 3, 4, 5, 6] as $dow) {
            ShiftScheduleDay::create([
                'shift_template_id' => $this->shift->id,
                'day_of_week' => $dow,
                'start_time' => '08:00:00',
                'end_time' => '16:00:00',
                'is_day_off' => false,
            ]);
        }

        $this->pegawaiTetap = Pegawai::create([
            'nip' => '198801012015011001',
            'nama_lengkap' => 'Pegawai Tetap Uji',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'is_active' => true,
            'office_location_id' => $this->office->id,
            'shift_template_id' => $this->shift->id,
        ]);
    }

    public function test_assigning_and_revoking_magang_role_syncs_pegawai_safely(): void
    {
        $userService = app(UserService::class);

        $mhsUser = User::factory()->create([
            'username' => '24010011',
            'name' => 'Rizky Mahasiswa Magang',
            'email' => 'rizky.mhs@campus.ac.id',
        ]);

        $userService->update($mhsUser, [
            'roles' => [$this->mahasiswaRole->id, $this->magangRole->id],
        ]);

        $pegawaiMagang = Pegawai::where('user_id', $mhsUser->id)->first();
        $this->assertNotNull($pegawaiMagang);
        $this->assertEquals('magang', $pegawaiMagang->status_kepegawaian);
        $this->assertEquals('24010011', $pegawaiMagang->nip);
        $this->assertFalse((bool) $pegawaiMagang->terdampak_absensi);
        $this->assertTrue((bool) $pegawaiMagang->is_active);
        $this->assertTrue($pegawaiMagang->isMagang());

        // Cabut role magang -> nonaktif tetapi tetap berstatus kepegawaian 'magang' agar riwayat tidak bocor ke bundle
        $userService->update($mhsUser, [
            'roles' => [$this->mahasiswaRole->id],
        ]);

        $pegawaiMagang->refresh();
        $this->assertFalse((bool) $pegawaiMagang->is_active);
        $this->assertEquals('non_aktif', $pegawaiMagang->status);
        $this->assertEquals('magang', $pegawaiMagang->status_kepegawaian);
    }

    public function test_magang_can_clock_in_out_and_appears_in_realtime_log_but_excluded_from_bundle_payroll_cutoff_and_sp(): void
    {
        Storage::fake('public');

        $mhsUser = User::factory()->create([
            'username' => '24010099',
            'name' => 'Siti Peserta Magang',
            'email' => 'siti.magang@campus.ac.id',
        ]);
        app(UserService::class)->update($mhsUser, [
            'roles' => [$this->mahasiswaRole->id, $this->magangRole->id],
        ]);

        $pegawaiMagang = Pegawai::where('user_id', $mhsUser->id)->firstOrFail();
        $embedding = array_fill(0, 128, 0.08);
        $pegawaiMagang->update([
            'office_location_id' => $this->office->id,
            'shift_template_id' => $this->shift->id,
            'face_embedding' => json_encode($embedding),
        ]);

        // 1. Mobile & Web attendance/today berjalan normal untuk peserta magang
        Carbon::setTestNow(Carbon::parse('2026-10-08 08:05:00', 'Asia/Jakarta'));
        $this->actingAs($mhsUser, 'api')
            ->getJson('/api/v1/attendance/today')
            ->assertStatus(200)
            ->assertJsonPath('data.can_clock_in', true);

        $this->actingAs($mhsUser, 'api')
            ->getJson('/api/simpeg/presensi/today')
            ->assertStatus(200)
            ->assertJsonPath('data.can_clock_in', true);

        // 2. Clock-in & Clock-out magang lewat API Mobile berhasil
        $fakePhoto = 'data:image/png;base64,' . base64_encode(
            hex2bin('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082')
        );
        $this->actingAs($mhsUser, 'api')
            ->postJson('/api/v1/attendance/clock-in', [
                'latitude' => -7.5675000,
                'longitude' => 110.8036000,
                'accuracy' => 10,
                'face_score' => 0.90,
                'foto_presensi' => $fakePhoto,
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        Carbon::setTestNow(Carbon::parse('2026-10-08 16:05:00', 'Asia/Jakarta'));
        $this->actingAs($mhsUser, 'api')
            ->postJson('/api/v1/attendance/clock-out', [
                'latitude' => -7.5675000,
                'longitude' => 110.8036000,
                'accuracy' => 10,
                'face_score' => 0.90,
                'foto_presensi' => $fakePhoto,
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $magangLog = Attendance::where('pegawai_id', $pegawaiMagang->id)->whereDate('tanggal', '2026-10-08')->first();
        $this->assertNotNull($magangLog);

        // Log pegawai tetap pada hari yang sama
        Attendance::create([
            'pegawai_id' => $this->pegawaiTetap->id,
            'tanggal' => '2026-10-08',
            'clock_in' => Carbon::parse('2026-10-08 08:00:00', 'Asia/Jakarta'),
            'clock_out' => Carbon::parse('2026-10-08 16:05:00', 'Asia/Jakarta'),
            'status' => 'hadir',
            'source' => 'mobile_gps',
        ]);

        // Paksa tertaut ke periode sementara untuk menguji pelepasan otomatis saat sync bundle
        app(PresensiBundleService::class)->autoSyncBundlesFromRealtime($this->admin->id);
        $bundle = PresensiPeriode::where('bulan_tahun', '2026-10')->firstOrFail();
        $magangLog->update(['presensi_periode_id' => $bundle->id]);

        app(PresensiBundleService::class)->autoSyncBundlesFromRealtime($this->admin->id);
        $bundle->refresh();
        $magangLog->refresh();

        // 3a. Log magang tetap dilepaskan dari bundle dan tidak dihitung total_record
        $this->assertNull($magangLog->presensi_periode_id);
        $this->assertEquals(1, (int) $bundle->total_record);

        // 3b. Log Realtime menampilkan BOTH pegawai tetap + magang, dan mendukung filter status_kepegawaian
        $realtimeAll = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?tanggal=2026-10-08');
        $realtimeAll->assertStatus(200);
        $allPegawaiIds = collect($realtimeAll->json('data'))->pluck('pegawai_id')->all();
        $this->assertContains($this->pegawaiTetap->id, $allPegawaiIds);
        $this->assertContains($pegawaiMagang->id, $allPegawaiIds);

        $realtimeMagang = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?tanggal=2026-10-08&status_kepegawaian=magang');
        $realtimeMagang->assertStatus(200);
        $this->assertEquals([$pegawaiMagang->id], collect($realtimeMagang->json('data'))->pluck('pegawai_id')->all());

        // Peserta magang hanya melihat log sendiri & ditolak di mode bundle
        $mhsRealtime = $this->actingAs($mhsUser, 'api')->getJson('/api/simpeg/presensi');
        $mhsRealtime->assertStatus(200);
        $this->assertEquals([$pegawaiMagang->id], collect($mhsRealtime->json('data'))->pluck('pegawai_id')->unique()->values()->all());
        $this->actingAs($mhsUser, 'api')->getJson('/api/simpeg/presensi?type=bundle')->assertStatus(403);

        // 3c. Matriks bundle tidak menampilkan peserta magang dan koreksi bundle ditolak
        $matrixRes = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$bundle->id}?bundle=1&view=matrix");
        $matrixRes->assertStatus(200)
            ->assertJsonPath('data.periode.total_pegawai', 1);
        $matrixIds = collect($matrixRes->json('data.matrix'))->pluck('pegawai_id')->all();
        $this->assertContains($this->pegawaiTetap->id, $matrixIds);
        $this->assertNotContains($pegawaiMagang->id, $matrixIds);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/presensi/koreksi', [
                'presensi_periode_id' => $bundle->id,
                'pegawai_id' => $pegawaiMagang->id,
                'tanggal' => '2026-10-08',
                'status_kehadiran' => 'hadir',
                'alasan_koreksi' => 'Coba koreksi magang ke bundle',
            ])
            ->assertStatus(422);

        // 4. Cut-off harian tidak menandai peserta magang sebagai Alfa
        app(AttendanceCutoffService::class)->runDailyCutoff('2026-10-09');
        $this->assertFalse(
            Attendance::where('pegawai_id', $pegawaiMagang->id)->whereDate('tanggal', '2026-10-09')->exists()
        );
        $this->assertTrue(
            Attendance::where('pegawai_id', $this->pegawaiTetap->id)
                ->whereDate('tanggal', '2026-10-09')
                ->where('status_kehadiran', 'alfa')
                ->exists()
        );

        // 5. Payroll bundle & PayrollCalculationService tidak membuatkan slip gaji untuk peserta magang
        Artisan::call('db:seed', ['--class' => SimpegPayrollFlexibleSeeder::class]);
        $this->actingAs($this->admin, 'api')
            ->postJson("/api/simpeg/presensi/{$bundle->id}/payroll")
            ->assertStatus(200);

        $this->assertDatabaseHas('simpeg_gaji_pegawai', [
            'pegawai_id' => $this->pegawaiTetap->id,
            'periode_bulan_tahun' => '2026-10',
        ]);
        $this->assertDatabaseMissing('simpeg_gaji_pegawai', [
            'pegawai_id' => $pegawaiMagang->id,
            'periode_bulan_tahun' => '2026-10',
        ]);

        GajiPegawai::where('pegawai_id', $pegawaiMagang->id)->delete();
        app(PayrollCalculationService::class)->calculatePayroll('2026-10');
        $this->assertDatabaseMissing('simpeg_gaji_pegawai', [
            'pegawai_id' => $pegawaiMagang->id,
            'periode_bulan_tahun' => '2026-10',
        ]);

        // 6. Monitoring SP tahunan tidak mencantumkan peserta magang
        $spMonitoring = app(SuratPeringatanService::class)->getAnnualMonitoring(2026);
        $spIds = collect($spMonitoring['data'] ?? [])->pluck('pegawai_id')->all();
        $this->assertContains($this->pegawaiTetap->id, $spIds);
        $this->assertNotContains($pegawaiMagang->id, $spIds);

        // 7. Data Pegawai tetap menampilkan peserta magang, sedangkan Dashboard stats memisahkannya
        $pegListRes = $this->actingAs($this->admin, 'api')->getJson('/api/simpeg/pegawai?status_kepegawaian=magang');
        $pegListRes->assertStatus(200);
        $this->assertEquals([$pegawaiMagang->id], collect($pegListRes->json('data.data'))->pluck('id')->all());

        $dashStats = $this->actingAs($this->admin, 'api')->getJson('/api/simpeg/dashboard-stats');
        $dashStats->assertStatus(200)
            ->assertJsonPath('data.total_pegawai', 1)
            ->assertJsonPath('data.total_magang', 1);

        // 8. Jalur Web (/api/simpeg/presensi/clock-in & clock-out) juga berjalan normal untuk peserta magang
        Carbon::setTestNow(Carbon::parse('2026-10-10 08:02:00', 'Asia/Jakarta'));
        $this->actingAs($mhsUser, 'api')
            ->postJson('/api/simpeg/presensi/clock-in', [
                'latitude' => -7.5675000,
                'longitude' => 110.8036000,
                'accuracy' => 10,
                'face_score' => 0.90,
                'foto_presensi' => $fakePhoto,
            ])
            ->assertStatus(200);

        Carbon::setTestNow(Carbon::parse('2026-10-10 16:02:00', 'Asia/Jakarta'));
        $this->actingAs($mhsUser, 'api')
            ->postJson('/api/simpeg/presensi/clock-out', [
                'latitude' => -7.5675000,
                'longitude' => 110.8036000,
                'accuracy' => 10,
                'face_score' => 0.90,
                'foto_presensi' => $fakePhoto,
            ])
            ->assertStatus(200);

        $this->assertTrue(
            Attendance::where('pegawai_id', $pegawaiMagang->id)
                ->whereDate('tanggal', '2026-10-10')
                ->whereNull('presensi_periode_id')
                ->exists()
        );

        Carbon::setTestNow();
    }
}
