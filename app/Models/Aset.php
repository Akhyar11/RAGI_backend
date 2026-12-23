<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aset extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sinapra_aset';

    protected $fillable = [
        'kategori_id',
        'ruangan_id',
        'program_studi_id',
        'penanggung_jawab_pegawai_id',
        'kode_aset',
        'nomor_urut',
        'nama',
        'merk',
        'model',
        'serial_number',
        'tanggal_perolehan',
        'tanggal_pengadaan',
        'asal_pengadaan_id',
        'asal_pengadaan',
        'vendor_id',
        'jumlah',
        'harga_perolehan',
        'nilai_buku',
        'kondisi',
        'status',
        'is_borrowable',
        'is_lab_asset',
        'spesifikasi',
        'keterangan',
    ];

    protected $casts = [
        'nomor_urut' => 'integer',
        'program_studi_id' => 'integer',
        'penanggung_jawab_pegawai_id' => 'integer',
        'asal_pengadaan_id' => 'integer',
        'vendor_id' => 'integer',
        'jumlah' => 'integer',
        'tanggal_perolehan' => 'date',
        'tanggal_pengadaan' => 'date',
        'harga_perolehan' => 'decimal:2',
        'nilai_buku' => 'decimal:2',
        'is_borrowable' => 'boolean',
        'is_lab_asset' => 'boolean',
    ];

    /**
     * Scope untuk aset yang dapat dipinjam
     */
    public function scopeBorrowable($query)
    {
        return $query->where('is_borrowable', true);
    }

    /**
     * Scope untuk membatasi aset hanya pada lab binaan atau program studi laboran
     */
    public function scopeForLaboran($query, User $user)
    {
        $ruanganIds = $user->getSinapraAccessibleRuanganIds();
        $prodiIds = $user->getSinapraProdiIds();

        return $query->where(function ($q) use ($ruanganIds, $prodiIds) {
            $hasCondition = false;
            if ($prodiIds->isNotEmpty()) {
                $q->whereIn('program_studi_id', $prodiIds)
                  ->orWhereHas('ruangan', fn($rq) => $rq->whereIn('program_studi_id', $prodiIds));
                $hasCondition = true;
            }
            if ($ruanganIds->isNotEmpty()) {
                if ($hasCondition) {
                    $q->orWhereIn('ruangan_id', $ruanganIds);
                } else {
                    $q->whereIn('ruangan_id', $ruanganIds);
                }
                $hasCondition = true;
            }
            if (!$hasCondition) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Relasi ke Program Studi (SIAKAD)
     */
    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Siakad\ProgramStudi::class, 'program_studi_id');
    }

    /**
     * Relasi ke Kategori Aset
     */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriAset::class, 'kategori_id');
    }

    /**
     * Relasi ke Ruangan (Lokasi Aset)
     */
    public function ruangan(): BelongsTo
    {
        return $this->belongsTo(Ruangan::class, 'ruangan_id');
    }

    /**
     * Relasi ke Peminjaman Aset
     */
    public function peminjaman(): HasMany
    {
        return $this->hasMany(PeminjamanAset::class, 'aset_id');
    }

    /**
     * Relasi ke Maintenance Log
     */
    public function maintenanceLogs(): HasMany
    {
        return $this->hasMany(MaintenanceLog::class, 'aset_id');
    }

    /**
     * Relasi ke Mutasi Aset
     */
    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiAset::class, 'aset_id');
    }

    /**
     * Relasi ke Disposal Aset
     */
    public function disposal(): HasMany
    {
        return $this->hasMany(DisposalAset::class, 'aset_id');
    }

    /**
     * Relasi ke Penanggung Jawab Pegawai (SIMPEG)
     */
    public function penanggungJawab(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Simpeg\Pegawai::class, 'penanggung_jawab_pegawai_id');
    }

    /**
     * Relasi ke Master Asal Pengadaan (SINAPRA)
     */
    public function masterAsalPengadaan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sinapra\MasterAsalPengadaan::class, 'asal_pengadaan_id');
    }

    /**
     * Relasi ke Supplier / Vendor Rekanan (SINAPRA)
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sinapra\MasterVendor::class, 'vendor_id');
    }

    /**
     * Relasi ke Riwayat Jurnal Penyusutan Aset (SIKEU)
     */
    public function riwayatPenyusutan(): HasMany
    {
        return $this->hasMany(\App\Models\Sinapra\RiwayatPenyusutanAset::class, 'aset_id');
    }
}

