<?php

namespace App\Http\Requests\Sikeu;

use Illuminate\Foundation\Http\FormRequest;

class StorePencocokanPembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pembayaran_id' => ['required', 'integer', 'exists:sikeu_pembayaran,id'],
            'to_detail_tagihan_id' => ['required_without:to_detail_tagihan_ids', 'nullable', 'integer', 'exists:sikeu_detail_tagihan,id'],
            'to_detail_tagihan_ids' => ['required_without:to_detail_tagihan_id', 'nullable', 'array', 'min:1'],
            'to_detail_tagihan_ids.*' => ['integer', 'distinct', 'exists:sikeu_detail_tagihan,id'],
            'alasan' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
