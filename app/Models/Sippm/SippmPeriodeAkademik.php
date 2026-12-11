<?php

namespace App\Models\Sippm;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SippmPeriodeAkademik extends Model
{
    use HasFactory, SoftDeletes;

    public const SEMESTER_TAHUNAN = 'tahunan';
    public const SEMESTER_GANJIL = 'ganjil';
    public const SEMESTER_GENAP = 'genap';

    public const SEMESTER_VALUES = [
        self::SEMESTER_TAHUNAN,
        self::SEMESTER_GANJIL,
        self::SEMESTER_GENAP,
    ];

    public const SEMESTER_LABELS = [
        self::SEMESTER_TAHUNAN => 'Satu Tahun Akademik Penuh',
        self::SEMESTER_GANJIL => 'Semester Ganjil',
        self::SEMESTER_GENAP => 'Semester Genap',
    ];

    protected $table = 'sippm_periode_akademik';

    protected $fillable = [
        'tahun_akademik',
        'semester',
        'nama_periode',
        'tanggal_mulai',
        'tanggal_selesai',
        'is_active',
        'keterangan',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date:Y-m-d',
        'tanggal_selesai' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
