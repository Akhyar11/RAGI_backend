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

    public const LOKET_CHANNELS = [
        self::CHANNEL_LOKET_TUNAI,
        self::CHANNEL_LOKET_TRANSFER,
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

    use HasFactory;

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
