<?php

namespace App\Services\Siakad;

use App\Models\Lms\LmsSetting;
use App\Models\Lms\LmsTranslation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LmsTranslationService
{
    public function __construct(
        protected LmsModuleSettingService $settingService
    ) {}

    /**
     * Ambil konfigurasi publik non-sensitif dari database (`core_system_settings`).
     *
     * @return array{enabled: bool, default_lang: string, mode: string, provider: string, supported: array<int, string>}
     */
    public function publicConfig(): array
    {
        $settings = $this->settingService->all();
        $defaultLang = (string) ($settings[LmsSetting::KEY_TRANSLATION_DEFAULT_LANG] ?? 'id');
        $mode = (string) ($settings[LmsSetting::KEY_TRANSLATION_MODE_DEFAULT] ?? 'formal');
        $provider = strtolower((string) ($settings[LmsSetting::KEY_TRANSLATION_PROVIDER] ?? 'google'));

        return [
            'enabled' => (bool) ($settings[LmsSetting::KEY_TRANSLATION_ENABLED] ?? true),
            'default_lang' => in_array($defaultLang, ['id', 'en'], true) ? $defaultLang : 'id',
            'mode' => in_array($mode, ['formal', 'standard'], true) ? $mode : 'formal',
            'provider' => $provider,
            'supported' => ['id', 'en'],
        ];
    }

    /**
     * Terjemahkan teks dengan cache persisten di tabel `lms_translations`.
     *
     * @return array{success: bool, translated_text?: string, cached?: bool, provider?: ?string, message?: string}
     */
    public function translate(
        string $text,
        string $targetLang = 'en',
        string $sourceLang = 'auto',
        ?string $mode = null,
        string $context = 'content',
        ?int $requestedBy = null
    ): array {
        $text = trim($text);
        if ($text === '') {
            return ['success' => true, 'translated_text' => '', 'cached' => true, 'provider' => null];
        }

        if (mb_strlen($text) > 8000) {
            return ['success' => false, 'message' => 'Teks terlalu panjang untuk diterjemahkan (maksimal 8000 karakter).'];
        }

        $settings = $this->settingService->all();
        $effectiveMode = $mode ?: (string) ($settings[LmsSetting::KEY_TRANSLATION_MODE_DEFAULT] ?? 'formal');
        if (!in_array($effectiveMode, ['formal', 'standard'], true)) {
            $effectiveMode = 'formal';
        }

        if ($sourceLang === $targetLang) {
            return ['success' => true, 'translated_text' => $text, 'cached' => true, 'provider' => null];
        }

        $cacheEnabled = (bool) ($settings[LmsSetting::KEY_TRANSLATION_CACHE_ENABLED] ?? true);
        $hash = $this->makeHash($text, $sourceLang, $targetLang, $effectiveMode, $context);

        if ($cacheEnabled) {
            $cached = LmsTranslation::where('hash', $hash)->first();
            if ($cached) {
                return [
                    'success' => true,
                    'translated_text' => $cached->translated_text,
                    'cached' => true,
                    'provider' => $cached->provider,
                ];
            }
        }

        $provider = strtolower((string) ($settings[LmsSetting::KEY_TRANSLATION_PROVIDER] ?? 'google'));
        $usedProvider = $provider;

        try {
            $translated = match ($provider) {
                'gemini' => $this->translateWithGemini($text, $sourceLang, $targetLang, $effectiveMode, $settings),
                'deepl' => $this->translateWithDeepL($text, $sourceLang, $targetLang, $effectiveMode, $settings),
                'libretranslate' => $this->translateWithLibreTranslate($text, $sourceLang, $targetLang, $settings),
                'google' => $this->translateWithGoogle($text, $sourceLang, $targetLang, $settings),
                default => $this->translateWithGoogleFallback($text, $sourceLang, $targetLang, $settings, $usedProvider),
            };
        } catch (\Throwable $e) {
            Log::warning("LmsTranslationService ({$provider}) gagal: " . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Gagal menerjemahkan melalui provider ' . $provider . ': ' . $e->getMessage(),
            ];
        }

        $translated = is_string($translated) ? trim($translated) : '';
        if ($translated === '') {
            return ['success' => false, 'message' => 'Hasil terjemahan dari provider kosong.'];
        }

        if ($cacheEnabled) {
            LmsTranslation::updateOrCreate(
                ['hash' => $hash],
                [
                    'source_lang' => $sourceLang,
                    'target_lang' => $targetLang,
                    'mode' => $effectiveMode,
                    'context' => $context,
                    'source_text' => $text,
                    'translated_text' => $translated,
                    'provider' => $usedProvider,
                    'char_count' => mb_strlen($text),
                    'requested_by' => $requestedBy,
                ]
            );
        }

        return [
            'success' => true,
            'translated_text' => $translated,
            'cached' => false,
            'provider' => $usedProvider,
        ];
    }

    private function translateWithGoogleFallback(
        string $text,
        string $sourceLang,
        string $targetLang,
        array $settings,
        string &$usedProvider
    ): string {
        $usedProvider = 'google';

        return $this->translateWithGoogle($text, $sourceLang, $targetLang, $settings);
    }

    private function makeHash(string $text, string $sourceLang, string $targetLang, string $mode, string $context): string
    {
        return hash('sha256', "{$text}|{$sourceLang}|{$targetLang}|{$mode}|{$context}");
    }

    private function systemPrompt(string $sourceLang, string $targetLang, string $mode): string
    {
        $targetName = $targetLang === 'en' ? 'English' : 'Indonesian';
        $sourceName = match ($sourceLang) {
            'id' => 'Indonesian',
            'en' => 'English',
            default => 'Indonesian or English; detect the source language automatically',
        };

        if ($mode === 'formal') {
            return "You are an academic translator for a higher education Learning Management System.\n"
                . "Translate the user text from {$sourceName} to {$targetName}.\n"
                . "Use formal, academic, and precise language suitable for lectures, course materials, assignments, and discussions.\n"
                . "Preserve technical terms, course codes, SKS, CPMK, CPL, RPS, OBE terms, names, URLs, dates, numbers, and filenames unchanged.\n"
                . "Return ONLY the translated text without explanations or markdown wrappers.";
        }

        return "You are a translator for an academic LMS.\n"
            . "Translate the user text from {$sourceName} to {$targetName} naturally and clearly.\n"
            . "Preserve technical terms, course codes, SKS, CPMK, CPL, RPS, OBE terms, names, URLs, dates, numbers, and filenames unchanged.\n"
            . "Return ONLY the translated text.";
    }

    private function translateWithGemini(
        string $text,
        string $sourceLang,
        string $targetLang,
        string $mode,
        array $settings
    ): string {
        $apiKey = trim((string) ($settings[LmsSetting::KEY_TRANSLATION_GEMINI_KEY] ?? ''));
        if ($apiKey === '') {
            throw new \RuntimeException('Gemini API key belum dikonfigurasi pada Pengaturan Modul LMS.');
        }

        $model = trim((string) ($settings[LmsSetting::KEY_TRANSLATION_GEMINI_MODEL] ?? 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
        $prompt = $this->systemPrompt($sourceLang, $targetLang, $mode) . "\n\n" . $text;

        $res = Http::timeout(45)->post($url, [
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => 2048,
            ],
        ]);

        if (!$res->successful()) {
            throw new \RuntimeException('Gemini HTTP ' . $res->status());
        }

        $candidate = $res->json('candidates.0.content.parts.0.text', '');

        return is_string($candidate) ? $candidate : '';
    }

    private function translateWithDeepL(
        string $text,
        string $sourceLang,
        string $targetLang,
        string $mode,
        array $settings
    ): string {
        $apiKey = trim((string) ($settings[LmsSetting::KEY_TRANSLATION_DEEPL_KEY] ?? ''));
        if ($apiKey === '') {
            throw new \RuntimeException('DeepL API key belum dikonfigurasi pada Pengaturan Modul LMS.');
        }

        $endpoint = str_contains($apiKey, ':fx')
            ? 'https://api-free.deepl.com/v2/translate'
            : 'https://api.deepl.com/v2/translate';

        $payload = [
            'text' => [$text],
            'target_lang' => strtoupper($targetLang),
        ];
        if ($sourceLang !== 'auto') {
            $payload['source_lang'] = strtoupper($sourceLang);
        }
        if ($mode === 'formal') {
            $payload['formality'] = 'prefer_more';
        }

        $res = Http::timeout(45)
            ->withHeaders(['Authorization' => 'DeepL-Auth-Key ' . $apiKey])
            ->asForm()
            ->post($endpoint, $payload);

        if (!$res->successful()) {
            throw new \RuntimeException('DeepL HTTP ' . $res->status());
        }

        return (string) $res->json('translations.0.text', '');
    }

    private function translateWithGoogle(
        string $text,
        string $sourceLang,
        string $targetLang,
        array $settings
    ): string {
        $cloudKey = trim((string) ($settings[LmsSetting::KEY_TRANSLATION_GOOGLE_KEY] ?? ''));
        if ($cloudKey !== '') {
            $payload = [
                'q' => $text,
                'target' => $targetLang,
                'format' => 'text',
            ];
            if ($sourceLang !== 'auto') {
                $payload['source'] = $sourceLang;
            }

            $res = Http::timeout(45)->post(
                'https://translation.googleapis.com/language/translate/v2?key=' . urlencode($cloudKey),
                $payload
            );

            if (!$res->successful()) {
                throw new \RuntimeException('Google Cloud Translate HTTP ' . $res->status());
            }

            return (string) $res->json('data.translations.0.translatedText', '');
        }

        $res = Http::timeout(45)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; KampusLMS/1.0)',
                'Referer' => 'https://translate.google.com/',
            ])
            ->get('https://translate.googleapis.com/translate_a/single', [
                'client' => 'gtx',
                'sl' => $sourceLang === 'auto' ? 'auto' : $sourceLang,
                'tl' => $targetLang,
                'hl' => $targetLang,
                'dt' => 't',
                'ie' => 'UTF-8',
                'oe' => 'UTF-8',
                'q' => $text,
            ]);

        if (!$res->successful()) {
            throw new \RuntimeException('Google Translate HTTP ' . $res->status());
        }

        $data = $res->json();
        if (!is_array($data) || !isset($data[0]) || !is_array($data[0])) {
            throw new \RuntimeException('Format respons Google Translate tidak valid.');
        }

        $translated = '';
        foreach ($data[0] as $part) {
            if (isset($part[0]) && is_string($part[0])) {
                $translated .= $part[0];
            }
        }

        return trim($translated);
    }

    private function translateWithLibreTranslate(
        string $text,
        string $sourceLang,
        string $targetLang,
        array $settings
    ): string {
        $baseUrl = rtrim((string) ($settings[LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_URL] ?? 'http://localhost:5000'), '/');
        $apiKey = trim((string) ($settings[LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_KEY] ?? ''));

        $payload = [
            'q' => $text,
            'source' => $sourceLang,
            'target' => $targetLang,
            'format' => 'text',
        ];
        if ($apiKey !== '') {
            $payload['api_key'] = $apiKey;
        }

        $res = Http::timeout(45)->post($baseUrl . '/translate', $payload);

        if (!$res->successful()) {
            throw new \RuntimeException('LibreTranslate HTTP ' . $res->status());
        }

        return (string) $res->json('translatedText', '');
    }
}
