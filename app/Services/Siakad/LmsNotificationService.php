<?php

namespace App\Services\Siakad;

use App\Models\Lms\LmsNotifikasi;
use App\Models\Lms\PengumpulanTugas;
use App\Models\Lms\Quiz;
use App\Models\Lms\QuizAttempt;
use App\Models\Lms\Tugas;
use App\Models\Lms\TryoutPeserta;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Pertemuan;
use App\Models\Simpeg\PresensiPengajaranCutoff;
use App\Models\User;
use App\Services\Notification\CampusNotificationService;
use App\Services\Notification\MobilePushService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Service notifikasi in-app modul LMS (Fase 3A).
 *
 * Tanggung jawab:
 *  - menyimpan & membaca notifikasi milik user (termasuk status read/unread),
 *  - menghasilkan pengingat deadline tugas & kuis untuk mahasiswa yang
 *    terdaftar pada kelas terkait.
 *
 * Notifikasi bersifat personal (disimpan per `user_id`) sehingga tidak
 * membutuhkan permission khusus: setiap user hanya dapat membaca dan mengubah
 * status notifikasi miliknya sendiri.
 */
class LmsNotificationService
{
    /** Jumlah data per halaman (default). */
    public const PER_PAGE = 15;

    /** Batas maksimum data per halaman. */
    public const PER_PAGE_MAX = 100;

    /** Sort default. */
    public const SORT_DEFAULT = 'created_at';

    /**
     * @var array<int, string>
     */
    public const SORTABLE = ['created_at', 'read_at', 'prioritas', 'jenis'];

    /**
     * Daftar notifikasi milik user dengan filter & pagination.
     *
     * @param  array<string, mixed>  $filters
     */
    public function index(User $user, array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? self::PER_PAGE);
        $perPage = max(1, min(self::PER_PAGE_MAX, $perPage));

        $query = LmsNotifikasi::query()
            ->where('user_id', $user->id)
            ->with('kelas:id,kode_kelas,nama_kelas');

        if (!empty($filters['jenis']) && in_array($filters['jenis'], LmsNotifikasi::JENIS, true)) {
            $query->where('jenis', $filters['jenis']);
        }

        if (isset($filters['is_read']) && $filters['is_read'] !== null && $filters['is_read'] !== '') {
            $query->where('is_read', filter_var($filters['is_read'], FILTER_VALIDATE_BOOLEAN));
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('pesan', 'like', "%{$search}%");
            });
        }

        $sortBy = $filters['sort_by'] ?? self::SORT_DEFAULT;
        if (!in_array($sortBy, self::SORTABLE, true)) {
            $sortBy = self::SORT_DEFAULT;
        }
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    /**
     * Jumlah notifikasi yang belum dibaca.
     */
    public function unreadCount(User $user): int
    {
        return LmsNotifikasi::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->count();
    }

    /**
     * Tandai satu notifikasi milik user sebagai sudah dibaca.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException bila notifikasi
     *         tidak ada atau bukan milik user tersebut.
     */
    public function markAsRead(User $user, int $notifikasiId): LmsNotifikasi
    {
        $notifikasi = LmsNotifikasi::query()
            ->where('user_id', $user->id)
            ->findOrFail($notifikasiId);

        if (!$notifikasi->is_read) {
            $notifikasi->forceFill([
                'is_read' => true,
                'read_at' => now(),
            ])->save();
        }

        return $notifikasi;
    }

    /**
     * Tandai seluruh notifikasi milik user sebagai sudah dibaca.
     *
     * @return int jumlah notifikasi yang baru ditandai terbaca
     */
    public function markAllAsRead(User $user): int
    {
        return LmsNotifikasi::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Simpan satu notifikasi untuk user.
     *
     * Bila `dedup_key` diisi, notifikasi dengan key yang sama tidak akan
     * dibuat dua kali (berguna untuk pengingat deadline yang dijalankan
     * berkala).
     *
     * @param  array<string, mixed>  $options
     */
    public function push(
        int $userId,
        string $jenis,
        string $judul,
        ?string $pesan = null,
        array $options = []
    ): ?LmsNotifikasi {
        $attributes = [
            'user_id' => $userId,
            'jenis' => $jenis,
            'judul' => $judul,
            'pesan' => $pesan,
            'rute' => $options['rute'] ?? null,
            'kelas_id' => $options['kelas_id'] ?? null,
            'entitas_type' => $options['entitas_type'] ?? null,
            'entitas_id' => $options['entitas_id'] ?? null,
            'prioritas' => $options['prioritas'] ?? LmsNotifikasi::PRIORITAS_NORMAL,
            'is_read' => false,
            'read_at' => null,
            'dedup_key' => $options['dedup_key'] ?? null,
        ];

        if (!empty($attributes['dedup_key'])) {
            $existing = LmsNotifikasi::query()
                ->where('user_id', $userId)
                ->where('dedup_key', $attributes['dedup_key'])
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return LmsNotifikasi::query()->create($attributes);
    }

    /**
     * Simpan satu notifikasi untuk banyak user sekaligus.
     *
     * @param  iterable<int>  $userIds
     * @param  array<string, mixed>  $options
     * @return int jumlah notifikasi yang benar-benar dibuat
     */
    public function pushMany(
        iterable $userIds,
        string $jenis,
        string $judul,
        ?string $pesan = null,
        array $options = []
    ): int {
        $created = 0;
        $newlyNotifiedUserIds = [];

        foreach (array_unique(array_map('intval', is_array($userIds) ? $userIds : iterator_to_array($userIds))) as $userId) {
            if ($userId <= 0) {
                continue;
            }

            $before = LmsNotifikasi::query()->where('user_id', $userId)->count();
            $this->push($userId, $jenis, $judul, $pesan, $options);
            $after = LmsNotifikasi::query()->where('user_id', $userId)->count();

            if ($after > $before) {
                $created++;
                $newlyNotifiedUserIds[] = $userId;
            }
        }

        if ($newlyNotifiedUserIds !== []) {
            app(MobilePushService::class)->sendToUsers(
                $newlyNotifiedUserIds,
                $judul,
                $pesan ?? $judul,
                [
                    'jenis' => $jenis,
                    'rute' => $options['rute'] ?? null,
                    'kelas_id' => $options['kelas_id'] ?? null,
                    'entitas_type' => $options['entitas_type'] ?? null,
                    'entitas_id' => $options['entitas_id'] ?? null,
                ]
            );
        }

        return $created;
    }

    /**
     * Kirim pengingat deadline tugas ke mahasiswa yang belum mengumpulkan.
     *
     * @param  int  $jumlahJam  rentang pengingat ke depan (jam)
     * @return array{tugas:int, notifikasi:int, outbound:int}
     */
    public function pushDeadlineTugas(int $jumlahJam = 24): array
    {
        $now = now();
        $batas = $now->copy()->addHours(max(1, $jumlahJam));

        $daftarTugas = Tugas::query()
            ->where('is_published', true)
            ->whereNotNull('deadline_at')
            ->whereBetween('deadline_at', [$now, $batas])
            ->with('pertemuan:id,kelas_id')
            ->get();

        $jumlahNotifikasi = 0;
        $jumlahTugas = 0;
        $jumlahOutbound = 0;

        foreach ($daftarTugas as $tugas) {
            $kelasId = $tugas->pertemuan?->kelas_id;
            if (!$kelasId) {
                continue;
            }

            $daftarMahasiswa = $this->mahasiswaBelumMengumpulkan($tugas->id, (int) $kelasId);
            if ($daftarMahasiswa->isEmpty()) {
                continue;
            }

            $jumlahTugas++;
            $deadline = Carbon::parse($tugas->deadline_at);
            $judul = 'Tugas segera jatuh tempo: '.$tugas->judul;
            $pesan = 'Batas pengumpulan tugas ini pada '.$deadline->format('d M Y H:i').'.';

            $jumlahNotifikasi += $this->pushMany(
                $daftarMahasiswa->pluck('user_id')->all(),
                LmsNotifikasi::JENIS_DEADLINE_TUGAS,
                $judul,
                $pesan,
                [
                    'rute' => '/lms/tugas/'.$tugas->id,
                    'kelas_id' => $kelasId,
                    'entitas_type' => Tugas::class,
                    'entitas_id' => $tugas->id,
                    'prioritas' => LmsNotifikasi::PRIORITAS_TINGGI,
                    'dedup_key' => 'deadline_tugas:'.$tugas->id.':'.$deadline->format('Ymd'),
                ]
            );

            $jumlahOutbound += $this->kirimKanalOutbound($daftarMahasiswa, $judul, $pesan);
        }

        return ['tugas' => $jumlahTugas, 'notifikasi' => $jumlahNotifikasi, 'outbound' => $jumlahOutbound];
    }

    /**
     * Kirim pengingat penutupan kuis/tryout ke peserta yang belum mengerjakan.
     *
     * @param  int  $jumlahJam  rentang pengingat ke depan (jam)
     * @return array{quiz:int, notifikasi:int, outbound:int}
     */
    public function pushDeadlineQuiz(int $jumlahJam = 24): array
    {
        $now = now();
        $batas = $now->copy()->addHours(max(1, $jumlahJam));

        $daftarQuiz = Quiz::query()
            ->where('is_published', true)
            ->where('is_archived', false)
            ->whereNotNull('ditutup_at')
            ->whereBetween('ditutup_at', [$now, $batas])
            ->with(['pertemuan:id,kelas_id'])
            ->get();

        $jumlahNotifikasi = 0;
        $jumlahQuiz = 0;
        $jumlahOutbound = 0;

        foreach ($daftarQuiz as $quiz) {
            $kelasId = $quiz->kelas_id ?: $quiz->pertemuan?->kelas_id;
            $daftarMahasiswa = $this->pesertaQuiz($quiz, (int) $kelasId);

            if ($daftarMahasiswa->isEmpty()) {
                continue;
            }

            $jumlahQuiz++;
            $ditutup = Carbon::parse($quiz->ditutup_at);
            $judul = 'Kuis segera ditutup: '.$quiz->judul;
            $pesan = 'Kuis ini ditutup pada '.$ditutup->format('d M Y H:i').'.';

            $jumlahNotifikasi += $this->pushMany(
                $daftarMahasiswa->pluck('user_id')->all(),
                LmsNotifikasi::JENIS_DEADLINE_QUIZ,
                $judul,
                $pesan,
                [
                    'rute' => '/lms/quiz/'.$quiz->id,
                    'kelas_id' => $kelasId ?: null,
                    'entitas_type' => Quiz::class,
                    'entitas_id' => $quiz->id,
                    'prioritas' => LmsNotifikasi::PRIORITAS_TINGGI,
                    'dedup_key' => 'deadline_quiz:'.$quiz->id.':'.$ditutup->format('Ymd'),
                ]
            );

            $jumlahOutbound += $this->kirimKanalOutbound($daftarMahasiswa, $judul, $pesan);
        }

        return ['quiz' => $jumlahQuiz, 'notifikasi' => $jumlahNotifikasi, 'outbound' => $jumlahOutbound];
    }

    /**
     * Ingatkan dosen setiap hari untuk pertemuan selesai dengan presensi belum lengkap.
     *
     * Pengingat berhenti ketika presensi roster lengkap atau cut-off periode tercapai.
     *
     * @return array{pertemuan:int,notifikasi:int}
     */
    public function pushReminderPresensiPengajaran(): array
    {
        $jumlahNotifikasi = 0;
        $jumlahPertemuan = 0;

        $openCutoffs = PresensiPengajaranCutoff::query()
            ->where('cutoff_at', '>', now())
            ->get(['periode', 'cutoff_at']);

        foreach ($openCutoffs as $cutoff) {
            $period = Carbon::createFromFormat('Y-m', $cutoff->periode)->startOfMonth();
            $meetings = Pertemuan::query()
                ->whereBetween('tanggal', [$period->toDateString(), $period->copy()->endOfMonth()->toDateString()])
                ->whereDate('tanggal', '<=', today())
                ->where('status_pertemuan', Pertemuan::STATUS_SELESAI)
                ->withCount([
                    'absensi as absensi_terisi_count' => fn ($absensi) => $absensi->where('is_submitted', true),
                ])
                ->with(['kelas.dosenPengampu.dosen:id,user_id'])
                ->get();

            foreach ($meetings as $meeting) {
                $totalMahasiswa = \App\Models\Siakad\KrsDetail::query()
                    ->join('siakad_krs', 'siakad_krs.id', '=', 'siakad_krs_detail.krs_id')
                    ->where('siakad_krs_detail.kelas_id', $meeting->kelas_id)
                    ->whereIn('siakad_krs.status', ['disetujui', 'diajukan'])
                    ->whereNull('siakad_krs.deleted_at')
                    ->distinct()
                    ->count('siakad_krs.mahasiswa_id');
                if ($totalMahasiswa === 0 || $meeting->absensi_terisi_count >= $totalMahasiswa) {
                    continue;
                }

                $userIds = $meeting->kelas?->dosenPengampu
                    ->map(fn (DosenPengampu $assignment) => $assignment->dosen?->user_id)
                    ->filter()
                    ->unique()
                    ->values() ?? collect();
                if ($userIds->isEmpty()) {
                    continue;
                }

                $jumlahPertemuan++;
                foreach ($userIds as $userId) {
                    $this->push(
                        (int) $userId,
                        LmsNotifikasi::JENIS_REMINDER_PRESENSI_PENGAJARAN,
                        'Presensi pertemuan belum diisi',
                        sprintf(
                            'Presensi pertemuan ke-%s pada %s belum lengkap (%d dari %d peserta). Lengkapi sebelum cut-off %s.',
                            $meeting->pertemuan_ke,
                            Carbon::parse($meeting->tanggal)->format('d M Y'),
                            $meeting->absensi_terisi_count,
                            $totalMahasiswa,
                            $cutoff->cutoff_at->format('d M Y H:i')
                        ),
                        [
                            'rute' => '/lms/kelas/'.$meeting->kelas_id,
                            'kelas_id' => $meeting->kelas_id,
                            'entitas_type' => Pertemuan::class,
                            'entitas_id' => $meeting->id,
                            'prioritas' => LmsNotifikasi::PRIORITAS_TINGGI,
                            'dedup_key' => sprintf('reminder_presensi_pengajaran:%d:%s', $meeting->id, today()->format('Ymd')),
                        ]
                    );
                    $jumlahNotifikasi++;
                }
            }
        }

        return ['pertemuan' => $jumlahPertemuan, 'notifikasi' => $jumlahNotifikasi];
    }

    /**
     * Kirim pengingat ke kanal outbound global (email / WhatsApp).
     *
     * Memakai `CampusNotificationService` yang sudah ada — TIDAK membuat kanal
     * baru. Kanal bersifat opsional (default nonaktif) dan dinyalakan lewat
     * config `lms.notifikasi.kirim_email` / `lms.notifikasi.kirim_whatsapp`.
     *
     * @param  Collection<int, Mahasiswa>  $daftarMahasiswa
     * @return int jumlah pesan outbound yang dikirim
     */
    private function kirimKanalOutbound(Collection $daftarMahasiswa, string $judul, string $pesan): int
    {
        $kirimEmail = (bool) config('lms.notifikasi.kirim_email', false);
        $kirimWhatsApp = (bool) config('lms.notifikasi.kirim_whatsapp', false);

        if (! $kirimEmail && ! $kirimWhatsApp) {
            return 0;
        }

        $terkirim = 0;

        foreach ($daftarMahasiswa as $mahasiswa) {
            $user = $mahasiswa->user;
            if (! $user) {
                continue;
            }

            if ($kirimEmail && $user->email) {
                CampusNotificationService::sendEmail($user->email, $judul, $pesan);
                $terkirim++;
            }

            if ($kirimWhatsApp && $user->phone) {
                CampusNotificationService::sendWhatsApp($user->phone, $judul.' — '.$pesan);
                $terkirim++;
            }
        }

        return $terkirim;
    }

    /**
     * Daftar mahasiswa yang terdaftar pada kelas dan belum mengumpulkan tugas.
     *
     * @return Collection<int, Mahasiswa>
     */
    private function mahasiswaBelumMengumpulkan(int $tugasId, int $kelasId): Collection
    {
        $sudahMengumpulkan = PengumpulanTugas::query()
            ->where('tugas_id', $tugasId)
            ->pluck('mahasiswa_id')
            ->all();

        return Mahasiswa::query()
            ->with('user:id,name,email,phone')
            ->whereHas('krs.krsDetails', fn ($q) => $q->where('kelas_id', $kelasId))
            ->when(
                !empty($sudahMengumpulkan),
                fn ($q) => $q->whereNotIn('id', $sudahMengumpulkan)
            )
            ->whereNotNull('user_id')
            ->get();
    }

    /**
     * Daftar mahasiswa peserta kuis/tryout yang belum pernah menyelesaikan.
     *
     * @return Collection<int, Mahasiswa>
     */
    private function pesertaQuiz(Quiz $quiz, int $kelasId): Collection
    {
        $pesertaMahasiswaIds = $quiz->tipe === Quiz::TIPE_TRYOUT
            ? $quiz->tryoutPeserta()->pluck('mahasiswa_id')
            : ($kelasId > 0
                ? Mahasiswa::query()
                    ->whereHas('krs.krsDetails', fn ($q) => $q->where('kelas_id', $kelasId))
                    ->pluck('id')
                : collect());

        if ($pesertaMahasiswaIds->isEmpty()) {
            return collect();
        }

        $sudahSelesai = $quiz->attempts()
            ->where('status', 'selesai')
            ->whereIn('mahasiswa_id', $pesertaMahasiswaIds)
            ->pluck('mahasiswa_id')
            ->all();

        return Mahasiswa::query()
            ->with('user:id,name,email,phone')
            ->whereIn('id', $pesertaMahasiswaIds)
            ->when(
                !empty($sudahSelesai),
                fn ($q) => $q->whereNotIn('id', $sudahSelesai)
            )
            ->whereNotNull('user_id')
            ->get();
    }

    /**
     * Kirim notifikasi ke dosen pengampu saat mahasiswa mengumpulkan/memperbarui tugas.
     */
    public function pushAntreanPenilaianTugas(PengumpulanTugas $pengumpulan, Tugas $tugas, Mahasiswa $mahasiswa): int
    {
        $tugas->loadMissing('pertemuan:id,kelas_id');
        $kelasId = (int) ($tugas->pertemuan?->kelas_id ?? 0);
        if ($kelasId <= 0) {
            return 0;
        }

        $dosenUserIds = DosenPengampu::query()
            ->where('kelas_id', $kelasId)
            ->with('dosen:id,user_id')
            ->get()
            ->pluck('dosen.user_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($dosenUserIds)) {
            return 0;
        }

        return $this->pushMany(
            $dosenUserIds,
            LmsNotifikasi::JENIS_TUGAS_MASUK,
            'Pengumpulan Tugas: '.$tugas->judul,
            sprintf(
                '%s (%s) mengumpulkan tugas "%s" dan menunggu penilaian.',
                $mahasiswa->nama_lengkap ?? 'Mahasiswa',
                $mahasiswa->nim ?? '-',
                $tugas->judul
            ),
            [
                'rute' => "/lms/{$kelasId}/pertemuan/{$tugas->pertemuan_id}",
                'kelas_id' => $kelasId,
                'entitas_type' => 'lms_tugas',
                'entitas_id' => $tugas->id,
                'prioritas' => LmsNotifikasi::PRIORITAS_NORMAL,
                'dedup_key' => sprintf('tugas_masuk:%d:%s', $pengumpulan->id, now()->format('YmdH')),
            ]
        );
    }

    /**
     * Kirim notifikasi ke dosen/pembuat kuis saat attempt memiliki soal uraian yang perlu dinilai manual.
     */
    public function pushAntreanPenilaianQuiz(QuizAttempt $attempt, Quiz $quiz, ?Mahasiswa $mahasiswa = null): int
    {
        if (! $attempt->butuh_penilaian_manual) {
            return 0;
        }

        $quiz->loadMissing(['pertemuan:id,kelas_id', 'kolaborators.dosen:id,user_id']);
        $kelasId = (int) ($quiz->kelas_id ?: ($quiz->pertemuan?->kelas_id ?? 0));

        $targetUserIds = collect();
        if ($quiz->dibuat_oleh) {
            $targetUserIds->push((int) $quiz->dibuat_oleh);
        }
        foreach ($quiz->kolaborators ?? [] as $kolaborator) {
            if ($kolaborator->dosen?->user_id) {
                $targetUserIds->push((int) $kolaborator->dosen->user_id);
            }
        }
        if ($kelasId > 0) {
            $pengampuUserIds = DosenPengampu::query()
                ->where('kelas_id', $kelasId)
                ->with('dosen:id,user_id')
                ->get()
                ->pluck('dosen.user_id')
                ->filter();
            $targetUserIds = $targetUserIds->merge($pengampuUserIds);
        }

        $uniqueUserIds = $targetUserIds->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if (empty($uniqueUserIds)) {
            return 0;
        }

        $mhs = $mahasiswa ?? $attempt->mahasiswa;
        $rute = $quiz->tipe === Quiz::TIPE_TRYOUT
            ? "/lms/tryout/{$quiz->id}"
            : ($kelasId > 0 && $quiz->pertemuan_id ? "/lms/{$kelasId}/pertemuan/{$quiz->pertemuan_id}" : '/lms/tryout');

        return $this->pushMany(
            $uniqueUserIds,
            LmsNotifikasi::JENIS_QUIZ_BUTUH_NILAI,
            'Jawaban Esai Menunggu Penilaian: '.$quiz->judul,
            sprintf(
                '%s (%s) menyelesaikan "%s" dengan jawaban uraian yang perlu dinilai manual.',
                $mhs?->nama_lengkap ?? 'Mahasiswa',
                $mhs?->nim ?? '-',
                $quiz->judul
            ),
            [
                'rute' => $rute,
                'kelas_id' => $kelasId > 0 ? $kelasId : null,
                'entitas_type' => 'lms_quiz',
                'entitas_id' => $quiz->id,
                'prioritas' => LmsNotifikasi::PRIORITAS_TINGGI,
                'dedup_key' => sprintf('quiz_nilai:%d', $attempt->id),
            ]
        );
    }

    /**
     * Kirim notifikasi ke mahasiswa saat Quiz / Tryout dipublish atau ditugaskan.
     */
    public function pushQuizBaruDipublish(Quiz $quiz): int
    {
        if (! $quiz->is_published || $quiz->is_archived) {
            return 0;
        }

        $quiz->loadMissing('pertemuan:id,kelas_id');
        $kelasId = (int) ($quiz->kelas_id ?: ($quiz->pertemuan?->kelas_id ?? 0));

        $targetUserIds = collect();

        if ($kelasId > 0) {
            $krsUserIds = KrsDetail::query()
                ->where('kelas_id', $kelasId)
                ->whereHas('krs', fn ($krs) => $krs->whereIn('status', ['disetujui', 'diajukan']))
                ->with('krs.mahasiswa:id,user_id')
                ->get()
                ->pluck('krs.mahasiswa.user_id')
                ->filter();
            $targetUserIds = $targetUserIds->merge($krsUserIds);
        }

        $pesertaUserIds = TryoutPeserta::query()
            ->where('quiz_id', $quiz->id)
            ->with('mahasiswa:id,user_id')
            ->get()
            ->pluck('mahasiswa.user_id')
            ->filter();
        $targetUserIds = $targetUserIds->merge($pesertaUserIds);

        $uniqueUserIds = $targetUserIds->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($uniqueUserIds === []) {
            return 0;
        }

        $isTryout = $quiz->tipe === Quiz::TIPE_TRYOUT;
        $label = $isTryout ? 'Tryout Baru' : 'Mini Quiz Baru';
        $batasText = $quiz->ditutup_at
            ? ' Batas pengerjaan: ' . Carbon::parse($quiz->ditutup_at)->format('d M Y H:i') . '.'
            : '';
        $rute = $isTryout
            ? "/lms/{$kelasId}/quiz/{$quiz->id}"
            : ($kelasId > 0 && $quiz->pertemuan_id ? "/lms/{$kelasId}/pertemuan/{$quiz->pertemuan_id}" : '/lms/tryout');

        return $this->pushMany(
            $uniqueUserIds,
            LmsNotifikasi::JENIS_QUIZ_BARU,
            "{$label}: {$quiz->judul}",
            sprintf('%s "%s" telah dibuka dan siap dikerjakan.%s', $label, $quiz->judul, $batasText),
            [
                'rute' => $rute,
                'kelas_id' => $kelasId > 0 ? $kelasId : null,
                'entitas_type' => 'lms_quiz',
                'entitas_id' => $quiz->id,
                'prioritas' => LmsNotifikasi::PRIORITAS_TINGGI,
                'dedup_key' => sprintf('quiz_baru:%d', $quiz->id),
            ]
        );
    }
}
