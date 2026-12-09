<?php

namespace App\Services\Spmb;

use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtBatch;
use App\Models\Spmb\CbtJawaban;
use App\Models\Spmb\CbtSoal;
use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\CbtUjianSoal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpmbCbtBatchService
{
    public const SORT = ['id', 'judul', 'is_active', 'created_at', 'soal_count'];

    public function __construct(
        private SpmbCbtSoalService $soalService,
        private SpmbCbtUjianService $ujianService,
    ) {}

    public function list(array $filters): LengthAwarePaginator
    {
        $query = CbtBatch::query()
            ->withCount(['soal', 'ujian'])
            ->withSum('soal as total_bobot', 'bobot');

        if (! empty($filters['search'])) {
            $query->where('judul', 'like', '%'.trim((string) $filters['search']).'%');
        }
        $aktif = filter_var($filters['is_active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (($filters['is_active'] ?? '') !== '' && $aktif !== null) {
            $query->where('is_active', $aktif);
        }

        $sortBy = in_array($filters['sort_by'] ?? '', self::SORT, true) ? $filters['sort_by'] : 'id';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)
            ->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 15))));
    }

    public function detail(int $id): CbtBatch
    {
        $batch = CbtBatch::with(['soal.opsi', 'soal.kategori:id,kode,nama'])->findOrFail($id);
        $batch->setAttribute('terkunci', $this->terkunci($batch));

        return $batch;
    }

    /**
     * Menyimpan batch beserta seluruh soalnya; satu soal tidak valid membatalkan semuanya.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?int $id, array $data, int $userId): CbtBatch
    {
        $batchId = DB::transaction(function () use ($id, $data, $userId): int {
            $batch = $id ? CbtBatch::lockForUpdate()->findOrFail($id) : new CbtBatch(['dibuat_oleh' => $userId]);
            $terkunci = $id && $this->terkunci($batch);

            $batch->fill([
                'judul' => trim((string) $data['judul']),
                'deskripsi' => $data['deskripsi'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ])->save();

            $items = array_values($data['soal']);
            $lama = $batch->soal()->get()->keyBy('id');
            $dikirim = array_values(array_filter(array_map(fn (array $item) => (int) ($item['id'] ?? 0), $items)));

            if (array_diff($dikirim, $lama->keys()->all()) !== []) {
                throw ValidationException::withMessages(['soal' => ['Terdapat soal yang bukan milik batch ini.']]);
            }

            $dibuang = $lama->except($dikirim);
            if ($terkunci && (count($dikirim) !== count($items) || $dibuang->isNotEmpty())) {
                throw ValidationException::withMessages([
                    'soal' => ['Batch ini sudah dikerjakan peserta, sehingga soal tidak dapat ditambah atau dihapus.'],
                ]);
            }

            $dibuang->each(function (CbtSoal $soal) {
                CbtUjianSoal::where('cbt_soal_id', $soal->id)->get()->each->delete();
                $soal->delete();
            });

            foreach ($items as $index => $item) {
                try {
                    $soal = ! empty($item['id'])
                        ? $this->soalService->updateSoal((int) $item['id'], $item)
                        : $this->soalService->createSoal($item, $userId);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        "soal.{$index}" => ['Soal '.($index + 1).': '.collect($e->errors())->flatten()->first()],
                    ]);
                }

                CbtSoal::whereKey($soal->id)->update(['batch_id' => $batch->id, 'urutan' => $index + 1]);
            }

            $batch->ujian()->get()->each(fn (CbtUjian $ujian) => $this->salinSoalKeUjian($ujian));

            return $batch->id;
        });

        return $this->detail($batchId);
    }

    public function delete(int $id): void
    {
        $batch = CbtBatch::findOrFail($id);

        if ($batch->ujian()->exists() || $this->terkunci($batch)) {
            throw ValidationException::withMessages([
                'batch' => ['Batch masih dipakai periode ujian. Lepaskan dari periode atau nonaktifkan batch ini.'],
            ]);
        }

        DB::transaction(function () use ($batch) {
            $batch->soal()->get()->each(function (CbtSoal $soal) {
                CbtUjianSoal::where('cbt_soal_id', $soal->id)->get()->each->delete();
                $soal->delete();
            });
            $batch->delete();
        });
    }

    /**
     * @param  array<int, int>  $batchIds
     */
    public function pilihUntukUjian(int $ujianId, array $batchIds): CbtUjian
    {
        $ujian = CbtUjian::findOrFail($ujianId);
        $batchIds = array_values(array_unique(array_map('intval', $batchIds)));

        DB::transaction(function () use ($ujian, $batchIds) {
            $pivot = [];
            foreach ($batchIds as $index => $batchId) {
                $pivot[$batchId] = ['urutan' => $index + 1];
            }
            $ujian->batches()->sync($pivot);
            // Ditolak oleh penguncian komposisi bila periode sudah dikerjakan.
            $this->salinSoalKeUjian($ujian);
        });

        return $this->ujianService->getUjianDetail($ujian->id);
    }

    private function salinSoalKeUjian(CbtUjian $ujian): void
    {
        $items = [];
        foreach ($ujian->batches()->with('soal')->get() as $batch) {
            foreach ($batch->soal as $soal) {
                $items[] = ['cbt_soal_id' => $soal->id, 'urutan' => count($items) + 1, 'is_active' => true];
            }
        }

        $this->ujianService->syncUjianSoal($ujian->id, $items);
    }

    private function terkunci(CbtBatch $batch): bool
    {
        $soalIds = $batch->soal()->pluck('id');

        return CbtJawaban::whereIn('cbt_soal_id', $soalIds)->exists()
            || CbtAttempt::whereIn(
                'cbt_ujian_id',
                CbtUjianSoal::whereIn('cbt_soal_id', $soalIds)->where('is_active', true)->select('cbt_ujian_id')
            )->exists();
    }
}
