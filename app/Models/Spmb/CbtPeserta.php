<?php

namespace App\Models\Spmb;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CbtPeserta extends Model
{
    public const STATUS_DIUNDANG = 'diundang';
    public const STATUS_MULAI = 'mulai';
    public const STATUS_SELESAI = 'selesai';

    public const STATUSES = [
        self::STATUS_DIUNDANG,
        self::STATUS_MULAI,
        self::STATUS_SELESAI,
    ];

    protected $table = 'spmb_cbt_peserta';

    protected $fillable = [
        'cbt_ujian_id',
        'pendaftaran_id',
        'status_undangan',
        'catatan',
        'ditugaskan_oleh',
    ];

    public function ujian(): BelongsTo
    {
        return $this->belongsTo(CbtUjian::class, 'cbt_ujian_id');
    }

    public function pendaftaran(): BelongsTo
    {
        return $this->belongsTo(PendaftaranCalonMhs::class, 'pendaftaran_id');
    }

    public function penugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditugaskan_oleh');
    }
}
