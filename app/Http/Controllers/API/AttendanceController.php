<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\NationalHoliday;
use App\Models\Simpeg\Pegawai;
use App\Services\AttendanceRecapService;
use App\Services\AttendanceService;
use App\Services\PresensiSettingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function __construct(
        protected AttendanceService $attendanceService,
        protected AttendanceRecapService $recapService,
        protected PresensiSettingService $presensiSettingService
    ) {}

    /**
     * Pengaturan presensi aktif yang dipakai server dan mobile.
     * GET /api/v1/attendance/settings
     */
    public function settings(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Pengaturan presensi aktif',
            'data' => $this->presensiSettingService->getFaceSimilaritySettings(),
        ]);
    }

    /**
     * Ambil profil pegawai SIMPEG yang tertaut dengan akun.
     * Tidak membuat data pegawai rekaan.
     */
    protected function getLinkedEmployee($user): Pegawai
    {
        $relations = ['officeLocation', 'additionalOffices', 'shiftTemplate.days', 'user'];
        $employee = Pegawai::with($relations)->where('user_id', $user->id)->first();

        if (!$employee && !empty($user->email)) {
            $employee = Pegawai::with($relations)->where('email', $user->email)->first();
            if ($employee) {
                $employee->update(['user_id' => $user->id]);
                $employee->load($relations);
            }
        }

        if (!$employee) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                response()->json([
                    'status' => 'error',
                    'message' => 'Akun belum tertaut dengan data pegawai SIMPEG. Hubungi administrator.',
                ], 403)
            );
        }

        return $employee;
    }

    /**
     * Ambil status presensi dan jadwal kerja hari ini
     */
    public function todayStatus(Request $request): JsonResponse
    {
        $employee = $this->getLinkedEmployee($request->user());
        $faceSettings = $this->presensiSettingService->getFaceSimilaritySettings();

        $now = Carbon::now();
        $today = $now->toDateString();
        $dayOfWeek = $now->dayOfWeek; // 0=Minggu, 1=Senin, ..., 6=Sabtu

        $shiftTemplate = $employee->shiftTemplate ?? \App\Models\ShiftTemplate::where('is_active', true)->first();
        $schedule = null;
        if ($shiftTemplate) {
            $schedule = $shiftTemplate->getScheduleForDay($dayOfWeek);
        }

        $office = $employee->officeLocation ?? \App\Models\OfficeLocation::where('is_active', true)->first();

        $nationalHoliday = NationalHoliday::isHoliday(Carbon::parse($today));

        $attendance = Attendance::where('pegawai_id', $employee->id)
            ->whereDate('tanggal', $today)
            ->first();

        // Shift lintas hari: bila tidak ada record hari ini, tampilkan record
        // shift malam kemarin yang masih terbuka (belum clock-out).
        $dutyDate = $today;
        if (!$attendance && $shiftTemplate) {
            $yesterday = $now->copy()->subDay();
            $ySchedule = $shiftTemplate->getScheduleForDay($yesterday->dayOfWeek);
            if ($ySchedule && !$ySchedule->is_day_off && $ySchedule->isOvernight()) {
                $candidate = Attendance::where('pegawai_id', $employee->id)
                    ->whereDate('tanggal', $yesterday->toDateString())
                    ->whereIn('status', ['hadir', 'terlambat', 'menunggu_approval'])
                    ->whereNotNull('clock_in')
                    ->whereNull('clock_out')
                    ->first();
                if ($candidate) {
                    $attendance = $candidate;
                    $schedule = $ySchedule;
                    $dutyDate = $yesterday->toDateString();
                }
            }
        }

        $appliesNationalHoliday = $schedule
            ? $schedule->appliesNationalHolidays()
            : ($shiftTemplate ? $shiftTemplate->applies_national_holidays : true);

        $isDutyOnHoliday = ($nationalHoliday !== null && !$appliesNationalHoliday);

        // Helper boolean flags untuk Mobile UI
        $isClockedIn = ($attendance && $attendance->clock_in !== null);
        $isClockedOut = ($attendance && $attendance->clock_out !== null);
        $hasValidClockIn = ($attendance && in_array($attendance->status, ['hadir', 'terlambat', 'menunggu_approval']) && $attendance->clock_in !== null);

        // Tentukan window presensi masuk dan presensi pulang
        $isPastShiftEnd = false;
        $isInClockOutWindow = false;
        $isPastClockInCutoff = false;
        $isInClockInWindow = false;

        $scheduledStart = null;
        $scheduledEnd = null;
        $earliestClockIn = null;
        $latestClockIn = null;
        $earliestClockOut = null;
        $latestClockOut = null;

        if ($schedule && !$schedule->is_day_off && $schedule->end_time) {
            $dutyDateStr = $attendance ? Carbon::parse($attendance->getAttribute('tanggal'))->toDateString() : $dutyDate;
            $scheduledStart = $schedule->getScheduledStartForDate($dutyDateStr);
            $scheduledEnd = $schedule->getScheduledEndForDate($dutyDateStr);

            $maxEarlyClockIn = $schedule->getMaxEarlyClockInMinutes();
            $maxLateClockIn = $schedule->getMaxLateClockInMinutes();
            $earliestClockIn = $scheduledStart->copy()->subMinutes($maxEarlyClockIn);
            $latestClockIn = ($maxLateClockIn > 0) ? $scheduledStart->copy()->addMinutes($maxLateClockIn) : null;

            $maxEarlyClockOut = $schedule->getMaxEarlyClockOutMinutes();
            $maxLateClockOut = $schedule->getMaxLateClockOutMinutes();
            $earlyLeaveTolerance = $schedule->getEarlyLeaveToleranceMinutes();

            $earlyTolerance = ($maxEarlyClockOut !== null && $maxEarlyClockOut > 0)
                ? $maxEarlyClockOut
                : $earlyLeaveTolerance;
            $earliestClockOut = $scheduledEnd->copy()->subMinutes($earlyTolerance);

            $latestClockOut = ($maxLateClockOut > 0) ? $scheduledEnd->copy()->addMinutes($maxLateClockOut) : null;

            $isInClockInWindow = $now->greaterThanOrEqualTo($earliestClockIn) && ($latestClockIn === null || $now->lessThanOrEqualTo($latestClockIn));
            $isPastClockInCutoff = ($latestClockIn !== null && $now->greaterThan($latestClockIn));
            $isPastShiftEnd = $now->greaterThanOrEqualTo($scheduledEnd);
            $isInClockOutWindow = $now->greaterThanOrEqualTo($earliestClockOut) && ($latestClockOut === null || $now->lessThanOrEqualTo($latestClockOut));
        } elseif (!$schedule) {
            $scheduledStart = Carbon::parse("{$dutyDate} 08:00:00");
            $scheduledEnd = Carbon::parse("{$dutyDate} 17:00:00");
            $maxEarlyClockIn = (int) \App\Models\SystemSetting::get('max_early_clock_in_minutes', 60);
            $maxLateClockIn = (int) \App\Models\SystemSetting::get('max_late_clock_in_minutes', 240);
            $maxEarlyClockOut = (int) \App\Models\SystemSetting::get('max_early_clock_out_minutes', 0);
            $maxLateClockOut = (int) \App\Models\SystemSetting::get('max_late_clock_out_minutes', 240);

            $earliestClockIn = $scheduledStart->copy()->subMinutes($maxEarlyClockIn);
            $latestClockIn = ($maxLateClockIn > 0) ? $scheduledStart->copy()->addMinutes($maxLateClockIn) : null;

            $earlyTolerance = ($maxEarlyClockOut > 0) ? $maxEarlyClockOut : 15;
            $earliestClockOut = $scheduledEnd->copy()->subMinutes($earlyTolerance);
            $latestClockOut = ($maxLateClockOut > 0) ? $scheduledEnd->copy()->addMinutes($maxLateClockOut) : null;

            $isInClockInWindow = $now->greaterThanOrEqualTo($earliestClockIn) && ($latestClockIn === null || $now->lessThanOrEqualTo($latestClockIn));
            $isPastClockInCutoff = ($latestClockIn !== null && $now->greaterThan($latestClockIn));
            $isPastShiftEnd = $now->greaterThanOrEqualTo($scheduledEnd);
            $isInClockOutWindow = $now->greaterThanOrEqualTo($earliestClockOut) && ($latestClockOut === null || $now->lessThanOrEqualTo($latestClockOut));
        }

        if ($isClockedOut) {
            $canClockIn = false;
            $canClockOut = false;
        } elseif ($hasValidClockIn) {
            $canClockIn = false;
            // Presensi pulang HANYA dibuka jika waktu saat ini sudah memasuki jendela jam pulang shift
            $canClockOut = $isInClockOutWindow;
        } else {
            // Belum pernah scan masuk hari ini
            if ($isPastClockInCutoff || $isPastShiftEnd || $isInClockOutWindow) {
                // Batas waktu absen masuk telah berakhir atau sudah memasuki jam pulang.
                // Tombol presensi otomatis beralih menjadi Presensi Pulang!
                $canClockIn = false;
                $canClockOut = $isInClockOutWindow || $isPastShiftEnd;
            } else {
                $canClockIn = true;
                $canClockOut = false;
            }
        }

        if ($employee->isDosenLuar()) {
            $canClockIn = false;
            $canClockOut = false;
        }

        $workingDays = $shiftTemplate
            ? $shiftTemplate->days()->where('is_day_off', false)->pluck('day_of_week')->map(fn ($v) => (int) $v)->values()->all()
            : [1, 2, 3, 4, 5];
        if (empty($workingDays)) {
            $workingDays = [1, 2, 3, 4, 5];
        }

        $upcomingHolidays = [];
        if ($appliesNationalHoliday) {
            for ($i = 0; $i <= 14; $i++) {
                $d = $now->copy()->addDays($i);
                if (NationalHoliday::isHoliday($d)) {
                    $upcomingHolidays[] = $d->toDateString();
                }
            }
        }

        // Fallback schedule object yang aman bagi parser client Flutter
        $schedulePayload = $schedule ? [
            'id' => $schedule->id,
            'day_of_week' => $schedule->day_of_week,
            'day_name' => $schedule->day_name,
            'start_time' => $schedule->start_time,
            'end_time' => $schedule->end_time,
            'break_start' => $schedule->break_start,
            'break_end' => $schedule->break_end,
            'is_day_off' => $schedule->is_day_off,
            'working_days' => $workingDays,
            'is_overnight' => $schedule->isOvernight(),
            'duty_date' => $dutyDate,
            'late_tolerance_minutes' => $schedule->getLateToleranceMinutes(),
            'early_leave_tolerance_minutes' => $schedule->getEarlyLeaveToleranceMinutes(),
            'max_early_clock_in_minutes' => $schedule->getMaxEarlyClockInMinutes(),
            'max_late_clock_in_minutes' => $schedule->getMaxLateClockInMinutes(),
            'max_early_clock_out_minutes' => $schedule->getMaxEarlyClockOutMinutes(),
            'max_late_clock_out_minutes' => $schedule->getMaxLateClockOutMinutes(),
            'earliest_clock_in' => $earliestClockIn?->format('H:i:s'),
            'latest_clock_in' => $latestClockIn?->format('H:i:s'),
            'earliest_clock_out' => $earliestClockOut?->format('H:i:s'),
            'latest_clock_out' => $latestClockOut?->format('H:i:s'),
        ] : [
            'id' => null,
            'day_of_week' => $dayOfWeek,
            'day_name' => match ($dayOfWeek) {
                0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', default => 'Hari Ini'
            },
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'break_start' => '12:00:00',
            'break_end' => '13:00:00',
            'is_day_off' => ($dayOfWeek === 0 || $dayOfWeek === 6),
            'working_days' => $workingDays,
            'is_overnight' => false,
            'duty_date' => $dutyDate,
            'late_tolerance_minutes' => $shiftTemplate ? $shiftTemplate->late_tolerance_minutes : 15,
            'early_leave_tolerance_minutes' => $shiftTemplate ? $shiftTemplate->early_leave_tolerance_minutes : 15,
            'max_early_clock_in_minutes' => $shiftTemplate ? $shiftTemplate->max_early_clock_in_minutes : 60,
            'max_late_clock_in_minutes' => $shiftTemplate ? ($shiftTemplate->max_late_clock_in_minutes ?? 240) : 240,
            'max_early_clock_out_minutes' => $shiftTemplate ? $shiftTemplate->max_early_clock_out_minutes : null,
            'max_late_clock_out_minutes' => $shiftTemplate ? ($shiftTemplate->max_late_clock_out_minutes ?? 240) : 240,
            'earliest_clock_in' => $earliestClockIn?->format('H:i:s'),
            'latest_clock_in' => $latestClockIn?->format('H:i:s'),
            'earliest_clock_out' => $earliestClockOut?->format('H:i:s'),
            'latest_clock_out' => $latestClockOut?->format('H:i:s'),
        ];

        return response()->json([
            'status' => 'success',
            'success' => true,
            'data' => [
                'server_time' => $now->toIso8601String(),
                'server_timestamp' => $now->timestamp,
                'server_date' => $today,
                'server_time_formatted' => $now->format('H:i:s'),
                'face_similarity_settings' => $faceSettings,
                'face_score_threshold' => $faceSettings['face_score_threshold'],
                'minimum_face_similarity' => $faceSettings['minimum_face_similarity'],
                'can_clock_in' => $canClockIn,
                'can_clock_out' => $canClockOut,
                'is_clocked_in' => $isClockedIn,
                'is_clocked_out' => $isClockedOut,
                'clock_in_time' => $attendance?->clock_in ? $attendance->clock_in->format('H:i:s') : null,
                'clock_out_time' => $attendance?->clock_out ? $attendance->clock_out->format('H:i:s') : null,
                'status' => $attendance?->status ?? 'belum_absen',
                'user' => [
                    'id' => $employee->user ? $employee->user->id : $request->user()->id,
                    'name' => $employee->nama_lengkap ?: $request->user()->username,
                    'username' => $request->user()->username,
                    'email' => $request->user()->email,
                    'avatar' => $employee->avatar,
                ],
                'employee' => [
                    'id' => $employee->id,
                    'employee_code' => $employee->nip,
                    'nip' => $employee->nip,
                    'nama' => $employee->nama_lengkap,
                    'nama_lengkap' => $employee->nama_lengkap,
                    'position' => $employee->position,
                    'department' => $employee->department,
                    'avatar' => $employee->avatar,
                    'foto_url' => $employee->foto_url,
                    'is_face_enrolled' => !empty($employee->face_embedding),
                    'consent_pdp_at' => $employee->consent_pdp_at,
                    'office' => $office,
                    'shift' => $shiftTemplate,
                ],
                'date' => $today,
                'day_name' => $schedulePayload['day_name'],
                'schedule' => $schedulePayload,
                'office' => $office,
                'allowed_offices' => $employee->getAllowedOfficeLocations()->values(),
                'attendance' => $attendance,
                'is_national_holiday' => $nationalHoliday !== null,
                'applies_national_holidays' => $appliesNationalHoliday,
                'is_duty_on_holiday' => $isDutyOnHoliday,
                'upcoming_holidays' => $upcomingHolidays,
                'national_holiday' => $nationalHoliday ? [
                    'name' => $nationalHoliday->name,
                    'is_mass_leave' => $nationalHoliday->is_mass_leave,
                    'description' => $nationalHoliday->description,
                ] : null,
            ],
        ]);
    }

    /**
     * Presensi Masuk (Clock In)
     */
    public function clockIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'accuracy' => 'required|numeric',
            'face_score' => 'nullable|numeric',
            'face_image' => 'nullable|string',
            'foto' => 'nullable',
            'foto_presensi' => 'nullable',
            'is_mock_location' => 'nullable|boolean',
            'face_embedding' => 'nullable',
            'timestamp' => 'nullable',
            'device_id' => 'nullable|string',
            'device_info' => 'nullable|string',
            'address' => 'nullable|string',
            'notes' => 'nullable|string|max:500',
            'catatan' => 'nullable|string|max:500',
        ]);

        $validated['is_mock_location'] = (bool) ($validated['is_mock_location'] ?? false);
        // Cegah injeksi face_score sepihak dari klien. Hanya izinkan di environment testing.
        unset($validated['face_score']);
        if (app()->environment('testing') && $request->has('face_score')) {
            $validated['face_score'] = (float) $request->input('face_score');
        }

        if ($request->hasFile('foto')) {
            $validated['foto'] = $request->file('foto');
        } elseif ($request->hasFile('foto_presensi')) {
            $validated['foto_presensi'] = $request->file('foto_presensi');
        } elseif ($request->hasFile('face_image')) {
            $validated['face_image'] = $request->file('face_image');
        }

        $employee = $this->getLinkedEmployee($request->user());

        if ($employee->isDosenLuar()) {
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => 'Pegawai dengan status kepegawaian Dosen Luar tidak mengikuti presensi pegawai.',
            ], 422);
        }

        $attendance = $this->attendanceService->processClockIn($employee, $validated);

        $isSuccess = in_array($attendance->status, ['hadir', 'terlambat', 'menunggu_approval']);

        return response()->json([
            'status' => $isSuccess ? 'success' : 'error',
            'success' => $isSuccess,
            'message' => match ($attendance->status) {
                'hadir' => ($attendance->clock_out && !$attendance->clock_in)
                    ? 'Presensi pulang berhasil dicatat (tanpa presensi masuk sebelumnya).'
                    : ($attendance->clock_out ? 'Presensi pulang berhasil dicatat.' : 'Presensi masuk berhasil (Tepat Waktu).'),
                'terlambat' => 'Presensi masuk berhasil dicatat (Terlambat).',
                'menunggu_approval' => 'Presensi masuk pada hari libur tersimpan, menunggu persetujuan HR.',
                'ditolak' => $attendance->rejection_reason,
                default => 'Status presensi: ' . $attendance->status,
            },
            'data' => $attendance,
        ], $attendance->status === 'ditolak' ? 422 : 200);
    }

    /**
     * Presensi Pulang (Clock Out)
     */
    public function clockOut(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'accuracy' => 'required|numeric',
            'face_score' => 'nullable|numeric',
            'face_image' => 'nullable|string',
            'foto' => 'nullable',
            'foto_presensi' => 'nullable',
            'is_mock_location' => 'nullable|boolean',
            'timestamp' => 'nullable',
            'device_id' => 'nullable|string',
            'device_info' => 'nullable|string',
            'notes' => 'nullable|string|max:500',
            'catatan' => 'nullable|string|max:500',
        ]);

        $validated['is_mock_location'] = (bool) ($validated['is_mock_location'] ?? false);
        // Cegah injeksi face_score sepihak dari klien. Hanya izinkan di environment testing.
        unset($validated['face_score']);
        if (app()->environment('testing') && $request->has('face_score')) {
            $validated['face_score'] = (float) $request->input('face_score');
        }

        if ($request->hasFile('foto')) {
            $validated['foto'] = $request->file('foto');
        } elseif ($request->hasFile('foto_presensi')) {
            $validated['foto_presensi'] = $request->file('foto_presensi');
        } elseif ($request->hasFile('face_image')) {
            $validated['face_image'] = $request->file('face_image');
        }

        $employee = $this->getLinkedEmployee($request->user());

        if ($employee->isDosenLuar()) {
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => 'Pegawai dengan status kepegawaian Dosen Luar tidak mengikuti presensi pegawai.',
            ], 422);
        }

        try {
            $attendance = $this->attendanceService->processClockOut($employee, $validated);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first()
                ?? 'Presensi pulang ditolak.';

            // Idempoten: clock-out ganda (balapan 2 request) yang kedua
            // tetap dianggap sukses bila clock_out SUDAH tercatat, agar
            // klien tidak menampilkan dialog error di atas dialog sukses.
            // Klien membedakan kasus ini via HTTP 200 + pesan khusus
            // (kontrak envelope murni, tanpa flag tambahan).
            if (str_contains(strtolower($msg), 'sudah melakukan presensi pulang')) {
                $existing = $this->findRecordedClockOut($employee);
                if ($existing) {
                    return response()->json([
                        'status' => 'success',
                        'message' => 'Presensi pulang sudah tercatat sebelumnya.',
                        'data' => $existing,
                    ]);
                }
            }

            return response()->json([
                'status' => 'error',
                'message' => $msg,
                'errors' => $e->errors(),
            ], 422);
        }

        $message = ($attendance->clock_out && !$attendance->clock_in)
            ? 'Presensi pulang berhasil dicatat (tanpa presensi masuk sebelumnya).'
            : 'Presensi pulang berhasil dicatat.';

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $attendance,
        ]);
    }

    /**
     * Cari record presensi yang clock_out-nya SUDAH tercatat (hari ini,
     * fallback ke dinas lintas-hari kemarin yang masih/baru tertutup).
     */
    protected function findRecordedClockOut(Pegawai $employee): ?Attendance
    {
        $today = Carbon::today()->toDateString();

        $existing = Attendance::where('pegawai_id', $employee->id)
            ->whereDate('tanggal', $today)
            ->whereNotNull('clock_out')
            ->first();

        if ($existing) {
            return $existing;
        }

        return Attendance::where('pegawai_id', $employee->id)
            ->whereDate('tanggal', Carbon::today()->subDay()->toDateString())
            ->whereNotNull('clock_out')
            ->first();
    }

    /**
     * Pengajuan izin / sakit / dinas mandiri dari Mobile
     */
    public function keterangan(Request $request): JsonResponse
    {
        $status = $request->input('status_kehadiran') ?? $request->input('status');
        $catatan = $request->input('catatan') ?? $request->input('notes') ?? ucfirst($status ?? 'izin');

        $request->merge([
            'status_kehadiran' => $status,
            'catatan' => $catatan,
        ]);

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'status_kehadiran' => 'required|string|in:izin,sakit,dinas,cuti,alfa',
            'catatan' => 'nullable|string|max:1000',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'lampiran' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'bukti' => 'nullable',
            'foto' => 'nullable',
        ]);

        $employee = $this->getLinkedEmployee($request->user());

        if ($employee->isDosenLuar()) {
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => 'Pegawai dengan status kepegawaian Dosen Luar tidak mengikuti presensi pegawai.',
            ], 422);
        }

        $existing = Attendance::where('pegawai_id', $employee->id)
            ->whereDate('tanggal', $validated['tanggal'])
            ->first();

        if ($existing && ($existing->clock_in || $existing->clock_out)) {
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => 'Tanggal tersebut sudah memiliki data hasil scan presensi dan tidak dapat ditimpa.',
            ], 422);
        }

        // Simpan lampiran/bukti jika ada
        $attachmentFile = $request->file('file')
            ?? $request->file('lampiran')
            ?? $request->file('foto')
            ?? $request->input('bukti')
            ?? $request->input('foto');

        $attachmentPath = null;
        if ($attachmentFile) {
            $attachmentPath = $this->attendanceService->saveAttendanceFile($attachmentFile, 'presensi/lampiran');
        }

        $payload = [
            'status' => $validated['status_kehadiran'],
            'status_kehadiran' => $validated['status_kehadiran'],
            'notes' => $catatan,
            'catatan' => $catatan,
            'is_approved_by_admin' => false,
        ];

        if ($attachmentPath) {
            $payload['foto_presensi'] = $attachmentPath;
        }

        if ($existing) {
            $existing->update($payload);
            $attendance = $existing->fresh();
        } else {
            $attendance = Attendance::create(array_merge($payload, [
                'pegawai_id' => $employee->id,
                'tanggal' => $validated['tanggal'],
                'source' => 'mobile_gps',
            ]));
        }

        return response()->json([
            'status' => 'success',
            'success' => true,
            'message' => "Pengajuan keterangan {$attendance->status} berhasil disimpan.",
            'data' => $attendance,
        ], 201);
    }

    /**
     * Riwayat presensi milik karyawan yang sedang login.
     *
     * Kontrak: filter bulan via `?month&year` (wajib bersamaan; bila
     * dikosongkan → data terakhir), atau rentang `?start_date&end_date`.
     * Envelope standar: `data` berisi array items, paginasi di `meta`.
     */
    public function history(Request $request): JsonResponse
    {
        $employee = $this->getLinkedEmployee($request->user());

        if ($employee->isDosenLuar()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Pegawai dengan status kepegawaian Dosen Luar tidak mengikuti presensi pegawai.',
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 30,
                    'total' => 0,
                    'last_page' => 1,
                    'from' => null,
                    'to' => null,
                ],
            ]);
        }

        $query = Attendance::with(['officeLocation', 'employee'])
            ->where('pegawai_id', $employee->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('clock_in');

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('tanggal', [$request->start_date, $request->end_date]);
        } elseif ($request->filled('month') && $request->filled('year')) {
            $query->whereMonth('tanggal', $request->month)
                  ->whereYear('tanggal', $request->year);
        } elseif ($request->filled('date')) {
            $query->whereDate('tanggal', $request->date);
        }

        if ($request->filled('status')) {
            $status = $request->status;
            $query->where(function ($q) use ($status) {
                $q->where('status', $status)
                  ->orWhere('status_kehadiran', $status);
            });
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', $request->input('limit', 30))));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat presensi berhasil diambil',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    /**
     * Rekap sebulan untuk karyawan yang login.
     *
     * Kontrak: `GET /api/v1/attendance/recap?start_date=2026-10-01&end_date=2026-10-31`
     * (fallback `?month&year`). Respons `{employee, filter, summary, rows}`
     * dengan kolom tabel `tanggal | scan_masuk | terlambat | scan_pulang | keterangan`.
     */
    public function recap(Request $request): JsonResponse
    {
        $employee = $this->getLinkedEmployee($request->user());

        if ($employee->isDosenLuar()) {
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => 'Pegawai dengan status kepegawaian Dosen Luar tidak mengikuti presensi pegawai.',
            ], 422);
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = Carbon::parse($request->input('start_date'))->startOfDay();
            $endDate = Carbon::parse($request->input('end_date'))->startOfDay();
            if ($endDate->lessThan($startDate)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
                    'errors' => [
                        'end_date' => ['Tanggal akhir tidak boleh lebih awal dari tanggal awal.'],
                    ],
                ], 422);
            }
        } else {
            $month = (int) $request->input('month', Carbon::now()->month);
            $year = (int) $request->input('year', Carbon::now()->year);

            $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();
        }

        $recap = $this->recapService->presentRecap($employee, $startDate, $endDate);

        return response()->json([
            'status' => 'success',
            'message' => 'Rekap presensi berhasil diambil',
            'data' => $recap,
        ]);
    }
}
