<?php

namespace App\Models\Spmb;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Spmb\JalurMasuk;

class SpmbKodeDiskon extends Model
{
    use SoftDeletes;

    public const TIPE_PERSEN = 'persen';

    public const TIPE_NOMINAL = 'nominal';

    public const TIPE_TOTAL_TETAP = 'total_tetap';

    public const TIPE_DISKON = [self::TIPE_PERSEN, self::TIPE_NOMINAL, self::TIPE_TOTAL_TETAP];

    protected $table = 'spmb_kode_diskon';

    /** Kolom nilai tunggal lama; digantikan aturan per komponen (items). */
    protected $hidden = ['tipe_diskon', 'nilai', 'maksimum_potongan'];

    protected $fillable = [
        'kode',
        'nama',
        'batas_penggunaan',
        'berlaku_mulai',
        'berlaku_sampai',
        'is_active',
    ];

    protected $casts = [
        'batas_penggunaan' => 'integer',
        'berlaku_mulai' => 'date',
        'berlaku_sampai' => 'date',
        'is_active' => 'boolean',
    ];

    public function penggunaan()
    {
        return $this->hasMany(SpmbKodeDiskonPenggunaan::class, 'kode_diskon_id');
    }

    public function items()
    {
        return $this->hasMany(SpmbKodeDiskonItem::class, 'kode_diskon_id')->orderBy('id');
    }

    /** Prodi yang boleh memakai kode; kosong = semua prodi. */
    public function programStudi()
    {
        return $this->belongsToMany(\App\Models\Siakad\ProgramStudi::class, 'spmb_kode_diskon_program_studi', 'kode_diskon_id', 'program_studi_id')
            ->withTimestamps();
    }

    public function jalurMasuk()
    {
        return $this->belongsToMany(JalurMasuk::class, 'spmb_kode_diskon_jalur_masuk', 'kode_diskon_id', 'jalur_masuk_id')
            ->withTimestamps();
    }

}
