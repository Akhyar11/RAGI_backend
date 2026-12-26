<?php

namespace App\Services\Sikeu;

use App\Models\Siakad\Mahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Resolver dan generator kode bayar numerik H2H BTN Syariah / MAJA.
 *
 * Format kode dasar (h2h_kode_bayar): YYYYXXXXX (4 digit tahun + 5 digit urut),
 * contoh: 202310376, 202521985.
 * Format No. Pembayaran (CUSTID) yang dikirim MAJA:
 *   - Mahasiswa aktif: 13{h2h_kode_bayar} -> contoh 13202310376
 *   - Calon mahasiswa: 01{h2h_kode_bayar} -> contoh 01202600001
 */
class H2hKodeBayarService
{
    public const DEFAULT_PREFIX_MAHASISWA = '13';

    public const DEFAULT_PREFIX_CALON_MHS = '01';

    public const DEFAULT_BANK_BIN = '731310';

    public const SEQUENCE_DIGITS = 5;

    public const MIN_NUMERIC_LEGACY_LENGTH = 6;

    public const ID_TAGIHAN_SEQ_DIGITS = 6;

    /**
     * Hasilkan idTagihan 14 digit (YYYYMMDD + 6 digit ID) agar kompatibel dengan
     * batas varchar(15) pada spesifikasi/skema lama MAJA/BTNS.
     */
    public static function generateIdTagihan(int $recordId): string
    {
        return date('Ymd').str_pad((string) $recordId, self::ID_TAGIHAN_SEQ_DIGITS, '0', STR_PAD_LEFT);
    }

    public static function auditModule(): string
    {
        return (string) config('sikeu.migrator.module_key', 'SIKEU');
    }

    public static function mahasiswaPrefix(): string
    {
        $prefixes = (array) config('services.sikeu.h2h.prefixes.mahasiswa', [self::DEFAULT_PREFIX_MAHASISWA]);

        return (string) ($prefixes[0] ?? self::DEFAULT_PREFIX_MAHASISWA);
    }

    public static function calonPrefix(): string
    {
        $prefixes = (array) config('services.sikeu.h2h.prefixes.calon_mhs', [self::DEFAULT_PREFIX_CALON_MHS]);

        return (string) ($prefixes[0] ?? self::DEFAULT_PREFIX_CALON_MHS);
    }

    public static function allChannelPrefixes(): array
    {
        return array_values(array_unique(array_filter(array_map(
            'strval',
            array_merge(
                (array) config('services.sikeu.h2h.prefixes.mahasiswa', [self::DEFAULT_PREFIX_MAHASISWA]),
                (array) config('services.sikeu.h2h.prefixes.calon_mhs', [self::DEFAULT_PREFIX_CALON_MHS]),
            )
        ))));
    }

    public static function bankBin(): string
    {
        $vaPrefix = preg_replace('/\D+/', '', (string) config('services.sikeu.h2h.va_prefix', '73131013'));
        if (strlen($vaPrefix) >= 8) {
            foreach (self::allChannelPrefixes() as $prefix) {
                if (str_ends_with($vaPrefix, $prefix)) {
                    return substr($vaPrefix, 0, -strlen($prefix));
                }
            }
        }

        return self::DEFAULT_BANK_BIN;
    }

    /**
     * Cek apakah nilai sudah merupakan kode bayar numerik murni.
     */
    public static function isNumericCode(?string $value): bool
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' && ctype_digit($trimmed);
    }

    /**
     * Bersihkan prefix bank/channel dari nomor pendaftaran/VA sehingga menyisakan
     * kode bayar dasar (contoh: 73131013202310376 -> 202310376, 13202310376 -> 202310376).
     */
    public static function stripPrefixes(string $value): string
    {
        $clean = trim($value);
        if (! ctype_digit($clean)) {
            return $clean;
        }

        $bin = self::bankBin();
        foreach (self::allChannelPrefixes() as $prefix) {
            $fullPrefix = $bin.$prefix;
            if ($bin !== '' && str_starts_with($clean, $fullPrefix) && strlen($clean) > strlen($fullPrefix)) {
                return substr($clean, strlen($fullPrefix));
            }
        }

        foreach (self::allChannelPrefixes() as $prefix) {
            if (str_starts_with($clean, $prefix) && strlen($clean) >= strlen($prefix) + self::MIN_NUMERIC_LEGACY_LENGTH) {
                return substr($clean, strlen($prefix));
            }
        }

        return $clean;
    }

    /**
     * Hasilkan daftar kandidat lookup untuk query H2H dari input bank.
     */
    public static function extractLookupCandidates(string $nomorPembayaran): array
    {
        $raw = trim($nomorPembayaran);
        $candidates = [$raw];

        $bin = self::bankBin();
        if ($bin !== '' && ctype_digit($raw) && str_starts_with($raw, $bin) && strlen($raw) > strlen($bin)) {
            $withoutBin = substr($raw, strlen($bin));
            $candidates[] = $withoutBin;
            $candidates[] = self::stripPrefixes($withoutBin);
        }

        $stripped = self::stripPrefixes($raw);
        $candidates[] = $stripped;

        return array_values(array_unique(array_filter($candidates, fn (string $v) => $v !== '')));
    }

    /**
     * Format kode bayar dasar menjadi CUSTID sesuai kanal MAJA (13{nodaftar} / 01{nodaftar}).
     */
    public static function formatCustId(string $kodeBayar, bool $isCalon = false): string
    {
        $clean = trim($kodeBayar);
        if (! ctype_digit($clean)) {
            return $clean;
        }

        foreach (self::allChannelPrefixes() as $prefix) {
            if (str_starts_with($clean, $prefix) && strlen($clean) >= strlen($prefix) + 9) {
                return $clean;
            }
        }

        $prefix = $isCalon ? self::calonPrefix() : self::mahasiswaPrefix();

        return $prefix.$clean;
    }

    /**
     * Pastikan mahasiswa memiliki h2h_kode_bayar numerik permanen dan kembalikan nilainya (tanpa prefix 13).
     */
    public static function ensureForMahasiswa(Mahasiswa $mahasiswa, ?string $preferredRaw = null): string
    {
        $existing = trim((string) $mahasiswa->h2h_kode_bayar);
        if (self::isNumericCode($existing)) {
            return $existing;
        }

        $result = DB::transaction(function () use ($mahasiswa, $preferredRaw): array {
            $locked = Mahasiswa::whereKey($mahasiswa->id)->lockForUpdate()->first() ?? $mahasiswa;
            $existing = trim((string) $locked->h2h_kode_bayar);
            if (self::isNumericCode($existing)) {
                return ['code' => $existing, 'audit' => null];
            }

            $resolved = self::resolveLegacyCodeForMahasiswa($locked, $preferredRaw);
            $year = self::resolveYearForMahasiswa($locked);
            $code = $resolved ?? self::generateNextNumericCode($year);

            $oldValues = $locked->getOriginal();
            $locked->forceFill(['h2h_kode_bayar' => $code])->save();
            $mahasiswa->h2h_kode_bayar = $code;

            return [
                'code' => $code,
                'audit' => [
                    'table' => $locked->getTable(),
                    'record_id' => (int) $locked->id,
                    'old' => $oldValues,
                    'new' => $locked->getChanges(),
                ],
            ];
        });

        if ($result['audit'] !== null) {
            self::recordAuditSafely(
                $result['audit']['table'],
                $result['audit']['record_id'],
                $result['audit']['old'],
                $result['audit']['new'],
                'mahasiswa',
            );
        }

        return $result['code'];
    }

    /**
     * Pastikan calon mahasiswa SPMB memiliki h2h_kode_bayar numerik permanen (tanpa prefix 01/13).
     */
    public static function ensureForCalon(PendaftaranCalonMhs $calon, ?string $preferredRaw = null): string
    {
        $existing = trim((string) $calon->h2h_kode_bayar);
        if (self::isNumericCode($existing)) {
            return $existing;
        }

        $result = DB::transaction(function () use ($calon, $preferredRaw): array {
            $locked = PendaftaranCalonMhs::whereKey($calon->id)->lockForUpdate()->first() ?? $calon;
            $existing = trim((string) $locked->h2h_kode_bayar);
            if (self::isNumericCode($existing)) {
                return ['code' => $existing, 'audit' => null];
            }

            $resolved = null;
            foreach ([$preferredRaw, $locked->no_pendaftaran] as $candidate) {
                $clean = self::stripPrefixes((string) $candidate);
                if (self::isNumericCode($clean) && strlen($clean) >= self::MIN_NUMERIC_LEGACY_LENGTH && ! self::codeExistsAnywhere($clean, null, (int) $locked->id)) {
                    $resolved = $clean;
                    break;
                }
            }

            $year = $locked->created_at ? (int) $locked->created_at->format('Y') : (int) date('Y');
            $code = $resolved ?? self::generateNextNumericCode($year);

            $oldValues = $locked->getOriginal();
            $locked->forceFill(['h2h_kode_bayar' => $code])->save();
            $calon->h2h_kode_bayar = $code;

            return [
                'code' => $code,
                'audit' => [
                    'table' => $locked->getTable(),
                    'record_id' => (int) $locked->id,
                    'old' => $oldValues,
                    'new' => $locked->getChanges(),
                ],
            ];
        });

        if ($result['audit'] !== null) {
            self::recordAuditSafely(
                $result['audit']['table'],
                $result['audit']['record_id'],
                $result['audit']['old'],
                $result['audit']['new'],
                'calon mahasiswa',
            );
        }

        return $result['code'];
    }

    private static function recordAuditSafely(
        string $table,
        int $recordId,
        array $oldValues,
        array $newValues,
        string $label,
    ): void {
        try {
            AuditLogService::record(
                module: self::auditModule(),
                action: 'update',
                tableName: $table,
                recordId: $recordId,
                oldValues: $oldValues,
                newValues: $newValues,
                request: app()->runningInConsole() ? null : request(),
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log h2h_kode_bayar {$label}: ".$e->getMessage());
        }
    }

    /**
     * Generate kode numerik unik berikutnya dengan format YYYYXXXXX (9 digit).
     */
    public static function generateNextNumericCode(int $year): string
    {
        $yearPrefix = sprintf('%04d', $year);
        $maxSeq = 0;

        foreach (['siakad_mahasiswa', 'spmb_pendaftaran_calon_mhs'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'h2h_kode_bayar')) {
                continue;
            }

            $codes = DB::table($table)
                ->where('h2h_kode_bayar', 'like', $yearPrefix.'%')
                ->pluck('h2h_kode_bayar');

            foreach ($codes as $code) {
                $str = (string) $code;
                if (ctype_digit($str) && strlen($str) === 4 + self::SEQUENCE_DIGITS) {
                    $seq = (int) substr($str, 4);
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
        }

        do {
            $maxSeq++;
            $candidate = $yearPrefix.str_pad((string) $maxSeq, self::SEQUENCE_DIGITS, '0', STR_PAD_LEFT);
        } while (self::codeExistsAnywhere($candidate));

        return $candidate;
    }

    public static function codeExistsAnywhere(string $code, ?int $ignoreMahasiswaId = null, ?int $ignoreCalonId = null): bool
    {
        if (Schema::hasTable('siakad_mahasiswa') && Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar')) {
            $q = DB::table('siakad_mahasiswa')->where('h2h_kode_bayar', $code);
            if ($ignoreMahasiswaId !== null) {
                $q->where('id', '!=', $ignoreMahasiswaId);
            }
            if ($q->exists()) {
                return true;
            }
        }

        if (Schema::hasTable('spmb_pendaftaran_calon_mhs') && Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar')) {
            $q = DB::table('spmb_pendaftaran_calon_mhs')->where('h2h_kode_bayar', $code);
            if ($ignoreCalonId !== null) {
                $q->where('id', '!=', $ignoreCalonId);
            }
            if ($q->exists()) {
                return true;
            }
        }

        return false;
    }

    private static function resolveLegacyCodeForMahasiswa(Mahasiswa $mahasiswa, ?string $preferredRaw = null): ?string
    {
        $candidates = [];
        if ($preferredRaw !== null && $preferredRaw !== '') {
            $candidates[] = $preferredRaw;
        }

        if (Schema::hasTable('spmb_pendaftaran_calon_mhs')) {
            $calon = null;
            if (! empty($mahasiswa->nim)) {
                $calon = DB::table('spmb_pendaftaran_calon_mhs')
                    ->where('nim', $mahasiswa->nim)
                    ->first(['h2h_kode_bayar', 'no_pendaftaran']);
            }
            if (! $calon && method_exists($mahasiswa, 'pendaftaranSpmb')) {
                $calon = $mahasiswa->pendaftaranSpmb()->first(['spmb_pendaftaran_calon_mhs.h2h_kode_bayar', 'spmb_pendaftaran_calon_mhs.no_pendaftaran']);
            }
            if ($calon) {
                if (! empty($calon->h2h_kode_bayar)) {
                    $candidates[] = (string) $calon->h2h_kode_bayar;
                }
                if (! empty($calon->no_pendaftaran)) {
                    $candidates[] = (string) $calon->no_pendaftaran;
                }
            }
        }

        if (Schema::hasTable('sikeu_mig_mahasiswa_mapping')) {
            $mapped = DB::table('sikeu_mig_mahasiswa_mapping')
                ->where('mahasiswa_id_baru', $mahasiswa->id)
                ->pluck('nim_lama')
                ->all();
            foreach ($mapped as $val) {
                if (! empty($val)) {
                    $candidates[] = (string) $val;
                }
            }
        }

        foreach ($candidates as $raw) {
            $clean = self::stripPrefixes((string) $raw);
            if (self::isNumericCode($clean)
                && strlen($clean) >= self::MIN_NUMERIC_LEGACY_LENGTH
                && ! self::codeExistsAnywhere($clean, (int) $mahasiswa->id)) {
                return $clean;
            }
        }

        return null;
    }

    private static function resolveYearForMahasiswa(Mahasiswa $mahasiswa): int
    {
        if (! empty($mahasiswa->angkatan) && (int) $mahasiswa->angkatan >= 2000 && (int) $mahasiswa->angkatan <= 2100) {
            return (int) $mahasiswa->angkatan;
        }

        if ($mahasiswa->created_at) {
            return (int) $mahasiswa->created_at->format('Y');
        }

        return (int) date('Y');
    }
}
