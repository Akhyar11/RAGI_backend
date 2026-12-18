<?php

namespace App\Services\Spmb;

use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\CbtJawaban;
use App\Models\Spmb\CbtPeserta;
use App\Models\Spmb\CbtSoal;
use App\Models\Spmb\CbtSoalOpsi;
use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\CbtUjianSoal;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpmbCbtRunnerService
{
    private const STATUS_RANK = [
        PendaftaranCalonMhs::STATUS_DRAFT => 0,
        PendaftaranCalonMhs::STATUS_SUBMITTED => 1,
        PendaftaranCalonMhs::STATUS_VERIFIED => 2,
        PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI => 3,
        PendaftaranCalonMhs::STATUS_MAHASISWA_BARU => 4,
    ];

    public function __construct(private FileStorageService $fileStorage) {}

    public function resolvePendaftaranOrFail(int $userId): PendaftaranCalonMhs
    {
        $pendaftaran = PendaftaranCalonMhs::query()
            ->with(['gelombangPenerimaan:id,nama', 'jalurMasuk:id,kode,nama', 'programStudi:id,kode_prodi,nama'])
            ->where('user_id', $userId)
            ->latest('id')
            ->first();

        if (! $pendaftaran) {
            throw new AuthorizationException('Akun ini belum memiliki data pendaftaran calon mahasiswa SPMB.');
        }

        return $pendaftaran;
    }

    /**
     * @return array{pendaftaran: PendaftaranCalonMhs|null, ujian_list: array<int, array<string, mixed>>}
     */
    public function listUjianUntukPeserta(int $userId): array
    {
        $pendaftaran = PendaftaranCalonMhs::query()
            ->with(['gelombangPenerimaan:id,nama', 'jalurMasuk:id,kode,nama', 'programStudi:id,kode_prodi,nama'])
            ->where('user_id', $userId)
            ->latest('id')
            ->first();

        if (! $pendaftaran) {
            return [
                'pendaftaran' => null,
                'ujian_list' => [],
            ];
        }

        $ujianCollection = CbtUjian::query()
            ->where('status', CbtUjian::STATUS_AKTIF)
            // Hanya ujian yang kodenya sudah dimasukkan atau pernah dikerjakan.
            ->where(fn ($q) => $q
                ->whereHas('peserta', fn ($p) => $p->where('pendaftaran_id', $pendaftaran->id))
                ->orWhereHas('attempts', fn ($a) => $a->where('pendaftaran_id', $pendaftaran->id)))
            ->with([
                'gelombang:id,nama',
                'jalurMasuk:id,kode,nama',
                'programStudi:id,kode_prodi,nama',
                'tahunAkademik:id,kode,nama',
            ])
            ->withCount([
                'ujianSoal as soal_count' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderByDesc('id')
            ->get();

        $attemptsByUjian = CbtAttempt::where('pendaftaran_id', $pendaftaran->id)
            ->orderBy('attempt_ke')
            ->get()
            ->groupBy('cbt_ujian_id');

        $result = [];
        foreach ($ujianCollection as $ujian) {
            $attempts = $attemptsByUjian->get($ujian->id, collect());
            [$eligible, $reason] = $this->evaluateEligibility($ujian, $pendaftaran, $attempts->count());

            $serializedAttempts = $attempts->map(function (CbtAttempt $attempt) use ($ujian) {
                return $this->formatAttemptForStudent($attempt, (bool) $ujian->tampilkan_hasil_ke_peserta);
            })->values()->all();

            $item = $ujian->toArray();
            $item['eligible'] = $eligible;
            $item['reason'] = $reason;
            $item['my_attempts'] = $serializedAttempts;
            $result[] = $item;
        }

        return [
            'pendaftaran' => $pendaftaran,
            'ujian_list' => $result,
        ];
    }

    /** Menambahkan ujian ke daftar peserta berdasarkan kode yang dibagikan panitia. */
    public function gabungUjian(int $userId, string $kodeAkses): CbtUjian
    {
        $pendaftaran = $this->resolvePendaftaranOrFail($userId);

        $ujian = CbtUjian::where('kode_akses', strtoupper(trim($kodeAkses)))
            ->where('status', CbtUjian::STATUS_AKTIF)
            ->first();

        if (! $ujian) {
            throw ValidationException::withMessages([
                'kode_akses' => ['Kode ujian tidak ditemukan atau ujian belum aktif.'],
            ]);
        }

        CbtPeserta::firstOrCreate([
            'cbt_ujian_id' => $ujian->id,
            'pendaftaran_id' => $pendaftaran->id,
        ]);

        return $ujian;
    }

    public function mulaiAttempt(int $userId, int $ujianId): CbtAttempt
    {
        $pendaftaran = $this->resolvePendaftaranOrFail($userId);
        $ujian = CbtUjian::findOrFail($ujianId);

        if ($ujian->status !== CbtUjian::STATUS_AKTIF) {
            throw ValidationException::withMessages([
                'ujian' => ['Periode ujian CBT belum diaktifkan atau sudah ditutup.'],
            ]);
        }

        $sudahGabung = CbtPeserta::where('cbt_ujian_id', $ujian->id)
            ->where('pendaftaran_id', $pendaftaran->id)
            ->exists();
        $pernahMengerjakan = CbtAttempt::where('cbt_ujian_id', $ujian->id)
            ->where('pendaftaran_id', $pendaftaran->id)
            ->exists();

        if (! $sudahGabung && ! $pernahMengerjakan) {
            throw new AuthorizationException('Masukkan kode ujian terlebih dahulu.');
        }

        $kedaluwarsa = CbtAttempt::where('cbt_ujian_id', $ujian->id)
            ->where('pendaftaran_id', $pendaftaran->id)
            ->where('status', CbtAttempt::STATUS_BERLANGSUNG)
            ->get()
            ->filter(fn (CbtAttempt $attempt) => $this->lewatTenggang($attempt));
        $kedaluwarsa->each(fn (CbtAttempt $attempt) => $this->finalizeAttempt($attempt, true));

        return DB::transaction(function () use ($userId, $ujian, $pendaftaran) {
            // Harus query pertama: permintaan "mulai" yang bersamaan dari pendaftar ini antre di sini.
            PendaftaranCalonMhs::whereKey($pendaftaran->id)->lockForUpdate()->first();

            return $this->lanjutkanAtauBuatAttempt($userId, $ujian, $pendaftaran);
        });
    }

    private function lanjutkanAtauBuatAttempt(int $userId, CbtUjian $ujian, PendaftaranCalonMhs $pendaftaran): CbtAttempt
    {
        $activeAttempt = CbtAttempt::where('cbt_ujian_id', $ujian->id)
            ->where('pendaftaran_id', $pendaftaran->id)
            ->where('status', CbtAttempt::STATUS_BERLANGSUNG)
            ->first();

        if ($activeAttempt) {
            return $activeAttempt;
        }

        $attemptCount = CbtAttempt::where('cbt_ujian_id', $ujian->id)
            ->where('pendaftaran_id', $pendaftaran->id)
            ->count();

        [$eligible, $reason] = $this->evaluateEligibility($ujian, $pendaftaran, $attemptCount);
        if (! $eligible) {
            throw ValidationException::withMessages([
                'ujian' => [$reason ?: 'Anda belum memenuhi syarat untuk memulai ujian CBT ini.'],
            ]);
        }

        $ujianSoalIds = CbtUjianSoal::where('cbt_ujian_id', $ujian->id)
            ->where('is_active', true)
            ->orderBy('urutan')
            ->orderBy('id')
            ->pluck('cbt_soal_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if ($ujianSoalIds === []) {
            throw ValidationException::withMessages([
                'ujian' => ['Belum ada soal aktif yang dikonfigurasi pada periode ujian CBT ini.'],
            ]);
        }

        if ($ujian->acak_soal) {
            shuffle($ujianSoalIds);
        }

        $now = Carbon::now();
        $deadline = $now->copy()->addMinutes((int) $ujian->durasi_menit);
        if ($ujian->ditutup_at && $ujian->ditutup_at->lessThan($deadline)) {
            $deadline = $ujian->ditutup_at->copy();
        }

        $created = CbtAttempt::create([
            'cbt_ujian_id' => $ujian->id,
            'pendaftaran_id' => $pendaftaran->id,
            'user_id' => $userId,
            'attempt_ke' => $attemptCount + 1,
            'started_at' => $now,
            'deadline_at' => $deadline,
            'status' => CbtAttempt::STATUS_BERLANGSUNG,
            'urutan_soal_ids' => $ujianSoalIds,
        ]);

        CbtPeserta::where('cbt_ujian_id', $ujian->id)
            ->where('pendaftaran_id', $pendaftaran->id)
            ->where('status_undangan', CbtPeserta::STATUS_DIUNDANG)
            ->update(['status_undangan' => CbtPeserta::STATUS_MULAI]);

        return $created;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSoalAttempt(int $userId, int $attemptId): array
    {
        $attempt = CbtAttempt::with(['ujian', 'pendaftaran'])->findOrFail($attemptId);

        if ((int) $attempt->user_id !== $userId && (int) $attempt->pendaftaran?->user_id !== $userId) {
            throw new AuthorizationException('Anda tidak berhak mengakses sesi ujian CBT milik peserta lain.');
        }

        if ($attempt->status === CbtAttempt::STATUS_BERLANGSUNG && $this->lewatTenggang($attempt)) {
            $attempt = $this->finalizeAttempt($attempt, true);
        }

        $ujian = $attempt->ujian;

        if ($attempt->status !== CbtAttempt::STATUS_BERLANGSUNG) {
            return [
                'attempt' => $this->formatAttemptForStudent($attempt, (bool) $ujian?->tampilkan_hasil_ke_peserta),
                'ujian' => $ujian,
                'sisa_detik' => 0,
                'items' => [],
            ];
        }

        $ujianSoalRows = CbtUjianSoal::query()
            ->where('cbt_ujian_id', $attempt->cbt_ujian_id)
            ->where('is_active', true)
            ->with([
                'soal' => fn ($q) => $q->select(['id', 'kategori_id', 'tipe_soal', 'tingkat_kesulitan', 'bobot', 'pertanyaan', 'gambar_path', 'is_active']),
                'soal.kategori:id,kode,nama',
                'soal.opsi' => fn ($q) => $q->select(['id', 'cbt_soal_id', 'teks', 'gambar_path', 'urutan'])->orderBy('urutan')->orderBy('id'),
            ])
            ->get()
            ->keyBy('cbt_soal_id');

        $existingJawaban = CbtJawaban::where('attempt_id', $attempt->id)
            ->get()
            ->keyBy('cbt_soal_id');

        $orderedIds = is_array($attempt->urutan_soal_ids) && $attempt->urutan_soal_ids !== []
            ? $attempt->urutan_soal_ids
            : $ujianSoalRows->keys()->all();

        $items = [];
        $nomor = 1;
        foreach ($orderedIds as $soalId) {
            $us = $ujianSoalRows->get((int) $soalId);
            if (! $us || ! $us->soal) {
                continue;
            }

            $soal = $us->soal;
            $soalData = [
                'id' => $soal->id,
                'kategori_id' => $soal->kategori_id,
                'kategori' => $soal->kategori ? ['id' => $soal->kategori->id, 'kode' => $soal->kategori->kode, 'nama' => $soal->kategori->nama] : null,
                'tipe_soal' => $soal->tipe_soal,
                'tingkat_kesulitan' => $soal->tingkat_kesulitan,
                'bobot' => $us->bobot_override !== null ? (float) $us->bobot_override : (float) $soal->bobot,
                'pertanyaan' => $soal->pertanyaan,
                'gambar_path' => $soal->gambar_path,
                'gambar_url' => $soal->gambar_path ? $this->fileStorage->signedUrl($soal->gambar_path, SpmbCbtSoalService::GAMBAR_URL_MENIT) : null,
                'opsi' => $soal->opsi->map(fn (CbtSoalOpsi $opsi) => [
                    'id' => $opsi->id,
                    'cbt_soal_id' => $opsi->cbt_soal_id,
                    'teks' => $opsi->teks,
                    'gambar_path' => $opsi->gambar_path,
                    'gambar_url' => $opsi->gambar_path ? $this->fileStorage->signedUrl($opsi->gambar_path, SpmbCbtSoalService::GAMBAR_URL_MENIT) : null,
                    'urutan' => $opsi->urutan,
                ])->values()->all(),
            ];

            if ($ujian?->acak_opsi && $soal->tipe_soal === CbtSoal::TIPE_PILIHAN_GANDA && count($soalData['opsi']) > 1) {
                // Acak deterministik per attempt agar tidak berubah setiap refresh
                $seedBase = $attempt->id * 1000 + $soal->id;
                usort($soalData['opsi'], function ($a, $b) use ($seedBase) {
                    return crc32($seedBase . ':' . $a['id']) <=> crc32($seedBase . ':' . $b['id']);
                });
            }

            $ans = $existingJawaban->get($soal->id);

            $items[] = [
                'nomor' => $nomor++,
                'cbt_ujian_soal_id' => $us->id,
                'cbt_soal_id' => $soal->id,
                'soal' => $soalData,
                'jawaban' => $ans ? [
                    'opsi_dipilih_id' => $ans->opsi_dipilih_id,
                    'jawaban_teks' => $ans->jawaban_teks,
                    'is_ragu' => (bool) $ans->is_ragu,
                ] : [
                    'opsi_dipilih_id' => null,
                    'jawaban_teks' => null,
                    'is_ragu' => false,
                ],
            ];
        }

        $sisaDetik = $attempt->deadline_at
            ? max(0, Carbon::now()->diffInSeconds($attempt->deadline_at, false))
            : 0;

        return [
            'attempt' => $this->formatAttemptForStudent($attempt, (bool) $ujian?->tampilkan_hasil_ke_peserta),
            'ujian' => $ujian,
            'sisa_detik' => (int) $sisaDetik,
            'items' => $items,
        ];
    }

    /**
     * @param  array<int, array{cbt_soal_id:int, opsi_dipilih_id?:int|null, jawaban_teks?:string|null, is_ragu?:bool}>  $jawabanItems
     * @return array{saved_count:int, sisa_detik:int}
     */
    public function autosaveAttempt(int $userId, int $attemptId, array $jawabanItems): array
    {
        $attempt = CbtAttempt::with(['ujian', 'pendaftaran'])->findOrFail($attemptId);

        if ((int) $attempt->user_id !== $userId && (int) $attempt->pendaftaran?->user_id !== $userId) {
            throw new AuthorizationException('Anda tidak berhak menyimpan jawaban sesi ujian CBT milik peserta lain.');
        }

        if ($attempt->status !== CbtAttempt::STATUS_BERLANGSUNG) {
            throw ValidationException::withMessages([
                'attempt' => ['Sesi ujian CBT ini sudah selesai atau ditutup.'],
            ]);
        }

        if ($this->lewatTenggang($attempt)) {
            $this->finalizeAttempt($attempt, true);
            throw ValidationException::withMessages([
                'attempt' => ['Waktu pengerjaan CBT telah habis dan jawaban telah dikumpulkan otomatis.'],
            ]);
        }

        $ujianSoalBySoal = CbtUjianSoal::where('cbt_ujian_id', $attempt->cbt_ujian_id)
            ->where('is_active', true)
            ->pluck('id', 'cbt_soal_id');

        $savedCount = 0;
        DB::transaction(function () use ($attempt, $jawabanItems, $ujianSoalBySoal, &$savedCount) {
            foreach ($jawabanItems as $row) {
                $soalId = (int) $row['cbt_soal_id'];
                if (! $ujianSoalBySoal->has($soalId)) {
                    continue;
                }

                $opsiId = isset($row['opsi_dipilih_id']) && $row['opsi_dipilih_id'] !== null
                    ? (int) $row['opsi_dipilih_id']
                    : null;

                if ($opsiId !== null) {
                    $validOpsi = CbtSoalOpsi::where('id', $opsiId)
                        ->where('cbt_soal_id', $soalId)
                        ->exists();
                    if (! $validOpsi) {
                        $opsiId = null;
                    }
                }

                CbtJawaban::updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'cbt_soal_id' => $soalId,
                    ],
                    [
                        'cbt_ujian_soal_id' => (int) $ujianSoalBySoal->get($soalId),
                        'opsi_dipilih_id' => $opsiId,
                        'jawaban_teks' => isset($row['jawaban_teks']) ? (string) $row['jawaban_teks'] : null,
                        'is_ragu' => (bool) ($row['is_ragu'] ?? false),
                    ]
                );
                $savedCount++;
            }
        });

        $sisaDetik = $attempt->deadline_at
            ? max(0, Carbon::now()->diffInSeconds($attempt->deadline_at, false))
            : 0;

        return [
            'saved_count' => $savedCount,
            'sisa_detik' => (int) $sisaDetik,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function submitAttempt(int $userId, int $attemptId): array
    {
        $attempt = CbtAttempt::with(['ujian', 'pendaftaran'])->findOrFail($attemptId);

        if ((int) $attempt->user_id !== $userId && (int) $attempt->pendaftaran?->user_id !== $userId) {
            throw new AuthorizationException('Anda tidak berhak mengumpulkan sesi ujian CBT milik peserta lain.');
        }

        if ($attempt->status === CbtAttempt::STATUS_BERLANGSUNG) {
            $attempt = $this->finalizeAttempt($attempt, $this->lewatTenggang($attempt));
        }

        return $this->formatAttemptForStudent($attempt, (bool) $attempt->ujian?->tampilkan_hasil_ke_peserta);
    }

    public function finalizeAttempt(CbtAttempt $attempt, bool $isExpired = false): CbtAttempt
    {
        // Sesi kedaluwarsa dicatat berakhir di batas waktu, bukan saat baru diproses.
        // Kiriman dalam masa tenggang juga tidak dihitung melewati batas waktu.
        $now = $attempt->deadline_at && ($isExpired || Carbon::now()->greaterThan($attempt->deadline_at))
            ? $attempt->deadline_at->copy()
            : Carbon::now();
        $durasiDetik = $attempt->started_at
            ? max(0, (int) $attempt->started_at->diffInSeconds($now, false))
            : 0;

        $attempt->status = $isExpired ? CbtAttempt::STATUS_KADALUARSA : CbtAttempt::STATUS_SELESAI;
        $attempt->submitted_at = $now;
        $attempt->durasi_detik = $durasiDetik;
        $attempt->save();

        $scored = $this->recalculateAttemptScore($attempt, false);

        CbtPeserta::where('cbt_ujian_id', $attempt->cbt_ujian_id)
            ->where('pendaftaran_id', $attempt->pendaftaran_id)
            ->update(['status_undangan' => CbtPeserta::STATUS_SELESAI]);

        return $scored;
    }

    public function tutupAttemptKadaluarsa(): int
    {
        $jumlah = 0;

        CbtAttempt::where('status', CbtAttempt::STATUS_BERLANGSUNG)
            ->where('deadline_at', '<', Carbon::now()->subSeconds($this->tenggangDetik()))
            ->chunkById(100, function ($attempts) use (&$jumlah) {
                foreach ($attempts as $attempt) {
                    $this->finalizeAttempt($attempt, true);
                    $jumlah++;
                }
            });

        return $jumlah;
    }

    /** Masa tenggang untuk menerima kiriman yang terlambat tiba; timer peserta tidak ikut bertambah. */
    private function tenggangDetik(): int
    {
        return max(0, (int) config('spmb.cbt_tenggang_detik', 60));
    }

    private function lewatTenggang(CbtAttempt $attempt): bool
    {
        return $attempt->deadline_at !== null
            && Carbon::now()->greaterThan($attempt->deadline_at->copy()->addSeconds($this->tenggangDetik()));
    }

    public function recalculateAttemptScore(CbtAttempt $attempt, bool $preserveManualScores = false): CbtAttempt
    {
        $ujian = $attempt->ujian ?? CbtUjian::findOrFail($attempt->cbt_ujian_id);

        $ujianSoalItems = CbtUjianSoal::query()
            ->where('cbt_ujian_id', $attempt->cbt_ujian_id)
            ->where('is_active', true)
            ->with(['soal.kategori:id,kode,nama', 'soal.opsi'])
            ->get();

        $jawabanBySoal = CbtJawaban::where('attempt_id', $attempt->id)
            ->get()
            ->keyBy('cbt_soal_id');

        $totalSkorDiperoleh = 0.0;
        $totalSkorMaks = 0.0;
        $jumlahBenar = 0;
        $jumlahSalah = 0;
        $butuhPenilaianManual = false;
        $kategoriBuckets = [];

        DB::transaction(function () use (
            $attempt,
            $ujianSoalItems,
            $jawabanBySoal,
            $preserveManualScores,
            &$totalSkorDiperoleh,
            &$totalSkorMaks,
            &$jumlahBenar,
            &$jumlahSalah,
            &$butuhPenilaianManual,
            &$kategoriBuckets
        ) {
            foreach ($ujianSoalItems as $us) {
                $soal = $us->soal;
                if (! $soal) {
                    continue;
                }

                $bobotSoal = $us->bobot_override !== null ? (float) $us->bobot_override : (float) $soal->bobot;
                $totalSkorMaks += $bobotSoal;

                $katId = $soal->kategori_id;
                $katKey = $katId === null ? 'umum' : (string) $katId;
                if (! isset($kategoriBuckets[$katKey])) {
                    $kategoriBuckets[$katKey] = [
                        'kategori_id' => $katId,
                        'kategori_nama' => $soal->kategori?->nama ?? 'Umum',
                        'total_soal' => 0,
                        'benar' => 0,
                        'skor_diperoleh' => 0.0,
                        'skor_maks' => 0.0,
                        'persentase' => 0.0,
                    ];
                }
                $kategoriBuckets[$katKey]['total_soal'] += 1;
                $kategoriBuckets[$katKey]['skor_maks'] += $bobotSoal;

                $jawaban = $jawabanBySoal->get($soal->id);
                if (! $jawaban) {
                    $jawaban = CbtJawaban::create([
                        'attempt_id' => $attempt->id,
                        'cbt_ujian_soal_id' => $us->id,
                        'cbt_soal_id' => $soal->id,
                    ]);
                }

                $isBenar = false;
                $skorSoal = 0.0;

                if ($us->dianulir_at !== null) {
                    // Soal dianulir: bobot penuh untuk semua, termasuk yang tidak menjawab.
                    $isBenar = true;
                    $skorSoal = $bobotSoal;
                    $jawaban->is_benar = true;
                    $jawaban->skor_diperoleh = $bobotSoal;
                    $jawaban->save();
                } elseif ($soal->tipe_soal === CbtSoal::TIPE_PILIHAN_GANDA) {
                    $correctOpsi = $soal->opsi->firstWhere('is_benar', true);
                    if ($correctOpsi && $jawaban->opsi_dipilih_id && (int) $jawaban->opsi_dipilih_id === (int) $correctOpsi->id) {
                        $isBenar = true;
                        $skorSoal = $bobotSoal;
                    }
                    $jawaban->is_benar = $isBenar;
                    $jawaban->skor_diperoleh = $skorSoal;
                    $jawaban->save();
                } elseif ($soal->tipe_soal === CbtSoal::TIPE_ISIAN_SINGKAT) {
                    $submitted = mb_strtolower(trim((string) $jawaban->jawaban_teks));
                    $rawKey = (string) ($soal->kunci_jawaban ?? '');
                    $acceptedKeys = array_filter(array_map(
                        fn ($k) => mb_strtolower(trim($k)),
                        explode('|', $rawKey)
                    ), fn ($k) => $k !== '');

                    if ($submitted !== '' && in_array($submitted, $acceptedKeys, true)) {
                        $isBenar = true;
                        $skorSoal = $bobotSoal;
                    }
                    $jawaban->is_benar = $isBenar;
                    $jawaban->skor_diperoleh = $skorSoal;
                    $jawaban->save();
                } else {
                    // Tipe uraian (penilaian manual)
                    if ($preserveManualScores && $jawaban->is_benar !== null) {
                        $isBenar = (bool) $jawaban->is_benar;
                        $skorSoal = min($bobotSoal, max(0.0, (float) $jawaban->skor_diperoleh));
                    } else {
                        $butuhPenilaianManual = true;
                        $isBenar = false;
                        $skorSoal = 0.0;
                        $jawaban->is_benar = null;
                        $jawaban->skor_diperoleh = 0.0;
                        $jawaban->save();
                    }
                }

                if ($us->dianulir_at !== null || $soal->tipe_soal !== CbtSoal::TIPE_URAIAN || ($preserveManualScores && $jawaban->is_benar !== null)) {
                    if ($isBenar) {
                        $jumlahBenar++;
                        $kategoriBuckets[$katKey]['benar'] += 1;
                    } else {
                        $jumlahSalah++;
                    }
                }

                $totalSkorDiperoleh += $skorSoal;
                $kategoriBuckets[$katKey]['skor_diperoleh'] += $skorSoal;
            }
        });

        $nilaiAkhir = $totalSkorMaks > 0
            ? round(($totalSkorDiperoleh / $totalSkorMaks) * 100, 2)
            : 0.0;

        $skorPerKategori = array_values(array_map(function (array $b) {
            $b['skor_diperoleh'] = round($b['skor_diperoleh'], 2);
            $b['skor_maks'] = round($b['skor_maks'], 2);
            $b['persentase'] = $b['skor_maks'] > 0
                ? round(($b['skor_diperoleh'] / $b['skor_maks']) * 100, 2)
                : 0.0;
            return $b;
        }, $kategoriBuckets));

        $rekomendasi = $this->determineRekomendasi($ujian, $nilaiAkhir, $butuhPenilaianManual);

        $attempt->jumlah_benar = $jumlahBenar;
        $attempt->jumlah_salah = $jumlahSalah;
        $attempt->nilai_akhir = $nilaiAkhir;
        $attempt->skor_per_kategori = $skorPerKategori;
        $attempt->butuh_penilaian_manual = $butuhPenilaianManual;
        if (! $preserveManualScores || ! $attempt->rekomendasi_hasil || $attempt->rekomendasi_hasil === CbtAttempt::REKOMENDASI_BELUM_DINILAI) {
            $attempt->rekomendasi_hasil = $rekomendasi;
        }
        $attempt->save();

        return $attempt->fresh(['ujian', 'pendaftaran']);
    }

    /** Menilai ulang tanpa menimpa nilai uraian maupun rekomendasi yang diubah panitia. */
    public function nilaiUlang(CbtAttempt $attempt): void
    {
        $otomatis = $this->determineRekomendasi(
            $attempt->ujian,
            (float) $attempt->nilai_akhir,
            (bool) $attempt->butuh_penilaian_manual
        );
        if ($attempt->rekomendasi_hasil === $otomatis) {
            $attempt->rekomendasi_hasil = null;
        }

        $this->recalculateAttemptScore($attempt, true);
    }

    private function determineRekomendasi(CbtUjian $ujian, float $nilaiAkhir, bool $butuhPenilaianManual): string
    {
        if ($butuhPenilaianManual) {
            return CbtAttempt::REKOMENDASI_BELUM_DINILAI;
        }

        if ($ujian->nilai_ambang_beasiswa !== null && $nilaiAkhir >= (float) $ujian->nilai_ambang_beasiswa) {
            return CbtAttempt::REKOMENDASI_LAYAK_BEASISWA;
        }

        if ($ujian->nilai_ambang_lulus !== null) {
            return $nilaiAkhir >= (float) $ujian->nilai_ambang_lulus
                ? CbtAttempt::REKOMENDASI_MEMENUHI
                : CbtAttempt::REKOMENDASI_MATRIKULASI;
        }

        return CbtAttempt::REKOMENDASI_MEMENUHI;
    }

    /**
     * @return array{0: bool, 1: string|null}
     */
    private function evaluateEligibility(CbtUjian $ujian, PendaftaranCalonMhs $pendaftaran, int $attemptCount): array
    {
        if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_GAGAL_ADMINISTRASI) {
            return [false, 'Status pendaftaran dinyatakan tidak lulus administrasi.'];
        }

        if (! empty($ujian->syarat_status_pendaftaran)) {
            $requiredRank = self::STATUS_RANK[$ujian->syarat_status_pendaftaran] ?? null;
            $currentRank = self::STATUS_RANK[$pendaftaran->status] ?? -1;
            if ($requiredRank !== null && $currentRank < $requiredRank) {
                return [false, "Memerlukan status pendaftaran minimal '{$ujian->syarat_status_pendaftaran}'."];
            } elseif ($requiredRank === null && $pendaftaran->status !== $ujian->syarat_status_pendaftaran) {
                return [false, "Memerlukan status pendaftaran '{$ujian->syarat_status_pendaftaran}'."];
            }
        }

        if ($ujian->wajib_lunas_pendaftaran && ! in_array($pendaftaran->status_pembayaran, [
            PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
            PendaftaranCalonMhs::STATUS_PEMBAYARAN_GRATIS,
        ], true)) {
            return [false, 'Pembayaran formulir pendaftaran belum lunas.'];
        }

        $now = Carbon::now();
        if ($ujian->dibuka_at && $now->lessThan($ujian->dibuka_at)) {
            return [false, 'Ujian CBT belum dibuka sesuai jadwal pelaksanaan.'];
        }
        if ($ujian->ditutup_at && $now->greaterThan($ujian->ditutup_at)) {
            return [false, 'Periode pengerjaan ujian CBT telah berakhir.'];
        }

        if ($attemptCount >= (int) $ujian->maks_percobaan) {
            return [false, "Kesempatan pengerjaan ({$ujian->maks_percobaan}x) telah habis."];
        }

        return [true, null];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAttemptForStudent(CbtAttempt $attempt, bool $showScore): array
    {
        $base = [
            'id' => $attempt->id,
            'cbt_ujian_id' => $attempt->cbt_ujian_id,
            'pendaftaran_id' => $attempt->pendaftaran_id,
            'user_id' => $attempt->user_id,
            'attempt_ke' => $attempt->attempt_ke,
            'started_at' => $attempt->started_at?->toISOString(),
            'deadline_at' => $attempt->deadline_at?->toISOString(),
            'submitted_at' => $attempt->submitted_at?->toISOString(),
            'durasi_detik' => $attempt->durasi_detik,
            'status' => $attempt->status,
            'butuh_penilaian_manual' => (bool) $attempt->butuh_penilaian_manual,
        ];

        if ($showScore && $attempt->status !== CbtAttempt::STATUS_BERLANGSUNG) {
            $base['jumlah_benar'] = $attempt->jumlah_benar;
            $base['jumlah_salah'] = $attempt->jumlah_salah;
            $base['nilai_akhir'] = $attempt->nilai_akhir !== null ? (float) $attempt->nilai_akhir : null;
            $base['skor_per_kategori'] = $attempt->skor_per_kategori;
            $base['rekomendasi_hasil'] = $attempt->rekomendasi_hasil;
        } else {
            $base['jumlah_benar'] = 0;
            $base['jumlah_salah'] = 0;
            $base['nilai_akhir'] = null;
            $base['skor_per_kategori'] = null;
            $base['rekomendasi_hasil'] = null;
        }

        return $base;
    }
}
