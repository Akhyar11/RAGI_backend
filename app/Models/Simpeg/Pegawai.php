<?php

namespace App\Models\Simpeg;

use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\ShiftTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pegawai extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_AKTIF = 'aktif';

    public static function isStatusDosenLuar(?string $status): bool
    {
        return strtolower(str_replace(' ', '_', trim((string) $status))) === 'dosen_luar';
    }

    public function isDosenLuar(): bool
    {
        return self::isStatusDosenLuar($this->status_kepegawaian);
    }

    public function scopeExcludeDosenLuar($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('status_kepegawaian')
              ->orWhereRaw("LOWER(REPLACE(TRIM(status_kepegawaian), ' ', '_')) != 'dosen_luar'");
        });
    }

    public static function isStatusMagang(?string $status): bool
    {
        return strtolower(str_replace(' ', '_', trim((string) $status))) === 'magang';
    }

    public function isMagang(): bool
    {
        if (self::isStatusMagang($this->status_kepegawaian)) {
            return true;
        }

        if ($this->user_id) {
            $user = $this->relationLoaded('user') ? $this->user : $this->user()->with('roles')->first();
            if ($user && $user->hasRole('magang') && empty($this->status_kepegawaian)) {
                return true;
            }
        }

        return false;
    }

    public function scopeExcludeMagang($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('status_kepegawaian')
              ->orWhereRaw("LOWER(REPLACE(TRIM(status_kepegawaian), ' ', '_')) != 'magang'");
        });
    }

    protected $table = 'simpeg_pegawai';

    protected $fillable = [
        'user_id',
        'unit_kerja_id',
        'jabatan_fungsional_id',
        'office_location_id',
        'shift_template_id',
        'nip',
        'nidn',
        'nuptk',
        'nik',
        'nama_lengkap',
        'gelar_depan',
        'gelar_belakang',
        'tanggal_lahir',
        'tempat_lahir',
        'jenis_kelamin',
        'agama',
        'jenis_pegawai',
        'status_kepegawaian',
        'tanggal_masuk',
        'tanggal_keluar',
        'status',
        'alamat',
        'telepon',
        'nama_bank',
        'nomor_rekening',
        'nama_rekening',
        'face_embedding',
        'face_embeddings',
        'face_enrolled_at',
        'consent_pdp_at',
        'is_active',
        'terdampak_absensi',
        'sinta_id',
        'scopus_id',
        'google_scholar_id',
        'orcid_id',
        'sister_id_sdm',
    ];

    protected $casts = [
        'jabatan_fungsional_id' => 'integer',
        'tanggal_lahir' => 'date:Y-m-d',
        'tanggal_masuk' => 'date:Y-m-d',
        'tanggal_keluar' => 'date:Y-m-d',
        'face_enrolled_at' => 'datetime:Y-m-d H:i:s',
        'consent_pdp_at' => 'datetime:Y-m-d H:i:s',
        'is_active' => 'boolean',
        'terdampak_absensi' => 'boolean',
    ];

    protected $hidden = [
        'face_embedding',
        'face_embeddings',
    ];

    /**
     * Accessor aman untuk face_embedding (mendukung plain JSON legacy & ciphertext terenkripsi).
     */
    public function getFaceEmbeddingAttribute($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    /**
     * Mutator enkripsi biometrik UU PDP.
     */
    public function setFaceEmbeddingAttribute($value): void
    {
        if (empty($value)) {
            $this->attributes['face_embedding'] = null;
        } else {
            $str = is_array($value) ? json_encode($value) : (string) $value;
            try {
                decrypt($str);
                $this->attributes['face_embedding'] = $str;
            } catch (\Throwable $e) {
                $this->attributes['face_embedding'] = encrypt($str);
            }
        }
    }

    /**
     * Sampel multi-pose (array vektor per pose: tegak/nunduk/dongak).
     * Enkripsi & toleransi legacy sama seperti face_embedding.
     */
    public function getFaceEmbeddingsAttribute($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    public function setFaceEmbeddingsAttribute($value): void
    {
        if (empty($value)) {
            $this->attributes['face_embeddings'] = null;
        } else {
            $str = is_array($value) ? json_encode($value) : (string) $value;
            try {
                decrypt($str);
                $this->attributes['face_embeddings'] = $str;
            } catch (\Throwable $e) {
                $this->attributes['face_embeddings'] = encrypt($str);
            }
        }
    }

    // Accessor kompatibilitas dengan Employee mobile
    public function getEmployeeCodeAttribute(): ?string
    {
        return $this->nip;
    }

    public function getPositionAttribute(): ?string
    {
        return $this->jenis_pegawai ?: 'Staff';
    }

    public function getDepartmentAttribute(): ?string
    {
        return $this->unitKerja?->nama ?: 'General';
    }

    protected $appends = [
        'nama_gelar',
        'role_ids',
        'is_face_enrolled',
        'avatar',
        'foto_url',
    ];

    public function getAvatarAttribute(): string
    {
        if ($this->relationLoaded('dokumen')) {
            $foto = $this->dokumen->firstWhere('jenis_dokumen', 'foto');
            if ($foto && !empty($foto->file_path)) {
                return \Illuminate\Support\Facades\Storage::disk('public')->url($foto->file_path);
            }
        }
        return "https://ui-avatars.com/api/?name=" . urlencode($this->nama_lengkap ?: 'User') . "&background=0D8ABC&color=fff";
    }

    public function getFotoUrlAttribute(): string
    {
        return $this->getAvatarAttribute();
    }

    public function getIsFaceEnrolledAttribute(): bool
    {
        return !empty($this->attributes['face_embedding']);
    }

    public function getNamaGelarAttribute(): string
    {
        $depan = $this->gelar_depan ? "{$this->gelar_depan} " : '';
        $belakang = $this->gelar_belakang ? ", {$this->gelar_belakang}" : '';
        return "{$depan}{$this->nama_lengkap}{$belakang}";
    }

    /**
     * Jabatan untuk surat: jabatan struktural yang sedang aktif (riwayat jabatan terbaru), lalu jabatan
     * fungsional pegawai bila tidak ada. Null bila keduanya kosong.
     */
    public function jabatanUntukSurat(): ?string
    {
        $struktural = $this->riwayatJabatan()
            ->where('is_active', true)
            ->whereNotNull('jabatan_id')
            ->with('jabatan:id,nama')
            ->orderByDesc('mulai_jabatan')
            ->orderByDesc('id')
            ->first()?->jabatan?->nama;

        return $struktural ?: ($this->jabatanFungsional?->nama ?: null);
    }

    /** NIP bila ada, selain itu NIDN (dosen tanpa NIP). */
    public function nomorIndukUntukSurat(): ?string
    {
        return $this->nip ?: ($this->nidn ?: null);
    }

    /**
     * @return array{id:int,nama:string,jabatan:?string,nomor_induk:?string}
     */
    public function ringkasanPenandatangan(): array
    {
        return [
            'id' => (int) $this->id,
            'nama' => $this->nama_gelar,
            'jabatan' => $this->jabatanUntukSurat(),
            'nomor_induk' => $this->nomorIndukUntukSurat(),
        ];
    }

    public function getRoleIdsAttribute(): array
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->pluck('id')->toArray();
        }
        return $this->roles()->pluck('core_roles.id')->toArray();
    }

    public function roles()
    {
        return $this->belongsToMany(\App\Models\Role::class, 'simpeg_pegawai_roles', 'pegawai_id', 'role_id')->withTimestamps();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tandaTangan()
    {
        return $this->hasMany(TandaTanganPegawai::class, 'pegawai_id');
    }

    public function activeTandaTangan()
    {
        return $this->hasOne(TandaTanganPegawai::class, 'pegawai_id')->where('is_active', true)->latest();
    }

    public function unitKerja()
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    public function jabatanFungsional()
    {
        return $this->belongsTo(JabatanFungsionalAkademik::class, 'jabatan_fungsional_id');
    }

    public function officeLocation()
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    /**
     * Lokasi absen tambahan (multi-lokasi) selain lokasi utama.
     * Contoh: dosen mengajar di kampus/gedung lain.
     */
    public function additionalOffices()
    {
        return $this->belongsToMany(
            OfficeLocation::class,
            'simpeg_pegawai_office_locations',
            'pegawai_id',
            'office_location_id'
        )->withTimestamps();
    }

    /**
     * Lokasi absen yang sah untuk pegawai ini:
     * 1. Lokasi aktif yang diset "Izinkan Semua Pengguna" (`is_allow_all = true`).
     * 2. Lokasi utama pegawai (`office_location_id`) jika aktif.
     * 3. Lokasi tambahan / khusus yang menugaskan pegawai di pivot `simpeg_pegawai_office_locations`.
     *
     * @return \Illuminate\Support\Collection<int, OfficeLocation>
     */
    public function getAllowedOfficeLocations()
    {
        return OfficeLocation::where('is_active', true)
            ->where(function ($query): void {
                $query->where('is_allow_all', true);

                if ($this->office_location_id) {
                    $query->orWhere('id', $this->office_location_id);
                }

                if ($this->id) {
                    $query->orWhereHas('additionalEmployees', function ($empQuery): void {
                        $empQuery->where('simpeg_pegawai.id', $this->id);
                    });
                }
            })
            ->orderBy('name')
            ->get();
    }

    public function shiftTemplate()
    {
        return $this->belongsTo(ShiftTemplate::class, 'shift_template_id');
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'pegawai_id');
    }

    public function presensiPegawai()
    {
        return $this->hasMany(PresensiPegawai::class, 'pegawai_id');
    }

    public function riwayatJabatan()
    {
        return $this->hasMany(RiwayatJabatan::class, 'pegawai_id');
    }

    public function riwayatPendidikan()
    {
        return $this->hasMany(RiwayatPendidikanPegawai::class, 'pegawai_id');
    }

    public function dosen()
    {
        return $this->hasOne(\App\Models\Siakad\Dosen::class, 'pegawai_id');
    }

    public function sertifikasiDosen()
    {
        return $this->hasMany(SertifikasiDosen::class, 'pegawai_id');
    }

    public function riwayatTes()
    {
        return $this->hasMany(RiwayatTes::class, 'pegawai_id');
    }

    public function riwayatPelatihan()
    {
        return $this->hasMany(RiwayatPelatihan::class, 'pegawai_id');
    }

    public function suratTugas()
    {
        return $this->hasMany(SuratTugas::class, 'pegawai_id');
    }

    public function penugasanDinas()
    {
        return $this->belongsToMany(SuratTugas::class, 'simpeg_surat_tugas_anggota', 'pegawai_id', 'surat_tugas_id')
            ->withPivot('peran')
            ->withTimestamps();
    }

    public function izinJamKerja()
    {
        return $this->hasMany(IzinJamKerja::class, 'pegawai_id');
    }

    public function skPegawai()
    {
        return $this->hasMany(SkPegawai::class, 'pegawai_id');
    }

    public function proposalPenelitian()
    {
        return $this->hasMany(\App\Models\Sippm\ProposalKegiatan::class, 'ketua_pegawai_id')
            ->whereHas('skema', fn($q) => $q->where('tipe', 'penelitian'));
    }

    public function proposalPengabdian()
    {
        return $this->hasMany(\App\Models\Sippm\ProposalKegiatan::class, 'ketua_pegawai_id')
            ->whereHas('skema', fn($q) => $q->where('tipe', 'pengabdian'));
    }

    public function keanggotaanKegiatanSippm()
    {
        return $this->hasMany(\App\Models\Sippm\AnggotaKegiatan::class, 'pegawai_id');
    }

    public function publikasiIlmiah()
    {
        return $this->hasMany(\App\Models\Sippm\PublikasiIlmiah::class, 'pegawai_id');
    }

    public function hkiDanBuku()
    {
        return $this->hasMany(\App\Models\Sippm\HkiDanBuku::class, 'pegawai_id');
    }

    public function gajiPegawai()
    {
        return $this->hasMany(GajiPegawai::class, "pegawai_id");
    }

    public function komponenGaji()
    {
        return $this->hasMany(PegawaiKomponenGaji::class, "pegawai_id");
    }

    public function penilaianKinerja()
    {
        return $this->hasMany(PenilaianKinerja::class, 'pegawai_id');
    }

    public function asetDipegang()
    {
        return $this->hasMany(\App\Models\Aset::class, 'penanggung_jawab_pegawai_id');
    }

    public function dokumen()
    {
        return $this->hasMany(DokumenPegawai::class, 'pegawai_id');
    }

    public function usulanJafung()
    {
        return $this->hasMany(UsulanJafung::class, 'pegawai_id');
    }

    public function pengajuanCuti()
    {
        return $this->hasMany(PengajuanCuti::class, 'pegawai_id');
    }

    public function suratPeringatan()
    {
        return $this->hasMany(SuratPeringatan::class, 'pegawai_id');
    }
}
