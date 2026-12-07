<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KelasGabunganItem extends Model
{
    protected $table = 'siakad_kelas_gabungan_items';

    protected $fillable = [
        'group_id',
        'kelas_id',
        'is_primary',
    ];

    protected $casts = [
        'group_id' => 'integer',
        'kelas_id' => 'integer',
        'is_primary' => 'boolean',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(KelasGabunganGroup::class, 'group_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }
}
