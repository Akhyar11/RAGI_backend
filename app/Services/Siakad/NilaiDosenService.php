<?php

namespace App\Services\Siakad;

use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\KetercapaianCpmkMahasiswa;
use App\Models\Siakad\KomponenPenilaian;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\NilaiKomponenMahasiswa;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\Rps;
use App\Models\Siakad\SubCpmk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian kelas dosen mengikuti halaman nilai OBE: satu kolom per aktivitas mingguan RPS.
 * Sel kosong berarti belum dinilai (tidak disimpan); nilai akhir = jumlah nilai x bobot.
 */
class NilaiDosenService
{
    /** Ambang lulus CPMK pada OBE: 41% dari bobot CPMK. */
    private const AMBANG_LULUS_CPMK = 41.0;

    /** Ambang ketercapaian CPMK yang dipakai grafik capaian RAGI. */
    private const AMBANG_KETERCAPAIAN = 65.0;

    public function __construct(
        private NilaiKomponenSyncService $konversi,
        private SiakadAkademikService $akademik,
    ) {}

    /**
     * Kelas yang boleh dinilai: semua kelas bagi koordinator/pengelola,
     * hanya kelas penugasannya bagi dosen anggota.
     *
     * @return int[]
     */
    public function kelasBoleh(DistribusiMengajar $distribusi, ?int $dosenId, bool $pengelola): array
    {
        $details = collect($distribusi->dosen_anggota_details ?? []);
        $semua = collect($distribusi->kelas_ids ?? [])
            ->merge($details->pluck('kelas_ids')->flatten())
            ->map(fn ($v) => (int) $v)->filter()->unique()->values();

        // Anggota tim RPS (tahun ajaran yang sama) boleh menilai semua kelas mata kuliah tersebut.
        if ($pengelola || ($dosenId && ((int) $distribusi->dosen_koordinator_id === $dosenId || $this->anggotaTimRps($distribusi, $dosenId)))) {
            return $semua->all();
        }

        return $details->filter(fn ($d) => (int) ($d['dosen_id'] ?? 0) === $dosenId)
            ->pluck('kelas_ids')->flatten()
            ->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();
    }

    private function anggotaTimRps(DistribusiMengajar $distribusi, int $dosenId): bool
    {
        $anggota = $this->rps($distribusi)?->dosen_anggota_ids ?? [];

        return in_array($dosenId, array_map('intval', $anggota), true);
    }

    public function peserta(DistribusiMengajar $distribusi, int $kelasId): Collection
    {
        return KrsDetail::with(['krs.mahasiswa', 'nilai'])
            ->where('mata_kuliah_id', $distribusi->mata_kuliah_id)
            ->where('master_kelas_id', $kelasId)
            ->where('status', 'aktif')
            ->whereHas('krs', fn ($q) => $q->where('tahun_akademik_id', $distribusi->tahun_akademik_id))
            ->get()
            ->filter(fn ($d) => $d->krs?->mahasiswa)
            ->sortBy(fn ($d) => $d->krs->mahasiswa->nim)
            ->values();
    }

    public function rps(DistribusiMengajar $distribusi): ?Rps
    {
        $tahun = $distribusi->tahunAkademik?->tahun_mulai;

        return Rps::where('mata_kuliah_id', $distribusi->mata_kuliah_id)
            ->when($tahun, fn ($q) => $q->where('tahun_ajaran', 'like', $tahun.'%'))
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Kolom nilai kelas ini. Selama belum ada nilai tersimpan kolom disegarkan dari RPS;
     * sesudahnya dibekukan agar nilai tidak kehilangan kolomnya.
     */
    public function komponen(DistribusiMengajar $distribusi, int $kelasId): Collection
    {
        $query = KomponenPenilaian::where('distribusi_mengajar_id', $distribusi->id)
            ->where('master_kelas_id', $kelasId);

        $ids = (clone $query)->pluck('id');
        if (! NilaiKomponenMahasiswa::whereIn('komponen_penilaian_id', $ids)->exists()) {
            $this->segarkanDariRps($distribusi, $kelasId);
        }

        return $query->with(['cpmk.cpl', 'subCpmk'])->orderBy('cpmk_id')->orderBy('urutan')->orderBy('id')->get();
    }

    private function segarkanDariRps(DistribusiMengajar $distribusi, int $kelasId): void
    {
        $rps = $this->rps($distribusi);
        $mingguan = $rps ? $rps->mingguan()->with(['subCpmk', 'komponenEvaluasi'])->get() : collect();

        DB::transaction(function () use ($distribusi, $kelasId, $mingguan) {
            $lama = KomponenPenilaian::where('distribusi_mengajar_id', $distribusi->id)
                ->where('master_kelas_id', $kelasId)->get()->keyBy('rps_mingguan_id');

            foreach ($mingguan as $minggu) {
                $sub = $minggu->subCpmk
                    ?? SubCpmk::find($minggu->sub_cpmk_ids[0] ?? null);
                $isi = [
                    'cpmk_id' => $sub?->cpmk_id,
                    'sub_cpmk_id' => $sub?->id,
                    'nama_komponen' => mb_substr($minggu->komponenEvaluasi?->nama ?? '-', 0, 255),
                    'teknik_penilaian' => 'lainnya',
                    'uraian_penilaian' => $minggu->teknik_penilaian,
                    'bobot' => (float) $minggu->bobot_penilaian,
                    'urutan' => (int) $minggu->minggu_ke,
                    'is_aktif' => true,
                ];

                $ada = $lama->pull($minggu->id);
                if ($ada) {
                    $ada->update($isi);
                } else {
                    KomponenPenilaian::create($isi + [
                        'distribusi_mengajar_id' => $distribusi->id,
                        'master_kelas_id' => $kelasId,
                        'rps_mingguan_id' => $minggu->id,
                    ]);
                }
            }

            $lama->each->forceDelete();
        });
    }

    public function totalBobot(Collection $komponen): float
    {
        return round((float) $komponen->sum(fn ($k) => (float) $k->bobot), 2);
    }

    public function bobotLengkap(Collection $komponen): bool
    {
        return abs($this->totalBobot($komponen) - 100.0) < 0.5;
    }

    /** @return array<int, array<int, float>> nilai[krs_detail_id][komponen_id] */
    public function nilaiTersimpan(Collection $komponen, Collection $peserta): array
    {
        $hasil = [];
        NilaiKomponenMahasiswa::whereIn('komponen_penilaian_id', $komponen->pluck('id'))
            ->whereIn('krs_detail_id', $peserta->pluck('id'))
            ->get()
            ->each(function ($n) use (&$hasil) {
                $hasil[$n->krs_detail_id][$n->komponen_penilaian_id] = (float) $n->nilai_angka;
            });

        return $hasil;
    }

    /**
     * Rekap satu mahasiswa dari nilai per kolom.
     *
     * @param  array<int, float>  $skor
     * @return array{cpmk: array<int, array<string, mixed>>, angka: ?float}
     */
    public function rekap(Collection $komponen, array $skor): array
    {
        $cpmk = [];
        $angka = null;
        foreach ($komponen->groupBy(fn ($k) => (int) $k->cpmk_id) as $cpmkId => $kolom) {
            $total = null;
            foreach ($kolom as $k) {
                if (array_key_exists($k->id, $skor)) {
                    $total = ($total ?? 0) + $skor[$k->id] * (float) $k->bobot / 100;
                }
            }
            $bobot = (float) $kolom->sum(fn ($k) => (float) $k->bobot);
            $persen = $total !== null && $bobot > 0 ? round($total / $bobot * 100, 2) : null;
            $cpmk[$cpmkId] = [
                'total' => $total === null ? null : round($total, 2),
                'persen' => $persen,
                'keterangan' => $persen === null ? null : ($persen >= self::AMBANG_LULUS_CPMK ? 'lulus' : 'tidak lulus'),
            ];
            if ($total !== null) {
                $angka = ($angka ?? 0) + $total;
            }
        }

        return ['cpmk' => $cpmk, 'angka' => $angka === null ? null : round($angka, 2)];
    }

    /**
     * Simpan nilai. Hanya sel yang disebut yang berubah (null mengosongkan sel);
     * mahasiswa yang nilainya sudah final dilewati.
     *
     * @param  array<int, array<int, ?float>>  $masukan  [krs_detail_id][komponen_id]
     * @return array{disimpan: int, terkunci: int}
     */
    public function simpan(DistribusiMengajar $distribusi, int $kelasId, array $masukan, bool $final, ?int $userId): array
    {
        $komponen = $this->komponen($distribusi, $kelasId);
        $peserta = $this->peserta($distribusi, $kelasId)->keyBy('id');
        $prodiId = $distribusi->program_studi_id;
        $hasil = ['disimpan' => 0, 'terkunci' => 0];

        DB::transaction(function () use ($distribusi, $komponen, $peserta, $masukan, $final, $userId, $prodiId, &$hasil) {
            // Publikasi final mencakup semua peserta yang sudah punya nilai, bukan hanya baris yang dikirim.
            $sasaran = $final ? $peserta->keys() : collect(array_keys($masukan))->intersect($peserta->keys());

            foreach ($sasaran as $id) {
                $kd = $peserta[$id];
                if ($kd->nilai?->is_final) {
                    $hasil['terkunci'] += isset($masukan[$id]) ? 1 : 0;

                    continue;
                }

                $terhapus = 0;
                foreach ($masukan[$id] ?? [] as $komponenId => $nilai) {
                    if (! $komponen->contains('id', (int) $komponenId)) {
                        continue;
                    }
                    $kunci = ['krs_detail_id' => $id, 'komponen_penilaian_id' => (int) $komponenId];
                    if ($nilai === null) {
                        $terhapus += NilaiKomponenMahasiswa::withTrashed()->where($kunci)->forceDelete();

                        continue;
                    }
                    $baris = NilaiKomponenMahasiswa::withTrashed()->firstOrNew($kunci);
                    $baris->fill(['nilai_angka' => $nilai, 'diinput_oleh' => $userId]);
                    $baris->deleted_at = null;
                    $baris->save();
                }

                $skor = $this->nilaiTersimpan($komponen, collect([$kd]))[$id] ?? [];
                $rekap = $this->rekap($komponen, $skor);
                $this->catatCapaian($id, $rekap['cpmk']);

                if ($rekap['angka'] === null) {
                    // Nilai akhir hanya ikut dihapus bila sel terakhirnya baru saja dikosongkan di sini.
                    if ($terhapus) {
                        $this->hapusNilaiAkhir([$id]);
                    }

                    continue;
                }

                [$huruf, $mutu] = $this->konversi->convertGrade($rekap['angka'], $prodiId);
                $akhir = NilaiMahasiswa::withTrashed()->firstOrNew(['krs_detail_id' => $id]);
                $akhir->fill([
                    'nilai_akhir' => $rekap['angka'],
                    'nilai_huruf' => $huruf,
                    'bobot_mutu' => $mutu,
                    'is_final' => $final,
                    'diinput_oleh' => $userId,
                ]);
                $akhir->deleted_at = null;
                $akhir->save();
                $hasil['disimpan']++;

                if ($final) {
                    $this->akademik->hitungKhsDanIpk($kd->krs->mahasiswa_id, $distribusi->tahun_akademik_id);
                }
            }
        });

        return $hasil;
    }

    private function catatCapaian(int $krsDetailId, array $perCpmk): void
    {
        foreach ($perCpmk as $cpmkId => $isi) {
            if (! $cpmkId) {
                continue;
            }
            $kunci = ['krs_detail_id' => $krsDetailId, 'cpmk_id' => $cpmkId];
            if ($isi['persen'] === null) {
                KetercapaianCpmkMahasiswa::withTrashed()->where($kunci)->forceDelete();

                continue;
            }
            $baris = KetercapaianCpmkMahasiswa::withTrashed()->firstOrNew($kunci);
            $baris->fill([
                'skor_ketercapaian' => $isi['persen'],
                'status_ketercapaian' => $isi['persen'] >= self::AMBANG_KETERCAPAIAN ? 'tercapai' : 'belum_tercapai',
            ]);
            $baris->deleted_at = null;
            $baris->save();
        }
    }

    private function hapusNilaiAkhir(array $krsDetailIds): void
    {
        NilaiMahasiswa::whereIn('krs_detail_id', $krsDetailIds)
            ->where('is_final', false)
            ->where('sumber', NilaiMahasiswa::SUMBER_LOKAL)
            ->forceDelete();
    }

    /** Kosongkan nilai kelas; yang sudah final tidak disentuh. */
    public function kosongkan(DistribusiMengajar $distribusi, int $kelasId): int
    {
        $komponen = $this->komponen($distribusi, $kelasId);
        $peserta = $this->peserta($distribusi, $kelasId)->reject(fn ($d) => (bool) $d->nilai?->is_final);
        // Hanya mahasiswa yang dinilai lewat halaman ini; nilai dari sumber lain dibiarkan.
        $ids = array_keys($this->nilaiTersimpan($komponen, $peserta));

        DB::transaction(function () use ($komponen, $ids) {
            NilaiKomponenMahasiswa::withTrashed()
                ->whereIn('komponen_penilaian_id', $komponen->pluck('id'))
                ->whereIn('krs_detail_id', $ids)->forceDelete();
            KetercapaianCpmkMahasiswa::withTrashed()->whereIn('krs_detail_id', $ids)->forceDelete();
            $this->hapusNilaiAkhir($ids);
        });

        return count($ids);
    }
}
