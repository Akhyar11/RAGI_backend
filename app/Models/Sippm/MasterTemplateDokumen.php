<?php

namespace App\Models\Sippm;

use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterTemplateDokumen extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_master_template_dokumen';

    protected $fillable = [
        'jenis_kegiatan',
        'tipe_dokumen',
        'nama',
        'kategori',
        'file_path',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $appends = ['file_url'];

    public function getFileUrlAttribute(): ?string
    {
        if (empty($this->file_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_path);
    }
}
