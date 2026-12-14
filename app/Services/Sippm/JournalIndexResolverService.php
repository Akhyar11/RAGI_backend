<?php

namespace App\Services\Sippm;

use App\Models\Sippm\PublikasiIlmiah;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menyelesaikan klasifikasi jenis_publikasi & indexing (SINTA 1-6, Scopus Q1-Q4, WoS)
 * dari metadata SISTER WS 1.0, diperkaya dengan direktori Jurnal SINTA, OpenAlex, & Crossref (cached).
 */
class JournalIndexResolverService
{
    public const UNKNOWN_YEAR_LABEL = 'Tahun Tidak Diketahui';

    private const CACHE_PREFIX = 'sippm:journal-index:v4:';
    private const CACHE_HIT_TTL_DAYS = 14;
    private const CACHE_MISS_TTL_HOURS = 6;
    private const HTTP_TIMEOUT_SECONDS = 8;
    private const EXTERNAL_THROTTLE_MICROSECONDS = 120_000;

    /**
     * Cache in-memory selama satu siklus batch/command agar jurnal yang sama
     * tidak memicu HTTP request berulang-ulang.
     *
     * @var array<string, mixed>
     */
    private array $memoryCache = [];

    /**
     * Memetakan metadata publikasi SISTER (plus lookup eksternal cached bila perlu).
     *
     * @param  array<string, mixed>  $src
     * @return array{jenis_publikasi: string, indexing: string, publisher: ?string, citation_count: int, tgl_terbit: ?string, publication_year: ?string}
     */
    public function resolve(array $src, bool $allowExternalLookup = true): array
    {
        $publicationDate = null;
        $publicationYear = null;
        $result = $this->resolveClassification($src, $allowExternalLookup, $publicationDate, $publicationYear);
        $result['tgl_terbit'] = $publicationDate;
        $result['publication_year'] = $publicationYear ?? ($publicationDate !== null ? substr($publicationDate, 0, 4) : null);

        return $result;
    }

    /**
     * Mencari tanggal terbit artikel (YYYY-MM-DD / YYYY-MM-01) dari OpenAlex / Crossref berdasarkan DOI atau judul artikel.
     *
     * @param  array<string, mixed>  $src
     */
    public function resolvePublicationDate(array $src, bool $allowExternalLookup = true): ?string
    {
        return $this->resolvePublicationMeta($src, $allowExternalLookup)['tgl_terbit'];
    }

    /**
     * Mencari tanggal terbit (hanya presisi penuh/bulan) dan tahun terbit dari OpenAlex / Crossref.
     *
     * @param  array<string, mixed>  $src
     * @return array{tgl_terbit: ?string, year: ?string}
     */
    public function resolvePublicationMeta(array $src, bool $allowExternalLookup = true): array
    {
        if (! $allowExternalLookup) {
            return ['tgl_terbit' => null, 'year' => null];
        }

        $doi = $this->normalizeDoi($src['doi'] ?? ($src['tautan'] ?? ($src['url_artikel'] ?? null)));
        $articleTitle = $this->extractArticleTitle($src);
        $journalName = $this->extractJournalName($src);

        $date = null;
        $year = null;

        if ($doi !== null) {
            $openAlexMeta = $this->lookupOpenAlex($doi, [], $journalName);
            $oaDate = $openAlexMeta['publication_date'] ?? null;
            $oaYear = $openAlexMeta['publication_year'] ?? null;
            if (is_string($oaDate) && $oaDate !== '') {
                $date = $oaDate;
            }
            if (is_string($oaYear) && $oaYear !== '') {
                $year = $oaYear;
            }
        }

        if (($date === null || str_ends_with($date, '-01-01')) && ($doi !== null || $articleTitle !== null)) {
            $crossrefMeta = $this->lookupCrossref($doi, $articleTitle, $journalName);
            $crDate = $crossrefMeta['publication_date'] ?? null;
            $crYear = $crossrefMeta['publication_year'] ?? null;
            if (is_string($crDate) && $crDate !== '' && ($date === null || ! str_ends_with($crDate, '-01-01'))) {
                $date = $crDate;
            }
            if ($year === null && is_string($crYear) && $crYear !== '') {
                $year = $crYear;
            }
        }

        if ($year === null && $date !== null) {
            $year = substr($date, 0, 4);
        }

        return ['tgl_terbit' => $date, 'year' => $year];
    }

    /**
     * Mengekstrak tahun terbit yang tertulis pada metadata publikasi (nama jurnal, penerbit, keterangan, DOI, atau URL).
     * Mengabaikan pola ISSN/ISBN dan prefix registrant DOI agar tidak keliru terbaca sebagai tahun.
     *
     * @param  array<string, mixed>  $src
     */
    public function extractYearFromMetadata(array $src): ?string
    {
        $textFields = [
            $src['nama_jurnal'] ?? null,
            $src['nama_jurnal_prosiding'] ?? null,
            $src['prosiding'] ?? null,
            $src['jurnal'] ?? null,
            $src['publisher'] ?? null,
            $src['penerbit'] ?? null,
            $src['keterangan'] ?? null,
            $src['catatan'] ?? null,
            $src['deskripsi'] ?? null,
        ];

        foreach ($textFields as $raw) {
            $year = $this->extractYearFromText((string) ($raw ?? ''));
            if ($year !== null) {
                return $year;
            }
        }

        $doiCandidates = [
            $src['doi'] ?? null,
            $src['tautan'] ?? null,
            $src['url_artikel'] ?? null,
        ];
        foreach ($doiCandidates as $rawDoi) {
            $doi = $this->normalizeDoi($rawDoi);
            if ($doi !== null) {
                $year = $this->extractYearFromDoi($doi);
                if ($year !== null) {
                    return $year;
                }
            }
        }

        $url = trim((string) ($src['url_artikel'] ?? ($src['tautan'] ?? '')));
        if ($url !== '' && preg_match('/\/((?:19[89]\d|20\d{2}))\/\d{1,2}(?:\/|$)/', $url, $um)) {
            if ($this->isPlausiblePublicationYear((int) $um[1])) {
                return $um[1];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $src
     * @return array{jenis_publikasi: string, indexing: string, publisher: ?string, citation_count: int}
     */
    private function resolveClassification(
        array $src,
        bool $allowExternalLookup,
        ?string &$publicationDate = null,
        ?string &$publicationYear = null
    ): array
    {
        $jenisText = strtolower(trim((string) ($src['jenis_publikasi'] ?? '')));
        $katText = strtolower(trim((string) ($src['kategori_kegiatan'] ?? '')));
        $extraIndexText = strtolower(trim((string) (
            $src['indeks']
            ?? $src['index']
            ?? $src['akreditasi']
            ?? $src['sinta']
            ?? ''
        )));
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
        $articleTitle = $this->extractArticleTitle($src);
        $doi = $this->normalizeDoi($src['doi'] ?? ($src['tautan'] ?? ($src['url_artikel'] ?? null)));
        $urlText = strtolower(trim((string) ($src['tautan'] ?? $src['url_artikel'] ?? '')));

        $isInternationalHint = str_contains($combined, 'internasional')
            || str_contains($combined, 'international')
            || str_contains($urlText, 'scopus.com')
            || str_contains($urlText, 'sciencedirect.com')
            || str_contains($urlText, 'ieeexplore.ieee.org')
            || str_contains($urlText, 'springer.com')
            || str_contains($urlText, 'wiley.com');

        $isSintaHint = str_contains($combined, 'terakreditasi')
            || str_contains($combined, 'sinta')
            || str_contains($combined, 'garuda')
            || str_contains($combined, 'nasional')
            || str_contains($urlText, 'sinta.kemdik')
            || strtoupper(trim((string) ($src['asal_data'] ?? ''))) === 'SINTA';

        // Tier 2: Lookup direktori Jurnal SINTA (by ISSN / e-ISSN / nama jurnal)
        if ($allowExternalLookup && ($issns !== [] || $journalName !== null)) {
            $sintaInfo = $this->lookupSintaJournal($issns, $journalName);
            if ($sintaInfo !== null) {
                $resolvedFromSinta = $this->buildResultFromSintaInfo(
                    $sintaInfo,
                    $publisher,
                    $citationCount
                );
                if ($resolvedFromSinta !== null) {
                    return $resolvedFromSinta;
                }
            }
        }

        // Tier 3: Lookup OpenAlex (by DOI, ISSN, atau nama jurnal) untuk ISSN, publisher, sitasi, & tanggal terbit
        if ($allowExternalLookup && ($doi !== null || $issns !== [] || $journalName !== null)) {
            $openAlexMeta = $this->lookupOpenAlex($doi, $issns, $journalName);
            if ($openAlexMeta !== null) {
                if ($publicationDate === null && ! empty($openAlexMeta['publication_date'])) {
                    $publicationDate = (string) $openAlexMeta['publication_date'];
                }
                if ($publicationYear === null && ! empty($openAlexMeta['publication_year'])) {
                    $publicationYear = (string) $openAlexMeta['publication_year'];
                }
                if ($publisher === null && ! empty($openAlexMeta['publisher'])) {
                    $publisher = $openAlexMeta['publisher'];
                }
                if ($citationCount === 0 && ! empty($openAlexMeta['citation_count'])) {
                    $citationCount = (int) $openAlexMeta['citation_count'];
                }

                $discoveredIssns = array_values(array_diff($openAlexMeta['issns'] ?? [], $issns));
                $discoveredJournal = $openAlexMeta['journal_name'] ?? $journalName;
                if ($discoveredIssns !== []) {
                    $issns = array_values(array_unique(array_merge($issns, $discoveredIssns)));
                    $sintaFromOpenAlex = $this->lookupSintaJournal($discoveredIssns, $discoveredJournal);
                    if ($sintaFromOpenAlex !== null) {
                        $resolvedFromSinta = $this->buildResultFromSintaInfo(
                            $sintaFromOpenAlex,
                            $publisher,
                            $citationCount
                        );
                        if ($resolvedFromSinta !== null) {
                            return $resolvedFromSinta;
                        }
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

        // Tier 4: Fallback Crossref (berdasarkan DOI atau judul artikel) untuk menemukan ISSN jurnal & tanggal terbit
        if ($allowExternalLookup && ($doi !== null || $articleTitle !== null)) {
            $crossrefMeta = $this->lookupCrossref($doi, $articleTitle, $journalName);
            if ($crossrefMeta !== null) {
                if (! empty($crossrefMeta['publication_date'])
                    && ($publicationDate === null || str_ends_with($publicationDate, '-01-01'))) {
                    $publicationDate = (string) $crossrefMeta['publication_date'];
                }
                if ($publicationYear === null && ! empty($crossrefMeta['publication_year'])) {
                    $publicationYear = (string) $crossrefMeta['publication_year'];
                }
                if ($publisher === null && ! empty($crossrefMeta['publisher'])) {
                    $publisher = $crossrefMeta['publisher'];
                }
                if ($citationCount === 0 && ! empty($crossrefMeta['citation_count'])) {
                    $citationCount = (int) $crossrefMeta['citation_count'];
                }

                $crossrefIssns = array_values(array_diff($crossrefMeta['issns'] ?? [], $issns));
                $targetJournal = $crossrefMeta['journal_name'] ?? $journalName;
                if ($crossrefIssns !== [] || ($targetJournal !== null && $targetJournal !== $journalName)) {
                    $sintaFromCrossref = $this->lookupSintaJournal(
                        $crossrefIssns !== [] ? $crossrefIssns : $issns,
                        $targetJournal
                    );
                    if ($sintaFromCrossref !== null) {
                        $resolvedFromSinta = $this->buildResultFromSintaInfo(
                            $sintaFromCrossref,
                            $publisher,
                            $citationCount
                        );
                        if ($resolvedFromSinta !== null) {
                            return $resolvedFromSinta;
                        }
                    }
                }

                if (in_array($crossrefMeta['type'] ?? '', ['proceedings-article', 'proceedings'], true)) {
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
            || str_contains($urlText, 'sinta.kemdik')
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
     * @return array{jenis_publikasi: string, indexing: string, publisher: ?string, citation_count: int, tgl_terbit: ?string}
     */
    public function resolveFromExistingModel(PublikasiIlmiah $pub, bool $allowExternalLookup = true): array
    {
        return $this->resolve([
            'judul_artikel' => $pub->judul_artikel,
            'jenis_publikasi' => str_replace('_', ' ', (string) $pub->jenis_publikasi),
            'nama_jurnal' => $pub->nama_jurnal_prosiding,
            'doi' => $pub->doi,
            'url_artikel' => $pub->url_artikel,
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

    /**
     * @param  array{sinta_rank: int|null, is_scopus: bool, is_wos: bool, publisher: ?string}  $sintaInfo
     * @return array{jenis_publikasi: string, indexing: string, publisher: ?string, citation_count: int}|null
     */
    private function buildResultFromSintaInfo(array $sintaInfo, ?string $publisher, int $citationCount): ?array
    {
        $resolvedPublisher = $publisher ?? ($sintaInfo['publisher'] ?? null);

        if (! empty($sintaInfo['sinta_rank'])) {
            $rank = (int) $sintaInfo['sinta_rank'];
            $isBereputasi = ! empty($sintaInfo['is_scopus']) || ! empty($sintaInfo['is_wos']);

            return [
                'jenis_publikasi' => $isBereputasi ? 'jurnal_internasional_bereputasi' : 'jurnal_nasional_terakreditasi',
                'indexing' => "sinta_{$rank}",
                'publisher' => $resolvedPublisher,
                'citation_count' => $citationCount,
            ];
        }

        if (! empty($sintaInfo['is_wos'])) {
            return [
                'jenis_publikasi' => 'jurnal_internasional_bereputasi',
                'indexing' => 'wos',
                'publisher' => $resolvedPublisher,
                'citation_count' => $citationCount,
            ];
        }

        if (! empty($sintaInfo['is_scopus'])) {
            // Jurnal terindeks Scopus di portal SINTA otomatis masuk kategori bereputasi;
            // jika belum ada angka kuartil Q1-Q4 dari sumber lain, pakai SINTA 1 sebagai klasifikasi teraman yang valid.
            return [
                'jenis_publikasi' => 'jurnal_internasional_bereputasi',
                'indexing' => 'sinta_1',
                'publisher' => $resolvedPublisher,
                'citation_count' => $citationCount,
            ];
        }

        return null;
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
     * Mengekstrak kandidat ISSN / E-ISSN dari field terstruktur maupun teks judul/penerbit.
     *
     * @param  array<string, mixed>  $src
     * @return list<string>
     */
    private function extractIssnCandidates(array $src): array
    {
        $rawCandidates = [];
        foreach (['e_issn', 'eissn', 'issn', 'p_issn', 'pissn'] as $key) {
            if (! isset($src[$key])) {
                continue;
            }
            if (is_array($src[$key])) {
                foreach ($src[$key] as $item) {
                    $rawCandidates[] = (string) $item;
                }
            } else {
                $rawCandidates[] = (string) $src[$key];
            }
        }

        // Scan juga teks nama jurnal / penerbit / keterangan untuk ISSN bertanda hubung (XXXX-XXXX)
        foreach (['nama_jurnal', 'nama_jurnal_prosiding', 'penerbit', 'publisher', 'keterangan', 'catatan'] as $textKey) {
            $val = (string) ($src[$textKey] ?? '');
            if ($val !== '' && preg_match_all('/\b(\d{4}[-\s]\d{3}[0-9X])\b/i', $val, $matches)) {
                foreach ($matches[1] as $match) {
                    $rawCandidates[] = $match;
                }
            }
            if ($val !== '' && preg_match_all('/issn\s*[:=]?\s*(\d{7}[0-9X])\b/i', $val, $matchesPlain)) {
                foreach ($matchesPlain[1] as $match) {
                    $rawCandidates[] = $match;
                }
            }
        }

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
        $rawName = trim((string) ($src['nama_jurnal'] ?? $src['nama_jurnal_prosiding'] ?? ''));
        if ($rawName === '') {
            return null;
        }

        // Bersihkan sisipan ISSN atau nomor volume di akhir nama jurnal
        $name = preg_replace('/\(\s*(?:p-?issn|e-?issn|issn)[^)]*\)/i', '', $rawName) ?? $rawName;
        $name = preg_replace('/\b(?:p-?issn|e-?issn|issn)\s*[:=]?\s*\d{4}[-\s]?\d{3}[0-9X]\b/i', '', $name) ?? $name;
        $name = trim((string) preg_replace('/\s+/', ' ', $name), " \t\n\r\0\x0B-,:;");

        if ($name === '' || mb_strlen($name) < 4) {
            return null;
        }

        $ignored = [
            'publikasi sister',
            'jurnal / prosiding kampus',
            'jurnal terakreditasi',
            'jurnal nasional terakreditasi',
            'jurnal internasional bereputasi',
            'academic journal',
            '-',
        ];
        if (in_array(strtolower($name), $ignored, true)) {
            return null;
        }

        return $name;
    }

    /**
     * @param  array<string, mixed>  $src
     */
    private function extractArticleTitle(array $src): ?string
    {
        $title = trim((string) ($src['judul_artikel'] ?? $src['judul'] ?? ''));
        $title = trim((string) preg_replace('/\s+/', ' ', $title));

        return mb_strlen($title) >= 12 ? $title : null;
    }

    private function normalizeDoi(mixed $raw): ?string
    {
        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        if (preg_match('/(10\.\d{4,9}\/[-._;()\/:A-Za-z0-9]+)/', $text, $m)) {
            return rtrim($m[1], '.,;)');
        }

        return null;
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
            // Jika nama jurnal memiliki subjudul/singkatan (mis. "Jurnal X: Kajian Y"), siapkan query pokoknya juga
            $shortName = trim((string) preg_split('/[:(]/', $journalName)[0]);
            if (mb_strlen($shortName) >= 6 && $shortName !== $journalName) {
                $queries[] = $shortName;
            }
        }

        foreach (array_values(array_unique($queries)) as $query) {
            $isIssnQuery = (bool) preg_match('/^\d{4}-\d{3}[0-9X]$/', $query);
            $cacheKey = self::CACHE_PREFIX . 'sinta:' . sha1(($isIssnQuery ? 'issn:' : 'name:') . strtolower($query));

            if (array_key_exists($cacheKey, $this->memoryCache)) {
                $cached = $this->memoryCache[$cacheKey];
                if (is_array($cached) && ($cached['found'] ?? false) === true) {
                    return $cached['data'];
                }
                continue;
            }

            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                $this->memoryCache[$cacheKey] = $cached;
                if (is_array($cached) && ($cached['found'] ?? false) === true) {
                    return $cached['data'];
                }
                continue;
            }

            $fetch = $this->fetchSintaSearchHtml($query);
            if (! $fetch['ok'] || $fetch['body'] === null) {
                // PENTING: Jangan cache miss 24 jam saat gagal jaringan / timeout / rate-limit SINTA
                continue;
            }

            $parsed = $this->parseSintaSearchHtml($fetch['body'], $issns, $journalName);
            if ($parsed !== null) {
                $entry = ['found' => true, 'data' => $parsed];
                $this->memoryCache[$cacheKey] = $entry;
                Cache::put($cacheKey, $entry, now()->addDays(self::CACHE_HIT_TTL_DAYS));

                return $parsed;
            }

            $missEntry = ['found' => false];
            $this->memoryCache[$cacheKey] = $missEntry;
            Cache::put($cacheKey, $missEntry, now()->addHours(self::CACHE_MISS_TTL_HOURS));
        }

        return null;
    }

    /**
     * @return array{ok: bool, body: ?string}
     */
    private function fetchSintaSearchHtml(string $query): array
    {
        $urls = [
            'https://sinta.kemdiktisaintek.go.id/journals',
            'https://sinta.kemdikbud.go.id/journals',
            'https://sinta.kemdiktisaintek.go.id/journals/index',
        ];

        $sawHttp200 = false;

        foreach ($urls as $url) {
            $this->externalThrottle();

            try {
                $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                        'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                    ])
                    ->get($url, ['q' => $query]);

                if ($response->successful()) {
                    $body = $response->body();
                    if (is_string($body) && trim($body) !== '') {
                        if ($this->looksLikeChallengePage($body)) {
                            continue;
                        }
                        $sawHttp200 = true;

                        return ['ok' => true, 'body' => $body];
                    }
                }
            } catch (Throwable $e) {
                Log::debug("SINTA journal lookup gagal pada {$url}: " . $e->getMessage());
            }
        }

        return ['ok' => $sawHttp200, 'body' => null];
    }

    private function looksLikeChallengePage(string $html): bool
    {
        $lower = strtolower($html);

        return str_contains($lower, 'cf-browser-verification')
            || str_contains($lower, 'just a moment...')
            || str_contains($lower, 'attention required! | cloudflare');
    }

    /**
     * Mem-parsing hasil HTML SINTA Journals (mendukung ar-list-item maupun list-item SINTA v3)
     * dan memverifikasi kecocokan ISSN / nama jurnal secara akurat.
     *
     * @param  list<string>  $issns
     * @return array{sinta_rank: int|null, is_scopus: bool, is_wos: bool, publisher: ?string}|null
     */
    public function parseSintaSearchHtml(string $html, array $issns, ?string $journalName): ?array
    {
        $cards = preg_split('/<div[^>]+class="[^"]*(?:\bar-list-item\b|\blist-item\b)[^"]*"[^>]*>/i', $html);
        if (! is_array($cards) || count($cards) < 2) {
            return null;
        }

        array_shift($cards);

        $expectedIssnDigits = array_values(array_filter(array_map(
            fn (string $i) => preg_replace('/[^0-9X]/', '', strtoupper($i)),
            $issns
        )));
        $normalizedTargetName = $journalName !== null ? $this->normalizeTitle($journalName) : null;
        $shortTargetName = $journalName !== null
            ? $this->normalizeTitle((string) preg_split('/[:(]/', $journalName)[0])
            : null;

        foreach (array_slice($cards, 0, 12) as $cardHtml) {
            $plainText = html_entity_decode(
                strip_tags(preg_replace('/<[^>]+>/', ' ', $cardHtml) ?? ''),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
            $plainText = preg_replace('/\s+/', ' ', trim($plainText)) ?? '';
            if ($plainText === '') {
                continue;
            }

            $matched = false;

            // 1. Cocokkan ISSN / E-ISSN dari teks kartu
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

            // 2. Cocokkan judul jurnal pada elemen ar-title / affil-name / profile-name / link profil jurnal
            if (! $matched && $normalizedTargetName !== null) {
                $cardTitleRaw = $this->extractCardTitle($cardHtml);
                if ($cardTitleRaw !== null) {
                    $normalizedCardTitle = $this->normalizeTitle($cardTitleRaw);
                    $shortCardTitle = $this->normalizeTitle((string) preg_split('/[:(]/', $cardTitleRaw)[0]);

                    if ($normalizedCardTitle !== '' && $normalizedCardTitle === $normalizedTargetName) {
                        $matched = true;
                    } elseif (
                        $shortTargetName !== null
                        && mb_strlen($shortTargetName) >= 10
                        && $shortCardTitle === $shortTargetName
                    ) {
                        $matched = true;
                    } elseif ($normalizedCardTitle !== '' && mb_strlen($normalizedTargetName) >= 10) {
                        similar_text($normalizedTargetName, $normalizedCardTitle, $percent);
                        if ($percent >= 88.0) {
                            $matched = true;
                        }
                    }
                }
            }

            if (! $matched) {
                continue;
            }

            $sintaRank = null;
            if (preg_match('/\bS([1-6])\s*(?:Accredited|Sinta|Terakreditasi|Journal)?\b/i', $plainText, $rankMatch)) {
                $sintaRank = (int) $rankMatch[1];
            } elseif (preg_match('/\bSinta\s*[-:]?\s*([1-6])\b/i', $plainText, $rankMatch)) {
                $sintaRank = (int) $rankMatch[1];
            }

            $isScopus = (bool) preg_match('/\bScopus\b/i', $plainText);
            $isWos = (bool) preg_match('/\b(?:Web\s+of\s+Science|WoS|Clarivate)\b/i', $plainText);

            if ($sintaRank === null && ! $isScopus && ! $isWos) {
                continue;
            }

            return [
                'sinta_rank' => $sintaRank,
                'is_scopus' => $isScopus,
                'is_wos' => $isWos,
                'publisher' => $this->extractCardPublisher($cardHtml),
            ];
        }

        return null;
    }

    private function extractCardTitle(string $cardHtml): ?string
    {
        $patterns = [
            '/class="[^"]*(?:\bar-title\b|\baffil-name\b|\bprofile-name\b)[^"]*"[^>]*>(.*?)<\/(?:div|h[1-6]|span|a)>/is',
            '/<a[^>]+href="[^"]*\/journals\/profile\/[^"]*"[^>]*>(.*?)<\/a>/is',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $cardHtml, $match)) {
                $title = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($title !== '') {
                    return $title;
                }
            }
        }

        return null;
    }

    private function extractCardPublisher(string $cardHtml): ?string
    {
        $patterns = [
            '/class="[^"]*(?:\bar-pub\b|\baffil-abbrev\b|\baffil-loc\b)[^"]*"[^>]*>(.*?)<\/(?:div|span|a)>/is',
            '/<a[^>]+href="[^"]*\/affiliations\/profile\/[^"]*"[^>]*>(.*?)<\/a>/is',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $cardHtml, $match)) {
                $pub = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
                if ($pub !== '' && mb_strlen($pub) >= 3) {
                    return $pub;
                }
            }
        }

        return null;
    }

    /**
     * Lookup metadata sumber/artikel gratis dari OpenAlex (by DOI, ISSN, atau nama jurnal).
     *
     * @param  list<string>  $issns
     * @return array{type: ?string, publisher: ?string, citation_count: int, issns: list<string>, journal_name: ?string}|null
     */
    private function lookupOpenAlex(?string $doi, array $issns, ?string $journalName = null): ?array
    {
        $lookupKey = match (true) {
            $doi !== null => 'doi:' . strtolower($doi),
            $issns !== [] => 'issn:' . $issns[0],
            $journalName !== null => 'name:' . strtolower($journalName),
            default => null,
        };
        if ($lookupKey === null) {
            return null;
        }

        $cacheKey = self::CACHE_PREFIX . 'openalex:' . sha1($lookupKey);
        if (array_key_exists($cacheKey, $this->memoryCache)) {
            $cached = $this->memoryCache[$cacheKey];

            return ($cached['found'] ?? false) === true ? $cached['data'] : null;
        }

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            $this->memoryCache[$cacheKey] = $cached;

            return ($cached['found'] ?? false) === true ? $cached['data'] : null;
        }

        $result = null;
        $definitiveMiss = false;

        try {
            if ($doi !== null) {
                $this->externalThrottle();
                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.openalex.org/works/https://doi.org/' . urlencode($doi));

                if ($res->successful()) {
                    $work = $res->json();
                    if (is_array($work) && ! empty($work['id'])) {
                        $source = $work['primary_location']['source'] ?? [];
                        $pubDate = $this->normalizeIsoDate($work['publication_date'] ?? null);
                        $pubYear = $pubDate !== null
                            ? substr($pubDate, 0, 4)
                            : $this->normalizeYearOnly($work['publication_year'] ?? null);
                        $result = $this->extractOpenAlexSourceResult(
                            $source,
                            $source['type'] ?? $work['type'] ?? null,
                            (int) ($work['cited_by_count'] ?? 0),
                            $pubDate,
                            $pubYear
                        );
                    } else {
                        $definitiveMiss = true;
                    }
                } elseif ($res->status() === 404) {
                    $definitiveMiss = true;
                }
            }

            if ($result === null && $issns !== []) {
                $this->externalThrottle();
                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.openalex.org/sources/issn:' . urlencode($issns[0]));

                if ($res->successful()) {
                    $source = $res->json();
                    if (is_array($source) && ! empty($source['id'])) {
                        $result = $this->extractOpenAlexSourceResult($source, $source['type'] ?? null, 0);
                    } else {
                        $definitiveMiss = true;
                    }
                } elseif ($res->status() === 404) {
                    $definitiveMiss = true;
                }
            }

            if ($result === null && $journalName !== null) {
                $this->externalThrottle();
                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.openalex.org/sources', [
                        'search' => $journalName,
                        'per-page' => 5,
                    ]);

                if ($res->successful()) {
                    $sources = $res->json('results');
                    if (is_array($sources)) {
                        $matchedSource = $this->matchBestOpenAlexSource($sources, $journalName);
                        if ($matchedSource !== null) {
                            $result = $this->extractOpenAlexSourceResult(
                                $matchedSource,
                                $matchedSource['type'] ?? null,
                                0
                            );
                        } else {
                            $definitiveMiss = true;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::debug('OpenAlex lookup gagal: ' . $e->getMessage());
        }

        if ($result !== null) {
            $entry = ['found' => true, 'data' => $result];
            $this->memoryCache[$cacheKey] = $entry;
            Cache::put($cacheKey, $entry, now()->addDays(self::CACHE_HIT_TTL_DAYS));

            return $result;
        }

        if ($definitiveMiss) {
            $missEntry = ['found' => false];
            $this->memoryCache[$cacheKey] = $missEntry;
            Cache::put($cacheKey, $missEntry, now()->addHours(self::CACHE_MISS_TTL_HOURS));
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array{type: ?string, publisher: ?string, citation_count: int, issns: list<string>, journal_name: ?string, publication_date: ?string, publication_year: ?string}
     */
    private function extractOpenAlexSourceResult(
        array $source,
        ?string $type,
        int $citationCount,
        ?string $publicationDate = null,
        ?string $publicationYear = null
    ): array {
        $rawIssns = is_array($source['issn'] ?? null) ? $source['issn'] : [];
        if (! empty($source['issn_l'])) {
            $rawIssns[] = $source['issn_l'];
        }

        return [
            'type' => $type,
            'publisher' => ! empty($source['host_organization_name'])
                ? (string) $source['host_organization_name']
                : (! empty($source['publisher']) ? (string) $source['publisher'] : null),
            'citation_count' => $citationCount,
            'issns' => array_values(array_unique(array_filter(array_map('strval', $rawIssns)))),
            'journal_name' => ! empty($source['display_name']) ? (string) $source['display_name'] : null,
            'publication_date' => $publicationDate,
            'publication_year' => $publicationYear ?? ($publicationDate !== null ? substr($publicationDate, 0, 4) : null),
        ];
    }

    /**
     * @param  array<int, mixed>  $sources
     * @return array<string, mixed>|null
     */
    private function matchBestOpenAlexSource(array $sources, string $targetJournalName): ?array
    {
        $normalizedTarget = $this->normalizeTitle($targetJournalName);
        if ($normalizedTarget === '') {
            return null;
        }

        foreach ($sources as $source) {
            if (! is_array($source)) {
                continue;
            }
            $displayName = trim((string) ($source['display_name'] ?? ''));
            if ($displayName === '') {
                continue;
            }
            $normalizedCandidate = $this->normalizeTitle($displayName);
            if ($normalizedCandidate === $normalizedTarget) {
                return $source;
            }
            if (mb_strlen($normalizedTarget) >= 10) {
                similar_text($normalizedTarget, $normalizedCandidate, $percent);
                if ($percent >= 90.0) {
                    return $source;
                }
            }
        }

        return null;
    }

    /**
     * Lookup Crossref untuk menemukan ISSN resmi jurnal berdasarkan DOI atau judul artikel.
     *
     * @return array{type: ?string, publisher: ?string, citation_count: int, issns: list<string>, journal_name: ?string}|null
     */
    private function lookupCrossref(?string $doi, ?string $articleTitle, ?string $journalName): ?array
    {
        $lookupKey = $doi !== null
            ? 'doi:' . strtolower($doi)
            : ($articleTitle !== null ? 'title:' . sha1(strtolower($articleTitle)) : null);

        if ($lookupKey === null) {
            return null;
        }

        $cacheKey = self::CACHE_PREFIX . 'crossref:' . sha1($lookupKey);
        if (array_key_exists($cacheKey, $this->memoryCache)) {
            $cached = $this->memoryCache[$cacheKey];

            return ($cached['found'] ?? false) === true ? $cached['data'] : null;
        }

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            $this->memoryCache[$cacheKey] = $cached;

            return ($cached['found'] ?? false) === true ? $cached['data'] : null;
        }

        $result = null;
        $definitiveMiss = false;

        try {
            if ($doi !== null) {
                $this->externalThrottle();
                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.crossref.org/works/' . urlencode($doi));

                if ($res->successful()) {
                    $msg = $res->json('message');
                    if (is_array($msg) && ! empty($msg['DOI'])) {
                        $result = $this->extractCrossrefWorkResult($msg);
                    } else {
                        $definitiveMiss = true;
                    }
                } elseif ($res->status() === 404) {
                    $definitiveMiss = true;
                }
            } elseif ($articleTitle !== null) {
                $this->externalThrottle();
                $queryParams = [
                    'query.title' => $articleTitle,
                    'rows' => 3,
                ];
                if ($journalName !== null) {
                    $queryParams['query.container-title'] = $journalName;
                }

                $res = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get('https://api.crossref.org/works', $queryParams);

                if ($res->successful()) {
                    $items = $res->json('message.items');
                    if (is_array($items)) {
                        $matchedItem = $this->matchBestCrossrefItem($items, $articleTitle);
                        if ($matchedItem !== null) {
                            $result = $this->extractCrossrefWorkResult($matchedItem);
                        } else {
                            $definitiveMiss = true;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::debug('Crossref lookup gagal: ' . $e->getMessage());
        }

        if ($result !== null) {
            $entry = ['found' => true, 'data' => $result];
            $this->memoryCache[$cacheKey] = $entry;
            Cache::put($cacheKey, $entry, now()->addDays(self::CACHE_HIT_TTL_DAYS));

            return $result;
        }

        if ($definitiveMiss) {
            $missEntry = ['found' => false];
            $this->memoryCache[$cacheKey] = $missEntry;
            Cache::put($cacheKey, $missEntry, now()->addHours(self::CACHE_MISS_TTL_HOURS));
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{type: ?string, publisher: ?string, citation_count: int, issns: list<string>, journal_name: ?string, publication_date: ?string, publication_year: ?string}
     */
    private function extractCrossrefWorkResult(array $item): array
    {
        $rawIssns = is_array($item['ISSN'] ?? null) ? $item['ISSN'] : [];
        $container = is_array($item['container-title'] ?? null)
            ? ($item['container-title'][0] ?? null)
            : ($item['container-title'] ?? null);

        $publicationDate = null;
        $publicationYear = null;
        foreach (['published-print', 'published-online', 'published', 'issued'] as $dateKey) {
            $parts = $item[$dateKey]['date-parts'][0] ?? null;
            if (! is_array($parts) || empty($parts[0])) {
                continue;
            }

            $y = (int) $parts[0];
            if ($y < 1900 || $y > 2100) {
                continue;
            }

            $publicationYear ??= sprintf('%04d', $y);
            if (! isset($parts[1])) {
                continue;
            }

            $m = max(1, min(12, (int) $parts[1]));
            $d = isset($parts[2]) ? max(1, min(31, (int) $parts[2])) : 1;
            if (checkdate($m, $d, $y)) {
                $publicationDate = sprintf('%04d-%02d-%02d', $y, $m, $d);
                $publicationYear = sprintf('%04d', $y);
                break;
            }
        }

        return [
            'type' => isset($item['type']) ? (string) $item['type'] : null,
            'publisher' => ! empty($item['publisher']) ? (string) $item['publisher'] : null,
            'citation_count' => (int) ($item['is-referenced-by-count'] ?? 0),
            'issns' => array_values(array_unique(array_filter(array_map('strval', $rawIssns)))),
            'journal_name' => is_string($container) && trim($container) !== '' ? trim($container) : null,
            'publication_date' => $publicationDate,
            'publication_year' => $publicationYear,
        ];
    }

    private function normalizeIsoDate(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $str = trim((string) $raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $str, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return "{$m[1]}-{$m[2]}-{$m[3]}";
            }
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $str, $m)) {
            if (checkdate((int) $m[2], 1, (int) $m[1])) {
                return "{$m[1]}-{$m[2]}-01";
            }
        }

        return null;
    }

    private function normalizeYearOnly(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $str = trim((string) $raw);
        if (preg_match('/^(\d{4})$/', $str, $m) && $this->isPlausiblePublicationYear((int) $m[1])) {
            return $m[1];
        }

        return null;
    }

    private function isPlausiblePublicationYear(int $year): bool
    {
        return $year >= 1980 && $year <= ((int) date('Y') + 1);
    }

    private function extractYearFromText(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        // Abaikan pola ISSN (1234-567X) dan ISBN (978-...) agar digitnya tidak dikira tahun
        $cleaned = preg_replace('/\b(?:[ep]-?issn|issn)?\s*:?\s*\d{4}[-\s]\d{3}[0-9X]\b/i', ' ', $text) ?? $text;
        $cleaned = preg_replace('/\b97[89][-\d\s]{10,16}\b/', ' ', $cleaned) ?? $cleaned;

        if (! preg_match_all('/(?:^|[^0-9])((?:19[89]\d|20\d{2}))(?:$|[^0-9])/', $cleaned, $matches)) {
            return null;
        }

        $candidates = array_reverse($matches[1]);
        foreach ($candidates as $yearStr) {
            if ($this->isPlausiblePublicationYear((int) $yearStr)) {
                return $yearStr;
            }
        }

        return null;
    }

    private function extractYearFromDoi(string $doi): ?string
    {
        // Lewati prefix registrant DOI (10.XXXX/) dan ambil tahun yang dipisahkan tanda baca di suffix
        $suffix = preg_replace('/^10\.\d{4,9}\//', '', $doi) ?? $doi;
        if (! preg_match_all('/(?:^|[.\-\/_])((?:19[89]\d|20\d{2}))(?:$|[.\-\/_])/', $suffix, $matches)) {
            return null;
        }

        foreach (array_reverse($matches[1]) as $yearStr) {
            if ($this->isPlausiblePublicationYear((int) $yearStr)) {
                return $yearStr;
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<string, mixed>|null
     */
    private function matchBestCrossrefItem(array $items, string $targetTitle): ?array
    {
        $normalizedTarget = $this->normalizeTitle($targetTitle);
        if ($normalizedTarget === '') {
            return null;
        }

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $rawTitle = is_array($item['title'] ?? null)
                ? ($item['title'][0] ?? '')
                : ($item['title'] ?? '');
            $normalizedCandidate = $this->normalizeTitle((string) $rawTitle);
            if ($normalizedCandidate === '') {
                continue;
            }
            if ($normalizedCandidate === $normalizedTarget) {
                return $item;
            }
            similar_text($normalizedTarget, $normalizedCandidate, $percent);
            if ($percent >= 90.0) {
                return $item;
            }
        }

        return null;
    }

    private function externalThrottle(): void
    {
        if (! app()->runningUnitTests()) {
            usleep(self::EXTERNAL_THROTTLE_MICROSECONDS);
        }
    }

    private function normalizeTitle(string $title): string
    {
        $clean = strtolower(trim($title));
        $clean = preg_replace('/[^a-z0-9\s]/', ' ', $clean) ?? '';

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }
}
