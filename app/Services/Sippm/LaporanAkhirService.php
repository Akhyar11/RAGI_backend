<?php

namespace App\Services\Sippm;

use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\LaporanKegiatan;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class LaporanAkhirService
{
    public function __construct(
        private FileStorageService $files,
        private ProposalService $proposalService
    ) {
    }

    /**
     * Daftar kontrak/proposal yang Termin 2-nya sudah dicairkan untuk halaman Laporan Akhir.
     */
    public function getPaginatedLaporanAkhir(User $user, array $filters = []): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));

        $query = KontrakKegiatan::query()
            ->whereHas('pencairanDana', function ($dq): void {
                $dq->where('termin_ke', 2)
                    ->where(function ($sub): void {
                        $sub->where('status', 'cair')
                            ->orWhere('status_termin', 'already_disburse');
                    });
            })
            ->with([
                'proposal.periode',
                'proposal.skema',
                'proposal.ketuaPegawai',
                'proposal.programStudi',
                'proposal.publikasi',
                'proposal.hkiDanBuku',
                'pencairanDana' => fn ($q) => $q->with(['periode', 'sikeuPengajuan:id,bukti_pencairan_path'])->orderBy('termin_ke', 'asc'),
                'monev',
                'laporan',
            ]);

        $scopedProdis = $user->getSippmScopedProdiIds();
        if ($scopedProdis !== null) {
            $pegawaiId = $user->pegawai?->id ?? Pegawai::where('user_id', $user->id)->value('id');
            $query->whereHas('proposal', function ($pq) use ($scopedProdis, $pegawaiId): void {
                $pq->where(function ($sub) use ($scopedProdis, $pegawaiId): void {
                    if ($scopedProdis->isNotEmpty()) {
                        $sub->whereIn('program_studi_id', $scopedProdis->all());
                    }
                    if ($pegawaiId) {
                        $sub->orWhere('ketua_pegawai_id', $pegawaiId)
                            ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $pegawaiId));
                    }
                    if ($scopedProdis->isEmpty() && ! $pegawaiId) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            });
        }

        if (! empty($filters['periode_id'])) {
            $periodeId = (int) $filters['periode_id'];
            $query->whereHas('proposal', fn ($pq) => $pq->where('periode_id', $periodeId));
        }

        if (! empty($filters['program_studi_id'])) {
            $prodiId = (int) $filters['program_studi_id'];
            $query->whereHas('proposal', fn ($pq) => $pq->where('program_studi_id', $prodiId));
        }

        if (! empty($filters['jenis_kegiatan'])) {
            $jenis = (string) $filters['jenis_kegiatan'];
            $query->whereHas('proposal', fn ($pq) => $pq->where('jenis_kegiatan', $jenis));
        }

        if (! empty($filters['status_verifikasi'])) {
            $status = (string) $filters['status_verifikasi'];
            if ($status === 'belum_unggah') {
                $query->whereDoesntHave('laporan', fn ($lq) => $lq->where('jenis_laporan', 'akhir'));
            } else {
                $query->whereHas('laporan', function ($lq) use ($status): void {
                    $lq->where('jenis_laporan', 'akhir')
                        ->where('status_verifikasi', $status);
                });
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->where('nomor_kontrak', 'like', "%{$search}%")
                    ->orWhereHas('proposal', function ($pq) use ($search): void {
                        $pq->where('judul', 'like', "%{$search}%")
                            ->orWhere('kode_proposal', 'like', "%{$search}%")
                            ->orWhereHas('ketuaPegawai', fn ($kq) => $kq->where('nama_lengkap', 'like', "%{$search}%"))
                            ->orWhereHas('periode', fn ($perq) => $perq->where('nama_gelombang', 'like', "%{$search}%"));
                    });
            });
        }

        $allowedSort = ['created_at', 'id', 'nomor_kontrak', 'dana_disetujui'];
        $rawSort = $filters['sort_by'] ?? $filters['order_by'] ?? 'created_at';
        $sortBy = in_array($rawSort, $allowedSort, true) ? $rawSort : 'created_at';
        $rawDir = $filters['sort_dir'] ?? $filters['sort_order'] ?? $filters['order_dir'] ?? 'desc';
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortDir)->paginate($perPage);
    }

    /**
     * Detail lengkap penelitian/pengabdian dari tahap Proposal sampai Laporan Akhir & Luaran.
     */
    public function getDetailForUser(int $kontrakId, User $user): KontrakKegiatan
    {
        $kontrak = KontrakKegiatan::query()
            ->with([
                'proposal.periode',
                'proposal.skema',
                'proposal.ketuaPegawai',
                'proposal.programStudi',
                'proposal.anggota.pegawai',
                'proposal.anggota.mahasiswa',
                'proposal.anggota.programStudi',
                'proposal.mitra.tipeMitra',
                'proposal.mitra.jenisMitra',
                'proposal.targetLuaran.kategoriLuaran',
                'proposal.targetLuaran.jenisLuaran',
                'proposal.sumberDana.sumberDana',
                'proposal.mataKuliahIntegrasi.mataKuliah',
                'proposal.mataKuliahIntegrasi.programStudi',
                'proposal.reviewer.reviewerPegawai',
                'proposal.reviewer.penilaian',
                'proposal.penilaianRubrikDetails.rubrik',
                'proposal.penilaianRubrikDetails.reviewerPegawai',
                'proposal.logbooks',
                'proposal.publikasi',
                'proposal.hkiDanBuku',
                'pencairanDana' => fn ($q) => $q->with(['periode', 'sikeuPengajuan:id,bukti_pencairan_path'])->orderBy('termin_ke', 'asc'),
                'monev',
                'laporan',
            ])
            ->findOrFail($kontrakId);

        if ($kontrak->proposal) {
            abort_unless(
                $this->proposalService->canAccessProposal($user, $kontrak->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap data Laporan Akhir ini.'
            );
        }

        $termin2Cair = $kontrak->pencairanDana->contains(
            fn ($p) => (int) $p->termin_ke === 2 && ($p->status === 'cair' || $p->status_termin === 'already_disburse')
        );
        abort_unless($termin2Cair, 422, 'Proposal ini belum menyelesaikan pencairan Termin 2.');

        return $kontrak;
    }

    /**
     * Unggah / perbarui dokumen Laporan Akhir (dan logbook / penggunaan anggaran opsional).
     *
     * @param  array<string, mixed>  $data
     */
    public function uploadLaporanAkhir(
        int $kontrakId,
        User $actor,
        array $data,
        ?UploadedFile $fileLaporan = null,
        ?UploadedFile $fileLogbook = null,
        ?UploadedFile $fileAnggaran = null
    ): LaporanKegiatan {
        $kontrak = $this->getDetailForUser($kontrakId, $actor);

        return DB::transaction(function () use ($kontrak, $data, $fileLaporan, $fileLogbook, $fileAnggaran): LaporanKegiatan {
            $existing = LaporanKegiatan::where('kontrak_id', $kontrak->id)
                ->where('jenis_laporan', 'akhir')
                ->first();

            $pathLaporan = $existing?->file_laporan;
            if ($fileLaporan) {
                if ($pathLaporan) {
                    $this->files->delete($pathLaporan, private: true);
                }
                $pathLaporan = $this->files->store($fileLaporan, 'sippm/laporan_akhir/dokumen', private: true);
            }

            $pathLogbook = $existing?->file_logbook;
            if ($fileLogbook) {
                if ($pathLogbook) {
                    $this->files->delete($pathLogbook, private: true);
                }
                $pathLogbook = $this->files->store($fileLogbook, 'sippm/laporan_akhir/logbook', private: true);
            }

            $pathAnggaran = $existing?->file_penggunaan_anggaran;
            if ($fileAnggaran) {
                if ($pathAnggaran) {
                    $this->files->delete($pathAnggaran, private: true);
                }
                $pathAnggaran = $this->files->store($fileAnggaran, 'sippm/laporan_akhir/anggaran', private: true);
            }

            $laporan = LaporanKegiatan::updateOrCreate(
                ['kontrak_id' => $kontrak->id, 'jenis_laporan' => 'akhir'],
                [
                    'file_laporan' => $pathLaporan ?: '',
                    'file_logbook' => $pathLogbook,
                    'file_penggunaan_anggaran' => $pathAnggaran,
                    'persentase_capaian' => (int) ($data['persentase_capaian'] ?? 100),
                    'status_verifikasi' => 'diajukan',
                    'catatan_lppm' => $data['catatan_lppm'] ?? $existing?->catatan_lppm,
                    'submitted_at' => now(),
                ]
            );

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: $existing ? 'update' : 'create',
                    tableName: 'sippm_laporan_kegiatan',
                    recordId: $laporan->id,
                    newValues: [
                        'kontrak_id' => $kontrak->id,
                        'jenis_laporan' => 'akhir',
                        'persentase_capaian' => $laporan->persentase_capaian,
                        'status_verifikasi' => 'diajukan',
                    ]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log LaporanAkhir: '.$e->getMessage());
            }

            return $laporan->fresh();
        });
    }

    /**
     * Verifikasi Laporan Akhir oleh Admin LPPM.
     */
    public function verifyLaporanAkhir(int $kontrakId, string $statusVerifikasi, ?string $catatanLppm, User $actor): LaporanKegiatan
    {
        $kontrak = $this->getDetailForUser($kontrakId, $actor);

        return DB::transaction(function () use ($kontrak, $statusVerifikasi, $catatanLppm): LaporanKegiatan {
            $laporan = LaporanKegiatan::where('kontrak_id', $kontrak->id)
                ->where('jenis_laporan', 'akhir')
                ->firstOrFail();

            $oldValues = $laporan->getOriginal();
            $laporan->update([
                'status_verifikasi' => $statusVerifikasi,
                'catatan_lppm' => $catatanLppm,
            ]);

            if ($statusVerifikasi === 'disetujui') {
                $kontrak->update(['status' => 'selesai']);
                if ($kontrak->proposal) {
                    $kontrak->proposal->update(['status' => 'selesai']);
                }
            }

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'verify',
                    tableName: 'sippm_laporan_kegiatan',
                    recordId: $laporan->id,
                    oldValues: $oldValues,
                    newValues: $laporan->getChanges()
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log LaporanAkhir: '.$e->getMessage());
            }

            return $laporan->fresh();
        });
    }

    /**
     * @return array{bytes: string, mime: string, filename: string}
     */
    public function getLaporanFilePayload(int $kontrakId, string $type, User $user): array
    {
        $kontrak = $this->getDetailForUser($kontrakId, $user);
        $laporan = $kontrak->laporan->firstWhere('jenis_laporan', 'akhir');

        if (! $laporan) {
            abort(404, 'Berkas Laporan Akhir belum diunggah.');
        }

        $path = match ($type) {
            'logbook' => $laporan->file_logbook,
            'anggaran' => $laporan->file_penggunaan_anggaran,
            default => $laporan->file_laporan,
        };

        if (empty($path) || ! $this->files->exists($path, private: true)) {
            abort(404, 'File dokumen tidak ditemukan di penyimpanan.');
        }

        $tmp = $this->files->temporaryLocalPath($path, private: true);
        $mime = @mime_content_type($tmp) ?: 'application/pdf';
        $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'pdf';
        $safeKode = preg_replace('/[^A-Za-z0-9\-_]/', '_', $kontrak->proposal?->kode_proposal ?: 'kontrak-'.$kontrak->id);

        return [
            'bytes' => (string) file_get_contents($tmp),
            'mime' => $mime,
            'filename' => "Laporan_Akhir_{$type}_{$safeKode}.{$ext}",
        ];
    }
}
