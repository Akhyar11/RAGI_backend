<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CbtBatch extends Model
{
    use SoftDeletes;

    protected $table = 'spmb_cbt_batch';

    protected $fillable = ['judul', 'deskripsi', 'is_active', 'dibuat_oleh'];

    protected $casts = ['is_active' => 'boolean'];

    public function soal(): HasMany
    {
        return $this->hasMany(CbtSoal::class, 'batch_id')->orderBy('urutan')->orderBy('id');
    }

    public function ujian(): BelongsToMany
    {
        return $this->belongsToMany(CbtUjian::class, 'spmb_cbt_ujian_batch', 'cbt_batch_id', 'cbt_ujian_id');
    }
}
