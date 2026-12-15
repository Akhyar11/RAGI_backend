<?php

namespace App\Http\Requests\Spmb;

use Illuminate\Foundation\Http\FormRequest;

class TerimaBuktiTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.manage');
    }

    public function rules(): array
    {
        return [
            'nominal' => ['required', 'numeric', 'min:1', 'max:9999999999'],
        ];
    }
}
