<?php

namespace App\Services\Siakad;

use App\Jobs\SyncPddiktiPenugasanDosenJob;
use App\Models\IamApiIntegration;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPenugasan;
use App\Models\Siakad\FeederSyncLog;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\IAM\Concerns\QueuesPddiktiSync;
use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Penugasan dosen dikelola PDDikti, jadi arahnya Feeder -> SIAKAD: yang tampil hanya yang baru
 * atau berbeda dari data lokal. Penugasan berlaku per tahun ajaran dan disimpan pada semester Ganjil.
 */
class FeederPenugasanSyncService implements QueuedPddiktiSyncService
{
    use MencatatAuditSync;
    use QueuesPddiktiSync;

    private const PER_BATCH = 500;

    private const MAKS_BATCH = 40;

    private const MAKS_RINCIAN = 100;

    public function __construct(private readonly NeoFeederService $neoFeeder)
    {
    }

    public function tahunAktif(): int
    {
        return (int) (TahunAkademik::where('is_active', true)->value('tahun_mulai') ?? now()->year);
    }

    /** @return array<int, int> */
    public function daftarTahun(): array
    {
        return TahunAkademik::where('tahun_mulai', '<=', $this->tahunAktif())
            ->distinct()->orderByDesc('tahun_mulai')->pluck('tahun_mulai')->map(fn ($t) => (int) $t)->all();
    }

    /**
     * Pratinjau satu batch Feeder (maks 500 baris) per request; tidak menulis apa pun.
     *
     * @return array{page: LengthAwarePaginator, batch: int, batch_total: ?int}
     */
    public function perluSync(int $tahun, ?string $search, int $page, int $limit, string $sort = 'asc', int $batch = 1, array $filter = []): array
    {
        // Cache singkat agar ganti halaman / cari tidak memanggil Feeder berulang.
        [$rows, $total] = Cache::remember("feeder_penugasan_{$tahun}_{$batch}", 300, fn () => [
            $this->batch($tahun, $batch - 1)[0],
            $this->fetchPddiktiCount('GetCountPenugasanSemuaDosen', "id_tahun_ajaran = '{$tahun}'"),
        ]);

        $items = $this->bandingkan($rows, $tahun)
            ->when($search, fn (Collection $c) => $c->filter(fn (array $i) => mb_stripos(implode(' ', [$i['nama_dosen'], $i['nidn'], $i['nomor_surat_tugas'], $i['halangan'], ...array_column($i['perubahan'], 'field')]), $search) !== false))
            ->when($filter['program_studi_id'] ?? null, fn (Collection $c, $v) => $c->where('program_studi_id', (int) $v))
            ->when(isset($filter['homebase']), fn (Collection $c) => $c->filter(fn (array $i) => $i['is_homebase'] === (bool) $filter['homebase']))
            ->when($filter['alasan'] ?? null, fn (Collection $c, $v) => $c->where('alasan', $v))
            ->when($filter['tmt_dari'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => $i['tmt_surat_tugas'] !== null && $i['tmt_surat_tugas'] >= $v))
            ->when($filter['tmt_sampai'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => $i['tmt_surat_tugas'] !== null && $i['tmt_surat_tugas'] <= $v))
            ->when($filter['surat_dari'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => $i['tanggal_surat_tugas'] !== null && $i['tanggal_surat_tugas'] >= $v))
            ->when($filter['surat_sampai'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => $i['tanggal_surat_tugas'] !== null && $i['tanggal_surat_tugas'] <= $v))
            ->when($filter['kesiapan'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => ($i['halangan'] === null) === ($v === 'siap')))
            ->sortBy('nama_dosen', SORT_NATURAL | SORT_FLAG_CASE, $sort === 'desc')
            ->values();

        return [
            'page' => new LengthAwarePaginator($items->forPage($page, $limit)->values(), $items->count(), $limit, $page),
            'batch' => $batch,
            'batch_total' => $total === null ? null : max(1, (int) ceil($total / self::PER_BATCH)),
        ];
    }

    public function progressPrefix(): string
    {
        return 'siakad-penugasan-pddikti-sync:';
    }

    public function syncLabel(): string
    {
        return 'penugasan dosen';
    }

    protected function jobClass(): string
    {
        return SyncPddiktiPenugasanDosenJob::class;
    }

    /** Prasyarat sync; `ready=false` pada yang wajib menahan sync. @return array<int, array<string, mixed>> */
    public function prasyarat(int $tahun): array
    {
        $item = fn (string $key, string $name, int $jumlah) => ['key' => $key, 'name' => $name, 'required' => true, 'ready' => $jumlah > 0, 'data_count' => $jumlah];

        return [
            $item('siakad_tahun_akademik', "Semester Ganjil {$tahun}", TahunAkademik::where('id_feeder', $tahun.'1')->count()),
            $item('siakad_dosen', 'Dosen ber-ID Feeder', Dosen::whereNotNull('id_feeder')->count()),
            $item('siakad_program_studi', 'Program studi ber-ID Feeder', ProgramStudi::whereNotNull('id_feeder')->count()),
        ];
    }

    /** Uji Koneksi: read-only, satu sampel. */
    public function testPddiktiConnection(string $action): array
    {
        if ($action !== 'GetListPenugasanDosen') {
            throw new ApiIntegrationSyncException('Action tes koneksi penugasan dosen tidak valid.');
        }

        try {
            $res = $this->neoFeeder->request($action, ['filter' => '', 'limit' => 1, 'offset' => 0]);
        } catch (\Throwable) {
            throw new ApiIntegrationSyncException('Koneksi Neo Feeder gagal. Periksa konfigurasi dan hak akses GetListPenugasanDosen.', 502);
        }
        $rows = $res['data'] ?? null;
        if ((int) ($res['error_code'] ?? -1) !== 0 || ! is_array($rows)) {
            throw new ApiIntegrationSyncException('Neo Feeder menolak permintaan GetListPenugasanDosen.', 502);
        }

        return ['action' => $action, 'data_count' => count($rows), 'sample_fields' => isset($rows[0]) ? array_keys($rows[0]) : [], 'read_only' => true];
    }

    /**
     * Dijalankan worker: ambil 500, simpan, baru ambil berikutnya.
     * Opsi: `tahun` (bawaan tahun aktif) dan `ids` (bawaan semua yang siap).
     */
    public function processPddikti(IamApiIntegration $integration, ?string $progressId = null): array
    {
        $progress = Cache::get($this->progressPrefix().$progressId, []);
        $tahun = (int) ($progress['options']['tahun'] ?? $this->tahunAktif());
        $ids = $progress['options']['ids'] ?? null;
        $this->actorId = $progress['requested_by'] ?? null;

        $semester = TahunAkademik::where('id_feeder', $tahun.'1')->first();
        if ($semester === null) {
            throw new ApiIntegrationSyncException("Semester Ganjil {$tahun} belum ada di Tahun Akademik.", 422);
        }

        $total = $this->fetchPddiktiCount('GetCountPenugasanSemuaDosen', "id_tahun_ajaran = '{$tahun}'");
        $hasil = ['processed' => 0, 'fetched' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'alasan_skip' => [], 'berhasil' => 0, 'gagal' => 0, 'rincian' => []];
        $dipakai = [];
        $ditemukan = [];
        $tidakValidTotal = 0;
        $this->updatePddiktiProgress($progressId, ['status' => 'running', 'phase' => 'reading', 'total' => $total, 'progress' => $total === null ? null : 0]);

        foreach ($this->halaman($tahun) as [$rows, $tidakValid]) {
            $items = $this->bandingkan($rows, $tahun, $dipakai)->when($ids !== null, fn (Collection $c) => $c->whereIn('id', $ids));

            // Tidak berubah atau tidak dipilih; yang tertahan dihitung di simpanItem().
            $hasil['skipped'] += count($rows) - $items->count();

            DB::transaction(function () use ($items, $semester, &$hasil, &$ditemukan): void {
                foreach ($items as $item) {
                    $ditemukan[] = $item['id'];
                    $this->simpanItem($item, $semester->id, $hasil);
                }
            });

            $hasil['processed'] += count($rows) + $tidakValid;
            $hasil['fetched'] = $hasil['processed'];
            if ($tidakValid > 0) {
                $tidakValidTotal += $tidakValid;
                $hasil['skipped'] += $tidakValid;
                $hasil['alasan_skip'][] = ['id' => null, 'pesan' => "{$tidakValid} baris Feeder tanpa ID registrasi."];
            }
            $this->updatePddiktiProgress($progressId, [
                'phase' => 'saving',
                'processed' => $hasil['processed'],
                'progress' => $this->pddiktiProgressPercent($hasil['processed'], $total),
                'message' => "Sudah memproses {$hasil['processed']} baris penugasan.",
            ]);
        }

        foreach (array_diff($ids ?? [], $ditemukan) as $id) {
            $hasil['alasan_skip'][] = ['id' => $id, 'pesan' => 'Data tidak ditemukan atau sudah tidak perlu sync.'];
        }
        $diam = $hasil['skipped'] - $hasil['gagal'] - $tidakValidTotal;
        if ($diam > 0) {
            $hasil['alasan_skip'][] = ['id' => null, 'pesan' => "{$diam} baris tidak berubah atau tidak dipilih."];
        }
        for ($i = 1; $i <= self::MAKS_BATCH; $i++) {
            Cache::forget("feeder_penugasan_{$tahun}_{$i}");
        }

        FeederSyncLog::create([
            'entity_type' => 'penugasan_dosen',
            'sync_type' => 'pull',
            'total_records' => $hasil['berhasil'] + $hasil['gagal'],
            'success_count' => $hasil['berhasil'],
            'failed_count' => $hasil['gagal'],
            'status' => $hasil['gagal'] === 0 ? 'success' : ($hasil['berhasil'] > 0 ? 'partial' : 'failed'),
            'details' => $hasil['rincian'],
            'synced_by' => $this->actorId,
            'completed_at' => now(),
        ]);

        return $hasil;
    }

    /** @param  array<string, mixed>  $item */
    private function simpanItem(array $item, int $semesterId, array &$hasil): void
    {
        if ($item['halangan'] === null) {
            $penugasan = DosenPenugasan::withTrashed()->firstOrNew([
                'dosen_id' => $item['dosen_id'],
                'program_studi_id' => $item['program_studi_id'],
                'tahun_akademik_id' => $semesterId,
            ]);
            $hasil[$penugasan->exists ? 'updated' : 'created']++;

            // Nilai kosong dari Feeder tidak menimpa data yang sudah ada.
            $penugasan->fill(array_filter([
                'nomor_surat_tugas' => $item['nomor_surat_tugas'],
                'tanggal_surat_tugas' => $item['tanggal_surat_tugas'],
                'tmt_surat_tugas' => $item['tmt_surat_tugas'],
                'is_homebase' => $item['is_homebase'],
            ], fn ($v) => $v !== null && $v !== ''));
            $penugasan->fill(['id_feeder' => $item['id'], 'sync_status' => 'synced', 'last_synced_at' => now()]);
            $penugasan->deleted_at = null;
            $this->simpanDenganAudit($penugasan);
        }

        $hasil[$item['halangan'] === null ? 'berhasil' : 'gagal']++;
        if ($item['halangan'] !== null) {
            $hasil['skipped']++;
            if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => $item['id'], 'pesan' => $item['halangan']];
            }
        }
        if (count($hasil['rincian']) < self::MAKS_RINCIAN) {
            $hasil['rincian'][] = ['id' => $item['id'], 'nama' => $item['nama_dosen'], 'status' => $item['halangan'] === null ? 'success' : 'failed', 'pesan' => $item['halangan']];
        }
    }

    /** @return \Generator<int, array{0: array<int, array<string, mixed>>, 1: int}> [baris valid, jumlah tidak valid] */
    private function halaman(int $tahun): \Generator
    {
        for ($i = 0; $i < self::MAKS_BATCH; $i++) {
            [$valid, $tidakValid] = $this->batch($tahun, $i);

            yield [$valid, $tidakValid];

            if (count($valid) + $tidakValid < self::PER_BATCH) {
                return;
            }
        }

        throw new FeederException('Data Feeder melebihi batas pengambilan.');
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: int} [baris valid, jumlah tidak valid] */
    private function batch(int $tahun, int $ke): array
    {
        $res = $this->neoFeeder->request('GetListPenugasanDosen', [
            'filter' => "id_tahun_ajaran = '{$tahun}'",
            'order' => 'id_registrasi_dosen',
            'limit' => self::PER_BATCH,
            'offset' => $ke * self::PER_BATCH,
        ]);
        if ((int) ($res['error_code'] ?? 0) !== 0) {
            throw new FeederException($res['error_desc'] ?? 'Feeder menolak permintaan.');
        }

        $batch = $res['data'] ?? null;
        if (! is_array($batch)) {
            throw new FeederException('Format respons Feeder tidak valid.');
        }
        $valid = array_values(array_filter($batch, fn ($row) => is_array($row) && ! empty($row['id_registrasi_dosen'])));

        return [$valid, count($batch) - count($valid)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>> hanya yang perlu sync
     */
    private function bandingkan(array $rows, int $tahun, array &$dipakai = []): Collection
    {
        $dosen = Dosen::whereNotNull('id_feeder')->pluck('id', 'id_feeder');
        $prodi = ProgramStudi::whereNotNull('id_feeder')->pluck('id', 'id_feeder');
        $lokal = DosenPenugasan::whereHas('tahunAkademik', fn ($q) => $q->where('id_feeder', $tahun.'1'))
            ->get()->keyBy(fn (DosenPenugasan $p) => $p->dosen_id.'-'.$p->program_studi_id);
        return collect($rows)->map(function (array $row) use ($dosen, $prodi, $lokal, &$dipakai) {
            $dosenId = $dosen[$row['id_dosen'] ?? ''] ?? null;
            $prodiId = $prodi[$row['id_prodi'] ?? ''] ?? null;
            $kunci = $dosenId && $prodiId ? "{$dosenId}-{$prodiId}" : null;

            $data = [
                'nomor_surat_tugas' => $row['nomor_surat_tugas'] ?? null,
                'tanggal_surat_tugas' => $this->tanggal($row['tanggal_surat_tugas'] ?? null),
                'tmt_surat_tugas' => $this->tanggal($row['mulai_surat_tugas'] ?? null),
                // null = Feeder tidak mengirimnya; data lokal tidak ditimpa.
                'is_homebase' => filled($row['a_sp_homebase'] ?? null) ? (string) $row['a_sp_homebase'] === '1' : null,
            ];

            $halangan = match (true) {
                ! empty($row['id_jns_keluar']) => 'Penugasan sudah berakhir di Feeder.',
                $dosenId === null => 'Dosen belum ada di SIAKAD. Sync dosen lebih dulu.',
                $prodiId === null => 'Bukan program studi di SIAKAD (unit kerja atau prodi belum ditarik).',
                isset($dipakai[$kunci]) => 'Penugasan ganda di Feeder untuk dosen dan prodi ini.',
                default => null,
            };

            $ada = $halangan === null ? ($lokal[$kunci] ?? null) : null;
            // Baris yang tertahan (mis. sudah berakhir) tidak boleh menutupi penugasan aktif.
            if ($kunci !== null && $halangan === null) {
                $dipakai[$kunci] = true;
            }

            $perubahan = $ada ? $this->perbedaan($ada, $data) : [];
            if ($ada && $perubahan === [] && $ada->id_feeder === ($row['id_registrasi_dosen'] ?? null)) {
                return null;
            }

            return $data + [
                'id' => (string) ($row['id_registrasi_dosen'] ?? ''),
                'dosen_id' => $dosenId,
                'program_studi_id' => $prodiId,
                'nama_dosen' => (string) ($row['nama_dosen'] ?? '-'),
                'nidn' => $row['nidn'] ?? null,
                'program_studi' => $row['nama_program_studi'] ?? null,
                'alasan' => $ada ? 'Berubah' : 'Baru',
                'perubahan' => $perubahan,
                'halangan' => $halangan,
            ];
        })->filter()->values();
    }

    /** @return array<int, array{field: string, lokal: string, feeder: string}> */
    private function perbedaan(DosenPenugasan $lokal, array $feeder): array
    {
        $beda = [];
        $kolom = ['nomor_surat_tugas' => 'No. surat', 'tanggal_surat_tugas' => 'Tanggal surat', 'tmt_surat_tugas' => 'TMT', 'is_homebase' => 'Homebase'];

        foreach ($kolom as $nama => $label) {
            $a = $lokal->{$nama};
            $a = $a instanceof \DateTimeInterface ? $a->format('Y-m-d') : (is_bool($a) ? ($a ? 'Ya' : 'Tidak') : (string) $a);
            $b = is_bool($feeder[$nama]) ? ($feeder[$nama] ? 'Ya' : 'Tidak') : (string) $feeder[$nama];
            if ($b !== '' && $a !== $b) {
                $beda[] = ['field' => $label, 'lokal' => $a, 'feeder' => $b];
            }
        }

        return $beda;
    }

    /** Feeder memakai dd-mm-yyyy. */
    private function tanggal(?string $nilai): ?string
    {
        return preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', (string) $nilai, $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }
}
