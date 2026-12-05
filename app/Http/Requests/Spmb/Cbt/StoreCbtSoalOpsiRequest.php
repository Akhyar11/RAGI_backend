<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class StoreCbtSoalOpsiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'teks' => ['required', 'string'],
            'gambar_path' => ['nullable', 'string', 'max:255'],
            'is_benar' => ['required', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'teks.required' => 'Teks opsi jawaban wajib diisi.',
            'is_benar.required' => 'Penanda kunci jawaban wajib diisi.',
        ];
    }
}
