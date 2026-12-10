<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;

/**
 * Opsi referensi biodata mahasiswa (pendidikan, pekerjaan, penghasilan, kebutuhan khusus, dll).
 */
class RefBiodata extends Model
{
    protected $table = 'siakad_ref_biodata';

    protected $fillable = ['tipe', 'kode', 'nama', 'nilai', 'urutan', 'is_active'];

    protected $casts = [
        'nilai' => 'integer',
        'urutan' => 'integer',
        'is_active' => 'boolean',
    ];
}
