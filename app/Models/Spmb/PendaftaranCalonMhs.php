<?php

namespace App\Models\Spmb;

use App\Models\Arsip\RequestNomorSurat;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PendaftaranCalonMhs extends Model
{
    use HasFactory, SoftDeletes;

    // ── Nilai status pendaftaran (kolom string, bukan enum) ──────────
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_LULUS_ADMINISTRASI = 'lulus_administrasi';

    public const STATUS_GAGAL_ADMINISTRASI = 'gagal_administrasi';

    public const STATUS_MAHASISWA_BARU = 'mahasiswa_baru';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_VERIFIED,
        self::STATUS_LULUS_ADMINISTRASI,
        self::STATUS_GAGAL_ADMINISTRASI,
        self::STATUS_MAHASISWA_BARU,
    ];

    // ── Nilai status pembayaran ──────────────────────────────────────
    public const STATUS_PEMBAYARAN_BELUM = 'belum_bayar';

    public const STATUS_PEMBAYARAN_SEBAGIAN = 'sebagian';

    public const STATUS_PEMBAYARAN_LUNAS = 'lunas';

    public const STATUS_PEMBAYARAN_GRATIS = 'gratis';

    protected $table = 'spmb_pendaftaran_calon_mhs';

    protected $fillable = [
        'gelombang_id',
        'jalur_masuk_id',
        'user_id',
        'program_studi_id',
        'program_studi_pilihan2_id',
        'info_daftar',
        'ket_info_daftar',
        'used_referral_code',
        'kode_diskon',
        'referrer_user_id',
        'referral_validated_at',
        'no_pendaftaran',
        'h2h_kode_bayar',
        'nim',
        'nomor_sk',
        'sk_file_path',
        'sk_arsip_request_id',
        'sk_generated_at',
        'nama_lengkap',
        'nik',
        'kewarganegaraan_id',
        'nomor_paspor',
        'negara_penerbit_paspor',
        'negara_kewarganegaraan',
        'kode_negara_kewarganegaraan',
        'tanggal_lahir',
        'tempat_lahir',
        'jenis_kelamin',
        'agama',
        'status_sipil',
        'kewarganegaraan',
        'no_hp',
        'alamat',
        'negara_domisili',
        'provinsi',
        'kota_kabupaten',
        'kecamatan',
        'kode_pos',
        'asal_sekolah',
        'alamat_sekolah',
        'jurusan_sekolah',
        'nilai_rata_rapor',
        'tahun_lulus',
        'npsn_sekolah',
        'nama_ayah',
        'pekerjaan_ayah',
        'nama_ibu',
        'pekerjaan_ibu',
        'penghasilan_ortu',
        'nama_ortu',
        'alamat_ortu',
        'telp_ortu',
        'pekerjaan_ortu',
        'data_import',
        'nama_wali',
        'telepon_wali',
        'telepon_ayah',
        'penghasilan_ayah',
        'telepon_ibu',
        'penghasilan_ibu',
        'pekerjaan_wali',
        'penghasilan_wali',
        'status',
        'status_pembayaran',
        'sumber_pendaftaran',
        'diinput_oleh',
        'catatan_verifikasi',
        'diverifikasi_oleh',
        'diverifikasi_at',
        'asal_lulusan',
        'asal_pt',
        'jenis_pt',
        'alamat_pt',
        'jenjang_pt',
        'progdi_pt',
        'ipk_pt',
        'nim_pt',
        'tahun_lulus_pt',
        'kelompok_ukt',
    ];

    /** Angkatan dikunci saat mendaftar, agar tidak ikut berubah ketika tahun akademik aktif diganti. */
    protected static function booted(): void
    {
        static::creating(function (self $pendaftaran): void {
            $pendaftaran->angkatan ??= \App\Models\Siakad\TahunAkademik::angkatanPmb();
        });
    }

    protected $casts = [
        'tanggal_lahir' => 'date',
        'diverifikasi_at' => 'datetime',
        'referral_validated_at' => 'datetime',
        'sk_generated_at' => 'datetime',
        'nilai_rata_rapor' => 'decimal:2',
        'kelompok_ukt' => 'integer',
        'data_import' => 'array',
        'has_attempt' => 'boolean',
        'is_invited' => 'boolean',
    ];

    protected $appends = [
        'sk_file_url',
    ];

    public function getSkFileUrlAttribute(): ?string
    {
        if (! $this->sk_file_path) {
            return null;
        }

        return app(FileStorageService::class)->url($this->sk_file_path);
    }

    public function skArsipRequest()
    {
        return $this->belongsTo(RequestNomorSurat::class, 'sk_arsip_request_id');
    }

    public function gelombangPenerimaan()
    {
        return $this->belongsTo(GelombangPenerimaan::class, 'gelombang_id');
    }

    public function gelombang_penerimaan()
    {
        return $this->gelombangPenerimaan();
    }

    public function jalurMasuk()
    {
        return $this->belongsTo(JalurMasuk::class, 'jalur_masuk_id');
    }

    /**
     * Jalur masuk efektif pendaftar: jalur yang disimpan pada pendaftar, atau jalur gelombangnya
     * untuk data lama bila gelombang dipetakan ke tepat satu jalur.
     */
    public function resolveJalurMasukId(): ?int
    {
        $id = $this->jalur_masuk_id ?? $this->gelombangPenerimaan?->singleJalurId();

        return $id ? (int) $id : null;
    }

    public function resolveJalurMasuk(): ?JalurMasuk
    {
        if ($this->jalur_masuk_id) {
            return $this->jalurMasuk;
        }

        $id = $this->gelombangPenerimaan?->singleJalurId();

        return $id ? JalurMasuk::find($id) : null;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function referrer()
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function referralUsage()
    {
        return $this->hasOne(ReferralUsage::class, 'pendaftaran_id');
    }

    public function kodeDiskonUsage()
    {
        return $this->hasOne(SpmbKodeDiskonPenggunaan::class, 'pendaftaran_id');
    }

    public function pihakKetiga()
    {
        return $this->hasMany(PendaftaranPihakKetiga::class, 'pendaftaran_id')->orderBy('urutan');
    }

    public function buktiPembayaranManual()
    {
        return $this->hasMany(PendaftaranBuktiPembayaran::class, 'pendaftaran_id')->latest('id');
    }

    public function adminPenginput()
    {
        return $this->belongsTo(User::class, 'diinput_oleh');
    }

    public function konversi()
    {
        return $this->hasOne(KonversiMahasiswa::class, 'pendaftaran_id');
    }

    /**
     * Filter daftar pendaftar; dipakai bersama oleh list dan export agar hasilnya konsisten.
     *
     * @param  array<string,mixed>  $f
     */
    public function scopeFilterDaftar(Builder $query, array $f): Builder
    {
        $filled = fn (string $key) => isset($f[$key]) && $f[$key] !== '' && $f[$key] !== null;

        if ($filled('status')) {
            $query->where('status', $f['status']);
        }
        if ($filled('status_pembayaran')) {
            $query->where('status_pembayaran', $f['status_pembayaran']);
        }
        if ($filled('gelombang_id')) {
            $query->where('gelombang_id', $f['gelombang_id']);
        }
        if ($filled('jalur_masuk_id')) {
            // Jalur pendaftar; data lama tanpa jalur sendiri mengikuti jalur gelombangnya.
            $jalurId = (int) $f['jalur_masuk_id'];
            $query->where(function ($q) use ($jalurId) {
                $q->where('jalur_masuk_id', $jalurId)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('jalur_masuk_id')
                        ->whereHas('gelombangPenerimaan', fn ($g) => $g->untukJalur($jalurId)));
            });
        }
        if ($filled('referral_code')) {
            $query->where('used_referral_code', 'like', '%'.$f['referral_code'].'%');
        }
        if ($filled('search')) {
            $search = $f['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('no_pendaftaran', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('nomor_paspor', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('email', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%");
                    });
            });
        }

        return $query;
    }

    public function programStudi()
    {
        return $this->belongsTo(MasterProgramStudi::class, 'program_studi_id');
    }

    public function programStudiPilihan2()
    {
        return $this->belongsTo(MasterProgramStudi::class, 'program_studi_pilihan2_id');
    }

    public function verifikator()
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    public function dokumenPendaftaran()
    {
        return $this->hasMany(DokumenPendaftaran::class, 'pendaftaran_id');
    }

    public function dokumen_pendaftaran()
    {
        return $this->dokumenPendaftaran();
    }

    public function pembayaranSpmb()
    {
        return $this->hasOne(PembayaranSpmb::class, 'pendaftaran_id');
    }

    public function pesertaUjianSpmb()
    {
        return $this->hasMany(PesertaUjianSpmb::class, 'pendaftaran_id');
    }

    public function cbtAttempts(): HasMany
    {
        return $this->hasMany(CbtAttempt::class, 'pendaftaran_id');
    }

    public function cbtUndangan(): HasMany
    {
        return $this->hasMany(CbtPeserta::class, 'pendaftaran_id');
    }

    public function jawabanKuesionerSpmb()
    {
        return $this->hasMany(JawabanKuesionerSpmb::class, 'pendaftaran_id');
    }

    public function nilaiSeleksi()
    {
        return $this->hasMany(NilaiSeleksi::class, 'pendaftaran_id');
    }

    public function hasilSeleksi()
    {
        return $this->hasOne(HasilSeleksi::class, 'pendaftaran_id');
    }
}
