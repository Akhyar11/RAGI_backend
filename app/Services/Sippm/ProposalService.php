<?php

namespace App\Services\Sippm;

use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\AnggotaKegiatan;
use App\Models\Sippm\LogbookKegiatan;
use App\Models\Sippm\ProposalDana;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\ProposalLuaran;
use App\Models\Sippm\ProposalMataKuliah;
use App\Models\Sippm\ProposalMitra;
use App\Models\Sippm\ReviewerKegiatan;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProposalService
{
    public function __construct(
        private FileStorageService $files,
        private ?SdgClassifierService $sdgClassifier = null
    ) {
    }

    private function sdgClassifier(): SdgClassifierService
    {
        return $this->sdgClassifier ??= app(SdgClassifierService::class);
    }

    public function isLppmAdmin(User $user): bool
    {
        return $user->getSippmScopedProdiIds() === null;
    }

    public function isProdiReviewerAdmin(User $user): bool
    {
        return $user->hasRole('admin_sippm_prodi')
            || $user->hasRole('kaprodi')
            || $user->hasRole('wakil_prodi')
            || $user->sippmAdminProdis()->where('is_active', true)->exists();
    }

    public function resolveUserPegawaiId(User $user): ?int
    {
        $id = $user->pegawai?->id ?? Pegawai::where('user_id', $user->id)->value('id');

        return $id ? (int) $id : null;
    }

    public function canAccessProposal(User $user, ProposalKegiatan $proposal): bool
    {
        if ($this->isLppmAdmin($user)) {
            return true;
        }

        if ($user->hasRole('reviewer_eksternal_sippm')) {
            $extId = $user->sippmReviewerEksternal()->where('is_active', true)->value('id');
            if ($extId && (int) $proposal->reviewer_eksternal_id === (int) $extId && $proposal->status !== 'draft') {
                return true;
            }
        }

        if ($user->hasRole('reviewer_sippm') && $proposal->status !== 'draft') {
            return true;
        }

        if ($this->isProdiReviewerAdmin($user)) {
            $scopedProdis = $user->getSippmScopedProdiIds();
            if ($scopedProdis !== null && $proposal->program_studi_id && $scopedProdis->contains((int) $proposal->program_studi_id)) {
                return true;
            }
        }

        $pegawaiId = $this->resolveUserPegawaiId($user);
        if (! $pegawaiId) {
            return false;
        }

        if ((int) $proposal->ketua_pegawai_id === $pegawaiId) {
            return true;
        }

        if ($proposal->reviewer()->where('reviewer_pegawai_id', $pegawaiId)->exists()) {
            return true;
        }

        return $proposal->anggota()->where('pegawai_id', $pegawaiId)->exists();
    }

    public function getPaginatedProposals(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? $filters['limit'] ?? 15)));

        $query = ProposalKegiatan::with([
            'skema',
            'periode',
            'ketuaPegawai.unitKerja',
            'programStudi',
            'anggota.pegawai',
            'anggota.mahasiswa',
            'mitra.tipeMitra',
            'mitra.jenisMitra',
            'targetLuaran.kategoriLuaran',
            'targetLuaran.jenisLuaran',
            'sumberDana.sumberDana',
            'mataKuliahIntegrasi.mataKuliah',
            'mataKuliahIntegrasi.programStudi',
        ]);

        // Scope data:
        // - Global Admin LPPM: melihat semua proposal.
        // - Reviewer SIPPM (institusi): melihat semua proposal non-draft + proposal miliknya.
        // - Admin SIPPM Prodi / Kaprodi: melihat proposal prodi binaannya + proposal di mana namanya tercantum.
        // - Dosen biasa: hanya melihat proposal di mana namanya tercantum (ketua atau anggota).
        if (! $this->isLppmAdmin($user)) {
            $pegawaiId = $this->resolveUserPegawaiId($user);
            $isInstitutionReviewer = $user->hasRole('reviewer_sippm');
            $scopedProdis = $this->isProdiReviewerAdmin($user) ? ($user->getSippmScopedProdiIds() ?? collect()) : collect();

            if (! $pegawaiId && $scopedProdis->isEmpty() && ! $isInstitutionReviewer) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($q) use ($pegawaiId, $scopedProdis, $isInstitutionReviewer) {
                    $applied = false;
                    if ($isInstitutionReviewer) {
                        $q->where('status', '!=', 'draft');
                        $applied = true;
                    }
                    if ($scopedProdis->isNotEmpty()) {
                        $method = $applied ? 'orWhereIn' : 'whereIn';
                        $q->{$method}('program_studi_id', $scopedProdis->all());
                        $applied = true;
                    }
                    if ($pegawaiId) {
                        $method = $applied ? 'orWhere' : 'where';
                        $q->{$method}(function ($pq) use ($pegawaiId) {
                            $pq->where('ketua_pegawai_id', $pegawaiId)
                               ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $pegawaiId))
                               ->orWhereHas('reviewer', fn ($rq) => $rq->where('reviewer_pegawai_id', $pegawaiId));
                        });
                    }
                });
            }
        } else {
            if (! empty($filters['ketua_pegawai_id'])) {
                $query->where('ketua_pegawai_id', (int) $filters['ketua_pegawai_id']);
            }
            if (! empty($filters['pegawai_id'])) {
                $pegawaiFilter = (int) $filters['pegawai_id'];
                $query->where(function ($q) use ($pegawaiFilter) {
                    $q->where('ketua_pegawai_id', $pegawaiFilter)
                      ->orWhereHas('anggota', fn ($aq) => $aq->where('pegawai_id', $pegawaiFilter));
                });
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                  ->orWhere('kode_proposal', 'like', "%{$search}%")
                  ->orWhere('rumpun_ilmu', 'like', "%{$search}%")
                  ->orWhere('tempat_pengabdian', 'like', "%{$search}%")
                  ->orWhereHas('ketuaPegawai', function ($kq) use ($search) {
                      $kq->where('nama_lengkap', 'like', "%{$search}%")
                         ->orWhere('nip', 'like', "%{$search}%");
                  })
                  ->orWhereHas('anggota.pegawai', function ($aq) use ($search) {
                      $aq->where('nama_lengkap', 'like', "%{$search}%");
                  });
            });
        }

        if (! empty($filters['jenis_kegiatan']) && $filters['jenis_kegiatan'] !== 'all') {
            $jenis = $filters['jenis_kegiatan'];
            $query->where(function ($q) use ($jenis) {
                $q->where('jenis_kegiatan', $jenis)
                  ->orWhere(function ($sq) use ($jenis) {
                      $sq->whereNull('jenis_kegiatan')
                         ->whereHas('skema', fn ($skq) => $skq->where('tipe', $jenis));
                  });
            });
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $statusMap = [
                'submitted' => ['submitted', 'diajukan'],
                'under_review' => ['under_review', 'plot_reviewer', 'penilaian'],
                'revision' => ['revision', 'revisi'],
                'approved' => ['approved', 'lolos'],
                'rejected' => ['rejected', 'ditolak'],
                'contracted' => ['contracted', 'berjalan'],
                'completed' => ['completed', 'selesai'],
            ];
            $status = $filters['status'];
            if (isset($statusMap[$status])) {
                $query->whereIn('status', $statusMap[$status]);
            } else {
                $query->where('status', $status);
            }
        }

        if (! empty($filters['skema_id'])) {
            $query->where('skema_id', (int) $filters['skema_id']);
        }
        if (! empty($filters['periode_id'])) {
            $query->where('periode_id', (int) $filters['periode_id']);
        }
        if (! empty($filters['program_studi_id'])) {
            $query->where('program_studi_id', (int) $filters['program_studi_id']);
        }
        if (! empty($filters['sdg_goal'])) {
            $query->whereJsonContains('sdg_goals', (int) $filters['sdg_goal']);
        }

        $allowedSort = ['created_at', 'judul', 'anggaran_diajukan', 'status', 'jenis_kegiatan', 'tgl_mulai', 'id'];
        $requestedSort = $filters['sort_by'] ?? $filters['orderBy'] ?? 'created_at';
        $sortBy = in_array($requestedSort, $allowedSort, true) ? $requestedSort : 'created_at';
        $rawDir = strtolower((string) ($filters['sort_dir'] ?? $filters['sort_order'] ?? $filters['orderDir'] ?? 'desc'));
        $sortDir = $rawDir === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortDir)->paginate($perPage);
    }

    /**
     * Create a new proposal with full SIPPM team, mitra, luaran, sumber dana, and SIAKAD integration.
     */
    public function createProposal(
        array $data,
        ?UploadedFile $fileProposal = null,
        array $ktmFiles = [],
        array $suratPermintaanFiles = [],
        array $suratPernyataanFiles = []
    ): ProposalKegiatan {
        return DB::transaction(function () use ($data, $fileProposal, $ktmFiles, $suratPermintaanFiles, $suratPernyataanFiles) {
            $year = date('Y');
            $prefix = ($data['jenis_kegiatan'] ?? 'penelitian') === 'pengabdian' ? 'PKM' : 'PRP';
            $count = ProposalKegiatan::withTrashed()->whereYear('created_at', $year)->count() + 1;
            $kodeProposal = $prefix . '-' . $year . '-' . str_pad((string) $count, 3, '0', STR_PAD_LEFT);
            while (ProposalKegiatan::withTrashed()->where('kode_proposal', $kodeProposal)->exists()) {
                $count++;
                $kodeProposal = $prefix . '-' . $year . '-' . str_pad((string) $count, 3, '0', STR_PAD_LEFT);
            }

            $filePath = $fileProposal
                ? $this->files->store($fileProposal, 'sippm/proposal', private: true)
                : null;

            $primaryMkId = $data['mata_kuliah_id']
                ?? ($data['mata_kuliah_integrasi'][0]['mata_kuliah_id'] ?? null);

            $initialStatus = in_array($data['status'] ?? null, ['draft', 'diajukan'], true)
                ? $data['status']
                : 'draft';

            $sdgGoals = $this->sdgClassifier()->normalizeGoals($data['sdg_goals'] ?? null);
            if ($sdgGoals === []) {
                $sdgGoals = $this->sdgClassifier()->classify(
                    $data['judul'] ?? null,
                    $data['abstrak'] ?? null,
                    $data['rumpun_ilmu'] ?? null,
                    $data['jenis_kegiatan'] ?? 'penelitian'
                );
            }

            $proposal = ProposalKegiatan::create([
                'periode_id' => (int) $data['periode_id'],
                'skema_id' => ! empty($data['skema_id']) ? (int) $data['skema_id'] : null,
                'ketua_pegawai_id' => (int) $data['ketua_pegawai_id'],
                'program_studi_id' => ! empty($data['program_studi_id']) ? (int) $data['program_studi_id'] : null,
                'mitra_kerjasama_id' => $data['mitra_kerjasama_id'] ?? null,
                'mata_kuliah_id' => $primaryMkId ? (int) $primaryMkId : null,
                'kode_proposal' => $kodeProposal,
                'jenis_kegiatan' => $data['jenis_kegiatan'] ?? 'penelitian',
                'judul' => $data['judul'],
                'abstrak' => $data['abstrak'],
                'rumpun_ilmu' => $data['rumpun_ilmu'] ?? null,
                'kelompok_ilmu' => $data['kelompok_ilmu'] ?? null,
                'sdg_goals' => $sdgGoals,
                'target_tkt' => $data['target_tkt'] ?? 1,
                'anggaran_diajukan' => $data['anggaran_diajukan'],
                'tgl_mulai' => $data['tgl_mulai'] ?? null,
                'tgl_selesai' => $data['tgl_selesai'] ?? null,
                'tempat_pengabdian' => $data['tempat_pengabdian'] ?? null,
                'alamat_pengabdian' => $data['alamat_pengabdian'] ?? null,
                'provinsi' => $data['provinsi'] ?? null,
                'kabupaten_kota' => $data['kabupaten_kota'] ?? null,
                'kecamatan' => $data['kecamatan'] ?? null,
                'kelurahan_desa' => $data['kelurahan_desa'] ?? null,
                'file_proposal' => $filePath,
                'status' => $initialStatus,
            ]);

            $this->syncAnggota($proposal, (int) $data['ketua_pegawai_id'], $data['anggota'] ?? [], $ktmFiles);
            $this->syncMitra($proposal, $data['mitra'] ?? [], $suratPermintaanFiles, $suratPernyataanFiles);
            $this->syncLuaran($proposal, $data['target_luaran'] ?? []);
            $this->syncSumberDana($proposal, $data['sumber_dana'] ?? []);
            $this->syncMataKuliah($proposal, $data['mata_kuliah_integrasi'] ?? []);

            if ($initialStatus === 'diajukan') {
                $this->validateReadinessForSubmission($proposal);
            }

            try {
                AuditLogService::record(
                    module: 'sippm',
                    action: 'create',
                    tableName: $proposal->getTable(),
                    recordId: $proposal->id,
                    oldValues: null,
                    newValues: ['kode_proposal' => $proposal->kode_proposal, 'jenis_kegiatan' => $proposal->jenis_kegiatan, 'judul' => $proposal->judul]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log ProposalKegiatan: '.$e->getMessage());
            }

            return $proposal->load($this->detailRelations());
        });
    }

    /**
     * Update existing proposal details and optional child collections.
     */
    public function updateProposal(
        ProposalKegiatan $proposal,
        array $data,
        ?UploadedFile $fileProposal = null,
        array $ktmFiles = [],
        array $suratPermintaanFiles = [],
        array $suratPernyataanFiles = []
    ): ProposalKegiatan {
        return DB::transaction(function () use ($proposal, $data, $fileProposal, $ktmFiles, $suratPermintaanFiles, $suratPernyataanFiles) {
            $oldValues = $proposal->getOriginal();

            $scalarFields = [
                'periode_id', 'skema_id', 'ketua_pegawai_id', 'program_studi_id',
                'mitra_kerjasama_id', 'mata_kuliah_id', 'jenis_kegiatan', 'judul',
                'abstrak', 'rumpun_ilmu', 'kelompok_ilmu', 'sdg_goals', 'target_tkt', 'anggaran_diajukan',
                'tgl_mulai', 'tgl_selesai',
                'tempat_pengabdian', 'alamat_pengabdian', 'provinsi',
                'kabupaten_kota', 'kecamatan', 'kelurahan_desa', 'status',
            ];

            $updatePayload = [];
            foreach ($scalarFields as $field) {
                if (array_key_exists($field, $data)) {
                    $updatePayload[$field] = $field === 'sdg_goals'
                        ? $this->sdgClassifier()->normalizeGoals($data[$field])
                        : $data[$field];
                }
            }

            if (
                $proposal->status === 'revisi'
                && $proposal->revisi_dari_stage === 'eksternal'
                && ($updatePayload['status'] ?? null) === 'diajukan'
            ) {
                $updatePayload['status'] = 'lolos_administrasi';
                $updatePayload['revisi_dari_stage'] = null;
            } elseif (($updatePayload['status'] ?? null) === 'diajukan') {
                $updatePayload['revisi_dari_stage'] = null;
            }

            if ($fileProposal) {
                $oldPath = $proposal->file_proposal;
                $updatePayload['file_proposal'] = $this->files->store($fileProposal, 'sippm/proposal', private: true);
                if ($oldPath && $oldPath !== 'dokumen_proposal_usulan.pdf') {
                    $this->files->delete($oldPath);
                }
            }

            if (array_key_exists('mata_kuliah_integrasi', $data) && ! isset($updatePayload['mata_kuliah_id'])) {
                $firstMkId = $data['mata_kuliah_integrasi'][0]['mata_kuliah_id'] ?? null;
                $updatePayload['mata_kuliah_id'] = $firstMkId ? (int) $firstMkId : null;
            }

            if (! empty($updatePayload)) {
                $proposal->update($updatePayload);
            }

            if (array_key_exists('anggota', $data)) {
                $proposal->anggota()->delete();
                $this->syncAnggota($proposal, (int) ($proposal->ketua_pegawai_id), $data['anggota'] ?? [], $ktmFiles);
            }
            if (array_key_exists('mitra', $data)) {
                $proposal->mitra()->delete();
                $this->syncMitra($proposal, $data['mitra'] ?? [], $suratPermintaanFiles, $suratPernyataanFiles);
            }
            if (array_key_exists('target_luaran', $data)) {
                $proposal->targetLuaran()->delete();
                $this->syncLuaran($proposal, $data['target_luaran'] ?? []);
            }
            if (array_key_exists('sumber_dana', $data)) {
                $proposal->sumberDana()->delete();
                $this->syncSumberDana($proposal, $data['sumber_dana'] ?? []);
            }
            if (array_key_exists('mata_kuliah_integrasi', $data)) {
                $proposal->mataKuliahIntegrasi()->delete();
                $this->syncMataKuliah($proposal, $data['mata_kuliah_integrasi'] ?? []);
            }

            $newValues = $proposal->getChanges();
            if (! empty($newValues)) {
                try {
                    AuditLogService::record(
                        module: 'sippm',
                        action: 'update',
                        tableName: $proposal->getTable(),
                        recordId: $proposal->id,
                        oldValues: $oldValues,
                        newValues: $newValues
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log ProposalKegiatan: '.$e->getMessage());
                }
            }

            return $proposal->fresh($this->detailRelations());
        });
    }

    public function deleteProposal(ProposalKegiatan $proposal): void
    {
        DB::transaction(function () use ($proposal) {
            try {
                AuditLogService::record(
                    module: 'sippm',
                    action: 'delete',
                    tableName: $proposal->getTable(),
                    recordId: $proposal->id,
                    oldValues: $proposal->getOriginal(),
                    newValues: null
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log ProposalKegiatan: '.$e->getMessage());
            }
            $proposal->delete();
        });
    }

    /**
     * Add logbook entry to proposal.
     */
    public function addLogbookEntry(ProposalKegiatan $proposal, array $data, $user): LogbookKegiatan
    {
        $logbook = DB::transaction(function () use ($proposal, $data) {
            return LogbookKegiatan::create([
                'proposal_id' => $proposal->id,
                'tgl_kegiatan' => $data['tgl_kegiatan'],
                'persentase_capaian' => $data['persentase_capaian'],
                'uraian_kegiatan' => $data['uraian_kegiatan'],
                'hambatan' => $data['hambatan'] ?? null,
                'status_verifikasi' => 'pending',
            ]);
        });

        try {
            AuditLogService::record(
                module: 'sippm',
                action: 'create',
                tableName: $logbook->getTable(),
                recordId: $logbook->id,
                oldValues: null,
                newValues: $logbook->toArray()
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log LogbookKegiatan: '.$e->getMessage());
        }

        return $logbook;
    }

    /**
     * Submit proposal from draft/revisi.
     * Revisi dari tahap eksternal langsung kembali ke Tahap 3 (`lolos_administrasi`), bukan mengulang Tahap 1/2.
     */
    public function submitProposal(ProposalKegiatan $proposal): ProposalKegiatan
    {
        $this->validateReadinessForSubmission($proposal);

        $nextStatus = ($proposal->status === 'revisi' && $proposal->revisi_dari_stage === 'eksternal')
            ? 'lolos_administrasi'
            : 'diajukan';

        $proposal->update([
            'status' => $nextStatus,
            'revisi_dari_stage' => null,
        ]);

        return $proposal->fresh($this->detailRelations());
    }

    private function validateReadinessForSubmission(ProposalKegiatan $proposal): void
    {
        $errors = [];

        if (empty(trim((string) $proposal->abstrak))) {
            $errors['abstrak'] = ['Ringkasan / abstrak proposal wajib diisi sebelum diajukan.'];
        }
        if ($proposal->anggota()->count() === 0) {
            $errors['anggota'] = ['Minimal 1 anggota tim pelaksana wajib tercantum.'];
        }
        if ($proposal->jenis_kegiatan === 'pengabdian') {
            if (empty(trim((string) $proposal->tempat_pengabdian))) {
                $errors['tempat_pengabdian'] = ['Nama tempat pengabdian wajib diisi untuk proposal pengabdian.'];
            }
            if (empty(trim((string) $proposal->alamat_pengabdian))) {
                $errors['alamat_pengabdian'] = ['Alamat lokasi pengabdian wajib diisi untuk proposal pengabdian.'];
            }
            if ($proposal->mitra()->count() === 0) {
                $errors['mitra'] = ['Proposal pengabdian wajib mencantumkan minimal 1 mitra kegiatan.'];
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Assign reviewer to proposal (LPPM Admin).
     * Otomatis menyinkronkan role SSO `reviewer_sippm` ke akun user pegawai (tanpa menghapus role lain).
     */
    public function assignReviewer(ProposalKegiatan $proposal, int $reviewerPegawaiId): ReviewerKegiatan
    {
        return DB::transaction(function () use ($proposal, $reviewerPegawaiId) {
            $reviewer = ReviewerKegiatan::create([
                'proposal_id' => $proposal->id,
                'reviewer_pegawai_id' => $reviewerPegawaiId,
                'tgl_penugasan' => now(),
                'status_review' => 'pending',
            ]);

            $proposal->update(['status' => 'plot_reviewer']);

            $pegawaiUserId = Pegawai::whereKey($reviewerPegawaiId)->value('user_id');
            if ($pegawaiUserId) {
                $reviewerUser = User::find($pegawaiUserId);
                $reviewerRole = \App\Models\Role::where('slug', 'reviewer_sippm')->first();
                if ($reviewerUser && $reviewerRole) {
                    $reviewerUser->roles()->syncWithoutDetaching([$reviewerRole->id]);
                }
            }

            return $reviewer->load(['proposal', 'reviewerPegawai']);
        });
    }

    public function detailRelations(): array
    {
        return [
            'skema',
            'periode',
            'ketuaPegawai.unitKerja',
            'programStudi',
            'anggota.pegawai',
            'anggota.mahasiswa',
            'anggota.programStudi',
            'mitra.tipeMitra',
            'mitra.jenisMitra',
            'targetLuaran.kategoriLuaran',
            'targetLuaran.jenisLuaran',
            'sumberDana.sumberDana',
            'mataKuliahIntegrasi.mataKuliah',
            'mataKuliahIntegrasi.programStudi',
            'reviewer.reviewerPegawai.user',
            'reviewer.penilaian',
            'reviewerEksternal.user',
            'kontrak.pencairanDana',
            'kontrak.laporan',
            'publikasi',
            'hkiDanBuku',
        ];
    }

    /**
     * Fetch active courses (Mata Kuliah) for a student from SIAKAD for Grade Conversion integration.
     */
    public function getActiveMataKuliahForMahasiswa(int $mahasiswaId): array
    {
        if (DB::getSchemaBuilder()->hasTable('siakad_krs') && DB::getSchemaBuilder()->hasTable('siakad_krs_detail') && DB::getSchemaBuilder()->hasTable('siakad_mata_kuliah')) {
            $courses = DB::table('siakad_krs_detail')
                ->join('siakad_krs', 'siakad_krs_detail.krs_id', '=', 'siakad_krs.id')
                ->join('siakad_jadwal_kelas', 'siakad_krs_detail.kelas_id', '=', 'siakad_jadwal_kelas.id')
                ->join('siakad_mata_kuliah', 'siakad_jadwal_kelas.mata_kuliah_id', '=', 'siakad_mata_kuliah.id')
                ->where('siakad_krs.mahasiswa_id', $mahasiswaId)
                ->where('siakad_krs_detail.status', 'aktif')
                ->select(
                    'siakad_mata_kuliah.id as mata_kuliah_id',
                    'siakad_mata_kuliah.kode_mk',
                    'siakad_mata_kuliah.nama as nama_mk',
                    'siakad_mata_kuliah.total_sks',
                    'siakad_jadwal_kelas.nama_kelas'
                )
                ->get();

            if ($courses->isNotEmpty()) {
                return $courses->toArray();
            }
        }

        return [];
    }

    public function getTendikReference(?string $search = null): array
    {
        $query = Pegawai::where('jenis_pegawai', 'tendik')
            ->where('status', 'aktif')
            ->select('id', 'nip', 'nama_lengkap', 'jenis_pegawai', 'unit_kerja_id');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('nama_lengkap')->limit(50)->get()->toArray();
    }

    public function getDosenReference(?string $search = null): array
    {
        $query = Pegawai::with('unitKerja')
            ->where('jenis_pegawai', 'dosen')
            ->where('status', 'aktif');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        $prodis = ProgramStudi::where('is_active', true)->get();

        return $query->orderBy('nama_lengkap')->limit(50)->get()->map(function ($p) use ($prodis) {
            $unitNama = $p->unitKerja->nama_unit ?? $p->unitKerja->nama ?? null;
            $matchedProdi = $unitNama
                ? $prodis->first(fn ($pr) => str_contains(strtolower($unitNama), strtolower($pr->nama)) || str_contains(strtolower($pr->nama), strtolower($unitNama)))
                : null;

            return [
                'id' => $p->id,
                'nip' => $p->nip,
                'nama_lengkap' => $p->nama_lengkap,
                'jenis_pegawai' => $p->jenis_pegawai,
                'prodi' => $matchedProdi?->nama ?? $unitNama ?? '',
                'program_studi_id' => $matchedProdi?->id,
            ];
        })->toArray();
    }

    public function getProgramStudiReference(?string $search = null): array
    {
        $query = ProgramStudi::where('is_active', true);
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('kode_prodi', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('nama')->get(['id', 'kode_prodi', 'nama', 'jenjang'])->toArray();
    }

    public function getMahasiswaReference(?string $search = null): array
    {
        $query = Mahasiswa::with('programStudi')
            ->where('status', Mahasiswa::STATUS_AKTIF);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nim', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('nama_lengkap')->limit(30)->get()->map(function ($m) {
            return [
                'id' => $m->id,
                'nim' => $m->nim,
                'nama_lengkap' => $m->nama_lengkap,
                'program_studi_id' => $m->program_studi_id,
                'program_studi_nama' => $m->programStudi?->nama,
                'email' => $m->email,
                'telepon' => $m->telepon,
            ];
        })->toArray();
    }

    public function getMataKuliahReference(?string $search = null): array
    {
        $query = MataKuliah::with('kurikulum.programStudi')->where('is_active', true);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('kode_mk', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('nama')->limit(40)->get()->map(function ($mk) {
            return [
                'id' => $mk->id,
                'kode_mk' => $mk->kode_mk,
                'nama_mk' => $mk->nama,
                'total_sks' => $mk->total_sks,
                'program_studi_id' => $mk->kurikulum?->program_studi_id,
                'program_studi_nama' => $mk->kurikulum?->programStudi?->nama,
            ];
        })->toArray();
    }

    private function syncAnggota(ProposalKegiatan $proposal, int $ketuaPegawaiId, array $anggotaList, array $ktmFiles): void
    {
        $ketuaAlreadyIncluded = false;
        foreach ($anggotaList as $item) {
            if (($item['jenis_tim'] ?? '') === 'dosen' && (int) ($item['pegawai_id'] ?? 0) === $ketuaPegawaiId) {
                $ketuaAlreadyIncluded = true;
                break;
            }
        }

        if (! $ketuaAlreadyIncluded) {
            AnggotaKegiatan::create([
                'proposal_id' => $proposal->id,
                'jenis_tim' => 'dosen',
                'pegawai_id' => $ketuaPegawaiId,
                'peran_dalam_tim' => 'Ketua Pengusul',
                'tugas_kegiatan' => 'Ketua Pengusul & Penanggung Jawab Kegiatan',
            ]);
        }

        foreach ($anggotaList as $idx => $anggota) {
            $jenisTim = $anggota['jenis_tim'] ?? ($anggota['jenis_anggota'] ?? 'dosen');
            $memberPegawaiId = ! empty($anggota['pegawai_id']) ? (int) $anggota['pegawai_id'] : null;

            $ktmPath = $anggota['file_ktm_path'] ?? null;
            if (isset($ktmFiles[$idx]) && $ktmFiles[$idx] instanceof UploadedFile) {
                $ktmPath = $this->files->store($ktmFiles[$idx], 'sippm/proposal/ktm', private: true);
            }

            AnggotaKegiatan::create([
                'proposal_id' => $proposal->id,
                'jenis_tim' => $jenisTim,
                'pegawai_id' => $memberPegawaiId,
                'mahasiswa_id' => ! empty($anggota['mahasiswa_id']) ? (int) $anggota['mahasiswa_id'] : null,
                'nim_mahasiswa' => $anggota['nim_mahasiswa'] ?? null,
                'nama_mahasiswa' => $anggota['nama_mahasiswa'] ?? null,
                'program_studi_id' => ! empty($anggota['program_studi_id']) ? (int) $anggota['program_studi_id'] : null,
                'mata_kuliah_id' => ! empty($anggota['mata_kuliah_id']) ? (int) $anggota['mata_kuliah_id'] : null,
                'nama_eksternal' => $anggota['nama_eksternal'] ?? null,
                'instansi_eksternal' => $anggota['instansi_eksternal'] ?? null,
                'nidn_eksternal' => $anggota['nidn_eksternal'] ?? null,
                'nik_eksternal' => $anggota['nik_eksternal'] ?? null,
                'alamat_eksternal' => $anggota['alamat_eksternal'] ?? null,
                'email_eksternal' => $anggota['email_eksternal'] ?? null,
                'telepon_eksternal' => $anggota['telepon_eksternal'] ?? null,
                'whatsapp_eksternal' => $anggota['whatsapp_eksternal'] ?? null,
                'file_ktm_path' => $ktmPath,
                'peran_dalam_tim' => $anggota['peran_dalam_tim'] ?? ($anggota['peran'] ?? 'Anggota'),
                'tugas_kegiatan' => $anggota['tugas_kegiatan'] ?? null,
            ]);
        }
    }

    private function syncMitra(
        ProposalKegiatan $proposal,
        array $mitraList,
        array $suratPermintaanFiles,
        array $suratPernyataanFiles
    ): void {
        foreach ($mitraList as $idx => $mitra) {
            $permintaanPath = $mitra['file_surat_permintaan_path'] ?? null;
            if (isset($suratPermintaanFiles[$idx]) && $suratPermintaanFiles[$idx] instanceof UploadedFile) {
                $permintaanPath = $this->files->store($suratPermintaanFiles[$idx], 'sippm/proposal/mitra', private: true);
            }

            $pernyataanPath = $mitra['file_surat_pernyataan_path'] ?? null;
            if (isset($suratPernyataanFiles[$idx]) && $suratPernyataanFiles[$idx] instanceof UploadedFile) {
                $pernyataanPath = $this->files->store($suratPernyataanFiles[$idx], 'sippm/proposal/mitra', private: true);
            }

            ProposalMitra::create([
                'proposal_id' => $proposal->id,
                'tipe_mitra_id' => ! empty($mitra['tipe_mitra_id']) ? (int) $mitra['tipe_mitra_id'] : null,
                'jenis_mitra_id' => ! empty($mitra['jenis_mitra_id']) ? (int) $mitra['jenis_mitra_id'] : null,
                'nama_mitra' => $mitra['nama_mitra'],
                'nama_pimpinan' => $mitra['nama_pimpinan'] ?? null,
                'jabatan_pimpinan' => $mitra['jabatan_pimpinan'] ?? null,
                'alamat_mitra' => $mitra['alamat_mitra'] ?? null,
                'jarak_mitra_pt' => isset($mitra['jarak_mitra_pt']) && $mitra['jarak_mitra_pt'] !== '' ? (float) $mitra['jarak_mitra_pt'] : null,
                'kontribusi_pendanaan' => $mitra['kontribusi_pendanaan'] ?? null,
                'bidang_masalah' => $mitra['bidang_masalah'] ?? null,
                'file_surat_permintaan_path' => $permintaanPath,
                'file_surat_pernyataan_path' => $pernyataanPath,
            ]);
        }
    }

    private function syncLuaran(ProposalKegiatan $proposal, array $luaranList): void
    {
        foreach ($luaranList as $luaran) {
            ProposalLuaran::create([
                'proposal_id' => $proposal->id,
                'kategori_luaran_id' => ! empty($luaran['kategori_luaran_id']) ? (int) $luaran['kategori_luaran_id'] : null,
                'jenis_luaran_id' => ! empty($luaran['jenis_luaran_id']) ? (int) $luaran['jenis_luaran_id'] : null,
                'deskripsi' => $luaran['deskripsi'],
                'link_luaran' => $luaran['link_luaran'] ?? null,
                'file_luaran_path' => $luaran['file_luaran_path'] ?? null,
            ]);
        }
    }

    private function syncSumberDana(ProposalKegiatan $proposal, array $danaList): void
    {
        foreach ($danaList as $dana) {
            ProposalDana::create([
                'proposal_id' => $proposal->id,
                'sumber_dana_id' => ! empty($dana['sumber_dana_id']) ? (int) $dana['sumber_dana_id'] : null,
                'jumlah' => (float) ($dana['jumlah'] ?? 0),
                'keterangan' => $dana['keterangan'] ?? null,
            ]);
        }
    }

    private function syncMataKuliah(ProposalKegiatan $proposal, array $mkList): void
    {
        foreach ($mkList as $mk) {
            ProposalMataKuliah::create([
                'proposal_id' => $proposal->id,
                'mata_kuliah_id' => ! empty($mk['mata_kuliah_id']) ? (int) $mk['mata_kuliah_id'] : null,
                'program_studi_id' => ! empty($mk['program_studi_id']) ? (int) $mk['program_studi_id'] : null,
                'kode_mata_kuliah' => $mk['kode_mata_kuliah'] ?? null,
                'nama_mata_kuliah' => $mk['nama_mata_kuliah'] ?? null,
                'deskripsi' => $mk['deskripsi'] ?? null,
            ]);
        }
    }
}
