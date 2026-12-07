<?php

namespace App\Models\Simpeg;

use App\Models\Siakad\Kelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajaranPengecualianCetak extends Model
{
    protected $table = 'simpeg_pengajaran_pengecualian_cetak';

    protected $fillable = [
        'tahun_akademik_id',
        'program_studi_id',
        'kelas_id',
        'mata_kuliah_id',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'tahun_akademik_id' => 'integer',
        'program_studi_id' => 'integer',
        'kelas_id' => 'integer',
        'mata_kuliah_id' => 'integer',
        'created_by' => 'integer',
    ];

    public function tahunAkademik(): BelongsTo
    {
        return $this->belongsTo(TahunAkademik::class, 'tahun_akademik_id');
    }

    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function mataKuliah(): BelongsTo
    {
        return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
