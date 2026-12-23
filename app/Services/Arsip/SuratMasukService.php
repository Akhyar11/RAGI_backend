<?php

namespace App\Services\Arsip;

use App\Models\Arsip\SuratMasuk;
use App\Models\Module;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Notification\MobilePushService;
use App\Services\Notifications\SystemNotificationService;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SuratMasukService
{
    public function __construct(
        protected FileStorageService $fileStorage,
        protected ?LembarDisposisiPdfService $lembarDisposisiPdf = null
    ) {}

    private function pdfService(): LembarDisposisiPdfService
    {
        return $this->lembarDisposisiPdf ?? app(LembarDisposisiPdfService::class);
    }

    /**
     * Mengambil daftar surat masuk dengan filter, sorting, dan pagination.
     */
    public function getPaginated(array $filters = [], int $perPage = 15, ?int $onlyPegawaiId = null): LengthAwarePaginator
    {
        $query = SuratMasuk::with([
            'disposisiPegawai:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
            'disposisiPegawai.unitKerja:id,nama',
            'disposisiPegawai.jabatanFungsional:id,nama',
            'disposisiPegawais:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
            'disposisiPegawais.unitKerja:id,nama',
            'disposisiPegawais.jabatanFungsional:id,nama',
            'disposisiBy:id,name,email',
            'pembuat:id,name,email',
        ]);

        if ($onlyPegawaiId !== null) {
            $query->whereDisposisiPegawai($onlyPegawaiId);
        } elseif (! empty($filters['disposisi_pegawai_id'])) {
            $query->whereDisposisiPegawai((int) $filters['disposisi_pegawai_id']);
        } elseif (! empty($filters['only_disposisied'])) {
            $query->where(function ($q) {
                $q->whereNotNull('disposisi_pegawai_id')
                    ->orWhereHas('disposisiPegawais');
            });
        }

        if (! empty($filters['status_disposisi'])) {
            $query->where('status_disposisi', $filters['status_disposisi']);
        }

        if (! empty($filters['sifat_surat'])) {
            $query->where('sifat_surat', $filters['sifat_surat']);
        }

        if (! empty($filters['tanggal_dari'])) {
            $query->whereDate('tanggal_terima', '>=', $filters['tanggal_dari']);
        }

        if (! empty($filters['tanggal_sampai'])) {
            $query->whereDate('tanggal_terima', '<=', $filters['tanggal_sampai']);
        }

        if (isset($filters['has_file']) && $filters['has_file'] !== '' && $filters['has_file'] !== null) {
            $hasFile = filter_var($filters['has_file'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasFile === true) {
                $query->whereNotNull('file_surat_path')->where('file_surat_path', '!=', '');
            } elseif ($hasFile === false) {
                $query->where(function ($q) {
                    $q->whereNull('file_surat_path')->orWhere('file_surat_path', '');
                });
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('nomor_agenda', 'like', "%{$search}%")
                    ->orWhere('nomor_surat_asal', 'like', "%{$search}%")
                    ->orWhere('asal_surat', 'like', "%{$search}%")
                    ->orWhere('perihal', 'like', "%{$search}%")
                    ->orWhere('isi_ringkas', 'like', "%{$search}%")
                    ->orWhere('disposisi_catatan', 'like', "%{$search}%")
                    ->orWhereHas('disposisiPegawai', function ($pq) use ($search) {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    })
                    ->orWhereHas('disposisiPegawais', function ($pq) use ($search) {
                        $pq->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nip', 'like', "%{$search}%")
                            ->orWhere('nidn', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSortColumns = [
            'id',
            'nomor_agenda',
            'nomor_surat_asal',
            'asal_surat',
            'perihal',
            'tanggal_surat',
            'tanggal_terima',
            'sifat_surat',
            'status_disposisi',
            'disposisi_at',
            'created_at',
        ];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSortColumns, true)
            ? $filters['sort_by']
            : 'tanggal_terima';
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->orderBy('id', 'desc')->paginate($perPage);
    }

    /**
     * Membuat nomor agenda unik tahunan: SM/ARSIP/{YYYY}/{NNNN}.
     */
    public function generateNomorAgenda(Carbon $tanggalTerima): string
    {
        $year = $tanggalTerima->year;
        $prefix = "SM/ARSIP/{$year}/";

        $lastAgenda = SuratMasuk::withTrashed()
            ->where('nomor_agenda', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('nomor_agenda');

        $nextNumber = 1;
        if ($lastAgenda && preg_match('/\/(\d+)$/', $lastAgenda, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $exists = SuratMasuk::withTrashed()->where('nomor_agenda', $candidate)->exists();
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }

    /**
     * Menyimpan surat masuk eksternal baru dan opsional menunjuk pegawai disposisi.
     */
    public function create(array $data, int $userId, ?UploadedFile $fileSurat = null): SuratMasuk
    {
        return DB::transaction(function () use ($data, $userId, $fileSurat) {
            $tanggalTerima = Carbon::parse($data['tanggal_terima']);
            $nomorAgenda = $this->generateNomorAgenda($tanggalTerima);

            $filePath = null;
            if ($fileSurat) {
                $filePath = $this->fileStorage->store($fileSurat, 'arsip/surat-masuk', private: true);
            }

            $pegawaiId = ! empty($data['disposisi_pegawai_id']) ? (int) $data['disposisi_pegawai_id'] : null;
            $hasDisposisi = $pegawaiId !== null;

            $surat = SuratMasuk::create([
                'nomor_agenda' => $nomorAgenda,
                'nomor_surat_asal' => trim((string) $data['nomor_surat_asal']),
                'asal_surat' => trim((string) $data['asal_surat']),
                'tanggal_surat' => $data['tanggal_surat'],
                'tanggal_terima' => $tanggalTerima->toDateString(),
                'perihal' => trim((string) $data['perihal']),
                'nama_acara' => ! empty($data['nama_acara']) ? trim((string) $data['nama_acara']) : null,
                'tanggal_acara' => $data['tanggal_acara'] ?? null,
                'jam_mulai_acara' => $data['jam_mulai_acara'] ?? null,
                'jam_selesai_acara' => $data['jam_selesai_acara'] ?? null,
                'lokasi_acara' => ! empty($data['lokasi_acara']) ? trim((string) $data['lokasi_acara']) : null,
                'sifat_surat' => $data['sifat_surat'] ?? SuratMasuk::SIFAT_BIASA,
                'isi_ringkas' => $data['isi_ringkas'] ?? null,
                'file_surat_path' => $filePath,
                'disposisi_pegawai_id' => $pegawaiId,
                'disposisi_by' => $hasDisposisi ? $userId : null,
                'disposisi_at' => $hasDisposisi ? now() : null,
                'disposisi_catatan' => $hasDisposisi ? ($data['disposisi_catatan'] ?? null) : null,
                'status_disposisi' => $hasDisposisi
                    ? SuratMasuk::STATUS_DIDISPOSISIKAN
                    : SuratMasuk::STATUS_BELUM_DISPOSISI,
                'created_by' => $userId,
            ]);

            $this->recordAudit('create_surat_masuk', $surat->id, [], $surat->getAttributes());

            if ($hasDisposisi) {
                $this->generateAndStoreLembarDisposisi($surat);
                $surat->refresh();
                $this->scheduleDisposisiNotification($surat->id);
                $this->scheduleDisposisiCompletedToAdminArsip($surat->id);
            } else {
                $this->schedulePendingDisposisiToPimpinan($surat->id);
            }

            return $surat->load([
                'disposisiPegawai:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawai.unitKerja:id,nama',
                'disposisiPegawai.jabatanFungsional:id,nama',
                'disposisiPegawais:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawais.unitKerja:id,nama',
                'disposisiPegawais.jabatanFungsional:id,nama',
                'disposisiBy:id,name,email',
                'pembuat:id,name,email',
            ]);
        });
    }

    /**
     * Memperbarui data surat masuk (termasuk mengganti berkas scan jika ada).
     */
    public function update(int $id, array $data, int $userId, ?UploadedFile $fileSurat = null): SuratMasuk
    {
        return DB::transaction(function () use ($id, $data, $userId, $fileSurat) {
            $surat = SuratMasuk::findOrFail($id);
            $oldValues = $surat->getOriginal();

            $payload = [
                'nomor_surat_asal' => array_key_exists('nomor_surat_asal', $data)
                    ? trim((string) $data['nomor_surat_asal'])
                    : $surat->nomor_surat_asal,
                'asal_surat' => array_key_exists('asal_surat', $data)
                    ? trim((string) $data['asal_surat'])
                    : $surat->asal_surat,
                'tanggal_surat' => $data['tanggal_surat'] ?? $surat->tanggal_surat?->format('Y-m-d'),
                'tanggal_terima' => $data['tanggal_terima'] ?? $surat->tanggal_terima?->format('Y-m-d'),
                'perihal' => array_key_exists('perihal', $data)
                    ? trim((string) $data['perihal'])
                    : $surat->perihal,
                'nama_acara' => array_key_exists('nama_acara', $data)
                    ? (! empty($data['nama_acara']) ? trim((string) $data['nama_acara']) : null)
                    : $surat->nama_acara,
                'tanggal_acara' => array_key_exists('tanggal_acara', $data)
                    ? ($data['tanggal_acara'] ?: null)
                    : $surat->tanggal_acara?->format('Y-m-d'),
                'jam_mulai_acara' => array_key_exists('jam_mulai_acara', $data)
                    ? ($data['jam_mulai_acara'] ?: null)
                    : $surat->jam_mulai_acara,
                'jam_selesai_acara' => array_key_exists('jam_selesai_acara', $data)
                    ? ($data['jam_selesai_acara'] ?: null)
                    : $surat->jam_selesai_acara,
                'lokasi_acara' => array_key_exists('lokasi_acara', $data)
                    ? (! empty($data['lokasi_acara']) ? trim((string) $data['lokasi_acara']) : null)
                    : $surat->lokasi_acara,
                'sifat_surat' => $data['sifat_surat'] ?? $surat->sifat_surat,
                'isi_ringkas' => array_key_exists('isi_ringkas', $data)
                    ? $data['isi_ringkas']
                    : $surat->isi_ringkas,
            ];

            if ($fileSurat) {
                $newPath = $this->fileStorage->store($fileSurat, 'arsip/surat-masuk', private: true);
                if (! empty($surat->file_surat_path)) {
                    $this->fileStorage->delete($surat->file_surat_path, private: true);
                }
                $payload['file_surat_path'] = $newPath;
            }

            $pegawaiAssignedOrChanged = false;
            if (array_key_exists('disposisi_pegawai_id', $data)) {
                $newPegawaiId = ! empty($data['disposisi_pegawai_id']) ? (int) $data['disposisi_pegawai_id'] : null;
                if ($newPegawaiId === null) {
                    if (! empty($surat->lembar_disposisi_path)) {
                        $this->fileStorage->delete($surat->lembar_disposisi_path, private: true);
                    }
                    if (! empty($surat->disposisi_ttd_path)) {
                        $this->fileStorage->delete($surat->disposisi_ttd_path, private: true);
                    }
                    $payload['disposisi_pegawai_id'] = null;
                    $payload['disposisi_by'] = null;
                    $payload['disposisi_at'] = null;
                    $payload['disposisi_ttd_path'] = null;
                    $payload['disposisi_catatan'] = null;
                    $payload['disposisi_catatan_lain'] = null;
                    $payload['lembar_disposisi_path'] = null;
                    $payload['lembar_disposisi_generated_at'] = null;
                    $payload['status_disposisi'] = SuratMasuk::STATUS_BELUM_DISPOSISI;
                    $payload['pegawai_dibaca_at'] = null;
                    $payload['catatan_tindak_lanjut'] = null;
                    $payload['tindak_lanjut_at'] = null;
                } else {
                    $pegawaiChanged = (int) $surat->disposisi_pegawai_id !== $newPegawaiId;
                    $pegawaiAssignedOrChanged = $pegawaiChanged || $surat->disposisi_pegawai_id === null;
                    $payload['disposisi_pegawai_id'] = $newPegawaiId;
                    $payload['disposisi_by'] = $userId;
                    $payload['disposisi_at'] = $pegawaiChanged ? now() : ($surat->disposisi_at ?? now());
                    if (array_key_exists('disposisi_catatan', $data)) {
                        $payload['disposisi_catatan'] = $data['disposisi_catatan'];
                    }
                    if (array_key_exists('disposisi_catatan_lain', $data)) {
                        $payload['disposisi_catatan_lain'] = $data['disposisi_catatan_lain'];
                    }
                    if ($pegawaiChanged || $surat->status_disposisi === SuratMasuk::STATUS_BELUM_DISPOSISI) {
                        $payload['status_disposisi'] = SuratMasuk::STATUS_DIDISPOSISIKAN;
                    }
                    if ($pegawaiChanged) {
                        $payload['pegawai_dibaca_at'] = null;
                        $payload['catatan_tindak_lanjut'] = null;
                        $payload['tindak_lanjut_at'] = null;
                    }
                }
            } elseif ($surat->disposisi_pegawai_id || $surat->status_disposisi !== SuratMasuk::STATUS_BELUM_DISPOSISI) {
                if (array_key_exists('disposisi_catatan', $data)) {
                    $payload['disposisi_catatan'] = $data['disposisi_catatan'];
                }
                if (array_key_exists('disposisi_catatan_lain', $data)) {
                    $payload['disposisi_catatan_lain'] = $data['disposisi_catatan_lain'];
                }
            }

            $surat->update($payload);
            $newValues = $surat->getChanges();
            $surat->refresh();

            $lembarFieldsChanged = $surat->wasChanged([
                'perihal',
                'nomor_surat_asal',
                'asal_surat',
                'sifat_surat',
                'tanggal_terima',
                'tanggal_acara',
                'jam_mulai_acara',
                'jam_selesai_acara',
                'disposisi_catatan',
                'disposisi_catatan_lain',
            ]);

            if ($surat->status_disposisi !== SuratMasuk::STATUS_BELUM_DISPOSISI && ($pegawaiAssignedOrChanged || $lembarFieldsChanged)) {
                $this->generateAndStoreLembarDisposisi($surat);
                $surat->refresh();
                $newValues['lembar_disposisi_path'] = $surat->lembar_disposisi_path;
            }

            $this->recordAudit('update_surat_masuk', $surat->id, $oldValues, $newValues);

            if ($pegawaiAssignedOrChanged) {
                $this->scheduleDisposisiNotification($surat->id);
                $this->scheduleDisposisiCompletedToAdminArsip($surat->id);
            }

            return $surat->load([
                'disposisiPegawai:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawai.unitKerja:id,nama',
                'disposisiPegawai.jabatanFungsional:id,nama',
                'disposisiPegawais:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawais.unitKerja:id,nama',
                'disposisiPegawais.jabatanFungsional:id,nama',
                'disposisiBy:id,name,email',
                'pembuat:id,name,email',
            ]);
        });
    }

    /**
     * Menunjuk atau memperbarui satu atau lebih pegawai penerima disposisi / penugasan surat masuk.
     *
     * @param array<int, int|string>|int $pegawaiIds
     */
    public function assignDisposisi(
        int $id,
        array|int $pegawaiIds,
        ?string $catatan,
        int $actorId,
        array $acaraData = [],
        ?UploadedFile $ttdFile = null
    ): SuratMasuk {
        return DB::transaction(function () use ($id, $pegawaiIds, $catatan, $actorId, $acaraData, $ttdFile) {
            $surat = SuratMasuk::with('disposisiPegawais:id')->findOrFail($id);
            $oldValues = $surat->getOriginal();
            $oldTtdPath = $surat->disposisi_ttd_path;
            $oldPegawaiIds = $surat->disposisi_pegawai_ids;
            sort($oldPegawaiIds);

            $normalizedIds = collect(is_array($pegawaiIds) ? $pegawaiIds : [$pegawaiIds])
                ->map(fn ($pid) => (int) $pid)
                ->filter(fn ($pid) => $pid > 0)
                ->unique()
                ->values()
                ->all();

            $sortedNewIds = $normalizedIds;
            sort($sortedNewIds);
            $pegawaiChanged = $oldPegawaiIds !== $sortedNewIds;
            $primaryPegawaiId = $normalizedIds[0] ?? null;

            $updateData = [
                'disposisi_pegawai_id' => $primaryPegawaiId,
                'disposisi_by' => $actorId,
                'disposisi_at' => now(),
                'disposisi_catatan' => $catatan,
                'status_disposisi' => SuratMasuk::STATUS_DIDISPOSISIKAN,
            ];

            if ($ttdFile instanceof UploadedFile) {
                $updateData['disposisi_ttd_path'] = $this->fileStorage->store($ttdFile, 'arsip/disposisi-ttd', private: true);
            } elseif (! empty($acaraData['disposisi_ttd_signature'])) {
                $rawSignature = (string) $acaraData['disposisi_ttd_signature'];
                if (! preg_match('/^data:image\/(png|jpeg|jpg);base64,([A-Za-z0-9+\/=]+)$/', $rawSignature, $matches)) {
                    throw ValidationException::withMessages([
                        'disposisi_ttd_signature' => 'Format tanda tangan digital tidak valid.',
                    ]);
                }
                $decoded = base64_decode($matches[2], true);
                if ($decoded === false || $decoded === '') {
                    throw ValidationException::withMessages([
                        'disposisi_ttd_signature' => 'Data tanda tangan tidak valid atau kosong.',
                    ]);
                }
                $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
                $updateData['disposisi_ttd_path'] = $this->fileStorage->storeContents(
                    $decoded,
                    'arsip/disposisi-ttd',
                    $ext,
                    private: true
                );
            } elseif (! empty($acaraData['clear_disposisi_ttd'])) {
                $updateData['disposisi_ttd_path'] = null;
            }

            foreach (['nama_acara', 'lokasi_acara', 'disposisi_catatan_lain'] as $textCol) {
                if (array_key_exists($textCol, $acaraData)) {
                    $updateData[$textCol] = ! empty($acaraData[$textCol]) ? trim((string) $acaraData[$textCol]) : null;
                }
            }
            foreach (['tanggal_acara', 'jam_mulai_acara', 'jam_selesai_acara'] as $col) {
                if (array_key_exists($col, $acaraData)) {
                    $updateData[$col] = $acaraData[$col] ?: null;
                }
            }

            if ($pegawaiChanged) {
                $updateData['pegawai_dibaca_at'] = null;
                $updateData['catatan_tindak_lanjut'] = null;
                $updateData['tindak_lanjut_at'] = null;
            }

            $surat->update($updateData);
            $surat->disposisiPegawais()->sync($normalizedIds);
            $surat->refresh();

            if (! empty($oldTtdPath) && array_key_exists('disposisi_ttd_path', $updateData) && $oldTtdPath !== $updateData['disposisi_ttd_path']) {
                $this->fileStorage->delete($oldTtdPath, private: true);
            }

            $this->generateAndStoreLembarDisposisi($surat);
            $surat->refresh();

            $newValues = array_merge($surat->getChanges(), [
                'disposisi_pegawai_ids' => $normalizedIds,
                'lembar_disposisi_path' => $surat->lembar_disposisi_path,
            ]);

            $this->recordAudit('disposisi_surat_masuk', $surat->id, $oldValues, $newValues);
            $this->scheduleDisposisiNotification($surat->id);
            $this->scheduleDisposisiCompletedToAdminArsip($surat->id);

            return $surat->load([
                'disposisiPegawai:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawai.unitKerja:id,nama',
                'disposisiPegawai.jabatanFungsional:id,nama',
                'disposisiPegawais:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawais.unitKerja:id,nama',
                'disposisiPegawais.jabatanFungsional:id,nama',
                'disposisiBy:id,name,email',
                'pembuat:id,name,email',
            ]);
        });
    }

    /**
     * Menandai disposisi sudah dibaca oleh pegawai yang ditunjuk.
     */
    public function markReadByPegawai(SuratMasuk $surat, int $pegawaiId): SuratMasuk
    {
        if ($surat->isAssignedToPegawai($pegawaiId)) {
            $now = now();
            if ($surat->pegawai_dibaca_at === null) {
                $surat->update(['pegawai_dibaca_at' => $now]);
                $surat->refresh();
            }

            DB::table('core_arsip_surat_masuk_pegawai')
                ->where('surat_masuk_id', $surat->id)
                ->where('pegawai_id', $pegawaiId)
                ->whereNull('dibaca_at')
                ->update(['dibaca_at' => $now, 'updated_at' => $now]);
        }

        return $surat;
    }

    /**
     * Memperbarui status tindak lanjut oleh pegawai yang ditunjuk dari SIMPEG.
     */
    public function submitTindakLanjut(
        int $id,
        string $statusDisposisi,
        ?string $catatanTindakLanjut,
        int $actorId
    ): SuratMasuk {
        return DB::transaction(function () use ($id, $statusDisposisi, $catatanTindakLanjut, $actorId) {
            $surat = SuratMasuk::findOrFail($id);
            $oldValues = $surat->getOriginal();

            $surat->update([
                'status_disposisi' => $statusDisposisi,
                'pegawai_dibaca_at' => $surat->pegawai_dibaca_at ?? now(),
                'catatan_tindak_lanjut' => $catatanTindakLanjut,
                'tindak_lanjut_at' => now(),
            ]);
            $newValues = array_merge($surat->getChanges(), ['updated_by' => $actorId]);
            $surat->refresh();
            $this->recordAudit('tindak_lanjut_surat_masuk', $surat->id, $oldValues, $newValues, 'SIMPEG');

            return $surat->load([
                'disposisiPegawai:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawai.unitKerja:id,nama',
                'disposisiPegawai.jabatanFungsional:id,nama',
                'disposisiPegawais:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
                'disposisiPegawais.unitKerja:id,nama',
                'disposisiPegawais.jabatanFungsional:id,nama',
                'disposisiBy:id,name,email',
                'pembuat:id,name,email',
            ]);
        });
    }

    /**
     * Menghasilkan dan menyimpan PDF Lembar Disposisi ke storage privat.
     */
    public function generateAndStoreLembarDisposisi(SuratMasuk $surat): string
    {
        $oldPath = $surat->lembar_disposisi_path;
        $pdfBytes = $this->pdfService()->generateBytes($surat);
        $newPath = $this->fileStorage->storeContents($pdfBytes, 'arsip/lembar-disposisi', 'pdf', private: true);

        $surat->forceFill([
            'lembar_disposisi_path' => $newPath,
            'lembar_disposisi_generated_at' => now(),
        ])->save();

        if (! empty($oldPath) && $oldPath !== $newPath) {
            $this->fileStorage->delete($oldPath, private: true);
        }

        return $pdfBytes;
    }

    /**
     * Mengambil binary PDF Lembar Disposisi (dari storage atau generate ulang bila belum ada).
     */
    public function getLembarDisposisiPdfBytes(SuratMasuk $surat): string
    {
        if (! empty($surat->lembar_disposisi_path) && $this->fileStorage->exists($surat->lembar_disposisi_path, private: true)) {
            $tmpPath = $this->fileStorage->temporaryLocalPath($surat->lembar_disposisi_path, private: true);
            $contents = @file_get_contents($tmpPath);
            if ($contents !== false && $contents !== '') {
                return $contents;
            }
        }

        return $this->generateAndStoreLembarDisposisi($surat);
    }

    /**
     * Menghapus (soft delete) surat masuk.
     */
    public function delete(int $id, int $actorId): void
    {
        DB::transaction(function () use ($id, $actorId) {
            $surat = SuratMasuk::findOrFail($id);
            $oldValues = $surat->getOriginal();
            $surat->delete();

            $this->recordAudit('delete_surat_masuk', $id, $oldValues, ['deleted_by' => $actorId]);
        });
    }

    private function schedulePendingDisposisiToPimpinan(int $suratId): void
    {
        DB::afterCommit(function () use ($suratId): void {
            try {
                $surat = SuratMasuk::with('pembuat')->find($suratId);
                if (! $surat) {
                    return;
                }

                $pimpinanUsers = User::query()
                    ->where('is_active', true)
                    ->whereHas('roles', fn ($q) => $q->where('slug', 'pimpinan'))
                    ->get();

                if ($pimpinanUsers->isEmpty()) {
                    return;
                }

                $moduleId = Module::query()->where('code', 'arsip')->value('id');
                $priority = in_array($surat->sifat_surat, [SuratMasuk::SIFAT_PENTING, SuratMasuk::SIFAT_SEGERA, SuratMasuk::SIFAT_RAHASIA], true)
                    ? 'high'
                    : 'normal';

                $penginput = $surat->pembuat?->name ?: 'Admin Arsip';
                $title = "Surat Masuk Menunggu Disposisi: {$surat->perihal}";
                $message = "Surat masuk baru No. {$surat->nomor_surat_asal} dari {$surat->asal_surat} (Agenda {$surat->nomor_agenda}) telah dicatat oleh {$penginput} dan menunggu disposisi Pimpinan.";

                $notifService = app(SystemNotificationService::class);
                foreach ($pimpinanUsers as $pimpinanUser) {
                    $notifService->create($pimpinanUser, [
                        'module_id' => $moduleId,
                        'type' => 'surat_masuk_menunggu_disposisi',
                        'title' => $title,
                        'message' => $message,
                        'url' => "/arsip/surat-masuk/{$surat->id}",
                        'entity_type' => 'surat_masuk',
                        'entity_id' => $surat->id,
                        'priority' => $priority,
                        'dedup_key' => "sm_pending_disposisi_{$surat->id}_{$pimpinanUser->id}",
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi surat masuk ke pimpinan: ' . $e->getMessage());
            }
        });
    }

    private function scheduleDisposisiCompletedToAdminArsip(int $suratId): void
    {
        DB::afterCommit(function () use ($suratId): void {
            try {
                $surat = SuratMasuk::with(['disposisiPegawai', 'disposisiPegawais', 'disposisiBy', 'pembuat'])->find($suratId);
                if (! $surat) {
                    return;
                }

                $recipients = $surat->disposisiPegawais->isNotEmpty()
                    ? $surat->disposisiPegawais
                    : collect([$surat->disposisiPegawai])->filter();
                if ($recipients->isEmpty()) {
                    return;
                }

                $adminArsipUsers = User::query()
                    ->where('is_active', true)
                    ->where(function ($q) use ($surat) {
                        $q->whereHas('roles', fn ($rq) => $rq->where('slug', 'admin_arsip'));
                        if ($surat->created_by) {
                            $q->orWhere('id', $surat->created_by);
                        }
                    })
                    ->get()
                    ->unique('id');

                if ($adminArsipUsers->isEmpty()) {
                    return;
                }

                $moduleId = Module::query()->where('code', 'arsip')->value('id');
                $priority = in_array($surat->sifat_surat, [SuratMasuk::SIFAT_PENTING, SuratMasuk::SIFAT_SEGERA, SuratMasuk::SIFAT_RAHASIA], true)
                    ? 'high'
                    : 'normal';

                $pimpinanName = $surat->disposisiBy?->name ?: 'Pimpinan';
                $pegawaiNames = $recipients->pluck('nama_lengkap')->filter()->implode(', ');
                $title = "Disposisi Ditetapkan: {$surat->nomor_agenda}";
                $message = "{$pimpinanName} telah mendisposisikan surat \"{$surat->perihal}\" kepada {$pegawaiNames}." .
                    (! empty($surat->disposisi_catatan) ? " Catatan: {$surat->disposisi_catatan}" : '');

                $notifService = app(SystemNotificationService::class);
                foreach ($adminArsipUsers as $adminUser) {
                    if ((int) $adminUser->id === (int) $surat->disposisi_by) {
                        continue;
                    }
                    $notifService->create($adminUser, [
                        'module_id' => $moduleId,
                        'type' => 'disposisi_surat_masuk_selesai',
                        'title' => $title,
                        'message' => $message,
                        'url' => "/arsip/surat-masuk/{$surat->id}",
                        'entity_type' => 'surat_masuk',
                        'entity_id' => $surat->id,
                        'priority' => $priority,
                        'dedup_key' => "disposisi_sm_arsip_{$surat->id}_{$adminUser->id}_" . ($surat->disposisi_at?->timestamp ?? time()),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi balik disposisi ke Admin Arsip: ' . $e->getMessage());
            }
        });
    }

    private function scheduleDisposisiNotification(int $suratId): void
    {
        DB::afterCommit(function () use ($suratId): void {
            try {
                $surat = SuratMasuk::with(['disposisiPegawai.user', 'disposisiPegawais.user', 'disposisiBy'])->find($suratId);
                if (! $surat) {
                    return;
                }

                $recipients = $surat->disposisiPegawais->isNotEmpty()
                    ? $surat->disposisiPegawais
                    : collect([$surat->disposisiPegawai])->filter();

                $targetUsers = $recipients
                    ->map(fn ($p) => ['pegawai_id' => (int) $p->id, 'user' => $p->user])
                    ->filter(fn ($entry) => $entry['user'] !== null)
                    ->unique(fn ($entry) => $entry['user']->id)
                    ->values();

                if ($targetUsers->isEmpty()) {
                    return;
                }

                $acara = trim((string) ($surat->nama_acara ?: $surat->perihal));
                $title = "Disposisi Tugas: {$acara}";

                $parts = [];
                $pemberi = $surat->disposisiBy?->name;
                $parts[] = $pemberi
                    ? "Anda mendapat disposisi dari {$pemberi} untuk mengikuti: {$acara}."
                    : "Anda mendapat disposisi penugasan untuk mengikuti: {$acara}.";

                if ($surat->tanggal_acara) {
                    $tglStr = Carbon::parse($surat->tanggal_acara)->translatedFormat('d M Y');
                    $jamMulai = $surat->jam_mulai_acara ? substr((string) $surat->jam_mulai_acara, 0, 5) : null;
                    $jamSelesai = $surat->jam_selesai_acara ? substr((string) $surat->jam_selesai_acara, 0, 5) : null;
                    $jamStr = $jamMulai
                        ? ($jamSelesai ? " pukul {$jamMulai} - {$jamSelesai}" : " pukul {$jamMulai}")
                        : '';
                    $parts[] = "Jadwal: {$tglStr}{$jamStr}.";
                }

                if (! empty($surat->lokasi_acara)) {
                    $parts[] = "Lokasi: {$surat->lokasi_acara}.";
                }

                if (! empty($surat->disposisi_catatan)) {
                    $parts[] = "Catatan: {$surat->disposisi_catatan}";
                }

                $message = implode(' ', $parts);
                $moduleId = Module::query()->where('code', 'simpeg')->value('id');
                $priority = in_array($surat->sifat_surat, [SuratMasuk::SIFAT_PENTING, SuratMasuk::SIFAT_SEGERA, SuratMasuk::SIFAT_RAHASIA], true)
                    ? 'high'
                    : 'normal';

                $notifService = app(SystemNotificationService::class);
                $timestamp = $surat->disposisi_at?->timestamp ?? time();

                foreach ($targetUsers as $entry) {
                    $notifService->create($entry['user'], [
                        'module_id' => $moduleId,
                        'type' => 'disposisi_surat_masuk',
                        'title' => $title,
                        'message' => $message,
                        'url' => '/simpeg/nomor-surat/surat-masuk',
                        'entity_type' => 'surat_masuk',
                        'entity_id' => $surat->id,
                        'priority' => $priority,
                        'dedup_key' => "disposisi_sm_{$surat->id}_{$entry['pegawai_id']}_{$timestamp}",
                    ]);
                }

                app(MobilePushService::class)->sendToUsers(
                    $targetUsers->map(fn ($entry) => $entry['user']->id)->all(),
                    $title,
                    $message,
                    [
                        'type' => 'disposisi_surat_masuk',
                        'surat_masuk_id' => (string) $surat->id,
                        'route' => '/simpeg/disposisi',
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi disposisi surat masuk: ' . $e->getMessage());
            }
        });
    }

    private function recordAudit(string $action, int $recordId, array $oldValues, array $newValues, string $module = 'ARSIP'): void
    {
        try {
            AuditLogService::record(
                module: $module,
                action: $action,
                tableName: 'core_arsip_surat_masuk',
                recordId: $recordId,
                oldValues: $oldValues ?: null,
                newValues: $newValues
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log {$action} surat masuk: " . $e->getMessage());
        }
    }
}
