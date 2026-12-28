<?php

namespace App\Console\Commands;

use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use App\Services\Sikeu\H2hKodeBayarService;
use App\Services\Sikeu\LegacyTagihanLinkerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BackfillH2hKodeBayarCommand extends Command
{
    protected $signature = 'sikeu:backfill-h2h-kode-bayar
        {--csv= : Path file CSV dengan kolom nim,no_daftar (header opsional) untuk mencocokkan data lama}
        {--generate-missing : Generate kode bayar YYYYXXXXX otomatis untuk mahasiswa/calon yang masih kosong}
        {--link-tagihan : Tautkan ulang tagihan & riwayat pembayaran migrasi yang masih yatim berdasarkan nim/no_pendaftaran/h2h_kode_bayar/catatan}
        {--dry-run : Simulasi tanpa menyimpan perubahan ke database}';

    protected $description = 'Backfill kolom h2h_kode_bayar numerik pada siakad_mahasiswa dan spmb_pendaftaran_calon_mhs';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $generateMissing = (bool) $this->option('generate-missing');
        $linkTagihan = (bool) $this->option('link-tagihan');
        $csvPath = $this->option('csv');

        if (! Schema::hasColumn('siakad_mahasiswa', 'h2h_kode_bayar')
            || ! Schema::hasColumn('spmb_pendaftaran_calon_mhs', 'h2h_kode_bayar')) {
            $this->error('Kolom h2h_kode_bayar belum tersedia. Jalankan php artisan migrate terlebih dahulu.');

            return self::FAILURE;
        }

        $stats = [
            'csv_matched' => 0,
            'csv_skipped' => 0,
            'mhs_auto_linked' => 0,
            'mhs_generated' => 0,
            'calon_auto_linked' => 0,
            'calon_generated' => 0,
            'mhs_tagihan_linked' => 0,
            'calon_tagihan_linked' => 0,
            'tagihan_custid_upgraded' => 0,
        ];

        if ($csvPath) {
            if (! is_readable($csvPath)) {
                $this->error("File CSV tidak ditemukan atau tidak bisa dibaca: {$csvPath}");

                return self::FAILURE;
            }
            $this->processCsv($csvPath, $dryRun, $stats);
        }

        // 1. Backfill mahasiswa dari relasi SPMB / sikeu_mig_mahasiswa_mapping / h2h_custid numerik
        Mahasiswa::query()
            ->whereNull('h2h_kode_bayar')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($dryRun, $generateMissing, &$stats) {
                foreach ($rows as $mhs) {
                    $preferred = $this->findLegacyTagihanCustId((int) $mhs->id, null);
                    $candidate = $this->resolveExistingCodeForMahasiswa($mhs, $preferred);

                    if ($candidate !== null) {
                        if (! $dryRun) {
                            $oldValues = $mhs->getOriginal();
                            $mhs->forceFill(['h2h_kode_bayar' => $candidate])->save();
                            $this->audit($mhs->getTable(), (int) $mhs->id, $oldValues, $mhs->getChanges());
                        }
                        $stats['mhs_auto_linked']++;
                    } elseif ($generateMissing) {
                        if (! $dryRun) {
                            H2hKodeBayarService::ensureForMahasiswa($mhs);
                        }
                        $stats['mhs_generated']++;
                    }
                }
            });

        // 2. Backfill calon mahasiswa SPMB dari no_pendaftaran numerik / h2h_custid numerik
        PendaftaranCalonMhs::query()
            ->whereNull('h2h_kode_bayar')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($dryRun, $generateMissing, &$stats) {
                foreach ($rows as $calon) {
                    $preferred = $this->findLegacyTagihanCustId(null, (int) $calon->id);
                    $candidate = null;
                    foreach ([$preferred, $calon->no_pendaftaran] as $raw) {
                        $clean = H2hKodeBayarService::stripPrefixes((string) $raw);
                        if (H2hKodeBayarService::isNumericCode($clean)
                            && strlen($clean) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH
                            && ! H2hKodeBayarService::codeExistsAnywhere($clean, null, (int) $calon->id)) {
                            $candidate = $clean;
                            break;
                        }
                    }

                    if ($candidate !== null) {
                        if (! $dryRun) {
                            $oldValues = $calon->getOriginal();
                            $calon->forceFill(['h2h_kode_bayar' => $candidate])->save();
                            $this->audit($calon->getTable(), (int) $calon->id, $oldValues, $calon->getChanges());
                        }
                        $stats['calon_auto_linked']++;
                    } elseif ($generateMissing) {
                        if (! $dryRun) {
                            H2hKodeBayarService::ensureForCalon($calon);
                        }
                        $stats['calon_generated']++;
                    }
                }
            });

        if ($linkTagihan) {
            $linker = app(LegacyTagihanLinkerService::class);

            Mahasiswa::query()
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($linker, $dryRun, &$stats) {
                    foreach ($rows as $mhs) {
                        $stats['mhs_tagihan_linked'] += $linker->linkForMahasiswa($mhs, $dryRun);
                    }
                });

            PendaftaranCalonMhs::query()
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($linker, $dryRun, &$stats) {
                    foreach ($rows as $calon) {
                        $stats['calon_tagihan_linked'] += $linker->linkForCalon($calon, $dryRun);
                    }
                });

            if (Schema::hasTable('sikeu_tagihan_mahasiswa')) {
                TagihanMahasiswa::query()
                    ->where('status', '!=', TagihanMahasiswa::STATUS_LUNAS)
                    ->whereNotNull('h2h_custid')
                    ->with(['mahasiswa:id,nim,h2h_kode_bayar', 'calonMahasiswa:id,no_pendaftaran,h2h_kode_bayar'])
                    ->orderBy('id')
                    ->chunkById(200, function ($rows) use ($dryRun, &$stats) {
                        foreach ($rows as $tagihan) {
                            $custId = trim((string) $tagihan->h2h_custid);
                            $billingId = trim((string) $tagihan->h2h_billing_id);
                            $needsCustUpgrade = $custId !== '' && ! H2hKodeBayarService::isNumericCode($custId);
                            $needsBillingUpgrade = $billingId !== '' && ! H2hKodeBayarService::isNumericCode($billingId);
                            if (! $needsCustUpgrade && ! $needsBillingUpgrade) {
                                continue;
                            }

                            $isCalon = ! empty($tagihan->calon_mahasiswa_id) && $tagihan->calonMahasiswa && empty($tagihan->mahasiswa_id);
                            $baseCode = $isCalon
                                ? trim((string) $tagihan->calonMahasiswa?->h2h_kode_bayar)
                                : trim((string) $tagihan->mahasiswa?->h2h_kode_bayar);
                            if (! H2hKodeBayarService::isNumericCode($baseCode)) {
                                continue;
                            }

                            $newCustId = H2hKodeBayarService::formatCustId($baseCode, $isCalon);
                            $updates = ['h2h_custid' => $newCustId];
                            if (! empty($tagihan->h2h_id_tagihan) && $needsBillingUpgrade) {
                                $updates['h2h_billing_id'] = $newCustId.$tagihan->h2h_id_tagihan;
                            }

                            if (! $dryRun) {
                                $oldValues = $tagihan->getOriginal();
                                $tagihan->forceFill($updates)->save();
                                $this->audit($tagihan->getTable(), (int) $tagihan->id, $oldValues, $tagihan->getChanges());
                            }
                            $stats['tagihan_custid_upgraded']++;
                        }
                    });
            }
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}Backfill h2h_kode_bayar selesai:");
        $this->line("  - CSV matched: {$stats['csv_matched']} (skipped: {$stats['csv_skipped']})");
        $this->line("  - Mahasiswa auto-linked: {$stats['mhs_auto_linked']}, generated: {$stats['mhs_generated']}");
        $this->line("  - Calon SPMB auto-linked: {$stats['calon_auto_linked']}, generated: {$stats['calon_generated']}");
        if ($linkTagihan) {
            $this->line("  - Tagihan yatim tertaut ke Mahasiswa: {$stats['mhs_tagihan_linked']}");
            $this->line("  - Tagihan yatim tertaut ke Calon SPMB: {$stats['calon_tagihan_linked']}");
            $this->line("  - Tagihan belum lunas di-upgrade CUSTID/Billing ID numerik: {$stats['tagihan_custid_upgraded']}");
        }

        return self::SUCCESS;
    }

    private function processCsv(string $csvPath, bool $dryRun, array &$stats): void
    {
        $handle = fopen($csvPath, 'r');
        if (! $handle) {
            return;
        }

        $lineNo = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $lineNo++;
            if (count($row) < 2) {
                $stats['csv_skipped']++;
                continue;
            }

            $nim = trim((string) $row[0], " \t\n\r\0\x0B'\"");
            $rawNoDaftar = trim((string) $row[1], " \t\n\r\0\x0B'\"");
            if ($lineNo === 1 && strtolower($nim) === 'nim') {
                continue;
            }

            $cleanCode = H2hKodeBayarService::stripPrefixes($rawNoDaftar);
            if ($nim === '' || ! H2hKodeBayarService::isNumericCode($cleanCode)) {
                $stats['csv_skipped']++;
                continue;
            }

            $mhs = Mahasiswa::where('nim', $nim)->first();
            if (! $mhs) {
                $stats['csv_skipped']++;
                continue;
            }

            if (H2hKodeBayarService::codeExistsAnywhere($cleanCode, (int) $mhs->id)) {
                $this->warn("Baris {$lineNo}: kode {$cleanCode} sudah dipakai record lain (NIM {$nim}).");
                $stats['csv_skipped']++;
                continue;
            }

            if (! $dryRun) {
                $oldValues = $mhs->getOriginal();
                $mhs->forceFill(['h2h_kode_bayar' => $cleanCode])->save();
                $this->audit($mhs->getTable(), (int) $mhs->id, $oldValues, $mhs->getChanges());
            }
            $stats['csv_matched']++;
        }

        fclose($handle);
    }

    private function findLegacyTagihanCustId(?int $mahasiswaId, ?int $calonId): ?string
    {
        if (! Schema::hasTable('sikeu_tagihan_mahasiswa')) {
            return null;
        }

        $query = DB::table('sikeu_tagihan_mahasiswa')->whereNotNull('h2h_custid');
        if ($mahasiswaId !== null) {
            $query->where('mahasiswa_id', $mahasiswaId);
        } elseif ($calonId !== null) {
            $query->where('calon_mahasiswa_id', $calonId);
        } else {
            return null;
        }

        $custIds = $query->orderByDesc('id')->pluck('h2h_custid');
        foreach ($custIds as $custId) {
            $clean = H2hKodeBayarService::stripPrefixes((string) $custId);
            if (H2hKodeBayarService::isNumericCode($clean) && strlen($clean) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH) {
                return $clean;
            }
        }

        return null;
    }

    private function resolveExistingCodeForMahasiswa(Mahasiswa $mhs, ?string $preferred): ?string
    {
        $candidates = [];
        if ($preferred !== null) {
            $candidates[] = $preferred;
        }

        if (Schema::hasTable('spmb_pendaftaran_calon_mhs') && ! empty($mhs->nim)) {
            $calon = DB::table('spmb_pendaftaran_calon_mhs')
                ->where('nim', $mhs->nim)
                ->first(['h2h_kode_bayar', 'no_pendaftaran']);
            if ($calon) {
                if (! empty($calon->h2h_kode_bayar)) {
                    $candidates[] = (string) $calon->h2h_kode_bayar;
                }
                if (! empty($calon->no_pendaftaran)) {
                    $candidates[] = (string) $calon->no_pendaftaran;
                }
            }
        }

        foreach (['sikeu_mig_mahasiswa_mapping', '_mig_mahasiswa_mapping'] as $mappingTable) {
            if (Schema::hasTable($mappingTable)) {
                $mapped = DB::table($mappingTable)
                    ->where('mahasiswa_id_baru', $mhs->id)
                    ->pluck('nim_lama')
                    ->all();
                foreach ($mapped as $val) {
                    if (! empty($val)) {
                        $candidates[] = (string) $val;
                    }
                }
            }
        }

        foreach ($candidates as $raw) {
            $clean = H2hKodeBayarService::stripPrefixes((string) $raw);
            if (H2hKodeBayarService::isNumericCode($clean)
                && strlen($clean) >= H2hKodeBayarService::MIN_NUMERIC_LEGACY_LENGTH
                && ! H2hKodeBayarService::codeExistsAnywhere($clean, (int) $mhs->id)) {
                return $clean;
            }
        }

        return null;
    }

    private function audit(string $table, int $recordId, array $old, array $new): void
    {
        try {
            AuditLogService::record(
                module: H2hKodeBayarService::auditModule(),
                action: 'update',
                tableName: $table,
                recordId: $recordId,
                oldValues: $old,
                newValues: $new,
                request: null,
            );
        } catch (\Throwable $e) {
            Log::warning('Audit backfill h2h_kode_bayar gagal: '.$e->getMessage());
        }
    }
}
