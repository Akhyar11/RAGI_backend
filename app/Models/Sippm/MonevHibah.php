<?php

namespace App\Models\Sippm;

use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MonevHibah extends Model
{
    use HasFactory;

    protected $table = 'sippm_monev_hibah';

    protected $fillable = [
        'proposal_id',
        'kontrak_id',
        'tanggal_pelaksanaan',
        'bidang_keahlian',
        'lokasi_jenis',
        'lokasi_lainnya',
        'nama_alamat_lokasi',
        'cara_pemantauan',
        'cara_pemantauan_lainnya',
        'capaian_tahapan',
        'persentase_capaian',
        'kesesuaian_waktu',
        'alasan_tidak_sesuai',
        'alasan_lainnya',
        'publikasi_ada',
        'judul_artikel',
        'nama_jurnal',
        'nama_prosiding',
        'tanggal_publikasi',
        'potensi_hki',
        'status_bahan_ajar',
        'penilaian_umum',
        'pemonev_user_id',
        'pemonev_nama',
        'tanggal_monev',
        'status_monev',
        'monev_completed_at',
        'file_monev_pdf_path',
    ];

    protected $casts = [
        'tanggal_pelaksanaan' => 'date:Y-m-d',
        'tanggal_publikasi' => 'date:Y-m-d',
        'tanggal_monev' => 'date:Y-m-d',
        'monev_completed_at' => 'datetime',
        'persentase_capaian' => 'integer',
        'kesesuaian_waktu' => 'boolean',
        'publikasi_ada' => 'boolean',
    ];

    protected $appends = ['file_monev_pdf_url'];

    public function getFileMonevPdfUrlAttribute(): ?string
    {
        if (empty($this->file_monev_pdf_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_monev_pdf_path, private: true);
    }

    public function proposal()
    {
        return $this->belongsTo(ProposalKegiatan::class, 'proposal_id');
    }

    public function kontrak()
    {
        return $this->belongsTo(KontrakKegiatan::class, 'kontrak_id');
    }
}
