<?php

namespace App\Services\Sippm;

use App\Models\Sippm\PengumumanHibah;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PengumumanService
{
    public function __construct(
        private FileStorageService $files,
        private SippmPdfService $pdfService
    ) {
    }

    /**
     * Ambil daftar proposal yang sudah disetujui tahap 1 (Prodi) & tahap 2 (LPPM)
     * untuk otomatis ditampilkan pada halaman Pengumuman Hibah Internal.
     */
    public function getLolosProposals(array $filters = [])
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 50)));

        $query = ProposalKegiatan::query()
            ->with([
                'skema',
                'periode',
                'ketuaPegawai.unitKerja',
                'programStudi.fakultas',
            ]);

        if (! empty($filters['include_evaluasi_selesai']) && filter_var($filters['include_evaluasi_selesai'], FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('status', ['lolos', 'disetujui_admin', 'approved', 'revisi', 'ditolak']);
        } else {
            $query->whereIn('status', ['lolos', 'disetujui_admin', 'approved']);
        }

        if (! empty($filters['program_studi_id'])) {
            $query->where('program_studi_id', (int) $filters['program_studi_id']);
        }

        if (! empty($filters['jenis_kegiatan'])) {
            $query->where('jenis_kegiatan', $filters['jenis_kegiatan']);
        }

        if (! empty($filters['periode_id'])) {
            $query->where('periode_id', (int) $filters['periode_id']);
        }

        if (! empty($filters['tahun_anggaran'])) {
            $tahun = trim((string) $filters['tahun_anggaran']);
            $query->whereHas('periode', fn ($pq) => $pq->where('tahun_anggaran', 'like', "%{$tahun}%"));
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('kode_proposal', 'like', "%{$search}%")
                    ->orWhereHas('ketuaPegawai', function ($pq) use ($search): void {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%");
                    })
                    ->orWhereHas('programStudi', function ($psq) use ($search): void {
                        $psq->where('nama', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSort = ['created_at', 'tgl_penilaian_lppm', 'judul', 'anggaran_disetujui', 'id'];
        $rawSort = $filters['sort_by'] ?? 'created_at';
        $sortBy = in_array($rawSort, $allowedSort, true) ? $rawSort : 'created_at';
        $rawDir = $filters['sort_dir'] ?? $filters['sort_order'] ?? 'desc';
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        $paginator = $query->orderBy($sortBy, $sortDir)->paginate($perPage);
        $lockedIds = $this->getLockedLolosProposalIds();
        foreach ($paginator->items() as $item) {
            $item->setAttribute('is_pengumuman_locked', in_array((int) $item->id, $lockedIds, true));
        }

        return $paginator;
    }

    /**
     * Daftar ID proposal lolos yang sudah tercantum pada dokumen Pengumuman Proposal Lolos.
     *
     * @return list<int>
     */
    public function getLockedLolosProposalIds(): array
    {
        return PengumumanHibah::query()
            ->where('jenis_pengumuman', 'hasil_lolos')
            ->whereNotNull('lampiran_proposal_ids')
            ->pluck('lampiran_proposal_ids')
            ->flatten()
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Ubah anggaran_disetujui proposal lolos khusus pada halaman Pengumuman Hibah,
     * selama proposal belum diterbitkan dalam dokumen Pengumuman Proposal Lolos.
     */
    public function updateProposalAnggaranDisetujui(
        ProposalKegiatan $proposal,
        float $anggaranDisetujui,
        ?User $actor = null
    ): ProposalKegiatan {
        if (! in_array($proposal->status, ['lolos', 'disetujui_admin', 'approved'], true)) {
            abort(422, 'Anggaran disetujui hanya dapat diubah untuk proposal yang sudah dinyatakan lolos.');
        }

        $lockedIds = $this->getLockedLolosProposalIds();
        if (in_array((int) $proposal->id, $lockedIds, true)) {
            abort(422, 'Anggaran disetujui tidak dapat diubah karena dokumen Pengumuman Hibah untuk proposal ini sudah dibuat.');
        }

        return DB::transaction(function () use ($proposal, $anggaranDisetujui, $actor): ProposalKegiatan {
            $oldValues = $proposal->only(['anggaran_disetujui']);
            $proposal->update([
                'anggaran_disetujui' => $anggaranDisetujui,
            ]);

            $kontrak = $proposal->kontrak;
            if ($kontrak) {
                $kontrak->update(['dana_disetujui' => $anggaranDisetujui]);
                if (empty($kontrak->file_spk_ttd)) {
                    $pdfBytes = $this->pdfService->generateKontrakPdf($kontrak->fresh());
                    $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/kontrak/dokumen', 'pdf', private: true);
                    if (! empty($kontrak->file_kontrak)) {
                        $this->files->delete($kontrak->file_kontrak, private: true);
                    }
                    $kontrak->update(['file_kontrak' => $pdfPath]);
                }
            }

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'UPDATE_ANGGARAN_PENGUMUMAN',
                    tableName: $proposal->getTable(),
                    recordId: $proposal->id,
                    oldValues: $oldValues,
                    newValues: ['anggaran_disetujui' => $anggaranDisetujui],
                    actorId: $actor?->id
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log ubah anggaran pengumuman: '.$e->getMessage());
            }

            $fresh = $proposal->fresh(['skema', 'periode', 'ketuaPegawai.unitKerja', 'programStudi.fakultas']);
            $fresh?->setAttribute('is_pengumuman_locked', false);

            return $fresh;
        });
    }

    /**
     * Get active published announcement for lecturers.
     */
    public function getActiveAnnouncement(): ?PengumumanHibah
    {
        return PengumumanHibah::with(['programStudi', 'periode'])
            ->where('status', 'published')
            ->orderBy('published_at', 'desc')
            ->first();
    }

    /**
     * Get paginated announcements list for admin.
     */
    public function getAnnouncementsList(array $filters = [])
    {
        $query = PengumumanHibah::with(['periode', 'programStudi', 'creator']);

        if (! empty($filters['periode_id'])) {
            $query->where('periode_id', (int) $filters['periode_id']);
        }

        if (! empty($filters['tahun_anggaran'])) {
            $query->where('tahun_anggaran', 'like', '%' . trim((string) $filters['tahun_anggaran']) . '%');
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['jenis_pengumuman'])) {
            $query->where('jenis_pengumuman', $filters['jenis_pengumuman']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->where('nomor_surat', 'like', "%{$search}%")
                    ->orWhere('hal_surat', 'like', "%{$search}%");
            });
        }

        $allowedOrder = ['created_at', 'tgl_surat', 'tahun_anggaran', 'nomor_surat', 'hal_surat', 'status', 'id'];
        $rawOrder = $filters['orderBy'] ?? $filters['sort_by'] ?? 'created_at';
        $sortMap = ['judul' => 'hal_surat'];
        $mappedOrder = $sortMap[$rawOrder] ?? $rawOrder;
        $orderBy = in_array($mappedOrder, $allowedOrder, true) ? $mappedOrder : 'created_at';
        $rawDir = strtolower((string) ($filters['orderDir'] ?? $filters['sort_order'] ?? 'desc'));
        $orderDir = $rawDir === 'asc' ? 'asc' : 'desc';

        $perPage = min(100, max(1, (int) ($filters['limit'] ?? $filters['per_page'] ?? 15)));

        return $query->orderBy($orderBy, $orderDir)->paginate($perPage);
    }

    /**
     * Buat & langsung terbitkan Pengumuman Proposal Lolos (beserta generate PDF otomatis).
     */
    public function createAndPublishLolos(array $data, ?User $user = null): PengumumanHibah
    {
        return DB::transaction(function () use ($data, $user): PengumumanHibah {
            $tglSurat = $data['tgl_surat'] ?? now()->toDateString();
            $periode = ! empty($data['periode_id'])
                ? PeriodeHibah::find($data['periode_id'])
                : PeriodeHibah::where('is_active', true)->first();

            $tahunAnggaran = $data['tahun_anggaran']
                ?? $periode?->tahun_anggaran
                ?? Carbon::parse($tglSurat)->format('Y');

            $proposals = $this->resolveProposalsForLolos($data);

            $jenis = $data['jenis_kegiatan'] ?? null;
            $halDefault = match ($jenis) {
                'penelitian' => 'Pengumuman Proposal Penelitian Lolos Hibah Institusi '.$tahunAnggaran,
                'pengabdian' => 'Pengumuman Proposal PPM Lolos Hibah Institusi '.$tahunAnggaran,
                default => 'Pengumuman Proposal PPM Lolos Hibah Institusi '.$tahunAnggaran,
            };

            $tglBatasRevisi = $data['tgl_batas_revisi']
                ?? Carbon::parse($tglSurat)->addDay()->toDateString();

            $pengumuman = PengumumanHibah::create([
                'periode_id' => $data['periode_id'] ?? $periode?->id,
                'jenis_pengumuman' => 'hasil_lolos',
                'program_studi_id' => $data['program_studi_id'] ?? null,
                'jenis_kegiatan' => $jenis,
                'nomor_surat' => $data['nomor_surat'],
                'tgl_surat' => $tglSurat,
                'hal_surat' => ! empty($data['hal_surat']) ? $data['hal_surat'] : $halDefault,
                'tahun_anggaran' => $tahunAnggaran,
                'tujuan_yth' => ! empty($data['tujuan_yth'])
                    ? $data['tujuan_yth']
                    : ('Ibu/Bapak Dosen Pengusul PPM Hibah Institusi '.$tahunAnggaran),
                'tgl_buka_proposal' => $periode?->tgl_buka_proposal ?? $tglSurat,
                'tgl_tutup_proposal' => $periode?->tgl_tutup_proposal ?? $tglSurat,
                'tgl_batas_revisi' => $tglBatasRevisi,
                'nama_ketua_uppm' => $data['nama_ketua_uppm'],
                'nik_ketua_uppm' => $data['nik_ketua_uppm'] ?? null,
                'nama_direktur' => $data['nama_direktur'],
                'nik_direktur' => $data['nik_direktur'] ?? null,
                'status' => 'published',
                'lampiran_proposal_ids' => $proposals->pluck('id')->all(),
                'published_at' => now(),
                'created_by' => $user?->id,
            ]);

            $pdfBytes = $this->pdfService->generatePengumumanLolosPdf($pengumuman, $proposals);
            $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/pengumuman/lolos', 'pdf');
            $pengumuman->update(['file_draft_pdf_path' => $pdfPath]);

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'PUBLISH_PENGUMUMAN_LOLOS',
                    tableName: 'sippm_pengumuman_hibah',
                    recordId: $pengumuman->id,
                    oldValues: null,
                    newValues: $pengumuman->toArray()
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log pengumuman lolos: '.$e->getMessage());
            }

            return $pengumuman->fresh(['periode', 'programStudi', 'creator']);
        });
    }

    /**
     * Create a new draft announcement (Call for Proposals / hasil lolos).
     */
    public function createDraft(array $data, ?User $user = null): PengumumanHibah
    {
        return DB::transaction(function () use ($data, $user) {
            $jadwal = $data['lampiran_jadwal'] ?? [
                ['kegiatan' => 'Pengusulan Proposal', 'tgl_mulai' => $data['tgl_buka_proposal'], 'tgl_selesai' => $data['tgl_tutup_proposal']],
                ['kegiatan' => 'Seleksi Administrasi & Desk Evaluation', 'tgl_mulai' => $data['tgl_tutup_proposal'], 'tgl_selesai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 7 days'))],
                ['kegiatan' => 'Review Substansi oleh Reviewer', 'tgl_mulai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 8 days')), 'tgl_selesai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 14 days'))],
                ['kegiatan' => 'Penetapan Pemenang Hibah', 'tgl_mulai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 15 days')), 'tgl_selesai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 18 days'))],
                ['kegiatan' => 'Pelaksanaan & Monitoring Evaluasi (Monev)', 'tgl_mulai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 20 days')), 'tgl_selesai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 90 days'))],
                ['kegiatan' => 'Pengumpulan Laporan Akhir & Luaran', 'tgl_mulai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 91 days')), 'tgl_selesai' => date('Y-m-d', strtotime($data['tgl_tutup_proposal'].' + 100 days'))],
            ];

            $pengumuman = PengumumanHibah::create([
                'periode_id' => $data['periode_id'] ?? null,
                'jenis_pengumuman' => $data['jenis_pengumuman'] ?? 'penerimaan',
                'program_studi_id' => $data['program_studi_id'] ?? null,
                'jenis_kegiatan' => $data['jenis_kegiatan'] ?? null,
                'nomor_surat' => $data['nomor_surat'],
                'tgl_surat' => $data['tgl_surat'],
                'hal_surat' => $data['hal_surat'] ?? ('Penerimaan Proposal PPM Hibah Institusi Tahun '.$data['tahun_anggaran']),
                'tahun_anggaran' => $data['tahun_anggaran'],
                'tujuan_yth' => $data['tujuan_yth'] ?? "1. Ketua Program Studi\n2. Dosen di Politeknik Indonusa Surakarta",
                'kualifikasi_dosen' => $data['kualifikasi_dosen'] ?? 'Dosen ber-NIDN dan/atau Dosen belum ber-NIDN tetapi berstatus Dosen Tetap Yayasan',
                'kategori_pendanaan' => $data['kategori_pendanaan'] ?? 'Monotahun (dana riset dan dana luaran)',
                'tgl_buka_proposal' => $data['tgl_buka_proposal'],
                'tgl_tutup_proposal' => $data['tgl_tutup_proposal'],
                'tgl_batas_revisi' => $data['tgl_batas_revisi'] ?? null,
                'nama_ketua_uppm' => $data['nama_ketua_uppm'],
                'nik_ketua_uppm' => $data['nik_ketua_uppm'] ?? null,
                'nama_direktur' => $data['nama_direktur'],
                'nik_direktur' => $data['nik_direktur'] ?? null,
                'status' => 'draft',
                'lampiran_jadwal' => $jadwal,
                'lampiran_proposal_ids' => $data['lampiran_proposal_ids'] ?? null,
                'created_by' => $user?->id,
            ]);

            AuditLogService::record(
                module: 'SIPPM',
                action: 'CREATE_DRAFT_PENGUMUMAN_HIBAH',
                tableName: 'sippm_pengumuman_hibah',
                recordId: $pengumuman->id,
                oldValues: null,
                newValues: $pengumuman->toArray()
            );

            return $pengumuman;
        });
    }

    /**
     * Upload signed PDF document scan.
     */
    public function uploadSignedDocument(PengumumanHibah $pengumuman, $file): PengumumanHibah
    {
        $path = $this->files->store($file, 'sippm/pengumuman/signed');

        $oldValues = $pengumuman->toArray();
        $pengumuman->update([
            'file_signed_pdf_path' => $path,
            'status' => $pengumuman->status === 'published' ? 'published' : 'pending_scan',
        ]);

        AuditLogService::record(
            module: 'SIPPM',
            action: 'UPLOAD_SIGNED_PENGUMUMAN_HIBAH',
            tableName: 'sippm_pengumuman_hibah',
            recordId: $pengumuman->id,
            oldValues: $oldValues,
            newValues: $pengumuman->toArray()
        );

        return $pengumuman;
    }

    /**
     * Upload template proposal documents (mitra indonesia / mitra internasional).
     */
    public function uploadProposalTemplate(PengumumanHibah $pengumuman, string $type, $file): PengumumanHibah
    {
        if (! in_array($type, ['mitra_indo', 'mitra_intl'], true)) {
            throw new InvalidArgumentException("Tipe template harus 'mitra_indo' atau 'mitra_intl'.");
        }

        $path = $this->files->store($file, 'sippm/templates');
        $field = $type === 'mitra_indo' ? 'file_template_mitra_indo_path' : 'file_template_mitra_intl_path';

        $pengumuman->update([$field => $path]);

        return $pengumuman;
    }

    /**
     * Publish Announcement:
     * - Jika hasil_lolos -> generate file PDF Pengumuman Proposal Lolos otomatis dari proposal yang lolos.
     * - Jika penerimaan -> aktifkan periode pengusulan proposal.
     */
    public function publishAnnouncement(PengumumanHibah $pengumuman): PengumumanHibah
    {
        return DB::transaction(function () use ($pengumuman) {
            $oldValues = $pengumuman->toArray();

            if ($pengumuman->jenis_pengumuman === 'hasil_lolos') {
                $proposals = $this->resolveProposalsForLolos([
                    'proposal_ids' => $pengumuman->lampiran_proposal_ids,
                    'program_studi_id' => $pengumuman->program_studi_id,
                    'jenis_kegiatan' => $pengumuman->jenis_kegiatan,
                    'periode_id' => $pengumuman->periode_id,
                ]);

                $pdfBytes = $this->pdfService->generatePengumumanLolosPdf($pengumuman, $proposals);
                $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/pengumuman/lolos', 'pdf');

                $pengumuman->update([
                    'lampiran_proposal_ids' => $proposals->pluck('id')->all(),
                    'file_draft_pdf_path' => $pdfPath,
                    'status' => 'published',
                    'published_at' => now(),
                ]);
            } else {
                PeriodeHibah::where('is_active', true)->update(['is_active' => false]);

                $periode = PeriodeHibah::create([
                    'tahun_anggaran' => $pengumuman->tahun_anggaran,
                    'nama_gelombang' => $pengumuman->hal_surat,
                    'tgl_buka_proposal' => $pengumuman->tgl_buka_proposal,
                    'tgl_tutup_proposal' => $pengumuman->tgl_tutup_proposal,
                    'is_active' => true,
                ]);

                $proposals = $this->resolveProposalsForLolos([
                    'program_studi_id' => $pengumuman->program_studi_id,
                    'jenis_kegiatan' => $pengumuman->jenis_kegiatan,
                    'periode_id' => $pengumuman->periode_id,
                ]);

                $updateFields = [
                    'periode_id' => $periode->id,
                    'status' => 'published',
                    'published_at' => now(),
                ];

                if ($proposals->isNotEmpty()) {
                    $pdfBytes = $this->pdfService->generatePengumumanLolosPdf($pengumuman, $proposals);
                    $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/pengumuman/lolos', 'pdf');
                    $updateFields['file_draft_pdf_path'] = $pdfPath;
                    $updateFields['lampiran_proposal_ids'] = $proposals->pluck('id')->all();
                }

                $pengumuman->update($updateFields);
            }

            AuditLogService::record(
                module: 'SIPPM',
                action: 'PUBLISH_PENGUMUMAN_HIBAH',
                tableName: 'sippm_pengumuman_hibah',
                recordId: $pengumuman->id,
                oldValues: $oldValues,
                newValues: $pengumuman->toArray()
            );

            return $pengumuman->fresh(['periode', 'programStudi', 'creator']);
        });
    }

    public function getLolosPdfBytes(PengumumanHibah $pengumuman): string
    {
        if (! empty($pengumuman->file_draft_pdf_path) && $this->files->exists($pengumuman->file_draft_pdf_path)) {
            $tmp = $this->files->temporaryLocalPath($pengumuman->file_draft_pdf_path);

            return (string) file_get_contents($tmp);
        }

        $proposals = $this->resolveProposalsForLolos([
            'proposal_ids' => $pengumuman->lampiran_proposal_ids,
            'program_studi_id' => $pengumuman->program_studi_id,
            'jenis_kegiatan' => $pengumuman->jenis_kegiatan,
            'periode_id' => $pengumuman->periode_id,
        ]);

        return $this->pdfService->generatePengumumanLolosPdf($pengumuman, $proposals);
    }

    /**
     * @return Collection<int, ProposalKegiatan>
     */
    private function resolveProposalsForLolos(array $criteria): Collection
    {
        $query = ProposalKegiatan::query()
            ->with(['ketuaPegawai', 'programStudi', 'skema']);

        if (! empty($criteria['proposal_ids']) && is_array($criteria['proposal_ids'])) {
            $query->whereIn('id', array_map('intval', $criteria['proposal_ids']));
        } else {
            $query->whereIn('status', ['lolos', 'disetujui_admin', 'approved']);

            if (! empty($criteria['program_studi_id'])) {
                $query->where('program_studi_id', (int) $criteria['program_studi_id']);
            }
            if (! empty($criteria['jenis_kegiatan'])) {
                $query->where('jenis_kegiatan', $criteria['jenis_kegiatan']);
            }
            if (! empty($criteria['periode_id'])) {
                $query->where('periode_id', (int) $criteria['periode_id']);
            }
        }

        return $query->orderBy('id', 'asc')->get();
    }
}
