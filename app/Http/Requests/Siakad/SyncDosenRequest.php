<?php

namespace App\Http\Requests\Siakad;

use Illuminate\Foundation\Http\FormRequest;

class SyncDosenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.feeder.manage');
    }

    public function rules(): array
    {
        return [
            'dosen_ids' => 'required|array|min:1|max:50',
            'dosen_ids.*' => 'integer|distinct|exists:siakad_dosen,id',
        ];
    }
}
