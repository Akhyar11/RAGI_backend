<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class AnulirCbtSoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan anulir wajib diisi.',
        ];
    }
}
