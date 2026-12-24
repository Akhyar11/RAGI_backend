<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Siakad\SyncKelasKuliahRequest;
use App\Services\Siakad\FeederKelasSyncService;
use App\Services\Siakad\FeederPesertaSyncService;
use App\Http\Requests\Siakad\SyncPesertaKelasRequest;
use Illuminate\Http\Request;
use App\Models\Siakad\Dosen;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Services\AuditLogService;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Models\IamApiIntegration;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Services\Siakad\NeoFeederService;
use App\Services\Siakad\FeederException;
use App\Services\Siakad\NeoFeederSyncService;
use App\Models\Siakad\FeederSyncLog;
use App\Models\Siakad\FeederMapping;
use App\Http\Requests\Siakad\SaveFeederConfigRequest;
use App\Http\Requests\Siakad\TriggerFeederSyncRequest;
use App\Http\Requests\Siakad\SyncDosenRequest;
use App\Http\Requests\Siakad\SyncPenugasanRequest;
use App\Services\Siakad\FeederPenugasanSyncService;
use App\Services\Siakad\FeederDosenSyncService;

class FeederSyncController extends Controller
{
    protected NeoFeederService $feederService;
    protected NeoFeederSyncService $syncService;

    public function __construct(NeoFeederService $feederService, NeoFeederSyncService $syncService)
    {
        $this->feederService = $feederService;
        $this->syncService = $syncService;
    }

    public function getConfig()
    {
        $config = $this->feederService->getConfig();
        $config['password'] = '******'; // Masked

        return response()->json([
            'status' => 'success',
            'data' => $config
        ]);
    }

    public function saveConfig(SaveFeederConfigRequest $request)
    {
        $config = $this->feederService->saveConfig(
            $request->url,
            $request->username,
            $request->password
        );
        $config['password'] = '******';

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi Neo Feeder berhasil disimpan',
            'data' => $config
        ]);
    }

    public function getToken()
    {
        try {
            // Token WS Feeder hanya dipakai di server; klien cukup tahu koneksinya berhasil.
            $this->feederService->getToken();
            return response()->json([
                'status' => 'success',
                'message' => 'Berhasil terhubung ke Web Service Neo Feeder',
                'data' => ['connected' => true]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 503);
        }
    }

    public function dosenPerluSync(Request $request, FeederDosenSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);

        $filter = $request->validate([
            'program_studi_id' => 'nullable|integer',
            'jenis_kelamin' => 'nullable|in:L,P',
            'status_aktif' => 'nullable|string|max:50',
            'alasan' => 'nullable|in:belum,gagal,berubah',
            'lahir_dari' => 'nullable|date_format:Y-m-d', 'lahir_sampai' => 'nullable|date_format:Y-m-d',
            'diubah_dari' => 'nullable|date_format:Y-m-d', 'diubah_sampai' => 'nullable|date_format:Y-m-d',
            'sync_dari' => 'nullable|date_format:Y-m-d', 'sync_sampai' => 'nullable|date_format:Y-m-d',
        ]);
        $page = $service->perluSync($request->string('search')->trim()->value() ?: null, $this->perPage($request), $this->sortOrder($request, 'desc'), $filter);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar dosen perlu sync berhasil diambil.',
            'data' => $page->items(),
            'meta' => $this->meta($page) + ['status_list' => Dosen::whereNotNull('status_aktif')->distinct()->orderBy('status_aktif')->pluck('status_aktif')],
        ]);
    }

    private function sortOrder(Request $request, string $bawaan): string
    {
        $sort = $request->query('sort_order');

        return in_array($sort, ['asc', 'desc'], true) ? $sort : $bawaan;
    }

    private function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', 15), 1), 50);
    }

    /** @return array<string, int|null> */
    private function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }

    public function syncDosen(SyncDosenRequest $request, FeederDosenSyncService $service)
    {
        return $this->antrekan($request, $service, 'siakad_dosen', ['dosen_ids' => array_map('intval', $request->validated('dosen_ids'))]);
    }

    public function progres(Request $request, string $progressId, FeederDosenSyncService $dosen, FeederPenugasanSyncService $penugasan, FeederKelasSyncService $kelas, FeederPesertaSyncService $peserta)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $progres = \Illuminate\Support\Str::isUuid($progressId)
            ? (Cache::get($dosen->progressPrefix().$progressId) ?? Cache::get($penugasan->progressPrefix().$progressId) ?? Cache::get($kelas->progressPrefix().$progressId) ?? Cache::get($peserta->progressPrefix().$progressId))
            : null;

        if (! is_array($progres)) {
            return response()->json(['status' => 'error', 'message' => 'Proses sinkronisasi tidak ditemukan atau sudah kedaluwarsa.'], 404);
        }
        if ((int) ($progres['requested_by'] ?? 0) !== (int) $request->user()->id && ! $request->user()->isSuperAdmin()) {
            return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki akses ke progres ini.'], 403);
        }
        unset($progres['options']);

        return response()->json(['status' => 'success', 'message' => 'Progres sinkronisasi berhasil diambil.', 'data' => $progres]);
    }

    public function dosenPrasyarat(Request $request)
    {
        $this->pastikanBolehKelolaFeeder($request);
        // Pencocokan dosen tidak bergantung pada data lain.
        return response()->json(['status' => 'success', 'message' => 'Prasyarat sinkronisasi berhasil diambil.', 'data' => []]);
    }

    public function penugasanPrasyarat(Request $request, FeederPenugasanSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $tahun = (int) ($request->validate(['tahun' => 'nullable|integer|digits:4'])['tahun'] ?? $service->tahunAktif());

        return response()->json(['status' => 'success', 'message' => 'Prasyarat sinkronisasi berhasil diambil.', 'data' => $service->prasyarat($tahun)]);
    }

    public function pesertaPerluSync(Request $request, FeederPesertaSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $filter = $request->validate([
            'semester' => 'nullable|digits:5',
            'search' => 'nullable|string|max:100',
            'program_studi_id' => 'nullable|integer',
            'alasan' => 'nullable|in:baru,berubah,gagal',
            'kesiapan' => 'nullable|in:siap,tertahan',
            'peserta_dari' => 'nullable|integer|min:0', 'peserta_sampai' => 'nullable|integer|min:0',
            'sync_dari' => 'nullable|date_format:Y-m-d', 'sync_sampai' => 'nullable|date_format:Y-m-d',
        ]);
        $semester = (string) ($filter['semester'] ?? $service->semesterAktif());
        $page = $service->perluSync($semester, max($request->integer('page', 1), 1), $this->perPage($request), $this->sortOrder($request, 'asc'), $filter);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar peserta kelas perlu sync berhasil diambil.',
            'data' => $page->items(),
            'meta' => $this->meta($page) + ['semester' => $semester, 'semester_list' => $service->daftarSemester()],
        ]);
    }

    public function pesertaPrasyarat(Request $request, FeederPesertaSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $semester = (string) ($request->validate(['semester' => 'nullable|digits:5'])['semester'] ?? $service->semesterAktif());

        return response()->json(['status' => 'success', 'message' => 'Prasyarat sinkronisasi berhasil diambil.', 'data' => $service->prasyarat($semester)]);
    }

    public function syncPeserta(SyncPesertaKelasRequest $request, FeederPesertaSyncService $service)
    {
        $semester = (string) $request->validated('semester');
        $kurang = collect($service->prasyarat($semester))->where('required', true)->where('ready', false)->pluck('name')->values()->all();
        // Standar sync (audit 03, butir 4): data wajib belum ada ditolak 422 dengan `errors.prasyarat`.
        if ($kurang !== []) {
            return response()->json([
                'status' => 'error',
                'message' => 'Prasyarat belum terpenuhi: '.implode(', ', $kurang).'.',
                'errors' => ['prasyarat' => $kurang],
            ], 422);
        }

        return $this->antrekan($request, $service, 'siakad_push_peserta_kelas', ['semester' => $semester, 'ids' => array_values($request->validated('ids'))]);
    }

    public function kelasPerluSync(Request $request, FeederKelasSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $filter = $request->validate([
            'semester' => 'nullable|digits:5',
            'search' => 'nullable|string|max:100',
            'program_studi_id' => 'nullable|integer',
            'alasan' => 'nullable|in:baru,berubah,dosen,gagal',
            'kesiapan' => 'nullable|in:siap,tertahan',
            'sync_dari' => 'nullable|date_format:Y-m-d', 'sync_sampai' => 'nullable|date_format:Y-m-d',
        ]);
        $semester = (string) ($filter['semester'] ?? $service->semesterAktif());
        $page = $service->perluSync($semester, max($request->integer('page', 1), 1), $this->perPage($request), $this->sortOrder($request, 'asc'), $filter);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar kelas kuliah perlu sync berhasil diambil.',
            'data' => $page->items(),
            'meta' => $this->meta($page) + ['semester' => $semester, 'semester_list' => $service->daftarSemester()],
        ]);
    }

    public function kelasPrasyarat(Request $request, FeederKelasSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $input = $request->validate(['semester' => 'nullable|digits:5', 'mode' => 'nullable|in:kirim,tarik']);
        $semester = (string) ($input['semester'] ?? $service->semesterAktif());

        return response()->json(['status' => 'success', 'message' => 'Prasyarat sinkronisasi berhasil diambil.', 'data' => $service->prasyarat($semester, $input['mode'] ?? 'kirim')]);
    }

    public function syncKelas(SyncKelasKuliahRequest $request, FeederKelasSyncService $service)
    {
        $semester = (string) $request->validated('semester');
        $mode = (string) $request->validated('mode', 'kirim');
        $kurang = collect($service->prasyarat($semester, $mode))->where('required', true)->where('ready', false)->pluck('name')->values()->all();
        // Standar sync (audit 03, butir 4): data wajib belum ada ditolak 422 dengan `errors.prasyarat`.
        if ($kurang !== []) {
            return response()->json([
                'status' => 'error',
                'message' => 'Prasyarat belum terpenuhi: '.implode(', ', $kurang).'.',
                'errors' => ['prasyarat' => $kurang],
            ], 422);
        }

        return $this->antrekan($request, $service, 'siakad_push_kelas_kuliah', ['semester' => $semester, 'mode' => $mode, 'ids' => array_values($request->validated('ids'))]);
    }

    /** Menambah alasan gagal/lewati agar operator tahu apa yang tidak diproses. */
    private function ringkasanTarikDosen(FeederSyncLog $log): array
    {
        $ganda = max(0, (int) $log->success_count - (int) $log->created_count - (int) $log->updated_count);

        return $log->toArray() + [
            'rincian' => collect($log->details)->where('status', 'failed')->map(fn (array $d) => [
                'id' => $d['nama'] ?? '-', 'nama' => $d['nama'] ?? '-', 'status' => 'failed', 'pesan' => $d['error'] ?? null,
            ])->values()->all(),
            'alasan_skip' => $ganda > 0 ? [['id' => null, 'pesan' => "{$ganda} baris merujuk dosen yang sama dalam satu tarikan."]] : [],
        ];
    }

    private function pastikanBolehKelolaFeeder(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('siakad.feeder.manage'), 403, 'Anda tidak memiliki izin sinkronisasi Feeder.');
    }

    private function antrekan(Request $request, FeederDosenSyncService|FeederPenugasanSyncService|FeederKelasSyncService|FeederPesertaSyncService $service, string $key, array $opsi)
    {
        $integrasi = IamApiIntegration::where('key', $key)->first();
        if ($integrasi === null) {
            return response()->json(['status' => 'error', 'message' => 'Integrasi belum terdaftar. Jalankan IamApiIntegrationSeeder.'], 400);
        }

        try {
            $hasil = $service->queuePddikti($integrasi, $request->user()->id, $opsi);
        } catch (ApiIntegrationSyncException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], $e->statusCode);
        }

        try {
            AuditLogService::record(module: 'SIAKAD', action: 'sync_queued', tableName: 'iam_api_integrations', recordId: $integrasi->id, oldValues: null, newValues: ['progress_id' => $hasil['progress_id']], request: $request);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit enqueue sync Feeder.', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Sinkronisasi {$service->syncLabel()} dijadwalkan.",
            'data' => $hasil,
        ], 202);
    }

    public function penugasanPerluSync(Request $request, FeederPenugasanSyncService $service)
    {
        $this->pastikanBolehKelolaFeeder($request);
        $filter = $request->validate(['tahun' => 'nullable|integer|digits:4', 'search' => 'nullable|string|max:100', 'batch' => 'nullable|integer|min:1|max:40',
            'program_studi_id' => 'nullable|integer',
            'homebase' => 'nullable|in:0,1',
            'alasan' => 'nullable|in:Baru,Berubah',
            'kesiapan' => 'nullable|in:siap,tertahan',
            'tmt_dari' => 'nullable|date_format:Y-m-d', 'tmt_sampai' => 'nullable|date_format:Y-m-d',
            'surat_dari' => 'nullable|date_format:Y-m-d', 'surat_sampai' => 'nullable|date_format:Y-m-d',
        ]);
        $tahun = (int) ($filter['tahun'] ?? $service->tahunAktif());

        try {
            $hasil = $service->perluSync($tahun, $filter['search'] ?? null, max($request->integer('page', 1), 1), $this->perPage($request), $this->sortOrder($request, 'asc'), (int) ($filter['batch'] ?? 1), $filter);
        } catch (FeederException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 502);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar penugasan perlu sync berhasil diambil.',
            'data' => $hasil['page']->items(),
            'meta' => $this->meta($hasil['page']) + [
                'tahun' => $tahun,
                'tahun_list' => $service->daftarTahun(),
                'batch' => $hasil['batch'],
                'batch_total' => $hasil['batch_total'],
            ],
        ]);
    }

    public function syncPenugasan(SyncPenugasanRequest $request, FeederPenugasanSyncService $service)
    {
        $tahun = (int) $request->validated('tahun');
        $kurang = collect($service->prasyarat($tahun))->where('ready', false)->pluck('name')->all();
        // Standar sync (audit 03, butir 4): data wajib belum ada ditolak 422 dengan `errors.prasyarat`.
        if ($kurang !== []) {
            return response()->json([
                'status' => 'error',
                'message' => 'Prasyarat belum terpenuhi: '.implode(', ', $kurang).'.',
                'errors' => ['prasyarat' => $kurang],
            ], 422);
        }

        return $this->antrekan($request, $service, 'siakad_penugasan_dosen', ['tahun' => $tahun, 'ids' => $request->validated('ids')]);
    }

    public function triggerSync(TriggerFeederSyncRequest $request)
    {
        // Berikan batas waktu eksekusi 2 menit (120 detik) untuk sinkronisasi batch
        set_time_limit(120);
        ini_set('max_execution_time', '120');

        $entity = $request->entity_type;

        // Ditolak di awal agar batch tidak mencatat ribuan baris gagal.
        $entitasPush = ['mahasiswa', 'biodata_mahasiswa', 'riwayat_pendidikan_mahasiswa', 'mata_kuliah'];
        if (in_array($entity, $entitasPush, true) && ! config('services.neo_feeder.push_enabled')) {
            return response()->json(['status' => 'error', 'message' => NeoFeederService::PESAN_PUSH_NONAKTIF], 400);
        }
        $userId = $request->user()?->id;

        try {
            $log = match ($entity) {
                'mahasiswa' => $this->syncService->syncBatchMahasiswa($userId),
                'biodata_mahasiswa' => $this->syncService->syncBatchBiodataMahasiswa($userId),
                'riwayat_pendidikan_mahasiswa' => $this->syncService->syncBatchRiwayatPendidikanMahasiswa($userId),
                'dosen' => $this->syncService->syncBatchDosen($userId),
                'pull_dosen' => $this->syncService->pullBatchDosenFromFeeder($userId),
                'penugasan_dosen' => $this->syncService->syncBatchPenugasanDosen($userId),
                'mata_kuliah' => $this->syncService->syncBatchMataKuliah($userId),
                'prodi' => $this->syncService->syncProgramStudiFromFeeder($userId),
            };

            return response()->json([
                'status' => 'success',
                'message' => "Sinkronisasi {$entity} ke Neo Feeder PDDikti selesai",
                'data' => $entity === 'pull_dosen' ? $this->ringkasanTarikDosen($log) : $log
            ]);
        } catch (\Exception $e) {
            Log::error('Trigger sync Feeder gagal', ['exception' => $e]);

            return response()->json([
                'status' => 'error',
                // Galat database memuat SQL: hanya masuk log server.
                'message' => $e instanceof \PDOException ? 'Sinkronisasi gagal. Detail ada di log server.' : $e->getMessage()
            ], 500);
        }
    }

    public function getLogs(Request $request)
    {
        $logs = FeederSyncLog::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate($request->integer('per_page', 10));

        return response()->json([
            'status' => 'success',
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ]
        ]);
    }

    public function getMappings(Request $request)
    {
        $query = FeederMapping::query();

        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->entity_type);
        }

        if ($request->filled('sync_status')) {
            $query->where('sync_status', $request->sync_status);
        }

        $mappings = $query->orderBy('updated_at', 'desc')->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $mappings->items(),
            'meta' => [
                'current_page' => $mappings->currentPage(),
                'per_page' => $mappings->perPage(),
                'total' => $mappings->total(),
            ]
        ]);
    }
}
