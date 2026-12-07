<?php

namespace App\Models\Sippm;

use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnggotaKegiatan extends Model
{
    use HasFactory;

    protected $table = 'sippm_anggota_kegiatan';

    protected $fillable = [
        'proposal_id',
        'jenis_tim',
        'pegawai_id',
        'mahasiswa_id',
        'nim_mahasiswa',
        'nama_mahasiswa',
        'program_studi_id',
        'mata_kuliah_id',
        'nama_eksternal',
        'instansi_eksternal',
        'nidn_eksternal',
        'nik_eksternal',
        'alamat_eksternal',
        'email_eksternal',
        'telepon_eksternal',
        'whatsapp_eksternal',
        'file_ktm_path',
        'peran_dalam_tim',
        'tugas_kegiatan',
    ];

    protected $appends = ['nama', 'peran', 'tugas', 'file_ktm_url'];

    public function getNamaAttribute()
    {
        return $this->pegawai?->nama_lengkap
            ?? $this->mahasiswa?->nama_lengkap
            ?? $this->nama_mahasiswa
            ?? $this->nama_eksternal
            ?? ($this->mahasiswa_id ? ('Mahasiswa #' . $this->mahasiswa_id) : 'Anggota');
    }

    public function getPeranAttribute()
    {
        return $this->peran_dalam_tim ?? 'Anggota';
    }

    public function getTugasAttribute()
    {
        return $this->tugas_kegiatan;
    }

    public function getFileKtmUrlAttribute(): ?string
    {
        if (empty($this->file_ktm_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_ktm_path);
    }

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function pegawai()
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function programStudi()
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }
}
