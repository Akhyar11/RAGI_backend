<?php

namespace App\Models\Sippm;

use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProposalMitra extends Model
{
    use HasFactory;

    protected $table = 'sippm_proposal_mitra';

    protected $fillable = [
        'proposal_id',
        'tipe_mitra_id',
        'jenis_mitra_id',
        'nama_mitra',
        'nama_pimpinan',
        'jabatan_pimpinan',
        'alamat_mitra',
        'jarak_mitra_pt',
        'kontribusi_pendanaan',
        'bidang_masalah',
        'file_surat_permintaan_path',
        'file_surat_pernyataan_path',
    ];

    protected $casts = [
        'jarak_mitra_pt' => 'decimal:2',
    ];

    protected $appends = ['file_surat_permintaan_url', 'file_surat_pernyataan_url'];

    public function getFileSuratPermintaanUrlAttribute(): ?string
    {
        if (empty($this->file_surat_permintaan_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_surat_permintaan_path);
    }

    public function getFileSuratPernyataanUrlAttribute(): ?string
    {
        if (empty($this->file_surat_pernyataan_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_surat_pernyataan_path);
    }

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function tipeMitra()
    {
        return $this->belongsTo(MasterTipeMitra::class, 'tipe_mitra_id');
    }

    public function jenisMitra()
    {
        return $this->belongsTo(MasterJenisMitra::class, 'jenis_mitra_id');
    }
}
