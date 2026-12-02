<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class NilaiMahasiswa extends Model
{
    use SoftDeletes;

    public const SUMBER_LOKAL = 'lokal';
    public const SUMBER_LEGACY = 'legacy';
    public const SUMBER_PDDIKTI = 'pddikti';
    public const SUMBER_OPTIONS = [
        self::SUMBER_LOKAL,
        self::SUMBER_LEGACY,
        self::SUMBER_PDDIKTI,
    ];
    // Natural key huruf mutu standar pada kolom nilai_huruf (tabel ini tidak menyimpan FK skala_nilai_id).
    public const HURUF_MUTU_OPTIONS = ['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D', 'E', 'T'];

    protected $table = 'siakad_nilai_mahasiswa';

    protected $fillable = [
        'krs_detail_id',
        'nilai_harian',
        'nilai_uts',
        'nilai_uas',
        'nilai_praktik',
        'nilai_akhir',
        'nilai_huruf',
        'bobot_mutu',
        'is_final',
        'sumber',
        'synced_at',
        'diinput_oleh',
    ];

    protected $casts = [
        'nilai_harian' => 'decimal:2',
        'nilai_uts' => 'decimal:2',
        'nilai_uas' => 'decimal:2',
        'nilai_praktik' => 'decimal:2',
        'nilai_akhir' => 'decimal:2',
        'bobot_mutu' => 'decimal:2',
        'is_final' => 'boolean',
        'synced_at' => 'datetime',
    ];

    public function krsDetail()
    {
        return $this->belongsTo(KrsDetail::class, 'krs_detail_id');
    }

    public function diinputOleh()
    {
        return $this->belongsTo(User::class, 'diinput_oleh');
    }
}
