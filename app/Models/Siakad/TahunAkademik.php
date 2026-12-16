<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TahunAkademik extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'siakad_tahun_akademik';

    public const MODE_FULL_OBE = 'full_obe';
    public const MODE_SEMI_OBE = 'semi_obe';
    public const MODE_PERSENTASE = 'persentase';
    public const MODE_KONVENSIONAL = 'konvensional';
    public const MODE_PENILAIAN_OPTIONS = [
        self::MODE_FULL_OBE,
        self::MODE_SEMI_OBE,
        self::MODE_PERSENTASE,
        self::MODE_KONVENSIONAL,
    ];

    protected $fillable = [
        'kode',
        'id_feeder',
        'nama',
        'tahun_mulai',
        'tahun_selesai',
        'is_active',
        'mode_penilaian',
    ];

    protected $casts = [
        'tahun_mulai' => 'integer',
        'tahun_selesai' => 'integer',
        'is_active' => 'boolean',
    ];

    public function kelas()
    {
        return $this->hasMany(Kelas::class, 'tahun_akademik_id');
    }

    public function krs()
    {
        return $this->hasMany(Krs::class, 'tahun_akademik_id');
    }

    public function khs()
    {
        return $this->hasMany(Khs::class, 'tahun_akademik_id');
    }

    public function dosenPenugasan()
    {
        return $this->hasMany(DosenPenugasan::class, 'tahun_akademik_id');
    }

    /** Angkatan PMB = tahun akhir tahun akademik aktif (2026/2027 -> 2027). */
    public static function angkatanPmb(): int
    {
        $tahun = static::query()->where('is_active', true)->orderByDesc('kode')->value('tahun_selesai');

        return (int) ($tahun ?: now(config('spmb.timezone', 'Asia/Jakarta'))->year);
    }
}
