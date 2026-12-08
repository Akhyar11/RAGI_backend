<?php

namespace App\Services\Spmb;

use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtPeserta;
use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\CbtUjianSoal;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SpmbCbtUjianService
{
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
                    ->orWhere('kode_ujian', 'like', "%{$s}%");
            });
        }

        foreach (['gelombang_id', 'jalur_masuk_id', 'program_studi_id', 'tahun_akademik_id'] as $col) {
            if (! empty($filters[$col])) {
                $query->where($col, (int) $filters[$col]);
            }
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['mode_peserta'])) {
            $query->where('mode_peserta', (string) $filters['mode_peserta']);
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
            'gelombang_id' => $data['gelombang_id'] ?? null,
            'jalur_masuk_id' => $data['jalur_masuk_id'] ?? null,
            'program_studi_id' => $data['program_studi_id'] ?? null,
            'tahun_akademik_id' => $data['tahun_akademik_id'] ?? null,
            'dibuka_at' => $data['dibuka_at'] ?? null,
            'ditutup_at' => $data['ditutup_at'] ?? null,
            'durasi_menit' => (int) ($data['durasi_menit'] ?? 60),
            'maks_percobaan' => (int) ($data['maks_percobaan'] ?? 1),
            'acak_soal' => (bool) ($data['acak_soal'] ?? true),
            'acak_opsi' => (bool) ($data['acak_opsi'] ?? true),
            'tampilkan_hasil_ke_peserta' => (bool) ($data['tampilkan_hasil_ke_peserta'] ?? false),
            'mode_peserta' => $data['mode_peserta'] ?? CbtUjian::MODE_SEMUA_PENDAFTAR,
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

    public function listCalonPeserta(int $ujianId, array $filters): LengthAwarePaginator
    {
        $ujian = CbtUjian::findOrFail($ujianId);
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $sortBy = in_array($filters['sort_by'] ?? '', ['no_pendaftaran', 'nama_lengkap', 'status', 'created_at'], true)
            ? $filters['sort_by']
            : 'nama_lengkap';
        $sortOrder = ($filters['sort_order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query = $this->calonPesertaQuery($ujian);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('no_pendaftaran', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('has_attempt', $filters) && $filters['has_attempt'] !== null && $filters['has_attempt'] !== '') {
            $hasAttempt = filter_var($filters['has_attempt'], FILTER_VALIDATE_BOOLEAN);
            $query->{$hasAttempt ? 'whereHas' : 'whereDoesntHave'}('cbtAttempts');
        }

        if (array_key_exists('is_invited', $filters) && $filters['is_invited'] !== null && $filters['is_invited'] !== '') {
            $isInvited = filter_var($filters['is_invited'], FILTER_VALIDATE_BOOLEAN);
            $query->{$isInvited ? 'whereHas' : 'whereDoesntHave'}(
                'cbtUndangan',
                fn (Builder $builder) => $builder->where('cbt_ujian_id', $ujian->id)
            );
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }
        if (! empty($filters['gelombang_id'])) {
            $query->where('gelombang_id', (int) $filters['gelombang_id']);
        }
        if (! empty($filters['program_studi_id'])) {
            $programStudiId = (int) $filters['program_studi_id'];
            $query->where(function (Builder $builder) use ($programStudiId) {
                $builder->where('program_studi_id', $programStudiId)
                    ->orWhere('program_studi_pilihan2_id', $programStudiId);
            });
        }

        $paginator = $query->orderBy($sortBy, $sortOrder)
            ->orderBy('id')
            ->paginate($perPage);

        $paginator->getCollection()->each(fn (PendaftaranCalonMhs $pendaftaran) => $pendaftaran->setAppends([]));

        return $paginator;
    }

    /**
     * @param  array<int, int>  $pendaftaranIds
     */
    public function assignPeserta(int $ujianId, array $pendaftaranIds, ?string $catatan, int $userId): int
    {
        $ujian = CbtUjian::findOrFail($ujianId);
        $uniqueIds = array_values(array_unique(array_map('intval', $pendaftaranIds)));

        $validIds = $this->calonPesertaQuery($ujian)
            ->whereIn('id', $uniqueIds)
            ->pluck('id');

        if ($validIds->count() !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'pendaftaran_ids' => ['Pendaftar yang dipilih harus sesuai dengan gelombang, jalur, dan program studi periode CBT.'],
            ]);
        }

        $attached = 0;
        DB::transaction(function () use ($ujianId, $validIds, $catatan, $userId, &$attached) {
            foreach ($validIds as $pendaftaranId) {
                $record = CbtPeserta::updateOrCreate(
                    ['cbt_ujian_id' => $ujianId, 'pendaftaran_id' => $pendaftaranId],
                    [
                        'status_undangan' => CbtPeserta::STATUS_DIUNDANG,
                        'catatan' => $catatan,
                        'ditugaskan_oleh' => $userId,
                    ]
                );
                if ($record->wasRecentlyCreated) {
                    $attached++;
                }
            }
        });

        return $attached;
    }

    private function calonPesertaQuery(CbtUjian $ujian): Builder
    {
        $query = PendaftaranCalonMhs::query()
            ->select([
                'id',
                'no_pendaftaran',
                'nama_lengkap',
                'status',
                'status_pembayaran',
                'asal_sekolah',
                'gelombang_id',
                'jalur_masuk_id',
                'program_studi_id',
                'program_studi_pilihan2_id',
                'created_at',
            ])
            ->with([
                'programStudi:id,kode_prodi,nama',
                'gelombangPenerimaan:id,nama,jalur_masuk_id',
                'jalurMasuk:id,kode,nama',
            ])
            ->withExists([
                'cbtAttempts as has_attempt',
                'cbtUndangan as is_invited' => fn (Builder $builder) => $builder
                    ->where('cbt_ujian_id', $ujian->id),
            ]);

        if ($ujian->gelombang_id !== null) {
            $query->where('gelombang_id', $ujian->gelombang_id);
        }

        if ($ujian->jalur_masuk_id !== null) {
            $jalurMasukId = (int) $ujian->jalur_masuk_id;
            $query->where(function (Builder $builder) use ($jalurMasukId) {
                $builder->where('jalur_masuk_id', $jalurMasukId)
                    ->orWhere(function (Builder $builder) use ($jalurMasukId) {
                        $builder->whereNull('jalur_masuk_id')
                            ->whereHas('gelombangPenerimaan', function (Builder $gelombang) use ($jalurMasukId) {
                                $gelombang->where(function (Builder $scope) use ($jalurMasukId) {
                                    $scope->where(function (Builder $legacy) use ($jalurMasukId) {
                                        $legacy->whereDoesntHave('daftarJalur')
                                            ->where('jalur_masuk_id', $jalurMasukId);
                                    })->orWhere(function (Builder $mapped) use ($jalurMasukId) {
                                        $mapped->has('daftarJalur', '=', 1)
                                            ->whereHas('daftarJalur', fn (Builder $jalur) => $jalur->whereKey($jalurMasukId));
                                    });
                                });
                            });
                    });
            });
        }

        if ($ujian->program_studi_id !== null) {
            $query->where(function (Builder $builder) use ($ujian) {
                $builder->where('program_studi_id', $ujian->program_studi_id)
                    ->orWhere('program_studi_pilihan2_id', $ujian->program_studi_id);
            });
        }

        return $query;
    }

    public function removePeserta(int $ujianId, int $pendaftaranId): void
    {
        $row = CbtPeserta::where('cbt_ujian_id', $ujianId)
            ->where('pendaftaran_id', $pendaftaranId)
            ->firstOrFail();

        $row->delete();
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
