<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;

class ProgramKhusus extends Model
{
    protected $table = 'siakad_program_khusus';

    protected $fillable = [
        'kode',
        'nama',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
