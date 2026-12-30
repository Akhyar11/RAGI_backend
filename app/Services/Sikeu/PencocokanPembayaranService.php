<?php

namespace App\Services\Sikeu;

use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PencocokanPembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PencocokanPembayaranService
{
    public function studentOptions(int $mahasiswaId, bool $isCalon = false): array
    {
        $calonIds = $isCalon ? [$mahasiswaId] : $this->calonIdsFor($mahasiswaId);

        $payments = Pembayaran::query()
            ->where('status', 'success')
            ->where(function ($query) {
                $query->whereNotNull('legacy_source')
                    ->orWhere('channel_bayar', 'MIGRASI')
                    ->orWhere('kode_transaksi', 'like', 'C-%');
            })
            ->whereHas('tagihan', function ($query) use ($mahasiswaId, $calonIds, $isCalon) {
                $query->where(function ($q) use ($mahasiswaId, $calonIds, $isCalon) {
                    if ($isCalon) {
                        $q->where('calon_mahasiswa_id', $mahasiswaId);
                    } else {
                        $q->where('mahasiswa_id', $mahasiswaId);
                        if (!empty($calonIds)) {
                            $q->orWhereIn('calon_mahasiswa_id', $calonIds);
                        }
                    }
                });
            })
            ->with([
                'tagihan:id,mahasiswa_id,nomor_tagihan,total_tagihan,total_bayar,status,catatan_approval,source_system',
                'tagihan.details.masterBiaya',
                'matchingRequests' => fn ($query) => $query->latest('id'),
            ])
            ->orderByDesc('waktu_bayar')
            ->get();

        $paymentItems = $payments->map(function (Pembayaran $payment) {
            $source = $payment->tagihan;
            $latestRequest = $payment->matchingRequests->first();
            $isEligible = $this->isEligible($payment, $source);
            $hasDetailRincian = (bool) ($source?->details && $source->details->isNotEmpty());
            $catatanBersih = Pembayaran::cleanCatatanForDisplay($payment->catatan);
            $rincianPembayaran = Pembayaran::resolveRincianSummary($source, $payment->catatan, 'Pembayaran Migrasi (belum dirinci)');

            return [
                'id' => $payment->id,
                'kode_transaksi' => $payment->kode_transaksi,
                'jumlah_bayar' => (float) $payment->jumlah_bayar,
                'waktu_bayar' => $payment->waktu_bayar,
                'channel_bayar' => $payment->channel_bayar,
                'catatan' => $payment->catatan,
                'catatan_bersih' => $catatanBersih,
                'rincian_pembayaran' => $rincianPembayaran,
                'has_detail_rincian' => $hasDetailRincian,
                'tagihan_asal' => [
                    'id' => $source->id,
                    'nomor_tagihan' => $source->nomor_tagihan,
                    'catatan_approval' => $source->catatan_approval,
                    'source_system' => $source->source_system,
                    'details' => $source->details->map(fn (DetailTagihan $detail) => [
                        'id' => $detail->id,
                        'nama_biaya' => $detail->masterBiaya?->nama ?? 'Komponen Biaya',
                        'keterangan' => $detail->keterangan ?: ($detail->masterBiaya?->nama ?? 'Komponen Biaya'),
                        'terbayar' => (float) $detail->terbayar,
                    ])->values(),
                ],
                'is_eligible' => $isEligible,
                'status_pencocokan' => $latestRequest?->status,
                'alasan_tidak_eligible' => $isEligible ? null : $this->eligibilityMessage($payment, $source, $latestRequest),
            ];
        })->values();

        $targetBills = TagihanMahasiswa::query()
            ->where(function ($query) use ($mahasiswaId, $calonIds, $isCalon) {
                if ($isCalon) {
                    $query->where('calon_mahasiswa_id', $mahasiswaId);
                } else {
                    $query->where('mahasiswa_id', $mahasiswaId);
                    if (!empty($calonIds)) {
                        $query->orWhereIn('calon_mahasiswa_id', $calonIds);
                    }
                }
            })
            ->whereNotIn('status', ['batal'])
            ->with(['details.masterBiaya'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (TagihanMahasiswa $tagihan) => [
                'id' => $tagihan->id,
                'nomor_tagihan' => $tagihan->nomor_tagihan,
                'status' => $tagihan->status,
                'details' => $tagihan->details->map(fn (DetailTagihan $detail) => [
                    'id' => $detail->id,
                    'nama_biaya' => $detail->masterBiaya?->nama ?? 'Komponen Biaya',
                    'nominal_bersih' => (float) ($detail->nominal_bersih ?: max(0, $detail->nominal - $detail->potongan)),
                    'terbayar' => (float) $detail->terbayar,
                    'sisa' => $detail->sisa,
                ])->values(),
            ])->values();

        return [
            'pembayaran' => $paymentItems,
            'tagihan_tujuan' => $targetBills,
        ];
    }

    public function submit(int $mahasiswaId, int $userId, array $data, bool $isCalon = false): PencocokanPembayaran
    {
        return DB::transaction(function () use ($mahasiswaId, $userId, $data, $isCalon) {
            $ownerId = $isCalon ? null : $mahasiswaId;
            $calonIds = $isCalon ? [$mahasiswaId] : $this->calonIdsFor($mahasiswaId);

            $payment = Pembayaran::query()->lockForUpdate()->findOrFail($data['pembayaran_id']);
            $source = TagihanMahasiswa::query()->lockForUpdate()->findOrFail($payment->tagihan_id);

            if (! $this->ownsBill($source, $ownerId, $calonIds)) {
                throw new InvalidArgumentException('Pembayaran tidak ditemukan pada akun mahasiswa ini.');
            }
            if (! $this->isEligible($payment, $source)) {
                throw new InvalidArgumentException('Pembayaran ini tidak memenuhi syarat untuk diajukan atau sudah memiliki pengajuan aktif.');
            }

            $detailIds = ! empty($data['to_detail_tagihan_ids'])
                ? array_values(array_unique(array_map('intval', $data['to_detail_tagihan_ids'])))
                : [(int) $data['to_detail_tagihan_id']];

            $details = DetailTagihan::query()
                ->with('tagihan')
                ->whereIn('id', $detailIds)
                ->lockForUpdate()
                ->get();

            if ($details->count() !== count($detailIds)) {
                throw new InvalidArgumentException('Sebagian rincian tagihan tujuan tidak ditemukan.');
            }

            $totalRemaining = 0.0;
            foreach ($details as $detail) {
                $target = $detail->tagihan;
                if (! $target || ! $this->ownsBill($target, $ownerId, $calonIds) || $target->status === 'batal' || (int) $target->id === (int) $source->id) {
                    throw new InvalidArgumentException('Tagihan tujuan tidak valid untuk dicocokkan.');
                }
                $totalRemaining += max(0.0, (float) $detail->nominal - (float) $detail->terbayar);
            }

            if ($totalRemaining + 0.01 < (float) $payment->jumlah_bayar) {
                throw new InvalidArgumentException('Total sisa komponen tagihan yang dipilih belum mencukupi nominal pembayaran.');
            }

            $firstDetail = $details->first();

            return PencocokanPembayaran::create([
                'pembayaran_id' => $payment->id,
                'mahasiswa_id' => $ownerId,
                'calon_mahasiswa_id' => $isCalon ? $mahasiswaId : null,
                'from_tagihan_id' => $source->id,
                'to_tagihan_id' => $firstDetail->tagihan_id,
                'to_detail_tagihan_id' => $firstDetail->id,
                'to_detail_tagihan_ids' => $detailIds,
                'alasan' => $data['alasan'],
                'status' => 'pending',
                'diajukan_oleh' => $userId,
            ]);
        });
    }

    public function adminIndex(array $filters): LengthAwarePaginator
    {
        $query = PencocokanPembayaran::query()
            ->with([
                'pembayaran:id,tagihan_id,kode_transaksi,jumlah_bayar,waktu_bayar,channel_bayar,status,catatan',
                'mahasiswa:id,nim,nama_lengkap',
                'calonMahasiswa:id,nim,nama_lengkap',
                'tagihanAsal:id,nomor_tagihan,catatan_approval,source_system',
                'tagihanAsal.details.masterBiaya:id,nama',
                'tagihanTujuan:id,nomor_tagihan',
                'detailTagihanTujuan:id,master_biaya_id',
                'detailTagihanTujuan.masterBiaya:id,nama',
                'diajukanOleh:id,name',
                'diputuskanOleh:id,name',
            ]);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search) {
                $builder->whereHas('pembayaran', fn ($q) => $q->where('kode_transaksi', 'like', "%{$search}%"))
                    ->orWhereHas('mahasiswa', fn ($q) => $q->where('nim', 'like', "%{$search}%")->orWhere('nama_lengkap', 'like', "%{$search}%"))
                    ->orWhereHas('calonMahasiswa', fn ($q) => $q->where('nim', 'like', "%{$search}%")->orWhere('nama_lengkap', 'like', "%{$search}%"))
                    ->orWhereHas('tagihanAsal', fn ($q) => $q->where('nomor_tagihan', 'like', "%{$search}%"))
                    ->orWhereHas('tagihanTujuan', fn ($q) => $q->where('nomor_tagihan', 'like', "%{$search}%"));
            });
        }

        $allowedSorts = ['created_at', 'status', 'diputuskan_pada'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSorts, true) ? $filters['sort_by'] : 'created_at';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)
            ->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 15))))
            // Antrean menampilkan satu kolom identitas, untuk mahasiswa maupun calon.
            ->through(fn (PencocokanPembayaran $match) => $match->mahasiswa
                ? $match
                : $match->setRelation('mahasiswa', $match->calonMahasiswa));
    }

    public function approve(int $requestId, int $reviewerId, ?string $note = null): PencocokanPembayaran
    {
        return DB::transaction(function () use ($requestId, $reviewerId, $note) {
            $match = PencocokanPembayaran::query()->lockForUpdate()->findOrFail($requestId);
            $this->assertPending($match);

            $payment = Pembayaran::query()->lockForUpdate()->findOrFail($match->pembayaran_id);
            $source = TagihanMahasiswa::query()->lockForUpdate()->findOrFail($match->from_tagihan_id);
            $target = TagihanMahasiswa::query()->lockForUpdate()->findOrFail($match->to_tagihan_id);
            $detail = DetailTagihan::query()->lockForUpdate()->findOrFail($match->to_detail_tagihan_id);

            if ((int) $payment->tagihan_id !== (int) $source->id || (int) $detail->tagihan_id !== (int) $target->id) {
                throw new InvalidArgumentException('Relasi pembayaran atau rincian tagihan berubah sejak pengajuan dibuat.');
            }
            $ownerId = $match->mahasiswa_id ? (int) $match->mahasiswa_id : null;
            $calonIds = $ownerId ? $this->calonIdsFor($ownerId) : [(int) $match->calon_mahasiswa_id];
            if (! $this->ownsBill($source, $ownerId, $calonIds) || ! $this->ownsBill($target, $ownerId, $calonIds)) {
                throw new InvalidArgumentException('Tagihan asal dan tujuan tidak lagi dimiliki mahasiswa yang sama.');
            }
            if ($payment->status !== 'success' || ! $this->isMigratedPayment($payment) || (float) $payment->jumlah_bayar <= 0) {
                throw new InvalidArgumentException('Transaksi bukan pembayaran migrasi yang berhasil.');
            }
            $sourceAllocation = $this->sourceAllocationState($source);
            if (! $sourceAllocation['is_consistent']) {
                throw new InvalidArgumentException('Alokasi tagihan asal tidak konsisten dengan transaksi pembayaran yang tercatat.');
            }
            if (KoreksiAlokasiService::isPeriodeTutup($payment->waktu_bayar?->toDateString())) {
                throw new InvalidArgumentException('Pembayaran berada pada periode akuntansi yang sudah ditutup.');
            }
            $detailIds = ! empty($match->to_detail_tagihan_ids)
                ? array_values(array_unique(array_map('intval', $match->to_detail_tagihan_ids)))
                : [(int) $match->to_detail_tagihan_id];
            $targetDetails = DetailTagihan::query()
                ->with('tagihan')
                ->whereIn('id', $detailIds)
                ->lockForUpdate()
                ->get();
            if ($targetDetails->isEmpty()) {
                throw new InvalidArgumentException('Rincian tagihan tujuan tidak ditemukan.');
            }
            $totalTargetRemaining = $targetDetails->sum(fn (DetailTagihan $d) => max(0.0, (float) $d->nominal - (float) $d->terbayar));
            if ($totalTargetRemaining + 0.01 < (float) $payment->jumlah_bayar) {
                throw new InvalidArgumentException('Total sisa komponen tagihan tujuan tidak mencukupi nominal pembayaran.');
            }

            $sourceBefore = $source->only(['status', 'total_bayar']);
            $targetBefore = $target->only(['status', 'total_bayar']);
            $detailBefore = $detail->only(['terbayar']);
            $paymentBefore = $payment->only(['tagihan_id', 'catatan']);

            if (! $sourceAllocation['is_unallocated']) {
                $remainingSourceAllocation = (float) $payment->jumlah_bayar;
                $sourceDetails = DetailTagihan::query()
                    ->where('tagihan_id', $source->id)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();
                foreach ($sourceDetails as $sourceDetail) {
                    if ($remainingSourceAllocation <= 0.01) {
                        break;
                    }
                    $oldSourceDetail = $sourceDetail->only(['terbayar']);
                    $amountToRemove = min($remainingSourceAllocation, (float) $sourceDetail->terbayar);
                    if ($amountToRemove <= 0) {
                        continue;
                    }
                    $sourceDetail->terbayar = (float) $sourceDetail->terbayar - $amountToRemove;
                    $sourceDetail->save();
                    $remainingSourceAllocation -= $amountToRemove;
                    $this->auditUpdate($sourceDetail, $oldSourceDetail, $sourceDetail->only(['terbayar']));
                }

                if ($sourceDetails->isNotEmpty() && $remainingSourceAllocation > 0.01) {
                    throw new InvalidArgumentException('Alokasi rincian pada tagihan asal tidak konsisten dengan nominal pembayaran.');
                }

                $source->total_bayar = max(0, (float) $source->total_bayar - (float) $payment->jumlah_bayar);
                if ($source->total_bayar <= 0.01 && (str_starts_with((string) $source->nomor_tagihan, 'TRX-LEG-') || $sourceDetails->isEmpty())) {
                    $source->status = 'batal';
                } else {
                    $source->status = KoreksiAlokasiService::hitungStatus($source, (float) $source->total_bayar);
                }
                $source->save();
            }

            $remainingToAllocate = (float) $payment->jumlah_bayar;
            $allocatedLabels = [];
            foreach ($targetDetails as $targetDetail) {
                if ($remainingToAllocate <= 0.01) {
                    break;
                }
                $sisaDetail = max(0.0, (float) $targetDetail->nominal - (float) $targetDetail->terbayar);
                $alloc = min($remainingToAllocate, $sisaDetail);
                if ($alloc <= 0) {
                    continue;
                }
                $oldDetail = $targetDetail->only(['terbayar']);
                $targetDetail->terbayar = (float) $targetDetail->terbayar + $alloc;
                $targetDetail->save();
                $this->auditUpdate($targetDetail, $oldDetail, $targetDetail->only(['terbayar']));

                $bill = $targetDetail->tagihan;
                if ($bill) {
                    $oldBill = $bill->only(['status', 'total_bayar']);
                    $bill->total_bayar = (float) $bill->total_bayar + $alloc;
                    $bill->status = KoreksiAlokasiService::hitungStatus($bill, (float) $bill->total_bayar);
                    $bill->save();
                    $this->auditUpdate($bill, $oldBill, $bill->only(['status', 'total_bayar']));
                }

                $remainingToAllocate -= $alloc;
                $allocatedLabels[] = $targetDetail->masterBiaya()->value('nama') ?? ('#' . $targetDetail->id);
            }

            $payment->tagihan_id = $target->id;
            $payment->catatan = trim(implode("\n", array_filter([
                $payment->catatan,
                "Pencocokan migrasi #{$match->id}: tagihan {$source->nomor_tagihan} ke {$target->nomor_tagihan}, komponen " . implode(', ', $allocatedLabels) . '.',
            ])));
            $payment->save();

            $match->update([
                'status' => 'approved',
                'diputuskan_oleh' => $reviewerId,
                'catatan_keputusan' => $note,
                'diputuskan_pada' => now(),
            ]);

            $this->auditUpdate($payment, $paymentBefore, $payment->only(['tagihan_id', 'catatan']));
            $this->auditUpdate($source, $sourceBefore, $source->only(['status', 'total_bayar']));

            return $match;
        });
    }

    public function reject(int $requestId, int $reviewerId, string $note): PencocokanPembayaran
    {
        return DB::transaction(function () use ($requestId, $reviewerId, $note) {
            $match = PencocokanPembayaran::query()->lockForUpdate()->findOrFail($requestId);
            $this->assertPending($match);
            $match->update([
                'status' => 'rejected',
                'diputuskan_oleh' => $reviewerId,
                'catatan_keputusan' => $note,
                'diputuskan_pada' => now(),
            ]);

            return $match->fresh();
        });
    }

    public function decideBatch(array $requestIds, int $reviewerId, bool $approve, ?string $note = null): array
    {
        $results = [];
        foreach ($requestIds as $requestId) {
            try {
                $match = $approve
                    ? $this->approve((int) $requestId, $reviewerId, $note)
                    : $this->reject((int) $requestId, $reviewerId, (string) $note);

                $results[] = [
                    'request_id' => (int) $requestId,
                    'status' => 'success',
                    'decision' => $match->status,
                ];
            } catch (InvalidArgumentException $e) {
                $results[] = [
                    'request_id' => (int) $requestId,
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ];
            } catch (\Throwable $e) {
                Log::error('Gagal memproses pencocokan pembayaran batch.', [
                    'request_id' => $requestId,
                    'exception' => $e,
                ]);
                $results[] = [
                    'request_id' => (int) $requestId,
                    'status' => 'error',
                    'message' => 'Terjadi kesalahan internal saat memproses pengajuan.',
                ];
            }
        }

        return $results;
    }

    private function isMigratedPayment(Pembayaran $payment): bool
    {
        return $payment->isLegacyMigration();
    }

    private function isEligible(Pembayaran $payment, ?TagihanMahasiswa $source): bool
    {
        if (! $source || $payment->status !== 'success' || ! $this->isMigratedPayment($payment)
            || (float) $payment->jumlah_bayar <= 0
            || $source->status === 'batal') {
            return false;
        }

        if (! $this->sourceAllocationState($source)['is_consistent']) {
            return false;
        }

        return ! PencocokanPembayaran::query()
            ->where('pembayaran_id', $payment->id)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();
    }

    private function eligibilityMessage(Pembayaran $payment, ?TagihanMahasiswa $source, ?PencocokanPembayaran $latestRequest): string
    {
        if ($latestRequest?->status === 'pending') {
            return 'Pengajuan pencocokan sedang menunggu verifikasi.';
        }
        if ($latestRequest?->status === 'approved') {
            return 'Pembayaran ini sudah dicocokkan.';
        }
        if ($payment->status !== 'success') {
            return 'Transaksi belum berstatus berhasil.';
        }
        if ($source && ! $this->sourceAllocationState($source)['is_consistent']) {
            return 'Alokasi tagihan asal tidak konsisten dengan transaksi pembayaran yang tercatat.';
        }

        return 'Pembayaran ini tidak memenuhi syarat pencocokan migrasi.';
    }

    /**
     * Legacy importers may insert successful payments without updating bill totals.
     * Permit that zero-allocation state, or an exactly reconciled aggregate, but never a partial mismatch.
     *
     * @return array{is_unallocated: bool, is_consistent: bool}
     */
    private function sourceAllocationState(TagihanMahasiswa $source): array
    {
        $successfulPayments = Pembayaran::query()
            ->where('tagihan_id', $source->id)
            ->where('status', 'success')
            ->sum('jumlah_bayar');
        $detailQuery = DetailTagihan::query()->where('tagihan_id', $source->id);
        $detailCount = (clone $detailQuery)->count();
        $detailAllocated = (float) $detailQuery->sum('terbayar');
        $billAllocated = (float) $source->total_bayar;
        $detailsMatchBill = $detailCount === 0 || abs($detailAllocated - $billAllocated) <= 0.01;
        $isUnallocated = abs($billAllocated) <= 0.01 && abs($detailAllocated) <= 0.01;
        $matchesPayments = abs($billAllocated - (float) $successfulPayments) <= 0.01;

        return [
            'is_unallocated' => $isUnallocated,
            'is_consistent' => $detailsMatchBill && ($isUnallocated || $matchesPayments),
        ];
    }

    private function assertTarget(
        TagihanMahasiswa $source,
        TagihanMahasiswa $target,
        DetailTagihan $detail,
        int $mahasiswaId,
        float $amount,
    ): void {
        if ($source->id === $target->id
            || (int) $target->mahasiswa_id !== $mahasiswaId
            || (int) $detail->tagihan_id !== (int) $target->id
            || $target->status === 'batal') {
            throw new InvalidArgumentException('Tagihan tujuan atau komponennya tidak valid untuk mahasiswa ini.');
        }
        if ((float) $detail->sisa + 0.01 < $amount
            || KoreksiAlokasiService::sisa($target) + 0.01 < $amount) {
            throw new InvalidArgumentException('Sisa komponen tagihan tujuan lebih kecil daripada nominal pembayaran.');
        }
    }

    /** ID pendaftaran SPMB milik mahasiswa yang sama (tagihannya bisa masih atas nama calon). */
    private function calonIdsFor(int $mahasiswaId): array
    {
        $calonIds = [];
        try {
            $mahasiswa = \App\Models\Siakad\Mahasiswa::query()->find($mahasiswaId, ['id', 'nim', 'user_id']);
            if ($mahasiswa) {
                $ids = [];
                if (!empty($mahasiswa->nim) || !empty($mahasiswa->user_id)) {
                    $ids = \App\Models\Spmb\PendaftaranCalonMhs::query()
                        ->where(function ($q) use ($mahasiswa) {
                            if (!empty($mahasiswa->nim)) {
                                $q->orWhere('nim', $mahasiswa->nim);
                            }
                            if (!empty($mahasiswa->user_id)) {
                                $q->orWhere('user_id', $mahasiswa->user_id);
                            }
                        })
                        ->pluck('id')
                        ->all();
                }

                $convertedId = $mahasiswa->pendaftaranSpmb()->value('spmb_pendaftaran_calon_mhs.id');
                if ($convertedId) {
                    $ids[] = (int) $convertedId;
                }

                $calonIds = array_values(array_unique(array_map('intval', $ids)));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal memuat relasi calon mahasiswa pada opsi pencocokan pembayaran: ' . $e->getMessage());
            $calonIds = [];
        }

        return $calonIds;
    }

    private function ownsBill(?TagihanMahasiswa $bill, ?int $mahasiswaId, array $calonIds): bool
    {
        if (! $bill) {
            return false;
        }

        return ($mahasiswaId && (int) $bill->mahasiswa_id === $mahasiswaId)
            || ($bill->calon_mahasiswa_id && in_array((int) $bill->calon_mahasiswa_id, $calonIds, true));
    }

    private function assertPending(PencocokanPembayaran $match): void
    {
        if ($match->status !== 'pending') {
            throw new InvalidArgumentException('Pengajuan ini sudah diproses atau tidak lagi berstatus menunggu.');
        }
    }

    private function auditUpdate($model, array $oldValues, array $newValues): void
    {
        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'update',
                tableName: $model->getTable(),
                recordId: $model->id,
                oldValues: $oldValues,
                newValues: $newValues,
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log pencocokan pembayaran: '.$e->getMessage());
        }
    }
}
