<?php

namespace App\Models\Sippm;

use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LaporanKegiatan extends Model
{
    use HasFactory;

    protected $table = 'sippm_laporan_kegiatan';

    protected $fillable = [
        'kontrak_id',
        'jenis_laporan',
        'file_laporan',
        'file_logbook',
        'file_penggunaan_anggaran',
        'persentase_capaian',
        'status_verifikasi',
        'catatan_lppm',
        'submitted_at',
    ];

    protected $casts = [
        'persentase_capaian' => 'integer',
        'submitted_at' => 'datetime',
    ];

    protected $appends = [
        'file_laporan_url',
        'file_logbook_url',
        'file_penggunaan_anggaran_url',
    ];

    public function getFileLaporanUrlAttribute(): ?string
    {
        return $this->file_laporan ? app(FileStorageService::class)->url($this->file_laporan, private: true) : null;
    }

    public function getFileLogbookUrlAttribute(): ?string
    {
        return $this->file_logbook ? app(FileStorageService::class)->url($this->file_logbook, private: true) : null;
    }

    public function getFilePenggunaanAnggaranUrlAttribute(): ?string
    {
        return $this->file_penggunaan_anggaran ? app(FileStorageService::class)->url($this->file_penggunaan_anggaran, private: true) : null;
    }

    public function kontrak()
    {
        return $this->belongsTo(KontrakKegiatan::class, 'kontrak_id');
    }
}
