<?php

namespace App\Models\Spmb;

use App\Events\Spmb\CbtRekapBerubah;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;
use Throwable;

class CbtAttempt extends Model
{
    public const STATUS_BERLANGSUNG = 'berlangsung';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_KADALUARSA = 'kadaluarsa';

    public const STATUSES = [
        self::STATUS_BERLANGSUNG,
        self::STATUS_SELESAI,
        self::STATUS_KADALUARSA,
    ];

    public const REKOMENDASI_LAYAK_BEASISWA = 'layak_beasiswa';
    public const REKOMENDASI_MEMENUHI = 'memenuhi_standar';
    public const REKOMENDASI_MATRIKULASI = 'perlu_matrikulasi';
    public const REKOMENDASI_BELUM_DINILAI = 'menunggu_evaluasi';

    public const REKOMENDASI = [
        self::REKOMENDASI_LAYAK_BEASISWA,
        self::REKOMENDASI_MEMENUHI,
        self::REKOMENDASI_MATRIKULASI,
        self::REKOMENDASI_BELUM_DINILAI,
    ];

    protected $table = 'spmb_cbt_attempt';

    protected static function booted(): void
    {
        $siarkan = static function (self $attempt): void {
            // Gangguan server realtime tidak boleh menggagalkan peserta yang sedang ujian.
            try {
                CbtRekapBerubah::dispatch((int) $attempt->getKey());
            } catch (Throwable $e) {
                Log::warning('SPMB CBT: gagal menyiarkan perubahan rekap.', ['attempt_id' => $attempt->getKey(), 'error' => $e->getMessage()]);
            }
        };

        static::created($siarkan);
        static::updated($siarkan);
        static::deleted($siarkan);
    }

    protected $fillable = [
        'cbt_ujian_id',
        'pendaftaran_id',
        'user_id',
        'attempt_ke',
        'started_at',
        'deadline_at',
        'submitted_at',
        'durasi_detik',
        'status',
        'urutan_soal_ids',
        'jumlah_benar',
        'jumlah_salah',
        'nilai_akhir',
        'skor_per_kategori',
        'rekomendasi_hasil',
        'butuh_penilaian_manual',
        'catatan_panitia',
        'dievaluasi_oleh',
        'dievaluasi_at',
    ];

    protected $casts = [
        'attempt_ke' => 'integer',
        'started_at' => 'datetime',
        'deadline_at' => 'datetime',
        'submitted_at' => 'datetime',
        'durasi_detik' => 'integer',
        'urutan_soal_ids' => 'array',
        'jumlah_benar' => 'integer',
        'jumlah_salah' => 'integer',
        'nilai_akhir' => 'decimal:2',
        'skor_per_kategori' => 'array',
        'butuh_penilaian_manual' => 'boolean',
        'dievaluasi_at' => 'datetime',
    ];

    public function ujian(): BelongsTo
    {
        return $this->belongsTo(CbtUjian::class, 'cbt_ujian_id');
    }

    public function pendaftaran(): BelongsTo
    {
        return $this->belongsTo(PendaftaranCalonMhs::class, 'pendaftaran_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dievaluasi_oleh');
    }

    public function jawaban(): HasMany
    {
        return $this->hasMany(CbtJawaban::class, 'attempt_id');
    }
}
