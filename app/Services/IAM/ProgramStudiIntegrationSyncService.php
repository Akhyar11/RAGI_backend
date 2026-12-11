<?php

namespace App\Services\IAM;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Fakultas;
use App\Models\Siakad\ProgramStudi;
use App\Services\IAM\Concerns\QueuesPddiktiSync;
use App\Services\IAM\Contracts\QueuedPddiktiSyncService;
use App\Services\Siakad\ProgramStudiReferenceService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use App\Services\Siakad\NeoFeederService;

class ProgramStudiIntegrationSyncService implements QueuedPddiktiSyncService
{
    use QueuesPddiktiSync;

    private const MAX_SOURCE_PAGES = 100;
    private const PDDIKTI_BATCH_SIZE = 500;
    private const PROGRESS_PREFIX = 'siakad-prodi-pddikti-sync:';

    public function __construct(
        private ProgramStudiReferenceService $references,
        private NeoFeederService $neoFeeder
    ) {}

    public function sync(IamApiIntegration $integration): array
    {
        if (!$integration->is_active) {
            throw new ApiIntegrationSyncException('Integrasi sedang dinonaktifkan.');
        }

        if (($integration->source_type ?? 'custom_api') === 'pddikti') {
            if (!in_array('pddikti', $integration->supported_sources ?? [], true)) {
                throw new ApiIntegrationSyncException('Integrasi program studi tidak mendukung sumber PDDIKTI.');
            }

            throw new ApiIntegrationSyncException('Sinkronisasi program studi PDDIKTI berjalan melalui queue worker (queuePddikti).', 409);
        }

        if (empty($integration->url_api)) {
            throw new ApiIntegrationSyncException('URL API belum dikonfigurasi.');
        }

        if ($integration->key !== 'siakad_program_studi') {
            throw new ApiIntegrationSyncException('Aksi sync belum didukung untuk integrasi ini.');
        }

        if (strtoupper($integration->http_method ?? 'GET') !== 'GET') {
            throw new ApiIntegrationSyncException('Sinkronisasi data master hanya mendukung method GET.');
        }

        $sourceRows = $this->fetchSourceRows($integration);

        return DB::transaction(function () use ($sourceRows): array {
            $result = [
                'source_total' => count($sourceRows),
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'skipped_items' => [],
            ];
            $seenCodes = [];
            $seenSourceIds = [];

            foreach ($sourceRows as $index => $row) {
                $reason = $this->validateRow($row);
                if ($reason !== null) {
                    $this->skip($result, $index, $row, $reason);
                    continue;
                }

                $code = trim($row['kode_prodi']);
                $sourceId = (string) $row['source_id'];
                if (isset($seenCodes[$code])) {
                    $this->skip($result, $index, $row, 'Kode program studi duplikat dalam data sumber.');
                    continue;
                }
                if (isset($seenSourceIds[$sourceId])) {
                    $this->skip($result, $index, $row, 'source_id duplikat dalam data sumber.');
                    continue;
                }
                $seenCodes[$code] = true;
                $seenSourceIds[$sourceId] = true;

                if (!$this->references->hasActiveJenjang(trim($row['jenjang']))) {
                    $this->skip($result, $index, $row, 'Kode jenjang tidak tersedia pada master referensi SIAKAD.');
                    continue;
                }

                $accreditation = isset($row['akreditasi']) ? trim($row['akreditasi']) : null;
                if ($accreditation !== null && $accreditation !== '' && !$this->references->hasActiveAkreditasi($accreditation)) {
                    $this->skip($result, $index, $row, 'Kode akreditasi tidak tersedia pada master referensi SIAKAD.');
                    continue;
                }

                $facultyId = null;
                if (!empty($row['fakultas'])) {
                    $faculty = Fakultas::query()
                        ->where(function ($query) use ($row): void {
                            $query->where('kode', trim($row['fakultas']))
                                ->orWhere('nama', trim($row['fakultas']));
                        })
                        ->where('is_active', true)
                        ->first();

                    if (!$faculty) {
                        $this->skip($result, $index, $row, 'Fakultas sumber tidak cocok dengan fakultas aktif di SIAKAD.');
                        continue;
                    }

                    $facultyId = $faculty->id;
                }

                $existingIncludingDeleted = ProgramStudi::withTrashed()
                    ->where('source_id', $sourceId)
                    ->first();

                if (!$existingIncludingDeleted) {
                    $existingByCode = ProgramStudi::withTrashed()->where('kode_prodi', $code)->first();
                    if ($existingByCode && $existingByCode->source_id !== null && $existingByCode->source_id !== $sourceId) {
                        $this->skip($result, $index, $row, 'Kode program studi sudah dipetakan ke source_id lain.');
                        continue;
                    }
                    $existingIncludingDeleted = $existingByCode;
                }
                if ($existingIncludingDeleted?->trashed()) {
                    $this->skip($result, $index, $row, 'Program studi dengan kode ini sudah dihapus di SIAKAD.');
                    continue;
                }

                $attributes = [
                    'source_id' => $sourceId,
                    'source_kode_prodi' => $code,
                    'nama' => trim($row['nama']),
                    'jenjang' => trim($row['jenjang']),
                ];

                $previousSourceCode = $existingIncludingDeleted?->source_kode_prodi;
                $targetCodeStillMatchesSource = !$existingIncludingDeleted;
                if ($existingIncludingDeleted) {
                    $targetCodeStillMatchesSource = $previousSourceCode === null
                        ? $existingIncludingDeleted->kode_prodi === $code
                        : $existingIncludingDeleted->kode_prodi === $previousSourceCode;
                }

                if ($targetCodeStillMatchesSource) {
                    $attributes['kode_prodi'] = $code;
                }
                if (!$existingIncludingDeleted?->is_status_manual) {
                    $attributes['is_active'] = $this->normalizeBoolean($row['is_active']);
                }

                if (array_key_exists('kode_prodi_dikti', $row)) {
                    $attributes['kode_prodi_dikti'] = $this->nullableTrim($row['kode_prodi_dikti']);
                }
                if (array_key_exists('akreditasi', $row)) {
                    $attributes['akreditasi'] = $accreditation ?: null;
                }
                if ($facultyId !== null) {
                    $attributes['fakultas_id'] = $facultyId;
                } elseif (!$existingIncludingDeleted) {
                    $attributes['fakultas_id'] = null;
                }

                if ($existingIncludingDeleted) {
                    $existingIncludingDeleted->update($attributes);
                    $result['updated']++;
                } else {
                    ProgramStudi::create($attributes);
                    $result['created']++;
                }
            }

            return $result;
        });
    }

    public function testPddiktiConnection(string $action): array
    {
        if ($action !== 'GetProdi') {
            throw new ApiIntegrationSyncException('Action tes koneksi program studi PDDIKTI tidak valid.');
        }

        try {
            $response = $this->neoFeeder->request($action, ['limit' => 1, 'offset' => 0]);
        } catch (\Throwable $exception) {
            throw new ApiIntegrationSyncException('Koneksi Neo Feeder gagal. Periksa konfigurasi dan hak akses GetProdi.', 502);
        }

        if (($response['error_code'] ?? null) !== 0) {
            throw new ApiIntegrationSyncException('Neo Feeder menolak permintaan GetProdi. Periksa hak akses akun Feeder.', 502);
        }

        $data = $response['data'] ?? [];
        return ['action' => $action, 'data_count' => is_array($data) ? count($data) : 0, 'sample_fields' => ApiIntegrationFieldChecker::sampleFields($data)];
    }

    public function progressPrefix(): string
    {
        return self::PROGRESS_PREFIX;
    }

    public function syncLabel(): string
    {
        return 'program studi';
    }

    protected function jobClass(): string
    {
        return \App\Jobs\SyncPddiktiProgramStudiJob::class;
    }

    /**
     * Dijalankan worker queue: baca GetProdi per batch 500, persist setiap batch (transaksi) sebelum batch berikutnya.
     * Progress berbasis GetCountProdi bila tersedia; jika tidak, indeterminate.
     */
    public function processPddikti(IamApiIntegration $integration, ?string $progressId = null): array
    {
        if (!in_array('pddikti', $integration->supported_sources ?? [], true)) {
            throw new ApiIntegrationSyncException('Integrasi program studi tidak mendukung sumber PDDIKTI.');
        }

        $total = $this->fetchPddiktiCount('GetCountProdi');
        $result = [
            'source_total' => 0,
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'synced' => 0,
            'skipped' => 0,
            'failed' => 0,
            'pages' => 0,
            'expected_total' => $total,
            'skipped_items' => [],
        ];
        $this->updatePddiktiProgress($progressId, [
            'status' => 'running', 'phase' => 'reading', 'progress' => $total === null ? null : 0,
            'processed' => 0, 'total' => $total, 'result' => $result,
            'message' => $total === null ? 'Membaca program studi dari PDDIKTI; total belum diketahui.' : "Membaca {$total} program studi dari PDDIKTI.",
        ]);

        $seenIds = [];
        $offset = 0;
        for ($page = 0; $page < self::MAX_SOURCE_PAGES; $page++) {
            $batch = $this->fetchPddiktiBatch($offset);
            DB::transaction(function () use ($batch, $offset, &$result, &$seenIds): void {
                foreach ($batch as $index => $row) {
                    $this->importPddiktiRow($row, $offset + $index, $seenIds, $result);
                }
            });

            $count = count($batch);
            $result['processed'] += $count;
            $result['source_total'] = $result['processed'];
            $result['synced'] = $result['created'] + $result['updated'];
            if ($count > 0) {
                $result['pages']++;
            }
            $this->updatePddiktiProgress($progressId, [
                'status' => 'running', 'phase' => 'saving',
                'progress' => $this->pddiktiProgressPercent($result['processed'], $total),
                'processed' => $result['processed'], 'total' => $total, 'result' => $result,
                'message' => "Sudah memproses {$result['processed']} program studi dari PDDIKTI.",
            ]);
            unset($batch);
            if ($count < self::PDDIKTI_BATCH_SIZE) {
                return $result;
            }
            $offset += self::PDDIKTI_BATCH_SIZE;
        }

        throw new ApiIntegrationSyncException('Data program studi PDDIKTI mencapai batas ' . self::MAX_SOURCE_PAGES . ' batch tanpa penanda akhir; sinkronisasi tidak dinyatakan selesai.', 422);
    }

    private function importPddiktiRow(mixed $row, int $index, array &$seenIds, array &$result): void
    {
        $reason = $this->validatePddiktiRow($row);
        if ($reason !== null) {
            $this->skipPddikti($result, $index, $row, $reason);
            return;
        }

        $sourceId = trim((string) $row['id_prodi']);
        if (isset($seenIds[$sourceId])) {
            $this->skipPddikti($result, $index, $row, 'UUID program studi duplikat dalam respons GetProdi.');
            return;
        }
        $seenIds[$sourceId] = true;

        $code = trim((string) $row['kode_program_studi']);
        $jenjang = trim((string) $row['nama_jenjang_pendidikan']);
        if (!$this->references->hasActiveJenjang($jenjang)) {
            $this->skipPddikti($result, $index, $row, 'Kode jenjang PDDIKTI tidak tersedia pada master referensi SIAKAD.');
            return;
        }

        $existing = ProgramStudi::withTrashed()->where('id_feeder', $sourceId)->first();
        if (!$existing) {
            $existing = ProgramStudi::withTrashed()->where('source_id', $sourceId)->first();
        }
        $codeTaken = false;
        if (!$existing) {
            $codeMatches = ProgramStudi::withTrashed()->where('kode_prodi', $code)->get();
            $codeTaken = $codeMatches->isNotEmpty();
            // Kode di Feeder tidak dijamin unik: baris lokal yang sudah terhubung ke UUID Feeder lain
            // adalah prodi berbeda (bukan kandidat adopsi). Identitas prodi adalah UUID, bukan kode.
            $candidates = $codeMatches->reject(
                fn (ProgramStudi $program): bool => $program->id_feeder !== null && $program->id_feeder !== $sourceId
            );
            if ($candidates->count() > 1) {
                $this->skipPddikti($result, $index, $row, 'Kode program studi cocok ke beberapa record tujuan; UUID Feeder tidak ditemukan untuk dipastikan.');
                return;
            }
            $existing = $candidates->first();
        }
        if ($existing?->trashed()) {
            $this->skipPddikti($result, $index, $row, 'Program studi tujuan dengan kode tersebut sudah dihapus.');
            return;
        }
        if ($existing && $existing->id_feeder !== null && $existing->id_feeder !== $sourceId) {
            $this->skipPddikti($result, $index, $row, 'Kode program studi sudah dipetakan ke UUID Feeder lain.');
            return;
        }
        if ($existing && $existing->source_id !== null && $existing->source_id !== $sourceId) {
            $this->skipPddikti($result, $index, $row, 'Kode program studi sudah terhubung ke UUID sumber lain.');
            return;
        }

        $attributes = [
            'id_feeder' => $sourceId,
            'source_id' => $sourceId,
            'source_kode_prodi' => $code,
            'kode_prodi_dikti' => $code,
            'nama' => trim((string) $row['nama_program_studi']),
            'jenjang' => $jenjang,
        ];
        if (!$existing || !$existing->is_status_manual) {
            $attributes['is_active'] = (string) ($row['status'] ?? 'A') === 'A';
            $localCode = $code;
            if (!$existing && $codeTaken) {
                // kode_prodi lokal tetap unik; kode resmi Feeder tersimpan di kode_prodi_dikti.
                $localCode = mb_substr($code, 0, 11) . '-' . mb_substr($sourceId, 0, 8);
            }
            $usedByOther = ProgramStudi::withTrashed()->where('kode_prodi', $localCode)
                ->when($existing, fn ($query) => $query->whereKeyNot($existing->getKey()))
                ->exists();
            if ($usedByOther && !$existing) {
                $this->skipPddikti($result, $index, $row, 'Kode program studi lokal sudah dipakai program studi lain dan tidak dapat dibedakan.');
                return;
            }
            if (!$usedByOther) {
                // Baris yang sudah ada mempertahankan kode lokalnya bila kode Feeder dipakai prodi lain.
                $attributes['kode_prodi'] = $localCode;
            }
        }
        if ($existing) {
            $existing->update($attributes);
            $result['updated']++;
        } else {
            ProgramStudi::create($attributes);
            $result['created']++;
        }
    }

    private function fetchPddiktiBatch(int $offset): array
    {
        try {
            $response = $this->neoFeeder->request('GetProdi', [
                'order' => 'kode_program_studi',
                'limit' => self::PDDIKTI_BATCH_SIZE,
                'offset' => $offset,
            ]);
        } catch (\Throwable $exception) {
            throw new ApiIntegrationSyncException('Gagal mengambil program studi dari Neo Feeder PDDIKTI.', 502);
        }
        if (($response['error_code'] ?? null) !== 0) {
            throw new ApiIntegrationSyncException('Neo Feeder PDDIKTI menolak permintaan GetProdi.', 502);
        }
        $batch = $response['data'] ?? [];
        if (!is_array($batch)) {
            throw new ApiIntegrationSyncException('Respons GetProdi dari Neo Feeder tidak valid.', 502);
        }
        if ($batch !== [] && !array_is_list($batch)) {
            $batch = [$batch];
        }
        if (count($batch) > self::PDDIKTI_BATCH_SIZE) {
            throw new ApiIntegrationSyncException('GetProdi mengembalikan lebih dari ' . self::PDDIKTI_BATCH_SIZE . ' record dalam satu batch.', 502);
        }

        return $batch;
    }

    private function validatePddiktiRow(mixed $row): ?string
    {
        if (!is_array($row)) {
            return 'Item GetProdi bukan object data.';
        }
        foreach (['id_prodi', 'kode_program_studi', 'nama_program_studi', 'nama_jenjang_pendidikan'] as $field) {
            if (!isset($row[$field]) || !is_string($row[$field]) || trim($row[$field]) === '') {
                return "Field {$field} wajib tersedia dari GetProdi.";
            }
        }
        if (mb_strlen(trim($row['kode_program_studi'])) > 20 || mb_strlen(trim($row['nama_program_studi'])) > 255 || mb_strlen(trim($row['nama_jenjang_pendidikan'])) > 20) {
            return 'Kode, nama, atau jenjang program studi melebihi panjang kolom tujuan.';
        }

        return null;
    }

    private function skipPddikti(array &$result, int $index, mixed $row, string $reason): void
    {
        $result['skipped']++;
        if (count($result['skipped_items']) < 100) {
            $result['skipped_items'][] = [
                'source_id' => is_array($row) ? ($row['id_prodi'] ?? null) : null,
                'item_ref' => is_array($row) ? ($row['kode_program_studi'] ?? null) : null,
                'row' => $index + 1,
                'reason' => $reason,
            ];
        }
    }

    private function fetchSourceRows(IamApiIntegration $integration): array
    {
        $rows = [];
        $page = 1;
        $lastPage = 1;
        $hasPaginationMetadata = false;

        do {
            try {
                $response = ApiIntegrationService::client($integration, timeoutSeconds: 30)
                    ->get($integration->url_api, ['page' => $page, 'per_page' => 100]);
            } catch (ConnectionException $exception) {
                throw new ApiIntegrationSyncException('Tidak dapat terhubung ke API sumber.', 502);
            }

            if (!$response->successful()) {
                throw new ApiIntegrationSyncException(
                    "API sumber mengembalikan HTTP {$response->status()}.",
                    502
                );
            }

            [$pageRows, $lastPage, $hasPaginationMetadata] = $this->extractPage($response, $page);
            $rows = array_merge($rows, $pageRows);
            $page++;

            if ($lastPage > self::MAX_SOURCE_PAGES) {
                throw new ApiIntegrationSyncException('Data sumber melebihi batas 100 halaman per proses sync.');
            }
        } while ($hasPaginationMetadata && $page <= $lastPage);

        return $rows;
    }

    private function extractPage(Response $response, int $requestedPage): array
    {
        $payload = $response->json();
        if (!is_array($payload)) {
            throw new ApiIntegrationSyncException('Respons API sumber bukan JSON array/object yang valid.');
        }

        if (array_is_list($payload)) {
            return [$payload, 1, false];
        }

        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $data = $payload['data'] ?? null;

        if (is_array($data) && array_is_list($data)) {
            $hasPaginationMetadata = isset($meta['last_page']) || isset($payload['last_page']);
            return [$data, max($requestedPage, (int) ($meta['last_page'] ?? $payload['last_page'] ?? 1)), $hasPaginationMetadata];
        }

        if (is_array($data) && is_array($data['data'] ?? null) && array_is_list($data['data'])) {
            $nestedMeta = is_array($data['meta'] ?? null) ? $data['meta'] : $data;
            $lastPage = (int) ($nestedMeta['last_page'] ?? $meta['last_page'] ?? 1);
            $hasPaginationMetadata = isset($nestedMeta['last_page']) || isset($meta['last_page']);

            return [$data['data'], max($requestedPage, $lastPage), $hasPaginationMetadata];
        }

        throw new ApiIntegrationSyncException('Format respons API sumber tidak sesuai: data harus berupa array.');
    }

    private function validateRow(mixed $row): ?string
    {
        if (!is_array($row)) {
            return 'Item sumber bukan object data.';
        }

        if (!isset($row['source_id']) || (!is_string($row['source_id']) && !is_int($row['source_id'])) || trim((string) $row['source_id']) === '') {
            return 'Field source_id wajib diisi.';
        }

        foreach (['kode_prodi', 'nama', 'jenjang'] as $field) {
            if (!isset($row[$field]) || !is_string($row[$field]) || trim($row[$field]) === '') {
                return "Field {$field} wajib berupa teks.";
            }
        }

        foreach (['kode_prodi' => 20, 'nama' => 255, 'jenjang' => 20] as $field => $maxLength) {
            if (mb_strlen(trim((string) $row[$field])) > $maxLength) {
                return "Field {$field} melebihi {$maxLength} karakter.";
            }
        }

        if ($this->normalizeBoolean($row['is_active'] ?? null) === null) {
            return 'Field is_active wajib berupa boolean.';
        }

        foreach (['kode_prodi_dikti' => 50, 'akreditasi' => 50] as $field => $maxLength) {
            if (array_key_exists($field, $row) && $row[$field] !== null && (!is_string($row[$field]) || mb_strlen(trim($row[$field])) > $maxLength)) {
                return "Field {$field} harus berupa teks maksimal {$maxLength} karakter atau null.";
            }
        }

        if (array_key_exists('fakultas', $row) && $row['fakultas'] !== null && !is_string($row['fakultas'])) {
            return 'Field fakultas harus berupa kode/nama fakultas atau null.';
        }

        return null;
    }

    private function skip(array &$result, int $index, mixed $row, string $reason): void
    {
        $result['skipped']++;
        if (count($result['skipped_items']) < 100) {
            $result['skipped_items'][] = [
                'source_id' => is_array($row) ? ($row['source_id'] ?? null) : null,
                'kode_prodi' => is_array($row) ? ($row['kode_prodi'] ?? null) : null,
                'row' => $index + 1,
                'reason' => $reason,
            ];
        }
    }

    private function normalizeBoolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (in_array($value, [0, 1, '0', '1'], true)) {
            return (bool) $value;
        }

        if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
            return strtolower($value) === 'true';
        }

        return null;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }
}