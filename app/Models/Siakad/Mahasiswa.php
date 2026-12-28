<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use App\Models\Spmb\MasterProgramStudi;

class Mahasiswa extends Model
{
    use SoftDeletes;

    /**
     * Kode status akademik PDDIKTI/Neo Feeder (closed-set domain, bukan entitas master).
     * Sumber kebenaran skema: migrasi 2026_11_20_120000_align_siakad_mahasiswa_status_to_pddikti.
     */
    public const STATUS_AKTIF = 'A';
    public const STATUS_CODES = ['A', 'C', 'G', 'M', 'N', 'U'];

    protected $table = 'siakad_mahasiswa';

    protected $fillable = [
        'user_id',
        'program_studi_id',
        'konversi_id',
        'nim',
        'h2h_kode_bayar',
        'nama_lengkap',
        'nik',
        'nomor_paspor',
        'negara_penerbit_paspor',
        'negara_kewarganegaraan',
        'kode_negara_kewarganegaraan',
        'kewarganegaraan',
        'negara_domisili',
        'nisn',
        'tanggal_lahir',
        'tempat_lahir',
        'jenis_kelamin',
        'agama',
        'alamat',
        'rt',
        'rw',
        'dusun',
        'kelurahan',
        'kecamatan',
        'kota',
        'provinsi',
        'kode_pos',
        'jenis_tinggal',
        'alat_transportasi',
        'telepon',
        'email',
        'nama_ibu_kandung',
        'nik_ibu',
        'nama_ayah',
        'nik_ayah',
        'nama_wali',
        'angkatan',
        'tanggal_masuk',
        'jalur_masuk',
        'kelompok_ukt',
        'batas_semester_bayar',
        'izinkan_bayar_mendatang',
        'program_khusus_id',
        'jenis_pendaftaran',
        'status',
        'dosen_wali_id',
        'kelas',
        'id_feeder',
        'id_feeder_biodata',
        'id_feeder_riwayat',
        'nomor_kk',
        'handphone',
        'penerima_kps',
        'nomor_kps',
        'tanggal_lahir_ayah',
        'pendidikan_ayah',
        'pekerjaan_ayah',
        'penghasilan_ayah',
        'tanggal_lahir_ibu',
        'pendidikan_ibu',
        'pekerjaan_ibu',
        'penghasilan_ibu',
        'tanggal_lahir_wali',
        'pendidikan_wali',
        'pekerjaan_wali',
        'penghasilan_wali',
        'kebutuhan_khusus_mahasiswa',
        'kebutuhan_khusus_ayah',
        'kebutuhan_khusus_ibu',
    ];

    protected $casts = [
        'tanggal_lahir' => 'date',
        'tanggal_masuk' => 'date',
        'angkatan' => 'integer',
        'kelompok_ukt' => 'integer',
        'batas_semester_bayar' => 'integer',
        'izinkan_bayar_mendatang' => 'boolean',
        'program_khusus_id' => 'integer',
        'is_nominal_hidden' => 'boolean',
        'penerima_kps' => 'boolean',
        'tanggal_lahir_ayah' => 'date',
        'tanggal_lahir_ibu' => 'date',
        'tanggal_lahir_wali' => 'date',
        'kebutuhan_khusus_mahasiswa' => 'integer',
        'kebutuhan_khusus_ayah' => 'integer',
        'kebutuhan_khusus_ibu' => 'integer',
    ];

    protected $appends = ['ipk'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function programStudi()
    {
        return $this->belongsTo(MasterProgramStudi::class, 'program_studi_id');
    }

    public function programKhusus()
    {
        return $this->belongsTo(ProgramKhusus::class, 'program_khusus_id');
    }

    public function dosenWali()
    {
        return $this->belongsTo(Dosen::class, 'dosen_wali_id');
    }

    public function konversiTransfer()
    {
        return $this->belongsTo(KonversiTransfer::class, 'konversi_id');
    }

    public function spmbKonversi()
    {
        return $this->hasOne(\App\Models\Spmb\KonversiMahasiswa::class, 'mahasiswa_id');
    }

    public function pendaftaranSpmb()
    {
        return $this->hasOneThrough(
            \App\Models\Spmb\PendaftaranCalonMhs::class,
            \App\Models\Spmb\KonversiMahasiswa::class,
            'mahasiswa_id',
            'id',
            'id',
            'pendaftaran_id'
        );
    }

    public function registrasi()
    {
        return $this->hasMany(MahasiswaRegistrasi::class, 'mahasiswa_id');
    }

    public function krs()
    {
        return $this->hasMany(Krs::class, 'mahasiswa_id');
    }

    public function khs()
    {
        return $this->hasMany(Khs::class, 'mahasiswa_id');
    }

    public function tagihans()
    {
        return $this->hasMany(\App\Models\Sikeu\TagihanMahasiswa::class, 'mahasiswa_id');
    }

    public function beasiswas()
    {
        return $this->hasMany(\App\Models\Sikeu\MahasiswaBeasiswa::class, 'mahasiswa_id');
    }

    public function getIpkAttribute()
    {
        $latestKhs = $this->khs()->latest('id')->first();
        if ($latestKhs) {
            return (float) $latestKhs->ipk;
        }

        if ($this->konversi_id) {
            $konvTransfer = $this->konversiTransfer;
            $detailDiakui = $konvTransfer?->details?->where('status', 'diakui') ?? collect();
            if ($konvTransfer && $konvTransfer->status === 'disetujui' && $detailDiakui->isNotEmpty()) {
                $totalSks = 0;
                $totalMutu = 0;
                foreach ($detailDiakui as $konv) {
                    $mk = $konv->mataKuliahDiakui;
                    $sks = $mk ? $mk->total_sks : $konv->sks_asal;
                    $huruf = strtoupper(trim((string) $konv->nilai_huruf_asal));
                    $mutu = match ($huruf) {
                        'A' => 4.00, 'A-' => 3.75, 'B+' => 3.25, 'B' => 3.00,
                        'B-' => 2.75, 'C+' => 2.25, 'C' => 2.00, 'D' => 1.00,
                        'E' => 0.00, default => 0.00,
                    };
                    if ($huruf === 'D' || $huruf === 'E' || $huruf === '') {
                        continue;
                    }

                    $totalSks += $sks;
                    $totalMutu += ($mutu * $sks);
                }
                return $totalSks > 0 ? round($totalMutu / $totalSks, 2) : 0.00;
            }
        }

        return 0.00;
    }
}
