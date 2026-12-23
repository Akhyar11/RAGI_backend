<?php

namespace App\Models\Sinapra;

use App\Models\Aset;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterAsalPengadaan extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sinapra_master_asal_pengadaan';

    protected $fillable = [
        'kode',
        'nama',
        'keterangan',
        'is_active',
        'urutan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    /**
     * Relasi ke inventaris aset SINAPRA
     */
    public function aset(): HasMany
    {
        return $this->hasMany(Aset::class, 'asal_pengadaan_id');
    }
}
