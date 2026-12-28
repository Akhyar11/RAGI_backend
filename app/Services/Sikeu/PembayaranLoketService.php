<?php

namespace App\Services\Sikeu;

use App\Models\Role;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\PotonganTagihan;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PembayaranLoketService
{
    /** Registered in database/seeders/IAM/PermissionSeeder.php (existing kasir permission). */
    public const PERMISSION_KASIR_CREATE = 'sikeu.pembayaran.create';

    /** Registered in database/seeders/IAM/PermissionSeeder.php (commit 47f09150, assigned to auditor_keuangan). */
    public const PERMISSION_AUDITOR_OVERRIDE = 'sikeu.pembayaran.auditor_override';

    public const BUKTI_DIR_PREFIX = 'sikeu/bukti_loket';

    public function __construct(private FileStorageService $fileStorage) {}

    public static function isLoketChannel(?string $channel): bool
    {
        return in_array((string) $channel, Pembayaran::LOKET_CHANNELS, true);
    }

    public static function canManageLoket(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $selfServiceRoleIds = Role::query()
            ->whereIn('slug', Role::SELF_SERVICE_SLUGS)
            ->pluck('id');

        return $user->roles()
            ->when($selfServiceRoleIds->isNotEmpty(), fn ($q) => $q->whereNotIn('core_roles.id', $selfServiceRoleIds))
            ->whereHas('permissions', fn ($q) => $q->where('slug', self::PERMISSION_KASIR_CREATE))
            ->exists();
    }

    public static function hasAuditorOverride(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->isSuperAdmin() || $user->hasPermission(self::PERMISSION_AUDITOR_OVERRIDE);
    }

    public static function findClosedLedgerPeriod(?string $date): ?PeriodeAkuntansi
    {
        if (! $date) {
            return null;
        }

        $tgl = substr($date, 0, 10);

        return PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
            ->where('tanggal_mulai', '<=', $tgl)
            ->where('tanggal_selesai', '>=', $tgl)
            ->first();
    }

    public static function closedPeriodForPayment(Pembayaran $pembayaran): ?PeriodeAkuntansi
    {
        $paymentDate = $pembayaran->waktu_bayar?->toDateString() ?? now()->toDateString();

        return self::findClosedLedgerPeriod($paymentDate)
            ?? self::findClosedLedgerPeriod(now()->toDateString());
    }

    /**
     * Resolve closed ledger period from a pre-fetched collection to avoid N+1 queries.
     *
     * @param  \Illuminate\Support\Collection<int, PeriodeAkuntansi>  $closedPeriods
     */
    public static function resolveClosedPeriodFromCollection(Pembayaran $pembayaran, $closedPeriods): ?PeriodeAkuntansi
    {
        $dates = array_unique([
            $pembayaran->waktu_bayar?->toDateString() ?? now()->toDateString(),
            now()->toDateString(),
        ]);

        foreach ($dates as $date) {
            foreach ($closedPeriods as $period) {
                $start = $period->tanggal_mulai?->toDateString();
                $end = $period->tanggal_selesai?->toDateString();
                if ($start && $end && $date >= $start && $date <= $end) {
                    return $period;
                }
            }
        }

        return null;
    }

    public function storeBuktiTransfer(UploadedFile $file): string
    {
        return $this->fileStorage->store($file, self::BUKTI_DIR_PREFIX, private: true);
    }

    public function deleteBuktiIfUnreferenced(?string $path, ?int $excludePembayaranId = null): void
    {
        if (! $path) {
            return;
        }

        $query = Pembayaran::where('bukti_bayar_path', $path);
        if ($excludePembayaranId !== null) {
            $query->whereKeyNot($excludePembayaranId);
        }

        if ($query->exists()) {
            return;
        }

        try {
            $this->fileStorage->delete($path, private: true);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal menghapus berkas bukti transfer: '.$e->getMessage());
        }
    }

    public function resolveBuktiUrl(?string $path): ?string
    {
        return $path ? $this->fileStorage->signedUrl($path) : null;
    }

    public function attachBuktiTransfer(Pembayaran $pembayaran, UploadedFile $file, int $userId): array
    {
        $oldPath = $pembayaran->bukti_bayar_path;
        $oldValues = $pembayaran->getOriginal();
        $newPath = $this->storeBuktiTransfer($file);

        try {
            $pembayaran->update([
                'bukti_bayar_path' => $newPath,
                'bukti_uploaded_by' => $userId,
                'bukti_uploaded_at' => now(),
            ]);
            $newValues = $pembayaran->getChanges();
        } catch (\Throwable $e) {
            $this->deleteBuktiIfUnreferenced($newPath);
            throw $e;
        }

        if ($oldPath && $oldPath !== $newPath) {
            $this->deleteBuktiIfUnreferenced($oldPath, (int) $pembayaran->id);
        }

        return [
            'pembayaran' => $pembayaran->fresh(),
            'bukti_bayar_path' => $newPath,
            'bukti_bayar_url' => $this->resolveBuktiUrl($newPath),
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ];
    }

    /**
     * Reverse/void a recorded payment safely inside a DB transaction.
     * Enforces open ledger period (or explicit Auditor Keuangan override when closed).
     */
    public function voidPayment(
        Pembayaran $pembayaran,
        string $alasan,
        User $actor,
        ?string $auditorCatatan = null,
        bool $markAuditorApproved = false,
    ): array {
        return DB::transaction(function () use ($pembayaran, $alasan, $actor, $auditorCatatan, $markAuditorApproved): array {
            $locked = Pembayaran::with(['tagihan', 'unitKas'])->whereKey($pembayaran->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Pembayaran::STATUS_REVERSED) {
                throw new RuntimeException('Transaksi ini sudah pernah dihapus/dibatalkan sebelumnya.');
            }

            $closedPeriod = self::closedPeriodForPayment($locked);
            $hasAuditorPermission = self::hasAuditorOverride($actor);

            if ($closedPeriod && ! $hasAuditorPermission && ! $markAuditorApproved) {
                $err = new RuntimeException(
                    "Periode buku besar \"{$closedPeriod->nama_periode}\" sudah tutup buku. Penghapusan transaksi memerlukan konfirmasi Auditor Keuangan."
                );
                throw $err;
            }

            $today = now()->toDateString();
            if ($locked->unit_kas_id
                && TutupKasService::isTerkunci((int) $locked->unit_kas_id, $today)
                && ! $hasAuditorPermission
                && ! $markAuditorApproved) {
                throw new RuntimeException('Unit kas ini sudah tutup buku pada tanggal tersebut. Penghapusan transaksi tidak diizinkan tanpa konfirmasi Auditor Keuangan.');
            }

            $oldPaymentValues = $locked->getOriginal();
            $updatePayload = [
                'status' => Pembayaran::STATUS_REVERSED,
                'alasan_batal' => $alasan,
                'dibatalkan_oleh' => $actor->id,
                'dibatalkan_pada' => now(),
            ];

            if ($closedPeriod || $markAuditorApproved) {
                $updatePayload['auditor_status'] = Pembayaran::AUDITOR_STATUS_APPROVED;
                $updatePayload['auditor_confirmed_by'] = $actor->id;
                $updatePayload['auditor_confirmed_at'] = now();
                $updatePayload['auditor_catatan'] = $auditorCatatan ?: $alasan;
            }

            $locked->update($updatePayload);

            $tagihan = $locked->tagihan
                ? TagihanMahasiswa::whereKey($locked->tagihan->id)->lockForUpdate()->first()
                : null;

            $newStatus = TagihanMahasiswa::STATUS_BELUM_BAYAR;
            $newTotalBayar = 0.0;
            $oldTagihanValues = null;
            $newTagihanChanges = null;
            $auditEntries = [];

            if ($tagihan) {
                $oldTagihanValues = $tagihan->getOriginal();

                if ($locked->created_at) {
                    $kasirPotongans = PotonganTagihan::where('tagihan_id', $tagihan->id)
                        ->where('tipe', PotonganTagihan::TIPE_DISKON)
                        ->where('created_at', '>=', $locked->created_at->copy()->subMinutes(5))
                        ->where('created_at', '<=', $locked->created_at->copy()->addMinutes(5))
                        ->get();

                    foreach ($kasirPotongans as $kp) {
                        $oldPotonganValues = $kp->getOriginal();
                        $tagihan->total_potongan = max(0, (float) $tagihan->total_potongan - (float) $kp->nominal_potongan);
                        $jurnalPotongan = JurnalSikeuService::jurnalPembatalanPotongan(
                            $tagihan,
                            (float) $kp->nominal_potongan,
                            'Koreksi '.$locked->kode_transaksi
                        );
                        $kp->delete();
                        $auditEntries[] = [
                            'action' => 'delete',
                            'table' => $kp->getTable(),
                            'record_id' => (int) $kp->id,
                            'old_values' => $oldPotonganValues,
                            'new_values' => null,
                        ];
                        $auditEntries[] = [
                            'action' => 'create',
                            'table' => $jurnalPotongan->getTable(),
                            'record_id' => (int) $jurnalPotongan->id,
                            'old_values' => null,
                            'new_values' => $jurnalPotongan->toArray(),
                        ];
                    }
                }

                $newTotalBayar = max(0, (float) $tagihan->total_bayar - (float) $locked->jumlah_bayar);
                $totalBersih = (float) ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);

                if ($newTotalBayar > 0 && $newTotalBayar < $totalBersih) {
                    $newStatus = TagihanMahasiswa::STATUS_SEBAGIAN;
                } elseif ($newTotalBayar >= $totalBersih && $totalBersih > 0) {
                    $newStatus = TagihanMahasiswa::STATUS_LUNAS;
                }

                $tagihan->update([
                    'total_potongan' => $tagihan->total_potongan,
                    'total_bayar' => $newTotalBayar,
                    'status' => $newStatus,
                ]);
                $newTagihanChanges = $tagihan->getChanges();

                $remainingToReduce = (float) $locked->jumlah_bayar;
                $details = DetailTagihan::where('tagihan_id', $tagihan->id)
                    ->orderBy('id', 'desc')
                    ->lockForUpdate()
                    ->get();
                foreach ($details as $detail) {
                    if ($remainingToReduce <= 0) {
                        break;
                    }
                    $take = min($remainingToReduce, (float) $detail->terbayar);
                    if ($take > 0) {
                        $oldDetailValues = $detail->getOriginal();
                        $detail->update([
                            'terbayar' => (float) $detail->terbayar - $take,
                        ]);
                        $auditEntries[] = [
                            'action' => 'update',
                            'table' => $detail->getTable(),
                            'record_id' => (int) $detail->id,
                            'old_values' => $oldDetailValues,
                            'new_values' => $detail->getChanges(),
                        ];
                        $remainingToReduce -= $take;
                    }
                }
            }

            $unitKas = $locked->unit_kas_id
                ? UnitKas::whereKey($locked->unit_kas_id)->lockForUpdate()->first()
                : null;
            $oldKasValues = null;
            $newKasChanges = null;
            if ($unitKas) {
                $oldKasValues = $unitKas->getOriginal();
                $unitKas->saldo_saat_ini = (float) $unitKas->saldo_saat_ini - (float) $locked->jumlah_bayar;
                $unitKas->save();
                $newKasChanges = $unitKas->getChanges();
            }

            $jurnalReversal = JurnalSikeuService::jurnalKoreksiPembayaran($locked, $alasan);

            array_unshift($auditEntries, [
                'action' => 'update',
                'table' => $locked->getTable(),
                'record_id' => (int) $locked->id,
                'old_values' => $oldPaymentValues,
                'new_values' => $locked->getChanges(),
            ]);
            if ($tagihan && $newTagihanChanges) {
                $auditEntries[] = [
                    'action' => 'update',
                    'table' => $tagihan->getTable(),
                    'record_id' => (int) $tagihan->id,
                    'old_values' => $oldTagihanValues,
                    'new_values' => $newTagihanChanges,
                ];
            }
            if ($unitKas && $newKasChanges) {
                $auditEntries[] = [
                    'action' => 'update',
                    'table' => $unitKas->getTable(),
                    'record_id' => (int) $unitKas->id,
                    'old_values' => $oldKasValues,
                    'new_values' => $newKasChanges,
                ];
            }
            if ($jurnalReversal) {
                $auditEntries[] = [
                    'action' => 'create',
                    'table' => $jurnalReversal->getTable(),
                    'record_id' => (int) $jurnalReversal->id,
                    'old_values' => null,
                    'new_values' => $jurnalReversal->toArray(),
                ];
            }

            return [
                'pembayaran' => $locked->fresh(),
                'tagihan_status_baru' => $newStatus,
                'total_bayar_baru' => $newTotalBayar,
                'closed_period' => $closedPeriod,
                'audit_entries' => $auditEntries,
            ];
        });
    }

    public function requestAuditorVoid(Pembayaran $pembayaran, string $alasan, User $actor): array
    {
        $oldValues = $pembayaran->getOriginal();

        $pembayaran->update([
            'alasan_batal' => $alasan,
            'dibatalkan_oleh' => $actor->id,
            'auditor_status' => Pembayaran::AUDITOR_STATUS_PENDING,
        ]);

        return [
            'pembayaran' => $pembayaran->fresh(),
            'audit_entries' => [
                [
                    'action' => 'update',
                    'table' => $pembayaran->getTable(),
                    'record_id' => (int) $pembayaran->id,
                    'old_values' => $oldValues,
                    'new_values' => $pembayaran->getChanges(),
                ],
            ],
        ];
    }

    public function rejectAuditorVoid(Pembayaran $pembayaran, string $auditorCatatan, User $auditor): array
    {
        $oldValues = $pembayaran->getOriginal();

        $pembayaran->update([
            'auditor_status' => Pembayaran::AUDITOR_STATUS_REJECTED,
            'auditor_confirmed_by' => $auditor->id,
            'auditor_confirmed_at' => now(),
            'auditor_catatan' => $auditorCatatan,
        ]);

        return [
            'pembayaran' => $pembayaran->fresh(),
            'audit_entries' => [
                [
                    'action' => 'update',
                    'table' => $pembayaran->getTable(),
                    'record_id' => (int) $pembayaran->id,
                    'old_values' => $oldValues,
                    'new_values' => $pembayaran->getChanges(),
                ],
            ],
        ];
    }
}
