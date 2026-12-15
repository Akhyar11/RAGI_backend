<?php

namespace App\Services\Siakad;

use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Rps;

/**
 * RPS untuk mahasiswa (hanya baca): mata kuliah yang tercatat pada KRS mahasiswa beserta RPS-nya yang disetujui.
 */
class RpsMahasiswaService
{
    /**
     * Daftar mata kuliah pada KRS mahasiswa (satu baris per semester + mata kuliah), terbaru lebih dulu.
     *
     * @return list<array<string, mixed>>
     */
    public function daftarMataKuliah(Mahasiswa $mahasiswa, array $filters = []): array
    {
        $tahunAkademikId = isset($filters['tahun_akademik_id']) ? (int) $filters['tahun_akademik_id'] : null;
        $search = $filters['search'] ?? null;
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $sortBy = $filters['sort_by'] ?? 'semester';
        $details = KrsDetail::query()
            ->with(['krs.tahunAkademik', 'kelas.mataKuliah.kurikulum', 'mataKuliah.kurikulum'])
            ->where('status', 'aktif')
            ->whereHas('krs', function ($query) use ($mahasiswa, $tahunAkademikId): void {
                $query->where('mahasiswa_id', $mahasiswa->id);
                if ($tahunAkademikId !== null) {
                    $query->where('tahun_akademik_id', $tahunAkademikId);
                }
            })
            ->get();

        $distribusi = DistribusiMengajar::query()
            ->whereIn('tahun_akademik_id', $details->pluck('krs.tahun_akademik_id')->filter()->unique())
            ->whereIn('mata_kuliah_id', $details->map(fn (KrsDetail $d) => $d->mata_kuliah_efektif_id)->filter()->unique())
            ->get()
            ->groupBy(fn (DistribusiMengajar $d) => $d->tahun_akademik_id.'-'.$d->mata_kuliah_id);
        $prodi = $mahasiswa->programStudi?->nama;

        $rows = [];
        foreach ($details as $detail) {
            $mk = $detail->mata_kuliah_efektif;
            $ta = $detail->krs?->tahunAkademik;
            if (! $mk || ! $ta) {
                continue;
            }
            $rows[$ta->id.'-'.$mk->id] = [
                'tahun_akademik_id' => $ta->id,
                'tahun_akademik' => ['id' => $ta->id, 'kode' => $ta->kode, 'nama' => $ta->nama],
                'semester_anjuran' => $mk->semester_anjuran,
                'mata_kuliah' => ['id' => $mk->id, 'kode_mk' => $mk->kode_mk, 'nama' => $mk->nama, 'total_sks' => $mk->total_sks],
                'kurikulum' => $mk->kurikulum ? ['kode' => $mk->kurikulum->kode, 'nama' => $mk->kurikulum->nama] : null,
                'program_studi_nama' => $prodi,
                'dosen' => $this->dosenPengampu($distribusi->get($ta->id.'-'.$mk->id), $detail->master_kelas_id),
            ];
        }

        $rpsByMk = Rps::query()
            ->where('status', Rps::STATUS_DISETUJUI)
            ->whereIn('mata_kuliah_id', collect($rows)->pluck('mata_kuliah.id')->unique()->all())
            ->orderBy('id')
            ->with(['dosenPengembang:id,nama_lengkap', 'koordinatorRmk:id,nama_lengkap'])
            ->get(['id', 'mata_kuliah_id', 'kode_rps', 'tahun_ajaran', 'status', 'dosen_pengembang_id', 'koordinator_rmk_id'])
            ->keyBy('mata_kuliah_id'); // keyBy mempertahankan yang terakhir = RPS disetujui terbaru

        $result = collect($rows)
            ->map(function (array $row) use ($rpsByMk): array {
                $rps = $rpsByMk->get($row['mata_kuliah']['id']);
                $row['rps'] = $rps ? [
                    'id' => $rps->id, 'kode_rps' => $rps->kode_rps, 'tahun_ajaran' => $rps->tahun_ajaran, 'status' => $rps->status,
                    'dosen_pengembang' => $rps->dosenPengembang?->nama_lengkap, 'koordinator' => $rps->koordinatorRmk?->nama_lengkap,
                ] : null;

                return $row;
            });

        $contains = fn (?string $haystack, ?string $needle): bool => $needle === null || trim($needle) === ''
            || str_contains(mb_strtolower((string) $haystack), mb_strtolower(trim($needle)));

        $result = $result->filter(function (array $row) use ($filters, $search, $contains): bool {
            $status = $filters['status_rps'] ?? null;
            if ($status === 'tersedia' && $row['rps'] === null) {
                return false;
            }
            if ($status === 'belum' && $row['rps'] !== null) {
                return false;
            }
            $dosen = implode(' ', $row['dosen']).' '.($row['rps']['koordinator'] ?? '').' '.($row['rps']['dosen_pengembang'] ?? '');

            return $contains($row['mata_kuliah']['nama'].' '.$row['mata_kuliah']['kode_mk'], $search)
                && $contains(($row['kurikulum']['kode'] ?? '').' '.($row['kurikulum']['nama'] ?? ''), $filters['kurikulum'] ?? null)
                && $contains($dosen, $filters['dosen'] ?? null);
        });

        $sortKey = match ($sortBy) {
            'nama' => 'mata_kuliah.nama',
            'kode' => 'mata_kuliah.kode_mk',
            default => 'tahun_akademik_id',
        };

        return $result
            ->sortBy([[$sortKey, $sortOrder], ['mata_kuliah.nama', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Nama dosen dari distribusi mengajar; dibatasi pada rombel mahasiswa bila diketahui.
     *
     * @return list<string>
     */
    private function dosenPengampu(?iterable $distribusi, ?int $rombelId): array
    {
        return collect($distribusi)
            ->flatMap(fn (DistribusiMengajar $d) => $d->dosen_anggota_details ?? [])
            ->filter(fn (array $d) => ! $rombelId || in_array($rombelId, array_map('intval', $d['kelas_ids'] ?? []), true))
            ->pluck('dosen_nama')->filter()->unique()->values()->all();
    }

    /**
     * Detail RPS satu mata kuliah pada KRS mahasiswa: RPS disetujui terbaru, jika belum ada RPS terbaru apa pun statusnya.
     * Bila RPS belum disusun, `rps` bernilai null. Null hanya bila mata kuliah tidak ada di KRS mahasiswa.
     *
     * @return array<string, mixed>|null
     */
    public function detail(Mahasiswa $mahasiswa, int $mataKuliahId): ?array
    {
        $diKrs = KrsDetail::query()
            ->with(['kelas', 'mataKuliah'])
            ->whereHas('krs', fn ($query) => $query->where('mahasiswa_id', $mahasiswa->id))
            ->get()
            ->contains(fn (KrsDetail $detail): bool => $detail->mata_kuliah_efektif_id === $mataKuliahId);
        if (! $diKrs) {
            return null;
        }

        $rps = Rps::query()
            ->with(['dosenPengembang', 'mingguan' => fn ($query) => $query->orderBy('minggu_ke')])
            ->where('mata_kuliah_id', $mataKuliahId)
            ->orderByRaw('status = ? desc', [Rps::STATUS_DISETUJUI])
            ->orderByDesc('id')
            ->first();

        $mk = MataKuliah::with('cpmks')->find($mataKuliahId);

        return [
            'mata_kuliah' => ['id' => $mk?->id, 'kode_mk' => $mk?->kode_mk, 'nama' => $mk?->nama, 'total_sks' => $mk?->total_sks, 'semester_anjuran' => $mk?->semester_anjuran],
            'rps' => $rps ? [
                'id' => $rps->id,
                'status' => $rps->status,
                'kode_rps' => $rps->kode_rps,
                'tahun_ajaran' => $rps->tahun_ajaran,
                'semester' => $rps->semester,
                'tanggal_penyusunan' => $rps->tanggal_penyusunan?->toDateString(),
                'disetujui_at' => $rps->disetujui_at?->toDateString(),
                'dosen_pengembang' => $rps->dosenPengembang?->nama_lengkap,
                'deskripsi_singkat' => $rps->deskripsi_singkat,
                'bahan_kajian_mk' => $rps->bahan_kajian_mk,
                'mata_kuliah_syarat' => $rps->mata_kuliah_syarat,
                'jenis_pembelajaran' => $rps->jenis_pembelajaran,
                'pustaka_utama' => $rps->pustaka_utama,
                'pustaka_pendukung' => $rps->pustaka_pendukung,
            ] : null,
            'cpmk' => $mk?->cpmks->map(fn ($cpmk): array => ['kode_cpmk' => $cpmk->kode_cpmk, 'deskripsi' => $cpmk->deskripsi])->values()->all() ?? [],
            'mingguan' => collect($rps?->mingguan)->map(fn ($minggu): array => [
                'minggu_ke' => $minggu->minggu_ke,
                'jenis_pertemuan' => $minggu->jenis_pertemuan,
                'kemampuan_akhir' => $minggu->kemampuan_akhir,
                'bahan_kajian' => $minggu->bahan_kajian,
                'topik_materi' => $minggu->topik_materi,
                'sub_topik_materi' => $minggu->sub_topik_materi,
                'bentuk_metode' => $minggu->bentuk_metode,
                'estimasi_waktu' => $minggu->estimasi_waktu,
                'pengalaman_belajar' => $minggu->pengalaman_belajar,
                'penugasan_mahasiswa' => $minggu->penugasan_mahasiswa,
                'indikator_penilaian' => $minggu->indikator_penilaian,
                'teknik_penilaian' => $minggu->teknik_penilaian,
                'bobot_penilaian' => $minggu->bobot_penilaian,
            ])->values()->all(),
        ];
    }
}
