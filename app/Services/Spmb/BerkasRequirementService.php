<?php

namespace App\Services\Spmb;

use App\Models\Spmb\BerkasRequirement;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BerkasRequirementService
{
    /**
     * Buat satu baris requirement per kombinasi jalur × label.
     *
     * @param  int[]  $jalurIds
     * @param  array<int, array{label: string, wajib: bool}>  $items
     * @return array{dibuat: array<int, BerkasRequirement>, dilewati: array<int, array<string, mixed>>}
     */
    public function createMany(array $jalurIds, array $items, bool $isActive, ?Request $request = null): array
    {
        $created = [];
        $skipped = [];

        DB::transaction(function () use ($jalurIds, $items, $isActive, &$created, &$skipped) {
            foreach ($jalurIds as $jalurId) {
                $existing = BerkasRequirement::withTrashed()
                    ->where('jalur_masuk_id', $jalurId)
                    ->get(['jenis_dokumen', 'deleted_at'])
                    ->keyBy('jenis_dokumen');

                $urutan = (int) (BerkasRequirement::where('jalur_masuk_id', $jalurId)->max('urutan') ?? 0);
                $seen = [];

                foreach ($items as $item) {
                    $label = trim($item['label']);
                    $slug = Str::slug($label);

                    if ($slug === '') {
                        $slug = 'dokumen';
                    }

                    $base = ['jalur_masuk_id' => $jalurId, 'label' => $label, 'jenis_dokumen' => $slug];

                    if (isset($seen[$slug])) {
                        $skipped[] = $base + ['alasan' => 'duplikat_input'];
                        continue;
                    }
                    $seen[$slug] = true;

                    if ($existing->has($slug)) {
                        $skipped[] = $base + [
                            'alasan' => $existing[$slug]->deleted_at ? 'terhapus' : 'sudah_ada',
                        ];
                        continue;
                    }

                    $created[] = BerkasRequirement::create($base + [
                        'wajib' => (bool) $item['wajib'],
                        'urutan' => ++$urutan,
                        'is_active' => $isActive,
                    ]);
                }
            }
        });

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'berkas_requirement_dibuat_massal',
                tableName: (new BerkasRequirement)->getTable(),
                newValues: [
                    'dibuat' => collect($created)->pluck('id')->all(),
                    'dilewati' => count($skipped),
                    'jalur_masuk_ids' => $jalurIds,
                ],
                request: $request,
            );
        } catch (Throwable $exception) {
            Log::warning('Gagal mencatat audit log berkas requirement massal: '.$exception->getMessage());
        }

        return ['dibuat' => $created, 'dilewati' => $skipped];
    }
}
