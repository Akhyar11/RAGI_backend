<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CbtJawaban extends Model
{
    protected $table = 'spmb_cbt_jawaban';

    protected $fillable = [
        'attempt_id',
        'cbt_ujian_soal_id',
        'cbt_soal_id',
        'opsi_dipilih_id',
        'jawaban_teks',
        'is_ragu',
        'is_benar',
        'skor_diperoleh',
        'catatan_koreksi',
    ];

    protected $casts = [
        'is_ragu' => 'boolean',
        'is_benar' => 'boolean',
        'skor_diperoleh' => 'decimal:2',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(CbtAttempt::class, 'attempt_id');
    }

    public function ujianSoal(): BelongsTo
    {
        return $this->belongsTo(CbtUjianSoal::class, 'cbt_ujian_soal_id');
    }

    public function soal(): BelongsTo
    {
        return $this->belongsTo(CbtSoal::class, 'cbt_soal_id');
    }

    public function opsiDipilih(): BelongsTo
    {
        return $this->belongsTo(CbtSoalOpsi::class, 'opsi_dipilih_id');
    }
}
