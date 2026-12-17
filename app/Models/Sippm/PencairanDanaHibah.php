<?php

namespace App\Models\Sippm;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PencairanDanaHibah extends Model
{
    use HasFactory;

    protected $table = 'sippm_pencairan_dana_hibah';

    protected $fillable = [
        'kontrak_id',
        'periode_id',
        'sikeu_pengajuan_id',
        'termin_ke',
        'persen_pencairan',
        'nominal',
        'status',
        'status_termin',
        'tgl_cair',
        'bukti_transfer',
        'catatan_verifikasi',
        'catatan_pengajuan',
    ];

    protected $casts = [
        'termin_ke' => 'integer',
        'persen_pencairan' => 'decimal:2',
        'nominal' => 'decimal:2',
        'tgl_cair' => 'date:Y-m-d',
    ];

    protected $appends = [
        'bukti_transfer_url',
    ];

    public function kontrak()
    {
        return $this->belongsTo(KontrakKegiatan::class, 'kontrak_id');
    }

    public function periode()
    {
        return $this->belongsTo(PeriodeHibah::class, 'periode_id');
    }

    public function sikeuPengajuan()
    {
        return $this->belongsTo(\App\Models\Sikeu\PengajuanPencairanKas::class, 'sikeu_pengajuan_id');
    }

    public function resolveBuktiTransferPath(): ?string
    {
        if (! empty($this->bukti_transfer)) {
            return $this->bukti_transfer;
        }

        if ($this->sikeu_pengajuan_id) {
            return $this->sikeuPengajuan?->bukti_pencairan_path;
        }

        return null;
    }

    public function getBuktiTransferUrlAttribute(): ?string
    {
        $path = $this->resolveBuktiTransferPath();
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $files = app(\App\Services\Storage\FileStorageService::class);

        return $files->signedUrl($path)
            ?? $files->temporaryUrl($path, now()->addMinutes(60))
            ?? $files->url($path, private: true);
    }
}
