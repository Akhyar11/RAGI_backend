<?php

namespace App\Models\Arsip;

use App\Models\Simpeg\Pegawai;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SuratMasuk extends Model
{
    use HasFactory, SoftDeletes;

    public const SIFAT_BIASA = 'biasa';
    public const SIFAT_PENTING = 'penting';
    public const SIFAT_SEGERA = 'segera';
    public const SIFAT_RAHASIA = 'rahasia';

    public const SIFAT_VALUES = [
        self::SIFAT_BIASA,
        self::SIFAT_PENTING,
        self::SIFAT_SEGERA,
        self::SIFAT_RAHASIA,
    ];

    public const STATUS_BELUM_DISPOSISI = 'belum_disposisi';
    public const STATUS_DIDISPOSISIKAN = 'didisposisikan';
    public const STATUS_DIPROSES = 'diproses';
    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DISPOSISI_VALUES = [
        self::STATUS_BELUM_DISPOSISI,
        self::STATUS_DIDISPOSISIKAN,
        self::STATUS_DIPROSES,
        self::STATUS_SELESAI,
    ];

    protected $table = 'core_arsip_surat_masuk';

    protected $fillable = [
        'nomor_agenda',
        'nomor_surat_asal',
        'asal_surat',
        'tanggal_surat',
        'tanggal_terima',
        'perihal',
        'nama_acara',
        'tanggal_acara',
        'jam_mulai_acara',
        'jam_selesai_acara',
        'lokasi_acara',
        'sifat_surat',
        'isi_ringkas',
        'file_surat_path',
        'disposisi_pegawai_id',
        'disposisi_by',
        'disposisi_at',
        'disposisi_catatan',
        'status_disposisi',
        'pegawai_dibaca_at',
        'catatan_tindak_lanjut',
        'tindak_lanjut_at',
        'created_by',
    ];

    protected $casts = [
        'tanggal_surat' => 'date:Y-m-d',
        'tanggal_terima' => 'date:Y-m-d',
        'tanggal_acara' => 'date:Y-m-d',
        'disposisi_at' => 'datetime',
        'pegawai_dibaca_at' => 'datetime',
        'tindak_lanjut_at' => 'datetime',
    ];

    protected $appends = [
        'file_surat_url',
        'has_file',
    ];

    public function getFileSuratUrlAttribute(): ?string
    {
        if (empty($this->file_surat_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_surat_path);
    }

    public function getHasFileAttribute(): bool
    {
        return ! empty($this->file_surat_path);
    }

    public function disposisiPegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'disposisi_pegawai_id');
    }

    public function disposisiBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposisi_by');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
