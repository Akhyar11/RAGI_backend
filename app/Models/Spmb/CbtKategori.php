<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CbtKategori extends Model
{
    use SoftDeletes;

    protected $table = 'spmb_cbt_kategori';

    protected $fillable = [
        'kode',
        'nama',
        'deskripsi',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function soal(): HasMany
    {
        return $this->hasMany(CbtSoal::class, 'kategori_id');
    }
}
