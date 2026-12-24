<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;

/** Tautan satu kelas Neo Feeder dengan satu mata kuliah + rombel pada Distribusi Mengajar. */
class FeederKelas extends Model
{
    protected $table = 'siakad_feeder_kelas';

    protected $fillable = [
        'tahun_akademik_id', 'mata_kuliah_id', 'master_kelas_id', 'id_feeder',
        'sidik_kelas', 'sidik_dosen', 'dosen_feeder', 'last_synced_at',
        'peserta_feeder', 'peserta_synced_at',
    ];

    protected $casts = ['dosen_feeder' => 'array', 'last_synced_at' => 'datetime', 'peserta_feeder' => 'array', 'peserta_synced_at' => 'datetime'];
}
