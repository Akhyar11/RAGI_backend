<?php

namespace App\Services\Simpeg;

use App\Models\Arsip\SuratMasuk;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DisposisiCoverageService
{
    public const DEFAULT_TRANSITION_BUFFER_MINUTES = 30;
    public const DEFAULT_NO_END_DURATION_MINUTES = 120;

    /**
     * Ambil seluruh disposisi aktif pegawai pada tanggal acara tertentu yang memiliki jam mulai.
     *
     * @return Collection<int, SuratMasuk>
     */
    public function getActiveForDate(int $pegawaiId, string $dateStr): Collection
    {
        return SuratMasuk::query()
            ->whereDisposisiPegawai($pegawaiId)
            ->where('status_disposisi', '!=', SuratMasuk::STATUS_BELUM_DISPOSISI)
            ->whereDate('tanggal_acara', $dateStr)
            ->whereNotNull('jam_mulai_acara')
            ->get();
    }

    /**
     * Ambil disposisi aktif dalam rentang tanggal acara, dikelompokkan per [pegawai_id][Y-m-d].
     *
     * @param array<int, int>|null $pegawaiIds
     * @return array<int, array<string, Collection<int, SuratMasuk>>>
     */
    public function getActiveMapForRange(string $startDate, string $endDate, ?array $pegawaiIds = null): array
    {
        $query = SuratMasuk::query()
            ->with('disposisiPegawais:id')
            ->where(function ($q) {
                $q->whereNotNull('disposisi_pegawai_id')
                    ->orWhereHas('disposisiPegawais');
            })
            ->where('status_disposisi', '!=', SuratMasuk::STATUS_BELUM_DISPOSISI)
            ->whereNotNull('tanggal_acara')
            ->whereNotNull('jam_mulai_acara')
            ->whereBetween('tanggal_acara', [$startDate, $endDate]);

        if ($pegawaiIds !== null && $pegawaiIds !== []) {
            $query->where(function ($q) use ($pegawaiIds) {
                $q->whereIn('disposisi_pegawai_id', $pegawaiIds)
                    ->orWhereHas('disposisiPegawais', fn ($pq) => $pq->whereIn('simpeg_pegawai.id', $pegawaiIds));
            });
        }

        $map = [];
        foreach ($query->get() as $surat) {
            $dStr = Carbon::parse($surat->tanggal_acara)->toDateString();
            foreach ($surat->disposisi_pegawai_ids as $pid) {
                if ($pegawaiIds !== null && $pegawaiIds !== [] && ! in_array($pid, $pegawaiIds, true)) {
                    continue;
                }
                if (! isset($map[$pid][$dStr])) {
                    $map[$pid][$dStr] = collect();
                }
                $map[$pid][$dStr]->push($surat);
            }
        }

        return $map;
    }

    /**
     * Hitung batas akhir jam datang yang ditoleransi karena disposisi acara lebih awal / bertepatan jam masuk.
     */
    public function resolveArrivalAllowedUntil(SuratMasuk $surat, string $dateStr, ?Carbon $scheduledStart = null): ?Carbon
    {
        $jamMulai = $this->parseTimeOnDate($dateStr, $surat->jam_mulai_acara);
        if (! $jamMulai) {
            return null;
        }

        $shiftStart = $scheduledStart ?? Carbon::parse("{$dateStr} 08:00:00");
        $morningCutoff = Carbon::parse("{$dateStr} 12:00:00");

        // Disposisi memberi kelonggaran absen masuk bila acara dimulai lebih awal,
        // pas jam masuk (<= shiftStart + 60 menit), atau di pagi hari (<= 12:00).
        $affectsArrival = $jamMulai->lessThanOrEqualTo($shiftStart->copy()->addMinutes(60))
            || $jamMulai->lessThanOrEqualTo($morningCutoff);

        if (! $affectsArrival) {
            return null;
        }

        $jamSelesai = $this->parseTimeOnDate($dateStr, $surat->jam_selesai_acara);
        if ($jamSelesai && $jamSelesai->greaterThanOrEqualTo($jamMulai)) {
            return $jamSelesai->copy()
                ->addMinutes(self::DEFAULT_TRANSITION_BUFFER_MINUTES)
                ->second(59);
        }

        return $jamMulai->copy()
            ->addMinutes(self::DEFAULT_NO_END_DURATION_MINUTES)
            ->second(59);
    }

    /**
     * Ambil batas waktu datang paling akhir dari seluruh disposisi aktif pada tanggal terkait.
     *
     * @param Collection<int, SuratMasuk> $disposisis
     */
    public function getLatestArrivalDeadline(Collection $disposisis, string $dateStr, ?Carbon $scheduledStart = null): ?Carbon
    {
        $latest = null;
        foreach ($disposisis as $surat) {
            $until = $this->resolveArrivalAllowedUntil($surat, $dateStr, $scheduledStart);
            if ($until && ($latest === null || $until->greaterThan($latest))) {
                $latest = $until;
            }
        }

        return $latest;
    }

    /**
     * Cari disposisi aktif yang memberikan kelonggaran untuk waktu clock-in tertentu.
     *
     * @param Collection<int, SuratMasuk> $disposisis
     */
    public function findMatchingArrivalDisposisi(
        Collection $disposisis,
        string $dateStr,
        Carbon $clockInTime,
        ?Carbon $scheduledStart = null
    ): ?SuratMasuk {
        foreach ($disposisis as $surat) {
            $allowedUntil = $this->resolveArrivalAllowedUntil($surat, $dateStr, $scheduledStart);
            if ($allowedUntil && $clockInTime->lessThanOrEqualTo($allowedUntil)) {
                return $surat;
            }
        }

        return null;
    }

    protected function parseTimeOnDate(string $dateStr, ?string $timeStr): ?Carbon
    {
        if (empty($timeStr)) {
            return null;
        }

        $clean = trim($timeStr);
        if (strlen($clean) === 5) {
            $clean .= ':00';
        }

        try {
            return Carbon::parse("{$dateStr} {$clean}");
        } catch (\Throwable) {
            return null;
        }
    }
}
