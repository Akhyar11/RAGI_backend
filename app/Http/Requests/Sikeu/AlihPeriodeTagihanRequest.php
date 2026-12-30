<?php

namespace App\Http\Requests\Sikeu;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AlihPeriodeTagihanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('sikeu.approval.approve');
    }

    public function rules(): array
    {
        return [
            'target_tagihan_id' => ['required', 'integer', 'exists:sikeu_tagihan_mahasiswa,id'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_tagihan_id.required' => 'Tagihan tujuan wajib dipilih.',
            'target_tagihan_id.exists' => 'Tagihan tujuan tidak ditemukan.',
            'alasan.required' => 'Alasan alih periode tagihan wajib diisi.',
            'alasan.min' => 'Alasan alih periode minimal 5 karakter.',
        ];
    }
}
