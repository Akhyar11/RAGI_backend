<?php

namespace App\Models\Sikeu;

use Illuminate\Database\Eloquent\Model;

class SettingTarif extends Model
{
    protected $table = 'sikeu_setting_tarif';

    protected $fillable = [
        'master_biaya_id',
        'tahun_angkatan',
        'program_studi_id',
        'semester',
        'jalur_kelas',
        'jalur_kelas_id',
        'program_khusus_id',
        'nominal',
        'is_active',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'nominal' => 'float',
        'is_active' => 'boolean',
        'tahun_angkatan' => 'integer',
        'semester' => 'integer',
    ];

    public function programKhusus()
    {
        return $this->belongsTo(\App\Models\Siakad\ProgramKhusus::class, 'program_khusus_id');
    }

    public function jalurKelas()
    {
        return $this->belongsTo(JalurKelas::class, 'jalur_kelas_id');
    }

    public function masterBiaya()
    {
        return $this->belongsTo(MasterBiaya::class, 'master_biaya_id');
    }

    public function programStudi()
    {
        return $this->belongsTo(\App\Models\Spmb\MasterProgramStudi::class, 'program_studi_id');
    }

    /**
     * Terapkan isolasi program_khusus_id secara ketat (deny-by-default):
     * - User berizin admin/pengelola (`isAdmin()`, `sikeu.master.manage`, `sikeu.tagihan.create`) boleh memfilter seluruh jalur.
     * - User mahasiswa hanya boleh mengakses `program_khusus_id` miliknya (403 bila meminta ID jalur lain).
     * - User lain tanpa izin dan tanpa profil mahasiswa ditolak (403).
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return array{allowed: bool, status: int, message?: string, filter: mixed}
     */
    public static function applyProgramKhususFilter($query, \Illuminate\Http\Request $request, bool $includeGlobal = false): array
    {
        $hasParam = $request->has('program_khusus_id')
            && $request->program_khusus_id !== ''
            && $request->program_khusus_id !== 'all';
        $rawParam = $hasParam ? strtolower(trim((string) $request->program_khusus_id)) : null;

        $authUser = $request->user();
        $canViewAll = $authUser && (
            $authUser->isAdmin()
            || $authUser->hasPermission('sikeu.master.manage')
            || $authUser->hasPermission('sikeu.tagihan.create')
        );

        if (! $canViewAll) {
            $studentProfile = $authUser
                ? \App\Models\Siakad\Mahasiswa::where('user_id', $authUser->id)->first(['id', 'program_khusus_id'])
                : null;

            if (! $studentProfile) {
                return [
                    'allowed' => false,
                    'status' => 403,
                    'message' => 'Anda tidak memiliki izin untuk mengakses daftar tarif ini.',
                    'filter' => null,
                ];
            }

            $studentPkId = $studentProfile->program_khusus_id ? (int) $studentProfile->program_khusus_id : null;

            if ($hasParam) {
                $requestedNull = in_array($rawParam, ['global', 'null'], true);
                if ($requestedNull && $studentPkId !== null && ! $includeGlobal) {
                    return [
                        'allowed' => false,
                        'status' => 403,
                        'message' => 'Anda tidak diizinkan mengakses tarif program khusus lain.',
                        'filter' => $request->program_khusus_id,
                    ];
                }
                if (! $requestedNull && (int) $request->program_khusus_id !== $studentPkId) {
                    return [
                        'allowed' => false,
                        'status' => 403,
                        'message' => 'Anda tidak diizinkan mengakses tarif program khusus lain.',
                        'filter' => $request->program_khusus_id,
                    ];
                }
            }

            if ($studentPkId === null) {
                $query->whereNull('program_khusus_id');
            } elseif ($includeGlobal) {
                $query->where(function ($q) use ($studentPkId) {
                    $q->where('program_khusus_id', $studentPkId)
                        ->orWhereNull('program_khusus_id');
                });
            } else {
                $query->where('program_khusus_id', $studentPkId);
            }

            return ['allowed' => true, 'status' => 200, 'filter' => $studentPkId ?? 'null'];
        }

        if ($hasParam) {
            if (in_array($rawParam, ['global', 'null'], true)) {
                $query->whereNull('program_khusus_id');
            } else {
                $pkId = (int) $request->program_khusus_id;
                if ($pkId <= 0 || ! \App\Models\Siakad\ProgramKhusus::whereKey($pkId)->exists()) {
                    return [
                        'allowed' => false,
                        'status' => 422,
                        'message' => 'Parameter program_khusus_id tidak valid.',
                        'filter' => $request->program_khusus_id,
                    ];
                }
                if ($includeGlobal) {
                    $query->where(function ($q) use ($pkId) {
                        $q->where('program_khusus_id', $pkId)
                            ->orWhereNull('program_khusus_id');
                    });
                } else {
                    $query->where('program_khusus_id', $pkId);
                }
            }

            return ['allowed' => true, 'status' => 200, 'filter' => $request->program_khusus_id];
        }

        return ['allowed' => true, 'status' => 200, 'filter' => null];
    }
}
