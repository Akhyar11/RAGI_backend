<?php

namespace App\Services\Siakad;

use App\Jobs\SyncPddiktiKelasKuliahJob;
use App\Models\IamApiIntegration;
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
use App\Services\AuditLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kelas kuliah dikirim SIAKAD -> Neo Feeder. Yang tampil hanya kelas yang belum punya ID Feeder,
 * gagal, atau berubah sejak sync terakhir.
 */
class FeederKelasSyncService implements QueuedPddiktiSyncService
{
    use MencatatAuditSync;
    use QueuesPddiktiSync;

    private const PER_BATCH = 500;

    private const MAKS_RINCIAN = 100;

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
            ->when($search, fn (Collection $c) => $c->filter(fn (array $i) => mb_stripos(implode(' ', [$i['nama_kelas'], $i['kode_kelas'], $i['mata_kuliah'], $i['kode_mk'], $i['nama_feeder'], $i['halangan'], $i['pesan']]), $search) !== false))
            ->when($filter['program_studi_id'] ?? null, fn (Collection $c, $v) => $c->where('program_studi_id', (int) $v))
            ->when($filter['alasan'] ?? null, fn (Collection $c, $v) => $c->where('alasan', $v))
            ->when($filter['kesiapan'] ?? null, fn (Collection $c, $v) => $c->filter(fn (array $i) => ($i['halangan'] === null) === ($v === 'siap')))
            ->when(isset($filter['kapasitas_dari']), fn (Collection $c) => $c->where('kapasitas', '>=', (int) $filter['kapasitas_dari']))
            ->when(isset($filter['kapasitas_sampai']), fn (Collection $c) => $c->where('kapasitas', '<=', (int) $filter['kapasitas_sampai']))
            ->when($filter['diubah_dari'] ?? null, fn (Collection $c, $v) => $tanggal($c, 'updated_at', $v, true))
            ->when($filter['diubah_sampai'] ?? null, fn (Collection $c, $v) => $tanggal($c, 'updated_at', $v, false))
            ->when($filter['sync_dari'] ?? null, fn (Collection $c, $v) => $tanggal($c, 'last_synced_at', $v, true))
            ->when($filter['sync_sampai'] ?? null, fn (Collection $c, $v) => $tanggal($c, 'last_synced_at', $v, false))
            ->sortBy('nama_kelas', SORT_NATURAL | SORT_FLAG_CASE, $sort === 'desc')
            ->values();

        return new LengthAwarePaginator($items->forPage($page, $limit)->values(), $items->count(), $limit, $page);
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

    /** Prasyarat sync; `ready=false` pada yang wajib menahan sync. @return array<int, array<string, mixed>> */
    public function prasyarat(string $semester, string $mode = 'kirim'): array
    {
        $item = fn (string $key, string $name, int $jumlah) => ['key' => $key, 'name' => $name, 'required' => true, 'ready' => $jumlah > 0, 'data_count' => $jumlah];

        $daftar = [
            $item('siakad_tahun_akademik', "Semester {$semester} ber-ID Feeder", TahunAkademik::where('id_feeder', $semester)->count()),
            $item('siakad_program_studi', 'Program studi ber-ID Feeder', ProgramStudi::whereNotNull('id_feeder')->count()),
            $item('siakad_mata_kuliah', 'Mata kuliah ber-ID Feeder', MataKuliah::whereNotNull('id_feeder')->count()),
        ];
        // Tarik ID hanya membaca Feeder, jadi saklar kirim tidak disyaratkan.
        if ($mode !== 'tarik') {
            $daftar[] = $item('neo_feeder_push', 'Kirim kelas ke Feeder diaktifkan di server', $this->kirimAktif() ? 1 : 0);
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
                Log::warning('Simpan hasil kirim kelas gagal', ['kelas_id' => $item['id'], 'exception' => $e]);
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
        // Perubahan yang terjadi selama pengiriman harus tetap terbaca sebagai `berubah`.
        $dibacaPada = now();
        $kelas = Kelas::with(['mataKuliah', 'programStudi', 'rombels'])->findOrFail($item['id']);
        $galat = $item['halangan'] !== null ? [$item['halangan']] : [];
        $aksi = 'updated';

        $targets = $galat ? [] : $this->targets($kelas, $semester);
        if (count($targets) > 1 && in_array('', array_column($targets, 'id_feeder'), true)
            && filled($kelas->id_feeder) && ! in_array((string) $kelas->id_feeder, array_column($targets, 'id_feeder'), true)) {
            $galat[] = 'ID Feeder lama belum terpasang ke rombel. Jalankan Tarik ID; bila tetap tidak cocok, samakan nama kelas di Feeder dengan salah satu rombel.';
            $targets = [];
        }

        $terkirim = 0;
        foreach ($targets as $target) {
            try {
                $record = $this->record($target, $semester, $kelas);
                $idFeeder = $target['id_feeder'];

                if ($idFeeder !== '') {
                    $this->panggil('UpdateKelasKuliah', ['key' => ['id_kelas_kuliah' => $idFeeder], 'record' => $record]);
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
                    if ($this->dipakaiKelasLain($idFeeder, $kelas->id)) {
                        throw new FeederException('ID kelas Feeder sudah dipakai kelas lain (kemungkinan kelas ganda).');
                    }
                    if ($sama !== []) {
                        $this->panggil('UpdateKelasKuliah', ['key' => ['id_kelas_kuliah' => $idFeeder], 'record' => $record]);
                    } else {
                        $aksi = 'created';
                    }
                }
                // Disimpan per rombel: kegagalan rombel berikutnya tidak menghilangkan ID ini.
                $this->simpanId($kelas, $target, $idFeeder);
                $terkirim++;
            } catch (FeederException $e) {
                $galat[] = $this->labelGalat($target, $e->getMessage());
            } catch (\Throwable $e) {
                // Pesan asli bisa memuat URL Feeder: hanya masuk log server.
                Log::warning('Kirim kelas ke Feeder gagal', ['kelas_id' => $kelas->id, 'exception' => $e]);
                $galat[] = $this->labelGalat($target, 'Kirim ke Neo Feeder gagal. Periksa koneksi lalu sync ulang.');
            }
        }

        $pesan = $galat ? implode(' ', $galat) : null;
        if ($pesan === null) {
            $this->selaraskanIdKelas($kelas, $semester);
        }
        $this->simpanStatus($kelas, $pesan, $dibacaPada);

        if ($pesan !== null && $terkirim > 0) {
            // Sebagian rombel sudah berubah di Feeder: tetap dihitung, sekaligus dilaporkan gagal.
            $hasil[$aksi]++;
            $hasil['gagal']++;
            if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => $kelas->id, 'pesan' => $pesan];
            }
            $this->catatRincian($hasil, $kelas->id, $kelas->nama_kelas, $pesan);

            return;
        }
        if ($pesan !== null) {
            $this->catatGagal($hasil, $kelas->id, $kelas->nama_kelas, $pesan);

            return;
        }

        $hasil['berhasil']++;
        $hasil[$aksi]++;
        $this->catatRincian($hasil, $kelas->id, $kelas->nama_kelas, null);
    }

    /** Tautkan kelas lokal ke kelas Feeder yang sama. Feeder hanya dibaca; yang tidak ketemu dibiarkan apa adanya. */
    private function tarikId(array $item, string $semester, array &$hasil): void
    {
        $dibacaPada = now();
        $kelas = Kelas::with(['mataKuliah', 'programStudi', 'rombels'])->findOrFail($item['id']);
        $galat = $item['halangan'] !== null ? [$item['halangan']] : [];
        $targets = $galat ? [] : $this->targets($kelas, $semester);
        if (! $galat && collect($targets)->every(fn (array $t) => $t['id_feeder'] !== '')) {
            // Tidak ada yang perlu ditarik: dilewati, bukan gagal.
            $this->selaraskanIdKelas($kelas, $semester);
            $hasil['skipped']++;
            if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => null, 'pesan' => "{$kelas->nama_kelas}: sudah punya ID Feeder."];
            }

            return;
        }
        // Bila sebagian sudah tertaut, perubahan yang belum dikirim tidak boleh ikut dianggap sinkron.
        $adaTautanLama = collect($targets)->contains(fn (array $t) => $t['id_feeder'] !== '');

        $tersimpan = 0;
        foreach ($galat ? [] : $targets as $target) {
            if ($target['id_feeder'] !== '') {
                continue;
            }
            try {
                $sama = $this->cariDiFeeder($this->record($target, $semester, $kelas));
                $idFeeder = count($sama) === 1 ? (string) ($sama[0]['id_kelas_kuliah'] ?? '') : '';
                $pesan = match (true) {
                    $sama === [] => 'Belum ada di Feeder.',
                    count($sama) > 1 => 'Kelas ganda di Feeder; rapikan di Feeder lebih dulu.',
                    $idFeeder === '' => 'Feeder tidak mengembalikan ID kelas.',
                    $this->dipakaiKelasLain($idFeeder, $kelas->id) => 'ID kelas Feeder sudah dipakai kelas lain.',
                    default => null,
                };
                if ($pesan !== null) {
                    $galat[] = $this->labelGalat($target, $pesan);

                    continue;
                }
                $this->simpanId($kelas, $target, $idFeeder);
                $tersimpan++;
            } catch (FeederException $e) {
                $galat[] = $this->labelGalat($target, $e->getMessage());
            } catch (\Throwable $e) {
                Log::warning('Tarik ID kelas dari Feeder gagal', ['kelas_id' => $kelas->id, 'exception' => $e]);
                $galat[] = $this->labelGalat($target, 'Tarik ID dari Neo Feeder gagal. Periksa koneksi lalu coba lagi.');
            }
        }

        if ($galat) {
            $pesan = implode(' ', $galat);
            $hasil[$tersimpan > 0 ? 'updated' : 'skipped']++;
            $hasil['gagal']++;
            if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
                $hasil['alasan_skip'][] = ['id' => $kelas->id, 'pesan' => $pesan];
            }
            $this->catatRincian($hasil, $kelas->id, $kelas->nama_kelas, $pesan);

            return;
        }

        $this->selaraskanIdKelas($kelas, $semester);
        if (! $adaTautanLama) {
            $this->simpanStatus($kelas, null, $dibacaPada);
        }
        $hasil['berhasil']++;
        $hasil['updated']++;
        $this->catatRincian($hasil, $kelas->id, $kelas->nama_kelas, null);
    }

    /** Semua rombel sudah tertaut tetapi kolom kelas masih ber-ID lama: pakai ID rombel pertama. */
    private function selaraskanIdKelas(Kelas $kelas, string $semester): void
    {
        $ids = array_column($this->targets($kelas->load('rombels'), $semester), 'id_feeder');
        if (count($ids) > 1 && ! in_array('', $ids, true) && ! in_array((string) $kelas->id_feeder, $ids, true)) {
            $kelas->id_feeder = $ids[0];
            $kelas->timestamps = false;
            $this->simpanDenganAudit($kelas);
        }
    }

    /**
     * Kelas Feeder yang diwakili satu jadwal: satu per rombel. Rombel prodi lain memakai mata kuliah
     * bernama sama pada distribusi prodinya.
     *
     * @return array<int, array{rombel_id: int|null, nama: string|null, id_prodi: string, id_matkul: string, id_feeder: string}>
     */
    private function targets(Kelas $kelas, string $semester): array
    {
        $rombel = $kelas->rombels;
        if ($rombel->count() <= 1) {
            $satu = $rombel->first();

            return [[
                'rombel_id' => $satu?->id,
                'nama' => $this->namaFeeder($satu?->nama_kelas ?? $kelas->nama_kelas),
                'id_prodi' => (string) $kelas->programStudi?->id_feeder,
                'id_matkul' => (string) $kelas->mataKuliah?->id_feeder,
                'id_feeder' => (string) ($satu?->pivot->id_feeder ?: $kelas->id_feeder),
            ]];
        }

        return $rombel->sortBy('nama_kelas')->map(function ($r) use ($kelas) {
            $sendiri = (int) $r->program_studi_id === (int) $kelas->program_studi_id;
            $mk = $sendiri ? $kelas->mataKuliah : $this->sumber->mataKuliahProdi($kelas, (int) $r->program_studi_id, (int) $r->id);

            return [
                'rombel_id' => $r->id,
                'nama' => $this->namaFeeder($r->nama_kelas),
                'id_prodi' => (string) ($sendiri ? $kelas->programStudi : ProgramStudi::find($r->program_studi_id))?->id_feeder,
                'id_matkul' => (string) $mk?->id_feeder,
                'id_feeder' => (string) $r->pivot->id_feeder,
            ];
        })->values()->all();
    }

    private function record(array $target, string $semester, Kelas $kelas): array
    {
        return [
            'id_prodi' => $target['id_prodi'],
            'id_semester' => $semester,
            'id_matkul' => $target['id_matkul'],
            'nama_kelas_kuliah' => $target['nama'],
            'kapasitas' => $kelas->kapasitas,
        ];
    }

    private function halangan(array $targets, string $semester): ?string
    {
        foreach ($targets as $t) {
            $pesan = match (true) {
                $t['nama'] === null => 'Nama kelas harus diakhiri kode rombel, mis. 25A (maks 5 karakter).',
                ! preg_match('/^[A-Za-z0-9-]+$/', $t['id_prodi']) => 'Program studi belum punya ID Feeder.',
                ! preg_match('/^[A-Za-z0-9-]+$/', $t['id_matkul']) => 'Mata kuliah belum punya ID Feeder.',
                ! preg_match('/^\d{5}$/', $semester) => 'ID semester Feeder tidak valid.',
                default => null,
            };
            if ($pesan !== null) {
                return count($targets) > 1 ? $this->labelGalat($t, $pesan) : $pesan;
            }
        }

        // Nama sama pada prodi dan mata kuliah yang sama akan dianggap satu kelas oleh Feeder.
        $kunci = array_map(fn (array $t) => "{$t['id_prodi']}|{$t['id_matkul']}|{$t['nama']}", $targets);

        return count($kunci) === count(array_unique($kunci)) ? null : 'Dua rombel menghasilkan nama kelas Feeder yang sama.';
    }

    private function labelGalat(array $target, string $pesan): string
    {
        return $target['nama'] !== null ? "[{$target['nama']}] {$pesan}" : $pesan;
    }

    private function dipakaiKelasLain(string $idFeeder, int $kelasId): bool
    {
        return Kelas::where('id_feeder', $idFeeder)->whereKeyNot($kelasId)->exists()
            || DB::table('siakad_kelas_rombel')->where('id_feeder', $idFeeder)->where('kelas_id', '!=', $kelasId)->exists();
    }

    private function simpanId(Kelas $kelas, array $target, string $idFeeder): void
    {
        $lama = $target['rombel_id'] !== null
            ? DB::table('siakad_kelas_rombel')->where('kelas_id', $kelas->id)->where('master_kelas_id', $target['rombel_id'])->value('id_feeder')
            : null;

        DB::transaction(function () use ($kelas, $target, $idFeeder): void {
            if ($target['rombel_id'] !== null) {
                $kelas->rombels()->updateExistingPivot($target['rombel_id'], ['id_feeder' => $idFeeder]);
            }
            // Kolom kelas menyimpan ID rombel pertama, dipakai tahap sync berikutnya.
            if (blank($kelas->id_feeder)) {
                $kelas->id_feeder = $idFeeder;
                $kelas->timestamps = false;
                $this->simpanDenganAudit($kelas);
            }
        });

        if ($target['rombel_id'] === null || $lama === $idFeeder) {
            return;
        }
        try {
            AuditLogService::record(
                module: 'SIAKAD',
                action: 'update',
                tableName: 'siakad_kelas_rombel',
                recordId: $kelas->id,
                oldValues: ['master_kelas_id' => $target['rombel_id'], 'id_feeder' => $lama],
                newValues: ['master_kelas_id' => $target['rombel_id'], 'id_feeder' => $idFeeder],
                actorId: $this->actorId
            );
        } catch (\Throwable $e) {
            Log::warning('Audit ID Feeder rombel gagal dicatat', ['kelas_id' => $kelas->id, 'error' => $e->getMessage()]);
        }
    }

    private function simpanStatus(Kelas $kelas, ?string $pesan, Carbon $dibacaPada): void
    {
        $mapping = ['sync_status' => $pesan === null ? 'synced' : 'failed', 'last_synced_at' => $dibacaPada, 'error_message' => $pesan];
        if (filled($kelas->id_feeder)) {
            $mapping['feeder_id'] = $kelas->id_feeder;
        }
        $this->simpanDenganAudit(FeederMapping::firstOrNew(['entity_type' => 'kelas', 'local_id' => $kelas->id])->fill($mapping));
    }

    private function catatGagal(array &$hasil, int $id, string $nama, string $pesan): void
    {
        $hasil['gagal']++;
        $hasil['skipped']++;
        if (count($hasil['alasan_skip']) < self::MAKS_RINCIAN) {
            $hasil['alasan_skip'][] = ['id' => $id, 'pesan' => $pesan];
        }
        $this->catatRincian($hasil, $id, $nama, $pesan);
    }

    private function catatRincian(array &$hasil, int $id, string $nama, ?string $pesan): void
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

        return $res['data'] ?? [];
    }

    /** @return array<int, array<string, mixed>> kelas Feeder dengan prodi, mata kuliah, semester, dan nama yang sama */
    private function cariDiFeeder(array $record): array
    {
        $rows = $this->panggil('GetListKelasKuliah', [
            'filter' => "id_semester = '{$record['id_semester']}' and id_matkul = '{$record['id_matkul']}'",
            'limit' => self::PER_BATCH,
            'offset' => 0,
        ]);
        if (! is_array($rows) || count($rows) >= self::PER_BATCH) {
            throw new FeederException('Respons daftar kelas Feeder tidak dapat diverifikasi.');
        }

        return array_values(array_filter($rows, fn ($r) => ($r['id_prodi'] ?? null) === $record['id_prodi']
            && mb_strtoupper(trim((string) ($r['nama_kelas_kuliah'] ?? ''))) === $record['nama_kelas_kuliah']));
    }

    /** @return Collection<int, array<string, mixed>> hanya yang perlu sync */
    private function daftar(string $semester): Collection
    {
        $mapping = FeederMapping::where('entity_type', 'kelas')->get()->keyBy('local_id');

        return Kelas::with(['mataKuliah', 'programStudi', 'tahunAkademik', 'rombels'])
            ->whereHas('tahunAkademik', fn ($q) => $q->where('id_feeder', $semester))
            ->get()
            ->map(function (Kelas $k) use ($mapping, $semester) {
                $m = $mapping[$k->id] ?? null;
                $sync = $m?->last_synced_at ? Carbon::parse($m->last_synced_at) : null;
                $targets = $this->targets($k, $semester);
                $alasan = match (true) {
                    $m?->sync_status === 'failed' => 'gagal',
                    collect($targets)->contains(fn (array $t) => $t['id_feeder'] === '') => 'baru',
                    $sync === null || $k->updated_at?->gt($sync) => 'berubah',
                    default => null,
                };
                if ($alasan === null) {
                    return null;
                }
                $nama = implode(', ', array_filter(array_column($targets, 'nama'))) ?: null;

                return [
                    'id' => $k->id,
                    'kode_kelas' => $k->kode_kelas,
                    'nama_kelas' => $k->nama_kelas,
                    'nama_feeder' => $nama,
                    'mata_kuliah' => $k->mataKuliah?->nama,
                    'kode_mk' => $k->mataKuliah?->kode_mk,
                    'program_studi' => $k->programStudi?->nama,
                    'program_studi_id' => $k->program_studi_id,
                    'kapasitas' => (int) $k->kapasitas,
                    'updated_at' => $k->updated_at?->toIso8601String(),
                    'last_synced_at' => $sync?->toIso8601String(),
                    'alasan' => $alasan,
                    'pesan' => $alasan === 'gagal' ? $m->error_message : null,
                    'halangan' => $this->halangan($targets, $semester),
                ];
            })
            ->filter()
            ->values();
    }

    /** Feeder membatasi nama kelas 5 karakter: diambil kata terakhir nama rombel atau nama kelas (25A, A, 1). */
    private function namaFeeder(?string $sumber): ?string
    {
        $kata = preg_split('/[\s-]+/', trim((string) $sumber)) ?: [];
        $akhir = mb_strtoupper((string) end($kata));

        return preg_match('/^(\d{2}[A-Z]{1,3}|[A-Z]|\d{1,2})$/', $akhir) ? $akhir : null;
    }
}
