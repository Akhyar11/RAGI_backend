<?php

namespace App\Models\Sippm;

use App\Models\Sikeu\PengajuanPencairanKas;
use App\Models\Simpeg\Pegawai;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class HibahPublikasi extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_hibah_publikasi';

    public const JENIS_SYARAT_LK_GB = 'syarat_lk_gb';
    public const JENIS_KEWAJIBAN_LK = 'kewajiban_lk';

    public const JENIS_VALUES = [
        self::JENIS_SYARAT_LK_GB,
        self::JENIS_KEWAJIBAN_LK,
    ];

    public const JENIS_LABELS = [
        self::JENIS_SYARAT_LK_GB => 'Publikasi Syarat LK/GB',
        self::JENIS_KEWAJIBAN_LK => 'Publikasi Kewajiban LK',
    ];

    public const INDEXING_SYARAT_LK_GB = [
        'sinta_1',
        'sinta_2',
        'scopus_q1',
        'scopus_q2',
        'scopus_q3',
        'scopus_q4',
    ];

    public const INDEXING_KEWAJIBAN_LK = [
        'scopus_q1',
        'scopus_q2',
        'scopus_q3',
        'scopus_q4',
    ];

    public const STATUS_MENUNGGU_VERIFIKASI = 'menunggu_verifikasi';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK = 'ditolak';
    public const STATUS_CAIR = 'cair';

    public const STATUS_VALUES = [
        self::STATUS_MENUNGGU_VERIFIKASI,
        self::STATUS_DISETUJUI,
        self::STATUS_DITOLAK,
        self::STATUS_CAIR,
    ];

    public const KEWAJIBAN_LK_COOLDOWN_YEARS = 3;

    protected $fillable = [
        'kode_pengajuan',
        'jenis_hibah',
        'pegawai_id',
        'user_id',
        'publikasi_id',
        'judul_publikasi_snapshot',
        'indexing_snapshot',
        'jabatan_fungsional_snapshot',
        'dokumen_pendukung_path',
        'dokumen_pendukung_nama',
        'catatan_pengusul',
        'status',
        'nominal_disetujui',
        'catatan_verifikasi',
        'verified_by',
        'verified_at',
        'tahun_disetujui',
        'sikeu_pengajuan_id',
        'tgl_cair',
        'bukti_transfer_path',
    ];

    protected $casts = [
        'nominal_disetujui' => 'decimal:2',
        'verified_at' => 'datetime',
        'tahun_disetujui' => 'integer',
        'tgl_cair' => 'date:Y-m-d',
    ];

    protected $appends = [
        'dokumen_pendukung_url',
        'has_dokumen_pendukung',
        'bukti_transfer_url',
        'has_bukti_transfer',
        'jenis_hibah_label',
    ];

    public static function allowedIndexingFor(string $jenisHibah): array
    {
        return $jenisHibah === self::JENIS_KEWAJIBAN_LK
            ? self::INDEXING_KEWAJIBAN_LK
            : self::INDEXING_SYARAT_LK_GB;
    }

    public function getJenisHibahLabelAttribute(): string
    {
        return self::JENIS_LABELS[$this->jenis_hibah] ?? (string) $this->jenis_hibah;
    }

    public function getDokumenPendukungUrlAttribute(): ?string
    {
        if (empty($this->dokumen_pendukung_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->dokumen_pendukung_path, private: true);
    }

    public function getHasDokumenPendukungAttribute(): bool
    {
        return ! empty($this->dokumen_pendukung_path);
    }

    public function getBuktiTransferUrlAttribute(): ?string
    {
        if (empty($this->bukti_transfer_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->bukti_transfer_path, private: true);
    }

    public function getHasBuktiTransferAttribute(): bool
    {
        return ! empty($this->bukti_transfer_path);
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function publikasi(): BelongsTo
    {
        return $this->belongsTo(PublikasiIlmiah::class, 'publikasi_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function sikeuPengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanPencairanKas::class, 'sikeu_pengajuan_id');
    }
}
