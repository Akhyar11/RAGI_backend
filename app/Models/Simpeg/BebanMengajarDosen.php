<?php

namespace App\Models\Simpeg;

use App\Models\Siakad\Dosen;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BebanMengajarDosen extends Model
{
    use SoftDeletes;

    protected $table = 'simpeg_beban_mengajar_dosen';

    protected $fillable = [
        'dosen_id',
        'beban_sks_wajib',
        'tarif_sks_pagi',
        'tarif_sks_petang',
        'tarif_sks_pagi_gabungan',
        'tarif_sks_petang_gabungan',
        'tarif_sks_praktikum',
        'tarif_transport_harian',
        'tunjangan_tambahan',
        'is_active',
        'catatan',
        'created_by',
    ];

    protected $casts = [
        'dosen_id' => 'integer',
        'beban_sks_wajib' => 'float',
        'tarif_sks_pagi' => 'float',
        'tarif_sks_petang' => 'float',
        'tarif_sks_pagi_gabungan' => 'float',
        'tarif_sks_petang_gabungan' => 'float',
        'tarif_sks_praktikum' => 'float',
        'tarif_transport_harian' => 'float',
        'tunjangan_tambahan' => 'float',
        'is_active' => 'boolean',
        'created_by' => 'integer',
    ];

    public function dosen(): BelongsTo
    {
        return $this->belongsTo(Dosen::class, 'dosen_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
