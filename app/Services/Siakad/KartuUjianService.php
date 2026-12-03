<?php

namespace App\Services\Siakad;

use App\Models\Lms\LmsSetting;
use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\KartuUjianToken;
use App\Models\Siakad\Krs;
use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\DispensasiTagihan;
use App\Models\Sikeu\TagihanMahasiswa;
use Illuminate\Support\Str;

class KartuUjianService
{
    /**
     * Syarat kartu ujian = lunas SIKEU atau dispensasi approved dengan izin KRS
     * (aturan yang sama dengan gate KRS agar konsisten).
     */
    public function assertKeuanganLunas(Mahasiswa $mhs): void
    {
        $hasUnpaidBills = TagihanMahasiswa::where('mahasiswa_id', $mhs->id)
            ->whereIn('status', ['belum_bayar', 'sebagian'])
            ->exists();
        if (!$hasUnpaidBills) {
            return;
        }
        $hasApprovedDispensasi = DispensasiTagihan::berlakuUntukKrs()
            ->where('mahasiswa_id', $mhs->id)
            ->whereHas('tagihan', fn($q) => $q->whereIn('status', ['belum_bayar', 'sebagian', 'dispensasi']))
            ->exists();
        if (!$hasApprovedDispensasi) {
            abort(response()->json([
                'status' => 'error',
                'message' => 'Kartu ujian tidak dapat dicetak karena Anda memiliki tagihan SIKEU yang belum diselesaikan. Silakan lunasi tagihan atau ajukan dispensasi keuangan.',
            ], 422));
        }
    }

    public function isKeuanganLunas(Mahasiswa $mhs): bool
    {
        try {
            $this->assertKeuanganLunas($mhs);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Evaluasi persentase kehadiran mahasiswa pada seluruh kelas KRS periode akademik terkait.
     *
     * @return array<int, array<string, mixed>>
     */
    public function evaluasiKehadiranUjian(Mahasiswa $mhs, int $tahunAkademikId): array
    {
        $krs = Krs::with([
            'krsDetails.kelas.mataKuliah:id,kode_mk,nama',
            'krsDetails.kelas.lmsSetting',
            'krsDetails.kelas.pertemuans:id,kelas_id,pertemuan_ke',
        ])
            ->where('mahasiswa_id', $mhs->id)
            ->where('tahun_akademik_id', $tahunAkademikId)
            ->whereIn('status', LmsService::VALID_KRS_STATUSES)
            ->first();

        if (!$krs) {
            return [];
        }

        $hasil = [];
        foreach ($krs->krsDetails->unique('kelas_id') as $detail) {
            $kelas = $detail->kelas;
            if (!$kelas) {
                continue;
            }

            $totalPertemuan = $kelas->pertemuans->count();
            $minPersen = (float) ($kelas->lmsSetting?->batas_min_hadir_persen ?? 75);

            if ($totalPertemuan === 0) {
                $hasil[] = [
                    'kelas_id' => (int) $kelas->id,
                    'kode_kelas' => $kelas->kode_kelas,
                    'nama_mk' => $kelas->mataKuliah?->nama ?? $kelas->nama_kelas,
                    'hadir' => 0,
                    'total_pertemuan' => 0,
                    'persen_kehadiran' => 100.0,
                    'batas_min_persen' => $minPersen,
                    'memenuhi_syarat' => true,
                ];
                continue;
            }

            $hadir = AbsensiMahasiswa::query()
                ->whereIn('pertemuan_id', $kelas->pertemuans->pluck('id'))
                ->where('mahasiswa_id', $mhs->id)
                ->where('is_submitted', true)
                ->where('status', AbsensiMahasiswa::STATUS_HADIR)
                ->count();

            $persen = round(($hadir / $totalPertemuan) * 100, 1);

            $hasil[] = [
                'kelas_id' => (int) $kelas->id,
                'kode_kelas' => $kelas->kode_kelas,
                'nama_mk' => $kelas->mataKuliah?->nama ?? $kelas->nama_kelas,
                'hadir' => $hadir,
                'total_pertemuan' => $totalPertemuan,
                'persen_kehadiran' => $persen,
                'batas_min_persen' => $minPersen,
                'memenuhi_syarat' => $persen >= $minPersen,
            ];
        }

        return $hasil;
    }

    /**
     * Tolak cetak kartu ujian apabila gate kehadiran aktif dan ada MK di bawah batas minimal.
     */
    public function assertPresensiMemenuhiSyarat(Mahasiswa $mhs, int $tahunAkademikId): void
    {
        $gateAktif = (bool) (app(LmsModuleSettingService::class)->all()[LmsSetting::KEY_GATE_KARTU_UJIAN_PRESENSI] ?? false);
        if (!$gateAktif) {
            return;
        }

        $evaluasi = $this->evaluasiKehadiranUjian($mhs, $tahunAkademikId);
        $gagal = collect($evaluasi)->filter(fn (array $item) => !$item['memenuhi_syarat'])->values();

        if ($gagal->isNotEmpty()) {
            $ringkas = $gagal
                ->map(fn (array $item) => "{$item['nama_mk']} ({$item['persen_kehadiran']}% < {$item['batas_min_persen']}%)")
                ->implode(', ');

            abort(response()->json([
                'status' => 'error',
                'message' => "Kartu ujian tidak dapat dicetak karena kehadiran belum memenuhi syarat minimal: {$ringkas}.",
                'errors' => [
                    'presensi' => $gagal->all(),
                ],
            ], 422));
        }
    }

    /**
     * Terbitkan (atau segarkan) token kartu ujian. Mencetak ulang akan
     * memperbarui tanggal cetak + metadata perangkat.
     */
    public function terbitkan(Mahasiswa $mhs, int $tahunAkademikId, string $tipeUjian, ?string $ip = null, ?string $userAgent = null): KartuUjianToken
    {
        if (!\App\Models\Siakad\MahasiswaStatus::isActive($mhs->status)) {
            abort(response()->json([
                'status' => 'error',
                'message' => "Kartu ujian ditolak. Status akademik '{$mhs->status}'.",
            ], 422));
        }
        $this->assertKeuanganLunas($mhs);
        $this->assertPresensiMemenuhiSyarat($mhs, $tahunAkademikId);

        return KartuUjianToken::updateOrCreate(
            ['mahasiswa_id' => $mhs->id, 'tahun_akademik_id' => $tahunAkademikId, 'tipe_ujian' => $tipeUjian],
            ['token' => Str::random(48), 'tanggal_cetak' => now(), 'ip' => $ip, 'user_agent' => $userAgent ? substr($userAgent, 0, 255) : null, 'is_active' => true]
        );
    }
}
