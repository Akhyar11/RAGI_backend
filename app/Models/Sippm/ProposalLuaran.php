<?php

namespace App\Models\Sippm;

use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProposalLuaran extends Model
{
    use HasFactory;

    protected $table = 'sippm_proposal_luaran';

    protected $fillable = [
        'proposal_id',
        'kategori_luaran_id',
        'jenis_luaran_id',
        'deskripsi',
        'link_luaran',
        'file_luaran_path',
    ];

    protected $appends = ['file_luaran_url'];

    public function getFileLuaranUrlAttribute(): ?string
    {
        if (empty($this->file_luaran_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_luaran_path);
    }

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function kategoriLuaran()
    {
        return $this->belongsTo(MasterKategoriLuaran::class, 'kategori_luaran_id');
    }

    public function jenisLuaran()
    {
        return $this->belongsTo(MasterJenisLuaran::class, 'jenis_luaran_id');
    }
}
