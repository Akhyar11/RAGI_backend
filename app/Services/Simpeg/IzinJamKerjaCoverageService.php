<?php

namespace App\Services\Simpeg;

use App\Models\Simpeg\IzinJamKerja;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class IzinJamKerjaCoverageService
{
    public const KIND_LATE_ARRIVAL = 'late_arrival';
    public const KIND_EARLY_LEAVE = 'early_leave';
    public const KIND_PARTIAL_LEAVE = 'partial_leave';

    /**
     * Cek apakah jenis izin membebaskan pegawai dari kewajiban absen melalui aplikasi.
     */
    public function isExemptFromAppAttendance(IzinJamKerja $izin): bool
    {
        return (bool) ($izin->jenisIzin?->is_exempt_app_attendance ?? false);
    }

    /**
     * Cari izin disetujui yang membebaskan pegawai dari kewajiban absen via aplikasi.
     *
     * @param Collection<int, IzinJamKerja> $approvedIzins
     */
    public function findExemptAttendanceIzin(Collection $approvedIzins): ?IzinJamKerja
    {
        foreach ($approvedIzins as $izin) {
            if ($this->isExemptFromAppAttendance($izin)) {
                return $izin;
            }
        }

        return null;
    }

    /**
     * Klasifikasikan tipe cakupan izin jam kerja dari master kode/nama dinamis.
     */
    public function classifyJenis(IzinJamKerja $izin): string
    {
        $kode = strtoupper(trim((string) ($izin->jenisIzin?->kode ?? '')));
        $nama = strtolower(trim((string) ($izin->jenisIzin?->nama ?? '')));

        if (
            str_contains($kode, 'TELAT')
            || str_contains($kode, 'TERLAMBAT')
            || str_contains($nama, 'terlambat')
            || str_contains($nama, 'telat')
        ) {
            return self::KIND_LATE_ARRIVAL;
        }

        if (
            str_contains($kode, 'PULANG')
            || str_contains($nama, 'pulang cepat')
            || str_contains($nama, 'pulang awal')
        ) {
            return self::KIND_EARLY_LEAVE;
        }

        return self::KIND_PARTIAL_LEAVE;
    }

    /**
     * Ambil seluruh izin jam kerja berstatus disetujui pada tanggal tertentu untuk pegawai.
     *
     * @return Collection<int, IzinJamKerja>
     */
    public function getApprovedForDate(int $pegawaiId, string $dateStr): Collection
    {
        return IzinJamKerja::with('jenisIzin')
            ->where('pegawai_id', $pegawaiId)
            ->where('status', 'disetujui')
            ->whereDate('tanggal', $dateStr)
            ->get();
    }

    /**
     * Ambil izin jam kerja berstatus disetujui dalam rentang tanggal, dikelompokkan per [pegawai_id][Y-m-d].
     *
     * @return array<int, array<string, Collection<int, IzinJamKerja>>>
     */
    public function getApprovedMapForRange(string $startDate, string $endDate, ?int $pegawaiId = null): array
    {
        $query = IzinJamKerja::with('jenisIzin')
            ->where('status', 'disetujui')
            ->whereBetween('tanggal', [$startDate, $endDate]);

        if ($pegawaiId !== null) {
            $query->where('pegawai_id', $pegawaiId);
        }

        $map = [];
        foreach ($query->get() as $izin) {
            $dStr = Carbon::parse($izin->tanggal)->toDateString();
            $pid = (int) $izin->pegawai_id;
            if (! isset($map[$pid][$dStr])) {
                $map[$pid][$dStr] = collect();
            }
            $map[$pid][$dStr]->push($izin);
        }

        return $map;
    }

    /**
     * Hitung batas akhir jam datang yang masih tertutup izin datang terlambat / izin parsial awal hari.
     */
    public function resolveArrivalAllowedUntil(IzinJamKerja $izin, string $dateStr, ?Carbon $scheduledStart = null): ?Carbon
    {
        $kind = $this->classifyJenis($izin);
        $jamMulai = $this->parseTimeOnDate($dateStr, $izin->jam_mulai);
        $jamSelesai = $this->parseTimeOnDate($dateStr, $izin->jam_selesai);

        if ($kind === self::KIND_EARLY_LEAVE) {
            return null;
        }

        if ($kind === self::KIND_PARTIAL_LEAVE && ! $this->isExemptFromAppAttendance($izin)) {
            // Izin keluar/dinas sementara hanya menutup keterlambatan awal hari bila dimulai di awal jam kerja
            $shiftStart = $scheduledStart ?? Carbon::parse("{$dateStr} 08:30:00");
            if (! $jamMulai || $jamMulai->greaterThan($shiftStart->copy()->addMinutes(30))) {
                return null;
            }
        }

        $candidate = $jamSelesai ?? $jamMulai;
        if (! $candidate) {
            return null;
        }

        if ($jamMulai && $jamMulai->greaterThan($candidate)) {
            $candidate = $jamMulai;
        }

        // Beri toleransi detik penuh pada menit selesai (mis. 11:00 mencakup 11:00:59)
        return $candidate->copy()->second(59);
    }

    /**
     * Cari izin disetujui paling relevan yang membolehkan batas keterlambatan masuk hingga jam tertentu.
     *
     * @param Collection<int, IzinJamKerja> $approvedIzins
     */
    public function getLatestArrivalDeadline(Collection $approvedIzins, string $dateStr, ?Carbon $scheduledStart = null): ?Carbon
    {
        $latest = null;
        foreach ($approvedIzins as $izin) {
            $until = $this->resolveArrivalAllowedUntil($izin, $dateStr, $scheduledStart);
            if ($until && ($latest === null || $until->greaterThan($latest))) {
                $latest = $until;
            }
        }

        return $latest;
    }

    /**
     * Cari izin disetujui yang memaafkan waktu clock-in pada tanggal terkait.
     *
     * @param Collection<int, IzinJamKerja> $approvedIzins
     */
    public function findMatchingArrivalIzin(
        Collection $approvedIzins,
        string $dateStr,
        Carbon $clockInTime,
        ?Carbon $scheduledStart = null
    ): ?IzinJamKerja {
        foreach ($approvedIzins as $izin) {
            $allowedUntil = $this->resolveArrivalAllowedUntil($izin, $dateStr, $scheduledStart);
            if ($allowedUntil && $clockInTime->lessThanOrEqualTo($allowedUntil)) {
                return $izin;
            }
        }

        return null;
    }

    /**
     * Hitung batas awal jam pulang yang diizinkan oleh Izin Pulang Cepat / izin parsial akhir hari.
     */
    public function resolveEarlyLeaveAllowedFrom(IzinJamKerja $izin, string $dateStr): ?Carbon
    {
        $kind = $this->classifyJenis($izin);
        if ($kind === self::KIND_LATE_ARRIVAL) {
            return null;
        }

        $jamMulai = $this->parseTimeOnDate($dateStr, $izin->jam_mulai);
        $jamSelesai = $this->parseTimeOnDate($dateStr, $izin->jam_selesai);

        if ($kind === self::KIND_PARTIAL_LEAVE && ! $this->isExemptFromAppAttendance($izin)) {
            $minEnd = Carbon::parse("{$dateStr} 15:30:00");
            if (! $jamSelesai || $jamSelesai->lessThan($minEnd)) {
                return null;
            }
        }

        $candidate = $jamMulai ?? $jamSelesai;
        if (! $candidate) {
            return null;
        }

        return $candidate->copy()->second(0);
    }

    /**
     * Cari izin disetujui yang memaafkan waktu clock-out lebih awal pada tanggal terkait.
     *
     * @param Collection<int, IzinJamKerja> $approvedIzins
     */
    public function findMatchingEarlyLeaveIzin(
        Collection $approvedIzins,
        string $dateStr,
        Carbon $clockOutTime
    ): ?IzinJamKerja {
        foreach ($approvedIzins as $izin) {
            $allowedFrom = $this->resolveEarlyLeaveAllowedFrom($izin, $dateStr);
            if ($allowedFrom && $clockOutTime->greaterThanOrEqualTo($allowedFrom)) {
                return $izin;
            }
        }

        return null;
    }

    protected function parseTimeOnDate(string $dateStr, ?string $time): ?Carbon
    {
        $clean = trim((string) $time);
        if ($clean === '') {
            return null;
        }

        try {
            return Carbon::parse("{$dateStr} {$clean}");
        } catch (\Throwable) {
            return null;
        }
    }
}
