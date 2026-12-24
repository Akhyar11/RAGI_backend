<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ShiftScheduleDay;
use App\Models\ShiftTemplate;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PresensiPegawai;
use App\Models\Simpeg\PresensiPeriode;
use App\Models\User;
use App\Services\AttendanceCutoffService;
use App\Services\AttendanceService;
use App\Services\FingerprintSyncService;
use App\Services\Simpeg\PresensiBundleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegPresensiAutoBundleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Pegawai $pegawai1;
    protected Pegawai $pegawai2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->admin = User::factory()->create([
            'id' => 1,
            'username' => 'superadmin',
            'email' => 'admin@campus.ac.id',
        ]);

        $adminRole = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Administrator']);
        $this->admin->roles()->sync([$adminRole->id]);

        $this->pegawai1 = Pegawai::create([
            'nip' => '198801012015011001',
            'nama_lengkap' => 'Budi Santoso',
            'jenis_pegawai' => 'tendik',
            'status' => 'aktif',
        ]);

        $this->pegawai2 = Pegawai::create([
            'nip' => '199002022018022002',
            'nama_lengkap' => 'Dewi Lestari',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);
    }

    public function test_period_calculation_adheres_to_campus_26_to_25_cycle()
    {
        $service = app(PresensiBundleService::class);

        // 1. Tanggal 26 Januari 2026 -> Periode Februari 2026 (26 Jan - 25 Feb)
        $p1 = $service->getPeriodForDate('2026-01-26');
        $this->assertEquals('2026-01-26', $p1['tanggal_awal']);
        $this->assertEquals('2026-02-25', $p1['tanggal_akhir']);
        $this->assertEquals('2026-02', $p1['bulan_tahun']);
        $this->assertEquals('Presensi Februari 2026', $p1['nama_periode']);

        // 2. Tanggal 15 Februari 2026 -> Periode Februari 2026 (26 Jan - 25 Feb)
        $p2 = $service->getPeriodForDate('2026-02-15');
        $this->assertEquals('2026-01-26', $p2['tanggal_awal']);
        $this->assertEquals('2026-02-25', $p2['tanggal_akhir']);
        $this->assertEquals('2026-02', $p2['bulan_tahun']);

        // 3. Tanggal 25 Februari 2026 -> Periode Februari 2026 (26 Jan - 25 Feb)
        $p3 = $service->getPeriodForDate('2026-02-25');
        $this->assertEquals('2026-01-26', $p3['tanggal_awal']);
        $this->assertEquals('2026-02-25', $p3['tanggal_akhir']);
        $this->assertEquals('2026-02', $p3['bulan_tahun']);

        // 4. Tanggal 26 Februari 2026 -> Periode Maret 2026 (26 Feb - 25 Mar)
        $p4 = $service->getPeriodForDate('2026-02-26');
        $this->assertEquals('2026-02-26', $p4['tanggal_awal']);
        $this->assertEquals('2026-03-25', $p4['tanggal_akhir']);
        $this->assertEquals('2026-03', $p4['bulan_tahun']);
        $this->assertEquals('Presensi Maret 2026', $p4['nama_periode']);

        // 5. Pergantian Tahun: Tanggal 26 Desember 2025 -> Periode Januari 2026 (26 Des 2025 - 25 Jan 2026)
        $p5 = $service->getPeriodForDate('2025-12-26');
        $this->assertEquals('2025-12-26', $p5['tanggal_awal']);
        $this->assertEquals('2026-01-25', $p5['tanggal_akhir']);
        $this->assertEquals('2026-01', $p5['bulan_tahun']);
        $this->assertEquals('Presensi Januari 2026', $p5['nama_periode']);
    }

    public function test_realtime_logs_are_automatically_grouped_into_corresponding_bundles()
    {
        // Log untuk Siklus Februari 2026 (26 Jan - 25 Feb)
        $log1 = PresensiPegawai::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-01-27',
            'jam_masuk' => '08:00:00',
            'status_kehadiran' => 'hadir',
        ]);
        $log2 = PresensiPegawai::create([
            'pegawai_id' => $this->pegawai2->id,
            'tanggal' => '2026-02-10',
            'jam_masuk' => '08:05:00',
            'status_kehadiran' => 'hadir',
        ]);

        // Log untuk Siklus Maret 2026 (26 Feb - 25 Mar)
        $log3 = PresensiPegawai::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-02-28',
            'jam_masuk' => '07:55:00',
            'status_kehadiran' => 'hadir',
        ]);

        $service = app(PresensiBundleService::class);
        $result = $service->autoSyncBundlesFromRealtime();

        $this->assertGreaterThanOrEqual(2, $result['total_bundles']);

        // Cek Bundle Februari 2026
        $bundleFeb = PresensiPeriode::where('bulan_tahun', '2026-02')->first();
        $this->assertNotNull($bundleFeb);
        $this->assertEquals('2026-01-26', Carbon::parse($bundleFeb->tanggal_awal)->toDateString());
        $this->assertEquals('2026-02-25', Carbon::parse($bundleFeb->tanggal_akhir)->toDateString());
        $this->assertEquals(2, $bundleFeb->total_record);

        // Verifikasi log1 dan log2 terhubung ke bundle Februari
        $this->assertEquals($bundleFeb->id, $log1->fresh()->presensi_periode_id);
        $this->assertEquals($bundleFeb->id, $log2->fresh()->presensi_periode_id);

        // Cek Bundle Maret 2026
        $bundleMar = PresensiPeriode::where('bulan_tahun', '2026-03')->first();
        $this->assertNotNull($bundleMar);
        $this->assertEquals('2026-02-26', Carbon::parse($bundleMar->tanggal_awal)->toDateString());
        $this->assertEquals('2026-03-25', Carbon::parse($bundleMar->tanggal_akhir)->toDateString());
        $this->assertEquals(1, $bundleMar->total_record);

        // Verifikasi log3 terhubung ke bundle Maret
        $this->assertEquals($bundleMar->id, $log3->fresh()->presensi_periode_id);
    }

    public function test_api_sync_bundle_and_index_bundle_endpoint()
    {
        // Buat log presensi
        PresensiPegawai::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-01-28',
            'jam_masuk' => '08:00:00',
            'status_kehadiran' => 'hadir',
        ]);

        // Test Endpoint POST /api/simpeg/presensi/bundle/sync
        $responseSync = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/presensi/bundle/sync');

        $responseSync->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        // Test Endpoint GET /api/simpeg/presensi?type=bundle
        $responseIndex = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?type=bundle');

        $responseIndex->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    '*' => [
                        'id',
                        'nama_periode',
                        'tanggal_awal',
                        'tanggal_akhir',
                        'bulan_tahun',
                        'total_record',
                        'total_pegawai',
                    ]
                ],
                'meta',
            ]);
    }

    public function test_bundle_sync_and_matrix_always_exclude_dosen_luar()
    {
        $dosenLuar = Pegawai::create([
            'nip' => '199505052024011099',
            'nama_lengkap' => 'Dr. Dosen Luar Biasa',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'dosen_luar',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        PresensiPegawai::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-01-28',
            'jam_masuk' => '08:00:00',
            'status_kehadiran' => 'hadir',
        ]);

        $legacyDosenLuarLog = PresensiPegawai::create([
            'pegawai_id' => $dosenLuar->id,
            'tanggal' => '2026-01-28',
            'jam_masuk' => '08:10:00',
            'status_kehadiran' => 'hadir',
        ]);

        app(PresensiBundleService::class)->autoSyncBundlesFromRealtime();
        $bundle = PresensiPeriode::where('bulan_tahun', '2026-02')->firstOrFail();

        // Log dosen_luar tidak ditautkan ke bundle dan tidak dihitung di total_record
        $this->assertNull($legacyDosenLuarLog->fresh()->presensi_periode_id);
        $this->assertEquals(1, $bundle->total_record);

        // Tampilan matriks normal maupun cetak tidak menyertakan pegawai berstatus dosen_luar
        $resNormal = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$bundle->id}?bundle=1&view=matrix");
        $resNormal->assertStatus(200);
        $normalIds = collect($resNormal->json('data.matrix'))->pluck('pegawai_id')->all();
        $this->assertContains($this->pegawai1->id, $normalIds);
        $this->assertNotContains($dosenLuar->id, $normalIds);

        $resCetak = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$bundle->id}?bundle=1&view=matrix&exclude_dosen_luar=1");
        $resCetak->assertStatus(200);
        $cetakIds = collect($resCetak->json('data.matrix'))->pluck('pegawai_id')->all();
        $this->assertContains($this->pegawai1->id, $cetakIds);
        $this->assertNotContains($dosenLuar->id, $cetakIds);
    }

    public function test_dosen_luar_cannot_record_attendance_via_any_entry_point()
    {
        $shift = ShiftTemplate::create([
            'name' => 'Reguler',
            'is_active' => true,
        ]);
        ShiftScheduleDay::create([
            'shift_template_id' => $shift->id,
            'day_of_week' => Carbon::parse('2026-10-12')->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_day_off' => false,
        ]);

        $dosenLuarUser = User::factory()->create([
            'username' => 'dosen.luar.test',
            'email' => 'dosen.luar@campus.ac.id',
        ]);
        $dosenRole = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen Pengajar']);
        $permCreate = Permission::firstOrCreate(
            ['slug' => 'simpeg.presensi.create'],
            ['name' => 'Tambah Presensi', 'module' => 'simpeg', 'action' => 'create']
        );
        $dosenRole->permissions()->syncWithoutDetaching([$permCreate->id]);
        $dosenLuarUser->roles()->sync([$dosenRole->id]);

        $dosenLuar = Pegawai::create([
            'user_id' => $dosenLuarUser->id,
            'nip' => '199505052024011088',
            'nama_lengkap' => 'Dr. Dosen Luar Absen',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'dosen_luar',
            'shift_template_id' => $shift->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        // 1. Mobile / Web Clock-in & Clock-out ditolak
        $clockInRes = $this->actingAs($dosenLuarUser, 'api')
            ->postJson('/api/v1/attendance/clock-in', [
                'latitude' => -7.5,
                'longitude' => 110.8,
                'accuracy' => 10,
            ]);
        $clockInRes->assertStatus(422);

        $clockOutRes = $this->actingAs($dosenLuarUser, 'api')
            ->postJson('/api/v1/attendance/clock-out', [
                'latitude' => -7.5,
                'longitude' => 110.8,
                'accuracy' => 10,
            ]);
        $clockOutRes->assertStatus(422);

        // 2. Manual store oleh admin ditolak
        $manualRes = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/presensi', [
                'pegawai_id' => $dosenLuar->id,
                'tanggal' => '2026-10-12',
                'jam_masuk' => '08:00:00',
                'status_kehadiran' => 'hadir',
            ]);
        $manualRes->assertStatus(422);

        // 3. Sinkronisasi fingerprint melewatkan dosen_luar
        $fpResult = app(FingerprintSyncService::class)->syncPunchLogs([
            'device_code' => 'FP-01',
            'logs' => [
                ['pin' => $dosenLuar->nip, 'timestamp' => '2026-10-12 08:00:00', 'in_out_mode' => 0],
            ],
        ]);
        $this->assertEquals(0, $fpResult['synced_count']);
        $this->assertEquals(1, $fpResult['skipped_count']);

        // 4. Cut-off harian tidak menandai dosen_luar sebagai alfa
        app(AttendanceCutoffService::class)->runDailyCutoff('2026-10-12');

        $this->assertDatabaseMissing('simpeg_presensi_pegawai', [
            'pegawai_id' => $dosenLuar->id,
        ]);
    }

    public function test_presensi_menu_hidden_only_for_dosen_luar()
    {
        $permRead = Permission::firstOrCreate(
            ['slug' => 'simpeg.presensi.read'],
            ['name' => 'Lihat Presensi', 'module' => 'simpeg', 'action' => 'read']
        );
        $permCuti = Permission::firstOrCreate(
            ['slug' => 'simpeg.cuti.read'],
            ['name' => 'Lihat Cuti', 'module' => 'simpeg', 'action' => 'read']
        );

        $dosenRole = Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen Pengajar']);
        $dosenRole->permissions()->syncWithoutDetaching([$permRead->id, $permCuti->id]);

        $groupMenu = Menu::create([
            'name' => 'LAYANAN & KINERJA',
            'url' => '#layanan_simpeg',
            'module' => 'simpeg',
            'order_index' => 1,
            'is_active' => true,
        ]);
        $presensiMenu = Menu::create([
            'parent_id' => $groupMenu->id,
            'name' => 'Presensi Pegawai',
            'url' => '/simpeg/presensi',
            'module' => 'simpeg',
            'permission_id' => $permRead->id,
            'order_index' => 1,
            'is_active' => true,
        ]);
        $cutiMenu = Menu::create([
            'parent_id' => $groupMenu->id,
            'name' => 'Pengajuan Izin Kerja',
            'url' => '/simpeg/cuti',
            'module' => 'simpeg',
            'permission_id' => $permCuti->id,
            'order_index' => 2,
            'is_active' => true,
        ]);
        $dosenRole->menus()->syncWithoutDetaching([$groupMenu->id, $presensiMenu->id, $cutiMenu->id]);

        $dosenTetapUser = User::factory()->create(['username' => 'dosen.tetap', 'email' => 'tetap@campus.ac.id']);
        $dosenTetapUser->roles()->sync([$dosenRole->id]);
        Pegawai::create([
            'user_id' => $dosenTetapUser->id,
            'nip' => '198501012010011001',
            'nama_lengkap' => 'Dosen Tetap',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $dosenLuarUser = User::factory()->create(['username' => 'dosen.luar.menu', 'email' => 'luar.menu@campus.ac.id']);
        $dosenLuarUser->roles()->sync([$dosenRole->id]);
        Pegawai::create([
            'user_id' => $dosenLuarUser->id,
            'nip' => '199505052024011077',
            'nama_lengkap' => 'Dosen Luar Menu',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'dosen_luar',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        // Dosen Tetap masih melihat menu Presensi Pegawai
        $resTetap = $this->actingAs($dosenTetapUser, 'api')
            ->getJson('/api/menus/my-menus?module=simpeg');
        $resTetap->assertStatus(200);
        $tetapChildUrls = collect($resTetap->json('data'))
            ->flatMap(fn ($m) => collect($m['children'] ?? [])->pluck('url'))
            ->all();
        $this->assertContains('/simpeg/presensi', $tetapChildUrls);
        $this->assertContains('/simpeg/cuti', $tetapChildUrls);

        // Dosen Luar tidak melihat menu Presensi Pegawai, namun menu SIMPEG lain tetap tampil
        $resLuar = $this->actingAs($dosenLuarUser, 'api')
            ->getJson('/api/menus/my-menus?module=simpeg');
        $resLuar->assertStatus(200);
        $luarChildUrls = collect($resLuar->json('data'))
            ->flatMap(fn ($m) => collect($m['children'] ?? [])->pluck('url'))
            ->all();
        $this->assertNotContains('/simpeg/presensi', $luarChildUrls);
        $this->assertContains('/simpeg/cuti', $luarChildUrls);

        // Akses endpoint presensi pegawai langsung juga ditolak untuk Dosen Luar
        $this->actingAs($dosenLuarUser, 'api')
            ->getJson('/api/simpeg/presensi')
            ->assertStatus(403);
    }

    public function test_matrix_bundle_respects_saturday_daily_schedule_end_time(): void
    {
        $shift = ShiftTemplate::create([
            'name' => 'Shift 6 Hari Sabtu 14:00',
            'is_active' => true,
            'late_tolerance_minutes' => 15,
            'early_leave_tolerance_minutes' => 0,
        ]);

        // Sabtu (day_of_week = 6) jam 08:00 s/d 14:00
        ShiftScheduleDay::create([
            'shift_template_id' => $shift->id,
            'day_of_week' => Carbon::SATURDAY,
            'start_time' => '08:00:00',
            'end_time' => '14:00:00',
            'is_day_off' => false,
        ]);

        $this->pegawai1->update(['shift_template_id' => $shift->id]);

        // 2026-02-07 adalah hari Sabtu: absen pulang 14:30 -> harus on_time (bukan pulang cepat vs 16:00)
        PresensiPegawai::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-02-07',
            'jam_masuk' => '08:05:00',
            'jam_keluar' => '14:30:00',
            'status' => 'hadir',
            'status_kehadiran' => 'hadir',
            'late_minutes' => 0,
            'early_leave_minutes' => 0,
        ]);

        // 2026-02-14 adalah hari Sabtu berikutnya: absen pulang 13:30 -> pulang cepat 30 mnt (vs 14:00, bukan 150 mnt vs 16:00)
        PresensiPegawai::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-02-14',
            'jam_masuk' => '08:00:00',
            'jam_keluar' => '13:30:00',
            'status' => 'hadir',
            'status_kehadiran' => 'hadir',
            'late_minutes' => 0,
            'early_leave_minutes' => 30,
        ]);

        app(PresensiBundleService::class)->autoSyncBundlesFromRealtime($this->admin->id);
        $bundle = PresensiPeriode::where('bulan_tahun', '2026-02')->firstOrFail();

        $res = $this->actingAs($this->admin, 'api')
            ->getJson("/api/simpeg/presensi/{$bundle->id}?bundle=1&view=matrix&search=198801012015011001");

        $res->assertStatus(200)
            ->assertJsonPath('data.matrix.0.matrix.2026-02-07.scheduled_end', '14:00:00')
            ->assertJsonPath('data.matrix.0.matrix.2026-02-07.out_status', 'on_time')
            ->assertJsonPath('data.matrix.0.matrix.2026-02-07.out_minutes_early', 0)
            ->assertJsonPath('data.matrix.0.matrix.2026-02-14.out_status', 'early')
            ->assertJsonPath('data.matrix.0.matrix.2026-02-14.out_minutes_early', 30)
            ->assertJsonPath('data.matrix.0.summary.total_pulang_cepat', 1);
    }

    public function test_koreksi_bundle_syncs_status_and_times_to_realtime_log(): void
    {
        $permManage = Permission::firstOrCreate(
            ['slug' => 'simpeg.presensi.manage'],
            ['name' => 'Kelola Presensi', 'module' => 'simpeg', 'action' => 'update']
        );
        $role = Role::where('slug', 'superadmin')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permManage->id]);

        $attendance = Attendance::create([
            'pegawai_id' => $this->pegawai1->id,
            'tanggal' => '2026-02-09',
            'clock_in' => Carbon::parse('2026-02-09 09:00:00', 'Asia/Jakarta'),
            'clock_out' => Carbon::parse('2026-02-09 15:30:00', 'Asia/Jakarta'),
            'status' => 'terlambat',
            'late_minutes' => 60,
            'early_leave_minutes' => 30,
            'source' => 'mobile_gps',
        ]);

        app(PresensiBundleService::class)->autoSyncBundlesFromRealtime($this->admin->id);
        $bundle = PresensiPeriode::where('bulan_tahun', '2026-02')->firstOrFail();

        // 1. Admin mengoreksi di Bundle dari 'terlambat' menjadi 'izin' (tanpa jam masuk/pulang)
        $koreksiRes = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/presensi/koreksi', [
                'presensi_periode_id' => $bundle->id,
                'pegawai_id' => $this->pegawai1->id,
                'tanggal' => '2026-02-09',
                'status_kehadiran' => 'izin',
                'jam_masuk' => null,
                'jam_keluar' => null,
                'alasan_koreksi' => 'Disetujui pindah status ke izin resmi',
            ]);

        $koreksiRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $logRes = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?pegawai_id=' . $this->pegawai1->id . '&tanggal=2026-02-09');

        $logRes->assertStatus(200)
            ->assertJsonPath('data.0.id', $attendance->id)
            ->assertJsonPath('data.0.status', 'izin')
            ->assertJsonPath('data.0.status_kehadiran', 'izin')
            ->assertJsonPath('data.0.clock_in', null)
            ->assertJsonPath('data.0.jam_masuk', null)
            ->assertJsonPath('data.0.clock_out', null)
            ->assertJsonPath('data.0.jam_keluar', null)
            ->assertJsonPath('data.0.late_minutes', 0)
            ->assertJsonPath('data.0.early_leave_minutes', 0);

        // 2. Admin mengoreksi kembali menjadi 'hadir' dengan jam masuk/keluar baru -> Log Realtime ikut sinkron
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/presensi/koreksi', [
                'presensi_periode_id' => $bundle->id,
                'pegawai_id' => $this->pegawai1->id,
                'tanggal' => '2026-02-09',
                'status_kehadiran' => 'hadir',
                'jam_masuk' => '08:00:00',
                'jam_keluar' => '16:00:00',
                'alasan_koreksi' => 'Koreksi jam hadir lengkap oleh admin',
            ])
            ->assertStatus(200);

        $logResAfter = $this->actingAs($this->admin, 'api')
            ->getJson('/api/simpeg/presensi?pegawai_id=' . $this->pegawai1->id . '&tanggal=2026-02-09');

        $logResAfter->assertStatus(200)
            ->assertJsonPath('data.0.status', 'hadir')
            ->assertJsonPath('data.0.status_kehadiran', 'hadir')
            ->assertJsonPath('data.0.jam_masuk', '08:00:00')
            ->assertJsonPath('data.0.jam_keluar', '16:00:00');
        $this->assertNotNull($logResAfter->json('data.0.clock_in'));
        $this->assertNotNull($logResAfter->json('data.0.clock_out'));
    }
}
