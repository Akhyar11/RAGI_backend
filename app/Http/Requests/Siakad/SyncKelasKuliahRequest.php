<?php

namespace App\Http\Requests\Siakad;

use Illuminate\Foundation\Http\FormRequest;

class SyncKelasKuliahRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.feeder.manage');
    }

    public function rules(): array
    {
        return [
            'semester' => 'required|digits:5',
            'ids' => 'required|array|min:1|max:50',
            'ids.*' => ['string', 'distinct', 'regex:/^\d+-\d+$/'],
            'mode' => 'sometimes|in:kirim,tarik',
        ];
    }
}
