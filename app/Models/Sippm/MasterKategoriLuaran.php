<?php

namespace App\Models\Sippm;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterKategoriLuaran extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_master_kategori_luaran';

    protected $fillable = [
        'kode',
        'nama',
        'deskripsi',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function jenisLuaran()
    {
        return $this->hasMany(MasterJenisLuaran::class, 'kategori_luaran_id');
    }
}
