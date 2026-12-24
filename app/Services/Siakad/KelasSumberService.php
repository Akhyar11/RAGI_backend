<?php

namespace App\Services\Siakad;

use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Rps;
use App\Models\Siakad\TahunAkademik;
use Illuminate\Support\Collection;

/**
 * Sumber pembukaan kelas: mata kuliah dan rombel dari Distribusi Mengajar;
 * dosen dari RPS disetujui pada tahun ajaran yang sama, bila tidak ada dari distribusi.
 */
class KelasSumberService
{
    /** Mata kuliah yang didistribusikan pada satu semester dan prodi, lengkap dengan rombel dan dosennya. */
    public function daftar(int $tahunAkademikId, int $programStudiId, array $gabunganProdiIds = []): array
    {
        $lain = array_values(array_diff(array_map('intval', $gabunganProdiIds), [$programStudiId]));
        $gabungan = $lain ? $this->distribusi($tahunAkademikId, $lain)->with(['mataKuliah', 'programStudi'])->get()->filter(fn ($d) => $d->mataKuliah) : collect();
        $distribusi = $this->distribusi($tahunAkademikId, [$programStudiId])->with('mataKuliah')->get()
            ->filter(fn ($d) => $d->mataKuliah);
        $rombel = MasterKelas::whereIn('id', $distribusi->concat($gabungan)->flatMap(fn ($d) => $d->kelas_ids ?? [])->unique())->pluck('nama_kelas', 'id');
        $rps = $this->rps($distribusi->pluck('mata_kuliah_id')->all(), $tahunAkademikId);

        return $distribusi->groupBy('mata_kuliah_id')->map(function (Collection $sendiri, $mkId) use ($rombel, $rps, $gabungan) {
            $mk = $sendiri->first()->mataKuliah;
            // Kelas gabungan: ikutkan rombel prodi lain untuk mata kuliah bernama sama.
            $setara = $gabungan->filter(fn ($d) => $this->sama($d->mataKuliah->nama, $mk->nama));
            $baris = $sendiri->concat($setara);
            $prodiRombel = $setara->flatMap(fn ($d) => collect($d->kelas_ids ?? [])->mapWithKeys(fn ($id) => [(int) $id => $d->programStudi?->nama]));
            $dariRps = $this->dosenRps($rps->get($mkId));

            return [
                'mata_kuliah_id' => (int) $mkId,
                'kode_mk' => $mk->kode_mk,
                'nama' => $mk->nama,
                'total_sks' => $mk->total_sks,
                'rps' => $dariRps ? ['kode' => $rps->get($mkId)->kode_rps, 'tahun_ajaran' => $rps->get($mkId)->tahun_ajaran] + $this->muatDosen($dariRps, array_fill_keys($dariRps, $mk->total_sks)) : null,
                'rombel' => $baris->flatMap(fn ($d) => $d->kelas_ids ?? [])->unique()
                    ->filter(fn ($id) => $rombel->has($id))
                    ->map(fn ($id) => ['id' => (int) $id, 'nama' => $rombel[$id], 'prodi' => $prodiRombel->get((int) $id)] + $this->muatDosen($this->dosenDistribusi($baris, [(int) $id]), $this->sksDistribusi($baris, [(int) $id])))
                    ->sortBy('nama')->values()->all(),
            ];
        })->sortBy('nama')->values()->all();
    }

    /** Rombel yang tidak ada pada distribusi mata kuliah tersebut. */
    public function rombelDiLuarDistribusi(int $mataKuliahId, int $tahunAkademikId, array $programStudiIds, array $rombelIds): array
    {
        $boleh = $this->distribusiMk($mataKuliahId, $tahunAkademikId, $programStudiIds)
            ->flatMap(fn ($d) => $d->kelas_ids ?? [])->map(fn ($id) => (int) $id)->all();

        return array_values(array_diff(array_map('intval', $rombelIds), $boleh));
    }

    /**
     * Dosen yang wajib dipakai kelas ini, atau null bila RPS maupun distribusi tidak menyebut dosen.
     * `sks_dosen` hanya terisi untuk dosen dari distribusi.
     *
     * @return array{dosen_id: int, team_teaching_dosen_ids: array<int, int>, sks_dosen: array<int, mixed>}|null
     */
    public function dosenWajib(int $mataKuliahId, int $tahunAkademikId, array $programStudiIds, array $rombelIds): ?array
    {
        $sks = [];
        $ids = $this->dosenRps($this->rps([$mataKuliahId], $tahunAkademikId)->get($mataKuliahId));
        if (! $ids) {
            $distribusi = $this->distribusiMk($mataKuliahId, $tahunAkademikId, $programStudiIds);
            $rombelIds = array_map('intval', $rombelIds);
            $ids = $this->dosenDistribusi($distribusi, $rombelIds);
            $sks = $this->sksDistribusi($distribusi, $rombelIds);
        }

        return $ids ? ['dosen_id' => $ids[0], 'team_teaching_dosen_ids' => array_slice($ids, 1), 'sks_dosen' => $sks] : null;
    }

    /** Beban SKS tiap dosen pada rombel terpilih menurut distribusi. */
    private function sksDistribusi(Collection $distribusi, array $rombelIds): array
    {
        $sks = [];
        foreach ($distribusi as $d) {
            foreach ($d->dosen_anggota_details ?? [] as $r) {
                if (! empty($r['sks']) && (empty($r['kelas_ids']) || array_intersect($rombelIds, array_map('intval', $r['kelas_ids'])))) {
                    $sks[(int) $r['dosen_id']] = $r['sks'];
                }
            }
        }

        return $sks;
    }

    /** Mata kuliah milik prodi lain untuk rombel tertentu pada kelas gabungan. */
    public function mataKuliahProdi(Kelas $kelas, int $programStudiId, int $rombelId): ?MataKuliah
    {
        return $this->distribusiMk((int) $kelas->mata_kuliah_id, (int) $kelas->tahun_akademik_id, [$programStudiId])
            ->first(fn ($d) => in_array($rombelId, array_map('intval', $d->kelas_ids ?? []), true))?->mataKuliah;
    }

    private function distribusi(int $tahunAkademikId, array $programStudiIds)
    {
        return DistribusiMengajar::where('tahun_akademik_id', $tahunAkademikId)
            ->whereIn('program_studi_id', $programStudiIds)
            ->where('is_active', true);
    }

    /** Distribusi mata kuliah ini; prodi lain dicocokkan lewat nama mata kuliah. */
    private function distribusiMk(int $mataKuliahId, int $tahunAkademikId, array $programStudiIds): Collection
    {
        $mk = MataKuliah::with('kurikulum')->find($mataKuliahId);
        $prodiMk = $mk?->kurikulum?->program_studi_id;

        return $this->distribusi($tahunAkademikId, $programStudiIds)->with('mataKuliah')->get()
            ->filter(fn ($d) => (int) $d->mata_kuliah_id === $mataKuliahId
                || ($mk && (int) $d->program_studi_id !== (int) $prodiMk && $this->sama($d->mataKuliah?->nama, $mk->nama)))
            ->values();
    }

    private function sama(?string $a, ?string $b): bool
    {
        return mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
    }

    /** RPS disetujui terbaru per mata kuliah, hanya untuk tahun ajaran semester tersebut. */
    private function rps(array $mataKuliahIds, int $tahunAkademikId): Collection
    {
        $ta = TahunAkademik::find($tahunAkademikId);
        if (! $ta) {
            return collect();
        }

        return Rps::whereIn('mata_kuliah_id', $mataKuliahIds)
            ->where('tahun_ajaran', "{$ta->tahun_mulai}/{$ta->tahun_selesai}")
            ->where('status', Rps::STATUS_DISETUJUI)
            ->orderBy('id')->get()->keyBy('mata_kuliah_id');
    }

    /** Dosen pengembang di urutan pertama, disusul anggota pengampu. */
    private function dosenRps(?Rps $rps): array
    {
        return $rps ? $this->unik([$rps->dosen_pengembang_id, ...($rps->dosen_anggota_ids ?? [])]) : [];
    }

    /** Koordinator didahulukan bila ikut mengajar rombel tersebut. */
    private function dosenDistribusi(Collection $distribusi, array $rombelIds): array
    {
        $ids = [];
        foreach ($distribusi as $d) {
            if (! array_intersect($rombelIds, array_map('intval', $d->kelas_ids ?? []))) {
                continue;
            }
            $rincian = collect($d->dosen_anggota_details ?? []);
            $pengajar = $rincian->isEmpty()
                ? [$d->dosen_koordinator_id, ...($d->dosen_anggota_ids ?? [])]
                : $rincian->filter(fn ($r) => empty($r['kelas_ids']) || array_intersect($rombelIds, array_map('intval', $r['kelas_ids'])))
                    ->pluck('dosen_id')->all();
            if (in_array($d->dosen_koordinator_id, $pengajar)) {
                array_unshift($pengajar, $d->dosen_koordinator_id);
            }
            $ids = array_merge($ids, $pengajar);
        }

        return $this->unik($ids);
    }

    private function unik(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    private function muatDosen(array $ids, array $sks = []): array
    {
        $dosen = Dosen::whereIn('id', $ids)->get(['id', 'nama_lengkap', 'nidn'])->keyBy('id');

        return ['dosen' => collect($ids)->filter(fn ($id) => $dosen->has($id))
            ->map(fn ($id) => $dosen->get($id)->toArray() + ['sks' => $sks[$id] ?? null])->values()->all()];
    }
}
