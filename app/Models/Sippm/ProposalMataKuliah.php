<?php

namespace App\Models\Sippm;

use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProposalMataKuliah extends Model
{
    use HasFactory;

    protected $table = 'sippm_proposal_mata_kuliah';

    protected $fillable = [
        'proposal_id',
        'mata_kuliah_id',
        'program_studi_id',
        'kode_mata_kuliah',
        'nama_mata_kuliah',
        'deskripsi',
    ];

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function mataKuliah()
    {
        return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id');
    }

    public function programStudi()
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }
}
