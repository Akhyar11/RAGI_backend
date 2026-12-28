<?php

namespace App\Services\Mobile;

use App\Models\Lms\IzinAbsensi;
use App\Models\Lms\KelasLmsSetting;
use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\Khs;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\SkalaNilai;
use App\Models\Siakad\TahunAkademik;
use App\Models\Sikeu\DispensasiTagihan;
use App\Models\Sikeu\MahasiswaBeasiswa;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Services\Sikeu\PaymentReceiptUrl;
use App\Services\Siakad\ForumService;
use App\Services\Siakad\LmsService;
use App\Services\Siakad\QuizService;
use App\Services\Sikeu\BsnH2hService;
use App\Services\Storage\FileStorageService;
use Illuminate\Auth\Access\AuthorizationException;

class MobileMahasiswaService
{
    public function __construct(
        private LmsService $lmsService,
        private QuizService $quizService,
        private ForumService $forumService,
        private ?FileStorageService $fileStorageService = null,
    ) {
        $this->fileStorageService = $fileStorageService ?? app(FileStorageService::class);
    }

    /**
     * Pastikan pemanggil adalah Mahasiswa aktif yang memiliki profil Mahasiswa terhubung ke user_id.
     * Sesuai aturan RBAC (.agents/rules/module-role-rbac.md), Super Admin / Dosen tanpa profil
     * Mahasiswa ditolak dengan 403.
     */
    public function resolveAuthenticatedMahasiswa(int $userId): Mahasiswa
    {
        $mahasiswa = Mahasiswa::with(['programStudi.fakultas', 'dosenWali'])
            ->where('user_id', $userId)
            ->first();

        if (! $mahasiswa) {
            throw new AuthorizationException('Endpoint aplikasi mobile mahasiswa hanya dapat diakses oleh akun dengan profil Mahasiswa aktif.');
        }

        return $mahasiswa;
    }

    /**
     * Resolve tahun akademik efektif (default ke periode aktif `is_active = true`).
     */
    public function resolveEffectiveTahunAkademik(?int $tahunAkademikId = null): ?TahunAkademik
    {
        if ($tahunAkademikId) {
            return TahunAkademik::find($tahunAkademikId);
        }

        return TahunAkademik::where('is_active', true)
            ->orderByDesc('kode')
            ->orderByDesc('id')
            ->first()
            ?? TahunAkademik::orderByDesc('kode')->orderByDesc('id')->first();
    }

    /**
     * Daftar periode akademik yang relevan (aktif + riwayat KRS/KHS mahasiswa bila ada).
     */
    public function listPeriodeAkademik(?int $mahasiswaId = null): array
    {
        $query = TahunAkademik::query();

        if ($mahasiswaId) {
            $krsTaIds = Krs::where('mahasiswa_id', $mahasiswaId)->pluck('tahun_akademik_id')->all();
            $khsTaIds = Khs::where('mahasiswa_id', $mahasiswaId)->pluck('tahun_akademik_id')->all();
            $activeTa = $this->resolveEffectiveTahunAkademik();
            $taIds = array_values(array_unique(array_filter(array_merge(
                $krsTaIds,
                $khsTaIds,
                $activeTa ? [$activeTa->id] : [],
            ))));

            if (! empty($taIds)) {
                $query->whereIn('id', $taIds);
            } else {
                $query->where('is_active', true);
            }
        }

        $items = $query->orderByDesc('is_active')
            ->orderByDesc('kode')
            ->orderByDesc('id')
            ->get()
            ->map(fn (TahunAkademik $ta) => [
                'id' => $ta->id,
                'kode' => $ta->kode,
                'nama' => $ta->nama,
                'tahun_mulai' => $ta->tahun_mulai,
                'tahun_selesai' => $ta->tahun_selesai,
                'is_active' => (bool) $ta->is_active,
            ])
            ->values()
            ->all();

        $aktif = collect($items)->firstWhere('is_active', true);

        return [
            'periode_aktif' => $aktif,
            'daftar_periode' => $items,
        ];
    }

    /**
     * Ringkasan terpadu Beranda (Home) Aplikasi Mobile Mahasiswa:
     * - Profil & Kartu Mahasiswa Digital (KTM)
     * - Periode Akademik Aktif
     * - Banner Sesi Presensi Aktif (QR/Token berputar 30 detik)
     * - Jadwal Kuliah Hari Ini / Kelas Aktif
     * - Ringkasan LMS (Tugas belum dikumpul, Tryout aktif, Notifikasi)
     * - Ringkasan Keuangan SIKEU (Tagihan belum lunas & potongan beasiswa)
     */
    public function getHomeOverview(int $userId, ?int $tahunAkademikId = null): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);
        $periode = $this->resolveEffectiveTahunAkademik($tahunAkademikId);
        $effectiveTaId = $periode?->id;

        $lmsOverview = $this->lmsService->dashboardOverview($userId, $effectiveTaId);
        $sesiPresensiAktif = $this->lmsService->listSesiPresensiAktifMahasiswa($userId, $effectiveTaId);
        $jadwal = $this->getJadwalKuliah($userId, $effectiveTaId);
        $sikeuRingkasan = $this->getSikeuRingkasan($userId);

        return [
            'mahasiswa' => $this->formatProfilMahasiswa($mahasiswa),
            'periode_aktif' => $periode ? [
                'id' => $periode->id,
                'kode' => $periode->kode,
                'nama' => $periode->nama,
                'tahun_mulai' => $periode->tahun_mulai,
                'tahun_selesai' => $periode->tahun_selesai,
                'is_active' => (bool) $periode->is_active,
            ] : null,
            'sesi_presensi_aktif' => $sesiPresensiAktif,
            'lms_ringkasan' => [
                'ringkasan' => $lmsOverview['ringkasan'] ?? [],
                'tambahan' => $lmsOverview['tambahan'] ?? [],
            ],
            'jadwal_semester' => $jadwal['jadwal'],
            'sikeu_ringkasan' => $sikeuRingkasan,
        ];
    }

    /**
     * SIAKAD: Profil & Kartu Mahasiswa Digital (KTM).
     */
    public function getProfilSiakad(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        return $this->formatProfilMahasiswa($mahasiswa);
    }

    private function formatProfilMahasiswa(Mahasiswa $mhs): array
    {
        return [
            'id' => $mhs->id,
            'user_id' => $mhs->user_id,
            'nim' => $mhs->nim,
            'nama_lengkap' => $mhs->nama_lengkap,
            'email' => $mhs->email,
            'telepon' => $mhs->telepon,
            'angkatan' => $mhs->angkatan,
            'jalur_masuk' => $mhs->jalur_masuk,
            'kelas' => $mhs->kelas,
            'kelompok_ukt' => $mhs->kelompok_ukt,
            'status' => $mhs->status,
            'ipk' => (float) $mhs->ipk,
            'program_studi' => $mhs->programStudi ? [
                'id' => $mhs->programStudi->id,
                'kode_prodi' => $mhs->programStudi->kode_prodi ?? null,
                'nama' => $mhs->programStudi->nama ?? $mhs->programStudi->nama_prodi ?? null,
                'jenjang' => $mhs->programStudi->jenjang ?? null,
            ] : null,
            'dosen_wali' => $mhs->dosenWali ? [
                'id' => $mhs->dosenWali->id,
                'nidn' => $mhs->dosenWali->nidn,
                'nama_lengkap' => $mhs->dosenWali->nama_lengkap,
            ] : null,
            'ktm_qr_payload' => "RAG-KTM:{$mhs->nim}:{$mhs->id}",
        ];
    }

    /**
     * SIAKAD: Jadwal kuliah mahasiswa pada periode aktif (atau periode yang dipilih).
     */
    public function getJadwalKuliah(int $userId, ?int $tahunAkademikId = null): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);
        $periode = $this->resolveEffectiveTahunAkademik($tahunAkademikId);

        $details = KrsDetail::with([
            'kelas.mataKuliah',
            'kelas.ruangan',
            'kelas.dosenPengampu.dosen',
            'kelas.tahunAkademik',
        ])
            ->whereHas('krs', function ($q) use ($mahasiswa, $periode) {
                $q->where('mahasiswa_id', $mahasiswa->id)
                    ->whereIn('status', ['disetujui', 'diajukan']);
                if ($periode) {
                    $q->where('tahun_akademik_id', $periode->id);
                }
            })
            ->get();

        $jadwal = $details->map(function (KrsDetail $d) {
            $kelas = $d->kelas;
            $mk = $kelas?->mataKuliah;

            return [
                'krs_detail_id' => $d->id,
                'kelas_id' => $kelas?->id,
                'kode_kelas' => $kelas?->kode_kelas,
                'nama_kelas' => $kelas?->nama_kelas,
                'hari' => $kelas?->hari,
                'jam_mulai' => $kelas?->jam_mulai,
                'jam_selesai' => $kelas?->jam_selesai,
                'ruangan' => $kelas?->ruangan ? [
                    'id' => $kelas->ruangan->id,
                    'kode' => $kelas->ruangan->kode_ruang ?? $kelas->ruangan->kode ?? null,
                    'nama' => $kelas->ruangan->nama_ruang ?? $kelas->ruangan->nama_ruangan ?? $kelas->ruangan->nama ?? null,
                ] : null,
                'mata_kuliah' => $mk ? [
                    'id' => $mk->id,
                    'kode_mk' => $mk->kode_mk,
                    'nama' => $mk->nama,
                    'sks' => (int) ($mk->total_sks ?? 0),
                ] : null,
                'dosen_pengampu' => ($kelas?->dosenPengampu ?? collect())->map(fn ($dp) => [
                    'dosen_id' => $dp->dosen_id,
                    'nama_lengkap' => $dp->dosen?->nama_lengkap,
                    'peran' => $dp->peran,
                ])->values()->all(),
            ];
        })->values()->all();

        return [
            'periode' => $periode ? [
                'id' => $periode->id,
                'kode' => $periode->kode,
                'nama' => $periode->nama,
                'is_active' => (bool) $periode->is_active,
            ] : null,
            'total_kelas' => count($jadwal),
            'jadwal' => $jadwal,
        ];
    }

    /**
     * SIAKAD: Data KRS mahasiswa pada periode aktif (atau periode yang dipilih).
     */
    public function getKrsMahasiswa(int $userId, ?int $tahunAkademikId = null): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);
        $periode = $this->resolveEffectiveTahunAkademik($tahunAkademikId);

        $krs = Krs::with([
            'tahunAkademik',
            'dosenPembimbing',
            'krsDetails.kelas.mataKuliah',
            'krsDetails.kelas.ruangan',
            'krsDetails.kelas.dosenPengampu.dosen',
            'krsDetails.nilaiMahasiswa',
        ])
            ->where('mahasiswa_id', $mahasiswa->id)
            ->when($periode, fn ($q) => $q->where('tahun_akademik_id', $periode->id))
            ->latest('id')
            ->first();

        if (! $krs) {
            return [
                'periode' => $periode ? [
                    'id' => $periode->id,
                    'kode' => $periode->kode,
                    'nama' => $periode->nama,
                    'is_active' => (bool) $periode->is_active,
                ] : null,
                'krs' => null,
                'total_sks' => 0,
                'mata_kuliah_diambil' => [],
            ];
        }

        $items = $krs->krsDetails->map(function (KrsDetail $d) {
            $kelas = $d->kelas;
            $mk = $kelas?->mataKuliah;
            $nilai = $d->nilaiMahasiswa;

            return [
                'krs_detail_id' => $d->id,
                'kelas_id' => $kelas?->id,
                'kode_kelas' => $kelas?->kode_kelas,
                'nama_kelas' => $kelas?->nama_kelas,
                'hari' => $kelas?->hari,
                'jam_mulai' => $kelas?->jam_mulai,
                'jam_selesai' => $kelas?->jam_selesai,
                'mata_kuliah' => $mk ? [
                    'id' => $mk->id,
                    'kode_mk' => $mk->kode_mk,
                    'nama' => $mk->nama,
                    'sks' => (int) ($mk->total_sks ?? 0),
                    'semester' => $mk->semester ?? $mk->semester_anjuran ?? null,
                ] : null,
                'nilai' => $nilai ? [
                    'nilai_akhir' => $nilai->nilai_akhir !== null ? (float) $nilai->nilai_akhir : null,
                    'nilai_huruf' => $nilai->nilai_huruf,
                    'bobot_mutu' => $nilai->bobot_mutu !== null ? (float) $nilai->bobot_mutu : null,
                    'is_final' => (bool) $nilai->is_final,
                ] : null,
            ];
        })->values();

        return [
            'periode' => $krs->tahunAkademik ? [
                'id' => $krs->tahunAkademik->id,
                'kode' => $krs->tahunAkademik->kode,
                'nama' => $krs->tahunAkademik->nama,
                'is_active' => (bool) $krs->tahunAkademik->is_active,
            ] : null,
            'krs' => [
                'id' => $krs->id,
                'status' => $krs->status,
                'total_sks' => (int) ($krs->total_sks_diambil ?? $items->sum(fn ($i) => $i['mata_kuliah']['sks'] ?? 0)),
                'locked_by_keuangan' => (bool) $krs->locked_by_keuangan,
                'disetujui_at' => $krs->disetujui_at ? $krs->disetujui_at->toIso8601String() : null,
            ],
            'total_sks' => (int) $items->sum(fn ($i) => $i['mata_kuliah']['sks'] ?? 0),
            'mata_kuliah_diambil' => $items->all(),
        ];
    }

    /**
     * SIAKAD: Kartu Hasil Studi (KHS) mahasiswa per periode atau seluruh semester.
     */
    public function getKhsMahasiswa(int $userId, ?int $tahunAkademikId = null): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $khsList = Khs::with('tahunAkademik')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->when($tahunAkademikId, fn ($q) => $q->where('tahun_akademik_id', $tahunAkademikId))
            ->orderByDesc('tahun_akademik_id')
            ->orderByDesc('id')
            ->get();

        $daftarKhs = $khsList->map(function (Khs $khs) use ($mahasiswa) {
            $nilaiSemester = NilaiMahasiswa::with(['krsDetail.kelas.mataKuliah', 'krsDetail.mataKuliah'])
                ->whereHas('krsDetail.krs', function ($q) use ($mahasiswa, $khs) {
                    $q->where('mahasiswa_id', $mahasiswa->id)
                        ->where('tahun_akademik_id', $khs->tahun_akademik_id);
                })
                ->get()
                ->map(function (NilaiMahasiswa $n) {
                    $mk = $n->krsDetail?->mata_kuliah_efektif;
                    $sks = (int) ($mk?->total_sks ?? 0);
                    $mutu = (float) ($n->bobot_mutu ?? 0);

                    return [
                        'kelas_id' => $n->krsDetail?->kelas_id,
                        'kode_mk' => $mk?->kode_mk,
                        'nama_mk' => $mk?->nama,
                        'sks' => $sks,
                        'nilai_akhir' => $n->nilai_akhir !== null ? (float) $n->nilai_akhir : null,
                        'nilai_huruf' => $n->nilai_huruf,
                        'bobot_mutu' => $mutu,
                        'sks_x_mutu' => round($sks * $mutu, 2),
                        'is_final' => (bool) $n->is_final,
                    ];
                })->values()->all();

            return [
                'id' => $khs->id,
                'tahun_akademik_id' => $khs->tahun_akademik_id,
                'periode' => $khs->tahunAkademik ? [
                    'id' => $khs->tahunAkademik->id,
                    'kode' => $khs->tahunAkademik->kode,
                    'nama' => $khs->tahunAkademik->nama,
                    'is_active' => (bool) $khs->tahunAkademik->is_active,
                ] : null,
                'ips' => (float) $khs->ips,
                'ipk' => (float) $khs->ipk,
                'total_sks_semester' => (int) $khs->total_sks_semester,
                'sks_kumulatif' => (int) $khs->sks_kumulatif,
                'is_locked' => (bool) $khs->is_locked,
                'nilai_mata_kuliah' => $nilaiSemester,
            ];
        })->values()->all();

        return [
            'ipk_terakhir' => (float) $mahasiswa->ipk,
            'daftar_khs' => $daftarKhs,
        ];
    }

    /**
     * SIAKAD: Transkrip nilai sementara mahasiswa.
     */
    public function getTranskripMahasiswa(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $nilaiList = NilaiMahasiswa::with([
            'krsDetail.krs.tahunAkademik',
            'krsDetail.kelas.mataKuliah',
            'krsDetail.mataKuliah',
        ])
            ->whereHas('krsDetail.krs', fn ($q) => $q->where('mahasiswa_id', $mahasiswa->id))
            ->where('is_final', true)
            ->get();

        $items = [];
        $totalSksDiambil = 0;
        $totalSksLulus = 0;
        $totalBobotMutu = 0.0;

        foreach ($nilaiList as $n) {
            $mk = $n->krsDetail?->mata_kuliah_efektif;
            $sks = (int) ($mk?->total_sks ?? 0);
            $mutu = (float) ($n->bobot_mutu ?? 0);
            $huruf = strtoupper(trim((string) $n->nilai_huruf));

            $totalSksDiambil += $sks;
            if (! in_array($huruf, ['E', ''], true)) {
                $totalSksLulus += $sks;
            }
            $totalBobotMutu += ($sks * $mutu);

            $items[] = [
                'kode_mk' => $mk?->kode_mk,
                'nama_mk' => $mk?->nama,
                'semester_mk' => $mk?->semester ?? $mk?->semester_anjuran,
                'sks' => $sks,
                'nilai_akhir' => $n->nilai_akhir !== null ? (float) $n->nilai_akhir : null,
                'nilai_huruf' => $huruf ?: null,
                'bobot_mutu' => $mutu,
                'mutu_x_sks' => round($sks * $mutu, 2),
                'tahun_akademik' => $n->krsDetail?->krs?->tahunAkademik?->nama,
            ];
        }

        $ipk = $totalSksDiambil > 0 ? round($totalBobotMutu / $totalSksDiambil, 2) : (float) $mahasiswa->ipk;

        return [
            'mahasiswa' => $this->formatProfilMahasiswa($mahasiswa),
            'ringkasan' => [
                'total_sks_diambil' => $totalSksDiambil,
                'total_sks_lulus' => $totalSksLulus,
                'total_mutu' => round($totalBobotMutu, 2),
                'ipk' => $ipk,
            ],
            'mata_kuliah' => $items,
        ];
    }

    /**
     * PRESENSI: Rekap kehadiran seluruh kelas yang diambil mahasiswa pada periode aktif/tertentu.
     */
    public function getRekapPresensiMahasiswa(int $userId, ?int $tahunAkademikId = null): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);
        $periode = $this->resolveEffectiveTahunAkademik($tahunAkademikId);

        $krsDetails = KrsDetail::with(['kelas.mataKuliah', 'kelas.lmsSetting'])
            ->whereHas('krs', function ($q) use ($mahasiswa, $periode) {
                $q->where('mahasiswa_id', $mahasiswa->id)
                    ->whereIn('status', ['disetujui', 'diajukan']);
                if ($periode) {
                    $q->where('tahun_akademik_id', $periode->id);
                }
            })
            ->get();

        $rekapKelas = $krsDetails->map(function (KrsDetail $d) use ($mahasiswa) {
            $kelas = $d->kelas;
            if (! $kelas) {
                return null;
            }
            $pertemuans = Pertemuan::where('kelas_id', $kelas->id)
                ->orderBy('pertemuan_ke')
                ->get(['id', 'pertemuan_ke', 'tanggal', 'materi', 'jam_mulai', 'jam_selesai', 'status_pertemuan']);
            $pertemuanIds = $pertemuans->pluck('id');
            $totalPertemuanTerjadwal = $pertemuans->count();
            $batasMinPersen = (int) ($kelas->lmsSetting?->batas_min_hadir_persen ?? KelasLmsSetting::defaultSetting($kelas->id)['batas_min_hadir_persen']);

            $absRows = AbsensiMahasiswa::whereIn('pertemuan_id', $pertemuanIds)
                ->where('mahasiswa_id', $mahasiswa->id)
                ->get();
            $absByPertemuan = $absRows->keyBy('pertemuan_id');

            $hadir = $absRows->where('status', 'hadir')->count();
            $sakit = $absRows->where('status', 'sakit')->count();
            $izin = $absRows->where('status', 'izin')->count();
            $alfa = $absRows->where('status', 'alfa')->count();

            $persen = $totalPertemuanTerjadwal > 0
                ? round((($hadir + $sakit + $izin) / $totalPertemuanTerjadwal) * 100, 1)
                : 0.0;

            $pertemuanDetail = $pertemuans->map(function (Pertemuan $p) use ($absByPertemuan) {
                $abs = $absByPertemuan->get($p->id);

                return [
                    'pertemuan_id' => $p->id,
                    'pertemuan_ke' => (int) $p->pertemuan_ke,
                    'tanggal' => $p->tanggal ? (is_object($p->tanggal) ? $p->tanggal->format('Y-m-d') : (string) $p->tanggal) : null,
                    'materi' => $p->materi,
                    'jam_mulai' => $p->jam_mulai,
                    'jam_selesai' => $p->jam_selesai,
                    'status_pertemuan' => $p->status_pertemuan,
                    'status_presensi' => $abs?->status,
                    'catatan' => $abs?->catatan,
                    'is_submitted' => (bool) ($abs?->is_submitted ?? false),
                    'waktu_absen' => $abs?->updated_at?->toIso8601String(),
                ];
            })->values()->all();

            return [
                'kelas_id' => $kelas->id,
                'kode_kelas' => $kelas->kode_kelas,
                'nama_kelas' => $kelas->nama_kelas,
                'mata_kuliah' => $kelas->mataKuliah ? [
                    'id' => $kelas->mataKuliah->id,
                    'kode_mk' => $kelas->mataKuliah->kode_mk,
                    'nama' => $kelas->mataKuliah->nama,
                ] : null,
                'total_pertemuan' => $totalPertemuanTerjadwal,
                'hadir' => $hadir,
                'sakit' => $sakit,
                'izin' => $izin,
                'alfa' => $alfa,
                'persen_kehadiran' => $persen,
                'batas_min_hadir_persen' => $batasMinPersen,
                'memenuhi_syarat_ujian' => $persen >= $batasMinPersen,
                'pertemuan_detail' => $pertemuanDetail,
            ];
        })->filter()->values()->all();

        return [
            'periode' => $periode ? [
                'id' => $periode->id,
                'kode' => $periode->kode,
                'nama' => $periode->nama,
                'is_active' => (bool) $periode->is_active,
            ] : null,
            'rekap_kelas' => $rekapKelas,
        ];
    }

    /**
     * Detail status presensi dan pengajuan izin mahasiswa untuk satu pertemuan tertentu.
     */
    public function getDetailPresensiPertemuan(int $userId, int $pertemuanId): array
    {
        $pertemuan = Pertemuan::with(['kelas.mataKuliah', 'kelas.ruangan', 'ruangan'])->findOrFail($pertemuanId);
        $mahasiswa = $this->lmsService->assertMahasiswaPesertaKelas((int) $pertemuan->kelas_id, $userId);

        $absensi = AbsensiMahasiswa::where('pertemuan_id', $pertemuan->id)
            ->where('mahasiswa_id', $mahasiswa->id)
            ->where('is_submitted', true)
            ->first();

        $izin = IzinAbsensi::where('pertemuan_id', $pertemuan->id)
            ->where('mahasiswa_id', $mahasiswa->id)
            ->first();

        $tokenAktif = ! empty($pertemuan->token_absensi)
            && $pertemuan->token_expired_at
            && ! $pertemuan->presensi_closed_at
            && now()->lt($pertemuan->token_expired_at);

        return [
            'pertemuan' => [
                'id' => (int) $pertemuan->id,
                'kelas_id' => (int) $pertemuan->kelas_id,
                'kode_kelas' => $pertemuan->kelas?->kode_kelas,
                'nama_kelas' => $pertemuan->kelas?->nama_kelas,
                'mata_kuliah' => $pertemuan->kelas?->mataKuliah?->nama,
                'pertemuan_ke' => (int) $pertemuan->pertemuan_ke,
                'tanggal' => $pertemuan->tanggal ? (is_object($pertemuan->tanggal) ? $pertemuan->tanggal->format('Y-m-d') : (string) $pertemuan->tanggal) : null,
                'jam_mulai' => $pertemuan->jam_mulai,
                'jam_selesai' => $pertemuan->jam_selesai,
                'materi' => $pertemuan->materi,
                'jenis_kegiatan' => $pertemuan->jenis_kegiatan,
                'ruangan_nama' => $pertemuan->ruangan?->nama ?? $pertemuan->kelas?->ruangan?->nama,
                'mode_presensi' => $pertemuan->mode_presensi,
                'status_pertemuan' => $pertemuan->status_pertemuan,
                'token_aktif' => $tokenAktif,
            ],
            'absensi_saya' => $absensi ? [
                'id' => (int) $absensi->id,
                'status' => $absensi->status,
                'catatan' => $absensi->catatan,
                'is_submitted' => (bool) $absensi->is_submitted,
                'waktu_absen' => $absensi->updated_at?->toIso8601String(),
            ] : null,
            'izin_saya' => $izin ? [
                'id' => (int) $izin->id,
                'tipe_izin' => $izin->tipe_izin,
                'alasan' => $izin->alasan,
                'status' => $izin->status,
                'catatan_dosen' => $izin->catatan_dosen,
                'diproses_at' => $izin->diproses_at?->toIso8601String(),
                'file_surat_url' => $izin->surat_path
                    ? $this->fileStorageService->signedUrl($izin->surat_path)
                    : null,
            ] : null,
        ];
    }

    /**
     * Rekap presensi pribadi mahasiswa pada satu kelas tertentu (privat untuk mahasiswa tsb).
     */
    public function getRekapAbsensiKelas(int $userId, int $kelasId): array
    {
        $mahasiswa = $this->lmsService->assertMahasiswaPesertaKelas($kelasId, $userId);

        return $this->lmsService->getRekapAbsensiKelas($kelasId, (int) $mahasiswa->id);
    }

    /**
     * SIKEU: Ringkasan Keuangan Mahasiswa (Tagihan, Potongan Beasiswa, Terbayar, Sisa Tunggakan).
     */
    public function getSikeuRingkasan(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $tagihans = TagihanMahasiswa::where('mahasiswa_id', $mahasiswa->id)->get();

        $totalTagihan = (float) $tagihans->sum('total_tagihan');
        $totalPotonganBeasiswa = (float) $tagihans->sum('total_potongan');
        $totalDenda = (float) $tagihans->sum('total_denda');
        $totalTerbayar = (float) $tagihans->sum('total_bayar');

        $totalSisaBayar = (float) $tagihans->sum(function ($t) {
            return max(0, ($t->total_tagihan + $t->total_denda - $t->total_potongan) - $t->total_bayar);
        });

        $tagihanBelumLunasCount = $tagihans->whereIn('status', ['belum_bayar', 'sebagian', 'dispensasi'])->count();
        $dispensasiAktifCount = DispensasiTagihan::where('mahasiswa_id', $mahasiswa->id)
            ->berlaku()
            ->count();

        return [
            'total_tagihan' => $totalTagihan,
            'total_potongan_beasiswa' => $totalPotonganBeasiswa,
            'total_denda' => $totalDenda,
            'total_terbayar' => $totalTerbayar,
            'total_sisa_bayar' => $totalSisaBayar,
            'jumlah_tagihan_belum_lunas' => $tagihanBelumLunasCount,
            'memiliki_dispensasi_aktif' => $dispensasiAktifCount > 0,
            'eligible_krs_dan_ujian' => $totalSisaBayar <= 0 || $dispensasiAktifCount > 0,
        ];
    }

    /**
     * SIKEU: Daftar Tagihan & Invoice Mahasiswa beserta rincian komponen biaya & potongan beasiswa.
     */
    public function getSikeuTagihan(int $userId, ?string $status = null): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $query = TagihanMahasiswa::with([
            'details.masterBiaya',
            'virtualAccount',
            'dispensasis',
            'tipeTagihanMahasiswa',
        ])->where('mahasiswa_id', $mahasiswa->id);

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        $tagihans = $query->orderByDesc('id')->get();
        $pendingVerificationIds = Pembayaran::query()
            ->whereIn('tagihan_id', $tagihans->pluck('id'))
            ->where('status', 'pending')
            ->whereNotNull('bukti_bayar_path')
            ->pluck('tagihan_id')
            ->flip();

        $items = $tagihans->map(function (TagihanMahasiswa $t) use ($pendingVerificationIds) {
            $sisa = max(0, ($t->total_tagihan + $t->total_denda - $t->total_potongan) - $t->total_bayar);
            $menungguApproval = $t->status === 'pending_approval'
                || ($t->requires_approval && $t->status_approval !== 'approved');
            $pendingVerification = $pendingVerificationIds->has($t->id);
            $h2hBaseAmount = $t->h2h_billing_id ? (float) ($t->h2h_base_amount ?? $sisa) : null;
            $h2hAdminFee = $t->h2h_billing_id
                ? (float) ($t->h2h_admin_fee ?? BsnH2hService::VA_FEE)
                : null;

            return [
                'id' => $t->id,
                'nomor_tagihan' => $t->nomor_tagihan,
                'source_system' => $t->source_system,
                'tahun_akademik_id' => $t->tahun_akademik_id,
                'catatan' => $t->catatan_approval,
                'total_tagihan' => (float) $t->total_tagihan,
                'total_potongan_beasiswa' => (float) $t->total_potongan,
                'total_denda' => (float) $t->total_denda,
                'total_bayar' => (float) $t->total_bayar,
                'sisa_bayar' => (float) $sisa,
                'status' => $t->status,
                'requires_approval' => (bool) $t->requires_approval,
                'status_approval' => $t->status_approval,
                'can_pay' => $sisa > 0 && ! $menungguApproval && ! $pendingVerification,
                'h2h_billing_id' => $t->h2h_billing_id,
                'h2h_id_tagihan' => $t->h2h_id_tagihan,
                'h2h_custid' => $t->h2h_custid,
                'h2h_base_amount' => $h2hBaseAmount,
                'h2h_admin_fee' => $h2hAdminFee,
                'h2h_total_bridge' => $h2hBaseAmount !== null && $h2hAdminFee !== null
                    ? $h2hBaseAmount + $h2hAdminFee
                    : null,
                'jatuh_tempo' => $t->jatuh_tempo ? (is_object($t->jatuh_tempo) ? $t->jatuh_tempo->format('Y-m-d') : (string) $t->jatuh_tempo) : null,
                'virtual_account' => $t->virtualAccount ? [
                    'va_number' => $t->virtualAccount->va_number,
                    'bank_nama' => $t->virtualAccount->bank_nama ?? 'Bank Mitra Kampus',
                ] : null,
                'rincian_komponen' => $t->details->map(fn ($d) => [
                    'id' => $d->id,
                    'nama_biaya' => $d->masterBiaya->nama ?? 'Biaya Pendidikan',
                    'keterangan' => $d->keterangan ?? ($d->masterBiaya->nama ?? 'Biaya Pendidikan'),
                    'nominal' => (float) $d->nominal,
                    'potongan' => (float) $d->potongan,
                    'nominal_bersih' => (float) $d->nominal_bersih,
                ])->values()->all(),
            ];
        })->values()->all();

        return [
            'ringkasan' => $this->getSikeuRingkasan($userId),
            'tagihan' => $items,
        ];
    }

    /**
     * SIKEU: Riwayat Pembayaran Mahasiswa.
     */
    public function getSikeuPembayaran(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $tagihanIds = TagihanMahasiswa::where('mahasiswa_id', $mahasiswa->id)->pluck('id');

        $pembayarans = Pembayaran::with('tagihan')
            ->whereIn('tagihan_id', $tagihanIds)
            ->orderByDesc('waktu_bayar')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Pembayaran $p) => [
                'id' => $p->id,
                'tagihan_id' => $p->tagihan_id,
                'nomor_tagihan' => $p->tagihan?->nomor_tagihan,
                'kode_transaksi' => $p->kode_transaksi,
                'jumlah_bayar' => (float) $p->jumlah_bayar,
                'metode_bayar' => $p->metode_bayar,
                'channel_bayar' => $p->channel_bayar,
                'status' => $p->status,
                'waktu_bayar' => $p->waktu_bayar ? (string) $p->waktu_bayar : null,
                'catatan' => $p->catatan,
                'receipt_url' => in_array(strtolower((string) $p->status), ['success', 'valid', 'lunas', 'verified'], true)
                    && filled($p->kode_transaksi)
                    ? PaymentReceiptUrl::forTransaction((string) $p->kode_transaksi)
                    : null,
            ])
            ->values()
            ->all();

        return [
            'total_transaksi' => count($pembayarans),
            'pembayaran' => $pembayarans,
        ];
    }

    /**
     * SIKEU: Daftar Beasiswa Mahasiswa & Potongan.
     */
    public function getSikeuBeasiswa(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $beasiswas = MahasiswaBeasiswa::with('beasiswa')
            ->where(function ($q) use ($mahasiswa) {
                $q->where('mahasiswa_id', $mahasiswa->id);
                if (! empty($mahasiswa->nim)) {
                    $q->orWhere('nim', $mahasiswa->nim);
                }
            })
            ->orderByDesc('id')
            ->get()
            ->map(fn (MahasiswaBeasiswa $mb) => [
                'id' => $mb->id,
                'status' => $mb->status,
                'berlaku_mulai' => $mb->berlaku_mulai,
                'berlaku_sampai' => $mb->berlaku_sampai,
                'program_beasiswa' => $mb->beasiswa ? [
                    'id' => $mb->beasiswa->id,
                    'kode' => $mb->beasiswa->kode ?? $mb->beasiswa->kode_beasiswa ?? null,
                    'nama' => $mb->beasiswa->nama ?? $mb->beasiswa->nama_beasiswa ?? null,
                    'tipe_potongan' => $mb->beasiswa->tipe_potongan ?? null,
                    'nilai_potongan' => isset($mb->beasiswa->nilai_potongan) ? (float) $mb->beasiswa->nilai_potongan : null,
                ] : null,
            ])
            ->values()
            ->all();

        return [
            'beasiswa' => $beasiswas,
        ];
    }

    /**
     * SIKEU: Riwayat Pengajuan Dispensasi Mahasiswa (beserta deteksi tunggakan dispensasi sebelumnya).
     */
    public function getSikeuDispensasi(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);

        $dispensasis = DispensasiTagihan::with('tagihan')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->orderByDesc('id')
            ->get();

        $memilikiTunggakanDispensasi = false;

        $items = $dispensasis->map(function (DispensasiTagihan $d) use (&$memilikiTunggakanDispensasi) {
            $tagihan = $d->tagihan;
            $sisaTagihan = $tagihan
                ? max(0, ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan) - $tagihan->total_bayar)
                : 0;

            if ($d->status === 'approved' && $sisaTagihan > 0) {
                $memilikiTunggakanDispensasi = true;
            }

            return [
                'id' => $d->id,
                'tagihan_id' => $d->tagihan_id,
                'nomor_tagihan' => $tagihan?->nomor_tagihan,
                'tipe_dispensasi' => $d->tipe_dispensasi,
                'jatuh_tempo_baru' => $d->jatuh_tempo_baru ? $d->jatuh_tempo_baru->format('Y-m-d') : null,
                'jumlah_cicilan' => $d->jumlah_cicilan,
                'nominal_per_cicilan' => $d->nominal_per_cicilan !== null ? (float) $d->nominal_per_cicilan : null,
                'alasan' => $d->alasan,
                'allow_krs' => (bool) $d->allow_krs,
                'status' => $d->status,
                'sisa_tagihan_terkait' => (float) $sisaTagihan,
                'catatan_pimpinan' => $d->catatan_pimpinan,
            ];
        })->values()->all();

        return [
            'memiliki_tunggakan_dispensasi_sebelumnya' => $memilikiTunggakanDispensasi,
            'peringatan_tunggakan' => $memilikiTunggakanDispensasi
                ? 'Anda masih memiliki dispensasi sebelumnya yang tagihannya belum dilunasi.'
                : null,
            'dispensasi' => $items,
        ];
    }

    /**
     * SIKEU: Komponen Pembayaran Wajib (semester berjalan) & Mendatang (semester berikutnya)
     * berdasarkan SettingTarif angkatan, program studi, dan semester aktif.
     */
    public function getSikeuKomponenPembayaran(int $userId): array
    {
        $mahasiswa = $this->resolveAuthenticatedMahasiswa($userId);
        $periode = $this->resolveEffectiveTahunAkademik();
        $angkatan = (int) ($mahasiswa->angkatan ?: date('Y'));
        $tahunMulai = (int) ($periode?->tahun_mulai ?: date('Y'));
        $kodePeriode = strtolower((string) ($periode?->kode ?? $periode?->nama ?? ''));
        $isGenap = str_contains($kodePeriode, 'genap') || str_ends_with($kodePeriode, '2');
        $semesterBerjalan = max(1, (($tahunMulai - $angkatan) * 2) + ($isGenap ? 2 : 1));
        $batasSemesterBayar = $mahasiswa->batas_semester_bayar !== null ? (int) $mahasiswa->batas_semester_bayar : null;
        $effectiveMaxSemester = $batasSemesterBayar ?? $semesterBerjalan;
        $izinkanMendatang = (bool) ($mahasiswa->izinkan_bayar_mendatang ?? false);

        $studentPkId = $mahasiswa->program_khusus_id ? (int) $mahasiswa->program_khusus_id : null;
        $tarifs = \App\Models\Sikeu\SettingTarif::with(['masterBiaya', 'programKhusus'])
            ->where(function ($q) use ($angkatan) {
                $q->where('tahun_angkatan', $angkatan)
                    ->orWhereNull('tahun_angkatan');
            })
            ->where(function ($q) use ($studentPkId) {
                if ($studentPkId !== null) {
                    $q->where('program_khusus_id', $studentPkId)
                        ->orWhereNull('program_khusus_id');
                } else {
                    $q->whereNull('program_khusus_id');
                }
            })
            ->where('is_active', true)
            ->get();

        $grouped = $tarifs->groupBy('master_biaya_id');
        $masterBiayas = \App\Models\Sikeu\MasterBiaya::where('is_active', true)->get();

        // Cek tagihan yang sudah terbit/lunas milik mahasiswa agar tidak dobel
        $existingDetails = \App\Models\Sikeu\DetailTagihan::query()
            ->join('sikeu_tagihan_mahasiswa as tm', 'tm.id', '=', 'sikeu_detail_tagihan.tagihan_id')
            ->where('tm.mahasiswa_id', $mahasiswa->id)
            ->where('tm.status', '!=', 'batal')
            ->whereNotNull('sikeu_detail_tagihan.master_biaya_id')
            ->orderByDesc('tm.id')
            ->get([
                'sikeu_detail_tagihan.master_biaya_id',
                'sikeu_detail_tagihan.terbayar',
                'sikeu_detail_tagihan.keterangan',
                'tm.id as tagihan_id',
                'tm.nomor_tagihan',
                'tm.status as tagihan_status',
                'tm.source_system',
            ])
            ->groupBy('master_biaya_id');

        $wajib = [];
        $mendatang = [];

        foreach ($masterBiayas as $mb) {
            $items = $grouped->get($mb->id, collect());
            $matchProdi = fn ($t) => $mahasiswa->program_studi_id && (int) $t->program_studi_id === (int) $mahasiswa->program_studi_id;
            $matchPk = fn ($t) => $studentPkId !== null && (int) $t->program_khusus_id === $studentPkId;
            $selected = $items->first(fn ($t) => $matchProdi($t) && $matchPk($t))
                ?: $items->first(fn ($t) => $t->program_studi_id === null && $matchPk($t))
                ?: $items->first(fn ($t) => $matchProdi($t) && $t->program_khusus_id === null)
                ?: $items->first(fn ($t) => $t->program_studi_id === null && $t->program_khusus_id === null);

            if (! $selected) {
                continue;
            }

            $matchedRows = $existingDetails->get($mb->id, collect());
            $detailMatch = $matchedRows->first();
            $totalTerbayar = (float) $matchedRows->sum(fn ($r) => (float) ($r->terbayar ?? 0));
            $nominalTarif = (float) $selected->nominal;
            $isLegacyPaid = $matchedRows->contains(fn ($r) => $r->source_system === \App\Models\Sikeu\Pembayaran::SOURCE_LEGACY_MIGRATOR && (float) ($r->terbayar ?? 0) > 0);
            $activeNonLegacy = $matchedRows->first(fn ($r) => $r->source_system !== \App\Models\Sikeu\Pembayaran::SOURCE_LEGACY_MIGRATOR);
            $statusBayar = 'belum_bayar';
            $tagihanId = null;
            $kodeTagihan = null;
            if ($detailMatch) {
                if ($isLegacyPaid && ! $activeNonLegacy) {
                    $statusBayar = $totalTerbayar + 1 >= $nominalTarif ? 'lunas' : 'sebagian';
                    $tagihanId = (int) $detailMatch->tagihan_id;
                    $kodeTagihan = $detailMatch->nomor_tagihan;
                } else {
                    $ref = $activeNonLegacy ?: $detailMatch;
                    $tagihanId = (int) $ref->tagihan_id;
                    $kodeTagihan = $ref->nomor_tagihan;
                    $statusBayar = ($ref->tagihan_status === 'lunas' || $totalTerbayar + 1 >= $nominalTarif)
                        ? 'lunas'
                        : ($totalTerbayar > 0 ? 'sebagian' : 'terbit');
                }
            }

            $sem = $selected->semester !== null ? (int) $selected->semester : null;
            $entry = [
                'setting_tarif_id' => $selected->id,
                'master_biaya_id' => $mb->id,
                'kode' => $mb->kode,
                'nama' => $mb->nama,
                'tipe' => $mb->tipe,
                'nominal' => $nominalTarif,
                'terbayar' => $totalTerbayar,
                'sisa' => max(0, $nominalTarif - $totalTerbayar),
                'semester' => $sem,
                'is_recurring' => (bool) $mb->is_recurring,
                'program_khusus_id' => $selected->program_khusus_id ? (int) $selected->program_khusus_id : null,
                'program_khusus' => $selected->programKhusus?->nama,
                'jalur_kelas' => $selected->jalur_kelas,
                'keterangan' => $selected->keterangan,
                'status_bayar' => $statusBayar,
                'is_legacy_paid' => $isLegacyPaid,
                'tagihan_id' => $tagihanId,
                'kode_tagihan' => $kodeTagihan,
                'riwayat_pembayaran_refs' => $matchedRows
                    ->filter(fn ($r) => (float) ($r->terbayar ?? 0) > 0)
                    ->map(fn ($r) => [
                        'tagihan_id' => (int) $r->tagihan_id,
                        'nomor_tagihan' => $r->nomor_tagihan,
                        'terbayar' => (float) $r->terbayar,
                        'keterangan' => $r->keterangan,
                        'source_system' => $r->source_system,
                    ])->values()->all(),
            ];

            if ($sem === null || $sem <= $effectiveMaxSemester) {
                $wajib[] = $entry;
            } elseif ($izinkanMendatang) {
                $mendatang[] = $entry;
            }
        }

        usort($mendatang, fn ($a, $b) => ($a['semester'] ?? 99) <=> ($b['semester'] ?? 99));

        return [
            'angkatan' => $angkatan,
            'semester_berjalan' => $semesterBerjalan,
            'batas_semester_bayar' => $batasSemesterBayar,
            'effective_max_semester' => $effectiveMaxSemester,
            'izinkan_bayar_mendatang' => $izinkanMendatang,
            'pembayaran_wajib' => $wajib,
            'pembayaran_mendatang' => $mendatang,
        ];
    }
}
