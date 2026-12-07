<?php

namespace App\Models\Sippm;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProposalDana extends Model
{
    use HasFactory;

    protected $table = 'sippm_proposal_dana';

    protected $fillable = [
        'proposal_id',
        'sumber_dana_id',
        'jumlah',
        'keterangan',
    ];

    protected $casts = [
        'jumlah' => 'decimal:2',
    ];

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function sumberDana()
    {
        return $this->belongsTo(MasterSumberDana::class, 'sumber_dana_id');
    }
}
