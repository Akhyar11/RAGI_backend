<?php

namespace App\Models\Sikeu;

use App\Models\Siakad\Mahasiswa;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PencocokanPembayaran extends Model
{
    protected $table = 'sikeu_pencocokan_pembayaran';

    protected $fillable = [
        'pembayaran_id',
        'mahasiswa_id',
        'calon_mahasiswa_id',
        'from_tagihan_id',
        'to_tagihan_id',
        'to_detail_tagihan_id',
        'to_detail_tagihan_ids',
        'alasan',
        'status',
        'diajukan_oleh',
        'diputuskan_oleh',
        'catatan_keputusan',
        'diputuskan_pada',
    ];

    protected $casts = [
        'to_detail_tagihan_ids' => 'array',
        'diputuskan_pada' => 'datetime',
    ];

    public function pembayaran()
    {
        return $this->belongsTo(Pembayaran::class, 'pembayaran_id');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function calonMahasiswa()
    {
        return $this->belongsTo(\App\Models\Spmb\PendaftaranCalonMhs::class, 'calon_mahasiswa_id');
    }

    public function tagihanAsal()
    {
        return $this->belongsTo(TagihanMahasiswa::class, 'from_tagihan_id');
    }

    public function tagihanTujuan()
    {
        return $this->belongsTo(TagihanMahasiswa::class, 'to_tagihan_id');
    }

    public function detailTagihanTujuan()
    {
        return $this->belongsTo(DetailTagihan::class, 'to_detail_tagihan_id');
    }

    public function diajukanOleh()
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    public function diputuskanOleh()
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }
}
