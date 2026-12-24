<?php

namespace App\Services\Siakad;

use App\Jobs\SyncPddiktiKelasKuliahJob;
use App\Models\IamApiIntegration;
use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPenugasan;
use App\Models\Siakad\FeederKelas;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\FeederMapping;
use App\Models\Siakad\FeederSyncLog;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\IAM\Concerns\QueuesPddiktiSync;
use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kelas kuliah beserta dosennya dikirim SIAKAD -> Neo Feeder. Sumbernya Distribusi Mengajar:
 * satu mata kuliah + satu rombel menjadi satu kelas Feeder; dosen mengikuti RPS tahun ajaran yang sama,
 * bila tidak ada mengikuti distribusi.
 */
class FeederKelasSyncService implements QueuedPddiktiSyncService
{
    use MencatatAuditSync;
    use QueuesPddiktiSync;

    private const PER_BATCH = 500;

    private const MAKS_RINCIAN = 100;

    private const RENCANA_PERTEMUAN = 16;

    private const EVALUASI_AKADEMIK = 1;

    public function __construct(private readonly NeoFeederService $neoFeeder, private readonly KelasSumberService $sumber)
    {
    }

    /** Semester aktif; bila belum ber-ID Feeder, semester terbaru yang ber-ID. */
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
        $tanggal = fn (Collection $c, string $kolom, string $batas, bool $dari) => $c->filter(
            fn (array $i) => $i[$kolom] !== null && ($dari ? substr($i[$kolom], 0, 10) >= $batas : substr($i[$kolom], 0, 10) <= $batas)
        );
        $search = $filter['search'] ?? null;

        $items = $this->daftar($semester)
            ->when($search, fn (Collection $c) => $c->filter(fn (array $i) => mb_stripos(implode(' ', [$i['nama_kelas'], $i['mata_kuliah'], $i['kode_mk'], $i['nama_feeder'], $i['halangan'], $i['pesan'], ...array_column($i['dosen'], 'nama')]), $search) !== false))
            ->when($filter['program_studi_id'] ?? null, fn (Collection $c, $v) => $c->where('program_studi_id', (int) $v))
            ->when($filter['alasan'] ?? null, fn (Collection $c, $v) => $c->where('alasan', $v))
            ->when($filter['kesiapan'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => ($i['halangan'] === null) === ($v === 'siap')))
            ->when($filter['sync_dari'] ?? null, fn (Collection $c, $v) => $tanggal($c, 'last_synced_at', $v, true))
            ->when($filter['sync_sampai'] ?? null, fn (Collection $c, $v) => $tanggal($c, 'last_synced_at', $v, false))
            ->sortBy('nama_kelas', SORT_NATURAL | SORT_FLAG_CASE, $sort === 'desc')
            ->values();

        $tampil = $items->forPage($page, $limit)->map(fn (array $i) => Arr::except($i, ['kunci', 'record', 'sidik_kelas', 'sidik_dosen'])
)->map(fn (array $i) => array_merge($i, ['dosen' => array_map(fn (array $d) => ['nama' => $d['nama'], 'sks' => $d['sks'], 'penugasan' => $d['id_registrasi'] !== null], $i['dosen'])]));

        return new LengthAwarePaginator($tampil->values(), $items->count(), $limit, $page);
    }

    public function progressPrefix(): string
    {
        return 'siakad-kelas-kuliah-pddikti-push:';
    }

    public function syncLabel(): string
    {
        return 'kelas kuliah';
    }

    protected function jobClass(): string
    {
        return SyncPddiktiKelasKuliahJob::class;
    }

    public function kirimAktif(): bool
    {
        return (bool) (config('services.neo_feeder.push_kelas_enabled') || config('services.neo_feeder.push_enabled'));
    }

    public function kirimDosenAktif(): bool
    {
        return (bool) (config('services.neo_feeder.push_pengajar_enabled') || config('services.neo_feeder.push_enabled'));
    }

    /** Prasyarat sync; `ready=false` pada yang wajib menahan sync. @return array<int, array<string, mixed>> */
    public function prasyarat(string $semester, string $mode = 'kirim'): array
    {
        $item = fn (string $key, string $name, int $jumlah) => ['key' => $key, 'name' => $name, 'required' => true, 'ready' => $jumlah > 0, 'data_count' => $jumlah];

        $daftar = [
            $item('siakad_tahun_akademik', "Semester {$semester} ber-ID Feeder", TahunAkademik::where('id_feeder', $semester)->count()),
            $item('siakad_program_studi', 'Program studi ber-ID Feeder', ProgramStudi::whereNotNull('id_feeder')->count()),
            $item('siakad_mata_kuliah', 'Mata kuliah ber-ID Feeder', MataKuliah::whereNotNull('id_feeder')->count()),
            $item('siakad_distribusi_mengajar', "Distribusi Mengajar aktif semester {$semester}", DistribusiMengajar::where('is_active', true)
                ->whereIn('tahun_akademik_id', TahunAkademik::where('id_feeder', $semester)->select('id'))->count()),
        ];
        // Tarik ID hanya membaca Feeder, jadi saklar kirim tidak disyaratkan.
        if ($mode !== 'tarik') {
            $daftar[] = $item('neo_feeder_push', 'Kirim kelas ke Feeder diaktifkan di server', $this->kirimAktif() ? 1 : 0);
            // Tidak menahan kirim kelas: dosen yang belum siap menyusul pada sync berikutnya.
            $tahun = (int) substr($semester, 0, 4);
            $daftar[] = ['required' => false] + $item('siakad_penugasan_dosen', "Penugasan dosen {$tahun} ber-ID Feeder", DosenPenugasan::whereNotNull('id_feeder')
                ->whereHas('tahunAkademik', fn ($q) => $q->where('tahun_mulai', $tahun))->count());
            $daftar[] = ['required' => false] + $item('neo_feeder_push_dosen', 'Kirim dosen pengajar ke Feeder diaktifkan di server', $this->kirimDosenAktif() ? 1 : 0);
        }

        return $daftar;
    }

    /** Uji Koneksi: read-only, satu sampel. */
    public function testPddiktiConnection(string $action): array
    {
        if ($action !== 'GetListKelasKuliah') {
            throw new ApiIntegrationSyncException('Action tes koneksi kelas kuliah tidak valid.');
        }

        try {
            $res = $this->neoFeeder->request($action, ['filter' => '', 'limit' => 1, 'offset' => 0]);
        } catch (\Throwable) {
            throw new ApiIntegrationSyncException('Koneksi Neo Feeder gagal. Periksa konfigurasi dan hak akses GetListKelasKuliah.', 502);
        }
        $rows = $res['data'] ?? null;
        if ((int) ($res['error_code'] ?? -1) !== 0 || ! is_array($rows)) {
            throw new ApiIntegrationSyncException('Neo Feeder menolak permintaan GetListKelasKuliah.', 502);
        }

        return ['action' => $action, 'data_count' => count($rows), 'sample_fields' => isset($rows[0]) ? array_keys($rows[0]) : [], 'read_only' => true];
    }

    /**
     * Dijalankan worker. Kirim ke Feeder tidak bisa di-rollback, jadi tiap kelas disimpan
     * sebelum kelas berikutnya dikirim. Opsi: `semester` dan `ids`.
     */
    public function processPddikti(IamApiIntegration $integration, ?string $progressId = null): array
    {
        $progress = Cache::get($this->progressPrefix().$progressId, []);
        $semester = (string) ($progress['options']['semester'] ?? $this->semesterAktif());
        // Tanpa pilihan tidak ada yang dikirim.
        $ids = $progress['options']['ids'] ?? [];
        $this->actorId = $progress['requested_by'] ?? null;

        $tarik = ($progress['options']['mode'] ?? 'kirim') === 'tarik';

        if (! $tarik && ! $this->kirimAktif()) {
            throw new ApiIntegrationSyncException(NeoFeederService::PESAN_PUSH_NONAKTIF, 422);
        }

        $daftar = $this->daftar($semester)->whereIn('id', $ids)->values();
        $total = $daftar->count();
        $hasil = ['processed' => 0, 'fetched' => $total, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'alasan_skip' => [], 'berhasil' => 0, 'gagal' => 0, 'rincian' => []];

        foreach (array_diff($ids, $daftar->pluck('id')->all()) as $id) {
            $hasil['skipped']++;
            $hasil['alasan_skip'][] = ['id' => $id, 'pesan' => 'Kelas tidak ditemukan atau sudah tidak perlu sync.'];
        }
        $this->updatePddiktiProgress($progressId, ['status' => 'running', 'phase' => 'reading', 'total' => $total, 'progress' => 0]);

        foreach ($daftar as $item) {
            try {
                $tarik ? $this->tarikId($item, $semester, $hasil) : $this->kirim($item, $semester, $hasil);
            } catch (\Throwable $e) {
                // Satu kelas gagal disimpan tidak menghentikan yang lain; sync ulang akan menautkannya.
                Log::warning('Simpan hasil kirim kelas gagal', ['kelas' => $item['id'], 'exception' => $e]);
                $this->catatGagal($hasil, $item['id'], $item['nama_kelas'], 'Kelas gagal diproses. Coba sync ulang.');
            }
            $hasil['processed']++;
            $this->updatePddiktiProgress($progressId, [
                'phase' => 'saving',
                'processed' => $hasil['processed'],
                'progress' => $this->pddiktiProgressPercent($hasil['processed'], $total),
                'message' => "Sudah memproses {$hasil['processed']} dari {$total} kelas.",
            ]);
        }

        FeederSyncLog::create([
            'entity_type' => 'kelas',
            'sync_type' => $tarik ? 'pull' : 'push',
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

    /** @param  array<string, mixed>  $item */
    private function kirim(array $item, string $semester, array &$hasil): void
    {
        // Sidik diambil dari data yang dibaca sebelum kirim; perubahan sesudahnya tetap terbaca `berubah`.
        if ($item['halangan'] !== null) {
            $this->catatGagal($hasil, $item['id'], $item['nama_kelas'], $item['halangan']);

            return;
        }
        $link = $this->link($item);
        $aksi = 'updated';
        $record = $item['record'];

        try {
            if (filled($link->id_feeder)) {
                $this->panggil('UpdateKelasKuliah', ['key' => ['id_kelas_kuliah' => $link->id_feeder], 'record' => $record]);
            } else {
                // Cari dulu agar kelas yang sudah ada di Feeder ditautkan, bukan digandakan.
                $sama = $this->cariDiFeeder($record);
                if (count($sama) > 1) {
                    throw new FeederException('Kelas ganda di Feeder; rapikan di Feeder lebih dulu.');
                }
                $idFeeder = (string) ($sama === []
                    ? ($this->panggil('InsertKelasKuliah', ['record' => $record])['id_kelas_kuliah'] ?? '')
                    : ($sama[0]['id_kelas_kuliah'] ?? ''));
                if ($idFeeder === '') {
                    throw new FeederException('Feeder tidak mengembalikan ID kelas.');
                }
                if ($this->dipakaiKelasLain($idFeeder, $link)) {
                    throw new FeederException('ID kelas Feeder sudah dipakai kelas lain (kemungkinan kelas ganda).');
                }
                // ID disimpan sebelum langkah berikutnya agar tidak hilang bila langkah itu gagal.
                $link->id_feeder = $idFeeder;
                $this->simpanDenganAudit($link);
                if ($sama !== []) {
                    $this->panggil('UpdateKelasKuliah', ['key' => ['id_kelas_kuliah' => $idFeeder], 'record' => $record]);
                } else {
                    $aksi = 'created';
                }
            }
        } catch (\Throwable $e) {
            $pesan = $this->pesanAman($e, $item);
            $this->simpanStatus($link, $pesan);
            $this->catatGagal($hasil, $item['id'], $item['nama_kelas'], $pesan);

            return;
        }

        $link->sidik_kelas = $item['sidik_kelas'];
        [$galat, $tertunda] = $this->kirimDosen($link, $item);
        $link->last_synced_at = now();
        $this->simpanDenganAudit($link);

        $pesan = $galat ? implode(' ', $galat) : null;
        $this->simpanStatus($link, $pesan);
        $hasil[$aksi]++;
        if ($pesan !== null) {
            // Kelas sudah berubah di Feeder tetapi ada dosen yang ditolak.
            $hasil['gagal']++;
            if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => $item['id'], 'pesan' => $pesan];
            }
        } else {
            $hasil['berhasil']++;
            if ($tertunda !== null && count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => null, 'pesan' => "{$item['nama_kelas']}: kelas terkirim, {$tertunda}"];
            }
        }
        $this->catatRincian($hasil, $item['id'], $item['nama_kelas'], $pesan);
    }

    /**
     * Kirim dosen ke kelas yang sudah ber-ID. Sidik dosen hanya disimpan bila semuanya terkirim.
     *
     * @return array{0: array<int, string>, 1: string|null} [galat, alasan bila ada dosen yang menyusul]
     */
    private function kirimDosen(FeederKelas $link, array $item): array
    {
        $link->sidik_dosen = null;
        if (! $this->kirimDosenAktif()) {
            return [[], 'kirim dosen masih nonaktif di server.'];
        }
        $galat = [];
        $terkirim = $link->dosen_feeder ?? [];
        $tanpa = [];
        foreach ($item['dosen'] as $dosen) {
            if ($dosen['id_registrasi'] === null) {
                $tanpa[] = $dosen['nama'];

                continue;
            }
            try {
                $record = [
                    'id_registrasi_dosen' => $dosen['id_registrasi'],
                    'id_kelas_kuliah' => $link->id_feeder,
                    'sks_substansi_total' => $dosen['sks'],
                    'rencana_minggu_pertemuan' => self::RENCANA_PERTEMUAN,
                    // Realisasi tidak dikirim: baru diketahui setelah perkuliahan berjalan.
                    'id_jenis_evaluasi' => self::EVALUASI_AKADEMIK,
                ];
                $idAjar = $this->cariPengajar($link->id_feeder, $dosen['id_registrasi']);
                if ($idAjar === null) {
                    $idAjar = (string) ($this->panggil('InsertDosenPengajarKelasKuliah', ['record' => $record])['id_aktivitas_mengajar'] ?? '');
                    if ($idAjar === '') {
                        throw new FeederException('Feeder tidak mengembalikan ID aktivitas mengajar.');
                    }
                } else {
                    $this->panggil('UpdateDosenPengajarKelasKuliah', ['key' => ['id_aktivitas_mengajar' => $idAjar], 'record' => $record]);
                }
                $terkirim[$dosen['dosen_id']] = $idAjar;
                $link->dosen_feeder = $terkirim;
                $this->simpanDenganAudit($link);
            } catch (\Throwable $e) {
                $galat[] = "[{$dosen['nama']}] {$this->pesanAman($e, $item)}";
            }
        }
        $tertunda = match (true) {
            $item['dosen'] === [] => 'belum ada dosen di distribusi mengajar.',
            $tanpa !== [] => 'belum ada ID penugasan untuk '.implode(', ', $tanpa).'.',
            default => null,
        };
        if (! $galat && $tertunda === null) {
            $link->sidik_dosen = $item['sidik_dosen'];
        }

        return [$galat, $tertunda];
    }

    /** Tautkan ke kelas Feeder yang sama. Feeder hanya dibaca; yang tidak ketemu dibiarkan apa adanya. */
    private function tarikId(array $item, string $semester, array &$hasil): void
    {
        if ($item['id_feeder'] !== null) {
            // Tidak ada yang perlu ditarik: dilewati, bukan gagal.
            $hasil['skipped']++;
            if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => null, 'pesan' => "{$item['nama_kelas']}: sudah punya ID Feeder."];
            }

            return;
        }
        $pesan = $item['halangan'];
        if ($pesan === null) {
            try {
                $link = $this->link($item);
                $sama = $this->cariDiFeeder($item['record']);
                $idFeeder = count($sama) === 1 ? (string) ($sama[0]['id_kelas_kuliah'] ?? '') : '';
                $pesan = match (true) {
                    $sama === [] => 'Belum ada di Feeder.',
                    count($sama) > 1 => 'Kelas ganda di Feeder; rapikan di Feeder lebih dulu.',
                    $idFeeder === '' => 'Feeder tidak mengembalikan ID kelas.',
                    $this->dipakaiKelasLain($idFeeder, $link) => 'ID kelas Feeder sudah dipakai kelas lain.',
                    default => null,
                };
                if ($pesan === null) {
                    $link->fill(['id_feeder' => $idFeeder, 'sidik_kelas' => $item['sidik_kelas'], 'last_synced_at' => now()]);
                    $this->simpanDenganAudit($link);
                    $this->simpanStatus($link, null);
                }
            } catch (\Throwable $e) {
                $pesan = $this->pesanAman($e, $item);
            }
        }
        if ($pesan !== null) {
            $this->catatGagal($hasil, $item['id'], $item['nama_kelas'], $pesan);

            return;
        }
        $hasil['berhasil']++;
        $hasil['updated']++;
        $this->catatRincian($hasil, $item['id'], $item['nama_kelas'], null);
    }

    private function link(array $item): FeederKelas
    {
        return FeederKelas::firstOrNew($item['kunci']);
    }

    private function pesanAman(\Throwable $e, array $item): string
    {
        if ($e instanceof FeederException) {
            return $e->getMessage();
        }
        // Pesan asli bisa memuat URL Feeder: hanya masuk log server.
        Log::warning('Sync kelas Feeder gagal', ['kelas' => $item['id'], 'exception' => $e]);

        return 'Kirim ke Neo Feeder gagal. Periksa koneksi lalu sync ulang.';
    }

    private function dipakaiKelasLain(string $idFeeder, FeederKelas $link): bool
    {
        return FeederKelas::where('id_feeder', $idFeeder)->when($link->exists, fn ($q) => $q->whereKeyNot($link->id))->exists();
    }

    private function simpanStatus(FeederKelas $link, ?string $pesan): void
    {
        if (! $link->exists) {
            $this->simpanDenganAudit($link);
        }
        $mapping = ['sync_status' => $pesan === null ? 'synced' : 'failed', 'last_synced_at' => now(), 'error_message' => $pesan];
        if (filled($link->id_feeder)) {
            $mapping['feeder_id'] = $link->id_feeder;
        }
        $this->simpanDenganAudit(FeederMapping::firstOrNew(['entity_type' => 'kelas_kuliah', 'local_id' => $link->id])->fill($mapping));
    }

    private function catatGagal(array &$hasil, string $id, string $nama, string $pesan): void
    {
        $hasil['gagal']++;
        $hasil['skipped']++;
        if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
            $hasil['alasan_skip'][] = ['id' => $id, 'pesan' => $pesan];
        }
        $this->catatRincian($hasil, $id, $nama, $pesan);
    }

    private function catatRincian(array &$hasil, string $id, string $nama, ?string $pesan): void
    {
        if (count($hasil['rincian']) < self::MAKS_RINCIAN) {
            $hasil['rincian'][] = ['id' => $id, 'nama' => $nama, 'status' => $pesan === null ? 'success' : 'failed', 'pesan' => $pesan];
        }
    }

    /** @return mixed isi `data` respons Feeder */
    private function panggil(string $action, array $params): mixed
    {
        $res = $this->neoFeeder->request($action, $params);
        if ((int) ($res['error_code'] ?? -1) !== 0) {
            // error_desc bisa memuat detail internal Feeder: hanya masuk log server.
            Log::warning('Feeder menolak permintaan kelas', ['action' => $action, 'error_code' => $res['error_code'] ?? null, 'error_desc' => $res['error_desc'] ?? null]);
            $kode = (int) ($res['error_code'] ?? -1);
            throw new FeederException("Feeder menolak {$action} (kode {$kode}). Periksa data kelas; rinciannya ada di log server.");
        }

        return $res['data'] ?? null;
    }

    private function cariPengajar(string $idKelas, string $idRegistrasi): ?string
    {
        if (! preg_match('/^[A-Za-z0-9-]+$/', $idKelas)) {
            throw new FeederException('ID kelas Feeder tidak valid.');
        }
        $rows = $this->panggil('GetDosenPengajarKelasKuliah', ['filter' => "id_kelas_kuliah = '{$idKelas}'", 'limit' => 100, 'offset' => 0]);
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) >= 100) {
            throw new FeederException('Respons daftar pengajar Feeder tidak dapat diverifikasi.');
        }
        // Baris rusak tidak boleh dianggap "belum ada", karena berujung pengajar ganda.
        foreach ($rows as $r) {
            if (! is_array($r) || blank($r['id_registrasi_dosen'] ?? null) || blank($r['id_aktivitas_mengajar'] ?? null)) {
                throw new FeederException('Respons daftar pengajar Feeder tidak dapat diverifikasi.');
            }
        }
        foreach ($rows as $r) {
            if ($r['id_registrasi_dosen'] === $idRegistrasi) {
                return (string) $r['id_aktivitas_mengajar'];
            }
        }

        return null;
    }

    /** @return array<int, array<string, mixed>> kelas Feeder dengan prodi, mata kuliah, semester, dan nama yang sama */
    private function cariDiFeeder(array $record): array
    {
        $rows = $this->panggil('GetListKelasKuliah', [
            'filter' => "id_semester = '{$record['id_semester']}' and id_matkul = '{$record['id_matkul']}'",
            'limit' => self::PER_BATCH,
            'offset' => 0,
        ]);
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) >= self::PER_BATCH) {
            throw new FeederException('Respons daftar kelas Feeder tidak dapat diverifikasi.');
        }
        foreach ($rows as $r) {
            if (! is_array($r) || blank($r['id_kelas_kuliah'] ?? null)) {
                throw new FeederException('Respons daftar kelas Feeder tidak dapat diverifikasi.');
            }
        }

        return array_values(array_filter($rows, fn ($r) => ($r['id_prodi'] ?? null) === $record['id_prodi']
            && mb_strtoupper(trim((string) ($r['nama_kelas_kuliah'] ?? ''))) === $record['nama_kelas_kuliah']));
    }

    /** @return Collection<int, array<string, mixed>> hanya yang perlu sync */
    private function daftar(string $semester): Collection
    {
        $ta = TahunAkademik::where('id_feeder', $semester)->first();
        if (! $ta) {
            return collect();
        }
        $distribusi = DistribusiMengajar::with(['mataKuliah', 'programStudi'])
            ->where('tahun_akademik_id', $ta->id)->where('is_active', true)->get()
            ->filter(fn ($d) => $d->mataKuliah);
        $rombel = MasterKelas::whereIn('id', $distribusi->flatMap(fn ($d) => $d->kelas_ids ?? [])->unique())->get()->keyBy('id');
        $links = FeederKelas::where('tahun_akademik_id', $ta->id)->get()->keyBy(fn ($l) => "{$l->mata_kuliah_id}-{$l->master_kelas_id}");
        $mapping = FeederMapping::where('entity_type', 'kelas_kuliah')->whereIn('local_id', $links->pluck('id'))->get()->keyBy('local_id');
        // Kapasitas opsional di Feeder: dikirim hanya bila jadwal kelasnya sudah dibuat.
        $kapasitas = Kelas::with('rombels')->where('tahun_akademik_id', $ta->id)->get()
            ->flatMap(fn (Kelas $k) => $k->rombels->mapWithKeys(fn ($r) => ["{$k->mata_kuliah_id}-{$r->id}" => (int) $k->kapasitas]));

        $items = collect();
        foreach ($distribusi as $d) {
            foreach ($d->kelas_ids ?? [] as $rombelId) {
                $kunci = "{$d->mata_kuliah_id}-".(int) $rombelId;
                if ($rombel->has((int) $rombelId) && ! $items->has($kunci)) {
                    $items->put($kunci, [$d, $rombel[(int) $rombelId]]);
                }
            }
        }

        $pengajar = $items->map(fn (array $i) => $this->sumber->dosenWajib($i[0]->mata_kuliah_id, $ta->id, [$i[0]->program_studi_id], [$i[1]->id]));
        $semuaDosen = $pengajar->filter()->flatMap(fn (array $p) => [$p['dosen_id'], ...$p['team_teaching_dosen_ids']])->unique();
        $dosen = Dosen::whereIn('id', $semuaDosen)->get()->keyBy('id');
        $penugasan = DosenPenugasan::whereIn('dosen_id', $semuaDosen)->whereNotNull('id_feeder')
            ->whereHas('tahunAkademik', fn ($q) => $q->where('tahun_mulai', $ta->tahun_mulai))->get()->groupBy('dosen_id');

        // Nama sama pada prodi dan mata kuliah yang sama akan dianggap satu kelas oleh Feeder.
        $kembar = $items->countBy(fn (array $i) => "{$i[0]->program_studi_id}|{$i[0]->mata_kuliah_id}|{$this->namaFeeder($i[1]->nama_kelas)}");

        return $items->map(function (array $i, string $kunci) use ($ta, $semester, $links, $mapping, $kapasitas, $pengajar, $dosen, $penugasan, $kembar) {
            [$d, $r] = $i;
            $nama = $this->namaFeeder($r->nama_kelas);
            $record = [
                'id_prodi' => (string) $d->programStudi?->id_feeder,
                'id_semester' => $semester,
                'id_matkul' => (string) $d->mataKuliah->id_feeder,
                'nama_kelas_kuliah' => $nama,
            ] + ($kapasitas->has($kunci) ? ['kapasitas' => $kapasitas[$kunci]] : []);

            $p = $pengajar[$kunci];
            $daftarDosen = collect($p ? [$p['dosen_id'], ...$p['team_teaching_dosen_ids']] : [])
                ->filter(fn (int $id) => $dosen->has($id))
                ->map(fn (int $id) => [
                    'dosen_id' => $id,
                    'nama' => $dosen[$id]->nama_lengkap,
                    'sks' => (float) ($p['sks_dosen'][$id] ?? $d->mataKuliah->total_sks),
                    // Prodi kelas lalu homebase didahulukan.
                    'id_registrasi' => $penugasan->get($id)?->sortByDesc(fn ($x) => [(int) ($x->program_studi_id === $d->program_studi_id), (int) $x->is_homebase])->first()?->id_feeder,
                ])->values()->all();

            $link = $links[$kunci] ?? null;
            $m = $link ? ($mapping[$link->id] ?? null) : null;
            $sidikKelas = sha1(json_encode($record));
            $sidikDosen = sha1(json_encode($daftarDosen));
            $alasan = match (true) {
                $m?->sync_status === 'failed' => 'gagal',
                blank($link?->id_feeder) => 'baru',
                $link->sidik_kelas !== $sidikKelas || ($link->sidik_dosen !== null && $link->sidik_dosen !== $sidikDosen) => 'berubah',
                $link->sidik_dosen === null => 'dosen',
                default => null,
            };
            if ($alasan === null) {
                return null;
            }
            $tanpa = array_column(array_filter($daftarDosen, fn ($x) => $x['id_registrasi'] === null), 'nama');

            return [
                'id' => $kunci,
                'kunci' => ['tahun_akademik_id' => $ta->id, 'mata_kuliah_id' => $d->mata_kuliah_id, 'master_kelas_id' => $r->id],
                'record' => $record,
                'sidik_kelas' => $sidikKelas,
                'sidik_dosen' => $sidikDosen,
                'id_feeder' => $link?->id_feeder,
                'nama_kelas' => "{$d->mataKuliah->nama} {$r->nama_kelas}",
                'rombel' => $r->nama_kelas,
                'nama_feeder' => $nama,
                'mata_kuliah' => $d->mataKuliah->nama,
                'kode_mk' => $d->mataKuliah->kode_mk,
                'program_studi' => $d->programStudi?->nama,
                'program_studi_id' => $d->program_studi_id,
                'dosen' => $daftarDosen,
                'last_synced_at' => $link?->last_synced_at?->toIso8601String(),
                'alasan' => $alasan,
                'pesan' => match (true) {
                    $alasan === 'gagal' => $m->error_message,
                    $daftarDosen === [] => 'Belum ada dosen di distribusi mengajar.',
                    $tanpa !== [] => 'Dosen menyusul, belum ada ID penugasan: '.implode(', ', $tanpa).'.',
                    default => null,
                },
                'halangan' => match (true) {
                    $nama === null => 'Nama rombel harus diakhiri kode, mis. 25A (maks 5 karakter).',
                    ! preg_match('/^[A-Za-z0-9-]+$/', $record['id_prodi']) => 'Program studi belum punya ID Feeder.',
                    ! preg_match('/^[A-Za-z0-9-]+$/', $record['id_matkul']) => 'Mata kuliah belum punya ID Feeder.',
                    ! preg_match('/^\d{5}$/', $semester) => 'ID semester Feeder tidak valid.',
                    $kembar["{$d->program_studi_id}|{$d->mata_kuliah_id}|{$nama}"] > 1 => 'Dua rombel menghasilkan nama kelas Feeder yang sama.',
                    default => null,
                },
            ];
        })->filter()->values();
    }

    /** Feeder membatasi nama kelas 5 karakter: diambil kata terakhir nama rombel atau nama kelas (25A, A, 1). */
    private function namaFeeder(?string $sumber): ?string
    {
        $kata = preg_split('/[\s-]+/', trim((string) $sumber)) ?: [];
        $akhir = mb_strtoupper((string) end($kata));

        return preg_match('/^(\d{2}[A-Z]{1,3}|[A-Z]|\d{1,2})$/', $akhir) ? $akhir : null;
    }
}
