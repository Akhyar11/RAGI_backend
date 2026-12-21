<?php

namespace App\Models\Sippm;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SippmReviewerEksternal extends Model
{
    use HasFactory;

    public const KELOMPOK_SAINS = 'sains';
    public const KELOMPOK_SOSHUM = 'soshum';

    protected $table = 'sippm_reviewer_eksternal';

    protected $fillable = [
        'user_id',
        'nama_lengkap',
        'email',
        'nidn_nuptk',
        'institusi_asal',
        'kelompok_ilmu',
        'bidang_keahlian',
        'is_active',
        'assigned_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function assignedProposals(): HasMany
    {
        return $this->hasMany(ProposalKegiatan::class, 'reviewer_eksternal_id');
    }
}
