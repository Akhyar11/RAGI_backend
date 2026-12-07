<?php

namespace App\Models\Sippm;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterJenisLuaran extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_master_jenis_luaran';

    protected $fillable = [
        'kategori_luaran_id',
        'kode',
        'nama',
        'deskripsi',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function kategori()
    {
        return $this->belongsTo(MasterKategoriLuaran::class, 'kategori_luaran_id');
    }
}
