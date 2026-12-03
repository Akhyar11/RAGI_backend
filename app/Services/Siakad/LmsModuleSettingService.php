<?php

namespace App\Services\Siakad;

use App\Models\Lms\LmsSetting;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan level modul LMS (bukan per kelas).
 *
 * Nilai disimpan pada tabel `core_system_settings` dengan prefix key `lms_`
 * (tabel pengaturan sistem yang sudah ada; tidak ada tabel baru). Definisi
 * key, tipe, batas nilai, dan default berada di SATU tempat
 * (`definitions()`) agar validasi FormRequest, endpoint publik, dan UI
 * selalu sinkron.
 */
class LmsModuleSettingService
{
    public const CACHE_KEY = 'lms_module_settings';

    public const CACHE_KEY_PUBLIC = 'lms_public_settings';

    public const CACHE_TTL = 120;

    public const CACHE_TTL_PUBLIC = 86400;

    /**
     * Definisi pengaturan modul LMS.
     *
     * `public` = boleh dibaca tanpa autentikasi lewat `GET /lms/public/settings`.
     * Hanya berisi nilai non-sensitif yang dibutuhkan UI (batas upload, dsb).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            LmsSetting::KEY_FITUR_PRESENSI => [
                'label' => 'Fitur Presensi',
                'group' => 'fitur',
                'type' => 'boolean',
                'default' => true,
                'public' => true,
                'description' => 'Mengaktifkan fitur presensi lokal LMS untuk dosen/mahasiswa.',
            ],
            LmsSetting::KEY_GATE_KARTU_UJIAN_PRESENSI => [
                'label' => 'Gate Kehadiran Cetak Kartu Ujian',
                'group' => 'fitur',
                'type' => 'boolean',
                'default' => false,
                'public' => true,
                'description' => 'Wajibkan persentase kehadiran minimal kelas sebelum mahasiswa dapat mencetak kartu ujian.',
            ],
            LmsSetting::KEY_MAX_SOAL_IMPORT => [
                'label' => 'Maksimal Soal per Import',
                'group' => 'bank_soal',
                'type' => 'integer',
                'min' => 1,
                'max' => 1000,
                'default' => 500,
                'public' => false,
                'description' => 'Batas jumlah baris soal yang diproses dalam satu kali import XLSX bank soal.',
            ],
            LmsSetting::KEY_UPLOAD_MAX_SIZE_MB => [
                'label' => 'Batas Ukuran Berkas Materi (MB)',
                'group' => 'berkas',
                'type' => 'integer',
                'min' => 1,
                'max' => 200,
                'default' => 100,
                'public' => true,
                'description' => 'Ukuran maksimum berkas materi/tugas non-video yang dapat diunggah.',
            ],
            LmsSetting::KEY_VIDEO_MAX_SIZE_MB => [
                'label' => 'Batas Ukuran Video (MB)',
                'group' => 'berkas',
                'type' => 'integer',
                'min' => 1,
                'max' => 2048,
                'default' => 500,
                'public' => true,
                'description' => 'Ukuran maksimum berkas video materi yang dapat diunggah.',
            ],
            LmsSetting::KEY_TRANSLATION_ENABLED => [
                'label' => 'Aktifkan Translasi Multi-Bahasa',
                'group' => 'translasi',
                'type' => 'boolean',
                'default' => true,
                'public' => true,
                'description' => 'Mengaktifkan pengalih bahasa ID/EN dan terjemahan otomatis materi, tugas, dan forum LMS.',
            ],
            LmsSetting::KEY_TRANSLATION_PROVIDER => [
                'label' => 'Provider Translasi',
                'group' => 'translasi',
                'type' => 'string',
                'options' => ['gemini', 'deepl', 'google', 'libretranslate'],
                'default' => 'google',
                'public' => true,
                'description' => 'Layanan penerjemah aktif (gemini, deepl, google, atau libretranslate).',
            ],
            LmsSetting::KEY_TRANSLATION_DEFAULT_LANG => [
                'label' => 'Bahasa Default Sistem',
                'group' => 'translasi',
                'type' => 'string',
                'options' => ['id', 'en'],
                'default' => 'id',
                'public' => true,
                'description' => 'Bahasa bawaan antarmuka & konten LMS (id atau en).',
            ],
            LmsSetting::KEY_TRANSLATION_MODE_DEFAULT => [
                'label' => 'Gaya Bahasa Default',
                'group' => 'translasi',
                'type' => 'string',
                'options' => ['formal', 'standard'],
                'default' => 'formal',
                'public' => true,
                'description' => 'Mode translasi akademik formal atau standar.',
            ],
            LmsSetting::KEY_TRANSLATION_CACHE_ENABLED => [
                'label' => 'Simpan Cache Translasi di Database',
                'group' => 'translasi',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'description' => 'Menyimpan hasil terjemahan ke tabel lms_translations agar hemat kuota API.',
            ],
            LmsSetting::KEY_TRANSLATION_GEMINI_KEY => [
                'label' => 'Gemini API Key',
                'group' => 'translasi',
                'type' => 'string',
                'default' => '',
                'public' => false,
                'secret' => true,
                'description' => 'API key Google Gemini untuk translasi kontekstual akademik.',
            ],
            LmsSetting::KEY_TRANSLATION_GEMINI_MODEL => [
                'label' => 'Gemini Model',
                'group' => 'translasi',
                'type' => 'string',
                'default' => 'gemini-2.5-flash',
                'public' => false,
                'description' => 'Nama model Gemini yang dipakai untuk translasi.',
            ],
            LmsSetting::KEY_TRANSLATION_DEEPL_KEY => [
                'label' => 'DeepL API Key',
                'group' => 'translasi',
                'type' => 'string',
                'default' => '',
                'public' => false,
                'secret' => true,
                'description' => 'API key DeepL (mendukung Free :fx dan Pro).',
            ],
            LmsSetting::KEY_TRANSLATION_GOOGLE_KEY => [
                'label' => 'Google Cloud Translation API Key',
                'group' => 'translasi',
                'type' => 'string',
                'default' => '',
                'public' => false,
                'secret' => true,
                'description' => 'Opsional: API key resmi Google Cloud Translation v2. Jika kosong memakai endpoint standar.',
            ],
            LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_URL => [
                'label' => 'URL Endpoint LibreTranslate',
                'group' => 'translasi',
                'type' => 'string',
                'default' => 'http://localhost:5000',
                'public' => false,
                'description' => 'URL server LibreTranslate self-hosted.',
            ],
            LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_KEY => [
                'label' => 'LibreTranslate API Key',
                'group' => 'translasi',
                'type' => 'string',
                'default' => '',
                'public' => false,
                'secret' => true,
                'description' => 'API key opsional bila instance LibreTranslate mewajibkan autentikasi.',
            ],
        ];
    }

    /**
     * Seluruh nilai pengaturan modul (default dipakai bila belum tersimpan).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $definitions = self::definitions();
            $stored = LmsSetting::query()
                ->whereIn('key', array_keys($definitions))
                ->pluck('value', 'key');

            $result = [];

            foreach ($definitions as $key => $definition) {
                $value = $stored[$key] ?? null;
                $result[$key] = ($value === null || $value === '')
                    ? $definition['default']
                    : $this->castValue($definition, $value);
            }

            return $result;
        });
    }

    /**
     * Pengaturan yang boleh dibaca publik (cache 24 jam).
     *
     * @return array<string, mixed>
     */
    public function publicSettings(): array
    {
        return Cache::remember(self::CACHE_KEY_PUBLIC, self::CACHE_TTL_PUBLIC, function () {
            $keys = array_keys(array_filter(
                self::definitions(),
                fn (array $definition) => (bool) ($definition['public'] ?? false)
            ));

            return array_intersect_key($this->all(), array_flip($keys));
        });
    }

    /**
     * Simpan sebagian/seluruh pengaturan modul.
     *
     * Hanya key yang didefinisikan yang diproses. Perubahan dicatat ke
     * `core_audit_logs` (module LMS) dalam try/catch agar kegagalan audit
     * tidak membatalkan penyimpanan.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>  Nilai terbaru setelah disimpan
     */
    public function update(array $values, ?int $actorId = null): array
    {
        $definitions = self::definitions();
        $oldValues = $this->all();
        $changed = [];

        DB::transaction(function () use ($values, $definitions, &$changed) {
            foreach ($values as $key => $value) {
                if (!array_key_exists($key, $definitions)) {
                    continue;
                }

                $definition = $definitions[$key];
                $normalized = $this->castValue($definition, $value);

                LmsSetting::updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $this->serializeValue($definition, $normalized),
                        'description' => $definition['description'],
                    ]
                );

                $changed[$key] = $normalized;
            }
        });

        $this->flushCache();

        $newValues = $this->all();

        $auditOld = [];
        $auditNew = [];
        foreach ($changed as $key => $val) {
            $isSecret = !empty($definitions[$key]['secret']);
            $auditOld[$key] = $isSecret ? (!empty($oldValues[$key]) ? '***' : '') : ($oldValues[$key] ?? null);
            $auditNew[$key] = $isSecret ? (!empty($val) ? '***' : '') : $val;
        }

        try {
            AuditLogService::record(
                module: 'LMS',
                action: 'update',
                tableName: 'core_system_settings',
                recordId: null,
                oldValues: $auditOld,
                newValues: $auditNew,
                actorId: $actorId
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log pengaturan LMS: ' . $e->getMessage());
        }

        return $newValues;
    }

    /**
     * Bersihkan cache pengaturan modul + cache feature flag presensi.
     */
    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_KEY_PUBLIC);
        Cache::forget(LmsSetting::CACHE_KEY_FITUR_PRESENSI);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function castValue(array $definition, mixed $value): mixed
    {
        return match ($definition['type']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $value,
            'string' => trim((string) ($value ?? '')),
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function serializeValue(array $definition, mixed $value): string
    {
        return match ($definition['type']) {
            'boolean' => $value ? '1' : '0',
            default => (string) $value,
        };
    }
}
