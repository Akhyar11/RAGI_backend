<?php

namespace App\Services\Sikeu;

use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Otomatis menautkan tagihan migrasi/yatim (mahasiswa_id / calon_mahasiswa_id NULL)
 * ketika data Mahasiswa atau Calon Mahasiswa dibuat atau diperbarui NIM/No. Pendaftarannya.
 */
class LegacyTagihanLinkerService
{
    private function updateAndAuditTagihan(TagihanMahasiswa $tagihan, array $attributes): void
    {
        $oldValues = $tagihan->getOriginal();
        $tagihan->update($attributes);

        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'update',
                tableName: 'sikeu_tagihan_mahasiswa',
                recordId: (int) $tagihan->id,
                oldValues: $oldValues,
                newValues: $tagihan->getChanges()
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log reconcile tagihan #{$tagihan->id}: " . $e->getMessage());
        }
    }

    public function linkForMahasiswa(Mahasiswa $mahasiswa, bool $dryRun = false): int
    {
        if (! Schema::hasTable('sikeu_tagihan_mahasiswa')) {
            return 0;
        }

        $linked = 0;

        try {
            $nim = trim((string) ($mahasiswa->nim ?? ''));
            $kodeBayar = Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar')
                ? trim((string) ($mahasiswa->h2h_kode_bayar ?? ''))
                : '';

            $rawIds = array_filter([$nim, $kodeBayar], fn (string $v) => $v !== '');

            foreach (['sikeu_mig_mahasiswa_mapping', '_mig_mahasiswa_mapping'] as $mappingTable) {
                if (Schema::hasTable($mappingTable)) {
                    $nimLama = DB::table($mappingTable)
                        ->where('mahasiswa_id_baru', $mahasiswa->id)
                        ->pluck('nim_lama')
                        ->filter()
                        ->map(fn ($v) => trim((string) $v))
                        ->all();
                    $rawIds = array_merge($rawIds, $nimLama);
                }
            }

            $calonIds = [];
            if ($nim !== '' && Schema::hasTable('spmb_pendaftaran_calon_mhs')) {
                $calonCols = ['id', 'no_pendaftaran'];
                if (Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar')) {
                    $calonCols[] = 'h2h_kode_bayar';
                }
                $calons = PendaftaranCalonMhs::where('nim', $nim)->get($calonCols);
                $calonIds = $calons->pluck('id')->all();
                foreach ($calons as $calon) {
                    if (! empty($calon->h2h_kode_bayar)) {
                        $rawIds[] = trim((string) $calon->h2h_kode_bayar);
                    }
                    if (! empty($calon->no_pendaftaran)) {
                        $rawIds[] = trim((string) $calon->no_pendaftaran);
                    }
                }
            }

            $custIds = $this->buildMatchVariants($rawIds);
            $catatanCodes = $this->extractCatatanCodes($custIds);

            if (empty($custIds) && empty($calonIds)) {
                return 0;
            }

            $tagihans = TagihanMahasiswa::with(['pembayarans:id,tagihan_id,catatan'])
                ->whereNull('mahasiswa_id')
                ->where(function ($q) use ($custIds, $calonIds, $catatanCodes) {
                    if (! empty($custIds)) {
                        $q->whereIn('h2h_custid', $custIds);
                    }
                    if (! empty($calonIds)) {
                        $q->orWhereIn('calon_mahasiswa_id', $calonIds);
                    }
                    if (! empty($catatanCodes)) {
                        $q->orWhereHas('pembayarans', function ($p) use ($catatanCodes) {
                            $p->where(function ($sub) use ($catatanCodes) {
                                foreach ($catatanCodes as $code) {
                                    if (H2hKodeBayarService::isNumericCode($code) && strlen($code) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH) {
                                        $sub->orWhere('catatan', 'like', "%{$code}%");
                                    } else {
                                        $sub->orWhere('catatan', 'like', "%NIM: {$code}%")
                                            ->orWhere('catatan', 'like', "%NIM:{$code}%");
                                    }
                                }
                            });
                        });
                    }
                })
                ->get();

            foreach ($tagihans as $tagihan) {
                $matchedByCustId = ! empty($tagihan->h2h_custid)
                    && in_array(trim((string) $tagihan->h2h_custid), $custIds, true);
                $matchedByCalon = ! empty($tagihan->calon_mahasiswa_id)
                    && in_array((int) $tagihan->calon_mahasiswa_id, $calonIds, true);
                $matchedByCatatan = $this->pembayaranCatatanMatches($tagihan, $catatanCodes);

                if (! $matchedByCustId && ! $matchedByCalon && ! $matchedByCatatan) {
                    continue;
                }

                if (! $dryRun) {
                    $this->updateAndAuditTagihan($tagihan, ['mahasiswa_id' => $mahasiswa->id]);
                }
                $linked++;
            }
        } catch (\Throwable $e) {
            Log::warning("Auto-link tagihan untuk Mahasiswa #{$mahasiswa->id} dilewati: ".$e->getMessage());
        }

        return $linked;
    }

    public function linkForCalon(PendaftaranCalonMhs $calon, bool $dryRun = false): int
    {
        if (! Schema::hasTable('sikeu_tagihan_mahasiswa')) {
            return 0;
        }

        $linked = 0;

        try {
            $noReg = trim((string) ($calon->no_pendaftaran ?? ''));
            $kodeBayar = Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar')
                ? trim((string) ($calon->h2h_kode_bayar ?? ''))
                : '';

            $custIds = $this->buildMatchVariants(array_filter([$noReg, $kodeBayar], fn (string $v) => $v !== ''));
            $catatanCodes = $this->extractCatatanCodes($custIds);

            if (! empty($custIds)) {
                $calonTagihans = TagihanMahasiswa::with(['pembayarans:id,tagihan_id,catatan'])
                    ->whereNull('mahasiswa_id')
                    ->whereNull('calon_mahasiswa_id')
                    ->where(function ($q) use ($custIds, $catatanCodes) {
                        $q->whereIn('h2h_custid', $custIds);
                        if (! empty($catatanCodes)) {
                            $q->orWhereHas('pembayarans', function ($p) use ($catatanCodes) {
                                $p->where(function ($sub) use ($catatanCodes) {
                                    foreach ($catatanCodes as $code) {
                                        if (H2hKodeBayarService::isNumericCode($code) && strlen($code) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH) {
                                            $sub->orWhere('catatan', 'like', "%{$code}%");
                                        } else {
                                            $sub->orWhere('catatan', 'like', "%NIM: {$code}%")
                                                ->orWhere('catatan', 'like', "%NIM:{$code}%");
                                        }
                                    }
                                });
                            });
                        }
                    })
                    ->get();

                foreach ($calonTagihans as $tagihan) {
                    $matchedByCustId = ! empty($tagihan->h2h_custid)
                        && in_array(trim((string) $tagihan->h2h_custid), $custIds, true);
                    $matchedByCatatan = $this->pembayaranCatatanMatches($tagihan, $catatanCodes);

                    if (! $matchedByCustId && ! $matchedByCatatan) {
                        continue;
                    }

                    if (! $dryRun) {
                        $this->updateAndAuditTagihan($tagihan, ['calon_mahasiswa_id' => $calon->id]);
                    }
                    $linked++;
                }
            }

            // Jika calon sudah mendapat NIM resmi dan sudah ada di siakad_mahasiswa, tautkan sekalian.
            $nim = trim((string) ($calon->nim ?? ''));
            if ($nim !== '' && Schema::hasTable('siakad_mahasiswa')) {
                $mhsId = Mahasiswa::where('nim', $nim)->value('id');
                if ($mhsId) {
                    $mhsTagihans = TagihanMahasiswa::where('calon_mahasiswa_id', $calon->id)
                        ->whereNull('mahasiswa_id')
                        ->get();

                    foreach ($mhsTagihans as $tagihan) {
                        if (! $dryRun) {
                            $this->updateAndAuditTagihan($tagihan, ['mahasiswa_id' => $mhsId]);
                        }
                        $linked++;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Auto-link tagihan untuk CalonMhs #{$calon->id} dilewati: ".$e->getMessage());
        }

        return $linked;
    }

    /**
     * Kembangkan kumpulan identifier menjadi varian polos + ber-prefix kanal/BIN bank.
     */
    private function buildMatchVariants(array $rawCodes): array
    {
        $variants = [];
        $bin = H2hKodeBayarService::bankBin();
        $prefixes = H2hKodeBayarService::allChannelPrefixes();

        foreach ($rawCodes as $raw) {
            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                continue;
            }
            $variants[] = $trimmed;

            if (H2hKodeBayarService::isNumericCode($trimmed)) {
                $base = H2hKodeBayarService::stripPrefixes($trimmed);
                if (strlen($base) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH) {
                    $variants[] = $base;
                    foreach ($prefixes as $prefix) {
                        $variants[] = $prefix.$base;
                        if ($bin !== '') {
                            $variants[] = $bin.$prefix.$base;
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($variants, fn (string $v) => $v !== '')));
    }

    private function extractCatatanCodes(array $custIds): array
    {
        return array_values(array_unique(array_filter($custIds, function (string $code): bool {
            if (H2hKodeBayarService::isNumericCode($code)) {
                return strlen($code) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH;
            }

            return strlen($code) >= 4;
        })));
    }

    private function pembayaranCatatanMatches(TagihanMahasiswa $tagihan, array $codes): bool
    {
        if (empty($codes) || $tagihan->pembayarans->isEmpty()) {
            return false;
        }

        foreach ($tagihan->pembayarans as $pembayaran) {
            $catatan = (string) ($pembayaran->catatan ?? '');
            if ($catatan === '') {
                continue;
            }

            foreach ($codes as $code) {
                $escaped = preg_quote($code, '/');
                if (H2hKodeBayarService::isNumericCode($code)) {
                    if (preg_match('/(?<!\d)'.$escaped.'(?!\d)/', $catatan) === 1) {
                        return true;
                    }
                } elseif (preg_match('/(?<![A-Za-z0-9])'.$escaped.'(?![A-Za-z0-9])/i', $catatan) === 1
                    && preg_match('/NIM\s*:?\s*'.$escaped.'(?![A-Za-z0-9])/i', $catatan) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
