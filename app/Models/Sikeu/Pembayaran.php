<?php

namespace App\Models\Sikeu;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pembayaran extends Model
{
    public const STATUS_SUCCESS = 'success';

    public const STATUS_PENDING = 'pending';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_REJECTED = 'rejected';

    public const CHANNEL_LOKET_TUNAI = 'LOKET_TUNAI';

    public const CHANNEL_LOKET_TRANSFER = 'LOKET_TRANSFER';

    public const CHANNEL_MANUAL_TRANSFER = 'MANUAL_TRANSFER';

    public const CHANNEL_TRANSFER_BANK = 'TRANSFER_BANK';

    public const CHANNEL_VA_BSN = 'VA_BSN';

    public const CHANNEL_PENGALIHAN_DANA = 'PENGALIHAN_DANA';

    public const BANK_PENGIRIM_INTERNAL = 'INTERNAL_KAMPUS';

    public const BANK_CODE_BSN = 'BSN';

    public const LOKET_CHANNELS = [
        self::CHANNEL_LOKET_TUNAI,
        self::CHANNEL_LOKET_TRANSFER,
    ];

    public const BANK_MANUAL_TRANSFER_CHANNELS = [
        self::CHANNEL_LOKET_TRANSFER,
        self::CHANNEL_MANUAL_TRANSFER,
        self::CHANNEL_TRANSFER_BANK,
    ];

    public const AUDITOR_STATUS_PENDING = 'pending_auditor';

    public const AUDITOR_STATUS_APPROVED = 'approved';

    public const AUDITOR_STATUS_REJECTED = 'rejected';

    public const AUDITOR_DECISION_APPROVE = 'approve';

    public const AUDITOR_DECISION_REJECT = 'reject';

    public const AUDITOR_DECISIONS = [
        self::AUDITOR_DECISION_APPROVE,
        self::AUDITOR_DECISION_REJECT,
    ];

    public const SOURCE_LEGACY_MIGRATOR = 'LEGACY_MIGRATOR';

    use HasFactory;

    public function isLegacyMigration(): bool
    {
        $sourceSystem = $this->relationLoaded('tagihan') ? $this->tagihan?->source_system : null;

        return ! empty($this->legacy_source)
            || strtoupper((string) $this->channel_bayar) === 'MIGRASI'
            || str_starts_with((string) $this->kode_transaksi, 'C-')
            || $sourceSystem === self::SOURCE_LEGACY_MIGRATOR;
    }

    /**
     * Bersihkan prefix teknis migrasi seperti "NIM: 202620135 | " dari catatan pembayaran.
     */
    public static function cleanCatatanForDisplay(?string $catatan): ?string
    {
        if ($catatan === null) {
            return null;
        }
        $cleaned = trim((string) preg_replace('/^NIM:\s*[^|]+\|\s*/i', '', trim($catatan)));

        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Susun ringkasan uraian komponen pembayaran yang mudah dibaca.
     * Prioritas: rincian sikeu_detail_tagihan -> catatan_approval tagihan -> catatan pembayaran bersih -> default.
     */
    public static function resolveRincianSummary(?TagihanMahasiswa $tagihan, ?string $catatan = null, string $default = 'Tagihan Semester'): string
    {
        if ($tagihan && $tagihan->relationLoaded('details') && $tagihan->details->isNotEmpty()) {
            $summary = $tagihan->details
                ->map(fn (DetailTagihan $d) => $d->keterangan ?: ($d->masterBiaya->nama ?? 'Komponen Biaya'))
                ->filter()
                ->unique()
                ->implode(', ');
            if ($summary !== '') {
                return $summary;
            }
        }

        $approvalNote = trim((string) ($tagihan?->catatan_approval ?? ''));
        if ($approvalNote !== '' && ! str_contains($approvalNote, 'Pembayaran langsung')) {
            return str_replace('Tagihan masal ', '', $approvalNote);
        }

        $cleanedNote = static::cleanCatatanForDisplay($catatan);
        if ($cleanedNote !== null) {
            return $cleanedNote;
        }

        return $default;
    }

    protected $table = 'sikeu_pembayaran';

    protected $fillable = [
        'tagihan_id',
        'virtual_account_id',
        'unit_kas_id',
        'kode_transaksi',
        'jumlah_bayar',
        'fee_amount',
        'kode_unik',
        'waktu_bayar',
        'channel_bayar',
        'bank_pengirim',
        'bukti_bayar_path',
        'bukti_uploaded_by',
        'bukti_uploaded_at',
        'catatan',
        'alasan_batal',
        'dibatalkan_oleh',
        'dibatalkan_pada',
        'auditor_status',
        'auditor_confirmed_by',
        'auditor_confirmed_at',
        'auditor_catatan',
        'status',
        'diverifikasi_oleh',
    ];

    protected $casts = [
        'jumlah_bayar' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'waktu_bayar' => 'datetime',
        'bukti_uploaded_at' => 'datetime',
        'dibatalkan_pada' => 'datetime',
        'auditor_confirmed_at' => 'datetime',
    ];

    public function tagihan()
    {
        return $this->belongsTo(TagihanMahasiswa::class, 'tagihan_id');
    }

    public function matchingRequests()
    {
        return $this->hasMany(PencocokanPembayaran::class, 'pembayaran_id');
    }

    public function virtualAccount()
    {
        return $this->belongsTo(VirtualAccount::class, 'virtual_account_id');
    }

    public function unitKas()
    {
        return $this->belongsTo(UnitKas::class, 'unit_kas_id');
    }

    public function dibatalkanOleh()
    {
        return $this->belongsTo(User::class, 'dibatalkan_oleh');
    }

    public function auditorConfirmedBy()
    {
        return $this->belongsTo(User::class, 'auditor_confirmed_by');
    }

    public function buktiUploadedBy()
    {
        return $this->belongsTo(User::class, 'bukti_uploaded_by');
    }
}
