<?php

namespace App\Services\Sippm;

use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\PublikasiIlmiah;
use App\Services\Core\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class LuaranService
{
    public function __construct(
        protected ?FileStorageService $files = null
    ) {}

    protected function files(): FileStorageService
    {
        return $this->files ?? app(FileStorageService::class);
    }

    /**
     * Relasi standar untuk halaman detail/edit luaran beserta dokumen proposal & laporan terkait.
     *
     * @return list<string>
     */
    public function detailRelations(): array
    {
        return [
            'pegawai.unitKerja',
            'pegawai.dosen',
            'proposal.skema',
            'proposal.periode',
            'proposal.ketuaPegawai',
            'proposal.kontrak.laporan',
        ];
    }

    /**
     * Store a new publication output.
     */
    public function createPublikasi(array $data): PublikasiIlmiah
    {
        $publikasi = PublikasiIlmiah::create([
            'proposal_id' => $data['proposal_id'] ?? null,
            'pegawai_id' => $data['pegawai_id'],
            'judul_artikel' => $data['judul_artikel'],
            'jenis_publikasi' => $data['jenis_publikasi'],
            'nama_jurnal_prosiding' => $data['nama_jurnal_prosiding'],
            'indexing' => $data['indexing'] ?? 'lainnya',
            'volume_issue_tahun' => $data['volume_issue_tahun'],
            'doi' => $data['doi'] ?? null,
            'url_artikel' => $data['url_artikel'] ?? null,
            'file_artikel' => $data['file_artikel'] ?? null,
            'file_proposal_path' => $data['file_proposal_path'] ?? null,
            'file_laporan_path' => $data['file_laporan_path'] ?? null,
            'file_pendukung_path' => $data['file_pendukung_path'] ?? null,
            'publisher' => $data['publisher'] ?? null,
            'citation_count' => $data['citation_count'] ?? 0,
            'scopus_eid' => $data['scopus_eid'] ?? null,
            'sinta_article_id' => $data['sinta_article_id'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'is_verified_lppm' => false,
        ]);

        $this->recordAudit(
            'create',
            $publikasi,
            null,
            "Mendaftarkan publikasi ilmiah baru: {$publikasi->judul_artikel}",
            $publikasi->getAttributes()
        );

        return $publikasi->fresh($this->detailRelations());
    }

    /**
     * Update an existing publication output & its supporting documents.
     */
    public function updatePublikasi(
        PublikasiIlmiah $publikasi,
        array $data,
        array $uploadedFiles = [],
        array $removeFlags = []
    ): PublikasiIlmiah {
        $oldValues = $publikasi->getOriginal();

        $fileData = $this->processDocumentUploads(
            $publikasi,
            $uploadedFiles,
            $removeFlags,
            [
                'file_artikel' => 'file_artikel',
                'file_proposal' => 'file_proposal_path',
                'file_laporan' => 'file_laporan_path',
                'file_pendukung' => 'file_pendukung_path',
            ],
            'sippm/luaran/publikasi'
        );

        $publikasi->fill(array_merge($data, $fileData));
        $publikasi->save();

        $this->recordAudit(
            'update',
            $publikasi,
            $oldValues,
            "Memperbarui publikasi ilmiah ID {$publikasi->id}: {$publikasi->judul_artikel}",
            $publikasi->getChanges()
        );

        return $publikasi->fresh($this->detailRelations());
    }

    /**
     * Soft-delete a publication output.
     */
    public function deletePublikasi(PublikasiIlmiah $publikasi): void
    {
        $oldValues = $publikasi->getOriginal();
        $judul = $publikasi->judul_artikel;
        $publikasi->delete();

        $this->recordAudit(
            'delete',
            $publikasi,
            $oldValues,
            "Menghapus publikasi ilmiah: {$judul}",
            null
        );
    }

    /**
     * Store a new HKI or Book output.
     */
    public function createHkiDanBuku(array $data): HkiDanBuku
    {
        $hkiDanBuku = HkiDanBuku::create([
            'proposal_id' => $data['proposal_id'] ?? null,
            'pegawai_id' => $data['pegawai_id'],
            'jenis_luaran' => $data['jenis_luaran'],
            'judul' => $data['judul'],
            'nomor_pencatatan_isbn' => $data['nomor_pencatatan_isbn'],
            'penerbit_lembaga' => $data['penerbit_lembaga'],
            'tgl_terbit_catat' => $data['tgl_terbit_catat'],
            'file_sertifikat_buku' => $data['file_sertifikat_buku'] ?? null,
            'file_proposal_path' => $data['file_proposal_path'] ?? null,
            'file_laporan_path' => $data['file_laporan_path'] ?? null,
            'file_pendukung_path' => $data['file_pendukung_path'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'is_verified_lppm' => false,
        ]);

        $this->recordAudit(
            'create',
            $hkiDanBuku,
            null,
            "Mendaftarkan HKI / Buku baru: {$hkiDanBuku->judul}",
            $hkiDanBuku->getAttributes()
        );

        return $hkiDanBuku->fresh($this->detailRelations());
    }

    /**
     * Update an existing HKI / Patent / Book output & its supporting documents.
     */
    public function updateHkiDanBuku(
        HkiDanBuku $hkiDanBuku,
        array $data,
        array $uploadedFiles = [],
        array $removeFlags = []
    ): HkiDanBuku {
        $oldValues = $hkiDanBuku->getOriginal();

        $fileData = $this->processDocumentUploads(
            $hkiDanBuku,
            $uploadedFiles,
            $removeFlags,
            [
                'file_sertifikat_buku' => 'file_sertifikat_buku',
                'file_proposal' => 'file_proposal_path',
                'file_laporan' => 'file_laporan_path',
                'file_pendukung' => 'file_pendukung_path',
            ],
            'sippm/luaran/hki'
        );

        $hkiDanBuku->fill(array_merge($data, $fileData));
        $hkiDanBuku->save();

        $this->recordAudit(
            'update',
            $hkiDanBuku,
            $oldValues,
            "Memperbarui data HKI / Buku ID {$hkiDanBuku->id}: {$hkiDanBuku->judul}",
            $hkiDanBuku->getChanges()
        );

        return $hkiDanBuku->fresh($this->detailRelations());
    }

    /**
     * Soft-delete an HKI or Book output.
     */
    public function deleteHkiDanBuku(HkiDanBuku $hkiDanBuku): void
    {
        $oldValues = $hkiDanBuku->getOriginal();
        $judul = $hkiDanBuku->judul;
        $hkiDanBuku->delete();

        $this->recordAudit(
            'delete',
            $hkiDanBuku,
            $oldValues,
            "Menghapus HKI / Buku: {$judul}",
            null
        );
    }

    /**
     * Verify publication output (LPPM Admin).
     */
    public function verifyPublikasi(PublikasiIlmiah $publikasi): PublikasiIlmiah
    {
        $oldValues = $publikasi->getOriginal();
        $publikasi->update(['is_verified_lppm' => true]);

        $this->recordAudit(
            'verify',
            $publikasi,
            $oldValues,
            "Memverifikasi publikasi ilmiah ID: {$publikasi->id}",
            $publikasi->getChanges()
        );

        return $publikasi;
    }

    /**
     * Verify HKI or Book output (LPPM Admin).
     */
    public function verifyHkiDanBuku(HkiDanBuku $hkiDanBuku): HkiDanBuku
    {
        $oldValues = $hkiDanBuku->getOriginal();
        $hkiDanBuku->update(['is_verified_lppm' => true]);

        $this->recordAudit(
            'verify',
            $hkiDanBuku,
            $oldValues,
            "Memverifikasi HKI / Buku ID: {$hkiDanBuku->id}",
            $hkiDanBuku->getChanges()
        );

        return $hkiDanBuku;
    }

    /**
     * Memproses upload/hapus berkas dokumen luaran secara aman lewat FileStorageService (private disk).
     *
     * @param  array<string, mixed>  $uploadedFiles
     * @param  array<string, bool>  $removeFlags
     * @param  array<string, string>  $fieldMap  [requestInputKey => modelColumnName]
     * @return array<string, ?string>
     */
    private function processDocumentUploads(
        Model $model,
        array $uploadedFiles,
        array $removeFlags,
        array $fieldMap,
        string $baseDir
    ): array {
        $result = [];

        foreach ($fieldMap as $inputKey => $column) {
            $oldPath = $model->getAttribute($column);
            $newFile = $uploadedFiles[$inputKey] ?? null;
            $shouldRemove = ! empty($removeFlags[$inputKey]);

            if ($newFile instanceof UploadedFile) {
                $stored = $this->files()->store($newFile, $baseDir, private: true);
                if (! empty($oldPath)) {
                    $this->files()->delete($oldPath);
                }
                $result[$column] = $stored;
            } elseif ($shouldRemove && ! empty($oldPath)) {
                $this->files()->delete($oldPath);
                $result[$column] = null;
            }
        }

        return $result;
    }

    private function recordAudit(
        string $action,
        Model $model,
        ?array $oldValues,
        string $description,
        ?array $newValues = null
    ): void {
        try {
            AuditLogService::record(
                action: $action,
                module: 'sippm',
                entityType: $model::class,
                entityId: $model->getKey(),
                oldValues: $oldValues,
                newValues: $newValues,
                description: $description
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit log {$action} luaran: " . $e->getMessage());
        }
    }
}
