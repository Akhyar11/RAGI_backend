<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;

class KeputusanMassal extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_BERJALAN = 'berjalan';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_GAGAL = 'gagal';

    protected $table = 'spmb_keputusan_massal';

    protected $fillable = [
        'user_id', 'aksi', 'catatan', 'status', 'total', 'diproses', 'berhasil', 'dilewati', 'gagal',
        'pendaftaran_ids', 'hasil', 'error', 'selesai_at',
    ];

    protected $casts = [
        'pendaftaran_ids' => 'array',
        'hasil' => 'array',
        'selesai_at' => 'datetime',
    ];

    public function aktif(): bool
    {
        return in_array($this->status, [self::STATUS_MENUNGGU, self::STATUS_BERJALAN], true);
    }
}
