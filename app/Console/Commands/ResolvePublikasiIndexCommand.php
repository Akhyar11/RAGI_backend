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

        $query = PublikasiIlmiah::query()->orderBy('id');
        if (! $this->option('all')) {
            $query->where(function ($q) {
                $q->where('indexing', 'lainnya')
                  ->orWhereNull('indexing')
                  ->orWhere('indexing', '');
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

        $query->chunkById(100, function ($items) use ($resolver, &$updated, &$unchanged) {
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
                if ($pub->tgl_terbit === null) {
                    $resolvedDate = $resolved['tgl_terbit'] ?? $resolver->resolvePublicationDate([
                        'judul_artikel' => $pub->judul_artikel,
                        'nama_jurnal' => $pub->nama_jurnal_prosiding,
                        'doi' => $pub->doi,
                        'url_artikel' => $pub->url_artikel,
                    ]);
                    if ($resolvedDate !== null) {
                        $pub->tgl_terbit = $resolvedDate;
                        $dirty = true;
                    }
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
}
