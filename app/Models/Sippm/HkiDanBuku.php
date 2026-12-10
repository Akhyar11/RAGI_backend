<?php

namespace App\Models\Sippm;

use App\Models\Simpeg\Pegawai;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HkiDanBuku extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_hki_dan_buku';

    public const KATEGORI_MAP = [
        'paten' => 'paten',
        'paten_sederhana' => 'paten',
        'hak_cipta' => 'hak_cipta',
        'merek' => 'hak_cipta',
        'prototype' => 'hak_cipta',
        'desain_industri' => 'desain_industri',
        'buku_ajar' => 'buku_ajar',
    ];

    protected $fillable = [
        'proposal_id',
        'pegawai_id',
        'jenis_luaran',
        'judul',
        'nomor_pencatatan_isbn',
        'penerbit_lembaga',
        'tgl_terbit_catat',
        'file_sertifikat_buku',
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
        'sister_id',
        'sumber_sinkronisasi',
        'synced_at',
    ];

    protected $casts = [
        'sdg_goals' => 'array',
        'tgl_terbit_catat' => 'date:Y-m-d',
        'is_verified_lppm' => 'boolean',
        'verified_at' => 'datetime:Y-m-d H:i:s',
        'synced_at' => 'datetime:Y-m-d H:i:s',
    ];

    protected $appends = [
        'file_sertifikat_buku_url',
        'file_proposal_url',
        'file_laporan_url',
        'file_pendukung_url',
    ];

    public function getFileSertifikatBukuUrlAttribute(): ?string
    {
        return $this->resolveFileUrl($this->file_sertifikat_buku);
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
