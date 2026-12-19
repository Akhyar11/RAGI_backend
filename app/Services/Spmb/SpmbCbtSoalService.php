<?php

namespace App\Services\Spmb;

use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtJawaban;
use App\Models\Spmb\CbtKategori;
use App\Models\Spmb\CbtSoal;
use App\Models\Spmb\CbtSoalOpsi;
use App\Models\Spmb\CbtUjianSoal;
use App\Services\Storage\FileStorageService;
use App\Support\RichTextSanitizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpmbCbtSoalService
{
    public const SORT_KATEGORI = ['id', 'kode', 'nama', 'is_active', 'created_at'];

    public const GAMBAR_URL_MENIT = 240;

    public const SORT_SOAL = ['id', 'bobot', 'tipe_soal', 'tingkat_kesulitan', 'is_active', 'created_at'];

    public const STATUS_PERIODE_AKTIF = 'aktif';

    public const STATUS_PERIODE_PAUSE = 'pause';

    public const STATUS_PERIODE_BELUM_DIPILIH = 'belum_dipilih';

    public const STATUS_PERIODE = [
        self::STATUS_PERIODE_AKTIF,
        self::STATUS_PERIODE_PAUSE,
        self::STATUS_PERIODE_BELUM_DIPILIH,
    ];

    public function __construct(private FileStorageService $fileStorage) {}

    public function listKategori(array $filters): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $sortBy = in_array($filters['sort_by'] ?? '', self::SORT_KATEGORI, true) ? $filters['sort_by'] : 'nama';
        $sortOrder = ($filters['sort_order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query = CbtKategori::withCount('soal');

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->where(function ($q) use ($s) {
                $q->where('nama', 'like', "%{$s}%")
                    ->orWhere('kode', 'like', "%{$s}%");
            });
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $parsed = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $query->where('is_active', $parsed);
            }
        }

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    public function getSoal(int $id): CbtSoal
    {
        return $this->appendImageUrls(
            CbtSoal::with(['kategori', 'opsi', 'pembuat:id,name,username,email'])->findOrFail($id)
        );
    }

    public function createKategori(array $data): CbtKategori
    {
        $nama = trim((string) $data['nama']);
        $dup = CbtKategori::whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->exists();
        if ($dup) {
            throw ValidationException::withMessages([
                'nama' => ['Nama kategori soal CBT sudah ada.'],
            ]);
        }

        return CbtKategori::create([
            'kode' => ! empty($data['kode']) ? trim((string) $data['kode']) : null,
            'nama' => $nama,
            'deskripsi' => $data['deskripsi'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function updateKategori(int $id, array $data): CbtKategori
    {
        $kategori = CbtKategori::findOrFail($id);
        $nama = isset($data['nama']) ? trim((string) $data['nama']) : $kategori->nama;

        $dup = CbtKategori::where('id', '!=', $id)
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->exists();
        if ($dup) {
            throw ValidationException::withMessages([
                'nama' => ['Nama kategori soal CBT sudah ada.'],
            ]);
        }

        $kategori->update([
            'kode' => array_key_exists('kode', $data) ? ($data['kode'] ? trim((string) $data['kode']) : null) : $kategori->kode,
            'nama' => $nama,
            'deskripsi' => array_key_exists('deskripsi', $data) ? $data['deskripsi'] : $kategori->deskripsi,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $kategori->is_active,
        ]);

        return $kategori->fresh()->loadCount('soal');
    }

    public function deleteKategori(int $id): void
    {
        $kategori = CbtKategori::findOrFail($id);

        if ($kategori->soal()->exists()) {
            throw ValidationException::withMessages([
                'kategori' => ['Kategori masih dipakai oleh soal. Nonaktifkan kategori ini atau pindahkan soalnya terlebih dahulu.'],
            ]);
        }

        $kategori->delete();
    }

    public function listSoal(array $filters): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $sortBy = in_array($filters['sort_by'] ?? '', self::SORT_SOAL, true) ? $filters['sort_by'] : 'id';
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = CbtSoal::with(['kategori', 'opsi', 'pembuat:id,name,username,email'])
            ->withCount('ujianSoal');

        if (! empty($filters['kategori_id'])) {
            $query->where('kategori_id', (int) $filters['kategori_id']);
        }
        if (! empty($filters['tipe_soal'])) {
            $query->where('tipe_soal', (string) $filters['tipe_soal']);
        }
        if (! empty($filters['tingkat_kesulitan'])) {
            $query->where('tingkat_kesulitan', (string) $filters['tingkat_kesulitan']);
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $parsed = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $query->where('is_active', $parsed);
            }
        }
        $ujianId = (int) ($filters['cbt_ujian_id'] ?? 0);
        $statusPeriode = $filters['status_periode'] ?? '';
        if ($ujianId > 0 && in_array($statusPeriode, self::STATUS_PERIODE, true)) {
            if ($statusPeriode === self::STATUS_PERIODE_BELUM_DIPILIH) {
                $query->whereDoesntHave(
                    'ujianSoal',
                    fn ($builder) => $builder->where('cbt_ujian_id', $ujianId)
                );
            } else {
                $query->whereHas('ujianSoal', function ($builder) use ($ujianId, $statusPeriode) {
                    $builder->where('cbt_ujian_id', $ujianId)
                        ->where('is_active', $statusPeriode === self::STATUS_PERIODE_AKTIF);
                });
            }
        }
        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->where(function ($q) use ($s) {
                $q->where('pertanyaan', 'like', "%{$s}%")
                    ->orWhere('kunci_jawaban', 'like', "%{$s}%")
                    ->orWhereHas('opsi', fn ($o) => $o->where('teks', 'like', "%{$s}%"));
            });
        }

        $paginator = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
        $paginator->getCollection()->each(fn (CbtSoal $soal) => $this->appendImageUrls($soal));

        return $paginator;
    }

    /**
     * Simpan gambar soal/opsi ke disk privat di bawah `spmb/cbt/` (nama UUID); akses hanya lewat signed URL.
     *
     * @return array{path: string, url: string|null}
     */
    public function unggahGambar(\Illuminate\Http\UploadedFile $file): array
    {
        // Materi ujian bersifat rahasia: disimpan di disk privat dan hanya dibuka lewat URL bertanda tangan.
        $path = $this->fileStorage->store($file, 'spmb/cbt', private: true);

        return ['path' => $path, 'url' => $this->gambarUrl($path)];
    }

    /**
     * URL bertanda tangan gambar soal/opsi. Berlaku GAMBAR_URL_MENIT agar tidak kedaluwarsa di tengah
     * ujian (bawaan 15 menit terlalu singkat); URL baru dibuat setiap soal dimuat.
     */
    public function gambarUrl(?string $path): ?string
    {
        return $path ? $this->fileStorage->signedUrl($path, self::GAMBAR_URL_MENIT) : null;
    }

    public function createSoal(array $data, int $userId): CbtSoal
    {
        if (trim(strip_tags((string) ($data['pertanyaan'] ?? ''))) === '') {
            throw ValidationException::withMessages([
                'pertanyaan' => ['Pertanyaan soal tidak boleh kosong.'],
            ]);
        }

        $soal = DB::transaction(function () use ($data, $userId): CbtSoal {
            $soal = CbtSoal::create([
                'kategori_id' => $data['kategori_id'] ?? null,
                'tipe_soal' => $data['tipe_soal'],
                'tingkat_kesulitan' => $data['tingkat_kesulitan'] ?? CbtSoal::TINGKAT_SEDANG,
                'bobot' => $data['bobot'] ?? 10,
                'pertanyaan' => RichTextSanitizer::clean($data['pertanyaan']),
                'gambar_path' => $data['gambar_path'] ?? null,
                'kunci_jawaban' => $data['tipe_soal'] === CbtSoal::TIPE_PILIHAN_GANDA ? null : ($data['kunci_jawaban'] ?? null),
                'pembahasan' => $data['pembahasan'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'dibuat_oleh' => $userId,
            ]);

            if ($soal->tipe_soal === CbtSoal::TIPE_PILIHAN_GANDA && ! empty($data['opsi']) && is_array($data['opsi'])) {
                $this->syncOpsiBatch($soal, $data['opsi']);
            }

            return $soal->load(['kategori', 'opsi', 'pembuat:id,name,username,email']);
        });

        return $this->appendImageUrls($soal);
    }

    public function updateSoal(int $id, array $data): CbtSoal
    {
        $soal = CbtSoal::findOrFail($id);

        if (array_key_exists('pertanyaan', $data) && trim(strip_tags((string) $data['pertanyaan'])) === '') {
            throw ValidationException::withMessages([
                'pertanyaan' => ['Pertanyaan soal tidak boleh kosong.'],
            ]);
        }

        $sudahDikerjakan = $this->sudahDikerjakan($soal->id);
        if ($sudahDikerjakan) {
            $this->pastikanPenilaianTidakBerubah($soal, $data);
        }
        $bobotBerubah = array_key_exists('bobot', $data) && (float) $data['bobot'] !== (float) $soal->bobot;

        $soal = DB::transaction(function () use ($soal, $data): CbtSoal {
            $payload = [];
            foreach (['kategori_id', 'tipe_soal', 'tingkat_kesulitan', 'bobot', 'pertanyaan', 'gambar_path', 'kunci_jawaban', 'pembahasan', 'is_active'] as $field) {
                if (array_key_exists($field, $data)) {
                    $payload[$field] = $field === 'pertanyaan'
                        ? RichTextSanitizer::clean((string) $data[$field])
                        : $data[$field];
                }
            }
            if (($payload['tipe_soal'] ?? $soal->tipe_soal) === CbtSoal::TIPE_PILIHAN_GANDA) {
                $payload['kunci_jawaban'] = null;
            }

            $soal->update($payload);

            if ($soal->tipe_soal === CbtSoal::TIPE_PILIHAN_GANDA && isset($data['opsi']) && is_array($data['opsi'])) {
                $this->syncOpsiBatch($soal, $data['opsi']);
            }

            return $soal->fresh()->load(['kategori', 'opsi', 'pembuat:id,name,username,email']);
        });

        // Bobot boleh diubah kapan pun; nilai peserta yang sudah selesai disesuaikan agar rekap konsisten.
        if ($bobotBerubah && $sudahDikerjakan) {
            $this->nilaiUlangAttemptTerdampak($soal->id);
        }

        return $this->appendImageUrls($soal);
    }

    /** Menilai ulang sesi selesai pada periode yang memakai bobot dasar soal ini (tanpa bobot_override). */
    private function nilaiUlangAttemptTerdampak(int $soalId): void
    {
        $ujianIds = CbtUjianSoal::where('cbt_soal_id', $soalId)
            ->where('is_active', true)
            ->whereNull('bobot_override')
            ->pluck('cbt_ujian_id');
        if ($ujianIds->isEmpty()) {
            return;
        }

        $runner = app(SpmbCbtRunnerService::class);
        CbtAttempt::with(['ujian', 'pendaftaran'])
            ->whereIn('cbt_ujian_id', $ujianIds)
            ->where('status', '!=', CbtAttempt::STATUS_BERLANGSUNG)
            ->chunkById(100, function ($attempts) use ($runner) {
                foreach ($attempts as $attempt) {
                    $runner->nilaiUlang($attempt);
                }
            });
    }

    public function deleteSoal(int $id): void
    {
        $soal = CbtSoal::findOrFail($id);

        if (CbtUjianSoal::where('cbt_soal_id', $soal->id)->exists()) {
            throw ValidationException::withMessages([
                'soal' => ['Soal sedang dipakai pada periode ujian CBT — lepas dari periode ujian terlebih dahulu sebelum menghapus.'],
            ]);
        }

        $soal->delete();
    }

    public function addOpsi(int $soalId, array $data): CbtSoalOpsi
    {
        $soal = CbtSoal::findOrFail($soalId);
        $this->tolakJikaSudahDikerjakan($soal->id);

        $opsi = DB::transaction(function () use ($soal, $data): CbtSoalOpsi {
            if (! empty($data['is_benar'])) {
                CbtSoalOpsi::where('cbt_soal_id', $soal->id)
                    ->where('is_benar', true)
                    ->get()
                    ->each(fn (CbtSoalOpsi $item) => $item->update(['is_benar' => false]));
            }

            $urutan = $data['urutan'] ?? ((int) CbtSoalOpsi::where('cbt_soal_id', $soal->id)->max('urutan') + 1);

            return CbtSoalOpsi::create([
                'cbt_soal_id' => $soal->id,
                'teks' => RichTextSanitizer::cleanInline((string) ($data['teks'] ?? '')),
                'gambar_path' => $data['gambar_path'] ?? null,
                'is_benar' => (bool) ($data['is_benar'] ?? false),
                'urutan' => $urutan,
            ]);
        });

        return $this->appendOptionImageUrl($opsi);
    }

    public function updateOpsi(int $soalId, int $opsiId, array $data): CbtSoalOpsi
    {
        $opsi = CbtSoalOpsi::where('cbt_soal_id', $soalId)->findOrFail($opsiId);

        if ((array_key_exists('is_benar', $data) && (bool) $data['is_benar'] !== (bool) $opsi->is_benar)
            || (isset($data['urutan']) && (int) $data['urutan'] !== (int) $opsi->urutan)) {
            $this->tolakJikaSudahDikerjakan($soalId);
        }

        return DB::transaction(function () use ($opsi, $soalId, $data): CbtSoalOpsi {
            if (! empty($data['is_benar'])) {
                CbtSoalOpsi::where('cbt_soal_id', $soalId)
                    ->where('id', '!=', $opsi->id)
                    ->where('is_benar', true)
                    ->get()
                    ->each(fn (CbtSoalOpsi $item) => $item->update(['is_benar' => false]));
            }

            $opsi->update([
                'teks' => array_key_exists('teks', $data) ? RichTextSanitizer::cleanInline((string) $data['teks']) : $opsi->teks,
                'gambar_path' => array_key_exists('gambar_path', $data) ? $data['gambar_path'] : $opsi->gambar_path,
                'is_benar' => array_key_exists('is_benar', $data) ? (bool) $data['is_benar'] : $opsi->is_benar,
                'urutan' => $data['urutan'] ?? $opsi->urutan,
            ]);

            return $this->appendOptionImageUrl($opsi->fresh());
        });
    }

    public function deleteOpsi(int $soalId, int $opsiId): void
    {
        $opsi = CbtSoalOpsi::where('cbt_soal_id', $soalId)->findOrFail($opsiId);
        $this->tolakJikaSudahDikerjakan($soalId);
        $opsi->delete();
    }

    /**
     * Menyamakan opsi dengan $opsiRows berdasarkan posisi. Opsi lama diperbarui di tempat
     * agar ID-nya tetap, sehingga jawaban peserta yang merujuk opsi tidak terputus.
     *
     * @param  array<int, array<string, mixed>>  $opsiRows
     */
    protected function syncOpsiBatch(CbtSoal $soal, array $opsiRows): void
    {
        $existing = $soal->opsi()->get()->values();
        $hasMarkedCorrect = false;

        foreach (array_values($opsiRows) as $index => $row) {
            $isBenar = (bool) ($row['is_benar'] ?? false) && ! $hasMarkedCorrect;
            $hasMarkedCorrect = $hasMarkedCorrect || $isBenar;

            $current = $existing->get($index);
            $attributes = [
                'teks' => RichTextSanitizer::cleanInline((string) ($row['teks'] ?? '')),
                'gambar_path' => array_key_exists('gambar_path', $row) ? $row['gambar_path'] : $current?->gambar_path,
                'is_benar' => $isBenar,
                'urutan' => (int) ($row['urutan'] ?? ($index + 1)),
            ];

            // Setelah disaring, opsi harus tetap punya isi: teks nyata atau gambar.
            if (trim(strip_tags($attributes['teks'])) === '' && empty($attributes['gambar_path'])) {
                throw ValidationException::withMessages([
                    'opsi' => ['Opsi '.($index + 1).' kosong: isi teks atau unggah gambar.'],
                ]);
            }

            $current
                ? $current->update($attributes)
                : CbtSoalOpsi::create($attributes + ['cbt_soal_id' => $soal->id]);
        }

        $existing->slice(count($opsiRows))->each(fn (CbtSoalOpsi $opsi) => $opsi->delete());
    }

    private function sudahDikerjakan(int $soalId): bool
    {
        return CbtJawaban::where('cbt_soal_id', $soalId)->exists()
            || CbtAttempt::whereIn(
                'cbt_ujian_id',
                CbtUjianSoal::where('cbt_soal_id', $soalId)->where('is_active', true)->select('cbt_ujian_id')
            )->exists();
    }

    private function tolakJikaSudahDikerjakan(int $soalId): void
    {
        if ($this->sudahDikerjakan($soalId)) {
            throw ValidationException::withMessages([
                'opsi' => ['Soal sudah dikerjakan peserta, sehingga opsi dan kunci jawaban tidak dapat diubah.'],
            ]);
        }
    }

    /**
     * Untuk soal yang sudah dikerjakan, hanya perbaikan redaksi yang diizinkan.
     *
     * @param  array<string, mixed>  $data
     */
    private function pastikanPenilaianTidakBerubah(CbtSoal $soal, array $data): void
    {
        $tipeBerubah = isset($data['tipe_soal']) && $data['tipe_soal'] !== $soal->tipe_soal;
        $kunciBerubah = $soal->tipe_soal !== CbtSoal::TIPE_PILIHAN_GANDA
            && array_key_exists('kunci_jawaban', $data)
            && (string) $data['kunci_jawaban'] !== (string) $soal->kunci_jawaban;

        $opsiBerubah = false;
        if ($soal->tipe_soal === CbtSoal::TIPE_PILIHAN_GANDA && isset($data['opsi']) && is_array($data['opsi'])) {
            $lama = $soal->opsi()->get()->values();
            $baru = array_values($data['opsi']);
            $teksLama = $lama->pluck('teks')->all();
            $opsiBerubah = count($baru) !== $lama->count();

            foreach ($opsiBerubah ? [] : $baru as $i => $row) {
                $teks = RichTextSanitizer::cleanInline((string) ($row['teks'] ?? ''));
                // Teks yang pindah posisi akan mengubah arti pilihan yang sudah tersimpan.
                $pindah = $teks !== $teksLama[$i] && in_array($teks, $teksLama, true);
                $opsiBerubah = $opsiBerubah || $pindah || (bool) ($row['is_benar'] ?? false) !== (bool) $lama[$i]->is_benar;
            }
        }

        if ($tipeBerubah || $kunciBerubah || $opsiBerubah) {
            throw ValidationException::withMessages([
                'soal' => ['Soal sudah dikerjakan peserta. Hanya redaksi dan bobot yang dapat diperbaiki; tipe, kunci, serta jumlah dan urutan opsi tidak dapat diubah.'],
            ]);
        }
    }

    private function appendImageUrls(CbtSoal $soal): CbtSoal
    {
        $soal->setAttribute('gambar_url', $this->gambarUrl($soal->gambar_path));
        $soal->opsi->each(fn (CbtSoalOpsi $opsi) => $this->appendOptionImageUrl($opsi));

        return $soal;
    }

    private function appendOptionImageUrl(CbtSoalOpsi $opsi): CbtSoalOpsi
    {
        $opsi->setAttribute('gambar_url', $this->gambarUrl($opsi->gambar_path));

        return $opsi;
    }
}
