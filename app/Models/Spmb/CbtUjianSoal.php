<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CbtUjianSoal extends Model
{
    protected $table = 'spmb_cbt_ujian_soal';

    protected $fillable = [
        'cbt_ujian_id',
        'cbt_soal_id',
        'urutan',
        'bobot_override',
        'is_active',
        'dianulir_at',
        'alasan_anulir',
        'dianulir_oleh',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'bobot_override' => 'decimal:2',
        'is_active' => 'boolean',
        'dianulir_at' => 'datetime',
    ];

    public function ujian(): BelongsTo
    {
        return $this->belongsTo(CbtUjian::class, 'cbt_ujian_id');
    }

    public function soal(): BelongsTo
    {
        return $this->belongsTo(CbtSoal::class, 'cbt_soal_id');
    }
}
