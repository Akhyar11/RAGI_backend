<?php

namespace App\Services\Sippm;

use App\Models\Sippm\PublikasiIlmiah;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menyelesaikan klasifikasi jenis_publikasi & indexing (SINTA 1-6, Scopus Q1-Q4, WoS)
 * dari metadata SISTER WS 1.0, diperkaya dengan direktori Jurnal SINTA & OpenAlex (cached).
 */
class JournalIndexResolverService
{
    private const CACHE_HIT_TTL_DAYS = 7;
    private const CACHE_MISS_TTL_HOURS = 24;
    private const HTTP_TIMEOUT_SECONDS = 5;

    /**
     * Memetakan metadata publikasi SISTER (plus lookup eksternal cached bila perlu).
     *
     * @param  array<string, mixed>  $src
     * @return array{jenis_publikasi: string, indexing: string, publisher: ?string, citation_count: int}
     */
    public function resolve(array $src, bool $allowExternalLookup = true): array
    {
        $jenisText = strtolower(trim((string) ($src['jenis_publikasi'] ?? '')));
        $katText = strtolower(trim((string) ($src['kategori_kegiatan'] ?? '')));
        $extraIndexText = strtolower(trim((string) ($src['indeks'] ?? $src['index'] ?? $src['akreditasi'] ?? $src['sinta'] ?? '')));
        $combined = trim($jenisText . ' ' . $katText . ' ' . $extraIndexText);

        $quartile = $this->parseQuartile($src['quartile'] ?? null);
        if ($quartile === 0 && preg_match('/\bq([1-4])\b/i', $combined, $qm)) {
            $quartile = (int) $qm[1];
        }

        $isProsiding = (int) ($src['prosiding'] ?? 0) === 1
            || (int) ($src['seminar'] ?? 0) === 1
            || str_contains($combined, 'prosiding')
            || str_contains($combined, 'proceeding')
            || str_contains($combined, 'seminar')
            || str_contains($combined, 'conference')
            || str_contains($combined, 'symposium');

        $publisher = trim((string) ($src['penerbit'] ?? $src['publisher'] ?? ''));
        $publisher = $publisher !== '' ? $publisher : null;
        $citationCount = is_numeric($src['citation_count'] ?? null) ? max(0, (int) $src['citation_count']) : 0;

        // Tier 1a: Prosiding
        if ($isProsiding) {
            $isIntl = str_contains($combined, 'internasional') || str_contains($combined, 'international');
            $indexing = match (true) {
                $quartile >= 1 && $quartile <= 4 => "scopus_q{$quartile}",
                $this->containsWos($combined) => 'wos',
                default => 'lainnya',
            };

            return [
                'jenis_publikasi' => $isIntl ? 'prosiding_internasional' : 'prosiding_nasional',
                'indexing' => $indexing,
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        // Tier 1b: Quartile Scopus atau WoS langsung dari payload SISTER
        if ($quartile >= 1 && $quartile <= 4) {
            return [
                'jenis_publikasi' => 'jurnal_internasional_bereputasi',
                'indexing' => "scopus_q{$quartile}",
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        if ($this->containsWos($combined)) {
            return [
                'jenis_publikasi' => 'jurnal_internasional_bereputasi',
                'indexing' => 'wos',
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        // Tier 1c: Peringkat SINTA eksplisit pada teks SISTER (mis. "SINTA 2", "S2 Terakreditasi")
        $explicitSintaRank = $this->extractExplicitSintaRank($combined);
        if ($explicitSintaRank !== null) {
            return [
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'indexing' => "sinta_{$explicitSintaRank}",
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        $issns = $this->extractIssnCandidates($src);
        $journalName = $this->extractJournalName($src);
        $doi = $this->normalizeDoi($src['doi'] ?? null);

        $isInternationalHint = str_contains($combined, 'internasional') || str_contains($combined, 'international');
        $isSintaHint = str_contains($combined, 'terakreditasi')
            || str_contains($combined, 'sinta')
            || str_contains($combined, 'garuda')
            || str_contains($combined, 'nasional')
            || strtoupper(trim((string) ($src['asal_data'] ?? ''))) === 'SINTA';

        // Tier 2: Lookup direktori Jurnal SINTA (by ISSN / e-ISSN / nama jurnal)
        if ($allowExternalLookup && ($issns !== [] || $journalName !== null)) {
            $sintaInfo = $this->lookupSintaJournal($issns, $journalName);
            if ($sintaInfo !== null) {
                if (! empty($sintaInfo['sinta_rank'])) {
                    return [
                        'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                        'indexing' => 'sinta_' . $sintaInfo['sinta_rank'],
                        'publisher' => $publisher ?? ($sintaInfo['publisher'] ?? null),
                        'citation_count' => $citationCount,
                    ];
                }
                if (! empty($sintaInfo['is_wos'])) {
                    return [
                        'jenis_publikasi' => 'jurnal_internasional_bereputasi',
                        'indexing' => 'wos',
                        'publisher' => $publisher ?? ($sintaInfo['publisher'] ?? null),
                        'citation_count' => $citationCount,
                    ];
                }
            }
        }

        // Tier 3: Lookup OpenAlex (by DOI atau ISSN) untuk memperkaya publisher, sitasi, & menemukan ISSN jurnal
        $openAlexMeta = null;
        if ($allowExternalLookup && ($doi !== null || $issns !== [])) {
            $openAlexMeta = $this->lookupOpenAlex($doi, $issns);
            if ($openAlexMeta !== null) {
                if ($publisher === null && ! empty($openAlexMeta['publisher'])) {
                    $publisher = $openAlexMeta['publisher'];
                }
                if ($citationCount === 0 && ! empty($openAlexMeta['citation_count'])) {
                    $citationCount = (int) $openAlexMeta['citation_count'];
                }

                // Jika OpenAlex memberi ISSN baru yang belum dicoba di SINTA, coba lookup SINTA lagi
                $discoveredIssns = array_values(array_diff($openAlexMeta['issns'] ?? [], $issns));
                if ($discoveredIssns !== []) {
                    $sintaFromOpenAlex = $this->lookupSintaJournal($discoveredIssns, $journalName);
                    if ($sintaFromOpenAlex !== null && ! empty($sintaFromOpenAlex['sinta_rank'])) {
                        return [
                            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                            'indexing' => 'sinta_' . $sintaFromOpenAlex['sinta_rank'],
                            'publisher' => $publisher,
                            'citation_count' => $citationCount,
                        ];
                    }
                }

                if (($openAlexMeta['type'] ?? '') === 'conference') {
                    return [
                        'jenis_publikasi' => $isInternationalHint ? 'prosiding_internasional' : 'prosiding_nasional',
                        'indexing' => 'lainnya',
                        'publisher' => $publisher,
                        'citation_count' => $citationCount,
                    ];
                }
            }
        }

        if ($isInternationalHint) {
            return [
                'jenis_publikasi' => 'jurnal_internasional_bereputasi',
                'indexing' => 'lainnya',
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        if (str_contains($combined, 'terakreditasi')
            || str_contains($combined, 'sinta')
            || strtoupper(trim((string) ($src['asal_data'] ?? ''))) === 'SINTA') {
            return [
                'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
                'indexing' => 'lainnya',
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        if ($isSintaHint && str_contains($combined, 'nasional')) {
            return [
                'jenis_publikasi' => 'jurnal_non_akreditasi',
                'indexing' => 'lainnya',
                'publisher' => $publisher,
                'citation_count' => $citationCount,
            ];
        }

        return [
            'jenis_publikasi' => 'jurnal_non_akreditasi',
            'indexing' => 'lainnya',
            'publisher' => $publisher,
            'citation_count' => $citationCount,
        ];
    }

    /**
     * Menyelesaikan klasifikasi untuk entri PublikasiIlmiah yang sudah tersimpan di database.
     *
     * @return array{jenis_publikasi: string, indexing: string, publisher: ?string, citation_count: int}
     */
    public function resolveFromExistingModel(PublikasiIlmiah $pub, bool $allowExternalLookup = true): array
    {
        return $this->resolve([
            'jenis_publikasi' => str_replace('_', ' ', (string) $pub->jenis_publikasi),
            'nama_jurnal' => $pub->nama_jurnal_prosiding,
            'doi' => $pub->doi,
            'penerbit' => $pub->publisher,
            'citation_count' => $pub->citation_count,
        ], $allowExternalLookup);
    }

    public function parseQuartile(mixed $raw): int
    {
        if (is_numeric($raw)) {
            $num = (int) $raw;

            return ($num >= 1 && $num <= 4) ? $num : 0;
        }

        $str = strtoupper(trim((string) $raw));
        if (preg_match('/Q\s*([1-4])\b/', $str, $m)) {
            return (int) $m[1];
        }

        return 0;
    }

    private function containsWos(string $text): bool
    {
        return str_contains($text, 'wos')
            || str_contains($text, 'web of science')
            || str_contains($text, 'clarivate')
            || str_contains($text, 'thomson reuters');
    }

    private function extractExplicitSintaRank(string $text): ?int
    {
        if ($text === '') {
            return null;
        }

        if (preg_match('/\bsinta\s*[-:]?\s*([1-6])\b/i', $text, $m)) {
            return (int) $m[1];
        }

        if (preg_match('/\bs([1-6])\s*(?:accredited|terakreditasi|sinta)\b/i', $text, $m)) {
            return (int) $m[1];
        }

        if (preg_match('/\bterakreditasi\s+(?:peringkat|sinta)\s*([1-6])\b/i', $text, $m)) {
            return (int) $m[1];
        }

        // Hindari mencocokkan rentang BKD seperti "peringkat 1 dan 2" atau "peringkat 3, 4, 5, dan 6"
        if (preg_match('/\bperingkat\s*([1-6])\b(?!\s*(?:dan|atau|,|-|s\/d)\s*[1-6])/i', $text, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $src
     * @return list<string>
     */
    private function extractIssnCandidates(array $src): array
    {
        $rawCandidates = [
            $src['e_issn'] ?? null,
            $src['eissn'] ?? null,
            $src['issn'] ?? null,
            $src['p_issn'] ?? null,
            $src['pissn'] ?? null,
        ];

        $normalized = [];
        foreach ($rawCandidates as $raw) {
            $digits = preg_replace('/[^0-9Xx]/', '', strtoupper(trim((string) $raw))) ?? '';
            if (strlen($digits) === 8) {
                $formatted = substr($digits, 0, 4) . '-' . substr($digits, 4, 4);
                $normalized[$formatted] = $formatted;
            }
        }

        return array_values($normalized);
    }

    /**
     * @param  array<string, mixed>  $src
     */
    private function extractJournalName(array $src): ?string
    {
        $name = trim((string) ($src['nama_jurnal'] ?? $src['nama_jurnal_prosiding'] ?? ''));
        if ($name === '' || mb_strlen($name) < 4) {
            return null;
        }

        $ignored = [
            'publikasi sister',
            'jurnal / prosiding kampus',
            'jurnal terakreditasi',
            'academic journal',
            '-',
        ];
        if (in_array(strtolower($name), $ignored, true)) {
            return null;
        }

        return $name;
    }

    private function normalizeDoi(mixed $raw): ?string
    {
        $clean = trim(str_replace(['https://doi.org/', 'http://doi.org/', 'http://dx.doi.org/', 'https://dx.doi.org/'], '', (string) $raw));
        if ($clean === '' || ! str_contains($clean, '/')) {
            return null;
        }

        return $clean;
    }

    /**
     * Mencari peringkat SINTA jurnal di portal resmi SINTA berdasarkan ISSN / e-ISSN / nama jurnal.
     *
     * @param  list<string>  $issns
     * @return array{sinta_rank: int|null, is_scopus: bool, is_wos: bool, publisher: ?string}|null
     */
    private function lookupSintaJournal(array $issns, ?string $journalName): ?array
    {
        $queries = $issns;
        if ($journalName !== null) {
            $queries[] = $journalName;
        }

        foreach ($queries as $query) {
            $isIssnQuery = (bool) preg_match('/^\d{4}-\d{3}[0-9X]$/', $query);
            $cacheKey = 'sippm:journal-index:sinta:v1:' . sha1(($isIssnQuery ? 'issn:' : 'name:') . strtolower($query));

            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                if (is_array($cached) && ($cached['found'] ?? false) === true) {
                    return $cached['data'];
                }
                continue;
            }

            $html = $this->fetchSintaSearchHtml($query);
            if ($html === null) {
                Cache::put($cacheKey, ['found' => false], now()->addHours(self::CACHE_MISS_TTL_HOURS));
                continue;
            }

            $parsed = $this->parseSintaSearchHtml($html, $issns, $journalName);
            if ($parsed !== null) {
                Cache::put($cacheKey, ['found' => true, 'data' => $parsed], now()->addDays(self::CACHE_HIT_TTL_DAYS));

                return $parsed;
            }

            Cache::put($cacheKey, ['found' => false], now()->addHours(self::CACHE_MISS_TTL_HOURS));
        }

        return null;
    }

    private function fetchSintaSearchHtml(string $query): ?string
    {
        $hosts = [
            'https://sinta.kemdiktisaintek.go.id/journals',
            'https://sinta.kemdikbud.go.id/journals',
        ];

        foreach ($hosts as $url) {
            try {
                $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (compatible; RAGI-SIPPM/1.0)',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->get($url, ['q' => $query]);

                if ($response->successful()) {
                    $body = $response->body();
                    if (is_string($body) && $body !== '') {
                        return $body;
                    }
                }
            } catch (Throwable $e) {
                Log::debug("SINTA journal lookup gagal pada {$url}: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Mem-parsing hasil HTML SINTA Journals dan memverifikasi kecocokan ISSN / nama jurnal secara ketat.
     *
     * @param  list<string>  $issns
     * @return array{sinta_rank: int|null, is_scopus: bool, is_wos: bool, publisher: ?string}|null
     */
    public function parseSintaSearchHtml(string $html, array $issns, ?string $journalName): ?array
    {
        $cards = preg_split('/<div[^>]+class="[^"]*ar-list-item[^"]*"[^>]*>/i', $html);
        if (! is_array($cards) || count($cards) < 2) {
            return null;
        }

        // Hapus prefix sebelum kartu pertama
        array_shift($cards);

        $expectedIssnDigits = array_map(
            fn (string $i) => preg_replace('/[^0-9X]/', '', strtoupper($i)),
            $issns
        );
        $normalizedTargetName = $journalName !== null ? $this->normalizeTitle($journalName) : null;

        foreach (array_slice($cards, 0, 10) as $cardHtml) {
            $plainText = html_entity_decode(strip_tags(preg_replace('/<[^>]+>/', ' ', $cardHtml) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $plainText = preg_replace('/\s+/', ' ', trim($plainText)) ?? '';
            if ($plainText === '') {
                continue;
            }

            $matched = false;

            // Cocokkan ISSN / E-ISSN dari teks kartu
            if ($expectedIssnDigits !== []) {
                preg_match_all('/\b(\d{4}[-\s]?\d{3}[0-9X])\b/i', $plainText, $issnMatches);
                foreach ($issnMatches[1] ?? [] as $foundIssn) {
                    $foundDigits = preg_replace('/[^0-9X]/', '', strtoupper($foundIssn));
                    if (in_array($foundDigits, $expectedIssnDigits, true)) {
                        $matched = true;
                        break;
                    }
                }
            }

            // Cocokkan judul jurnal pada elemen ar-title jika belum cocok lewat ISSN
            if (! $matched && $normalizedTargetName !== null) {
                if (preg_match('/class="[^"]*ar-title[^"]*"[^>]*>(.*?)<\/div>/is', $cardHtml, $titleMatch)) {
                    $cardTitle = html_entity_decode(strip_tags($titleMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $normalizedCardTitle = $this->normalizeTitle($cardTitle);
                    if ($normalizedCardTitle !== '' && $normalizedCardTitle === $normalizedTargetName) {
                        $matched = true;
                    } elseif ($normalizedCardTitle !== '' && strlen($normalizedTargetName) >= 12) {
                        similar_text($normalizedTargetName, $normalizedCardTitle, $percent);
                        if ($percent >= 92.0) {
                            $matched = true;
                        }
                    }
                }
            }

            if (! $matched) {
                continue;
            }

            $sintaRank = null;
            if (preg_match('/\bS([1-6])\s*(?:Accredited|Sinta|Terakreditasi)?\b/i', $plainText, $rankMatch)) {
                $sintaRank = (int) $rankMatch[1];
            } elseif (preg_match('/\bSinta\s*([1-6])\b/i', $plainText, $rankMatch)) {
                $sintaRank = (int) $rankMatch[1];
            }

            $isScopus = (bool) preg_match('/\bScopus\b/i', $plainText);
            $isWos = (bool) preg_match('/\b(?:Web\s+of\s+Science|WoS)\b/i', $plainText);

            if ($sintaRank === null && ! $isScopus && ! $isWos) {
                continue;
            }

            return [
                'sinta_rank' => $sintaRank,
                'is_scopus' => $isScopus,
                'is_wos' => $isWos,
                'publisher' => null,
            ];
        }

        return null;
    }

    /**
     * Lookup metadata sumber/artikel gratis dari OpenAlex (di-cache 7 hari).
     *
     * @param  list<string>  $issns
     * @return array{type: ?string, publisher: ?string, citation_count: int, issns: list<string>}|null
     */
    private function lookupOpenAlex(?string $doi, array $issns): ?array
    {
        $lookupKey = $doi !== null ? 'doi:' . strtolower($doi) : ($issns !== [] ? 'issn:' . $issns[0] : null);
        if ($lookupKey === null) {
            return null;
        }

        $cacheKey = 'sippm:journal-index:openalex:v1:' . sha1($lookupKey);
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return ($cached['found'] ?? false) === true ? $cached['data'] : null;
        }

        $result = null;

        try {
            if ($doi !== null) {
                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.openalex.org/works/https://doi.org/' . urlencode($doi));

                if ($res->successful()) {
                    $work = $res->json();
                    if (is_array($work) && ! empty($work['id'])) {
                        $source = $work['primary_location']['source'] ?? [];
                        $rawIssns = is_array($source['issn'] ?? null) ? $source['issn'] : [];
                        if (! empty($source['issn_l'])) {
                            $rawIssns[] = $source['issn_l'];
                        }
                        $result = [
                            'type' => $source['type'] ?? $work['type'] ?? null,
                            'publisher' => ! empty($source['host_organization_name'])
                                ? (string) $source['host_organization_name']
                                : (! empty($source['publisher']) ? (string) $source['publisher'] : null),
                            'citation_count' => (int) ($work['cited_by_count'] ?? 0),
                            'issns' => array_values(array_unique(array_filter(array_map('strval', $rawIssns)))),
                        ];
                    }
                }
            }

            if ($result === null && $issns !== []) {
                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.openalex.org/sources/issn:' . urlencode($issns[0]));

                if ($res->successful()) {
                    $source = $res->json();
                    if (is_array($source) && ! empty($source['id'])) {
                        $rawIssns = is_array($source['issn'] ?? null) ? $source['issn'] : [];
                        if (! empty($source['issn_l'])) {
                            $rawIssns[] = $source['issn_l'];
                        }
                        $result = [
                            'type' => $source['type'] ?? null,
                            'publisher' => ! empty($source['host_organization_name'])
                                ? (string) $source['host_organization_name']
                                : (! empty($source['publisher']) ? (string) $source['publisher'] : null),
                            'citation_count' => 0,
                            'issns' => array_values(array_unique(array_filter(array_map('strval', $rawIssns)))),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            Log::debug('OpenAlex lookup gagal: ' . $e->getMessage());
        }

        if ($result !== null) {
            Cache::put($cacheKey, ['found' => true, 'data' => $result], now()->addDays(self::CACHE_HIT_TTL_DAYS));

            return $result;
        }

        Cache::put($cacheKey, ['found' => false], now()->addHours(self::CACHE_MISS_TTL_HOURS));

        return null;
    }

    private function normalizeTitle(string $title): string
    {
        $clean = strtolower(trim($title));
        $clean = preg_replace('/[^a-z0-9\s]/', ' ', $clean) ?? '';

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }
}
