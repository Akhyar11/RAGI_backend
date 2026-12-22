<?php

namespace App\Services\Simpeg;

use App\Models\NationalHoliday;
use App\Models\Simpeg\PengajuanCuti;
use App\Models\Simpeg\PresensiPegawai;
use App\Models\Simpeg\PresensiPeriode;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * Layanan sinkronisasi Pengajuan Cuti / Izin Tidak Masuk ke presensi harian
 * (simpeg_presensi_pegawai) serta pemetaan rentang tanggal cuti disetujui.
 */
class CutiPresensiSyncService
{
    public function __construct(
        protected ?PresensiBundleService $bundleService = null
    ) {}

    protected function bundleService(): PresensiBundleService
    {
        return $this->bundleService ?? app(PresensiBundleService::class);
    }

    /**
     * Tentukan status_kehadiran presensi harian ('sakit' atau 'izin') berdasarkan jenis cuti/izin.
     */
    public function resolveStatusKehadiran(PengajuanCuti $cuti): string
    {
        $cuti->loadMissing('masterJenisCuti');

        $kode = strtoupper((string) ($cuti->masterJenisCuti?->kode ?? ''));
        $nama = strtolower((string) ($cuti->masterJenisCuti?->nama ?? ''));
        $legacyJenis = strtolower((string) ($cuti->jenis_cuti ?? ''));

        if (
            $legacyJenis === 'sakit'
            || str_contains($kode, 'SAKIT')
            || str_contains($nama, 'sakit')
        ) {
            return 'sakit';
        }

        return 'izin';
    }

    /**
     * Format label & catatan presensi untuk pengajuan cuti/izin yang disetujui.
     */
    public function buildCatatan(PengajuanCuti $cuti): string
    {
        $cuti->loadMissing('masterJenisCuti');

        $label = $cuti->masterJenisCuti?->nama ?: $this->legacyLabel((string) ($cuti->jenis_cuti ?? 'izin'));
        $alasan = trim((string) ($cuti->alasan ?? ''));

        return $alasan !== ''
            ? "[{$label} Disetujui] {$alasan}"
            : "[{$label} Disetujui]";
    }

    /**
     * Sinkronisasikan pengajuan cuti/izin tidak masuk ke tabel simpeg_presensi_pegawai.
     */
    public function sync(PengajuanCuti $cuti): void
    {
        $cuti->loadMissing(['masterJenisCuti', 'pegawai.shiftTemplate.days']);

        if (! $cuti->tanggal_mulai || ! $cuti->tanggal_selesai || ! $cuti->pegawai_id) {
            return;
        }

        if ($cuti->pegawai?->isDosenLuar()) {
            return;
        }

        $start = Carbon::parse($cuti->tanggal_mulai)->startOfDay();
        $end = Carbon::parse($cuti->tanggal_selesai)->startOfDay();
        if ($end->lessThan($start)) {
            return;
        }

        if ($cuti->status_approval !== 'approved') {
            $this->cleanupRemovedApproval($cuti, $start, $end);

            return;
        }

        $targetStatus = $this->resolveStatusKehadiran($cuti);
        $catatan = $this->buildCatatan($cuti);

        $holidays = NationalHoliday::whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->pluck('holiday_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip()
            ->all();

        $periodeCache = [];

        foreach (CarbonPeriod::create($start, $end) as $day) {
            $dateStr = $day->toDateString();
            $schedule = $cuti->pegawai?->shiftTemplate?->getScheduleForDay($day->dayOfWeek);
            $appliesHoliday = $schedule ? $schedule->appliesNationalHolidays() : true;
            $isHoliday = $day->dayOfWeek === Carbon::SUNDAY
                || ($appliesHoliday && isset($holidays[$dateStr]))
                || ($schedule && $schedule->is_day_off);

            $existing = PresensiPegawai::where('pegawai_id', $cuti->pegawai_id)
                ->whereDate('tanggal', $dateStr)
                ->first();

            if ($isHoliday && ! $existing) {
                continue;
            }

            $periodeId = $this->resolvePeriodeId($dateStr, $periodeCache);

            if (! $existing) {
                PresensiPegawai::create([
                    'presensi_periode_id' => $periodeId,
                    'pegawai_id' => $cuti->pegawai_id,
                    'tanggal' => $dateStr,
                    'status_kehadiran' => $targetStatus,
                    'status' => 'approved',
                    'catatan' => $catatan,
                    'notes' => $catatan,
                    'is_approved_by_admin' => true,
                    'approved_by' => $cuti->approved_by,
                    'approved_at' => now(),
                    'source' => 'cuti_system',
                ]);

                continue;
            }

            // Jangan menimpa data scan biometrik aktual atau koreksi manual admin
            $hasScan = ! empty($existing->jam_masuk) || ! empty($existing->jam_keluar);
            if ($hasScan || $existing->source === 'koreksi_admin') {
                continue;
            }

            if (in_array($existing->status_kehadiran, ['alfa', 'izin', 'sakit'], true)
                || in_array($existing->source, ['system_cutoff', 'cuti_system'], true)) {
                $existing->update([
                    'presensi_periode_id' => $existing->presensi_periode_id ?: $periodeId,
                    'status_kehadiran' => $targetStatus,
                    'status' => 'approved',
                    'catatan' => $catatan,
                    'notes' => $catatan,
                    'is_approved_by_admin' => true,
                    'approved_by' => $cuti->approved_by,
                    'approved_at' => now(),
                    'source' => 'cuti_system',
                ]);
            }
        }
    }

    /**
     * Petakan cuti/izin tidak masuk berstatus approved per [pegawai_id][Y-m-d].
     *
     * @param  array<int, int>|null  $pegawaiIds
     * @return array<int, array<string, array{cuti_id: int, status_kehadiran: string, label: string, catatan: string, approved_by: ?int}>>
     */
    public function getApprovedMapForRange(string $startDate, string $endDate, ?array $pegawaiIds = null): array
    {
        $query = PengajuanCuti::with('masterJenisCuti')
            ->where('status_approval', 'approved')
            ->whereDate('tanggal_mulai', '<=', $endDate)
            ->whereDate('tanggal_selesai', '>=', $startDate);

        if ($pegawaiIds !== null) {
            if ($pegawaiIds === []) {
                return [];
            }
            $query->whereIn('pegawai_id', $pegawaiIds);
        }

        $rangeStart = Carbon::parse($startDate)->startOfDay();
        $rangeEnd = Carbon::parse($endDate)->startOfDay();

        $map = [];
        foreach ($query->get() as $cuti) {
            try {
                $from = Carbon::parse($cuti->tanggal_mulai)->startOfDay();
                $to = Carbon::parse($cuti->tanggal_selesai)->startOfDay();
            } catch (\Throwable) {
                continue;
            }

            $effStart = $from->greaterThan($rangeStart) ? $from : $rangeStart;
            $effEnd = $to->lessThan($rangeEnd) ? $to : $rangeEnd;
            if ($effEnd->lessThan($effStart)) {
                continue;
            }

            $statusKehadiran = $this->resolveStatusKehadiran($cuti);
            $label = $cuti->masterJenisCuti?->nama ?: $this->legacyLabel((string) ($cuti->jenis_cuti ?? 'izin'));
            $catatan = $this->buildCatatan($cuti);

            foreach (CarbonPeriod::create($effStart, $effEnd) as $day) {
                $dStr = $day->toDateString();
                $map[(int) $cuti->pegawai_id][$dStr] ??= [
                    'cuti_id' => (int) $cuti->id,
                    'status_kehadiran' => $statusKehadiran,
                    'label' => $label,
                    'catatan' => $catatan,
                    'approved_by' => $cuti->approved_by ? (int) $cuti->approved_by : null,
                ];
            }
        }

        return $map;
    }

    /**
     * Ambil pengajuan cuti/izin tidak masuk disetujui untuk satu pegawai pada satu tanggal.
     *
     * @return array{cuti_id: int, status_kehadiran: string, label: string, catatan: string, approved_by: ?int}|null
     */
    public function findApprovedForDate(int $pegawaiId, string $dateStr): ?array
    {
        return $this->getApprovedMapForRange($dateStr, $dateStr, [$pegawaiId])[$pegawaiId][$dateStr] ?? null;
    }

    private function cleanupRemovedApproval(PengajuanCuti $cuti, Carbon $start, Carbon $end): void
    {
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $dateStr = $day->toDateString();

            // Jangan hapus bila masih ada pengajuan cuti disetujui lain di tanggal yang sama
            $otherApproved = PengajuanCuti::where('pegawai_id', $cuti->pegawai_id)
                ->where('id', '!=', $cuti->id)
                ->where('status_approval', 'approved')
                ->whereDate('tanggal_mulai', '<=', $dateStr)
                ->whereDate('tanggal_selesai', '>=', $dateStr)
                ->exists();

            if ($otherApproved) {
                continue;
            }

            PresensiPegawai::where('pegawai_id', $cuti->pegawai_id)
                ->whereDate('tanggal', $dateStr)
                ->where('source', 'cuti_system')
                ->whereNull('jam_masuk')
                ->whereNull('jam_keluar')
                ->delete();
        }
    }

    /**
     * @param  array<string, ?int>  $cache
     */
    private function resolvePeriodeId(string $dateStr, array &$cache): ?int
    {
        $period = $this->bundleService()->getPeriodForDate($dateStr);
        $bulanTahun = $period['bulan_tahun'];

        if (! array_key_exists($bulanTahun, $cache)) {
            $cache[$bulanTahun] = PresensiPeriode::where('bulan_tahun', $bulanTahun)->value('id');
        }

        return $cache[$bulanTahun] ? (int) $cache[$bulanTahun] : null;
    }

    private function legacyLabel(string $jenisCuti): string
    {
        return match ($jenisCuti) {
            'tahunan' => 'Cuti Tahunan',
            'sakit' => 'Izin Sakit',
            'melahirkan' => 'Cuti Melahirkan',
            'alasan_penting' => 'Izin Alasan Penting',
            'besar' => 'Cuti Besar',
            default => ucfirst(str_replace('_', ' ', $jenisCuti)),
        };
    }
}
