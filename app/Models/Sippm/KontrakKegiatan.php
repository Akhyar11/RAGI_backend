<?php

namespace App\Models\Sippm;

use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class KontrakKegiatan extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_kontrak_kegiatan';

    protected $fillable = [
        'proposal_id',
        'nomor_kontrak',
        'dana_disetujui',
        'tgl_mulai',
        'tgl_selesai',
        'file_kontrak',
        'pihak_pertama_nama',
        'pihak_pertama_nidn',
        'direktur_nama',
        'direktur_nidn',
        'tgl_kontrak',
        'file_spk_ttd',
        'status_spk',
        'tgl_upload_scan',
        'status',
    ];

    protected $casts = [
        'dana_disetujui' => 'decimal:2',
        'tgl_mulai' => 'date:Y-m-d',
        'tgl_selesai' => 'date:Y-m-d',
        'tgl_kontrak' => 'date:Y-m-d',
        'tgl_upload_scan' => 'datetime:Y-m-d H:i:s',
    ];

    protected $appends = ['file_kontrak_url', 'file_spk_ttd_url', 'status_spk_label', 'is_signed'];

    public function getFileKontrakUrlAttribute(): ?string
    {
        if (empty($this->file_kontrak) || str_starts_with($this->file_kontrak, 'spk_draft_')) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_kontrak, private: true);
    }

    public function getFileSpkTtdUrlAttribute(): ?string
    {
        if (empty($this->file_spk_ttd)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_spk_ttd, private: true);
    }

    public function getIsSignedAttribute(): bool
    {
        return ! empty($this->file_spk_ttd) || in_array($this->status_spk, ['uploaded', 'approved'], true);
    }

    public function getStatusSpkLabelAttribute(): string
    {
        if ($this->status_spk === 'approved') {
            return 'Sudah Upload Scan (Disetujui)';
        }
        if (! empty($this->file_spk_ttd) || $this->status_spk === 'uploaded') {
            return 'Sudah Upload Scan';
        }

        return 'Belum Upload Scan';
    }

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function pencairanDana()
    {
        return $this->hasMany(PencairanDanaHibah::class, 'kontrak_id');
    }

    public function laporan()
    {
        return $this->hasMany(LaporanKegiatan::class, 'kontrak_id');
    }

    public function monev()
    {
        return $this->hasOne(MonevHibah::class, 'kontrak_id');
    }
}
