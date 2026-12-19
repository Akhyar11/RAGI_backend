<?php

namespace App\Models\Sikeu;

use Illuminate\Database\Eloquent\Model;

class SettingTarif extends Model
{
    protected $table = 'sikeu_setting_tarif';

    protected $fillable = [
        'master_biaya_id',
        'tahun_angkatan',
        'program_studi_id',
        'semester',
        'jalur_kelas',
        'program_khusus_id',
        'nominal',
        'is_active',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'nominal' => 'float',
        'is_active' => 'boolean',
        'tahun_angkatan' => 'integer',
        'semester' => 'integer',
    ];

    public function programKhusus()
    {
        return $this->belongsTo(\App\Models\Siakad\ProgramKhusus::class, 'program_khusus_id');
    }

    public function masterBiaya()
    {
        return $this->belongsTo(MasterBiaya::class, 'master_biaya_id');
    }

    public function programStudi()
    {
        return $this->belongsTo(\App\Models\Spmb\MasterProgramStudi::class, 'program_studi_id');
    }
}
