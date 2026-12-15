<?php

namespace App\Http\Requests\Sikeu;

use Illuminate\Foundation\Http\FormRequest;

class BatchPencocokanPembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'request_ids' => ['required', 'array', 'min:1', 'max:100'],
            'request_ids.*' => ['required', 'integer', 'distinct', 'exists:sikeu_pencocokan_pembayaran,id'],
            'catatan_keputusan' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
