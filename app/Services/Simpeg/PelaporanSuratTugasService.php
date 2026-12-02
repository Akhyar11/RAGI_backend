<?php

namespace App\Services\Simpeg;

use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\SuratTugas;
use App\Models\Simpeg\SuratTugasAnggota;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PelaporanSuratTugasService
{
    public function __construct(
        protected FileStorageService $files
    ) {}

    private function canManageAll($user): bool
    {
        return $user->isAdmin()
            || $user->hasPermission('simpeg.surat_tugas.manage')
            || $user->hasPermission('simpeg.surat_tugas.approve');
    }

    private function resolveUserPegawaiId($user): ?int
    {
        return $user->pegawai?->id ?: Pegawai::where('user_id', $user->id)->value('id');
    }

    public function list(array $filters, $user)
    {
        $query = SuratTugas::with([
            'pegawai.unitKerja',
            'kategoriKegiatan',
            'anggota.pegawai.unitKerja',
            'approver.pegawai',
        ])->where('mode', SuratTugas::MODE_PELAPORAN);

        if (! $this->canManageAll($user)) {
            $pegawaiId = $this->resolveUserPegawaiId($user);
            if ($pegawaiId) {
                $query->where(function ($q) use ($pegawaiId) {
                    $q->where('pegawai_id', $pegawaiId)
                        ->orWhereHas('anggota', fn ($qa) => $qa->where('pegawai_id', $pegawaiId));
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif (! empty($filters['pegawai_id'])) {
            $pegId = (int) $filters['pegawai_id'];
            $query->where(function ($q) use ($pegId) {
                $q->where('pegawai_id', $pegId)
                    ->orWhereHas('anggota', fn ($qa) => $qa->where('pegawai_id', $pegId));
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['kategori_kegiatan_id'])) {
            $query->where('kategori_kegiatan_id', $filters['kategori_kegiatan_id']);
        }

        if (! empty($filters['tahun'])) {
            $query->whereYear('tanggal_mulai', (int) $filters['tahun']);
        }

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nomor_surat', 'like', "%{$search}%")
                    ->orWhere('nama_kegiatan', 'like', "%{$search}%")
                    ->orWhere('penyelenggara', 'like', "%{$search}%")
                    ->orWhere('lokasi_tujuan', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', function ($qp) use ($search) {
                        $qp->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    })
                    ->orWhereHas('anggota.pegawai', function ($qa) use ($search) {
                        $qa->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSort = ['created_at', 'tanggal_mulai', 'tanggal_selesai', 'nama_kegiatan', 'nomor_surat', 'status'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSort, true) ? $filters['sort_by'] : 'created_at';
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder)->orderBy('id', 'desc');

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));

        return $query->paginate($perPage);
    }

    public function getById(int $id, $user): SuratTugas
    {
        $pelaporan = SuratTugas::with([
            'pegawai.unitKerja',
            'kategoriKegiatan',
            'anggota.pegawai.unitKerja',
            'approver.pegawai',
        ])
            ->where('mode', SuratTugas::MODE_PELAPORAN)
            ->findOrFail($id);

        if (! $this->canManageAll($user)) {
            $pegawaiId = $this->resolveUserPegawaiId($user);
            $isPelapor = $pegawaiId && $pelaporan->pegawai_id === $pegawaiId;
            $isAnggota = $pegawaiId && $pelaporan->anggota->pluck('pegawai_id')->contains($pegawaiId);

            if (! $isPelapor && ! $isAnggota) {
                throw new AuthorizationException('Anda tidak memiliki akses ke pelaporan surat tugas ini.');
            }
        }

        return $pelaporan;
    }

    public function create(array $data, ?UploadedFile $fileSuratTugas, UploadedFile $fileLpj, $user): SuratTugas
    {
        return DB::transaction(function () use ($data, $fileSuratTugas, $fileLpj, $user) {
            if (! $this->canManageAll($user)) {
                $userPegawaiId = $this->resolveUserPegawaiId($user);
                if (! $userPegawaiId) {
                    throw new AuthorizationException('Akun Anda belum terhubung dengan data Pegawai.');
                }
                $data['pegawai_id'] = $userPegawaiId;
            }

            $fileSuratTugasPath = $fileSuratTugas
                ? $this->files->store($fileSuratTugas, 'simpeg/surat_tugas', private: true)
                : null;
            $fileLpjPath = $this->files->store($fileLpj, 'simpeg/lpj', private: true);

            $pelaporan = SuratTugas::create([
                'mode' => SuratTugas::MODE_PELAPORAN,
                'nomor_surat' => $data['nomor_surat'],
                'pegawai_id' => $data['pegawai_id'],
                'kategori_kegiatan_id' => $data['kategori_kegiatan_id'],
                'jenis_transportasi_id' => null,
                'nama_kegiatan' => $data['nama_kegiatan'],
                'penyelenggara' => $data['penyelenggara'] ?? null,
                'tempat_berangkat' => null,
                'lokasi_tujuan' => $data['lokasi_tujuan'],
                'tanggal_berangkat' => null,
                'tanggal_kembali' => null,
                'tanggal_mulai' => $data['tanggal_mulai'],
                'tanggal_selesai' => $data['tanggal_selesai'],
                'maksud_tujuan' => null,
                'laporan_kegiatan' => $data['laporan_kegiatan'],
                'keterangan' => $data['keterangan'] ?? null,
                'file_surat_tugas' => $fileSuratTugasPath,
                'file_lpj' => $fileLpjPath,
                'tanggal_upload_lpj' => now(),
                'status' => SuratTugas::STATUS_PELAPORAN_MENUNGGU,
                'status_pencairan' => 'tidak_perlu',
            ]);

            $this->syncAnggota($pelaporan, $data['anggota'] ?? []);

            $this->recordAuditLog(
                'create',
                $pelaporan,
                null,
                $pelaporan->toArray(),
                $user?->id
            );

            return $this->getById($pelaporan->id, $user);
        });
    }

    public function update(
        SuratTugas $pelaporan,
        array $data,
        ?UploadedFile $fileSuratTugas,
        ?UploadedFile $fileLpj,
        $user
    ): SuratTugas {
        if ($pelaporan->mode !== SuratTugas::MODE_PELAPORAN) {
            abort(404);
        }

        $isManager = $this->canManageAll($user);
        if (! $isManager) {
            $pegawaiId = $this->resolveUserPegawaiId($user);
            if (! $pegawaiId || $pelaporan->pegawai_id !== $pegawaiId) {
                throw new AuthorizationException('Hanya pelapor utama atau admin SIMPEG yang dapat mengubah pelaporan ini.');
            }
            if (! in_array($pelaporan->status, [SuratTugas::STATUS_PELAPORAN_MENUNGGU, SuratTugas::STATUS_PELAPORAN_DITOLAK], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Pelaporan yang sudah diverifikasi selesai tidak dapat diubah.'],
                ]);
            }
            unset($data['pegawai_id']);
        }

        return DB::transaction(function () use ($pelaporan, $data, $fileSuratTugas, $fileLpj, $user, $isManager) {
            $payload = [];
            $editableKeys = [
                'pegawai_id',
                'kategori_kegiatan_id',
                'nomor_surat',
                'nama_kegiatan',
                'penyelenggara',
                'lokasi_tujuan',
                'tanggal_mulai',
                'tanggal_selesai',
                'laporan_kegiatan',
                'keterangan',
            ];

            foreach ($editableKeys as $key) {
                if (array_key_exists($key, $data)) {
                    $payload[$key] = $data[$key];
                }
            }

            if ($fileSuratTugas) {
                if ($pelaporan->file_surat_tugas) {
                    $this->files->delete($pelaporan->file_surat_tugas, private: true);
                }
                $payload['file_surat_tugas'] = $this->files->store($fileSuratTugas, 'simpeg/surat_tugas', private: true);
            }

            if ($fileLpj) {
                if ($pelaporan->file_lpj) {
                    $this->files->delete($pelaporan->file_lpj, private: true);
                }
                $payload['file_lpj'] = $this->files->store($fileLpj, 'simpeg/lpj', private: true);
                $payload['tanggal_upload_lpj'] = now();
            }

            // Jika sebelumnya ditolak lalu pelapor mengajukan ulang revisi, kembalikan status ke menunggu_verifikasi
            if (! $isManager && $pelaporan->status === SuratTugas::STATUS_PELAPORAN_DITOLAK) {
                $payload['status'] = SuratTugas::STATUS_PELAPORAN_MENUNGGU;
                $payload['catatan_approval'] = null;
                $payload['approved_by'] = null;
                $payload['approved_at'] = null;
            }

            $oldValues = $pelaporan->getOriginal();

            $pelaporan->update($payload);

            if (array_key_exists('anggota', $data) || ! empty($data['sync_anggota'])) {
                $this->syncAnggota($pelaporan, $data['anggota'] ?? []);
            }

            $this->recordAuditLog(
                'update',
                $pelaporan,
                $oldValues,
                $pelaporan->getChanges(),
                $user?->id
            );

            return $this->getById($pelaporan->id, $user);
        });
    }

    public function verify(SuratTugas $pelaporan, array $data, $user): SuratTugas
    {
        if ($pelaporan->mode !== SuratTugas::MODE_PELAPORAN) {
            abort(404);
        }

        if (! $this->canManageAll($user)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk memverifikasi pelaporan surat tugas.');
        }

        return DB::transaction(function () use ($pelaporan, $data, $user) {
            $oldValues = $pelaporan->getOriginal();

            $pelaporan->update([
                'status' => $data['status'],
                'catatan_approval' => $data['catatan_approval'] ?? null,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            $action = $data['status'] === SuratTugas::STATUS_PELAPORAN_DITOLAK ? 'reject' : 'approve';
            $this->recordAuditLog(
                $action,
                $pelaporan,
                $oldValues,
                $pelaporan->getChanges(),
                $user?->id
            );

            return $this->getById($pelaporan->id, $user);
        });
    }

    public function delete(SuratTugas $pelaporan, $user): void
    {
        if ($pelaporan->mode !== SuratTugas::MODE_PELAPORAN) {
            abort(404);
        }

        $isManager = $this->canManageAll($user);
        if (! $isManager) {
            $pegawaiId = $this->resolveUserPegawaiId($user);
            if (! $pegawaiId || $pelaporan->pegawai_id !== $pegawaiId) {
                throw new AuthorizationException('Hanya pelapor utama atau admin SIMPEG yang dapat menghapus pelaporan ini.');
            }
            if (! in_array($pelaporan->status, [SuratTugas::STATUS_PELAPORAN_MENUNGGU, SuratTugas::STATUS_PELAPORAN_DITOLAK], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Pelaporan yang sudah diverifikasi selesai tidak dapat dihapus.'],
                ]);
            }
        }

        DB::transaction(function () use ($pelaporan, $user) {
            $oldValues = $pelaporan->getOriginal();
            $recordId = $pelaporan->id;
            $tableName = $pelaporan->getTable();

            if ($pelaporan->file_surat_tugas) {
                $this->files->delete($pelaporan->file_surat_tugas, private: true);
            }
            if ($pelaporan->file_lpj) {
                $this->files->delete($pelaporan->file_lpj, private: true);
            }
            $pelaporan->delete();

            $this->recordAuditLog(
                'delete',
                $pelaporan,
                $oldValues,
                null,
                $user?->id,
                $tableName,
                $recordId
            );
        });
    }

    private function syncAnggota(SuratTugas $pelaporan, array $anggotaItems): void
    {
        $pelaporan->anggota()->delete();

        $seenIds = [(int) $pelaporan->pegawai_id];
        foreach ($anggotaItems as $item) {
            $pegId = (int) ($item['pegawai_id'] ?? 0);
            if ($pegId <= 0 || in_array($pegId, $seenIds, true)) {
                continue;
            }
            $seenIds[] = $pegId;

            SuratTugasAnggota::create([
                'surat_tugas_id' => $pelaporan->id,
                'pegawai_id' => $pegId,
                'peran' => ! empty($item['peran']) ? $item['peran'] : 'Anggota',
                'keterangan' => $item['keterangan'] ?? null,
            ]);
        }
    }

    /**
     * Mencatat jejak audit untuk setiap mutasi pelaporan surat tugas.
     */
    private function recordAuditLog(
        string $action,
        SuratTugas $pelaporan,
        ?array $oldValues,
        ?array $newValues,
        ?int $actorId = null,
        ?string $tableName = null,
        ?int $recordId = null
    ): void {
        try {
            AuditLogService::record(
                module: 'SIMPEG',
                action: $action,
                tableName: $tableName ?? $pelaporan->getTable(),
                recordId: $recordId ?? $pelaporan->id,
                oldValues: $oldValues,
                newValues: $newValues,
                request: request(),
                actorId: $actorId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log pelaporan surat tugas', [
                'action' => $action,
                'record_id' => $recordId ?? $pelaporan->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
