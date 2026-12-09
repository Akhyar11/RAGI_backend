<?php

namespace App\Models\Spmb;

use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CbtUjian extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_AKTIF = 'aktif';
    public const STATUS_DITUTUP = 'ditutup';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_AKTIF,
        self::STATUS_DITUTUP,
    ];

    protected $table = 'spmb_cbt_ujian';

    protected $fillable = [
        'kode_ujian',
        'judul',
        'deskripsi',
        'gelombang_id',
        'jalur_masuk_id',
        'program_studi_id',
        'tahun_akademik_id',
        'dibuka_at',
        'ditutup_at',
        'durasi_menit',
        'maks_percobaan',
        'acak_soal',
        'acak_opsi',
        'tampilkan_hasil_ke_peserta',
        'syarat_status_pendaftaran',
        'wajib_lunas_pendaftaran',
        'nilai_ambang_lulus',
        'nilai_ambang_beasiswa',
        'status',
        'dibuat_oleh',
    ];

    protected $casts = [
        'dibuka_at' => 'datetime',
        'ditutup_at' => 'datetime',
        'durasi_menit' => 'integer',
        'maks_percobaan' => 'integer',
        'acak_soal' => 'boolean',
        'acak_opsi' => 'boolean',
        'tampilkan_hasil_ke_peserta' => 'boolean',
        'wajib_lunas_pendaftaran' => 'boolean',
        'nilai_ambang_lulus' => 'decimal:2',
        'nilai_ambang_beasiswa' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (CbtUjian $ujian) {
            if (! $ujian->kode_akses) {
                do {
                    $kode = self::acakKodeAkses();
                } while (self::withTrashed()->where('kode_akses', $kode)->exists());
                $ujian->kode_akses = $kode;
            }
        });
    }

    /** Tanpa 0/O dan 1/I agar mudah didiktekan dan diketik ulang. */
    private static function acakKodeAkses(): string
    {
        $huruf = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        return implode('', array_map(fn () => $huruf[random_int(0, strlen($huruf) - 1)], range(1, 6)));
    }

    public function gelombang(): BelongsTo
    {
        return $this->belongsTo(GelombangPenerimaan::class, 'gelombang_id');
    }

    public function jalurMasuk(): BelongsTo
    {
        return $this->belongsTo(JalurMasuk::class, 'jalur_masuk_id');
    }

    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    public function tahunAkademik(): BelongsTo
    {
        return $this->belongsTo(TahunAkademik::class, 'tahun_akademik_id');
    }

    public function ujianSoal(): HasMany
    {
        return $this->hasMany(CbtUjianSoal::class, 'cbt_ujian_id')->orderBy('urutan')->orderBy('id');
    }

    public function batches(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(CbtBatch::class, 'spmb_cbt_ujian_batch', 'cbt_ujian_id', 'cbt_batch_id')
            ->orderByPivot('urutan');
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(CbtPeserta::class, 'cbt_ujian_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CbtAttempt::class, 'cbt_ujian_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
