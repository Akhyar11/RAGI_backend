<?php

namespace App\Services\Sippm;

use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\MonevHibah;
use App\Models\Sippm\PencairanDanaHibah;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class MonevHibahService
{
    public function __construct(
        private SippmPdfService $pdfService,
        private FileStorageService $files,
        private ProposalService $proposalService
    ) {
    }

    /**
     * Pastikan kontrak yang Termin 1 sudah dicairkan memiliki entri MonevHibah & PDF otomatis.
     */
    public function ensureMonevForDisbursedProposal(KontrakKegiatan $kontrak, ?User $actor = null): MonevHibah
    {
        return DB::transaction(function () use ($kontrak, $actor): MonevHibah {
            $kontrak->loadMissing(['proposal.periode', 'proposal.ketuaPegawai', 'proposal.programStudi', 'proposal.mitra']);
            $proposal = $kontrak->proposal;

            $existing = MonevHibah::where('kontrak_id', $kontrak->id)->first();
            if ($existing) {
                $needsPdf = empty($existing->file_monev_pdf_path)
                    || ! $this->files->exists($existing->file_monev_pdf_path, private: true);

                if ($needsPdf) {
                    $pdfBytes = $this->pdfService->generateMonevPdf($existing);
                    $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/monev/dokumen', 'pdf', private: true);
                    $existing->update(['file_monev_pdf_path' => $pdfPath]);
                }

                return $existing->fresh(['proposal.periode', 'proposal.ketuaPegawai', 'proposal.programStudi', 'proposal.skema', 'proposal.mitra', 'kontrak']);
            }

            $lokasiParts = array_filter([
                $proposal?->tempat_pengabdian,
                $proposal?->alamat_pengabdian,
            ]);

            $jenisLabel = ($proposal?->jenis_kegiatan === 'pengabdian') ? 'pengabdian kepada masyarakat' : 'penelitian';

            $monev = MonevHibah::create([
                'proposal_id' => $kontrak->proposal_id,
                'kontrak_id' => $kontrak->id,
                'tanggal_pelaksanaan' => $kontrak->tgl_mulai?->toDateString() ?? $proposal?->tgl_mulai?->toDateString() ?? now()->toDateString(),
                'bidang_keahlian' => $proposal?->rumpun_ilmu ?: '-',
                'lokasi_jenis' => 'lapangan',
                'nama_alamat_lokasi' => ! empty($lokasiParts) ? implode(', ', $lokasiParts) : '-',
                'cara_pemantauan' => 'wawancara',
                'capaian_tahapan' => 'pelaksanaan',
                'persentase_capaian' => 50,
                'kesesuaian_waktu' => true,
                'publikasi_ada' => false,
                'judul_artikel' => $proposal?->judul,
                'potensi_hki' => 'tidak_ada',
                'status_bahan_ajar' => 'tidak_ada',
                'penilaian_umum' => "Kegiatan {$jenisLabel} telah dicairkan dana termin 1 dan berjalan sesuai jadwal pelaksanaan.",
                'pemonev_user_id' => $actor?->id,
                'pemonev_nama' => $actor?->name ?: 'Tim Pemonev UPPM',
                'tanggal_monev' => now()->toDateString(),
                'status_monev' => 'draft',
            ]);

            $pdfBytes = $this->pdfService->generateMonevPdf($monev);
            $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/monev/dokumen', 'pdf', private: true);
            $monev->update(['file_monev_pdf_path' => $pdfPath]);

            return $monev->fresh(['proposal.periode', 'proposal.ketuaPegawai', 'proposal.programStudi', 'proposal.skema', 'proposal.mitra', 'kontrak']);
        });
    }

    /**
     * Sinkronisasi seluruh kontrak yang Termin 1-nya sudah cair agar otomatis muncul di Monev Hibah.
     */
    public function syncDisbursedTermin1ToMonev(): void
    {
        $kontrakIds = PencairanDanaHibah::query()
            ->where('termin_ke', 1)
            ->where(function ($q): void {
                $q->where('status', 'cair')
                    ->orWhere('status_termin', 'already_disburse');
            })
            ->pluck('kontrak_id')
            ->unique()
            ->values();

        if ($kontrakIds->isEmpty()) {
            return;
        }

        $existingKontrakIds = MonevHibah::query()
            ->whereIn('kontrak_id', $kontrakIds)
            ->pluck('kontrak_id')
            ->all();

        $missingIds = $kontrakIds->diff($existingKontrakIds)->values();
        if ($missingIds->isEmpty()) {
            return;
        }

        $kontraks = KontrakKegiatan::query()
            ->whereIn('id', $missingIds)
            ->get();

        foreach ($kontraks as $kontrak) {
            $this->ensureMonevForDisbursedProposal($kontrak);
        }
    }

    public function getPaginatedMonev(User $user, array $filters = []): LengthAwarePaginator
    {
        $this->syncDisbursedTermin1ToMonev();

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));

        $query = MonevHibah::query()
            ->with([
                'proposal.periode',
                'proposal.skema',
                'proposal.ketuaPegawai',
                'proposal.programStudi',
                'proposal.mitra',
                'kontrak.pencairanDana',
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

        if (! empty($filters['status_monev']) && $filters['status_monev'] !== 'all') {
            $query->where('status_monev', (string) $filters['status_monev']);
        }

        if (! empty($filters['capaian_tahapan']) && $filters['capaian_tahapan'] !== 'all') {
            $query->where('capaian_tahapan', (string) $filters['capaian_tahapan']);
        }

        if (isset($filters['kesesuaian_waktu']) && $filters['kesesuaian_waktu'] !== '' && $filters['kesesuaian_waktu'] !== 'all') {
            $query->where('kesesuaian_waktu', filter_var($filters['kesesuaian_waktu'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->whereHas('kontrak', fn ($kq) => $kq->where('nomor_kontrak', 'like', "%{$search}%"))
                    ->orWhereHas('proposal', function ($pq) use ($search): void {
                        $pq->where('judul', 'like', "%{$search}%")
                            ->orWhere('kode_proposal', 'like', "%{$search}%")
                            ->orWhereHas('ketuaPegawai', fn ($kq) => $kq->where('nama_lengkap', 'like', "%{$search}%"));
                    });
            });
        }

        $allowedSort = ['id', 'created_at', 'tanggal_monev', 'persentase_capaian', 'tanggal_pelaksanaan', 'status_monev'];
        $rawSort = $filters['sort_by'] ?? $filters['order_by'] ?? 'id';
        $sortBy = in_array($rawSort, $allowedSort, true) ? $rawSort : 'id';
        $rawDir = $filters['sort_order'] ?? $filters['order_dir'] ?? 'desc';
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortDir)->paginate($perPage);
    }

    public function findForUser(int $id, User $user): MonevHibah
    {
        $monev = MonevHibah::with([
            'proposal.periode',
            'proposal.skema',
            'proposal.ketuaPegawai',
            'proposal.programStudi',
            'proposal.mitra',
            'kontrak.pencairanDana',
        ])->findOrFail($id);

        if ($monev->proposal) {
            abort_unless(
                $this->proposalService->canAccessProposal($user, $monev->proposal),
                403,
                'Anda tidak memiliki hak akses terhadap data Monev Hibah ini.'
            );
        }

        return $monev;
    }

    public function updateMonev(int $id, array $data, User $actor): MonevHibah
    {
        return DB::transaction(function () use ($id, $data, $actor): MonevHibah {
            $monev = MonevHibah::findOrFail($id);

            $oldValues = $monev->only([
                'capaian_tahapan',
                'persentase_capaian',
                'kesesuaian_waktu',
                'penilaian_umum',
                'pemonev_nama',
                'tanggal_monev',
            ]);

            $payload = $data;
            $payload['pemonev_user_id'] = $actor->id;
            if (empty($payload['pemonev_nama'])) {
                $payload['pemonev_nama'] = $monev->pemonev_nama ?: $actor->name;
            }
            if (empty($payload['tanggal_monev'])) {
                $payload['tanggal_monev'] = now()->toDateString();
            }
            $payload['status_monev'] = 'selesai';
            if (empty($monev->monev_completed_at)) {
                $payload['monev_completed_at'] = now();
            }

            $monev->update($payload);

            if (! empty($monev->file_monev_pdf_path)) {
                $this->files->delete($monev->file_monev_pdf_path, private: true);
            }

            $pdfBytes = $this->pdfService->generateMonevPdf($monev->fresh());
            $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/monev/dokumen', 'pdf', private: true);
            $monev->update(['file_monev_pdf_path' => $pdfPath]);

            $this->markTermin2ReadyForDisbursement($monev);

            try {
                AuditLogService::record(
                    module: 'SIPPM',
                    action: 'update',
                    tableName: 'sippm_monev_hibah',
                    recordId: $monev->id,
                    oldValues: $oldValues,
                    newValues: $monev->getChanges()
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log MonevHibah: '.$e->getMessage());
            }

            return $monev->fresh([
                'proposal.periode',
                'proposal.skema',
                'proposal.ketuaPegawai',
                'proposal.programStudi',
                'proposal.mitra',
                'kontrak.pencairanDana',
            ]);
        });
    }

    /**
     * Setelah proposal dilaksanakan Monev, ubah status Termin 2 menjadi siap dicairkan
     * (menunggu diajukan ke SIKEU, alur sama dengan Termin 1).
     */
    public function markTermin2ReadyForDisbursement(MonevHibah $monev): ?PencairanDanaHibah
    {
        $monev->loadMissing(['proposal', 'kontrak']);
        $kontrak = $monev->kontrak;
        if (! $kontrak) {
            return null;
        }

        $existingT2 = PencairanDanaHibah::query()
            ->where('kontrak_id', $kontrak->id)
            ->where('termin_ke', 2)
            ->first();

        if ($existingT2 && (
            $existingT2->status === 'cair'
            || $existingT2->status_termin === 'already_disburse'
            || ! empty($existingT2->sikeu_pengajuan_id)
        )) {
            return $existingT2;
        }

        $nominalT2 = round(((float) ($kontrak->dana_disetujui ?? 0)) * 0.30, 2);

        return PencairanDanaHibah::updateOrCreate(
            ['kontrak_id' => $kontrak->id, 'termin_ke' => 2],
            [
                'periode_id' => $monev->proposal?->periode_id,
                'persen_pencairan' => 30.00,
                'nominal' => $nominalT2,
                'status' => 'disetujui',
                'status_termin' => 'waiting_disburse',
                'catatan_verifikasi' => 'Proposal sudah dilaksanakan Monev. Dana Termin 2 (30%) siap dicairkan.',
            ]
        );
    }

    /**
     * @return array{bytes: string, filename: string}
     */
    public function getMonevPdfBytes(int $id, User $user): array
    {
        $monev = $this->findForUser($id, $user);

        $safeKode = preg_replace('/[^A-Za-z0-9\-_]/', '_', $monev->proposal?->kode_proposal ?: 'monev-'.$monev->id);
        $filename = "Instrumen_Monev_{$safeKode}.pdf";

        if (! empty($monev->file_monev_pdf_path) && $this->files->exists($monev->file_monev_pdf_path, private: true)) {
            $tmp = $this->files->temporaryLocalPath($monev->file_monev_pdf_path, private: true);

            return [
                'bytes' => (string) file_get_contents($tmp),
                'filename' => $filename,
            ];
        }

        $pdfBytes = $this->pdfService->generateMonevPdf($monev);
        $pdfPath = $this->files->storeContents($pdfBytes, 'sippm/monev/dokumen', 'pdf', private: true);
        $monev->update(['file_monev_pdf_path' => $pdfPath]);

        return [
            'bytes' => $pdfBytes,
            'filename' => $filename,
        ];
    }
}
