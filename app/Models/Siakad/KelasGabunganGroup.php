<?php

namespace App\Models\Siakad;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class KelasGabunganGroup extends Model
{
    use SoftDeletes;

    protected $table = 'siakad_kelas_gabungan_groups';

    protected $fillable = [
        'tahun_akademik_id',
        'kode_grup',
        'nama_grup',
        'catatan',
        'created_by',
    ];

    protected $casts = [
        'tahun_akademik_id' => 'integer',
        'created_by' => 'integer',
    ];

    public function tahunAkademik(): BelongsTo
    {
        return $this->belongsTo(TahunAkademik::class, 'tahun_akademik_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KelasGabunganItem::class, 'group_id');
    }

    public function kelasList(): BelongsToMany
    {
        return $this->belongsToMany(
            Kelas::class,
            'siakad_kelas_gabungan_items',
            'group_id',
            'kelas_id'
        )->withPivot('is_primary')->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
