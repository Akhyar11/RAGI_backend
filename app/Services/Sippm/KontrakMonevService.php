<?php

namespace App\Services\Sippm;

use App\Models\Sikeu\PengajuanItem;
use App\Models\Sikeu\PengajuanPencairanKas;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\LaporanKegiatan;
use App\Models\Sippm\PencairanDanaHibah;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KontrakMonevService
{
    public function __construct(
        private SippmPdfService $pdfService,
        private FileStorageService $files
    ) {
    }

    /**
     * Pastikan proposal yang sudah lolos memiliki record KontrakKegiatan & file PDF kontrak otomatis.
     * Tidak mengubah proposal.status agar proposal lolos tetap tampil di Pengumuman Hibah Internal.
     */
    public function ensureKontrakForPassedProposal(ProposalKegiatan $proposal, ?User $actor = null): KontrakKegiatan
    {
        return DB::transaction(function () use ($proposal): KontrakKegiatan {
            $existing = KontrakKegiatan::where('proposal_id', $proposal->id)->first();
            if ($existing) {
                $needsPdf = empty($existing->file_kontrak)
                    || str_starts_with($existing->file_kontrak, 'spk_draft_')
                    || ! $this->files->exists($existing->file_kontrak, private: true);

                if ($needsPdf) {
                    $pdfBytes = $this->pdfService->generateKontrakPdf($existing);
                    $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/kontrak/dokumen', 'pdf', private: true);
                    $existing->update(['file_kontrak' => $pdfPath]);
                }

                return $existing->fresh(['proposal.skema', 'proposal.ketuaPegawai', 'proposal.programStudi', 'pencairanDana', 'laporan']);
            }

            $tglKontrak = $proposal->tgl_penilaian_lppm ?: now()->toDateString();
            $carbonKontrak = Carbon::parse($tglKontrak);
            $year = $carbonKontrak->format('Y');
            $romanMonth = $this->toRoman((int) $carbonKontrak->format('n'));
            $prefixJenis = $proposal->jenis_kegiatan === 'pengabdian' ? 'PM' : 'PN';
            $seq = KontrakKegiatan::withTrashed()->count() + 1;
            $nomorKontrak = str_pad((string) $seq, 3, '0', STR_PAD_LEFT)."/UPPM-INDONUSA/{$prefixJenis}/{$romanMonth}/{$year}";

            // Pastikan unik jika nomor sudah terpakai
            while (KontrakKegiatan::withTrashed()->where('nomor_kontrak', $nomorKontrak)->exists()) {
                $seq++;
                $nomorKontrak = str_pad((string) $seq, 3, '0', STR_PAD_LEFT)."/UPPM-INDONUSA/{$prefixJenis}/{$romanMonth}/{$year}";
            }

            $tglMulai = $proposal->tgl_mulai ?: $carbonKontrak->toDateString();
            $tglSelesai = $proposal->tgl_selesai ?: $carbonKontrak->copy()->addMonths(6)->toDateString();
            $danaDisetujui = (float) ($proposal->anggaran_disetujui > 0 ? $proposal->anggaran_disetujui : $proposal->anggaran_diajukan);

            $kontrak = KontrakKegiatan::create([
                'proposal_id' => $proposal->id,
                'nomor_kontrak' => $nomorKontrak,
                'dana_disetujui' => $danaDisetujui,
                'tgl_mulai' => $tglMulai,
                'tgl_selesai' => $tglSelesai,
                'pihak_pertama_nama' => 'Dr. Ratna Susanti, S.S., M.Pd.',
                'pihak_pertama_nidn' => '0617067301',
                'direktur_nama' => 'Ir. Suci Purwandari, M.M., Ph.D',
                'direktur_nidn' => '0630076601',
                'tgl_kontrak' => $tglKontrak,
                'status_spk' => 'pending',
                'status' => 'aktif',
            ]);

            $pdfBytes = $this->pdfService->generateKontrakPdf($kontrak);
            $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/kontrak/dokumen', 'pdf', private: true);
            $kontrak->update(['file_kontrak' => $pdfPath]);

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'create',
                    tableName: 'sippm_kontrak_kegiatan',
                    recordId: $kontrak->id,
                    newValues: ['proposal_id' => $proposal->id, 'nomor_kontrak' => $nomorKontrak, 'file_kontrak' => $pdfPath]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log KontrakKegiatan: '.$e->getMessage());
            }

            return $kontrak->fresh(['proposal.skema', 'proposal.ketuaPegawai', 'proposal.programStudi', 'pencairanDana', 'laporan']);
        });
    }

    /**
     * Sinkronisasi semua proposal lolos agar otomatis memiliki kontrak & file PDF kontrak.
     */
    public function syncPassedProposalsToKontrak(): void
    {
        $passedWithoutContract = ProposalKegiatan::query()
            ->whereIn('status', ['lolos', 'disetujui_admin', 'approved'])
            ->whereDoesntHave('kontrak')
            ->orderBy('id', 'asc')
            ->get();

        foreach ($passedWithoutContract as $proposal) {
            $this->ensureKontrakForPassedProposal($proposal);
        }
    }

    /**
     * Daftar kontrak terpaginasi dengan scoping user & filter.
     */
    public function getPaginatedKontrak(User $user, array $filters = []): LengthAwarePaginator
    {
        $this->syncPassedProposalsToKontrak();

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));

        $query = KontrakKegiatan::query()
            ->with([
                'proposal.skema',
                'proposal.periode',
                'proposal.ketuaPegawai',
                'proposal.programStudi',
                'pencairanDana' => fn ($q) => $q->with(['periode', 'sikeuPengajuan:id,bukti_pencairan_path'])->orderBy('termin_ke', 'asc'),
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

        if (! empty($filters['status_spk'])) {
            $statusSpk = $filters['status_spk'];
            if ($statusSpk === 'uploaded') {
                $query->where(function ($q): void {
                    $q->where('status_spk', 'uploaded')->orWhereNotNull('file_spk_ttd');
                });
            } elseif ($statusSpk === 'pending') {
                $query->where(function ($q): void {
                    $q->where('status_spk', 'pending')->orWhereNull('status_spk');
                })->whereNull('file_spk_ttd');
            } else {
                $query->where('status_spk', $statusSpk);
            }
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
            $jenis = $filters['jenis_kegiatan'];
            $query->whereHas('proposal', fn ($pq) => $pq->where('jenis_kegiatan', $jenis));
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->where('nomor_kontrak', 'like', "%{$search}%")
                    ->orWhereHas('proposal', function ($pq) use ($search): void {
                        $pq->where('judul', 'like', "%{$search}%")
                            ->orWhere('kode_proposal', 'like', "%{$search}%")
                            ->orWhereHas('ketuaPegawai', fn ($kq) => $kq->where('nama_lengkap', 'like', "%{$search}%"));
                    });
            });
        }

        $allowedSort = ['created_at', 'id', 'nomor_kontrak', 'dana_disetujui', 'tgl_mulai', 'tgl_kontrak', 'status_spk'];
        $rawSort = $filters['sort_by'] ?? $filters['order_by'] ?? 'created_at';
        $sortBy = in_array($rawSort, $allowedSort, true) ? $rawSort : 'created_at';
        $rawDir = $filters['sort_order'] ?? $filters['order_dir'] ?? 'desc';
        $sortOrder = $rawDir === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    /**
     * Create SPK Kontrak for accepted proposal (manual override).
     */
    public function createKontrak(ProposalKegiatan $proposal, array $data): KontrakKegiatan
    {
        return DB::transaction(function () use ($proposal, $data) {
            $year = date('Y');
            $count = KontrakKegiatan::whereYear('created_at', $year)->count() + 1;
            $nomorKontrak = 'SPK/LPPM/'.$year.'/'.str_pad((string) $count, 3, '0', STR_PAD_LEFT);

            $kontrak = KontrakKegiatan::updateOrCreate(
                ['proposal_id' => $proposal->id],
                [
                    'nomor_kontrak' => $data['nomor_kontrak'] ?? $nomorKontrak,
                    'dana_disetujui' => $data['dana_disetujui'] ?? $proposal->anggaran_disetujui,
                    'tgl_mulai' => $data['tgl_mulai'],
                    'tgl_selesai' => $data['tgl_selesai'],
                    'pihak_pertama_nama' => $data['pihak_pertama_nama'] ?? 'Dr. Ratna Susanti, S.S., M.Pd.',
                    'pihak_pertama_nidn' => $data['pihak_pertama_nidn'] ?? '0617067301',
                    'direktur_nama' => $data['direktur_nama'] ?? 'Ir. Suci Purwandari, M.M., Ph.D',
                    'direktur_nidn' => $data['direktur_nidn'] ?? '0630076601',
                    'tgl_kontrak' => $data['tgl_kontrak'] ?? now()->toDateString(),
                    'status_spk' => 'pending',
                    'status' => 'aktif',
                ]
            );

            $pdfBytes = $this->pdfService->generateKontrakPdf($kontrak);
            $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/kontrak/dokumen', 'pdf', private: true);
            $kontrak->update(['file_kontrak' => $pdfPath]);

            return $kontrak->fresh(['proposal', 'pencairanDana', 'laporan']);
        });
    }

    public function getKontrakPdfBytes(KontrakKegiatan $kontrak): string
    {
        if (! empty($kontrak->file_kontrak)
            && ! str_starts_with($kontrak->file_kontrak, 'spk_draft_')
            && $this->files->exists($kontrak->file_kontrak, private: true)) {
            $tmp = $this->files->temporaryLocalPath($kontrak->file_kontrak, private: true);

            return (string) file_get_contents($tmp);
        }

        $pdfBytes = $this->pdfService->generateKontrakPdf($kontrak);
        $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/kontrak/dokumen', 'pdf', private: true);
        $kontrak->update(['file_kontrak' => $pdfPath]);

        return $pdfBytes;
    }

    /**
     * @return array{bytes: string, mime: string, filename: string}
     */
    public function getScanKontrakPayload(KontrakKegiatan $kontrak): array
    {
        if (empty($kontrak->file_spk_ttd) || ! $this->files->exists($kontrak->file_spk_ttd, private: true)) {
            abort(404, 'Dokumen scan kontrak belum diunggah.');
        }

        $tmp = $this->files->temporaryLocalPath($kontrak->file_spk_ttd, private: true);
        $mime = @mime_content_type($tmp) ?: 'application/pdf';
        $ext = pathinfo($kontrak->file_spk_ttd, PATHINFO_EXTENSION) ?: 'pdf';
        $safeNo = preg_replace('/[^A-Za-z0-9\-_]/', '_', $kontrak->nomor_kontrak ?: 'kontrak-'.$kontrak->id);

        return [
            'bytes' => (string) file_get_contents($tmp),
            'mime' => $mime,
            'filename' => "Scan_Kontrak_{$safeNo}.{$ext}",
        ];
    }

    /**
     * @return array{bytes: string, mime: string, filename: string}
     */
    public function getBuktiTransferPayload(PencairanDanaHibah $pencairan): array
    {
        $path = $pencairan->resolveBuktiTransferPath();
        if (empty($path) || ! $this->files->exists($path, private: true)) {
            abort(404, 'Bukti pembayaran pencairan dana belum tersedia.');
        }

        $tmp = $this->files->temporaryLocalPath($path, private: true);
        try {
            $mime = @mime_content_type($tmp) ?: 'application/octet-stream';
            $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'pdf';
            $kontrakNo = $pencairan->kontrak?->nomor_kontrak ?: 'kontrak-'.$pencairan->kontrak_id;
            $safeNo = preg_replace('/[^A-Za-z0-9\-_]/', '_', $kontrakNo);
            $terminKe = (int) ($pencairan->termin_ke ?: 1);

            return [
                'bytes' => (string) file_get_contents($tmp),
                'mime' => $mime,
                'filename' => "Bukti_Pembayaran_Termin_{$terminKe}_{$safeNo}.{$ext}",
            ];
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Request funding disbursement (Termin).
     */
    public function requestPencairan(KontrakKegiatan $kontrak, int $terminKe, float $persenPencairan): PencairanDanaHibah
    {
        $nominal = ($kontrak->dana_disetujui * $persenPencairan) / 100;

        return PencairanDanaHibah::create([
            'kontrak_id' => $kontrak->id,
            'termin_ke' => $terminKe,
            'persen_pencairan' => $persenPencairan,
            'nominal' => $nominal,
            'status' => 'pengajuan',
        ]);
    }

    /**
     * Submit Laporan Kemajuan or Laporan Akhir.
     */
    public function submitLaporan(KontrakKegiatan $kontrak, string $jenisLaporan, array $data): LaporanKegiatan
    {
        return LaporanKegiatan::updateOrCreate(
            ['kontrak_id' => $kontrak->id, 'jenis_laporan' => $jenisLaporan],
            [
                'file_laporan' => $data['file_laporan'],
                'file_logbook' => $data['file_logbook'] ?? null,
                'file_penggunaan_anggaran' => $data['file_penggunaan_anggaran'] ?? null,
                'persentase_capaian' => $data['persentase_capaian'] ?? 0,
                'status_verifikasi' => 'diajukan',
                'submitted_at' => now(),
            ]
        );
    }

    /**
     * Upload signed scan kontrak (tanda tangan basah).
     */
    public function uploadSpkTtdBasah(KontrakKegiatan $kontrak, UploadedFile|string $fileOrPath): KontrakKegiatan
    {
        return DB::transaction(function () use ($kontrak, $fileOrPath) {
            if ($fileOrPath instanceof UploadedFile) {
                if (! empty($kontrak->file_spk_ttd)) {
                    $this->files->delete($kontrak->file_spk_ttd, private: true);
                }
                $filePath = $this->files->store($fileOrPath, 'sippm/kontrak/scan', private: true);
            } else {
                $filePath = $fileOrPath;
            }

            $kontrak->update([
                'file_spk_ttd' => $filePath,
                'status_spk' => 'uploaded',
                'tgl_upload_scan' => now(),
            ]);

            PencairanDanaHibah::updateOrCreate(
                ['kontrak_id' => $kontrak->id, 'termin_ke' => 1],
                [
                    'persen_pencairan' => 70.00,
                    'nominal' => ($kontrak->dana_disetujui * 0.70),
                    'status' => 'pengajuan',
                    'status_termin' => 'waiting_document',
                ]
            );

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'update',
                    tableName: 'sippm_kontrak_kegiatan',
                    recordId: $kontrak->id,
                    newValues: ['file_spk_ttd' => $filePath, 'status_spk' => 'uploaded']
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log upload scan kontrak: '.$e->getMessage());
            }

            return $kontrak->fresh(['proposal.skema', 'proposal.ketuaPegawai', 'proposal.programStudi', 'pencairanDana', 'laporan']);
        });
    }

    /**
     * Approve SPK document by Admin SIPPM -> Moves Termin 1 to waiting_disburse.
     */
    public function approveSpkDokumen(KontrakKegiatan $kontrak, ?string $catatan = null): PencairanDanaHibah
    {
        return DB::transaction(function () use ($kontrak, $catatan) {
            $kontrak->update(['status_spk' => 'approved']);

            $pencairan = PencairanDanaHibah::updateOrCreate(
                ['kontrak_id' => $kontrak->id, 'termin_ke' => 1],
                [
                    'persen_pencairan' => 70.00,
                    'nominal' => ($kontrak->dana_disetujui * 0.70),
                    'status' => 'disetujui',
                    'status_termin' => 'waiting_disburse',
                    'catatan_verifikasi' => $catatan ?? 'Dokumen SPK resmi bertanda tangan basah telah diverifikasi & disetujui Admin SIPPM.',
                ]
            );

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'approve',
                    tableName: 'sippm_pencairan_dana_hibah',
                    recordId: $pencairan->id,
                    newValues: ['status_termin' => 'waiting_disburse', 'catatan' => $catatan]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log approve SPK: '.$e->getMessage());
            }

            return $pencairan;
        });
    }

    /**
     * Upload transfer receipt by Admin SIKEU -> Moves Termin 1 to already_disburse.
     */
    public function uploadResiSikeu(int $pencairanId, string $buktiTransferPath): PencairanDanaHibah
    {
        return DB::transaction(function () use ($pencairanId, $buktiTransferPath) {
            $pencairan = PencairanDanaHibah::findOrFail($pencairanId);

            $pencairan->update([
                'bukti_transfer' => $buktiTransferPath,
                'status_termin' => 'already_disburse',
                'status' => 'cair',
                'tgl_cair' => now(),
            ]);

            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'update',
                    tableName: 'sippm_pencairan_dana_hibah',
                    recordId: $pencairan->id,
                    newValues: ['bukti_transfer' => $buktiTransferPath, 'status_termin' => 'already_disburse']
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log upload resi SIKEU: '.$e->getMessage());
            }

            return $pencairan;
        });
    }

    /**
     * Daftar kontrak untuk halaman Pencairan Dana SIPPM dengan filter Periode Hibah & status termin.
     */
    public function getPencairanContracts(User $user, array $filters = []): LengthAwarePaginator
    {
        $this->syncPassedProposalsToKontrak();

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));

        $query = KontrakKegiatan::query()
            ->with([
                'proposal.skema',
                'proposal.periode',
                'proposal.ketuaPegawai',
                'proposal.programStudi',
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

        if (! empty($filters['status_pencairan']) || ! empty($filters['status_termin'])) {
            $statusFilter = (string) ($filters['status_pencairan'] ?? $filters['status_termin']);
            $terminKe = ! empty($filters['termin_ke']) ? (int) $filters['termin_ke'] : null;

            if ($statusFilter === 'belum_diajukan') {
                $query->where(function ($outer) use ($terminKe): void {
                    $outer->whereDoesntHave('pencairanDana', function ($dq) use ($terminKe): void {
                        if ($terminKe) {
                            $dq->where('termin_ke', $terminKe);
                        }
                        $dq->where(function ($sub): void {
                            $sub->whereNotNull('sikeu_pengajuan_id')
                                ->orWhere('status', 'cair')
                                ->orWhere('status_termin', 'already_disburse');
                        });
                    })->orWhereHas('pencairanDana', function ($dq): void {
                        $dq->where('termin_ke', 2)
                            ->whereNull('sikeu_pengajuan_id')
                            ->where('status_termin', 'waiting_disburse');
                    });
                });
            } elseif ($statusFilter === 'siap_dicairkan') {
                $query->whereHas('pencairanDana', function ($dq) use ($terminKe): void {
                    if ($terminKe) {
                        $dq->where('termin_ke', $terminKe);
                    }
                    $dq->where('status_termin', 'waiting_disburse')
                        ->whereNull('sikeu_pengajuan_id');
                });
            } elseif (in_array($statusFilter, ['menunggu_sikeu', 'waiting_disburse'], true)) {
                $query->whereHas('pencairanDana', function ($dq) use ($terminKe): void {
                    if ($terminKe) {
                        $dq->where('termin_ke', $terminKe);
                    }
                    $dq->whereNotNull('sikeu_pengajuan_id')
                        ->where('status', 'pengajuan');
                });
            } elseif (in_array($statusFilter, ['sudah_dicairkan', 'already_disburse', 'cair'], true)) {
                $query->whereHas('pencairanDana', function ($dq) use ($terminKe): void {
                    if ($terminKe) {
                        $dq->where('termin_ke', $terminKe);
                    }
                    $dq->where(function ($sub): void {
                        $sub->where('status', 'cair')->orWhere('status_termin', 'already_disburse');
                    });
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

        $allowedSort = ['created_at', 'id', 'nomor_kontrak', 'dana_disetujui', 'tgl_mulai'];
        $rawSort = $filters['sort_by'] ?? $filters['order_by'] ?? 'created_at';
        $sortBy = in_array($rawSort, $allowedSort, true) ? $rawSort : 'created_at';
        $rawDir = $filters['sort_dir'] ?? $filters['sort_order'] ?? $filters['order_dir'] ?? 'desc';
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortDir)->paginate($perPage);
    }

    /**
     * Kirim pengajuan pencairan hibah internal ke modul SIKEU dalam bentuk bundle per Periode Hibah.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, PengajuanPencairanKas>
     */
    public function kirimBundleKeSikeu(array $items, User $actor, ?string $catatanBundle = null): array
    {
        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Pilih minimal satu proposal untuk diajukan pencairannya.'],
            ]);
        }

        return DB::transaction(function () use ($items, $actor, $catatanBundle): array {
            $kontrakIds = collect($items)->pluck('kontrak_id')->map(fn ($id) => (int) $id)->unique()->values();
            $kontraks = KontrakKegiatan::query()
                ->with(['proposal.periode', 'proposal.ketuaPegawai', 'proposal.programStudi', 'pencairanDana'])
                ->whereIn('id', $kontrakIds)
                ->get()
                ->keyBy('id');

            $grouped = [];
            foreach ($items as $idx => $row) {
                $kontrakId = (int) ($row['kontrak_id'] ?? 0);
                $terminKe = (int) ($row['termin_ke'] ?? 1);
                $nominal = (float) ($row['nominal'] ?? 0);

                $kontrak = $kontraks->get($kontrakId);
                if (! $kontrak || ! $kontrak->proposal) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.kontrak_id" => ['Kontrak proposal tidak ditemukan.'],
                    ]);
                }
                if ($nominal <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.nominal" => ['Nominal pencairan harus lebih besar dari Rp 0.'],
                    ]);
                }

                $existingTermin = $kontrak->pencairanDana->firstWhere('termin_ke', $terminKe);
                if ($existingTermin && ($existingTermin->status === 'cair' || $existingTermin->status_termin === 'already_disburse')) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.termin_ke" => ["Termin {$terminKe} untuk kontrak {$kontrak->nomor_kontrak} sudah dicairkan."],
                    ]);
                }
                if ($existingTermin && $existingTermin->sikeu_pengajuan_id) {
                    $activeSikeu = PengajuanPencairanKas::find($existingTermin->sikeu_pengajuan_id);
                    if ($activeSikeu && $activeSikeu->status !== 'ditolak') {
                        throw ValidationException::withMessages([
                            "items.{$idx}.termin_ke" => ["Termin {$terminKe} untuk kontrak {$kontrak->nomor_kontrak} sudah dikirim ke SIKEU ({$activeSikeu->nomor_pengajuan})."],
                        ]);
                    }
                }

                $periodeId = (int) ($kontrak->proposal->periode_id ?? 0);
                $grouped[$periodeId][] = [
                    'kontrak' => $kontrak,
                    'termin_ke' => $terminKe,
                    'nominal' => $nominal,
                    'persen_pencairan' => isset($row['persen_pencairan'])
                        ? (float) $row['persen_pencairan']
                        : ($terminKe === 1 ? 70.0 : 30.0),
                    'catatan' => $row['catatan'] ?? null,
                ];
            }

            $createdBundles = [];
            $seqOffset = 0;

            foreach ($grouped as $periodeId => $bundleRows) {
                $periodeModel = $periodeId > 0 ? PeriodeHibah::find($periodeId) : null;
                $namaPeriode = $periodeModel?->nama_periode ?? 'Tanpa Periode Hibah';
                $tahunAnggaran = $periodeModel?->tahun_anggaran ? " ({$periodeModel->tahun_anggaran})" : '';

                $totalNominal = collect($bundleRows)->sum('nominal');
                $jumlahProposal = count($bundleRows);

                $seqOffset++;
                $baseSeq = PengajuanPencairanKas::count() + $seqOffset;
                $nomorPengajuan = 'PJR-SIPPM-'.date('Ym').'-'.str_pad((string) $baseSeq, 4, '0', STR_PAD_LEFT);
                while (PengajuanPencairanKas::where('nomor_pengajuan', $nomorPengajuan)->exists()) {
                    $baseSeq++;
                    $nomorPengajuan = 'PJR-SIPPM-'.date('Ym').'-'.str_pad((string) $baseSeq, 4, '0', STR_PAD_LEFT);
                }

                $sumberId = "{$periodeId}-".date('YmdHis').'-'.substr(uniqid('', true), -4);
                while (PengajuanPencairanKas::where('sumber_type', PengajuanPencairanKas::SUMBER_HIBAH_SIPPM)->where('sumber_id', $sumberId)->exists()) {
                    $sumberId = "{$periodeId}-".date('YmdHis').'-'.substr(uniqid('', true), -6);
                }

                $judulPengajuan = Str::limit(
                    "Bundle Hibah Internal SIPPM - {$namaPeriode}{$tahunAnggaran} ({$jumlahProposal} Proposal)",
                    255,
                    ''
                );
                $deskripsi = "Pengajuan pencairan dana Hibah Internal SIPPM untuk periode {$namaPeriode}{$tahunAnggaran} sebanyak {$jumlahProposal} proposal."
                    .(! empty($catatanBundle) ? " Catatan: {$catatanBundle}" : '');

                $sikeuPengajuan = PengajuanPencairanKas::create([
                    'nomor_pengajuan' => $nomorPengajuan,
                    'pemohon_id' => $actor->id,
                    'judul_pengajuan' => $judulPengajuan,
                    'deskripsi' => $deskripsi,
                    'nominal_diajukan' => $totalNominal,
                    'nominal_disetujui' => $totalNominal,
                    'jenis_pengajuan' => PengajuanPencairanKas::JENIS_KEGIATAN,
                    'kategori_pengajuan' => PengajuanPencairanKas::KATEGORI_NON_BARANG,
                    'sumber_type' => PengajuanPencairanKas::SUMBER_HIBAH_SIPPM,
                    'sumber_id' => $sumberId,
                    'status' => 'disetujui',
                    'approved_keuangan_by' => $actor->id,
                    'approved_keuangan_at' => now(),
                    'approved_direktur_by' => $actor->id,
                    'approved_direktur_at' => now(),
                    'kanal' => 'sippm_hibah',
                    'referensi_eksternal' => "sippm_hibah:periode:{$periodeId}",
                ]);

                foreach ($bundleRows as $entry) {
                    /** @var KontrakKegiatan $kontrak */
                    $kontrak = $entry['kontrak'];
                    $proposal = $kontrak->proposal;
                    $ketuaNama = $proposal->ketuaPegawai?->nama_lengkap ?? '-';
                    $kodeProp = $proposal->kode_proposal ?: $kontrak->nomor_kontrak;

                    PengajuanItem::create([
                        'pengajuan_id' => $sikeuPengajuan->id,
                        'nama_barang' => Str::limit("[Termin {$entry['termin_ke']}] {$kodeProp} - {$proposal->judul} ({$ketuaNama})", 255, ''),
                        'qty' => 1,
                        'satuan' => 'Proposal',
                        'harga_satuan' => $entry['nominal'],
                        'subtotal' => $entry['nominal'],
                        'keterangan' => "No. Kontrak: {$kontrak->nomor_kontrak}".(! empty($entry['catatan']) ? " | Catatan: {$entry['catatan']}" : ''),
                    ]);

                    PencairanDanaHibah::updateOrCreate(
                        ['kontrak_id' => $kontrak->id, 'termin_ke' => $entry['termin_ke']],
                        [
                            'periode_id' => $proposal->periode_id,
                            'sikeu_pengajuan_id' => $sikeuPengajuan->id,
                            'persen_pencairan' => $entry['persen_pencairan'],
                            'nominal' => $entry['nominal'],
                            'status' => 'pengajuan',
                            'status_termin' => 'waiting_disburse',
                            'catatan_pengajuan' => $entry['catatan'] ?? $catatanBundle,
                        ]
                    );
                }

                try {
                    AuditLogService::record(
                        module: 'SIPPM',
                        action: 'create',
                        tableName: 'sikeu_pengajuan_pencairan_kas',
                        recordId: $sikeuPengajuan->id,
                        newValues: [
                            'nomor_pengajuan' => $nomorPengajuan,
                            'periode_id' => $periodeId,
                            'jumlah_proposal' => $jumlahProposal,
                            'nominal_diajukan' => $totalNominal,
                        ]
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log bundle SIPPM: '.$e->getMessage());
                }

                $createdBundles[] = $sikeuPengajuan->fresh(['items']);
            }

            return $createdBundles;
        });
    }

    private function toRoman(int $month): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
            5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
            9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];

        return $map[$month] ?? 'I';
    }
}
