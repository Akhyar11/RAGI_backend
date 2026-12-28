<?php

namespace App\Services\Spmb;

use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SpmbKodeDiskon;
use App\Models\Spmb\SpmbKodeDiskonPenggunaan;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SpmbKodeDiskonService
{
    public function __construct(private readonly MasterBiayaService $masterBiayaService) {}

    public function create(array $data): SpmbKodeDiskon
    {
        $discountCode = DB::transaction(function () use ($data): SpmbKodeDiskon {
            $jalurIds = $data['jalur_masuk_ids'] ?? [];
            $items = $data['items'];
            $prodiIds = $data['program_studi_ids'] ?? [];
            unset($data['jalur_masuk_ids'], $data['program_studi_ids'], $data['items']);

            $discountCode = SpmbKodeDiskon::create($data);
            $discountCode->jalurMasuk()->sync($jalurIds);
            $discountCode->programStudi()->sync($prodiIds);
            $this->replaceItems($discountCode, $items);

            return $discountCode->load(['jalurMasuk:id,kode,nama', 'programStudi:id,nama,jenjang', 'items.komponenBiaya:id,kode,nama,kategori']);
        });

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'create',
                tableName: 'spmb_kode_diskon',
                recordId: $discountCode->id,
                newValues: array_merge($discountCode->getAttributes(), [
                    'jalur_masuk_ids' => $discountCode->jalurMasuk->pluck('id')->all(),
                    'program_studi_ids' => $discountCode->programStudi->pluck('id')->all(),
                    'items' => $this->ruleSnapshot($discountCode),
                ]),
            );
        } catch (\Throwable $exception) {
            Log::warning('Gagal mencatat audit pembuatan kode diskon SPMB: '.$exception->getMessage());
        }

        return $discountCode;
    }

    public function update(SpmbKodeDiskon $kodeDiskon, array $data): SpmbKodeDiskon
    {
        $updated = DB::transaction(function () use ($kodeDiskon, $data): array {
            $jalurIds = $data['jalur_masuk_ids'] ?? null;
            $items = $data['items'];
            $prodiIds = $data['program_studi_ids'] ?? null;
            unset($data['jalur_masuk_ids'], $data['program_studi_ids'], $data['items']);
            $oldValues = $kodeDiskon->getOriginal();
            $oldItems = $this->ruleSnapshot($kodeDiskon);
            $oldJalurIds = $kodeDiskon->jalurMasuk()->pluck('jalur_masuk_id')->all();
            $kodeDiskon->update($data);

            if ($jalurIds !== null) {
                $kodeDiskon->jalurMasuk()->sync($jalurIds);
            }
            $newValues = $kodeDiskon->getChanges();
            $this->replaceItems($kodeDiskon, $items);
            if ($prodiIds !== null) {
                $changes = $kodeDiskon->programStudi()->sync($prodiIds);
                if (array_filter($changes)) {
                    $newValues['program_studi_ids'] = array_values($prodiIds);
                }
            }
            $newItems = $this->ruleSnapshot($kodeDiskon->load('items.komponenBiaya'));
            if ($newItems !== $oldItems) {
                $newValues['items'] = $newItems;
                $oldValues['items'] = $oldItems;
            }
            if ($jalurIds !== null) {
                $newValues['jalur_masuk_ids'] = array_values($jalurIds);
            }
            if ($newValues !== []) {
                $oldValues['jalur_masuk_ids'] = $oldJalurIds;
            }

            return [
                $kodeDiskon->fresh()->load(['jalurMasuk:id,kode,nama', 'programStudi:id,nama,jenjang', 'items.komponenBiaya:id,kode,nama,kategori']),
                $oldValues,
                $newValues,
            ];
        });

        [$updatedCode, $oldValues, $newValues] = $updated;
        if ($newValues !== []) {
            $newValues['jalur_masuk_ids'] ??= $updatedCode->jalurMasuk->pluck('id')->all();
            try {
                AuditLogService::record(
                    module: 'SPMB',
                    action: 'update',
                    tableName: 'spmb_kode_diskon',
                    recordId: $updatedCode->id,
                    oldValues: $oldValues,
                    newValues: $newValues,
                );
            } catch (\Throwable $exception) {
                Log::warning('Gagal mencatat audit perubahan kode diskon SPMB: '.$exception->getMessage());
            }
        }

        return $updatedCode;
    }

    public function delete(SpmbKodeDiskon $kodeDiskon): bool
    {
        return (bool) $kodeDiskon->delete();
    }

    /**
     * Pratinjau potongan per komponen untuk tagihan pendaftaran dan perkiraan daftar ulang.
     *
     * @return array{kode:string,subtotal_komponen:float,nominal_diskon:float,total_setelah_diskon:float,nominal_diskon_daftar_ulang:float,rincian:list<array<string,mixed>>,already_applied:bool}
     */
    public function preview(
        string $kode,
        int $jalurMasukId,
        int $programStudiId,
        int $gelombangId,
        ?PendaftaranCalonMhs $pendaftaran = null,
    ): array {
        $normalizedCode = Str::upper(trim($kode));
        $existingUsage = $pendaftaran
            ? SpmbKodeDiskonPenggunaan::where('pendaftaran_id', $pendaftaran->id)->first()
            : null;

        if ($existingUsage) {
            if ($existingUsage->kode_diskon !== $normalizedCode) {
                $this->invalid('Kode diskon lain sudah diterapkan pada pendaftaran ini.');
            }

            $discount = (float) $existingUsage->nominal_diskon;
            $subtotal = (float) $existingUsage->subtotal_komponen;
            $reenrollment = $this->masterBiayaService->buildDetailTagihan($jalurMasukId, $programStudiId, false);
            $laterLines = $this->calculateLines(
                $existingUsage->aturan ?? [],
                $reenrollment,
                app(SpmbPotonganCalonService::class)->buildDaftarUlangPotonganPayload($pendaftaran, $reenrollment),
            );

            return [
                'kode' => $existingUsage->kode_diskon,
                'subtotal_komponen' => $subtotal,
                'nominal_diskon' => $discount,
                'total_setelah_diskon' => max(0, round($subtotal - $discount, 2)),
                'nominal_diskon_daftar_ulang' => $this->sumLines($laterLines),
                'rincian' => array_map(fn (array $line) => $line + ['tahap' => 'daftar_ulang'], $laterLines),
                'already_applied' => true,
            ];
        }

        if ($pendaftaran && $this->hasRegistrationBill($pendaftaran->id)) {
            $this->invalid('Tagihan pendaftaran sudah dibuat. Kode diskon harus dimasukkan sebelum tagihan diterbitkan.');
        }

        $discountCode = SpmbKodeDiskon::query()->where('kode', $normalizedCode)->first();
        if (! $discountCode) {
            $this->invalid('Kode diskon tidak ditemukan atau sudah tidak berlaku.');
        }

        $this->assertCodeIsUsable($discountCode);
        $this->assertScopeMatches($discountCode, $jalurMasukId, $gelombangId, $programStudiId);

        $rules = $this->ruleSnapshot($discountCode);
        $details = $this->registrationDetails($jalurMasukId, $programStudiId);
        $reenrollment = $this->masterBiayaService->buildDetailTagihan($jalurMasukId, $programStudiId, false);
        $this->assertRulesMatch($rules, array_merge($details, $reenrollment));

        $otherDiscount = $pendaftaran
            ? app(SpmbPotonganCalonService::class)->buildPotonganPayload($pendaftaran, 'pendaftaran', $details)
            : [];
        $lines = $this->calculateLines($rules, $details, $otherDiscount);
        // Urutan sama dengan tagihan daftar ulang: diskon gelombang/potongan calon dulu, lalu kode diskon.
        $potonganService = app(SpmbPotonganCalonService::class);
        $laterLines = $this->calculateLines($rules, $reenrollment, $pendaftaran && (int) $pendaftaran->gelombang_id === $gelombangId
            ? $potonganService->buildDaftarUlangPotonganPayload($pendaftaran, $reenrollment)
            : $potonganService->potonganGelombang($gelombangId, $reenrollment));

        $this->assertClaimQuotaAvailable($discountCode);

        $subtotal = $this->sumNominal($details);
        $amount = $this->sumLines($lines);
        $alreadyDiscounted = array_sum(array_column($otherDiscount, 'nominal_potongan'));

        return [
            'kode' => $discountCode->kode,
            'subtotal_komponen' => $subtotal,
            'nominal_diskon' => $amount,
            'total_setelah_diskon' => max(0, round($subtotal - $alreadyDiscounted - $amount, 2)),
            'nominal_diskon_daftar_ulang' => $this->sumLines($laterLines),
            'rincian' => array_merge(
                array_map(fn (array $line) => $line + ['tahap' => 'pendaftaran'], $lines),
                array_map(fn (array $line) => $line + ['tahap' => 'daftar_ulang'], $laterLines),
            ),
            'already_applied' => false,
        ];
    }

    /**
     * Reserve a code once per registration and persist its monetary snapshot.
     * The coupon row lock prevents concurrent requests from exceeding its usage limit.
     *
     * @param array<int, array<string, mixed>> $details
     * @param array<int, array<string, mixed>> $existingPotongan
     */
    public function applyToRegistration(
        PendaftaranCalonMhs $pendaftaran,
        ?string $kode,
        array $details,
        array $existingPotongan = [],
        bool $allowIssuedBill = false,
    ): ?SpmbKodeDiskonPenggunaan {
        $existingUsage = SpmbKodeDiskonPenggunaan::where('pendaftaran_id', $pendaftaran->id)->first();
        $normalizedCode = Str::upper(trim((string) $kode));

        if ($existingUsage) {
            if ($normalizedCode !== '' && $existingUsage->kode_diskon !== $normalizedCode) {
                $this->invalid('Kode diskon sudah diterapkan dan tidak dapat diganti.');
            }

            return $existingUsage;
        }

        if ($normalizedCode === '') {
            return null;
        }

        if (! $allowIssuedBill && $this->hasRegistrationBill($pendaftaran->id)) {
            $this->invalid('Tagihan pendaftaran sudah dibuat. Kode diskon harus dimasukkan sebelum tagihan diterbitkan.');
        }

        return DB::transaction(function () use ($pendaftaran, $normalizedCode, $details, $existingPotongan) {
            $lockedApplication = PendaftaranCalonMhs::query()->whereKey($pendaftaran->id)->lockForUpdate()->firstOrFail();

            $discountCode = SpmbKodeDiskon::query()
                ->where('kode', $normalizedCode)
                ->lockForUpdate()
                ->first();

            if (! $discountCode) {
                $this->invalid('Kode diskon tidak ditemukan atau sudah tidak berlaku.');
            }

            $existingUsage = SpmbKodeDiskonPenggunaan::where('pendaftaran_id', $pendaftaran->id)->first();
            if ($existingUsage) {
                if ($existingUsage->kode_diskon !== $normalizedCode) {
                    $this->invalid('Kode diskon lain sudah diterapkan pada pendaftaran ini.');
                }

                return $existingUsage;
            }

            $this->assertCodeIsUsable($discountCode);
            $this->assertScopeMatches(
                $discountCode,
                (int) $lockedApplication->resolveJalurMasukId(),
                (int) $lockedApplication->gelombang_id,
                (int) $lockedApplication->program_studi_id,
            );
            $eligibleDetails = array_values(array_filter(
                $details,
                static fn (array $item): bool => ! empty($item['komponen_biaya_id']) && (float) ($item['nominal'] ?? 0) > 0,
            ));
            $rules = $this->ruleSnapshot($discountCode);
            $reenrollment = $this->masterBiayaService->buildDetailTagihan(
                (int) $lockedApplication->resolveJalurMasukId(),
                (int) $lockedApplication->program_studi_id,
                false,
            );
            $this->assertRulesMatch($rules, array_merge($eligibleDetails, $reenrollment));

            $subtotal = $this->sumNominal($eligibleDetails);
            $amount = $this->sumLines($this->calculateLines($rules, $eligibleDetails, $existingPotongan));

            $this->assertClaimQuotaAvailable($discountCode);

            $usage = SpmbKodeDiskonPenggunaan::create([
                'kode_diskon_id' => $discountCode->id,
                'pendaftaran_id' => $pendaftaran->id,
                'kode_diskon' => $discountCode->kode,
                'subtotal_komponen' => $subtotal,
                'nominal_diskon' => $amount,
                'aturan' => $rules,
                'digunakan_at' => now(),
            ]);

            try {
                AuditLogService::record(
                    module: 'SPMB',
                    action: 'claim',
                    tableName: $usage->getTable(),
                    recordId: $usage->id,
                    newValues: [
                        'kode_diskon' => $usage->kode_diskon,
                        'pendaftaran_id' => $usage->pendaftaran_id,
                        'subtotal_komponen' => $subtotal,
                        'nominal_diskon' => $amount,
                    ],
                );
            } catch (\Throwable $exception) {
                Log::warning('Gagal mencatat audit klaim kode diskon: '.$exception->getMessage());
            }

            return $usage;
        });
    }

    /**
     * Lepas kode diskon dari pendaftaran (dipakai admin saat mengganti/menghapus kode).
     * Hanya boleh selama tagihan pendaftaran belum terbit, karena potongan sudah masuk ke tagihan/VA.
     * Menghapus catatan penggunaan otomatis mengembalikan kuota klaim kode.
     */
    public function releaseFromRegistration(PendaftaranCalonMhs $pendaftaran): void
    {
        $usage = SpmbKodeDiskonPenggunaan::where('pendaftaran_id', $pendaftaran->id)->first();
        if (! $usage) {
            return;
        }

        if ($usage->tagihan_id || $this->hasRegistrationBill($pendaftaran->id)) {
            $this->invalid('Tagihan pendaftaran sudah terbit dengan potongan kode ini, sehingga kode tidak dapat diubah. Batalkan/terbitkan ulang tagihan lebih dulu.');
        }

        $oldValues = $usage->getOriginal();
        $usage->delete();

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'release',
                tableName: $usage->getTable(),
                recordId: $usage->id,
                oldValues: $oldValues,
                newValues: null,
            );
        } catch (\Throwable $exception) {
            Log::warning('Gagal mencatat audit pelepasan kode diskon: '.$exception->getMessage());
        }
    }

    public function ensureCodeMatchesRegistration(PendaftaranCalonMhs $pendaftaran, ?string $kode): void
    {
        $usage = SpmbKodeDiskonPenggunaan::where('pendaftaran_id', $pendaftaran->id)->first();
        $normalizedCode = Str::upper(trim((string) $kode));

        if ($usage && $normalizedCode !== '' && $usage->kode_diskon !== $normalizedCode) {
            $this->invalid('Kode diskon sudah diterapkan dan tidak dapat diganti.');
        }

        if (! $usage && $normalizedCode !== '') {
            $this->invalid('Tagihan pendaftaran sudah dibuat tanpa kode diskon. Kode tidak dapat ditambahkan setelah tagihan diterbitkan.');
        }
    }

    /** Potongan tagihan pendaftaran, satu baris per komponen. */
    public function toTagihanPotongan(?SpmbKodeDiskonPenggunaan $penggunaan, array $details = [], array $existingPotongan = []): array
    {
        if (! $penggunaan || (float) $penggunaan->nominal_diskon <= 0) {
            return [];
        }

        return $this->toPotongan($penggunaan, $this->calculateLines($penggunaan->aturan ?? [], $details, $existingPotongan));
    }

    /** Potongan tagihan daftar ulang dari aturan yang tersimpan saat kode diklaim. */
    public function daftarUlangPotongan(PendaftaranCalonMhs $pendaftaran, array $details, array $existingPotongan = []): array
    {
        $penggunaan = SpmbKodeDiskonPenggunaan::where('pendaftaran_id', $pendaftaran->id)->first();
        if (! $penggunaan || empty($penggunaan->aturan)) {
            return [];
        }

        return $this->toPotongan($penggunaan, $this->calculateLines($penggunaan->aturan, $details, $existingPotongan));
    }

    private function toPotongan(SpmbKodeDiskonPenggunaan $penggunaan, array $lines): array
    {
        return array_map(fn (array $line) => [
            'tipe' => 'diskon',
            'nominal_potongan' => $line['nominal_diskon'],
            'komponen_biaya_id' => $line['komponen_biaya_id'],
            'keterangan' => 'Kode diskon '.$penggunaan->kode_diskon.' — '.$line['nama'],
        ], $lines);
    }

    public function attachTagihan(SpmbKodeDiskonPenggunaan $penggunaan, int $tagihanId): SpmbKodeDiskonPenggunaan
    {
        $penggunaan->update(['tagihan_id' => $tagihanId]);

        return $penggunaan->fresh();
    }

    /** @return array<int, array<string, mixed>> */
    private function registrationDetails(int $jalurMasukId, int $programStudiId): array
    {
        $details = $this->masterBiayaService->buildDetailTagihan($jalurMasukId, $programStudiId, true);
        $eligible = array_values(array_filter(
            $details,
            static fn (array $item): bool => ! empty($item['komponen_biaya_id']) && (float) ($item['nominal'] ?? 0) > 0,
        ));

        if ($eligible === []) {
            $this->invalid('Belum ada komponen Master Biaya yang disetel sebagai beban pendaftaran untuk pilihan ini.');
        }

        return $eligible;
    }

    private function assertCodeIsUsable(SpmbKodeDiskon $discountCode): void
    {
        $today = now(config('spmb.timezone', 'Asia/Jakarta'))->toDateString();

        if (! $discountCode->is_active) {
            $this->invalid('Kode diskon sedang tidak aktif.');
        }
        if ($discountCode->berlaku_mulai && $discountCode->berlaku_mulai->toDateString() > $today) {
            $this->invalid('Kode diskon belum memasuki masa berlaku.');
        }
        if ($discountCode->berlaku_sampai && $discountCode->berlaku_sampai->toDateString() < $today) {
            $this->invalid('Masa berlaku kode diskon sudah berakhir.');
        }
    }

    private function assertScopeMatches(SpmbKodeDiskon $discountCode, int $jalurMasukId, int $gelombangId, int $programStudiId): void
    {
        app(SpmbGelombangResolver::class)->assertCompatible(
            GelombangPenerimaan::query()->find($gelombangId),
            $jalurMasukId,
            'kode_diskon',
            $programStudiId,
        );

        if ($discountCode->jalurMasuk()->exists()
            && ! $discountCode->jalurMasuk()->whereKey($jalurMasukId)->exists()) {
            $this->invalid('Kode diskon tidak berlaku untuk jalur masuk yang dipilih.');
        }

        if ($discountCode->programStudi()->exists()
            && ! $discountCode->programStudi()->whereKey($programStudiId)->exists()) {
            $this->invalid('Kode diskon tidak berlaku untuk program studi yang dipilih.');
        }
    }

    private function assertClaimQuotaAvailable(SpmbKodeDiskon $discountCode): void
    {
        if ($discountCode->batas_penggunaan !== null
            && $discountCode->penggunaan()->count() >= $discountCode->batas_penggunaan) {
            $this->invalid('Kuota klaim kode diskon sudah habis.');
        }
    }

    private function replaceItems(SpmbKodeDiskon $discountCode, array $items): void
    {
        $discountCode->items()->delete();
        foreach ($items as $item) {
            $discountCode->items()->create([
                'komponen_biaya_id' => $item['komponen_biaya_id'],
                'tipe_diskon' => $item['tipe_diskon'],
                'nilai' => $item['nilai'],
                'maksimum_potongan' => $item['maksimum_potongan'] ?? null,
            ]);
        }
    }

    /** @return list<array{komponen_biaya_id:int,nama:string,tipe_diskon:string,nilai:float,maksimum_potongan:?float}> */
    private function ruleSnapshot(SpmbKodeDiskon $discountCode): array
    {
        $discountCode->loadMissing('items.komponenBiaya');

        return $discountCode->items->map(fn ($item) => [
            'komponen_biaya_id' => (int) $item->komponen_biaya_id,
            'nama' => (string) $item->komponenBiaya?->nama,
            'tipe_diskon' => $item->tipe_diskon,
            'nilai' => (float) $item->nilai,
            'maksimum_potongan' => $item->maksimum_potongan === null ? null : (float) $item->maksimum_potongan,
        ])->values()->all();
    }

    private function assertRulesMatch(array $rules, array $details): void
    {
        if ($rules === []) {
            $this->invalid('Kode diskon belum memiliki aturan komponen biaya.');
        }

        $componentIds = array_map('intval', array_column($details, 'komponen_biaya_id'));
        if (array_intersect(array_column($rules, 'komponen_biaya_id'), $componentIds) === []) {
            $this->invalid('Kode diskon tidak berlaku untuk komponen biaya pada pilihan ini.');
        }
    }

    /**
     * Hitung potongan tiap komponen, dibatasi sisa nominal setelah potongan lain pada komponen itu.
     *
     * @return list<array{komponen_biaya_id:int,nama:string,nominal_biaya:float,nominal_diskon:float}>
     */
    private function calculateLines(array $rules, array $details, array $existingPotongan = []): array
    {
        $rules = array_column($rules, null, 'komponen_biaya_id');
        $lines = [];

        foreach ($details as $detail) {
            $componentId = (int) ($detail['komponen_biaya_id'] ?? 0);
            $rule = $rules[$componentId] ?? null;
            $base = (float) ($detail['nominal'] ?? 0);
            if (! $rule || $base <= 0) {
                continue;
            }

            $other = 0.0;
            foreach ($existingPotongan as $potongan) {
                if ((int) ($potongan['komponen_biaya_id'] ?? 0) === $componentId) {
                    $other += (float) $potongan['nominal_potongan'];
                }
            }
            $remaining = max(0, $base - $other);

            $amount = match ($rule['tipe_diskon']) {
                SpmbKodeDiskon::TIPE_PERSEN => $base * $rule['nilai'] / 100,
                SpmbKodeDiskon::TIPE_NOMINAL => $rule['nilai'],
                SpmbKodeDiskon::TIPE_TOTAL_TETAP => max(0, $remaining - $rule['nilai']),
                default => 0.0,
            };
            if ($rule['maksimum_potongan'] !== null) {
                $amount = min($amount, $rule['maksimum_potongan']);
            }
            $amount = round(min($amount, $remaining), 2);

            if ($amount > 0) {
                $lines[] = [
                    'komponen_biaya_id' => $componentId,
                    'nama' => $rule['nama'],
                    'nominal_biaya' => $base,
                    'nominal_diskon' => $amount,
                ];
            }
        }

        return $lines;
    }

    private function sumLines(array $lines): float
    {
        return round(array_sum(array_column($lines, 'nominal_diskon')), 2);
    }

    /** @param array<int, array<string, mixed>> $details */
    private function sumNominal(array $details): float
    {
        return round(array_sum(array_map(
            static fn (array $item): float => (float) ($item['nominal'] ?? 0),
            $details,
        )), 2);
    }

    private function hasRegistrationBill(int $pendaftaranId): bool
    {
        return TagihanMahasiswa::query()
            ->where('calon_mahasiswa_id', $pendaftaranId)
            ->where('source_system', 'SPMB')
            ->where(function ($query) {
                $query->where('tipe_referensi', TagihanMahasiswa::TIPE_SPMB_PENDAFTARAN)
                    ->orWhereNull('tipe_referensi');
            })
            ->exists();
    }

    /**
     * Pastikan kode ada di daftar kode diskon dan masih dapat dipakai. Dipakai saat draft biodata
     * disimpan, agar kode asal ketik tidak tersimpan dan baru gagal saat tagihan diterbitkan.
     */
    public function assertKodeTersedia(string $kode): void
    {
        $discountCode = SpmbKodeDiskon::query()->where('kode', Str::upper(trim($kode)))->first();
        if (! $discountCode) {
            $this->invalid('Kode diskon tidak ditemukan atau sudah tidak berlaku.');
        }

        $this->assertCodeIsUsable($discountCode);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['kode_diskon' => $message]);
    }
}
