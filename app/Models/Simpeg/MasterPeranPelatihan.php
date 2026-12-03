<?php

namespace App\Models\Simpeg;

use Illuminate\Database\Eloquent\Model;

class MasterPeranPelatihan extends Model
{
    protected $table = 'simpeg_master_peran_pelatihan';

    protected $fillable = [
        'nama',
        'deskripsi',
        'urutan',
        'is_active',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'is_active' => 'boolean',
    ];

    public function riwayatPelatihan()
    {
        return $this->hasMany(RiwayatPelatihan::class, 'peran_id');
    }
}
