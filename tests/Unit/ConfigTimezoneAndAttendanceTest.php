<?php

namespace Tests\Unit;

use App\Models\Attendance;
use Carbon\Carbon;
use Tests\TestCase;

class ConfigTimezoneAndAttendanceTest extends TestCase
{
    public function test_app_timezone_defaults_to_asia_jakarta(): void
    {
        $config = require base_path('config/app.php');

        $this->assertSame('Asia/Jakarta', $config['timezone']);
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_attendance_mutators_normalize_clock_in_and_clock_out_to_app_timezone(): void
    {
        $attendance = new Attendance();
        $attendance->clock_in = Carbon::create(2026, 12, 15, 1, 12, 2, 'UTC');
        $attendance->clock_out = '2026-12-15T10:05:00.000000Z';

        $this->assertSame('08:12:02', $attendance->getAttributes()['jam_masuk']);
        $this->assertSame('17:05:00', $attendance->getAttributes()['jam_keluar']);
        $this->assertSame('2026-12-15 08:12:02', $attendance->clock_in->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 17:05:00', $attendance->clock_out->format('Y-m-d H:i:s'));
    }

    public function test_attendance_raw_wib_attributes_serialize_without_seven_hour_shift(): void
    {
        $attendance = new Attendance();
        $attendance->setRawAttributes([
            'clock_in' => '2026-12-15 08:12:02',
            'jam_masuk' => '08:12:02',
        ], true);

        $array = $attendance->toArray();

        $this->assertSame('08:12:02', $array['jam_masuk']);
        $this->assertSame('2026-12-15T01:12:02.000000Z', $array['clock_in']);
        $this->assertSame(
            '08:12:02',
            Carbon::parse($array['clock_in'])->setTimezone('Asia/Jakarta')->format('H:i:s')
        );
    }
}
