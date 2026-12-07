<?php

namespace App\Models\Lms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan global modul LMS.
 *
 * Disimpan pada tabel `core_system_settings` (tabel pengaturan sistem yang
 * sudah tersedia) dengan prefix key `lms_`. Nilai di-cache singkat supaya
 * tidak query database pada setiap request; cache di-invalidate manual
 * setelah pengaturan diubah.
 */
class LmsSetting extends Model
{
    protected $table = 'core_system_settings';

    protected $fillable = ['key', 'value', 'description'];

    /**
     * Key feature flag presensi lokal LMS.
     */
    public const KEY_FITUR_PRESENSI = 'lms_fitur_presensi';

    /**
     * Key gate kelayakan cetak kartu ujian berdasarkan minimal kehadiran LMS.
     */
    public const KEY_GATE_KARTU_UJIAN_PRESENSI = 'lms_gate_kartu_ujian_presensi';

    /**
     * Batas jumlah soal per import XLSX bank soal.
     */
    public const KEY_MAX_SOAL_IMPORT = 'lms_max_soal_import';

    /**
     * Batas ukuran berkas materi/tugas (MB).
     */
    public const KEY_UPLOAD_MAX_SIZE_MB = 'lms_upload_max_size_mb';

    /**
     * Batas ukuran berkas video materi (MB).
     */
    public const KEY_VIDEO_MAX_SIZE_MB = 'lms_video_max_size_mb';

    /**
     * Key pengaturan translasi multi-bahasa LMS (`core_system_settings`).
     */
    public const KEY_TRANSLATION_ENABLED = 'lms_translation_enabled';

    public const KEY_TRANSLATION_PROVIDER = 'lms_translation_provider';

    public const KEY_TRANSLATION_DEFAULT_LANG = 'lms_translation_default_lang';

    public const KEY_TRANSLATION_MODE_DEFAULT = 'lms_translation_mode_default';

    public const KEY_TRANSLATION_CACHE_ENABLED = 'lms_translation_cache_enabled';

    public const KEY_TRANSLATION_GEMINI_KEY = 'lms_translation_gemini_key';

    public const KEY_TRANSLATION_GEMINI_MODEL = 'lms_translation_gemini_model';

    public const KEY_TRANSLATION_DEEPL_KEY = 'lms_translation_deepl_key';

    public const KEY_TRANSLATION_GOOGLE_KEY = 'lms_translation_google_key';

    public const KEY_TRANSLATION_LIBRETRANSLATE_URL = 'lms_translation_libretranslate_url';

    public const KEY_TRANSLATION_LIBRETRANSLATE_KEY = 'lms_translation_libretranslate_key';

    /**
     * Durasi cache feature flag (detik).
     */
    public const CACHE_TTL = 120;

    /**
     * Cache key feature flag presensi.
     */
    public const CACHE_KEY_FITUR_PRESENSI = 'lms_fitur_presensi';

    /**
     * Apakah fitur presensi lokal LMS aktif.
     *
     * Default: aktif. Admin tetap boleh mengakses saat flag dimatikan
     * (untuk keperluan support), namun dosen & mahasiswa mendapat 403.
     */
    public static function fiturPresensiAktif(): bool
    {
        return (bool) Cache::remember(self::CACHE_KEY_FITUR_PRESENSI, self::CACHE_TTL, function () {
            $value = static::query()->where('key', self::KEY_FITUR_PRESENSI)->value('value');

            if ($value === null || $value === '') {
                return true;
            }

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        });
    }

    /**
     * Menghapus cache feature flag (dipanggil setelah perubahan pengaturan).
     */
    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY_FITUR_PRESENSI);
    }
}
