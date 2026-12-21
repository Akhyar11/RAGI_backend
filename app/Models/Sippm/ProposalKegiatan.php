<?php

namespace App\Models\Sippm;

use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProposalKegiatan extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sippm_proposal_kegiatan';

    protected $fillable = [
        'periode_id',
        'skema_id',
        'ketua_pegawai_id',
        'program_studi_id',
        'mitra_kerjasama_id',
        'mata_kuliah_id',
        'kode_proposal',
        'jenis_kegiatan',
        'judul',
        'abstrak',
        'rumpun_ilmu',
        'kelompok_ilmu',
        'sdg_goals',
        'target_tkt',
        'anggaran_diajukan',
        'anggaran_disetujui',
        'tgl_mulai',
        'tgl_selesai',
        'tempat_pengabdian',
        'alamat_pengabdian',
        'provinsi',
        'kabupaten_kota',
        'kecamatan',
        'kelurahan_desa',
        'file_proposal',
        'file_form_penilaian_path',
        'penilai_lppm_user_id',
        'reviewer_eksternal_id',
        'tgl_plot_eksternal',
        'penilai_lppm_nama',
        'tgl_penilaian_lppm',
        'status',
        'revisi_dari_stage',
    ];

    protected $casts = [
        'sdg_goals' => 'array',
        'target_tkt' => 'integer',
        'anggaran_diajukan' => 'decimal:2',
        'anggaran_disetujui' => 'decimal:2',
        'tgl_mulai' => 'date:Y-m-d',
        'tgl_selesai' => 'date:Y-m-d',
        'tgl_penilaian_lppm' => 'date:Y-m-d',
        'tgl_plot_eksternal' => 'datetime',
    ];

    protected $appends = ['ketua', 'dana_diusulkan', 'dana_disetujui', 'file_proposal_url', 'file_form_penilaian_url'];

    public function getKetuaAttribute()
    {
        return $this->ketuaPegawai;
    }

    public function getDanaDiusulkanAttribute()
    {
        return (float) $this->anggaran_diajukan;
    }

    public function getDanaDisetujuiAttribute()
    {
        return (float) $this->anggaran_disetujui;
    }

    public function getFileProposalUrlAttribute(): ?string
    {
        if (empty($this->file_proposal) || $this->file_proposal === 'dokumen_proposal_usulan.pdf') {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_proposal);
    }

    public function getFileFormPenilaianUrlAttribute(): ?string
    {
        if (empty($this->file_form_penilaian_path)) {
            return null;
        }

        return app(FileStorageService::class)->url($this->file_form_penilaian_path, private: true);
    }

    public function periode()
    {
        return $this->belongsTo(PeriodeHibah::class, 'periode_id');
    }

    public function skema()
    {
        return $this->belongsTo(SkemaKegiatan::class, 'skema_id');
    }

    public function ketuaPegawai()
    {
        return $this->belongsTo(Pegawai::class, 'ketua_pegawai_id');
    }

    public function programStudi()
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    public function anggota()
    {
        return $this->hasMany(AnggotaKegiatan::class, 'proposal_id');
    }

    public function mitra()
    {
        return $this->hasMany(ProposalMitra::class, 'proposal_id');
    }

    public function targetLuaran()
    {
        return $this->hasMany(ProposalLuaran::class, 'proposal_id');
    }

    public function sumberDana()
    {
        return $this->hasMany(ProposalDana::class, 'proposal_id');
    }

    public function mataKuliahIntegrasi()
    {
        return $this->hasMany(ProposalMataKuliah::class, 'proposal_id');
    }

    public function reviewer()
    {
        return $this->hasMany(ReviewerKegiatan::class, 'proposal_id');
    }

    public function reviewerEksternal()
    {
        return $this->belongsTo(SippmReviewerEksternal::class, 'reviewer_eksternal_id');
    }

    public function penilaianRubrikDetails()
    {
        return $this->hasMany(PenilaianRubrikDetail::class, 'proposal_id');
    }

    public function kontrak()
    {
        return $this->hasOne(KontrakKegiatan::class, 'proposal_id');
    }

    public function publikasi()
    {
        return $this->hasMany(PublikasiIlmiah::class, 'proposal_id');
    }

    public function hkiDanBuku()
    {
        return $this->hasMany(HkiDanBuku::class, 'proposal_id');
    }

    public function logbooks()
    {
        return $this->hasMany(LogbookKegiatan::class, 'proposal_id')->orderByDesc('tgl_kegiatan')->orderByDesc('id');
    }
}
