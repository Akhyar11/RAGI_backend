<?php

namespace Tests\Feature;

use App\Models\OfficeLocation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ShiftScheduleDay;
use App\Models\ShiftTemplate;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimpegOfficeLocationAccessTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $staffAUser;
    protected User $staffBUser;
    protected Pegawai $staffA;
    protected Pegawai $staffB;
    protected OfficeLocation $publicOffice;
    protected OfficeLocation $restrictedOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Administrator']);
        $tendikRole = Role::firstOrCreate(['slug' => 'tendik'], ['name' => 'Tendik']);

        $readPerm = Permission::firstOrCreate(
            ['slug' => 'simpeg.presensi.read'],
            ['name' => 'Lihat Presensi', 'module' => 'simpeg', 'action' => 'read']
        );
        RolePermission::firstOrCreate(['role_id' => $tendikRole->id, 'permission_id' => $readPerm->id]);

        $this->admin = User::factory()->create([
            'username' => 'admin.lokasi.test',
            'email' => 'admin.lokasi.test@campus.ac.id',
        ]);
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $unit = UnitKerja::create([
            'nama' => 'Unit Uji Lokasi',
            'kode' => 'UJL',
            'tipe' => 'unit',
            'is_active' => true,
        ]);

        $shift = ShiftTemplate::create([
            'name' => 'Shift Lokasi Uji',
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

        $this->publicOffice = OfficeLocation::create([
            'name' => 'Kampus Umum',
            'address' => 'Jl. Umum No. 1',
            'latitude' => -7.550000,
            'longitude' => 110.820000,
            'radius_meters' => 100,
            'is_active' => true,
            'is_allow_all' => true,
        ]);

        $this->restrictedOffice = OfficeLocation::create([
            'name' => 'Pos Khusus Humas',
            'address' => 'Jl. Khusus No. 99',
            'latitude' => -7.600000,
            'longitude' => 110.900000,
            'radius_meters' => 100,
            'is_active' => true,
            'is_allow_all' => false,
        ]);

        $this->staffAUser = User::factory()->create([
            'username' => 'staff.a.lokasi',
            'email' => 'staff.a.lokasi@campus.ac.id',
        ]);
        $this->staffAUser->roles()->syncWithoutDetaching([$tendikRole->id]);

        $this->staffA = Pegawai::create([
            'user_id' => $this->staffAUser->id,
            'unit_kerja_id' => $unit->id,
            'office_location_id' => null,
            'shift_template_id' => $shift->id,
            'nip' => '199101012020011001',
            'nik' => '3372010101910001',
            'nama_lengkap' => 'Pegawai Diizinkan',
            'tanggal_lahir' => '1991-01-01',
            'tempat_lahir' => 'Surakarta',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'tanggal_masuk' => '2020-01-01',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->staffBUser = User::factory()->create([
            'username' => 'staff.b.lokasi',
            'email' => 'staff.b.lokasi@campus.ac.id',
        ]);
        $this->staffBUser->roles()->syncWithoutDetaching([$tendikRole->id]);

        $this->staffB = Pegawai::create([
            'user_id' => $this->staffBUser->id,
            'unit_kerja_id' => $unit->id,
            'office_location_id' => null,
            'shift_template_id' => $shift->id,
            'nip' => '199202022020011002',
            'nik' => '3372010202920002',
            'nama_lengkap' => 'Pegawai Tidak Diizinkan',
            'tanggal_lahir' => '1992-02-02',
            'tempat_lahir' => 'Surakarta',
            'jenis_kelamin' => 'P',
            'agama' => 'Islam',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'tanggal_masuk' => '2020-01-01',
            'status' => 'aktif',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_restricted_office_allows_only_assigned_users_and_blocks_others(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:00:00'));

        // Tugaskan hanya staffA ke Pos Khusus Humas melalui endpoint update lokasi
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/simpeg/presensi/office-locations/{$this->restrictedOffice->id}", [
                'name' => $this->restrictedOffice->name,
                'address' => $this->restrictedOffice->address,
                'latitude' => $this->restrictedOffice->latitude,
                'longitude' => $this->restrictedOffice->longitude,
                'radius_meters' => 100,
                'is_active' => true,
                'is_allow_all' => false,
                'allowed_pegawai_ids' => [$this->staffA->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_allow_all', false)
            ->assertJsonPath('data.additional_employees_count', 1)
            ->assertJsonPath('data.additional_employees.0.id', $this->staffA->id);

        // staffA melihat kedua lokasi (umum + khusus); staffB hanya melihat lokasi umum
        $this->assertEqualsCanonicalizing(
            [$this->publicOffice->id, $this->restrictedOffice->id],
            $this->staffA->getAllowedOfficeLocations()->pluck('id')->all()
        );
        $this->assertSame(
            [$this->publicOffice->id],
            $this->staffB->getAllowedOfficeLocations()->pluck('id')->all()
        );

        // staffA berhasil absen di lokasi khusus
        $attA = app(AttendanceService::class)->processClockIn($this->staffA, [
            'latitude' => -7.600000,
            'longitude' => 110.900000,
            'accuracy' => 10,
            'face_score' => 0.92,
            'is_mock_location' => false,
        ]);
        $this->assertSame('hadir', $attA->status);
        $this->assertSame($this->restrictedOffice->id, $attA->office_location_id);

        // staffB ditolak saat mencoba absen di titik koordinat lokasi khusus
        $attB = app(AttendanceService::class)->processClockIn($this->staffB, [
            'latitude' => -7.600000,
            'longitude' => 110.900000,
            'accuracy' => 10,
            'face_score' => 0.92,
            'is_mock_location' => false,
        ]);
        $this->assertSame('ditolak', $attB->status);
    }

    public function test_primary_office_owner_and_allow_all_toggle_and_rbac(): void
    {
        // Pegawai yang lokasi utamanya diset ke lokasi terbatas tetap boleh absen di sana
        $this->staffB->update(['office_location_id' => $this->restrictedOffice->id]);
        $this->assertContains(
            $this->restrictedOffice->id,
            $this->staffB->fresh()->getAllowedOfficeLocations()->pluck('id')->all()
        );

        // Ubah kembali menjadi allow for all -> semua pegawai boleh
        $this->staffB->update(['office_location_id' => null]);
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/simpeg/presensi/office-locations/{$this->restrictedOffice->id}", [
                'name' => $this->restrictedOffice->name,
                'address' => $this->restrictedOffice->address,
                'latitude' => $this->restrictedOffice->latitude,
                'longitude' => $this->restrictedOffice->longitude,
                'radius_meters' => 100,
                'is_active' => true,
                'is_allow_all' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_allow_all', true);

        $this->assertEqualsCanonicalizing(
            [$this->publicOffice->id, $this->restrictedOffice->id],
            $this->staffB->fresh()->getAllowedOfficeLocations()->pluck('id')->all()
        );

        // Non-manager ditolak saat membuat/mengubah lokasi kantor
        $this->actingAs($this->staffAUser, 'api')
            ->postJson('/api/simpeg/presensi/office-locations', [
                'name' => 'Lokasi Ilegal',
                'latitude' => -7.5,
                'longitude' => 110.8,
                'is_active' => true,
                'is_allow_all' => true,
            ])
            ->assertStatus(403);
    }
}
