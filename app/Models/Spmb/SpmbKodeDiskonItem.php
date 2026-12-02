<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;

class SpmbKodeDiskonItem extends Model
{
    protected $table = 'spmb_kode_diskon_item';

    protected $fillable = ['kode_diskon_id', 'komponen_biaya_id', 'tipe_diskon', 'nilai', 'maksimum_potongan'];

    protected $casts = [
        'komponen_biaya_id' => 'integer',
        'nilai' => 'decimal:2',
        'maksimum_potongan' => 'decimal:2',
    ];

    public function komponenBiaya()
    {
        return $this->belongsTo(MasterKomponenBiaya::class, 'komponen_biaya_id')->withTrashed();
    }
}
