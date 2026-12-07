<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class SyncCbtUjianSoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'items' => ['present', 'array'],
            'items.*.cbt_soal_id' => ['required', 'integer', 'exists:spmb_cbt_soal,id'],
            'items.*.urutan' => ['nullable', 'integer', 'min:0'],
            'items.*.bobot_override' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.is_active' => ['nullable', 'boolean'],
        ];
    }
}
