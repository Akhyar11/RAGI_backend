<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Siakad\NeoFeederService;
use App\Services\Siakad\NeoFeederSyncService;
use App\Models\Siakad\FeederSyncLog;
use App\Models\Siakad\FeederMapping;
use App\Http\Requests\Siakad\SaveFeederConfigRequest;
use App\Http\Requests\Siakad\TriggerFeederSyncRequest;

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

    public function triggerSync(TriggerFeederSyncRequest $request)
    {
        // Berikan batas waktu eksekusi 2 menit (120 detik) untuk sinkronisasi batch
        set_time_limit(120);
        ini_set('max_execution_time', '120');

        $entity = $request->entity_type;

        // Ditolak di awal agar batch tidak mencatat ribuan baris gagal.
        $entitasPush = ['mahasiswa', 'biodata_mahasiswa', 'riwayat_pendidikan_mahasiswa', 'mata_kuliah', 'kelas', 'ajar_dosen'];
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
                'ajar_dosen' => $this->syncService->syncBatchAjarDosen($userId),
                'mata_kuliah' => $this->syncService->syncBatchMataKuliah($userId),
                'kelas' => $this->syncService->syncBatchKelasNilai($userId),
                'prodi' => $this->syncService->syncProgramStudiFromFeeder($userId),
            };

            return response()->json([
                'status' => 'success',
                'message' => "Sinkronisasi {$entity} ke Neo Feeder PDDikti selesai",
                'data' => $log
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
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
