<?php

namespace App\Models\Sippm;

use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StandarIku5Prodi extends Model
{
    use HasFactory;

    protected $table = 'sippm_standar_iku5_prodi';

    protected $fillable = [
        'bundle_id',
        'program_studi_id',
        'unit_kerja_id',
        'tahun_akademik',
        'target_publikasi_scopus',
        'target_publikasi_sinta',
        'target_hki_paten',
        'target_buku_isbn',
        'target_hibah_dikti',
        'target_hibah_internal',
        'min_capaian_iku',
        'is_configured',
        'updated_by',
    ];

    protected $casts = [
        'bundle_id' => 'integer',
        'program_studi_id' => 'integer',
        'unit_kerja_id' => 'integer',
        'target_publikasi_scopus' => 'integer',
        'target_publikasi_sinta' => 'integer',
        'target_hki_paten' => 'integer',
        'target_buku_isbn' => 'integer',
        'target_hibah_dikti' => 'integer',
        'target_hibah_internal' => 'integer',
        'min_capaian_iku' => 'integer',
        'is_configured' => 'boolean',
        'updated_by' => 'integer',
    ];

    protected $appends = [
        'prodi_id',
        'target_scopus',
        'target_sinta',
        'target_hki',
        'target_internal',
        'target_dikti',
        'nama_prodi',
    ];

    public function getProdiIdAttribute(): string
    {
        return (string) ($this->program_studi_id ?: $this->unit_kerja_id);
    }

    public function getNamaProdiAttribute(): ?string
    {
        return $this->programStudi?->nama ?? $this->unitKerja?->nama;
    }

    public function getTargetScopusAttribute(): int
    {
        return (int) $this->target_publikasi_scopus;
    }

    public function getTargetSintaAttribute(): int
    {
        return (int) $this->target_publikasi_sinta;
    }

    public function getTargetHkiAttribute(): int
    {
        return (int) $this->target_hki_paten;
    }

    public function getTargetInternalAttribute(): int
    {
        return (int) ($this->attributes['target_hibah_internal'] ?? $this->target_buku_isbn);
    }

    public function getTargetDiktiAttribute(): int
    {
        return (int) ($this->attributes['target_hibah_dikti'] ?? 0);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Iku5Bundle::class, 'bundle_id');
    }

    /**
     * Program Studi (SIAKAD) yang memiliki standar target IKU 5 ini.
     */
    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    /**
     * Relasi opsional Unit Kerja (SIMPEG) untuk kompatibilitas data lama.
     */
    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
