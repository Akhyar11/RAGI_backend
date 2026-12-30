<?php

namespace App\Models\Simpeg;

use Illuminate\Database\Eloquent\Model;

class MasterJenisIzinJamKerja extends Model
{
    public const TIPE_TIDAK_POTONG = 'tidak_potong';
    public const TIPE_POTONG_JAM = 'potong_jam';

    protected $table = 'simpeg_master_jenis_izin_jam_kerja';

    protected $fillable = [
        'nama',
        'kode',
        'tipe_potongan',
        'is_exempt_app_attendance',
        'deskripsi',
        'urutan',
        'is_active',
    ];

    protected $casts = [
        'is_exempt_app_attendance' => 'boolean',
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    public function izinJamKerja()
    {
        return $this->hasMany(IzinJamKerja::class, 'master_jenis_izin_id');
    }
}
