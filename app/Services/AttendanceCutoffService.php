<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\NationalHoliday;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PresensiPegawai;
use App\Services\Simpeg\CutiPresensiSyncService;
use App\Services\Simpeg\IzinJamKerjaCoverageService;
use App\Services\Simpeg\PresensiBundleService;
use App\Models\Simpeg\PresensiPeriode;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AttendanceCutoffService
{
    /**
     * Jalankan proses cut-off harian untuk menandai pegawai yang tidak hadir
     * dan tidak memiliki keterangan perizinan resmi sebagai Alfa.
     *
     * @param string|null $date
     * @param int|null $unitKerjaId
     * @return array
     */
    public function runDailyCutoff(?string $date = null, ?int $unitKerjaId = null): array
    {
        $targetDate = $date ? Carbon::parse($date) : Carbon::today();
        $dateStr = $targetDate->toDateString();
        $dayOfWeek = $targetDate->dayOfWeek;

        $isNationalHoliday = NationalHoliday::isHoliday($targetDate);

        $query = Pegawai::with(['shiftTemplate.days', 'unitKerja'])
            ->excludeDosenLuar()
            ->excludeMagang()
            ->where(function ($q) {
                $q->where('status', 'aktif')
                  ->orWhere('is_active', true);
            });

        if ($unitKerjaId) {
            $query->where('unit_kerja_id', $unitKerjaId);
        }

        $employees = $query->get();

        $evaluated = 0;
        $markedAlfa = [];

        foreach ($employees as $employee) {
            $evaluated++;

            $schedule = $employee->shiftTemplate?->getScheduleForDay($dayOfWeek);

            // Jika tidak ada jadwal atau merupakan hari libur reguler shift karyawan
            if (!$schedule || $schedule->is_day_off) {
                continue;
            }

            // Jika hari ini libur nasional dan shift karyawan mematuhi libur nasional
            $appliesHoliday = $schedule->appliesNationalHolidays();
            if ($isNationalHoliday && $appliesHoliday) {
                continue;
            }

            // Shift lintas hari (misal 22:00-06:00) yang belum selesai jangan
            // ditandai Alfa — beri kesempatan clock-in susulan / clock-out pagi.
            if ($schedule->isOvernight()) {
                $scheduledEnd = $schedule->getScheduledEndForDate($dateStr);
                if (Carbon::now()->lessThan($scheduledEnd)) {
                    continue;
                }
            }

            // Cek rekaman presensi pada hari tersebut
            $existing = Attendance::where('pegawai_id', $employee->id)
                ->whereDate('tanggal', $dateStr)
                ->first();

            // Jika sudah ada clock in atau sudah ada status sah (hadir, terlambat, izin, sakit, dinas, dsb.)
            if ($existing) {
                if (
                    $existing->clock_in
                    || in_array($existing->status, PresensiPegawai::VALID_ATTENDANCE_STATUSES, true)
                    || ($existing->status === PresensiPegawai::STATUS_APPROVED && in_array($existing->status_kehadiran, PresensiPegawai::APPROVED_EXEMPT_STATUSES, true))
                ) {
                    continue;
                }
                if ($existing->status === PresensiPegawai::STATUS_ALFA) {
                    // Sudah ditandai alfa sebelumnya
                    continue;
                }
            }

            // Jangan tandai alfa bila pegawai memiliki izin jam kerja disetujui yang membebaskan absen aplikasi
            $izinCoverage = app(IzinJamKerjaCoverageService::class);
            $exemptIzin = $izinCoverage->findExemptAttendanceIzin(
                $izinCoverage->getApprovedForDate($employee->id, $dateStr)
            );
            if ($exemptIzin !== null) {
                $namaIzin = $exemptIzin->jenisIzin?->nama ?? 'Izin Jam Kerja';
                $disposisi = "[Izin Resmi: {$namaIzin} ({$exemptIzin->jam_mulai} - {$exemptIzin->jam_selesai}) - Bebas Absen Aplikasi] Alasan: {$exemptIzin->alasan}";
                $period = app(PresensiBundleService::class)->getPeriodForDate($dateStr);
                $periodeId = PresensiPeriode::where('bulan_tahun', $period['bulan_tahun'])->value('id');

                $existingPresensi = PresensiPegawai::where('pegawai_id', $employee->id)
                    ->whereDate('tanggal', $dateStr)
                    ->first();

                $payload = [
                    'presensi_periode_id' => $periodeId,
                    'status_kehadiran' => PresensiPegawai::STATUS_DINAS,
                    'status' => PresensiPegawai::STATUS_APPROVED,
                    'source' => PresensiPegawai::SOURCE_IZIN_JAM_KERJA,
                    'notes' => $disposisi,
                    'catatan' => $disposisi,
                    'late_minutes' => 0,
                    'early_leave_minutes' => 0,
                    'is_approved_by_admin' => true,
                    'approved_by' => $exemptIzin->approved_by,
                    'approved_at' => $exemptIzin->approved_at ?? now(),
                ];

                if ($existingPresensi) {
                    $oldValues = $existingPresensi->getOriginal();
                    $existingPresensi->fill($payload);
                    $existingPresensi->save();
                    $changes = $existingPresensi->getChanges();
                    $auditAction = 'update';
                    $auditRecord = $existingPresensi;
                    $auditNewValues = $changes;
                } else {
                    $oldValues = [];
                    $auditRecord = PresensiPegawai::create(array_merge([
                        'pegawai_id' => $employee->id,
                        'tanggal' => $dateStr,
                    ], $payload));
                    $auditAction = 'create';
                    $auditNewValues = $auditRecord->toArray();
                }

                if ($auditNewValues !== []) {
                    try {
                        AuditLogService::record(
                            module: 'simpeg',
                            action: $auditAction,
                            tableName: $auditRecord->getTable(),
                            recordId: (int) $auditRecord->id,
                            oldValues: $oldValues,
                            newValues: $auditNewValues,
                            actorId: $exemptIzin->approved_by ? (int) $exemptIzin->approved_by : null
                        );
                    } catch (\Throwable $auditError) {
                        Log::warning('Gagal mencatat audit log cutoff izin bebas absen: ' . $auditError->getMessage());
                    }
                }

                continue;
            }

            // Jangan tandai alfa bila pegawai memiliki pengajuan cuti/izin tidak masuk yang sudah disetujui
            $approvedCuti = app(CutiPresensiSyncService::class)->findApprovedForDate($employee->id, $dateStr);
            if ($approvedCuti !== null) {
                PresensiPegawai::updateOrCreate(
                    [
                        'pegawai_id' => $employee->id,
                        'tanggal' => $dateStr,
                    ],
                    [
                        'status_kehadiran' => $approvedCuti['status_kehadiran'],
                        'status' => 'approved',
                        'source' => 'cuti_system',
                        'notes' => $approvedCuti['catatan'],
                        'catatan' => $approvedCuti['catatan'],
                        'is_approved_by_admin' => true,
                        'approved_by' => $approvedCuti['approved_by'],
                        'approved_at' => now(),
                    ]
                );

                continue;
            }

            // Tandai sebagai alfa
            $record = $existing ?? new Attendance([
                'pegawai_id' => $employee->id,
                'tanggal' => $dateStr,
            ]);

            $record->status = 'alfa';
            $record->status_kehadiran = 'alfa';
            $record->source = 'system_cutoff';
            $record->notes = 'Otomatis Cut-off Harian: Tidak Hadir / Alpha tanpa keterangan (Jadwal masuk: ' . ($schedule->start_time ?? '08:00') . ')';
            $record->is_approved_by_admin = true;
            $record->save();

            $markedAlfa[] = [
                'pegawai_id' => $employee->id,
                'nip' => $employee->nip,
                'nama' => $employee->nama_lengkap,
                'unit_kerja' => $employee->unitKerja?->nama,
                'shift' => $employee->shiftTemplate?->name,
                'scheduled_start' => $schedule->start_time,
            ];
        }

        return [
            'date' => $dateStr,
            'is_national_holiday' => (bool)$isNationalHoliday,
            'total_evaluated' => $evaluated,
            'total_marked_alfa' => count($markedAlfa),
            'marked_alfa_employees' => $markedAlfa,
        ];
    }
}
