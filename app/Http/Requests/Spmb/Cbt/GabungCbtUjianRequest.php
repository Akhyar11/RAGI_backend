<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class GabungCbtUjianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        return [
            'kode_akses' => ['required', 'string', 'max:12'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_akses.required' => 'Kode ujian wajib diisi.',
        ];
    }
}
