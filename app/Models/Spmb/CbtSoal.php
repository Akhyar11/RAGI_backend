<?php

namespace App\Models\Spmb;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CbtSoal extends Model
{
    use SoftDeletes;

    public const TIPE_PILIHAN_GANDA = 'pilihan_ganda';
    public const TIPE_ISIAN_SINGKAT = 'isian_singkat';
    public const TIPE_URAIAN = 'uraian';

    public const TIPE = [
        self::TIPE_PILIHAN_GANDA,
        self::TIPE_ISIAN_SINGKAT,
        self::TIPE_URAIAN,
    ];

    public const TINGKAT_MUDAH = 'mudah';
    public const TINGKAT_SEDANG = 'sedang';
    public const TINGKAT_SUKAR = 'sukar';

    public const TINGKAT = [
        self::TINGKAT_MUDAH,
        self::TINGKAT_SEDANG,
        self::TINGKAT_SUKAR,
    ];

    protected $table = 'spmb_cbt_soal';

    protected $fillable = [
        'kategori_id',
        'tipe_soal',
        'tingkat_kesulitan',
        'bobot',
        'pertanyaan',
        'gambar_path',
        'kunci_jawaban',
        'pembahasan',
        'is_active',
        'dibuat_oleh',
    ];

    protected $casts = [
        'bobot' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(CbtKategori::class, 'kategori_id');
    }

    public function opsi(): HasMany
    {
        return $this->hasMany(CbtSoalOpsi::class, 'cbt_soal_id')->orderBy('urutan')->orderBy('id');
    }

    public function ujianSoal(): HasMany
    {
        return $this->hasMany(CbtUjianSoal::class, 'cbt_soal_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
