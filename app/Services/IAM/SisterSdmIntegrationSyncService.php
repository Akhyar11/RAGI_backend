<?php

namespace App\Services\IAM;

use App\Models\IamApiIntegration;
use App\Models\Simpeg\Pegawai;
use App\Services\Sister\SisterApiClientService;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi id_sdm (UUID SISTER) dari GET /referensi/sdm ke tabel simpeg_pegawai.
 * Menggunakan pencocokan ketat (NIDN/NUPTK unik + kesamaan nama ter-normalisasi) tanpa tebak-tebakan.
 */
class SisterSdmIntegrationSyncService
{
    public const INTEGRATION_KEY = 'simpeg_sister_sdm';
    public const SOURCE_SISTER = 'sister';
    private const MAX_SKIPPED_DETAILS = 100;

    public function __construct(
        private SisterApiClientService $sisterClient,
    ) {}

    public function supports(IamApiIntegration $integration): bool
    {
        return $integration->key === self::INTEGRATION_KEY
            && ($integration->source_type ?? 'custom_api') === self::SOURCE_SISTER
            && in_array(self::SOURCE_SISTER, $integration->supported_sources ?? [], true);
    }

    public function testConnection(IamApiIntegration $integration): array
    {
        return $this->sisterClient->testConnection($integration);
    }

    public function sync(IamApiIntegration $integration, bool $preview = false): array
    {
        if (! $integration->is_active) {
            throw new ApiIntegrationSyncException('Integrasi sedang dinonaktifkan.');
        }

        if (! $this->supports($integration)) {
            throw new ApiIntegrationSyncException('Integrasi ini hanya mendukung mode sumber SISTER.', 422);
        }

        $sdmRows = $this->sisterClient->get($integration, '/referensi/sdm');
        if (! array_is_list($sdmRows)) {
            throw new ApiIntegrationSyncException('Format respons /referensi/sdm SISTER harus berupa array daftar SDM.', 502);
        }

        $pegawaiList = Pegawai::query()
            ->select(['id', 'nip', 'nidn', 'nuptk', 'nama_lengkap', 'sister_id_sdm', 'status'])
            ->get();

        $byNidn = [];
        $byNuptk = [];
        $bySisterId = [];
        foreach ($pegawaiList as $pegawai) {
            $nidn = $this->cleanIdentifier($pegawai->nidn);
            $nuptk = $this->cleanIdentifier($pegawai->nuptk);
            $existingSisterId = trim((string) ($pegawai->sister_id_sdm ?? ''));

            if ($nidn !== '') {
                $byNidn[$nidn][] = $pegawai;
            }
            if ($nuptk !== '') {
                $byNuptk[$nuptk][] = $pegawai;
            }
            if ($existingSisterId !== '') {
                $bySisterId[$existingSisterId] = $pegawai;
            }
        }

        $updated = 0;
        $unchanged = 0;
        $skippedIssueCount = 0;
        $issueSkippedItems = [];
        $unchangedSkippedItems = [];
        $pendingUpdates = []; // pegawai_id => ['pegawai' => Pegawai, 'id_sdm' => string]
        $claimedSisterIds = [];

        foreach ($sdmRows as $index => $row) {
            $rowNum = $index + 1;
            if (! is_array($row)) {
                $skippedIssueCount++;
                $issueSkippedItems[] = [
                    'source_id' => null,
                    'item_ref' => "Baris #{$rowNum}",
                    'row' => $rowNum,
                    'reason' => 'Format baris SDM dari SISTER tidak valid.',
                ];
                continue;
            }

            $idSdm = trim((string) ($row['id_sdm'] ?? ''));
            $namaSdm = trim((string) ($row['nama_sdm'] ?? ''));
            $sNidn = $this->cleanIdentifier($row['nidn'] ?? null);
            $sNuptk = $this->cleanIdentifier($row['nuptk'] ?? null);
            $sNormName = $this->normalizeName($namaSdm);

            if ($idSdm === '' || $sNormName === '') {
                $skippedIssueCount++;
                $issueSkippedItems[] = [
                    'source_id' => $idSdm !== '' ? $idSdm : null,
                    'item_ref' => $namaSdm !== '' ? $namaSdm : "Baris #{$rowNum}",
                    'row' => $rowNum,
                    'reason' => 'Data SDM SISTER tidak memiliki id_sdm atau nama_sdm yang valid.',
                ];
                continue;
            }

            if (isset($claimedSisterIds[$idSdm])) {
                $skippedIssueCount++;
                $issueSkippedItems[] = [
                    'source_id' => $idSdm,
                    'item_ref' => $namaSdm,
                    'row' => $rowNum,
                    'reason' => 'Duplikat id_sdm muncul lebih dari satu kali pada respons SISTER.',
                ];
                continue;
            }

            $resolution = $this->resolveTargetPegawai($sNidn, $sNuptk, $sNormName, $byNidn, $byNuptk);

            if ($resolution['pegawai'] === null) {
                $skippedIssueCount++;
                $issueSkippedItems[] = [
                    'source_id' => $idSdm,
                    'item_ref' => $this->formatItemRef($namaSdm, $sNidn, $sNuptk),
                    'row' => $rowNum,
                    'reason' => $resolution['reason'],
                ];
                continue;
            }

            /** @var Pegawai $target */
            $target = $resolution['pegawai'];

            // Pastikan id_sdm belum dipakai oleh pegawai lain di database
            if (isset($bySisterId[$idSdm]) && $bySisterId[$idSdm]->id !== $target->id) {
                $skippedIssueCount++;
                $issueSkippedItems[] = [
                    'source_id' => $idSdm,
                    'item_ref' => $this->formatItemRef($namaSdm, $sNidn, $sNuptk),
                    'row' => $rowNum,
                    'reason' => "ID SISTER sudah tertaut ke pegawai lain ({$bySisterId[$idSdm]->nama_lengkap}).",
                ];
                continue;
            }

            // Pastikan 1 pegawai SIMPEG tidak ditimpa dua kali dalam 1 sync
            if (isset($pendingUpdates[$target->id])) {
                $skippedIssueCount++;
                $issueSkippedItems[] = [
                    'source_id' => $idSdm,
                    'item_ref' => $this->formatItemRef($namaSdm, $sNidn, $sNuptk),
                    'row' => $rowNum,
                    'reason' => 'Pegawai SIMPEG tujuan sudah cocok dengan entri SISTER lain pada siklus ini.',
                ];
                continue;
            }

            $claimedSisterIds[$idSdm] = true;

            if (trim((string) ($target->sister_id_sdm ?? '')) === $idSdm) {
                $unchanged++;
                $unchangedSkippedItems[] = [
                    'source_id' => $idSdm,
                    'item_ref' => $this->formatItemRef($namaSdm, $sNidn, $sNuptk),
                    'row' => $rowNum,
                    'reason' => 'ID SISTER sudah sinkron (tidak ada perubahan).',
                ];
                continue;
            }

            $pendingUpdates[$target->id] = [
                'pegawai' => $target,
                'id_sdm' => $idSdm,
            ];
            $updated++;
        }

        if (! $preview && $pendingUpdates !== []) {
            DB::transaction(function () use ($pendingUpdates) {
                foreach ($pendingUpdates as $item) {
                    $item['pegawai']->update([
                        'sister_id_sdm' => $item['id_sdm'],
                    ]);
                }
            });
        }

        $unlinkedSimpegCount = Pegawai::query()
            ->where(function ($q) {
                $q->whereNull('sister_id_sdm')->orWhere('sister_id_sdm', '');
            })
            ->count();

        if ($preview) {
            $willLinkIds = collect($pendingUpdates)->keys()->all();
            if ($willLinkIds !== []) {
                $newlyLinked = Pegawai::query()
                    ->whereIn('id', $willLinkIds)
                    ->where(function ($q) {
                        $q->whereNull('sister_id_sdm')->orWhere('sister_id_sdm', '');
                    })
                    ->count();
                $unlinkedSimpegCount = max(0, $unlinkedSimpegCount - $newlyLinked);
            }
        }

        // Prioritaskan item bermasalah/tidak cocok di skipped_items sebelum item unchanged
        $combinedSkipped = array_slice(
            array_merge($issueSkippedItems, $unchangedSkippedItems),
            0,
            self::MAX_SKIPPED_DETAILS
        );

        return [
            'preview' => $preview,
            'read_only' => $preview,
            'source_total' => count($sdmRows),
            'read_count' => count($sdmRows),
            'created' => 0,
            'updated' => $updated,
            'synced' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skippedIssueCount + $unchanged,
            'unmatched_or_conflicted' => $skippedIssueCount,
            'simpeg_unlinked_count' => $unlinkedSimpegCount,
            'failed' => 0,
            'skipped_items' => $combinedSkipped,
        ];
    }

    /**
     * Pencocokan ketat ke simpeg_pegawai:
     * 1) NIDN unik + NUPTK tidak bentrok + Nama ter-normalisasi sama
     * 2) NUPTK unik + NIDN tidak bentrok + Nama ter-normalisasi sama
     *
     * @return array{pegawai: ?Pegawai, reason: string}
     */
    private function resolveTargetPegawai(
        string $sNidn,
        string $sNuptk,
        string $sNormName,
        array $byNidn,
        array $byNuptk
    ): array {
        if ($sNidn !== '' && isset($byNidn[$sNidn])) {
            $candidates = $byNidn[$sNidn];
            if (count($candidates) > 1) {
                return ['pegawai' => null, 'reason' => "NIDN {$sNidn} duplikat pada SIMPEG; dilewati agar tidak salah menautkan."];
            }

            /** @var Pegawai $cand */
            $cand = $candidates[0];
            $pNuptk = $this->cleanIdentifier($cand->nuptk);
            if ($sNuptk !== '' && $pNuptk !== '' && $sNuptk !== $pNuptk) {
                return ['pegawai' => null, 'reason' => "Konflik NUPTK pada NIDN {$sNidn} (SIMPEG vs SISTER berbeda)."];
            }

            if ($this->normalizeName((string) $cand->nama_lengkap) !== $sNormName) {
                return ['pegawai' => null, 'reason' => "Nama berbeda untuk NIDN {$sNidn} (SIMPEG: {$cand->nama_lengkap})."];
            }

            return ['pegawai' => $cand, 'reason' => ''];
        }

        if ($sNuptk !== '' && isset($byNuptk[$sNuptk])) {
            $candidates = $byNuptk[$sNuptk];
            if (count($candidates) > 1) {
                return ['pegawai' => null, 'reason' => "NUPTK {$sNuptk} duplikat pada SIMPEG; dilewati agar tidak salah menautkan."];
            }

            /** @var Pegawai $cand */
            $cand = $candidates[0];
            $pNidn = $this->cleanIdentifier($cand->nidn);
            if ($sNidn !== '' && $pNidn !== '' && $sNidn !== $pNidn) {
                return ['pegawai' => null, 'reason' => "Konflik NIDN pada NUPTK {$sNuptk} (SIMPEG vs SISTER berbeda)."];
            }

            if ($this->normalizeName((string) $cand->nama_lengkap) !== $sNormName) {
                return ['pegawai' => null, 'reason' => "Nama berbeda untuk NUPTK {$sNuptk} (SIMPEG: {$cand->nama_lengkap})."];
            }

            return ['pegawai' => $cand, 'reason' => ''];
        }

        return ['pegawai' => null, 'reason' => 'Tidak ditemukan di SIMPEG (NIDN/NUPTK tidak terdaftar).'];
    }

    private function cleanIdentifier(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '' || $trimmed === '-' || strtolower($trimmed) === 'null') {
            return '';
        }

        return $trimmed;
    }

    private function normalizeName(string $name): string
    {
        $lower = strtolower($name);
        $clean = preg_replace('/[^a-z0-9\s]/', ' ', $lower) ?? '';

        return trim((string) (preg_replace('/\s+/', ' ', $clean) ?? ''));
    }

    private function formatItemRef(string $nama, string $nidn, string $nuptk): string
    {
        $ids = array_filter([
            $nidn !== '' ? "NIDN: {$nidn}" : null,
            $nuptk !== '' ? "NUPTK: {$nuptk}" : null,
        ]);

        return $ids !== [] ? "{$nama} (" . implode(', ', $ids) . ')' : $nama;
    }
}
