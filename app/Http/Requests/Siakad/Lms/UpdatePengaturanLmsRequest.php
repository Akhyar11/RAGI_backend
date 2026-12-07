<?php

namespace App\Http\Requests\Siakad\Lms;

use App\Models\Lms\LmsSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePengaturanLmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('lms.pengaturan.manage');
    }

    public function rules(): array
    {
        return [
            LmsSetting::KEY_FITUR_PRESENSI => 'sometimes|boolean',
            LmsSetting::KEY_GATE_KARTU_UJIAN_PRESENSI => 'sometimes|boolean',
            LmsSetting::KEY_MAX_SOAL_IMPORT => 'sometimes|integer|min:1|max:1000',
            LmsSetting::KEY_UPLOAD_MAX_SIZE_MB => 'sometimes|integer|min:1|max:200',
            LmsSetting::KEY_VIDEO_MAX_SIZE_MB => 'sometimes|integer|min:1|max:2048',
            LmsSetting::KEY_TRANSLATION_ENABLED => 'sometimes|boolean',
            LmsSetting::KEY_TRANSLATION_PROVIDER => 'sometimes|string|in:gemini,deepl,google,libretranslate',
            LmsSetting::KEY_TRANSLATION_DEFAULT_LANG => 'sometimes|string|in:id,en',
            LmsSetting::KEY_TRANSLATION_MODE_DEFAULT => 'sometimes|string|in:formal,standard',
            LmsSetting::KEY_TRANSLATION_CACHE_ENABLED => 'sometimes|boolean',
            LmsSetting::KEY_TRANSLATION_GEMINI_KEY => 'sometimes|nullable|string|max:500',
            LmsSetting::KEY_TRANSLATION_GEMINI_MODEL => 'sometimes|nullable|string|max:100',
            LmsSetting::KEY_TRANSLATION_DEEPL_KEY => 'sometimes|nullable|string|max:500',
            LmsSetting::KEY_TRANSLATION_GOOGLE_KEY => 'sometimes|nullable|string|max:500',
            LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_URL => 'sometimes|nullable|url|max:500',
            LmsSetting::KEY_TRANSLATION_LIBRETRANSLATE_KEY => 'sometimes|nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            '*.integer' => 'Nilai pengaturan harus berupa angka bulat.',
            '*.boolean' => 'Nilai pengaturan harus berupa boolean.',
            '*.min' => 'Nilai pengaturan di bawah batas minimum.',
            '*.max' => 'Nilai pengaturan melebihi batas maksimum.',
        ];
    }
}
