<?php

namespace App\Models\Spmb;

use App\Models\Siakad\ProgramStudi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class GelombangPenerimaan extends Model
{
    use HasFactory;

    /** Status gelombang yang dipakai untuk pendaftaran. */
    public const STATUS_AKTIF = 'aktif';

    protected $table = 'spmb_gelombang_penerimaan';

    protected $fillable = [
        'jalur_masuk_id',
        'nama',
        'tanggal_buka',
        'tanggal_tutup',
        'tanggal_pengumuman',
        'kuota_total',
        'kuota_terisi',
        'potongan_biaya_daftar_ulang',
        'status',
    ];

    protected $hidden = ['biaya_pendaftaran'];

    protected $casts = [
        'tanggal_pengumuman' => 'date',
        'potongan_biaya_daftar_ulang' => 'decimal:2',
    ];

    protected $appends = ['pendaftaran_dibuka', 'jalur_masuk_ids', 'program_studi_ids'];

    /**
     * API exposes recurring periods as MM-DD. The old required DATE columns
     * remain as storage anchors; the cycle columns are the source of truth.
     */
    public function getTanggalBukaAttribute($value): ?string
    {
        return $this->attributes['tanggal_buka_siklus']
            ?? ($value ? Carbon::parse($value)->format('m-d') : null);
    }

    public function setTanggalBukaAttribute($value): void
    {
        $this->attributes['tanggal_buka_siklus'] = $this->normalizePeriodDate($value);
        $this->syncLegacyDateColumns();
    }

    public function getTanggalTutupAttribute($value): ?string
    {
        return $this->attributes['tanggal_tutup_siklus']
            ?? ($value ? Carbon::parse($value)->format('m-d') : null);
    }

    public function setTanggalTutupAttribute($value): void
    {
        $this->attributes['tanggal_tutup_siklus'] = $this->normalizePeriodDate($value);
        $this->syncLegacyDateColumns();
    }

    public function getPendaftaranDibukaAttribute(): bool
    {
        return $this->isPendaftaranDibuka();
    }

    public function isPendaftaranDibuka(?Carbon $now = null): bool
    {
        if ($this->status !== 'aktif' || ! $this->tanggal_buka || ! $this->tanggal_tutup) {
            return false;
        }

        $today = ($now ?? now(config('spmb.timezone', 'Asia/Jakarta')))
            ->timezone(config('spmb.timezone', 'Asia/Jakarta'))
            ->format('m-d');
        $start = $this->tanggal_buka;
        $end = $this->tanggal_tutup;

        return $start <= $end
            ? $today >= $start && $today <= $end
            : $today >= $start || $today <= $end;
    }

    /** Gelombang umum: tidak dipetakan ke jalur mana pun. */
    public function scopeUmum(Builder $query): Builder
    {
        return $query->whereNull('jalur_masuk_id')->whereDoesntHave('daftarJalur');
    }

    /**
     * Gelombang yang dipetakan ke jalur tertentu (tabel penghubung). Kolom lama jalur_masuk_id
     * hanya dibaca untuk gelombang yang belum punya baris penghubung.
     */
    public function scopeUntukJalur(Builder $query, int $jalurMasukId): Builder
    {
        return $query->where(function (Builder $q) use ($jalurMasukId) {
            $q->whereHas('daftarJalur', fn (Builder $j) => $j->where('spmb_jalur_masuk.id', $jalurMasukId))
                ->orWhere(fn (Builder $legacy) => $legacy->where('jalur_masuk_id', $jalurMasukId)->whereDoesntHave('daftarJalur'));
        });
    }

    public function scopePendaftaranDibuka(Builder $query, ?Carbon $now = null): Builder
    {
        $today = ($now ?? now(config('spmb.timezone', 'Asia/Jakarta')))
            ->timezone(config('spmb.timezone', 'Asia/Jakarta'))
            ->format('m-d');

        return $query->where('status', 'aktif')->where(function (Builder $q) use ($today) {
            $q->where(function (Builder $normal) use ($today) {
                $normal->whereColumn('tanggal_buka_siklus', '<=', 'tanggal_tutup_siklus')
                    ->where('tanggal_buka_siklus', '<=', $today)
                    ->where('tanggal_tutup_siklus', '>=', $today);
            })->orWhere(function (Builder $wrap) use ($today) {
                $wrap->whereColumn('tanggal_buka_siklus', '>', 'tanggal_tutup_siklus')
                    ->where(function (Builder $window) use ($today) {
                        $window->where('tanggal_buka_siklus', '<=', $today)
                            ->orWhere('tanggal_tutup_siklus', '>=', $today);
                    });
            });
        });
    }

    private function normalizePeriodDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);
        if (preg_match('/^\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        return Carbon::parse($value)->format('m-d');
    }

    private function syncLegacyDateColumns(): void
    {
        $start = $this->attributes['tanggal_buka_siklus'] ?? null;
        $end = $this->attributes['tanggal_tutup_siklus'] ?? null;

        if ($start) {
            $this->attributes['tanggal_buka'] = '2000-'.$start;
        }
        if ($end) {
            // Both anchor years are leap years so a recurring February 29 remains valid.
            $year = $start && $end < $start ? 2004 : 2000;
            $this->attributes['tanggal_tutup'] = $year.'-'.$end;
        }
    }

    public function jalurMasuk()
    {
        return $this->belongsTo(JalurMasuk::class, 'jalur_masuk_id');
    }

    /** Jalur yang dipetakan ke gelombang ini (banyak jalur). Kosong = gelombang umum. */
    public function daftarJalur()
    {
        return $this->belongsToMany(JalurMasuk::class, 'spmb_gelombang_jalur_masuk', 'gelombang_id', 'jalur_masuk_id')
            ->select('spmb_jalur_masuk.id', 'spmb_jalur_masuk.kode', 'spmb_jalur_masuk.nama')
            ->orderBy('spmb_jalur_masuk.nama');
    }

    /** @return list<int> ID jalur yang dipetakan (tabel penghubung, atau kolom lama sebagai cadangan). */
    public function jalurIds(): array
    {
        $ids = ($this->relationLoaded('daftarJalur') ? $this->daftarJalur : $this->daftarJalur()->get())
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $legacyId = $this->attributes['jalur_masuk_id'] ?? null;
        if ($ids === [] && $legacyId) {
            return [(int) $legacyId];
        }

        return $ids;
    }

    public function isUmum(): bool
    {
        return $this->jalurIds() === [];
    }

    public function isDipetakanKeJalur(int $jalurMasukId): bool
    {
        return in_array($jalurMasukId, $this->jalurIds(), true);
    }

    /** ID jalur bila gelombang dipetakan ke tepat satu jalur; selain itu null. */
    public function singleJalurId(): ?int
    {
        $ids = $this->jalurIds();

        return count($ids) === 1 ? $ids[0] : null;
    }

    public function getJalurMasukIdsAttribute(): array
    {
        return $this->jalurIds();
    }

    /** Prodi yang dipetakan ke gelombang ini. Kosong = berlaku untuk semua prodi. */
    public function daftarProdi()
    {
        return $this->belongsToMany(ProgramStudi::class, 'spmb_gelombang_program_studi', 'gelombang_id', 'program_studi_id')
            ->select('siakad_program_studi.id', 'siakad_program_studi.nama', 'siakad_program_studi.jenjang')
            ->orderBy('siakad_program_studi.nama');
    }

    /** @return list<int> */
    public function prodiIds(): array
    {
        $prodi = $this->relationLoaded('daftarProdi') ? $this->daftarProdi : $this->daftarProdi()->get();

        return $prodi->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function isBerlakuUntukProdi(int $programStudiId): bool
    {
        $ids = $this->prodiIds();

        return $ids === [] || in_array($programStudiId, $ids, true);
    }

    public function getProgramStudiIdsAttribute(): array
    {
        return $this->prodiIds();
    }

    /** @deprecated Recurring periods do not encode a registration year. Use the candidate's created_at. */
    public function tahunPendaftaran(): ?int
    {
        return null;
    }

    public function pendaftaranCalonMhs()
    {
        return $this->hasMany(PendaftaranCalonMhs::class, 'gelombang_id');
    }

    public function kuesionerSpmb()
    {
        return $this->hasMany(KuesionerSpmb::class, 'gelombang_id');
    }

    public function pengumumanSpmb()
    {
        return $this->hasMany(PengumumanSpmb::class, 'gelombang_id');
    }
}
