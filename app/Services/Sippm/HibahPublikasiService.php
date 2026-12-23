<?php

namespace App\Services\Sippm;

use App\Models\Module;
use App\Models\Sikeu\PengajuanItem;
use App\Models\Sikeu\PengajuanPencairanKas;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HibahPublikasi;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Notifications\SystemNotificationService;
use App\Services\Storage\FileStorageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HibahPublikasiService
{
    public function __construct(
        protected FileStorageService $files
    ) {}

    public function canVerify(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasRole('admin')
            || $user->hasRole('admin_lppm')
            || $user->hasPermission('sippm.hibah_publikasi.verify');
    }

    public function matchesJabatan(Pegawai $pegawai, string $jenisHibah): bool
    {
        $pegawai->loadMissing('jabatanFungsional');
        $nama = strtolower(trim((string) ($pegawai->jabatanFungsional?->nama ?? '')));
        if ($nama === '') {
            return false;
        }

        if ($jenisHibah === HibahPublikasi::JENIS_SYARAT_LK_GB) {
            return str_contains($nama, 'lektor') && ! str_contains($nama, 'lektor kepala');
        }

        if ($jenisHibah === HibahPublikasi::JENIS_KEWAJIBAN_LK) {
            return str_contains($nama, 'lektor kepala')
                || str_contains($nama, 'guru besar')
                || str_contains($nama, 'profesor');
        }

        return false;
    }

    public function canSeeMenu(User $user, string $jenisHibah): bool
    {
        if ($this->canVerify($user)) {
            return true;
        }

        $pegawai = $user->pegawai()->with('jabatanFungsional')->first();
        if (! $pegawai || ! $this->matchesJabatan($pegawai, $jenisHibah)) {
            return false;
        }

        if ($jenisHibah === HibahPublikasi::JENIS_SYARAT_LK_GB) {
            $alreadyApproved = HibahPublikasi::query()
                ->where('pegawai_id', $pegawai->id)
                ->where('jenis_hibah', HibahPublikasi::JENIS_SYARAT_LK_GB)
                ->whereIn('status', [HibahPublikasi::STATUS_DISETUJUI, HibahPublikasi::STATUS_CAIR])
                ->exists();

            if ($alreadyApproved) {
                return false;
            }
        }

        return true;
    }

    public function getEligibilitySummary(User $user, string $jenisHibah): array
    {
        $isVerifier = $this->canVerify($user);
        $pegawai = $user->pegawai()->with('jabatanFungsional')->first();
        $jabatanNama = $pegawai?->jabatanFungsional?->nama;
        $jabatanEligible = $pegawai ? $this->matchesJabatan($pegawai, $jenisHibah) : false;

        $hasApprovedLifetime = false;
        $hasPending = false;
        $lastApprovedYear = null;
        $nextEligibleYear = null;
        $canSubmit = false;
        $reason = null;

        if (! $pegawai) {
            $reason = $isVerifier
                ? 'Anda masuk sebagai Admin UPPM / Verifikator.'
                : 'Akun Anda belum terhubung dengan data pegawai SIMPEG.';
        } else {
            $hasPending = HibahPublikasi::query()
                ->where('pegawai_id', $pegawai->id)
                ->where('jenis_hibah', $jenisHibah)
                ->where('status', HibahPublikasi::STATUS_MENUNGGU_VERIFIKASI)
                ->exists();

            $latestApproved = HibahPublikasi::query()
                ->where('pegawai_id', $pegawai->id)
                ->where('jenis_hibah', $jenisHibah)
                ->whereIn('status', [HibahPublikasi::STATUS_DISETUJUI, HibahPublikasi::STATUS_CAIR])
                ->orderByDesc('tahun_disetujui')
                ->orderByDesc('verified_at')
                ->first();

            if ($jenisHibah === HibahPublikasi::JENIS_SYARAT_LK_GB) {
                $hasApprovedLifetime = (bool) $latestApproved;
                if (! $jabatanEligible) {
                    $reason = 'Menu Publikasi Syarat LK/GB hanya tersedia untuk dosen dengan jabatan fungsional Lektor.';
                } elseif ($hasApprovedLifetime) {
                    $reason = 'Anda sudah pernah lolos Hibah Publikasi Syarat LK/GB. Pengajuan ini hanya dapat dilakukan 1 kali seumur hidup.';
                } elseif ($hasPending) {
                    $reason = 'Anda masih memiliki pengajuan Publikasi Syarat LK/GB yang sedang menunggu verifikasi Admin UPPM.';
                } else {
                    $canSubmit = true;
                }
            } else {
                if ($latestApproved) {
                    $lastApprovedYear = (int) ($latestApproved->tahun_disetujui
                        ?? $latestApproved->verified_at?->year
                        ?? $latestApproved->created_at->year);
                    $nextEligibleYear = $lastApprovedYear + HibahPublikasi::KEWAJIBAN_LK_COOLDOWN_YEARS;
                }

                if (! $jabatanEligible) {
                    $reason = 'Menu Publikasi Kewajiban LK hanya tersedia untuk dosen dengan jabatan fungsional Lektor Kepala ke atas.';
                } elseif ($hasPending) {
                    $reason = 'Anda masih memiliki pengajuan Publikasi Kewajiban LK yang sedang menunggu verifikasi Admin UPPM.';
                } elseif ($nextEligibleYear !== null && now()->year < $nextEligibleYear) {
                    $reason = "Anda sudah menerima Hibah Publikasi Kewajiban LK pada tahun {$lastApprovedYear}. Pengajuan berikutnya dapat dilakukan mulai tahun {$nextEligibleYear} (3 tahun sekali).";
                } else {
                    $canSubmit = true;
                }
            }
        }

        $canAccessPage = $isVerifier || ($jabatanEligible && ! ($jenisHibah === HibahPublikasi::JENIS_SYARAT_LK_GB && $hasApprovedLifetime));

        return [
            'jenis_hibah' => $jenisHibah,
            'jenis_hibah_label' => HibahPublikasi::JENIS_LABELS[$jenisHibah] ?? $jenisHibah,
            'allowed_indexing' => HibahPublikasi::allowedIndexingFor($jenisHibah),
            'is_verifier' => $isVerifier,
            'pegawai_id' => $pegawai?->id,
            'nama_lengkap' => $pegawai?->nama_lengkap ?? $user->name,
            'jabatan_fungsional' => $jabatanNama,
            'jabatan_eligible' => $jabatanEligible,
            'can_access_page' => $canAccessPage,
            'can_submit' => $canSubmit,
            'has_approved_lifetime' => $hasApprovedLifetime,
            'has_pending' => $hasPending,
            'last_approved_year' => $lastApprovedYear,
            'next_eligible_year' => $nextEligibleYear,
            'reason' => $reason,
            'bank_info' => [
                'nama_bank' => $pegawai?->nama_bank,
                'nomor_rekening' => $pegawai?->nomor_rekening,
                'nama_rekening' => $pegawai?->nama_rekening ?: $pegawai?->nama_lengkap,
            ],
        ];
    }

    public function assertCanAccessJenis(User $user, string $jenisHibah): void
    {
        if ($this->canVerify($user)) {
            return;
        }

        $summary = $this->getEligibilitySummary($user, $jenisHibah);
        if (! $summary['can_access_page']) {
            throw new AuthorizationException(
                $summary['reason'] ?: 'Anda tidak memiliki hak akses ke menu Hibah Publikasi ini.'
            );
        }
    }

    public function getEligiblePublikasi(User $user, string $jenisHibah, ?string $search = null): EloquentCollection
    {
        $this->assertCanAccessJenis($user, $jenisHibah);

        $pegawai = $user->pegawai;
        if (! $pegawai) {
            return new EloquentCollection();
        }

        $allowedIndexing = HibahPublikasi::allowedIndexingFor($jenisHibah);

        $lockedQuery = HibahPublikasi::query()
            ->whereIn('status', [
                HibahPublikasi::STATUS_MENUNGGU_VERIFIKASI,
                HibahPublikasi::STATUS_DISETUJUI,
                HibahPublikasi::STATUS_CAIR,
            ]);

        $lockedPubIds = (clone $lockedQuery)->pluck('publikasi_id')->filter()->unique()->values()->all();
        $lockedTitles = (clone $lockedQuery)
            ->pluck('judul_publikasi_snapshot')
            ->map(fn ($title) => mb_strtolower(trim((string) $title)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $query = PublikasiIlmiah::query()
            ->where('pegawai_id', $pegawai->id)
            ->where(function ($q) {
                $q->where('is_verified_lppm', true)
                    ->orWhere('status_verifikasi', 'verified');
            })
            ->whereIn('indexing', $allowedIndexing);

        if ($lockedPubIds !== []) {
            $query->whereNotIn('id', $lockedPubIds);
        }

        if ($lockedTitles !== []) {
            $placeholders = implode(',', array_fill(0, count($lockedTitles), '?'));
            $query->whereRaw("LOWER(TRIM(judul_artikel)) NOT IN ({$placeholders})", $lockedTitles);
        }

        if (! empty($search)) {
            $s = trim($search);
            $query->where(function ($q) use ($s) {
                $q->where('judul_artikel', 'like', "%{$s}%")
                    ->orWhere('nama_jurnal_prosiding', 'like', "%{$s}%")
                    ->orWhere('doi', 'like', "%{$s}%");
            });
        }

        return $query->orderByDesc('tgl_terbit')->orderByDesc('id')->get();
    }

    public function getPaginated(User $user, string $jenisHibah, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $this->assertCanAccessJenis($user, $jenisHibah);

        $query = HibahPublikasi::with([
            'pegawai:id,user_id,nip,nidn,nama_lengkap,unit_kerja_id,jabatan_fungsional_id,nama_bank,nomor_rekening,nama_rekening',
            'pegawai.unitKerja:id,nama',
            'pegawai.jabatanFungsional:id,nama',
            'publikasi:id,judul_artikel,nama_jurnal_prosiding,indexing,jenis_publikasi,volume_issue_tahun,tgl_terbit,doi,url_artikel,file_artikel,is_verified_lppm,status_verifikasi',
            'verifier:id,name,email',
            'sikeuPengajuan:id,nomor_pengajuan,status,nominal_disetujui,tanggal_pencairan,bukti_pencairan_path',
        ])->where('jenis_hibah', $jenisHibah);

        if (! $this->canVerify($user)) {
            $pegawaiId = $user->pegawai?->id;
            if (! $pegawaiId) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('pegawai_id', $pegawaiId);
            }
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['indexing']) && $filters['indexing'] !== 'all') {
            $query->where('indexing_snapshot', $filters['indexing']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('kode_pengajuan', 'like', "%{$search}%")
                    ->orWhere('judul_publikasi_snapshot', 'like', "%{$search}%")
                    ->orWhere('indexing_snapshot', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($pq) use ($search) {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSort = ['id', 'kode_pengajuan', 'judul_publikasi_snapshot', 'indexing_snapshot', 'status', 'nominal_disetujui', 'verified_at', 'created_at'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'created_at';
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->orderBy('id', 'desc')->paginate($perPage);
    }

    public function getDetail(User $user, int $id): HibahPublikasi
    {
        $hibah = HibahPublikasi::with([
            'pegawai:id,user_id,nip,nidn,nama_lengkap,unit_kerja_id,jabatan_fungsional_id,nama_bank,nomor_rekening,nama_rekening',
            'pegawai.unitKerja:id,nama',
            'pegawai.jabatanFungsional:id,nama',
            'user:id,name,email',
            'publikasi:id,pegawai_id,judul_artikel,nama_jurnal_prosiding,indexing,jenis_publikasi,volume_issue_tahun,tgl_terbit,doi,url_artikel,file_artikel,publisher,is_verified_lppm,status_verifikasi',
            'verifier:id,name,email',
            'sikeuPengajuan:id,nomor_pengajuan,status,nominal_diajukan,nominal_disetujui,tanggal_pencairan,bukti_pencairan_path,nama_bank_penerima,nomor_rekening_penerima,nama_rekening_penerima',
        ])->findOrFail($id);

        if (! $this->canVerify($user)) {
            $this->assertCanAccessJenis($user, $hibah->jenis_hibah);
            $pegawaiId = $user->pegawai?->id;
            if (! $pegawaiId || (int) $hibah->pegawai_id !== (int) $pegawaiId) {
                throw new AuthorizationException('Anda tidak memiliki hak akses untuk melihat pengajuan hibah publikasi ini.');
            }
        }

        return $hibah;
    }

    public function create(User $user, string $jenisHibah, array $data, UploadedFile $dokumenPendukung): HibahPublikasi
    {
        $summary = $this->getEligibilitySummary($user, $jenisHibah);
        if (! $summary['jabatan_eligible']) {
            throw new AuthorizationException($summary['reason']);
        }
        if ($jenisHibah === HibahPublikasi::JENIS_SYARAT_LK_GB && $summary['has_approved_lifetime']) {
            throw new AuthorizationException($summary['reason']);
        }
        if (! $summary['can_submit']) {
            throw ValidationException::withMessages([
                'jenis_hibah' => [$summary['reason'] ?: 'Anda belum memenuhi syarat untuk mengajukan hibah publikasi ini.'],
            ]);
        }

        $pegawai = $user->pegawai()->with('jabatanFungsional')->firstOrFail();

        return DB::transaction(function () use ($user, $pegawai, $jenisHibah, $data, $dokumenPendukung): HibahPublikasi {
            $publikasi = PublikasiIlmiah::findOrFail((int) $data['publikasi_id']);

            if ((int) $publikasi->pegawai_id !== (int) $pegawai->id) {
                throw ValidationException::withMessages([
                    'publikasi_id' => ['Publikasi yang dipilih bukan milik Anda.'],
                ]);
            }

            $isVerifiedUppm = (bool) $publikasi->is_verified_lppm || $publikasi->status_verifikasi === 'verified';
            if (! $isVerifiedUppm) {
                throw ValidationException::withMessages([
                    'publikasi_id' => ['Hanya publikasi yang sudah terverifikasi oleh UPPM yang dapat diajukan.'],
                ]);
            }

            $allowedIndexing = HibahPublikasi::allowedIndexingFor($jenisHibah);
            if (! in_array($publikasi->indexing, $allowedIndexing, true)) {
                throw ValidationException::withMessages([
                    'publikasi_id' => ['Indeks publikasi tidak memenuhi syarat untuk skema hibah ini.'],
                ]);
            }

            $normalizedTitle = mb_strtolower(trim((string) $publikasi->judul_artikel));
            $duplicateTitle = HibahPublikasi::query()
                ->whereIn('status', [
                    HibahPublikasi::STATUS_MENUNGGU_VERIFIKASI,
                    HibahPublikasi::STATUS_DISETUJUI,
                    HibahPublikasi::STATUS_CAIR,
                ])
                ->where(function ($q) use ($publikasi, $normalizedTitle) {
                    $q->where('publikasi_id', $publikasi->id)
                        ->orWhereRaw('LOWER(TRIM(judul_publikasi_snapshot)) = ?', [$normalizedTitle]);
                })
                ->exists();

            if ($duplicateTitle) {
                throw ValidationException::withMessages([
                    'publikasi_id' => ['Judul publikasi ini sudah pernah diajukan atau telah diterima sebelumnya dan tidak dapat diajukan kembali.'],
                ]);
            }

            $storedPath = $this->files->store($dokumenPendukung, 'sippm/hibah-publikasi', private: true);
            $kodePengajuan = $this->generateKodePengajuan($jenisHibah);

            $hibah = HibahPublikasi::create([
                'kode_pengajuan' => $kodePengajuan,
                'jenis_hibah' => $jenisHibah,
                'pegawai_id' => $pegawai->id,
                'user_id' => $user->id,
                'publikasi_id' => $publikasi->id,
                'judul_publikasi_snapshot' => $publikasi->judul_artikel,
                'indexing_snapshot' => $publikasi->indexing,
                'jabatan_fungsional_snapshot' => $pegawai->jabatanFungsional?->nama ?? '-',
                'dokumen_pendukung_path' => $storedPath,
                'dokumen_pendukung_nama' => $dokumenPendukung->getClientOriginalName(),
                'catatan_pengusul' => ! empty($data['catatan_pengusul']) ? trim((string) $data['catatan_pengusul']) : null,
                'status' => HibahPublikasi::STATUS_MENUNGGU_VERIFIKASI,
            ]);

            $this->recordAudit('create_hibah_publikasi', $hibah->id, [], $hibah->getAttributes());
            $this->scheduleSubmittedToAdminUppm($hibah->id);

            return $this->getDetail($user, $hibah->id);
        });
    }

    public function verify(User $actor, int $id, array $data): HibahPublikasi
    {
        if (! $this->canVerify($actor)) {
            throw new AuthorizationException('Hanya Admin UPPM yang berhak memverifikasi pengajuan hibah publikasi.');
        }

        return DB::transaction(function () use ($actor, $id, $data): HibahPublikasi {
            $hibah = HibahPublikasi::with(['pegawai.jabatanFungsional', 'user', 'publikasi'])->lockForUpdate()->findOrFail($id);

            if ($hibah->status !== HibahPublikasi::STATUS_MENUNGGU_VERIFIKASI) {
                throw ValidationException::withMessages([
                    'status' => ['Pengajuan hibah publikasi ini sudah diverifikasi sebelumnya.'],
                ]);
            }

            $oldValues = $hibah->getOriginal();
            $action = $data['action'];

            if ($action === 'tolak') {
                $hibah->update([
                    'status' => HibahPublikasi::STATUS_DITOLAK,
                    'nominal_disetujui' => null,
                    'catatan_verifikasi' => trim((string) $data['catatan_verifikasi']),
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                ]);

                $hibah->refresh();
                $this->recordAudit('reject_hibah_publikasi', $hibah->id, $oldValues, $hibah->getChanges());
                $this->scheduleVerificationToDosen($hibah->id, false);

                return $this->getDetail($actor, $hibah->id);
            }

            $nominal = (float) ($data['nominal_disetujui'] ?? 0);
            if ($nominal <= 0) {
                throw ValidationException::withMessages([
                    'nominal_disetujui' => ['Nominal yang disetujui harus lebih besar dari Rp 0.'],
                ]);
            }

            $sikeuPengajuan = $this->createSikeuPengajuan($hibah, $nominal, $actor);

            $hibah->update([
                'status' => HibahPublikasi::STATUS_DISETUJUI,
                'nominal_disetujui' => $nominal,
                'catatan_verifikasi' => ! empty($data['catatan_verifikasi']) ? trim((string) $data['catatan_verifikasi']) : null,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'tahun_disetujui' => now()->year,
                'sikeu_pengajuan_id' => $sikeuPengajuan->id,
            ]);

            $hibah->refresh();
            $this->recordAudit('approve_hibah_publikasi', $hibah->id, $oldValues, $hibah->getChanges());
            $this->scheduleVerificationToDosen($hibah->id, true);
            $this->scheduleApprovedToSikeu($hibah->id);

            return $this->getDetail($actor, $hibah->id);
        });
    }

    public function getDokumenPendukungDownloadUrl(User $user, int $id): array
    {
        $hibah = $this->getDetail($user, $id);
        if (empty($hibah->dokumen_pendukung_path)) {
            throw ValidationException::withMessages([
                'dokumen' => ['Dokumen pendukung belum diunggah.'],
            ]);
        }

        $this->recordAudit('download_dokumen_hibah_publikasi', $hibah->id, [], ['downloaded_at' => now()->toIso8601String()]);

        return [
            'kode_pengajuan' => $hibah->kode_pengajuan,
            'nama_file' => $hibah->dokumen_pendukung_nama ?: basename($hibah->dokumen_pendukung_path),
            'download_url' => $this->files->signedUrl($hibah->dokumen_pendukung_path),
            'expires_in_minutes' => 15,
        ];
    }

    public function getBuktiTransferDownloadUrl(User $user, int $id): array
    {
        $hibah = $this->getDetail($user, $id);
        if (empty($hibah->bukti_transfer_path)) {
            throw ValidationException::withMessages([
                'bukti_transfer' => ['Bukti transfer pencairan dari SIKEU belum tersedia.'],
            ]);
        }

        $this->recordAudit('download_bukti_hibah_publikasi', $hibah->id, [], ['downloaded_at' => now()->toIso8601String()]);

        return [
            'kode_pengajuan' => $hibah->kode_pengajuan,
            'download_url' => $this->files->signedUrl($hibah->bukti_transfer_path),
            'expires_in_minutes' => 15,
        ];
    }

    private function createSikeuPengajuan(HibahPublikasi $hibah, float $nominal, User $actor): PengajuanPencairanKas
    {
        $pegawai = $hibah->pegawai;
        $pegawaiNama = $pegawai?->nama_lengkap ?? $hibah->user?->name ?? 'Dosen';
        $jenisLabel = HibahPublikasi::JENIS_LABELS[$hibah->jenis_hibah] ?? $hibah->jenis_hibah;
        $indexingLabel = strtoupper(str_replace('_', ' ', (string) $hibah->indexing_snapshot));

        $seq = PengajuanPencairanKas::count() + 1;
        $nomorPengajuan = 'PJR-HP-' . date('Ym') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        while (PengajuanPencairanKas::where('nomor_pengajuan', $nomorPengajuan)->exists()) {
            $seq++;
            $nomorPengajuan = 'PJR-HP-' . date('Ym') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        $sumberId = "hibah-publikasi-{$hibah->id}";
        while (PengajuanPencairanKas::where('sumber_type', PengajuanPencairanKas::SUMBER_HIBAH_SIPPM)->where('sumber_id', $sumberId)->exists()) {
            $sumberId = "hibah-publikasi-{$hibah->id}-" . substr(uniqid('', true), -4);
        }

        $sikeuPengajuan = PengajuanPencairanKas::create([
            'nomor_pengajuan' => $nomorPengajuan,
            'pemohon_id' => $hibah->user_id,
            'judul_pengajuan' => Str::limit("[{$jenisLabel}] {$hibah->judul_publikasi_snapshot}", 255, ''),
            'deskripsi' => "Pengajuan Hibah Publikasi ({$jenisLabel}) oleh {$pegawaiNama} • Indeks: {$indexingLabel} • Jabatan: {$hibah->jabatan_fungsional_snapshot}.",
            'nominal_diajukan' => $nominal,
            'nominal_disetujui' => $nominal,
            'jenis_pengajuan' => PengajuanPencairanKas::JENIS_KEGIATAN,
            'kategori_pengajuan' => PengajuanPencairanKas::KATEGORI_NON_BARANG,
            'sumber_type' => PengajuanPencairanKas::SUMBER_HIBAH_SIPPM,
            'sumber_id' => $sumberId,
            'status' => 'disetujui',
            'approved_keuangan_by' => $actor->id,
            'approved_keuangan_at' => now(),
            'approved_direktur_by' => $actor->id,
            'approved_direktur_at' => now(),
            'kanal' => 'sippm_hibah_publikasi',
            'referensi_eksternal' => "sippm_hibah_publikasi:{$hibah->jenis_hibah}:{$hibah->id}",
            'nama_bank_penerima' => $pegawai?->nama_bank,
            'nomor_rekening_penerima' => $pegawai?->nomor_rekening,
            'nama_rekening_penerima' => $pegawai?->nama_rekening ?: $pegawaiNama,
        ]);

        PengajuanItem::create([
            'pengajuan_id' => $sikeuPengajuan->id,
            'nama_barang' => Str::limit("{$hibah->kode_pengajuan} - {$hibah->judul_publikasi_snapshot} ({$pegawaiNama})", 255, ''),
            'qty' => 1,
            'satuan' => 'Publikasi',
            'harga_satuan' => $nominal,
            'subtotal' => $nominal,
            'keterangan' => "Skema: {$jenisLabel} | Indeks: {$indexingLabel} | Jabatan: {$hibah->jabatan_fungsional_snapshot}",
        ]);

        return $sikeuPengajuan;
    }

    private function generateKodePengajuan(string $jenisHibah): string
    {
        $subCode = $jenisHibah === HibahPublikasi::JENIS_KEWAJIBAN_LK ? 'KLK' : 'LKGB';
        $year = date('Y');
        $prefix = "HP-{$subCode}-{$year}-";

        $lastKode = HibahPublikasi::withTrashed()
            ->where('kode_pengajuan', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('kode_pengajuan');

        $next = 1;
        if ($lastKode && preg_match('/-(\d+)$/', $lastKode, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $exists = HibahPublikasi::withTrashed()->where('kode_pengajuan', $candidate)->exists();
            $next++;
        } while ($exists);

        return $candidate;
    }

    private function frontendPathFor(HibahPublikasi $hibah): string
    {
        $slug = $hibah->jenis_hibah === HibahPublikasi::JENIS_KEWAJIBAN_LK ? 'kewajiban-lk' : 'syarat-lk-gb';

        return "/sippm/hibah-publikasi/{$slug}/{$hibah->id}";
    }

    private function scheduleSubmittedToAdminUppm(int $hibahId): void
    {
        DB::afterCommit(function () use ($hibahId): void {
            try {
                $hibah = HibahPublikasi::with(['pegawai', 'user'])->find($hibahId);
                if (! $hibah) {
                    return;
                }

                $verifiers = User::query()
                    ->where('is_active', true)
                    ->whereHas('roles', fn ($q) => $q->whereIn('slug', ['admin_lppm', 'superadmin', 'admin']))
                    ->get()
                    ->unique('id');

                if ($verifiers->isEmpty()) {
                    return;
                }

                $moduleId = Module::query()->where('code', 'sippm')->value('id');
                $dosenNama = $hibah->pegawai?->nama_lengkap ?? $hibah->user?->name ?? 'Dosen';
                $jenisLabel = HibahPublikasi::JENIS_LABELS[$hibah->jenis_hibah] ?? $hibah->jenis_hibah;
                $url = $this->frontendPathFor($hibah) . '/verifikasi';

                $notifService = app(SystemNotificationService::class);
                foreach ($verifiers as $verifier) {
                    $notifService->create($verifier, [
                        'module_id' => $moduleId,
                        'type' => 'hibah_publikasi_menunggu_verifikasi',
                        'title' => "Pengajuan {$jenisLabel}: {$hibah->kode_pengajuan}",
                        'message' => "{$dosenNama} mengajukan {$jenisLabel} untuk publikasi \"{$hibah->judul_publikasi_snapshot}\". Silakan verifikasi dokumen pengajuan.",
                        'url' => $url,
                        'entity_type' => 'hibah_publikasi',
                        'entity_id' => $hibah->id,
                        'priority' => 'normal',
                        'dedup_key' => "hp_submitted_{$hibah->id}_{$verifier->id}",
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi pengajuan hibah publikasi ke Admin UPPM: ' . $e->getMessage());
            }
        });
    }

    private function scheduleVerificationToDosen(int $hibahId, bool $approved): void
    {
        DB::afterCommit(function () use ($hibahId, $approved): void {
            try {
                $hibah = HibahPublikasi::with('user')->find($hibahId);
                if (! $hibah || ! $hibah->user) {
                    return;
                }

                $moduleId = Module::query()->where('code', 'sippm')->value('id');
                $jenisLabel = HibahPublikasi::JENIS_LABELS[$hibah->jenis_hibah] ?? $hibah->jenis_hibah;
                $url = $this->frontendPathFor($hibah);

                if ($approved) {
                    $nominalStr = 'Rp ' . number_format((float) $hibah->nominal_disetujui, 0, ',', '.');
                    $title = "{$jenisLabel} Disetujui: {$hibah->kode_pengajuan}";
                    $message = "Pengajuan {$jenisLabel} Anda untuk \"{$hibah->judul_publikasi_snapshot}\" disetujui Admin UPPM sebesar {$nominalStr} dan telah diteruskan ke SIKEU (Tab Hibah Internal).";
                    $type = 'hibah_publikasi_disetujui';
                    $priority = 'high';
                } else {
                    $title = "{$jenisLabel} Ditolak: {$hibah->kode_pengajuan}";
                    $message = "Pengajuan {$jenisLabel} Anda untuk \"{$hibah->judul_publikasi_snapshot}\" ditolak Admin UPPM."
                        . (! empty($hibah->catatan_verifikasi) ? " Alasan: {$hibah->catatan_verifikasi}" : '');
                    $type = 'hibah_publikasi_ditolak';
                    $priority = 'normal';
                }

                app(SystemNotificationService::class)->create($hibah->user, [
                    'module_id' => $moduleId,
                    'type' => $type,
                    'title' => $title,
                    'message' => $message,
                    'url' => $url,
                    'entity_type' => 'hibah_publikasi',
                    'entity_id' => $hibah->id,
                    'priority' => $priority,
                    'dedup_key' => "hp_verified_{$hibah->id}_{$hibah->status}_" . ($hibah->verified_at?->timestamp ?? time()),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi hasil verifikasi hibah publikasi ke dosen: ' . $e->getMessage());
            }
        });
    }

    private function scheduleApprovedToSikeu(int $hibahId): void
    {
        DB::afterCommit(function () use ($hibahId): void {
            try {
                $hibah = HibahPublikasi::with(['pegawai', 'sikeuPengajuan'])->find($hibahId);
                if (! $hibah || ! $hibah->sikeuPengajuan) {
                    return;
                }

                $sikeuUsers = User::query()
                    ->where('is_active', true)
                    ->whereHas('roles', fn ($q) => $q->whereIn('slug', ['operator_sikeu', 'kabag_keuangan', 'admin_keuangan_pembayaran']))
                    ->get()
                    ->unique('id');

                if ($sikeuUsers->isEmpty()) {
                    return;
                }

                $moduleId = Module::query()->where('code', 'sikeu')->value('id');
                $jenisLabel = HibahPublikasi::JENIS_LABELS[$hibah->jenis_hibah] ?? $hibah->jenis_hibah;
                $dosenNama = $hibah->pegawai?->nama_lengkap ?? 'Dosen';
                $nominalStr = 'Rp ' . number_format((float) $hibah->nominal_disetujui, 0, ',', '.');

                $notifService = app(SystemNotificationService::class);
                foreach ($sikeuUsers as $sikeuUser) {
                    $notifService->create($sikeuUser, [
                        'module_id' => $moduleId,
                        'type' => 'hibah_publikasi_siap_cair',
                        'title' => "Hibah Publikasi Siap Dicairkan: {$hibah->sikeuPengajuan->nomor_pengajuan}",
                        'message' => "{$jenisLabel} untuk {$dosenNama} telah disetujui UPPM sebesar {$nominalStr} dan masuk ke Tab Hibah Internal (SIPPM).",
                        'url' => '/sikeu/pengajuan?tab=hibah_sippm',
                        'entity_type' => 'sikeu_pengajuan',
                        'entity_id' => $hibah->sikeuPengajuan->id,
                        'priority' => 'high',
                        'dedup_key' => "hp_sikeu_{$hibah->id}_{$sikeuUser->id}",
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi hibah publikasi ke SIKEU: ' . $e->getMessage());
            }
        });
    }

    private function recordAudit(string $action, int $recordId, array $oldValues, array $newValues): void
    {
        try {
            AuditLogService::record(
                module: 'SIPPM',
                action: $action,
                tableName: 'sippm_hibah_publikasi',
                recordId: $recordId,
                oldValues: $oldValues ?: null,
                newValues: $newValues
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log {$action} hibah publikasi: " . $e->getMessage());
        }
    }
}
