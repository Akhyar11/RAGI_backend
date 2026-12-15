<?php

namespace App\Models\Sikeu;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pembayaran extends Model
{
    public const STATUS_SUCCESS = 'success';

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
        'catatan',
        'status',
        'diverifikasi_oleh',
    ];

    protected $casts = [
        'jumlah_bayar' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'waktu_bayar' => 'datetime',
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
}
