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
            'teks' => ['nullable', 'string', 'required_without:gambar_path'],
            'gambar_path' => \App\Models\Spmb\CbtSoal::GAMBAR_PATH_RULES,
            'is_benar' => ['required', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'teks.required_without' => 'Isi teks opsi atau unggah gambar opsi.',
            'is_benar.required' => 'Penanda kunci jawaban wajib diisi.',
        ];
    }
}
