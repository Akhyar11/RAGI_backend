<?php

namespace App\Services\Siakad;

use App\Jobs\SyncPddiktiDosenTerpilihJob;
use App\Models\IamApiIntegration;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\FeederMapping;
use App\Models\Siakad\FeederSyncLog;
use App\Services\IAM\Concerns\QueuesPddiktiSync;
use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daftar dosen yang berubah sejak sync terakhir, dan pencocokannya dengan Neo Feeder.
 * Hanya membaca Feeder: biodata dosen dikelola di SISTER/PDDikti, dan data lokal tidak ditimpa.
 */
class FeederDosenSyncService implements QueuedPddiktiSyncService
{
    use MencatatAuditSync;
    use QueuesPddiktiSync;

    private const PER_BATCH = 500;

    /** Kolom lokal => [kunci Feeder, label]. NIP tidak dibandingkan karena mengikuti SIMPEG. */
    private const KOLOM = [
        'nama_lengkap' => ['nama_dosen', 'Nama'],
        'nidn' => ['nidn', 'NIDN'],
        'jenis_kelamin' => ['jenis_kelamin', 'L/P'],
        'tanggal_lahir' => ['tanggal_lahir', 'Tanggal lahir'],
    ];

    public function __construct(private readonly NeoFeederService $neoFeeder)
    {
    }

    public function perluSync(?string $search, int $limit, string $sort = 'desc', array $filter = []): LengthAwarePaginator
    {
        $page = Dosen::query()
            ->with('programStudi')
            ->leftJoin('siakad_feeder_mappings as m', fn ($join) => $join
                ->on('m.local_id', '=', 'siakad_dosen.id')
                ->where('m.entity_type', 'dosen'))
            ->where(fn (Builder $q) => $q
                ->whereNull('siakad_dosen.id_feeder')
                ->orWhere('siakad_dosen.id_feeder', '')
                ->orWhereNull('m.last_synced_at')
                ->orWhere('m.sync_status', 'failed')
                ->orWhereColumn('siakad_dosen.updated_at', '>', 'm.last_synced_at'))
            ->when($search, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('siakad_dosen.nama_lengkap', 'like', "%{$search}%")
                ->orWhere('siakad_dosen.nidn', 'like', "%{$search}%")
                ->orWhere('siakad_dosen.nip', 'like', "%{$search}%")
                ->orWhere('siakad_dosen.nuptk', 'like', "%{$search}%")
                ->orWhere('m.error_message', 'like', "%{$search}%")))
            ->when($filter['program_studi_id'] ?? null, fn (Builder $q, $v) => $q->where('siakad_dosen.program_studi_id', $v))
            ->when($filter['jenis_kelamin'] ?? null, fn (Builder $q, $v) => $q->where('siakad_dosen.jenis_kelamin', $v))
            ->when($filter['status_aktif'] ?? null, fn (Builder $q, $v) => $q->where('siakad_dosen.status_aktif', $v))
            ->when($filter['lahir_dari'] ?? null, fn (Builder $q, $v) => $q->whereDate('siakad_dosen.tanggal_lahir', '>=', $v))
            ->when($filter['lahir_sampai'] ?? null, fn (Builder $q, $v) => $q->whereDate('siakad_dosen.tanggal_lahir', '<=', $v))
            ->when($filter['diubah_dari'] ?? null, fn (Builder $q, $v) => $q->whereDate('siakad_dosen.updated_at', '>=', $v))
            ->when($filter['diubah_sampai'] ?? null, fn (Builder $q, $v) => $q->whereDate('siakad_dosen.updated_at', '<=', $v))
            ->when($filter['sync_dari'] ?? null, fn (Builder $q, $v) => $q->whereDate('m.last_synced_at', '>=', $v))
            ->when($filter['sync_sampai'] ?? null, fn (Builder $q, $v) => $q->whereDate('m.last_synced_at', '<=', $v))
            ->when($filter['alasan'] ?? null, fn (Builder $q, $v) => match ($v) {
                'belum' => $q->whereNull('m.last_synced_at'),
                'gagal' => $q->where('m.sync_status', 'failed'),
                default => $q->where('m.sync_status', '!=', 'failed')->whereColumn('siakad_dosen.updated_at', '>', 'm.last_synced_at'),
            })
            ->orderBy('siakad_dosen.updated_at', $sort)
            ->paginate($limit, ['siakad_dosen.*', 'm.last_synced_at', 'm.sync_status', 'm.error_message']);

        return $page->through(fn (Dosen $d) => [
            'id' => $d->id,
            'nidn' => $d->nidn,
            'nuptk' => $d->nuptk,
            'nip' => $d->nip,
            'nama_lengkap' => $d->nama_lengkap,
            'jenis_kelamin' => $d->jenis_kelamin,
            'tanggal_lahir' => $d->tanggal_lahir?->format('Y-m-d'),
            'program_studi' => $d->programStudi?->nama,
            'status_aktif' => $d->status_aktif,
            'id_feeder' => $d->id_feeder,
            'updated_at' => $d->updated_at?->toIso8601String(),
            'last_synced_at' => $d->last_synced_at ? Carbon::parse($d->last_synced_at)->toIso8601String() : null,
            'alasan' => match (true) {
                empty($d->id_feeder) => 'Belum punya ID Feeder',
                $d->sync_status === 'failed' => 'Sync gagal',
                $d->last_synced_at === null => 'Belum pernah sync',
                default => 'Data berubah',
            },
            'perubahan' => $d->feeder_raw ? $this->perbedaan($d, $d->feeder_raw) : [],
            'pesan' => $d->sync_status === 'failed' ? $d->error_message : null,
        ]);
    }

    /** Sama dengan sync dosen penuh, supaya keduanya tidak berjalan bersamaan. */
    public function progressPrefix(): string
    {
        return 'siakad-dosen-pddikti-sync:';
    }

    public function syncLabel(): string
    {
        return 'dosen';
    }

    protected function jobClass(): string
    {
        return SyncPddiktiDosenTerpilihJob::class;
    }

    /** Dijalankan worker. Setiap dosen disimpan sebelum dosen berikutnya diambil. */
    public function processPddikti(IamApiIntegration $integration, ?string $progressId = null): array
    {
        $progress = Cache::get($this->progressPrefix().$progressId, []);
        $ids = $progress['options']['dosen_ids'] ?? [];
        $this->actorId = $progress['requested_by'] ?? null;

        $daftar = Dosen::whereIn('id', $ids)->orderBy('id')->get();
        $dilewati = array_values(array_diff($ids, $daftar->pluck('id')->all()));
        $total = $daftar->count();
        $rincian = [];
        $fetched = 0;
        $updated = 0;
        $alasanSkip = array_map(fn ($id) => ['id' => $id, 'pesan' => 'Dosen tidak ditemukan di SIAKAD.'], $dilewati);

        $this->updatePddiktiProgress($progressId, ['status' => 'running', 'phase' => 'reading', 'total' => $total, 'progress' => 0]);

        foreach ($daftar as $dosen) {
            [$baris, $pesan] = $this->ambil($dosen);
            $berubah = false;

            DB::transaction(function () use ($dosen, $baris, &$pesan, &$fetched, &$updated, &$berubah): void {
                if ($baris !== null) {
                    $fetched++;
                    $dosen->fill(['id_feeder' => (string) $baris['id_dosen'], 'feeder_raw' => array_merge($dosen->feeder_raw ?? [], array_filter($baris, fn ($v) => $v !== null && $v !== ''))]);
                    $berubah = $dosen->isDirty();
                    $updated += $berubah ? 1 : 0;
                    $this->simpanDenganAudit($dosen);

                    $beda = array_column($this->perbedaan($dosen, $baris), 'field');
                    $pesan = $beda ? 'Berbeda dengan Feeder: '.implode(', ', $beda).'. Perbaiki lewat SISTER atau data lokal.' : null;
                }

                $mapping = ['sync_status' => $pesan === null ? 'synced' : 'failed', 'last_synced_at' => now(), 'error_message' => $pesan];
                if (filled($dosen->id_feeder)) {
                    $mapping['feeder_id'] = $dosen->id_feeder;
                }
                $this->simpanDenganAudit(FeederMapping::firstOrNew(['entity_type' => 'dosen', 'local_id' => $dosen->id])->fill($mapping));
            });

            if (! $berubah) {
                $alasanSkip[] = ['id' => $dosen->id, 'pesan' => $pesan ?? 'Tidak ada perubahan dari Feeder.'];
            }
            $rincian[] = ['id' => $dosen->id, 'nama' => $dosen->nama_lengkap, 'status' => $pesan === null ? 'success' : 'failed', 'pesan' => $pesan];
            $this->updatePddiktiProgress($progressId, [
                'phase' => 'saving',
                'processed' => count($rincian),
                'progress' => $this->pddiktiProgressPercent(count($rincian), $total),
                'message' => 'Sudah memproses '.count($rincian)." dari {$total} dosen.",
            ]);
        }

        $berhasil = count(array_filter($rincian, fn (array $r) => $r['status'] === 'success'));
        $gagal = count($rincian) - $berhasil;

        FeederSyncLog::create([
            'entity_type' => 'dosen',
            'sync_type' => 'pull',
            'total_records' => count($rincian),
            'success_count' => $berhasil,
            'failed_count' => $gagal,
            'status' => $gagal === 0 ? 'success' : ($berhasil > 0 ? 'partial' : 'failed'),
            'details' => $rincian,
            'synced_by' => $this->actorId,
            'completed_at' => now(),
        ]);

        return [
            'processed' => count($rincian),
            'fetched' => $fetched,
            'created' => 0,
            'updated' => $updated,
            'skipped' => count($alasanSkip),
            'alasan_skip' => $alasanSkip,
            'berhasil' => $berhasil,
            'gagal' => $gagal,
            'rincian' => $rincian,
        ];
    }

    /** @return array{0: ?array<string, mixed>, 1: ?string} [baris Feeder, alasan gagal] */
    private function ambil(Dosen $dosen): array
    {
        $idFeeder = trim((string) $dosen->id_feeder);
        $nidn = trim((string) $dosen->nidn);

        // Nilai disisipkan ke string filter Feeder, jadi karakternya dibatasi.
        if (preg_match('/^[A-Za-z0-9-]+$/', $idFeeder)) {
            $filter = "id_dosen = '{$idFeeder}'";
        } elseif (preg_match('/^\d+$/', $nidn)) {
            $filter = "nidn = '{$nidn}'";
        } else {
            return [null, 'NIDN kosong atau bukan angka.'];
        }

        $res = $this->neoFeeder->request('GetListDosen', ['filter' => $filter, 'limit' => self::PER_BATCH, 'offset' => 0]);
        if ((int) ($res['error_code'] ?? 0) !== 0) {
            return [null, $res['error_desc'] ?? 'Feeder menolak permintaan.'];
        }

        $rows = $res['data'] ?? null;
        if (! is_array($rows) || count($rows) !== 1 || empty($rows[0]['id_dosen'])) {
            return [null, is_array($rows) && count($rows) > 1 ? 'Data ganda di Feeder.' : 'Dosen tidak ditemukan di Feeder.'];
        }

        if (Dosen::withTrashed()->where('id_feeder', (string) $rows[0]['id_dosen'])->whereKeyNot($dosen->id)->exists()) {
            return [null, 'ID Feeder sudah dipakai dosen lain (kemungkinan data ganda).'];
        }

        return [$rows[0], null];
    }

    /**
     * @param  array<string, mixed>  $feeder
     * @return array<int, array{field: string, lokal: string, feeder: string}>
     */
    private function perbedaan(Dosen $dosen, array $feeder): array
    {
        $beda = [];

        foreach (self::KOLOM as $kolom => [$kunci, $label]) {
            // Nilai kosong dari Feeder tidak dianggap perubahan.
            if (trim((string) ($feeder[$kunci] ?? '')) === '') {
                continue;
            }

            $lokal = $kolom === 'tanggal_lahir' ? (string) $dosen->tanggal_lahir?->format('Y-m-d') : trim((string) $dosen->{$kolom});
            $asal = trim((string) $feeder[$kunci]);
            if ($kolom === 'tanggal_lahir' && preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $asal, $m)) {
                $asal = "{$m[3]}-{$m[2]}-{$m[1]}";
            }

            if (mb_strtoupper($lokal) !== mb_strtoupper($asal)) {
                $beda[] = ['field' => $label, 'lokal' => $lokal, 'feeder' => $asal];
            }
        }

        return $beda;
    }
}
