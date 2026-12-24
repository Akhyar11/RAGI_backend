<?php

namespace App\Http\Requests\Siakad;

use Illuminate\Foundation\Http\FormRequest;

class SyncPenugasanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.feeder.manage');
    }

    public function rules(): array
    {
        return [
            'tahun' => 'required|integer|digits:4',
            'ids' => 'required|array|min:1|max:50',
            'ids.*' => 'string|max:100|distinct',
        ];
    }
}
