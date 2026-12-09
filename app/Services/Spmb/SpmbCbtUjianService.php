<?php

namespace App\Services\Spmb;

use App\Services\AuditLogService;
use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtPeserta;
use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\CbtUjianSoal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SpmbCbtUjianService
{
    public function __construct(private SpmbCbtRunnerService $runnerService) {}

    public const SORT_UJIAN = ['id', 'kode_ujian', 'judul', 'dibuka_at', 'ditutup_at', 'status', 'created_at'];

    public function listUjian(array $filters): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $sortBy = in_array($filters['sort_by'] ?? '', self::SORT_UJIAN, true) ? $filters['sort_by'] : 'id';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = CbtUjian::query()
            ->with([
                'gelombang:id,nama',
                'jalurMasuk:id,kode,nama',
                'programStudi:id,kode_prodi,nama',
                'tahunAkademik:id,kode,nama',
            ])
            ->withCount([
                'ujianSoal as soal_count' => fn ($q) => $q->where('is_active', true),
                'peserta as peserta_count',
                'attempts as attempts_count',
            ]);

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->where(function ($q) use ($s) {
                $q->where('judul', 'like', "%{$s}%")
                    ->orWhere('kode_ujian', 'like', "%{$s}%")
                    ->orWhere('kode_akses', 'like', "%{$s}%");
            });
        }

        foreach (['tahun_akademik_id'] as $col) {
            if (! empty($filters[$col])) {
                $query->where($col, (int) $filters[$col]);
            }
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    public function getUjianDetail(int $id): CbtUjian
    {
        return CbtUjian::query()
            ->with([
                'gelombang:id,nama',
                'jalurMasuk:id,kode,nama',
                'programStudi:id,kode_prodi,nama',
                'tahunAkademik:id,kode,nama',
                'batches:id,judul',
            ])
            ->withCount([
                'ujianSoal as soal_count' => fn ($q) => $q->where('is_active', true),
                'peserta as peserta_count',
                'attempts as attempts_count',
            ])
            ->findOrFail($id);
    }

    public function createUjian(array $data, int $userId): CbtUjian
    {
        $this->assertAmbangValid($data['nilai_ambang_lulus'] ?? null, $data['nilai_ambang_beasiswa'] ?? null);

        $kode = trim((string) ($data['kode_ujian'] ?? ''));
        if ($kode === '') {
            $kode = $this->generateKodeUjian();
        }

        $ujian = CbtUjian::create([
            'kode_ujian' => $kode,
            'judul' => $data['judul'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'tahun_akademik_id' => $data['tahun_akademik_id'] ?? null,
            'dibuka_at' => $data['dibuka_at'] ?? null,
            'ditutup_at' => $data['ditutup_at'] ?? null,
            'durasi_menit' => (int) ($data['durasi_menit'] ?? 60),
            'maks_percobaan' => (int) ($data['maks_percobaan'] ?? 1),
            'acak_soal' => (bool) ($data['acak_soal'] ?? true),
            'acak_opsi' => (bool) ($data['acak_opsi'] ?? true),
            'tampilkan_hasil_ke_peserta' => (bool) ($data['tampilkan_hasil_ke_peserta'] ?? false),
            'syarat_status_pendaftaran' => $data['syarat_status_pendaftaran'] ?? null,
            'wajib_lunas_pendaftaran' => (bool) ($data['wajib_lunas_pendaftaran'] ?? false),
            'nilai_ambang_lulus' => $data['nilai_ambang_lulus'] ?? null,
            'nilai_ambang_beasiswa' => $data['nilai_ambang_beasiswa'] ?? null,
            'status' => $data['status'] ?? CbtUjian::STATUS_DRAFT,
            'dibuat_oleh' => $userId,
        ]);

        return $this->getUjianDetail($ujian->id);
    }

    public function updateUjian(int $id, array $data): CbtUjian
    {
        $ujian = CbtUjian::findOrFail($id);

        $ambangLulus = array_key_exists('nilai_ambang_lulus', $data)
            ? $data['nilai_ambang_lulus']
            : $ujian->nilai_ambang_lulus;
        $ambangBeasiswa = array_key_exists('nilai_ambang_beasiswa', $data)
            ? $data['nilai_ambang_beasiswa']
            : $ujian->nilai_ambang_beasiswa;
        $this->assertAmbangValid($ambangLulus, $ambangBeasiswa);

        $ujian->fill($data);
        $ujian->save();

        return $this->getUjianDetail($ujian->id);
    }

    public function deleteUjian(int $id): void
    {
        $ujian = CbtUjian::findOrFail($id);
        $ujian->delete();
    }

    /**
     * @return Collection<int, CbtUjianSoal>
     */
    public function listUjianSoal(int $ujianId): Collection
    {
        CbtUjian::findOrFail($ujianId);

        return CbtUjianSoal::query()
            ->where('cbt_ujian_id', $ujianId)
            ->with([
                'soal.kategori:id,kode,nama',
                'soal.opsi',
            ])
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<int, array{cbt_soal_id:int, urutan?:int, bobot_override?:float|null, is_active?:bool}>  $items
     * @return Collection<int, CbtUjianSoal>
     */
    public function syncUjianSoal(int $ujianId, array $items): Collection
    {
        CbtUjian::findOrFail($ujianId);

        DB::transaction(function () use ($ujianId, $items) {
            $normalized = [];
            foreach (array_values($items) as $idx => $item) {
                $soalId = (int) $item['cbt_soal_id'];
                $normalized[$soalId] = [
                    'urutan' => isset($item['urutan']) ? (int) $item['urutan'] : ($idx + 1),
                    'bobot_override' => array_key_exists('bobot_override', $item) && $item['bobot_override'] !== null && $item['bobot_override'] !== ''
                        ? (float) $item['bobot_override']
                        : null,
                    'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                ];
            }

            $this->pastikanKomposisiBolehDiubah($ujianId, $normalized);

            $keepIds = array_keys($normalized);
            if ($keepIds === []) {
                CbtUjianSoal::where('cbt_ujian_id', $ujianId)
                    ->get()
                    ->each(fn (CbtUjianSoal $item) => $item->delete());

                return;
            }

            CbtUjianSoal::where('cbt_ujian_id', $ujianId)
                ->whereNotIn('cbt_soal_id', $keepIds)
                ->get()
                ->each(fn (CbtUjianSoal $item) => $item->delete());

            foreach ($normalized as $soalId => $attrs) {
                CbtUjianSoal::updateOrCreate(
                    ['cbt_ujian_id' => $ujianId, 'cbt_soal_id' => $soalId],
                    $attrs
                );
            }
        });

        return $this->listUjianSoal($ujianId);
    }

    /**
     * Setelah ada peserta mengerjakan, daftar soal aktif dan bobotnya dikunci.
     *
     * @param  array<int, array{urutan:int, bobot_override:float|null, is_active:bool}>  $normalized
     */
    private function pastikanKomposisiBolehDiubah(int $ujianId, array $normalized): void
    {
        if (! CbtAttempt::where('cbt_ujian_id', $ujianId)->exists()) {
            return;
        }

        $lama = CbtUjianSoal::where('cbt_ujian_id', $ujianId)
            ->where('is_active', true)
            ->get()
            ->mapWithKeys(fn (CbtUjianSoal $item) => [
                (int) $item->cbt_soal_id => $item->bobot_override !== null ? (float) $item->bobot_override : null,
            ])
            ->all();
        $baru = array_map(
            fn (array $item) => $item['bobot_override'],
            array_filter($normalized, fn (array $item) => $item['is_active'])
        );
        ksort($lama);
        ksort($baru);

        if ($lama !== $baru) {
            throw ValidationException::withMessages([
                'items' => ['Periode ini sudah dikerjakan peserta, sehingga daftar soal aktif dan bobot tidak dapat diubah.'],
            ]);
        }
    }

    /** Menganulir soal pada satu periode lalu menilai ulang sesi yang sudah selesai. */
    public function anulirSoal(int $ujianId, int $ujianSoalId, string $alasan, int $userId): int
    {
        $item = CbtUjianSoal::where('cbt_ujian_id', $ujianId)
            ->where('is_active', true)
            ->findOrFail($ujianSoalId);

        if ($item->dianulir_at !== null) {
            throw ValidationException::withMessages([
                'soal' => ['Soal ini sudah dianulir.'],
            ]);
        }

        $oldValues = $item->getOriginal();

        $jumlah = DB::transaction(function () use ($item, $ujianId, $alasan, $userId) {
            $item->update([
                'dianulir_at' => now(),
                'alasan_anulir' => $alasan,
                'dianulir_oleh' => $userId,
            ]);

            $jumlah = 0;
            CbtAttempt::with(['ujian', 'pendaftaran'])
                ->where('cbt_ujian_id', $ujianId)
                ->where('status', '!=', CbtAttempt::STATUS_BERLANGSUNG)
                ->chunkById(100, function ($attempts) use (&$jumlah) {
                    foreach ($attempts as $attempt) {
                        $this->runnerService->nilaiUlang($attempt);
                        $jumlah++;
                    }
                });

            return $jumlah;
        });

        $newValues = $item->getChanges();

        try {
            AuditLogService::record(
                module: 'spmb',
                action: 'update',
                tableName: 'spmb_cbt_ujian_soal',
                recordId: $item->id,
                oldValues: $oldValues,
                newValues: $newValues,
                actorId: $userId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log anulir soal CBT.', [
                'ujian_soal_id' => $item->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $jumlah;
    }

    public function listPeserta(int $ujianId, array $filters): LengthAwarePaginator
    {
        CbtUjian::findOrFail($ujianId);
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));

        $query = CbtPeserta::query()
            ->where('cbt_ujian_id', $ujianId)
            ->with([
                'pendaftaran:id,no_pendaftaran,nama_lengkap,status,status_pembayaran,asal_sekolah,program_studi_id,gelombang_id,jalur_masuk_id',
                'pendaftaran.programStudi:id,nama',
                'pendaftaran.gelombangPenerimaan:id,nama',
            ]);

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->whereHas('pendaftaran', function ($pq) use ($s) {
                $pq->where('nama_lengkap', 'like', "%{$s}%")
                    ->orWhere('no_pendaftaran', 'like', "%{$s}%");
            });
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    private function assertAmbangValid($lulus, $beasiswa): void
    {
        if ($lulus !== null && $lulus !== '' && $beasiswa !== null && $beasiswa !== '') {
            if ((float) $beasiswa < (float) $lulus) {
                throw ValidationException::withMessages([
                    'nilai_ambang_beasiswa' => ['Ambang batas beasiswa tidak boleh lebih kecil dari ambang batas lulus standar.'],
                ]);
            }
        }
    }

    private function generateKodeUjian(): string
    {
        $prefix = 'CBT-'.date('Ym').'-';
        do {
            $kode = $prefix.strtoupper(Str::random(4));
        } while (CbtUjian::withTrashed()->where('kode_ujian', $kode)->exists());

        return $kode;
    }
}
