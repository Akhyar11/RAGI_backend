<?php

namespace App\Services\Spmb;

use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtJawaban;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SpmbCbtRekapService
{
    public const SORT_REKAP = ['id', 'nilai_akhir', 'submitted_at', 'status', 'rekomendasi_hasil'];

    public function __construct(
        protected SpmbCbtRunnerService $runnerService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function rekapHasil(array $filters): array
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $sortBy = in_array($filters['sort_by'] ?? '', self::SORT_REKAP, true) ? $filters['sort_by'] : 'submitted_at';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $baseQuery = $this->buildFilteredQuery($filters);

        $distribusi = [
            CbtAttempt::REKOMENDASI_LAYAK_BEASISWA => 0,
            CbtAttempt::REKOMENDASI_MEMENUHI => 0,
            CbtAttempt::REKOMENDASI_MATRIKULASI => 0,
            CbtAttempt::REKOMENDASI_BELUM_DINILAI => 0,
        ];

        $totalAttempt = 0;
        $selesaiCount = 0;
        $menungguEvaluasiCount = 0;
        $scoreSum = 0.0;
        $scoreCount = 0;
        $nilaiTertinggi = null;
        $nilaiTerendah = null;
        $kategoriAgg = [];
        (clone $baseQuery)
            ->select(['id', 'status', 'nilai_akhir', 'rekomendasi_hasil', 'butuh_penilaian_manual', 'skor_per_kategori'])
            ->orderBy('id')
            ->chunkById(500, function ($attempts) use (
                &$totalAttempt,
                &$selesaiCount,
                &$menungguEvaluasiCount,
                &$scoreSum,
                &$scoreCount,
                &$nilaiTertinggi,
                &$nilaiTerendah,
                &$distribusi,
                &$kategoriAgg
            ): void {
                foreach ($attempts as $attempt) {
                    $totalAttempt++;

                    if (in_array($attempt->status, [CbtAttempt::STATUS_SELESAI, CbtAttempt::STATUS_KADALUARSA], true)) {
                        $selesaiCount++;
                    }
                    if ($attempt->butuh_penilaian_manual) {
                        $menungguEvaluasiCount++;
                    }
                    if (array_key_exists($attempt->rekomendasi_hasil, $distribusi)) {
                        $distribusi[$attempt->rekomendasi_hasil]++;
                    }

                    if ($attempt->nilai_akhir !== null && $attempt->status !== CbtAttempt::STATUS_BERLANGSUNG) {
                        $nilai = (float) $attempt->nilai_akhir;
                        $scoreSum += $nilai;
                        $scoreCount++;
                        $nilaiTertinggi = $nilaiTertinggi === null ? $nilai : max($nilaiTertinggi, $nilai);
                        $nilaiTerendah = $nilaiTerendah === null ? $nilai : min($nilaiTerendah, $nilai);
                    }

                    if (! is_array($attempt->skor_per_kategori)) {
                        continue;
                    }

                    foreach ($attempt->skor_per_kategori as $kategori) {
                        $nama = (string) ($kategori['kategori_nama'] ?? 'Umum');
                        if (! isset($kategoriAgg[$nama])) {
                            $kategoriAgg[$nama] = [
                                'kategori_nama' => $nama,
                                'jumlah_peserta' => 0,
                                'total_persentase' => 0.0,
                            ];
                        }
                        $kategoriAgg[$nama]['jumlah_peserta']++;
                        $kategoriAgg[$nama]['total_persentase'] += (float) ($kategori['persentase'] ?? 0);
                    }
                }
            });

        $ringkasanKategori = array_values(array_map(function (array $item) {
            return [
                'kategori_nama' => $item['kategori_nama'],
                'jumlah_peserta' => $item['jumlah_peserta'],
                'rata_rata_persentase' => $item['jumlah_peserta'] > 0
                    ? round($item['total_persentase'] / $item['jumlah_peserta'], 2)
                    : 0.0,
            ];
        }, $kategoriAgg));

        $paginator = (clone $baseQuery)
            ->with([
                'ujian:id,kode_ujian,judul,gelombang_id,jalur_masuk_id,program_studi_id,nilai_ambang_lulus,nilai_ambang_beasiswa',
                'ujian.gelombang:id,nama',
                'ujian.jalurMasuk:id,kode,nama',
                'ujian.programStudi:id,kode_prodi,nama',
                'pendaftaran:id,no_pendaftaran,nama_lengkap,asal_sekolah,status,status_pembayaran,program_studi_id,gelombang_id,jalur_masuk_id',
                'pendaftaran.programStudi:id,kode_prodi,nama',
                'pendaftaran.gelombangPenerimaan:id,nama',
                'pendaftaran.jalurMasuk:id,kode,nama',
            ])
            // Attempt yang belum selesai (submitted_at null) selalu di bawah, apa pun arah urutnya.
            ->when($sortBy === 'submitted_at', fn ($q) => $q->orderByRaw('submitted_at IS NULL'))
            ->orderBy($sortBy, $sortOrder)
            ->orderByDesc('id')
            ->paginate($perPage);

        foreach ($paginator->items() as $attempt) {
            $this->lengkapiJalurPenerimaan($attempt);
        }

        return [
            'items' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'summary' => [
                'total_attempt' => $totalAttempt,
                'total_selesai' => $selesaiCount,
                'menunggu_evaluasi' => $menungguEvaluasiCount,
                'rata_rata_nilai' => $scoreCount > 0 ? round($scoreSum / $scoreCount, 2) : null,
                'nilai_tertinggi' => $nilaiTertinggi !== null ? round($nilaiTertinggi, 2) : null,
                'nilai_terendah' => $nilaiTerendah !== null ? round($nilaiTerendah, 2) : null,
                'distribusi_rekomendasi' => $distribusi,
                'ringkasan_kategori' => $ringkasanKategori,
            ],
        ];
    }

    public function showAttemptEvaluasi(int $attemptId): CbtAttempt
    {
        $attempt = CbtAttempt::query()
            ->with([
                'ujian:id,kode_ujian,judul,durasi_menit,nilai_ambang_lulus,nilai_ambang_beasiswa',
                'pendaftaran:id,no_pendaftaran,nama_lengkap,asal_sekolah,status,program_studi_id,gelombang_id,jalur_masuk_id',
                'pendaftaran.programStudi:id,kode_prodi,nama',
                'pendaftaran.gelombangPenerimaan:id,nama',
                'pendaftaran.jalurMasuk:id,kode,nama',
                'evaluator:id,name,username,email',
                'jawaban' => fn ($q) => $q->orderBy('id'),
                'jawaban.soal.kategori:id,kode,nama',
                'jawaban.soal.opsi',
                'jawaban.ujianSoal:id,bobot_override,urutan',
                'jawaban.opsiDipilih:id,teks,is_benar',
            ])
            ->findOrFail($attemptId);

        $this->lengkapiJalurPenerimaan($attempt);

        return $attempt;
    }

    /**
     * Jalur penerimaan pendaftar: dari `jalur_masuk_id`, atau dari gelombang bila gelombangnya hanya memetakan satu jalur
     * (data lama belum mengisi `jalur_masuk_id`). Dikirim sebagai relasi `pendaftaran.jalur_masuk`.
     */
    private function lengkapiJalurPenerimaan(CbtAttempt $attempt): void
    {
        $pendaftaran = $attempt->pendaftaran;
        if ($pendaftaran && ! $pendaftaran->jalur_masuk_id) {
            $pendaftaran->setRelation('jalurMasuk', $pendaftaran->resolveJalurMasuk());
        }
    }

    public function updateAttemptEvaluasi(int $attemptId, array $data, int $evaluatorId): CbtAttempt
    {
        $attempt = CbtAttempt::with(['ujian', 'pendaftaran'])->findOrFail($attemptId);

        DB::transaction(function () use ($attempt, $data) {
            if (! empty($data['koreksi']) && is_array($data['koreksi'])) {
                foreach ($data['koreksi'] as $item) {
                    $jawaban = CbtJawaban::where('attempt_id', $attempt->id)
                        ->where('id', (int) $item['jawaban_id'])
                        ->first();

                    if (! $jawaban) {
                        continue;
                    }

                    $skor = max(0.0, (float) $item['skor_diperoleh']);
                    $jawaban->skor_diperoleh = $skor;
                    $jawaban->is_benar = array_key_exists('is_benar', $item) && $item['is_benar'] !== null
                        ? (bool) $item['is_benar']
                        : $skor > 0;
                    if (array_key_exists('catatan_koreksi', $item)) {
                        $jawaban->catatan_koreksi = $item['catatan_koreksi'];
                    }
                    $jawaban->save();
                }
            }
        });

        $recalculated = $this->runnerService->recalculateAttemptScore($attempt->fresh(), true);

        if (! empty($data['rekomendasi_hasil'])) {
            $recalculated->rekomendasi_hasil = $data['rekomendasi_hasil'];
        }
        if (array_key_exists('catatan_panitia', $data)) {
            $recalculated->catatan_panitia = $data['catatan_panitia'];
        }
        $recalculated->dievaluasi_oleh = $evaluatorId;
        $recalculated->dievaluasi_at = Carbon::now();
        $recalculated->save();

        return $this->showAttemptEvaluasi($recalculated->id);
    }

    public function exportRekap(array $filters, int $actorId, string $format = 'xlsx'): StreamedResponse
    {
        $query = $this->buildFilteredQuery($filters)
            ->with([
                'ujian:id,kode_ujian,judul',
                'pendaftaran:id,no_pendaftaran,nama_lengkap,asal_sekolah,program_studi_id,gelombang_id,jalur_masuk_id',
                'pendaftaran.programStudi:id,nama',
                'pendaftaran.gelombangPenerimaan:id,nama',
                'pendaftaran.jalurMasuk:id,nama',
            ])
            ->orderByRaw('submitted_at IS NULL')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Hasil CBT SPMB');

        $headers = [
            'No',
            'No. Pendaftaran',
            'Nama Calon Mahasiswa',
            'Asal Sekolah',
            'Program Studi',
            'Gelombang',
            'Jalur Penerimaan',
            'Kode Ujian',
            'Judul Ujian CBT',
            'Status Attempt',
            'Benar',
            'Salah',
            'Nilai Akhir',
            'Rekomendasi Hasil',
            'Ringkasan Kategori',
            'Waktu Submit',
            'Catatan Panitia',
        ];

        $sheet->fromArray($headers, null, 'A1');

        $rowNum = 2;
        $query->chunkById(500, function ($attempts) use ($sheet, &$rowNum): void {
            foreach ($attempts as $attempt) {
                $this->lengkapiJalurPenerimaan($attempt);
                $kategoriSummary = '';
                if (is_array($attempt->skor_per_kategori) && $attempt->skor_per_kategori !== []) {
                    $kategoriSummary = implode('; ', array_map(
                        fn ($kategori) => ($kategori['kategori_nama'] ?? 'Umum') . ': ' . ($kategori['persentase'] ?? 0) . '%',
                        $attempt->skor_per_kategori
                    ));
                }

                $values = [
                    $rowNum - 1,
                    $attempt->pendaftaran?->no_pendaftaran ?? '-',
                    $attempt->pendaftaran?->nama_lengkap ?? '-',
                    $attempt->pendaftaran?->asal_sekolah ?? '-',
                    $attempt->pendaftaran?->programStudi?->nama ?? '-',
                    $attempt->pendaftaran?->gelombangPenerimaan?->nama ?? '-',
                    $attempt->pendaftaran?->jalurMasuk?->nama ?? '-',
                    $attempt->ujian?->kode_ujian ?? '-',
                    $attempt->ujian?->judul ?? '-',
                    $attempt->status,
                    $attempt->jumlah_benar,
                    $attempt->jumlah_salah,
                    $attempt->nilai_akhir !== null ? (float) $attempt->nilai_akhir : '-',
                    $attempt->rekomendasi_hasil ?? '-',
                    $kategoriSummary ?: '-',
                    $attempt->submitted_at?->format('Y-m-d H:i:s') ?? '-',
                    $attempt->catatan_panitia ?? '-',
                ];
                $values = array_map(fn ($value) => $this->sanitizeSpreadsheetValue($value), $values);
                $sheet->fromArray($values, null, 'A' . $rowNum);
                $rowNum++;
            }
        });

        $isCsv = strtolower($format) === 'csv';
        $ext = $isCsv ? 'csv' : 'xlsx';
        $filename = 'rekap-cbt-spmb-' . date('Ymd-His') . '.' . $ext;
        $contentType = $isCsv
            ? 'text/csv; charset=UTF-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->streamDownload(function () use ($spreadsheet, $isCsv, $actorId, $filters, $format) {
            $writer = $isCsv ? new Csv($spreadsheet) : new Xlsx($spreadsheet);
            $writer->save('php://output');

            try {
                AuditLogService::record(
                    module: 'SPMB',
                    action: 'export',
                    tableName: 'spmb_cbt_attempt',
                    newValues: ['filters' => $filters, 'format' => $format],
                    actorId: $actorId
                );
            } catch (\Throwable $exception) {
                Log::warning('Gagal mencatat audit ekspor rekap CBT SPMB.', [
                    'actor_id' => $actorId,
                    'exception' => $exception,
                ]);
            } finally {
                $spreadsheet->disconnectWorksheets();
            }
        }, $filename, [
            'Content-Type' => $contentType,
        ]);
    }

    private function sanitizeSpreadsheetValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value) === 1 ? "'" . $value : $value;
    }

    private function buildFilteredQuery(array $filters): Builder
    {
        $query = CbtAttempt::query();

        if (! empty($filters['cbt_ujian_id'])) {
            $query->where('cbt_ujian_id', (int) $filters['cbt_ujian_id']);
        }

        if (! empty($filters['status_attempt'])) {
            $query->where('status', (string) $filters['status_attempt']);
        }

        if (! empty($filters['rekomendasi_hasil'])) {
            $query->where('rekomendasi_hasil', (string) $filters['rekomendasi_hasil']);
        }

        if (! empty($filters['gelombang_id'])) {
            $gelombangId = (int) $filters['gelombang_id'];
            $query->where(function ($q) use ($gelombangId) {
                $q->whereHas('pendaftaran', fn ($pq) => $pq->where('gelombang_id', $gelombangId))
                    ->orWhereHas('ujian', fn ($uq) => $uq->where('gelombang_id', $gelombangId));
            });
        }

        if (! empty($filters['jalur_masuk_id'])) {
            $jalurId = (int) $filters['jalur_masuk_id'];
            $query->where(function ($q) use ($jalurId) {
                $q->whereHas('pendaftaran', fn ($pq) => $pq->where('jalur_masuk_id', $jalurId))
                    ->orWhereHas('ujian', fn ($uq) => $uq->where('jalur_masuk_id', $jalurId));
            });
        }

        if (! empty($filters['program_studi_id'])) {
            $prodiId = (int) $filters['program_studi_id'];
            $query->whereHas('pendaftaran', fn ($pq) => $pq->where('program_studi_id', $prodiId));
        }

        if (! empty($filters['tahun_akademik_id'])) {
            $taId = (int) $filters['tahun_akademik_id'];
            $query->whereHas('ujian', fn ($uq) => $uq->where('tahun_akademik_id', $taId));
        }

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->whereHas('pendaftaran', function ($pq) use ($s) {
                $pq->where('nama_lengkap', 'like', "%{$s}%")
                    ->orWhere('no_pendaftaran', 'like', "%{$s}%")
                    ->orWhere('asal_sekolah', 'like', "%{$s}%");
            });
        }

        return $query;
    }
}
