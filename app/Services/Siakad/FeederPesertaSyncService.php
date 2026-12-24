<?php

namespace App\Services\Siakad;

use App\Jobs\SyncPddiktiPesertaKelasJob;
use App\Models\IamApiIntegration;
use App\Models\Siakad\FeederKelas;
use App\Models\Siakad\FeederMapping;
use App\Models\Siakad\FeederSyncLog;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\TahunAkademik;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\IAM\Concerns\QueuesPddiktiSync;
use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Peserta kelas dikirim SIAKAD -> Neo Feeder. Sumbernya KRS yang disetujui/dikunci; satu baris = satu
 * mata kuliah + rombel. Kelasnya harus sudah ber-ID Feeder (Sync Kelas Kuliah).
 * Peserta yang keluar dari KRS tidak dihapus dari Feeder, hanya dilaporkan.
 */
class FeederPesertaSyncService implements QueuedPddiktiSyncService
{
    use MencatatAuditSync;
    use QueuesPddiktiSync;

    private const STATUS_KRS = ['disetujui', 'dikunci'];

    private const MAKS_PESERTA = 1000;

    private const MAKS_RINCIAN = 100;

    public function __construct(private readonly NeoFeederService $neoFeeder)
    {
    }

    public function semesterAktif(): string
    {
        return (string) (TahunAkademik::where('is_active', true)->whereNotNull('id_feeder')->value('id_feeder')
            ?? TahunAkademik::whereNotNull('id_feeder')->max('id_feeder'));
    }

    /** @return Collection<int, array{value: string, label: string}> */
    public function daftarSemester(): Collection
    {
        return TahunAkademik::whereNotNull('id_feeder')->orderByDesc('id_feeder')->get(['id_feeder', 'nama'])
            ->map(fn (TahunAkademik $t) => ['value' => (string) $t->id_feeder, 'label' => (string) $t->nama]);
    }

    /** Pratinjau; hanya membaca data lokal. */
    public function perluSync(string $semester, int $page, int $limit, string $sort = 'asc', array $filter = []): LengthAwarePaginator
    {
        $search = $filter['search'] ?? null;
        $items = $this->daftar($semester)
            ->when($search, fn (Collection $c) => $c->filter(fn (array $i) => mb_stripos(implode(' ', [$i['nama_kelas'], $i['kode_mk'], $i['halangan'], $i['pesan']]), $search) !== false))
            ->when($filter['program_studi_id'] ?? null, fn (Collection $c, $v) => $c->where('program_studi_id', (int) $v))
            ->when($filter['alasan'] ?? null, fn (Collection $c, $v) => $c->where('alasan', $v))
            ->when($filter['kesiapan'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => ($i['halangan'] === null) === ($v === 'siap')))
            ->when(isset($filter['peserta_dari']), fn (Collection $c) => $c->where('jumlah_peserta', '>=', (int) $filter['peserta_dari']))
            ->when(isset($filter['peserta_sampai']), fn (Collection $c) => $c->where('jumlah_peserta', '<=', (int) $filter['peserta_sampai']))
            ->when($filter['sync_dari'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => $i['last_synced_at'] !== null && substr($i['last_synced_at'], 0, 10) >= $v))
            ->when($filter['sync_sampai'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => $i['last_synced_at'] !== null && substr($i['last_synced_at'], 0, 10) <= $v))
            ->sortBy('nama_kelas', SORT_NATURAL | SORT_FLAG_CASE, $sort === 'desc')
            ->values();

        // Daftar peserta internal tidak dikirim ke klien.
        return new LengthAwarePaginator($items->forPage($page, $limit)->map(fn (array $i) => Arr::except($i, ['kirim', 'keluar', 'tanpa', 'link_id']))->values(), $items->count(), $limit, $page);
    }

    public function progressPrefix(): string
    {
        return 'siakad-peserta-kelas-pddikti-push:';
    }

    public function syncLabel(): string
    {
        return 'peserta kelas';
    }

    protected function jobClass(): string
    {
        return SyncPddiktiPesertaKelasJob::class;
    }

    public function kirimAktif(): bool
    {
        return (bool) (config('services.neo_feeder.push_peserta_enabled') || config('services.neo_feeder.push_enabled'));
    }

    /** @return array<int, array<string, mixed>> */
    public function prasyarat(string $semester): array
    {
        $item = fn (string $key, string $name, int $jumlah) => ['key' => $key, 'name' => $name, 'required' => true, 'ready' => $jumlah > 0, 'data_count' => $jumlah];
        $ta = TahunAkademik::where('id_feeder', $semester)->pluck('id');

        return [
            $item('siakad_krs', "KRS disetujui semester {$semester}", KrsDetail::where('status', 'aktif')
                ->whereHas('krs', fn ($q) => $q->whereIn('tahun_akademik_id', $ta)->whereIn('status', self::STATUS_KRS))->count()),
            $item('siakad_kelas', 'Kelas semester ini yang sudah ber-ID Feeder', FeederKelas::whereIn('tahun_akademik_id', $ta)->whereNotNull('id_feeder')->count()),
            $item('neo_feeder_push', 'Kirim peserta kelas ke Feeder diaktifkan di server', $this->kirimAktif() ? 1 : 0),
        ];
    }

    /** Uji Koneksi: read-only, satu sampel. */
    public function testPddiktiConnection(string $action): array
    {
        if ($action !== 'GetPesertaKelasKuliah') {
            throw new ApiIntegrationSyncException('Action tes koneksi peserta kelas tidak valid.');
        }

        try {
            $res = $this->neoFeeder->request($action, ['filter' => '', 'limit' => 1, 'offset' => 0]);
        } catch (\Throwable) {
            throw new ApiIntegrationSyncException('Koneksi Neo Feeder gagal. Periksa konfigurasi dan hak akses GetPesertaKelasKuliah.', 502);
        }
        $rows = $res['data'] ?? null;
        if ((int) ($res['error_code'] ?? -1) !== 0 || ! is_array($rows)) {
            throw new ApiIntegrationSyncException('Neo Feeder menolak permintaan GetPesertaKelasKuliah.', 502);
        }

        return ['action' => $action, 'data_count' => count($rows), 'sample_fields' => isset($rows[0]) ? array_keys($rows[0]) : [], 'read_only' => true];
    }

    /** Dijalankan worker; tiap peserta disimpan begitu diterima Feeder. Opsi: `semester` dan `ids`. */
    public function processPddikti(IamApiIntegration $integration, ?string $progressId = null): array
    {
        $progress = Cache::get($this->progressPrefix().$progressId, []);
        $semester = (string) ($progress['options']['semester'] ?? $this->semesterAktif());
        $ids = $progress['options']['ids'] ?? [];
        $this->actorId = $progress['requested_by'] ?? null;

        if (! $this->kirimAktif()) {
            throw new ApiIntegrationSyncException(NeoFeederService::PESAN_PUSH_NONAKTIF, 422);
        }

        $daftar = $this->daftar($semester)->whereIn('id', $ids)->values();
        $total = $daftar->count();
        // `created`/`updated`/`skipped` dihitung per peserta, `berhasil`/`gagal` per kelas.
        $hasil = ['processed' => 0, 'fetched' => $total, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'alasan_skip' => [], 'berhasil' => 0, 'gagal' => 0, 'rincian' => []];

        foreach (array_diff($ids, $daftar->pluck('id')->all()) as $id) {
            $hasil['alasan_skip'][] = ['id' => null, 'pesan' => "Kelas {$id} tidak ditemukan atau sudah tidak perlu sync."];
        }
        $this->updatePddiktiProgress($progressId, ['status' => 'running', 'phase' => 'reading', 'total' => $total, 'progress' => 0]);

        foreach ($daftar as $item) {
            if ($item['tanpa'] !== []) {
                $hasil['skipped'] += count($item['tanpa']);
                $this->alasan($hasil, null, "{$item['nama_kelas']}: ".count($item['tanpa']).' mahasiswa dilewati karena belum ber-ID registrasi.');
            }
            try {
                $pesan = $item['halangan'] ?? $this->kirim($item, $hasil);
            } catch (FeederException $e) {
                $pesan = $e->getMessage();
            } catch (\Throwable $e) {
                // Pesan asli bisa memuat URL Feeder: hanya masuk log server.
                Log::warning('Kirim peserta kelas gagal', ['kelas' => $item['id'], 'exception' => $e]);
                $pesan = 'Kirim ke Neo Feeder gagal. Periksa koneksi lalu sync ulang.';
            }
            // Termasuk bila gagal di tengah jalan, supaya kelasnya muncul sebagai `gagal`.
            if ($item['halangan'] === null) {
                try {
                    $this->simpanStatus($item['link_id'], $pesan);
                } catch (\Throwable $e) {
                    Log::warning('Simpan status peserta kelas gagal', ['kelas' => $item['id'], 'exception' => $e]);
                    $pesan ??= 'Status sync gagal disimpan. Sync ulang untuk memastikan.';
                }
            }
            $this->catat($hasil, $item, $pesan);
            $hasil['processed']++;
            $this->updatePddiktiProgress($progressId, [
                'phase' => 'saving',
                'processed' => $hasil['processed'],
                'progress' => $this->pddiktiProgressPercent($hasil['processed'], $total),
                'message' => "Sudah memproses {$hasil['processed']} dari {$total} kelas.",
            ]);
        }

        FeederSyncLog::create([
            'entity_type' => 'peserta_kelas',
            'sync_type' => 'push',
            'total_records' => $total,
            'success_count' => $hasil['berhasil'],
            'failed_count' => $hasil['gagal'],
            'status' => $hasil['gagal'] === 0 ? 'success' : ($hasil['berhasil'] > 0 ? 'partial' : 'failed'),
            'details' => $hasil['rincian'],
            'synced_by' => $this->actorId,
            'completed_at' => now(),
        ]);

        return $hasil;
    }

    /** @return string|null pesan galat; null bila semua peserta kelas ini sudah ada di Feeder */
    private function kirim(array $item, array &$hasil): ?string
    {
        $link = FeederKelas::findOrFail($item['link_id']);
        $diFeeder = $this->pesertaDiFeeder((string) $link->id_feeder);
        $tercatat = $link->peserta_feeder ?? [];
        $galat = [];
        if ($item['keluar'] !== []) {
            // Dilaporkan sekali lalu dilepas dari catatan; di Feeder tetap ada.
            $tercatat = array_diff_key($tercatat, array_flip($item['keluar']));
            $link->peserta_feeder = $tercatat;
            $link->peserta_synced_at = now();
            $this->simpanDenganAudit($link);
            $this->alasan($hasil, null, "{$item['nama_kelas']}: ".count($item['keluar']).' peserta sudah tidak ada di KRS tetapi masih ada di Feeder (tidak dihapus).');
        }
        $sudahAda = 0;
        foreach ($item['kirim'] as $mahasiswaId => $peserta) {
            try {
                if (isset($diFeeder[$peserta['id_registrasi']])) {
                    $hasil['skipped']++;
                    $sudahAda++;
                } else {
                    $this->panggil('InsertPesertaKelasKuliah', ['record' => ['id_kelas_kuliah' => $link->id_feeder, 'id_registrasi_mahasiswa' => $peserta['id_registrasi']]]);
                    $hasil['created']++;
                }
                $tercatat[$mahasiswaId] = $peserta['id_registrasi'];
                $link->peserta_feeder = $tercatat;
                $link->peserta_synced_at = now();
                $this->simpanDenganAudit($link);
            } catch (FeederException $e) {
                $galat[] = "[{$peserta['nim']}] {$e->getMessage()}";
            }
        }
        if ($sudahAda > 0) {
            $this->alasan($hasil, null, "{$item['nama_kelas']}: {$sudahAda} peserta sudah ada di Feeder, tidak dikirim ulang.");
        }
        $pesan = $galat ? implode(' ', array_slice($galat, 0, 5)).(count($galat) > 5 ? ' dan '.(count($galat) - 5).' peserta lain.' : '') : null;

        return $pesan;
    }

    private function simpanStatus(int $linkId, ?string $pesan): void
    {
        $link = FeederKelas::findOrFail($linkId);
        $this->simpanDenganAudit(FeederMapping::firstOrNew(['entity_type' => 'peserta_kelas', 'local_id' => $link->id])
            ->fill(['feeder_id' => $link->id_feeder, 'sync_status' => $pesan === null ? 'synced' : 'failed', 'last_synced_at' => now(), 'error_message' => $pesan]));
    }

    private function alasan(array &$hasil, ?string $id, string $pesan): void
    {
        if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
            $hasil['alasan_skip'][] = ['id' => $id, 'pesan' => $pesan];
        }
    }

    private function catat(array &$hasil, array $item, ?string $pesan): void
    {
        $hasil[$pesan === null ? 'berhasil' : 'gagal']++;
        if ($pesan !== null && count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
            $hasil['alasan_skip'][] = ['id' => $item['id'], 'pesan' => $pesan];
        }
        if (count($hasil['rincian']) < self::MAKS_RINCIAN) {
            $hasil['rincian'][] = ['id' => $item['id'], 'nama' => $item['nama_kelas'], 'status' => $pesan === null ? 'success' : 'failed', 'pesan' => $pesan];
        }
    }

    /** @return array<string, true> id_registrasi_mahasiswa yang sudah ada di kelas Feeder */
    private function pesertaDiFeeder(string $idKelas): array
    {
        if (! preg_match('/^[A-Za-z0-9-]+$/', $idKelas)) {
            throw new FeederException('ID kelas Feeder tidak valid.');
        }
        $rows = $this->panggil('GetPesertaKelasKuliah', ['filter' => "id_kelas_kuliah = '{$idKelas}'", 'limit' => self::MAKS_PESERTA, 'offset' => 0]);
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) >= self::MAKS_PESERTA) {
            throw new FeederException('Respons daftar peserta Feeder tidak dapat diverifikasi.');
        }
        $ada = [];
        foreach ($rows as $r) {
            if (! is_array($r) || blank($r['id_registrasi_mahasiswa'] ?? null)) {
                throw new FeederException('Respons daftar peserta Feeder tidak dapat diverifikasi.');
            }
            $ada[$r['id_registrasi_mahasiswa']] = true;
        }

        return $ada;
    }

    /** @return mixed isi `data` respons Feeder */
    private function panggil(string $action, array $params): mixed
    {
        $res = $this->neoFeeder->request($action, $params);
        if ((int) ($res['error_code'] ?? -1) !== 0) {
            Log::warning('Feeder menolak permintaan peserta kelas', ['action' => $action, 'error_code' => $res['error_code'] ?? null, 'error_desc' => $res['error_desc'] ?? null]);
            $kode = (int) ($res['error_code'] ?? -1);
            throw new FeederException("Feeder menolak {$action} (kode {$kode}). Periksa data; rinciannya ada di log server.");
        }

        return $res['data'] ?? null;
    }

    /**
     * Rombel satu baris KRS: dari baris KRS, lalu rombel jadwalnya; bila jadwal punya beberapa (atau tanpa)
     * rombel, dicocokkan dengan kelas mahasiswa. Tidak ditebak.
     */
    private function rombel(object $baris, array $jadwal, Collection $master): ?MasterKelas
    {
        if ($baris->master_kelas_id) {
            return $master->get($baris->master_kelas_id);
        }
        if (count($jadwal) === 1) {
            return $master->get($jadwal[0]);
        }
        $calon = $jadwal ? $master->only($jadwal) : $master->where('program_studi_id', $baris->program_studi_id);
        $kelas = mb_strtoupper(trim((string) $baris->kelas));
        $cocok = $calon->filter(fn ($r) => mb_strtoupper(trim((string) $r->nama_kelas)) === $kelas);

        return $cocok->count() === 1 ? $cocok->first() : null;
    }

    /** Baris KRS aktif yang disetujui; lewat query builder karena satu semester bisa puluhan ribu baris. */
    private function barisKrs(int $tahunAkademikId)
    {
        return DB::table('siakad_krs_detail as d')
            ->join('siakad_krs as k', 'k.id', '=', 'd.krs_id')
            ->join('siakad_mahasiswa as m', 'm.id', '=', 'k.mahasiswa_id')
            ->leftJoin('siakad_jadwal_kelas as j', 'j.id', '=', 'd.kelas_id')
            ->where('d.status', 'aktif')->where('k.tahun_akademik_id', $tahunAkademikId)->whereIn('k.status', self::STATUS_KRS)
            ->whereNull('k.deleted_at')->whereNull('m.deleted_at')
            ->select(['d.id', 'd.kelas_id', 'd.master_kelas_id', 'm.id as mahasiswa_id', 'm.nim', 'm.kelas', 'm.program_studi_id', 'm.id_feeder_riwayat'])
            ->selectRaw('coalesce(d.mata_kuliah_id, j.mata_kuliah_id) as mata_kuliah_id')
            ->orderBy('d.id');
    }

    /** @return Collection<int, array<string, mixed>> hanya yang perlu sync */
    private function daftar(string $semester): Collection
    {
        $ta = TahunAkademik::where('id_feeder', $semester)->first();
        if (! $ta) {
            return collect();
        }
        $krs = $this->barisKrs($ta->id);
        $rombelJadwal = DB::table('siakad_kelas_rombel as r')->join('siakad_jadwal_kelas as j', 'j.id', '=', 'r.kelas_id')
            ->where('j.tahun_akademik_id', $ta->id)->get(['r.kelas_id', 'r.master_kelas_id'])
            ->groupBy('kelas_id')->map(fn (Collection $c) => $c->pluck('master_kelas_id')->all());
        $master = MasterKelas::all()->keyBy('id');
        $links = FeederKelas::where('tahun_akademik_id', $ta->id)->get();
        $mk = MataKuliah::with('kurikulum.programStudi')
            ->get()->keyBy('id');
        $nama = fn ($id) => mb_strtolower(trim((string) $mk->get($id)?->nama));

        $kelompok = [];
        $semua = [];
        foreach ($krs->cursor() as $d) {
            $mkId = (int) $d->mata_kuliah_id;
            if (! $mk->has($mkId)) {
                continue;
            }
            $r = $this->rombel($d, $rombelJadwal->get($d->kelas_id, []), $master);
            $link = null;
            if ($r) {
                $serombel = $links->where('master_kelas_id', $r->id);
                // Kelas gabungan: mata kuliah prodi rombel bisa berbeda ID tetapi senama.
                $senama = $serombel->filter(fn ($l) => $nama($l->mata_kuliah_id) === $nama($mkId));
                $link = $serombel->firstWhere('mata_kuliah_id', $mkId) ?? ($senama->count() === 1 ? $senama->first() : null);
            }
            $mkKelas = $link?->mata_kuliah_id ?? $mkId;
            $kunci = "{$mkKelas}-".($r?->id ?? 0);
            $kelompok[$kunci] ??= ['mk' => $mk->get($mkKelas), 'rombel' => $r, 'link' => $link, 'mahasiswa' => []];
            // Satu objek per mahasiswa, dipakai bersama oleh semua kelasnya.
            $semua[$d->mahasiswa_id] ??= (object) ['nim' => $d->nim, 'id_feeder_riwayat' => $d->id_feeder_riwayat];
            $kelompok[$kunci]['mahasiswa'][$d->mahasiswa_id] = $semua[$d->mahasiswa_id];
        }

        $registrasi = collect(array_keys($semua))->chunk(1000)
            ->flatMap(fn (Collection $ids) => DB::table('siakad_mahasiswa_registrasi')->whereIn('mahasiswa_id', $ids->all())
                ->get(['mahasiswa_id', 'program_studi_id', 'is_utama', 'id_registrasi_feeder']))
            ->groupBy('mahasiswa_id');
        $mapping = FeederMapping::where('entity_type', 'peserta_kelas')->whereIn('local_id', $links->pluck('id'))->get()->keyBy('local_id');

        return collect($kelompok)->map(function (array $g, string $kunci) use ($registrasi, $mapping) {
            $link = $g['link'];
            $prodiId = $g['rombel']?->program_studi_id ?? $g['mk']->kurikulum?->program_studi_id;
            $tercatat = $link?->peserta_feeder ?? [];
            $kirim = [];
            $tanpa = [];
            foreach ($g['mahasiswa'] as $id => $m) {
                // Registrasi pada prodi kelas, lalu registrasi utama; cadangan kolom mahasiswa.
                $reg = $registrasi->get($id)?->sortByDesc(fn ($x) => [(int) ($x->program_studi_id === $prodiId), (int) $x->is_utama])->first()?->id_registrasi_feeder
                    ?: $m->id_feeder_riwayat;
                if (blank($reg)) {
                    $tanpa[] = $m->nim;
                } elseif (($tercatat[$id] ?? null) !== $reg) {
                    $kirim[$id] = ['id_registrasi' => $reg, 'nim' => $m->nim];
                }
            }
            $keluar = array_keys(array_diff_key($tercatat, $g['mahasiswa']));
            $map = $link ? ($mapping[$link->id] ?? null) : null;
            $alasan = match (true) {
                $map?->sync_status === 'failed' => 'gagal',
                $link?->peserta_synced_at === null => 'baru',
                $kirim !== [] || $tanpa !== [] || $keluar !== [] => 'berubah',
                default => null,
            };
            if ($alasan === null) {
                return null;
            }
            $catatan = array_filter([
                $alasan === 'gagal' ? $map->error_message : null,
                $tanpa ? count($tanpa).' mahasiswa belum ber-ID registrasi: '.implode(', ', array_slice($tanpa, 0, 5)).(count($tanpa) > 5 ? ', ...' : '').'.' : null,
                $keluar ? count($keluar).' peserta di Feeder sudah tidak ada di KRS (tidak dihapus).' : null,
            ]);

            return [
                'id' => $kunci,
                'link_id' => $link?->id,
                'kirim' => $kirim,
                'keluar' => $keluar,
                'tanpa' => $tanpa,
                'nama_kelas' => trim("{$g['mk']->nama} ".($g['rombel']?->nama_kelas ?? '')),
                'rombel' => $g['rombel']?->nama_kelas,
                'mata_kuliah' => $g['mk']->nama,
                'kode_mk' => $g['mk']->kode_mk,
                'program_studi' => $g['mk']->kurikulum?->programStudi?->nama,
                'program_studi_id' => $prodiId,
                'jumlah_peserta' => count($g['mahasiswa']),
                'jumlah_kirim' => count($kirim),
                'last_synced_at' => $link?->peserta_synced_at?->toIso8601String(),
                'alasan' => $alasan,
                'pesan' => $catatan ? implode(' ', $catatan) : null,
                'halangan' => match (true) {
                    $g['rombel'] === null => 'Rombel tidak bisa ditentukan dari KRS maupun kelas mahasiswa.',
                    blank($link?->id_feeder) => 'Kelas belum punya ID Feeder. Jalankan Sync Kelas Kuliah dulu.',
                    $kirim === [] && $keluar === [] && $tanpa !== [] => 'Tidak ada peserta yang ber-ID registrasi untuk dikirim.',
                    default => null,
                },
            ];
        })->filter()->values();
    }
}
