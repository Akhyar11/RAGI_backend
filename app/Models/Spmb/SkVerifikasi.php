<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SkVerifikasi extends Model
{
    protected $table = 'spmb_sk_verifikasi';

    protected $fillable = ['pendaftaran_id', 'token', 'snapshot', 'hash_isi', 'signature', 'revoked_at'];

    protected $casts = [
        'snapshot' => 'array',
        'revoked_at' => 'datetime',
    ];

    public function pendaftaran(): BelongsTo
    {
        return $this->belongsTo(PendaftaranCalonMhs::class, 'pendaftaran_id');
    }
}
