<?php

namespace App\Models\Siakad;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu registrasi Neo Feeder (id_registrasi_mahasiswa) milik satu mahasiswa. Satu mahasiswa boleh punya banyak.
 */
class MahasiswaRegistrasi extends Model
{
    protected $table = 'siakad_mahasiswa_registrasi';

    protected $fillable = [
        'mahasiswa_id',
        'id_registrasi_feeder',
        'nim',
        'id_prodi_feeder',
        'program_studi_id',
        'id_periode_masuk',
        'status_feeder',
        'is_utama',
    ];

    protected $casts = [
        'is_utama' => 'boolean',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    /**
     * Peta id_registrasi_mahasiswa => mahasiswa_id. Tabel registrasi diutamakan; id_feeder_riwayat dipakai
     * sebagai cadangan untuk data yang belum masuk tabel.
     *
     * @param  list<string>  $registrationIds
     * @return array<string, int>
     */
    public static function studentIdsByRegistration(array $registrationIds): array
    {
        $registrationIds = array_values(array_unique(array_filter($registrationIds, static fn ($id): bool => $id !== null && $id !== '')));
        if ($registrationIds === []) {
            return [];
        }

        $map = static::query()->whereIn('id_registrasi_feeder', $registrationIds)
            ->pluck('mahasiswa_id', 'id_registrasi_feeder')->map(fn ($id): int => (int) $id)->all();

        $missing = array_values(array_diff($registrationIds, array_keys($map)));
        if ($missing !== []) {
            foreach (Mahasiswa::query()->whereIn('id_feeder_riwayat', $missing)->pluck('id', 'id_feeder_riwayat') as $reg => $id) {
                $map[(string) $reg] = (int) $id;
            }
        }

        return $map;
    }
}
