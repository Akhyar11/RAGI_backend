<?php

namespace App\Models\Sikeu;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KoreksiAlokasiDetail extends Model
{
    use HasFactory;

    protected $table = 'sikeu_koreksi_alokasi_detail';

    protected $fillable = [
        'koreksi_alokasi_id',
        'from_tagihan_id',
        'from_detail_tagihan_id',
        'to_tagihan_id',
        'to_detail_tagihan_id',
        'to_master_biaya_id',
        'to_nominal_tagihan',
        'to_semester',
        'nominal_dialihkan',
        'keterangan',
    ];

    protected $casts = [
        'nominal_dialihkan' => 'decimal:2',
        'to_nominal_tagihan' => 'decimal:2',
        'to_semester' => 'integer',
    ];

    public function koreksi()
    {
        return $this->belongsTo(KoreksiAlokasi::class, 'koreksi_alokasi_id');
    }

    public function fromTagihan()
    {
        return $this->belongsTo(TagihanMahasiswa::class, 'from_tagihan_id');
    }

    public function toTagihan()
    {
        return $this->belongsTo(TagihanMahasiswa::class, 'to_tagihan_id');
    }

    public function fromDetail()
    {
        return $this->belongsTo(DetailTagihan::class, 'from_detail_tagihan_id');
    }

    public function toDetail()
    {
        return $this->belongsTo(DetailTagihan::class, 'to_detail_tagihan_id');
    }

    public function toMasterBiaya()
    {
        return $this->belongsTo(MasterBiaya::class, 'to_master_biaya_id');
    }
}
