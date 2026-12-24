<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Ruangan;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\Siakad\TahunAkademik;

class Kelas extends Model
{
    use SoftDeletes;

    protected $table = 'siakad_jadwal_kelas';

    protected $fillable = [
        'mata_kuliah_id',
        'tahun_akademik_id',
        'program_studi_id',
        'ruangan_id',
        'kode_kelas',
        'nama_kelas',
        'kapasitas',
        'kuota_krs',
        'hari',
        'jam_mulai',
        'jam_selesai',
        'sesi_waktu',
        'status',
        'is_gabungan',
        'parent_kelas_id',
        'tipe_sesi',
        'id_feeder',
    ];

    protected $casts = [
        'kapasitas' => 'integer',
        'kuota_krs' => 'integer',
        'is_gabungan' => 'boolean',
    ];

    public const TIPE_SESI = ['gabungan', 'teori', 'praktik'];

    public function mataKuliah()
    {
        return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id');
    }

    public function tahunAkademik()
    {
        return $this->belongsTo(TahunAkademik::class, 'tahun_akademik_id');
    }

    public function programStudi()
    {
        return $this->belongsTo(MasterProgramStudi::class, 'program_studi_id');
    }

    /**
     * Prodi peserta kelas gabungan (selain homebase program_studi_id).
     */
    public function programStudis()
    {
        return $this->belongsToMany(
            MasterProgramStudi::class,
            'siakad_kelas_program_studi',
            'kelas_id',
            'program_studi_id'
        )->withTimestamps();
    }

    public function ruangan()
    {
        return $this->belongsTo(Ruangan::class, 'ruangan_id');
    }

    /**
     * Kelas induk teori gabungan (null untuk kelas biasa / induk).
     */
    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_kelas_id');
    }

    /**
     * Kelas anak praktik pecahan dari induk teori.
     */
    public function children()
    {
        return $this->hasMany(self::class, 'parent_kelas_id');
    }

    /**
     * Rombel administratif peserta (siakad_master_kelas, cth. 24A/24B).
     */
    public function rombels()
    {
        return $this->belongsToMany(
            MasterKelas::class,
            'siakad_kelas_rombel',
            'kelas_id',
            'master_kelas_id'
        )->withPivot('id_feeder');
    }

    public function dosenPengampu()
    {
        return $this->hasMany(DosenPengampu::class, 'kelas_id');
    }

    public function krsDetails()
    {
        return $this->hasMany(KrsDetail::class, 'kelas_id');
    }

    public function pertemuans()
    {
        return $this->hasMany(Pertemuan::class, 'kelas_id');
    }

    public function lmsSetting()
    {
        return $this->hasOne(\App\Models\Lms\KelasLmsSetting::class, 'kelas_id');
    }

    public function gabunganItem()
    {
        return $this->hasOne(KelasGabunganItem::class, 'kelas_id')->whereHas('group');
    }

    /**
     * Daftar ID kelas saudara dalam satu grup kelas gabungan aktif.
     *
     * @return array<int, int>
     */
    public function resolveSiblingKelasIds(bool $includeSelf = false): array
    {
        $groupId = KelasGabunganItem::query()
            ->where('kelas_id', $this->id)
            ->whereHas('group')
            ->value('group_id');

        if (!$groupId) {
            return $includeSelf ? [(int) $this->id] : [];
        }

        return KelasGabunganItem::query()
            ->where('group_id', $groupId)
            ->when(!$includeSelf, fn ($q) => $q->where('kelas_id', '!=', $this->id))
            ->orderByDesc('is_primary')
            ->orderBy('kelas_id')
            ->pluck('kelas_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Ringkasan info grup kelas gabungan beserta daftar kelas anggota untuk UI/API.
     *
     * @return array<string, mixed>|null
     */
    public function resolveKelasGabunganInfo(): ?array
    {
        $item = KelasGabunganItem::with([
            'group.items.kelas.mataKuliah:id,kode_mk,nama',
            'group.items.kelas.programStudi:id,kode_prodi,nama,jenjang',
        ])
            ->where('kelas_id', $this->id)
            ->whereHas('group')
            ->first();

        if (!$item || !$item->group) {
            return null;
        }

        $group = $item->group;
        $members = $group->items
            ->filter(fn (KelasGabunganItem $it) => $it->kelas !== null)
            ->sortByDesc('is_primary')
            ->values()
            ->map(fn (KelasGabunganItem $it) => [
                'id' => (int) $it->kelas->id,
                'kode_kelas' => $it->kelas->kode_kelas,
                'nama_kelas' => $it->kelas->nama_kelas,
                'mata_kuliah' => $it->kelas->mataKuliah?->nama,
                'kode_mk' => $it->kelas->mataKuliah?->kode_mk,
                'program_studi' => $it->kelas->programStudi?->nama,
                'is_primary' => (bool) $it->is_primary,
                'is_current' => (int) $it->kelas_id === (int) $this->id,
            ])
            ->all();

        return [
            'group_id' => (int) $group->id,
            'kode_grup' => $group->kode_grup,
            'nama_grup' => $group->nama_grup,
            'is_primary' => (bool) $item->is_primary,
            'siblings' => $members,
        ];
    }

    /**
     * Bobot resmi penilaian konvensional yang digunakan oleh input dan koreksi nilai.
     *
     * @return array{harian: float, uts: float, uas: float, praktik: float}
     */
    public function getBobotPenilaian(): array
    {
        return self::defaultBobotPenilaian();
    }

    /**
     * @return array{harian: float, uts: float, uas: float, praktik: float}
     */
    public static function defaultBobotPenilaian(): array
    {
        return [
            'harian' => 0.20,
            'uts' => 0.25,
            'uas' => 0.35,
            'praktik' => 0.20,
        ];
    }
}
