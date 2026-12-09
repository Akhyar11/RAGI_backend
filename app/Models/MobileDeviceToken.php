<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token perangkat (FCM / Expo Push) untuk pengiriman push notification mobile
 * baik aplikasi Mahasiswa maupun Staff/Dosen.
 */
class MobileDeviceToken extends Model
{
    protected $table = 'core_mobile_device_tokens';

    public const PLATFORM_ANDROID = 'android';
    public const PLATFORM_IOS = 'ios';
    public const PLATFORM_WEB = 'web';

    public const PLATFORMS = [
        self::PLATFORM_ANDROID,
        self::PLATFORM_IOS,
        self::PLATFORM_WEB,
    ];

    public const APP_MAHASISWA = 'mahasiswa';
    public const APP_STAFF = 'staff';

    public const APP_TYPES = [
        self::APP_MAHASISWA,
        self::APP_STAFF,
    ];

    protected $fillable = [
        'user_id',
        'token',
        'platform',
        'app_type',
        'device_name',
        'is_active',
        'last_used_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
