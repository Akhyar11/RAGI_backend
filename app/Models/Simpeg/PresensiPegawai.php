<?php

namespace App\Models\Simpeg;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresensiPegawai extends Model
{
    use HasFactory;

    public const STATUS_HADIR = 'hadir';
    public const STATUS_TERLAMBAT = 'terlambat';
    public const STATUS_IZIN = 'izin';
    public const STATUS_SAKIT = 'sakit';
    public const STATUS_DINAS = 'dinas';
    public const STATUS_ALFA = 'alfa';
    public const STATUS_MENUNGGU_APPROVAL = 'menunggu_approval';
    public const STATUS_APPROVED = 'approved';

    public const SOURCE_IZIN_JAM_KERJA = 'izin_jam_kerja';

    public const EXCUSED_ABSENCE_STATUSES = [
        self::STATUS_IZIN,
        self::STATUS_SAKIT,
        self::STATUS_DINAS,
    ];

    public const VALID_ATTENDANCE_STATUSES = [
        self::STATUS_HADIR,
        self::STATUS_TERLAMBAT,
        self::STATUS_IZIN,
        self::STATUS_SAKIT,
        self::STATUS_DINAS,
        self::STATUS_MENUNGGU_APPROVAL,
    ];

    public const APPROVED_EXEMPT_STATUSES = [
        self::STATUS_HADIR,
        self::STATUS_IZIN,
        self::STATUS_SAKIT,
        self::STATUS_DINAS,
    ];

    protected $table = 'simpeg_presensi_pegawai';

    protected $fillable = [
        'presensi_periode_id',
        'pegawai_id',
        'tanggal',
        'jam_masuk',
        'jam_keluar',
        'status_kehadiran',
        'lat_long',
        'foto_presensi',
        'catatan',
        'is_approved_by_admin',
        'approved_by',
        'status',
        'approved_at',
        'notes',
        'source',
        'device_id',
        'device_ip',
        'late_minutes',
        'early_leave_minutes',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'approved_at' => 'datetime:Y-m-d H:i:s',
    ];

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PresensiPeriode::class, 'presensi_periode_id');
    }
}
