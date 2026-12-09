<?php

namespace App\Http\Requests\Simpeg;

use App\Models\Arsip\SuratMasuk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TindakLanjutSuratMasukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status_disposisi' => [
                'required',
                'string',
                Rule::in([SuratMasuk::STATUS_DIPROSES, SuratMasuk::STATUS_SELESAI]),
            ],
            'catatan_tindak_lanjut' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'status_disposisi.required' => 'Status tindak lanjut wajib dipilih.',
            'status_disposisi.in' => 'Status tindak lanjut hanya boleh diproses atau selesai.',
            'catatan_tindak_lanjut.max' => 'Catatan tindak lanjut maksimal 2000 karakter.',
        ];
    }
}
