<?php

namespace App\Console\Commands;

use App\Models\Sippm\PublikasiIlmiah;
use App\Services\Sippm\JournalIndexResolverService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ResolvePublikasiIndexCommand extends Command
{
    protected $signature = 'sippm:resolve-publikasi-index
                            {--all : Proses seluruh publikasi (tidak hanya yang indexing=lainnya)}
                            {--limit=0 : Batas maksimal jumlah publikasi yang diproses (0 = semua)}';

    protected $description = 'Mengklasifikasikan ulang indexing publikasi ilmiah (SINTA 1-6, Scopus Q1-Q4, WoS) dari direktori SINTA & OpenAlex';

    public function handle(JournalIndexResolverService $resolver): int
    {
        if (! app()->runningUnitTests()) {
            @set_time_limit(0);
        }

        $currentYear = date('Y');
        $query = PublikasiIlmiah::query()->orderBy('id');
        if (! $this->option('all')) {
            $query->where(function ($q) use ($currentYear) {
                $q->where('indexing', 'lainnya')
                  ->orWhereNull('indexing')
                  ->orWhere('indexing', '')
                  ->orWhere(function ($q2) use ($currentYear) {
                      $q2->where('sumber_sinkronisasi', 'sister')
                         ->whereNull('tgl_terbit')
                         ->where(function ($q3) use ($currentYear) {
                             $q3->where('volume_issue_tahun', 'Tahun ' . $currentYear)
                                ->orWhere('volume_issue_tahun', 'like', "%({$currentYear})")
                                ->orWhereNull('volume_issue_tahun')
                                ->orWhere('volume_issue_tahun', '');
                         });
                  });
            });
        }

        $limit = max(0, (int) $this->option('limit'));
        if ($limit > 0) {
            $query->limit($limit);
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            $this->info('Tidak ada data publikasi ilmiah yang perlu diklasifikasikan.');

            return self::SUCCESS;
        }

        $this->info("Memproses klasifikasi indexing untuk {$total} publikasi ilmiah...");

        $updated = 0;
        $unchanged = 0;

        $query->chunkById(100, function ($items) use ($resolver, $currentYear, &$updated, &$unchanged) {
            foreach ($items as $pub) {
                $resolved = $resolver->resolveFromExistingModel($pub);

                $dirty = false;
                if ($resolved['indexing'] !== 'lainnya' && $resolved['indexing'] !== $pub->indexing) {
                    $pub->indexing = $resolved['indexing'];
                    $pub->jenis_publikasi = $resolved['jenis_publikasi'];
                    $dirty = true;
                } elseif (
                    $pub->jenis_publikasi === 'jurnal_non_akreditasi'
                    && $resolved['jenis_publikasi'] !== 'jurnal_non_akreditasi'
                ) {
                    $pub->jenis_publikasi = $resolved['jenis_publikasi'];
                    $dirty = true;
                }
                if (empty($pub->publisher) && ! empty($resolved['publisher'])) {
                    $pub->publisher = Str::limit((string) $resolved['publisher'], 255, '');
                    $dirty = true;
                }
                if ((int) $pub->citation_count === 0 && (int) $resolved['citation_count'] > 0) {
                    $pub->citation_count = (int) $resolved['citation_count'];
                    $dirty = true;
                }
                $resolvedDate = null;
                $resolvedYear = null;
                if ($pub->tgl_terbit === null) {
                    $externalMeta = [
                        'tgl_terbit' => $resolved['tgl_terbit'] ?? null,
                        'year' => $resolved['publication_year'] ?? null,
                    ];
                    if ($externalMeta['tgl_terbit'] === null && $externalMeta['year'] === null) {
                        $externalMeta = $resolver->resolvePublicationMeta([
                            'judul_artikel' => $pub->judul_artikel,
                            'nama_jurnal' => $pub->nama_jurnal_prosiding,
                            'doi' => $pub->doi,
                            'url_artikel' => $pub->url_artikel,
                        ]);
                    } elseif ($externalMeta['tgl_terbit'] === null) {
                        $lookedUpDate = $resolver->resolvePublicationDate([
                            'judul_artikel' => $pub->judul_artikel,
                            'nama_jurnal' => $pub->nama_jurnal_prosiding,
                            'doi' => $pub->doi,
                            'url_artikel' => $pub->url_artikel,
                        ]);
                        if ($lookedUpDate !== null) {
                            $externalMeta['tgl_terbit'] = $lookedUpDate;
                        }
                    }

                    $resolvedDate = $externalMeta['tgl_terbit'];
                    if ($resolvedDate !== null) {
                        $pub->tgl_terbit = $resolvedDate;
                        $dirty = true;
                        $resolvedYear = substr($resolvedDate, 0, 4);
                    } else {
                        $resolvedYear = $externalMeta['year'] ?? $resolver->extractYearFromMetadata([
                            'nama_jurnal_prosiding' => $pub->nama_jurnal_prosiding,
                            'publisher' => $pub->publisher,
                            'doi' => $pub->doi,
                            'url_artikel' => $pub->url_artikel,
                        ]);
                    }
                } else {
                    $resolvedYear = $pub->tgl_terbit->format('Y');
                }

                $cleanedVolume = $this->cleanVolumeIssueTahun($pub, $resolvedYear, $currentYear);
                if ($cleanedVolume !== null && $cleanedVolume !== $pub->volume_issue_tahun) {
                    $pub->volume_issue_tahun = $cleanedVolume;
                    $dirty = true;
                }

                if ($dirty) {
                    $pub->save();
                    $updated++;
                } else {
                    $unchanged++;
                }
            }
        });

        $this->info("Selesai: {$updated} publikasi diperbarui, {$unchanged} tetap.");

        return self::SUCCESS;
    }

    /**
     * Membersihkan fallback "Tahun <berjalan>" menjadi tahun sebenarnya (bila ditemukan)
     * atau "Tahun Tidak Diketahui" untuk entri SISTER tanpa tanggal & tanpa tahun.
     */
    private function cleanVolumeIssueTahun(PublikasiIlmiah $pub, ?string $resolvedYear, string $currentYear): ?string
    {
        $vol = trim((string) ($pub->volume_issue_tahun ?? ''));
        $suspectYears = array_values(array_unique(array_filter([
            $currentYear,
            $pub->created_at?->format('Y'),
        ])));
        $suspectPattern = implode('|', array_map(static fn (string $y) => preg_quote($y, '/'), $suspectYears));

        $hasSuspectPlain = in_array($vol, array_map(static fn (string $y) => "Tahun {$y}", $suspectYears), true);
        $volPrefix = null;
        if ($suspectPattern !== '' && preg_match('/^(.+?)\s*\((' . $suspectPattern . ')\)$/', $vol, $vm)) {
            $volPrefix = trim($vm[1]);
        }

        $isEmptyOrUnknown = $vol === '' || strcasecmp($vol, JournalIndexResolverService::UNKNOWN_YEAR_LABEL) === 0;

        if ($resolvedYear !== null) {
            if ($hasSuspectPlain || $isEmptyOrUnknown) {
                return "Tahun {$resolvedYear}";
            }
            if ($volPrefix !== null) {
                return "{$volPrefix} ({$resolvedYear})";
            }
            if (! preg_match('/\b(?:19|20)\d{2}\b/', $vol)) {
                return "{$vol} ({$resolvedYear})";
            }

            return null;
        }

        if ($pub->sumber_sinkronisasi !== 'sister' || $pub->tgl_terbit !== null) {
            return null;
        }

        if ($hasSuspectPlain || $vol === '') {
            return JournalIndexResolverService::UNKNOWN_YEAR_LABEL;
        }

        if ($volPrefix !== null) {
            return $volPrefix;
        }

        return null;
    }
}
