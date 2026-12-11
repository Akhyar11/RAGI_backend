<?php

namespace App\Models\Sippm;

use App\Models\Simpeg\Pegawai;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PublikasiIlmiah extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_publikasi_ilmiah';

    public const KATEGORI_MAP = [
        'scopus' => ['jenis' => 'jurnal_internasional_bereputasi', 'indexing' => 'scopus_q2'],
        'wos' => ['jenis' => 'jurnal_internasional_bereputasi', 'indexing' => 'wos'],
        'sinta_1_2' => ['jenis' => 'jurnal_nasional_terakreditasi', 'indexing' => 'sinta_2'],
        'sinta_3_6' => ['jenis' => 'jurnal_nasional_terakreditasi', 'indexing' => 'sinta_4'],
        'international' => ['jenis' => 'prosiding_internasional', 'indexing' => 'lainnya'],
        'national_indexed' => ['jenis' => 'jurnal_nasional_terakreditasi', 'indexing' => 'sinta_5'],
    ];

    protected $fillable = [
        'proposal_id',
        'pegawai_id',
        'judul_artikel',
        'jenis_publikasi',
        'nama_jurnal_prosiding',
        'indexing',
        'volume_issue_tahun',
        'tgl_terbit',
        'doi',
        'url_artikel',
        'file_artikel',
        'file_proposal_path',
        'file_laporan_path',
        'file_pendukung_path',
        'keterangan',
        'sdg_goals',
        'is_verified_lppm',
        'status_verifikasi',
        'catatan_verifikasi',
        'verified_by',
        'verified_at',
        'scopus_eid',
        'sinta_article_id',
        'sister_id',
        'citation_count',
        'publisher',
        'synced_at',
        'sumber_sinkronisasi',
    ];

    protected $casts = [
        'sdg_goals' => 'array',
        'tgl_terbit' => 'date:Y-m-d',
        'is_verified_lppm' => 'boolean',
        'verified_at' => 'datetime:Y-m-d H:i:s',
        'citation_count' => 'integer',
        'synced_at' => 'datetime:Y-m-d H:i:s',
    ];

    protected $appends = [
        'file_artikel_url',
        'file_proposal_url',
        'file_laporan_url',
        'file_pendukung_url',
    ];

    public function getFileArtikelUrlAttribute(): ?string
    {
        return $this->resolveFileUrl($this->file_artikel);
    }

    public function getFileProposalUrlAttribute(): ?string
    {
        return $this->resolveFileUrl($this->file_proposal_path);
    }

    public function getFileLaporanUrlAttribute(): ?string
    {
        return $this->resolveFileUrl($this->file_laporan_path);
    }

    public function getFilePendukungUrlAttribute(): ?string
    {
        return $this->resolveFileUrl($this->file_pendukung_path);
    }

    private function resolveFileUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return app(FileStorageService::class)->url($path, private: true);
    }

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function pegawai()
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
