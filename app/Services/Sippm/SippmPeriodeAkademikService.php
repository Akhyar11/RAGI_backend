<?php

namespace App\Services\Sippm;

use App\Models\Sippm\SippmPeriodeAkademik;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SippmPeriodeAkademikService
{

    /**
     * @return list<string>
     */
    public function getAcademicYearOptions(): array
    {
        $years = [];
        for ($start = 2024; $start <= 2035; $start++) {
            $years[] = $start . '/' . ($start + 1);
        }

        $existing = SippmPeriodeAkademik::query()
            ->distinct()
            ->pluck('tahun_akademik')
            ->filter()
            ->values()
            ->all();

        $merged = array_values(array_unique(array_merge($years, $existing)));
        sort($merged);

        return $merged;
    }

    public function list(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = SippmPeriodeAkademik::query()
            ->with(['createdByUser:id,name', 'updatedByUser:id,name']);

        if (! empty($filters['tahun_akademik']) && strtolower((string) $filters['tahun_akademik']) !== 'all') {
            $query->where('tahun_akademik', trim((string) $filters['tahun_akademik']));
        }

        if (! empty($filters['semester']) && strtolower((string) $filters['semester']) !== 'all') {
            $query->where('semester', trim((string) $filters['semester']));
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== 'all') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->where('nama_periode', 'like', "%{$search}%")
                    ->orWhere('tahun_akademik', 'like', "%{$search}%")
                    ->orWhere('semester', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%");
            });
        }

        $allowedSort = [
            'tahun_akademik',
            'semester',
            'nama_periode',
            'tanggal_mulai',
            'tanggal_selesai',
            'is_active',
            'created_at',
        ];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true)
            ? $filters['sort_by']
            : 'tanggal_mulai';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->orderByDesc('id')->paginate($perPage);
    }

    public function create(array $data, ?int $actorUserId = null): SippmPeriodeAkademik
    {
        $item = DB::transaction(function () use ($data, $actorUserId): SippmPeriodeAkademik {
            $payload = $this->normalizePayload($data, $actorUserId, isCreate: true);

            if ($payload['is_active']) {
                $this->assertNoOverlappingActivePeriod(
                    $payload['tanggal_mulai'],
                    $payload['tanggal_selesai'],
                    null
                );
            }

            return SippmPeriodeAkademik::create($payload);
        });

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'create',
                tableName: 'sippm_periode_akademik',
                recordId: (int) $item->id,
                oldValues: null,
                newValues: $item->toArray(),
                request: request(),
                actorId: $actorUserId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log create SippmPeriodeAkademik: ' . $e->getMessage());
        }

        return $item->fresh(['createdByUser:id,name', 'updatedByUser:id,name']);
    }

    public function update(SippmPeriodeAkademik $item, array $data, ?int $actorUserId = null): SippmPeriodeAkademik
    {
        $oldValues = $item->getOriginal();

        $changes = DB::transaction(function () use ($item, $data, $actorUserId): array {
            $payload = $this->normalizePayload($data, $actorUserId, isCreate: false, existing: $item);

            if ($payload['is_active']) {
                $this->assertNoOverlappingActivePeriod(
                    $payload['tanggal_mulai'],
                    $payload['tanggal_selesai'],
                    (int) $item->id
                );
            }

            $item->update($payload);

            return $item->getChanges();
        });

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'update',
                tableName: 'sippm_periode_akademik',
                recordId: (int) $item->id,
                oldValues: $oldValues,
                newValues: $changes,
                request: request(),
                actorId: $actorUserId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log update SippmPeriodeAkademik: ' . $e->getMessage());
        }

        return $item->fresh(['createdByUser:id,name', 'updatedByUser:id,name']);
    }

    public function delete(SippmPeriodeAkademik $item): void
    {
        $oldValues = $item->getOriginal();
        $id = (int) $item->id;

        $item->delete();

        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: 'delete',
                tableName: 'sippm_periode_akademik',
                recordId: $id,
                oldValues: $oldValues,
                newValues: null,
                request: request(),
                actorId: request()->user()?->id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log delete SippmPeriodeAkademik: ' . $e->getMessage());
        }
    }

    /**
     * Memastikan rentang tanggal periode aktif tidak bertumpang tindih dengan periode aktif lain
     * agar publikasi, HKI, paten, buku, dan hibah tidak pernah terhitung ganda di dua bundle.
     */
    private function assertNoOverlappingActivePeriod(string $startDate, string $endDate, ?int $ignoreId = null): void
    {
        $conflict = SippmPeriodeAkademik::query()
            ->where('is_active', true)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereDate('tanggal_mulai', '<=', $endDate)
            ->whereDate('tanggal_selesai', '>=', $startDate)
            ->orderBy('tanggal_mulai')
            ->first();

        if ($conflict) {
            $cStart = $conflict->tanggal_mulai?->format('Y-m-d') ?? '-';
            $cEnd = $conflict->tanggal_selesai?->format('Y-m-d') ?? '-';

            throw ValidationException::withMessages([
                'tanggal_mulai' => [
                    "Rentang tanggal bertabrakan dengan '{$conflict->nama_periode}' (TA {$conflict->tahun_akademik}: {$cStart} s.d. {$cEnd}). Atur tanggal yang tidak tumpang tindih agar luaran tidak terhitung ganda di beberapa bundle.",
                ],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizePayload(
        array $data,
        ?int $actorUserId,
        bool $isCreate,
        ?SippmPeriodeAkademik $existing = null
    ): array {
        $tahun = trim((string) ($data['tahun_akademik'] ?? $existing?->tahun_akademik ?? ''));
        $semester = trim((string) ($data['semester'] ?? $existing?->semester ?? SippmPeriodeAkademik::SEMESTER_TAHUNAN));
        $nama = trim((string) ($data['nama_periode'] ?? $existing?->nama_periode ?? ''));

        if ($nama === '') {
            $semLabel = SippmPeriodeAkademik::SEMESTER_LABELS[$semester] ?? 'Periode Akademik';
            $nama = "{$semLabel} {$tahun}";
        }

        $start = trim((string) ($data['tanggal_mulai'] ?? $existing?->tanggal_mulai?->format('Y-m-d') ?? ''));
        $end = trim((string) ($data['tanggal_selesai'] ?? $existing?->tanggal_selesai?->format('Y-m-d') ?? ''));

        if ($start !== '' && $end !== '' && $end < $start) {
            throw ValidationException::withMessages([
                'tanggal_selesai' => ['Tanggal selesai tidak boleh lebih awal dari tanggal mulai.'],
            ]);
        }

        $isActive = array_key_exists('is_active', $data)
            ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
            : ($existing ? (bool) $existing->is_active : true);

        $payload = [
            'tahun_akademik' => $tahun,
            'semester' => $semester,
            'nama_periode' => $nama,
            'tanggal_mulai' => $start,
            'tanggal_selesai' => $end,
            'is_active' => $isActive,
            'keterangan' => array_key_exists('keterangan', $data)
                ? ($data['keterangan'] !== null && trim((string) $data['keterangan']) !== '' ? trim((string) $data['keterangan']) : null)
                : $existing?->keterangan,
            'updated_by' => $actorUserId,
        ];

        if ($isCreate) {
            $payload['created_by'] = $actorUserId;
        }

        return $payload;
    }
}
