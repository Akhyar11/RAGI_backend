<?php

namespace App\Models\Arsip;

use App\Models\Simpeg\Pegawai;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SuratMasuk extends Model
{
    use HasFactory, SoftDeletes;

    public const SIFAT_BIASA = 'biasa';
    public const SIFAT_RUTIN = 'rutin';
    public const SIFAT_PENTING = 'penting';
    public const SIFAT_SEGERA = 'segera';
    public const SIFAT_RAHASIA = 'rahasia';

    public const SIFAT_VALUES = [
        self::SIFAT_BIASA,
        self::SIFAT_RUTIN,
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
        'lembar_disposisi_path',
        'lembar_disposisi_generated_at',
        'disposisi_pegawai_id',
        'disposisi_by',
        'disposisi_at',
        'disposisi_ttd_path',
        'disposisi_catatan',
        'disposisi_catatan_lain',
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
        'lembar_disposisi_generated_at' => 'datetime',
        'disposisi_at' => 'datetime',
        'pegawai_dibaca_at' => 'datetime',
        'tindak_lanjut_at' => 'datetime',
    ];

    protected $appends = [
        'file_surat_url',
        'has_file',
        'lembar_disposisi_url',
        'has_lembar_disposisi',
        'disposisi_ttd_url',
        'has_disposisi_ttd',
        'disposisi_pegawai_ids',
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

    public function getLembarDisposisiUrlAttribute(): ?string
    {
        if (empty($this->lembar_disposisi_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->lembar_disposisi_path);
    }

    public function getHasLembarDisposisiAttribute(): bool
    {
        return ! empty($this->lembar_disposisi_path);
    }

    public function getDisposisiTtdUrlAttribute(): ?string
    {
        if (empty($this->disposisi_ttd_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->disposisi_ttd_path);
    }

    public function getHasDisposisiTtdAttribute(): bool
    {
        return ! empty($this->disposisi_ttd_path);
    }

    public function disposisiPegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'disposisi_pegawai_id');
    }

    public function disposisiPegawais(): BelongsToMany
    {
        return $this->belongsToMany(
            Pegawai::class,
            'core_arsip_surat_masuk_pegawai',
            'surat_masuk_id',
            'pegawai_id'
        )->withPivot('dibaca_at')->withTimestamps();
    }

    public function getDisposisiPegawaiIdsAttribute(): array
    {
        if ($this->relationLoaded('disposisiPegawais')) {
            $ids = $this->disposisiPegawais->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            if ($ids !== []) {
                return $ids;
            }
        }

        return $this->disposisi_pegawai_id ? [(int) $this->disposisi_pegawai_id] : [];
    }

    public function isAssignedToPegawai(int $pegawaiId): bool
    {
        if ((int) $this->disposisi_pegawai_id === $pegawaiId) {
            return true;
        }

        if ($this->relationLoaded('disposisiPegawais')) {
            return $this->disposisiPegawais->contains('id', $pegawaiId);
        }

        return $this->disposisiPegawais()->where('simpeg_pegawai.id', $pegawaiId)->exists();
    }

    public function scopeWhereDisposisiPegawai($query, int $pegawaiId)
    {
        return $query->where(function ($q) use ($pegawaiId) {
            $q->where('disposisi_pegawai_id', $pegawaiId)
              ->orWhereHas('disposisiPegawais', fn ($pq) => $pq->where('simpeg_pegawai.id', $pegawaiId));
        });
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
