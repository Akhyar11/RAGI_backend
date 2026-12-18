<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class UploadCbtGambarRequest extends FormRequest
{
    public const MAX_KB = 2048;

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            // SVG sengaja tidak diizinkan (dapat memuat skrip).
            'gambar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'gambar.required' => 'Pilih gambar yang akan diunggah.',
            'gambar.mimes' => 'Gambar harus berformat JPG, PNG, atau WebP.',
            'gambar.max' => 'Ukuran gambar maksimal 2 MB.',
        ];
    }
}
