<?php

namespace App\Listeners\Simpeg;

use App\Events\Simpeg\IzinJamKerjaDisetujui;
use App\Models\Simpeg\PresensiPegawai;
use App\Models\Simpeg\PresensiPeriode;
use App\Services\AuditLogService;
use App\Services\Simpeg\IzinJamKerjaCoverageService;
use App\Services\Simpeg\PresensiBundleService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class SinkronisasiPresensiIzinJamKerja
{
    public function __construct(
        protected ?IzinJamKerjaCoverageService $izinCoverage = null
    ) {}

    /**
     * Handle the event.
     */
    public function handle(IzinJamKerjaDisetujui $event): void
    {
        $izin = $event->izinJamKerja->loadMissing(['jenisIzin', 'pegawai']);
        if ($izin->pegawai?->isDosenLuar()) {
            return;
        }
        $coverage = $this->izinCoverage ?? app(IzinJamKerjaCoverageService::class);
        $dateStr = Carbon::parse($izin->tanggal)->format('Y-m-d');
        $namaIzin = $izin->jenisIzin?->nama ?? 'Izin Jam Kerja';
        $kind = $coverage->classifyJenis($izin);
        $isExemptAttendance = $coverage->isExemptFromAppAttendance($izin);

        $disposisi = $isExemptAttendance
            ? "[Izin Resmi: {$namaIzin} ({$izin->jam_mulai} - {$izin->jam_selesai}) - Bebas Absen Aplikasi] Alasan: {$izin->alasan}"
            : "[Izin Resmi: {$namaIzin} ({$izin->jam_mulai} - {$izin->jam_selesai})] Alasan: {$izin->alasan}";

        try {
            $period = app(PresensiBundleService::class)->getPeriodForDate($dateStr);
            $periodeId = PresensiPeriode::where('bulan_tahun', $period['bulan_tahun'])->value('id');

            $presensi = PresensiPegawai::where('pegawai_id', $izin->pegawai_id)
                ->whereDate('tanggal', $dateStr)
                ->first();

            if ($presensi) {
                $existingCatatan = (string) ($presensi->catatan ?? '');
                $updatedCatatan = str_contains($existingCatatan, $disposisi)
                    ? $existingCatatan
                    : ($existingCatatan !== '' ? $existingCatatan . "\n" . $disposisi : $disposisi);

                $updatePayload = [
                    'catatan' => $updatedCatatan,
                    'is_approved_by_admin' => true,
                    'status' => 'approved',
                    'approved_by' => $izin->approved_by,
                    'approved_at' => now(),
                ];

                if (empty($presensi->presensi_periode_id) && $periodeId) {
                    $updatePayload['presensi_periode_id'] = $periodeId;
                }

                if ($isExemptAttendance) {
                    $hasScan = !empty($presensi->jam_masuk) || !empty($presensi->jam_keluar);
                    $updatePayload['status_kehadiran'] = $hasScan
                        ? PresensiPegawai::STATUS_HADIR
                        : PresensiPegawai::STATUS_DINAS;
                    $updatePayload['late_minutes'] = 0;
                    $updatePayload['early_leave_minutes'] = 0;
                    $updatePayload['notes'] = $updatedCatatan;
                } elseif (!empty($presensi->jam_masuk) || !empty($presensi->jam_keluar)) {
                    $updatePayload['status_kehadiran'] = PresensiPegawai::STATUS_HADIR;
                } elseif (empty($presensi->status_kehadiran) || $presensi->status_kehadiran === PresensiPegawai::STATUS_ALFA) {
                    $updatePayload['status_kehadiran'] = PresensiPegawai::STATUS_IZIN;
                }

                // Nol-kan keterlambatan bila izin datang terlambat / izin awal hari mencakup jam masuk aktual
                if (! $isExemptAttendance) {
                    $allowedUntil = $coverage->resolveArrivalAllowedUntil($izin, $dateStr);
                    if ($kind === IzinJamKerjaCoverageService::KIND_LATE_ARRIVAL || $allowedUntil !== null) {
                        if (empty($presensi->jam_masuk) || $allowedUntil === null) {
                            $updatePayload['late_minutes'] = 0;
                        } else {
                            $clockInAt = Carbon::parse($dateStr . ' ' . substr((string) $presensi->jam_masuk, 0, 8));
                            if ($clockInAt->lessThanOrEqualTo($allowedUntil)) {
                                $updatePayload['late_minutes'] = 0;
                            }
                        }
                    }

                    // Nol-kan pulang cepat bila izin pulang cepat / izin akhir hari mencakup jam pulang aktual
                    $allowedFrom = $coverage->resolveEarlyLeaveAllowedFrom($izin, $dateStr);
                    if ($kind === IzinJamKerjaCoverageService::KIND_EARLY_LEAVE || $allowedFrom !== null) {
                        if (empty($presensi->jam_keluar) || $allowedFrom === null) {
                            $updatePayload['early_leave_minutes'] = 0;
                        } else {
                            $clockOutAt = Carbon::parse($dateStr . ' ' . substr((string) $presensi->jam_keluar, 0, 8));
                            if ($clockOutAt->greaterThanOrEqualTo($allowedFrom)) {
                                $updatePayload['early_leave_minutes'] = 0;
                            }
                        }
                    }
                }

                $oldValues = $presensi->getOriginal();
                $presensi->fill($updatePayload);
                $presensi->save();
                $changes = $presensi->getChanges();

                if ($changes !== []) {
                    try {
                        AuditLogService::record(
                            module: 'simpeg',
                            action: 'update',
                            tableName: $presensi->getTable(),
                            recordId: (int) $presensi->id,
                            oldValues: $oldValues,
                            newValues: $changes,
                            actorId: $izin->approved_by ? (int) $izin->approved_by : null
                        );
                    } catch (\Throwable $auditError) {
                        Log::warning('Gagal mencatat audit log update presensi izin jam kerja: ' . $auditError->getMessage());
                    }
                }
            } else {
                // Buat rekaman presensi dispensasi awal
                $created = PresensiPegawai::create([
                    'presensi_periode_id' => $periodeId,
                    'pegawai_id' => $izin->pegawai_id,
                    'tanggal' => $dateStr,
                    'status_kehadiran' => $isExemptAttendance
                        ? PresensiPegawai::STATUS_DINAS
                        : PresensiPegawai::STATUS_IZIN,
                    'source' => PresensiPegawai::SOURCE_IZIN_JAM_KERJA,
                    'notes' => $disposisi,
                    'catatan' => $disposisi,
                    'late_minutes' => 0,
                    'early_leave_minutes' => 0,
                    'is_approved_by_admin' => true,
                    'status' => PresensiPegawai::STATUS_APPROVED,
                    'approved_by' => $izin->approved_by,
                    'approved_at' => now(),
                ]);

                try {
                    AuditLogService::record(
                        module: 'simpeg',
                        action: 'create',
                        tableName: $created->getTable(),
                        recordId: (int) $created->id,
                        oldValues: [],
                        newValues: $created->toArray(),
                        actorId: $izin->approved_by ? (int) $izin->approved_by : null
                    );
                } catch (\Throwable $auditError) {
                    Log::warning('Gagal mencatat audit log create presensi izin jam kerja: ' . $auditError->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::error("Gagal sinkronisasi izin jam kerja ke presensi untuk Pegawai ID {$izin->pegawai_id}: " . $e->getMessage());
        }
    }
}
