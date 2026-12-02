<?php

namespace App\Http\Requests\Spmb;

use Illuminate\Validation\Rule;

class UpdateSpmbKodeDiskonRequest extends StoreSpmbKodeDiskonRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'kode' => ['required', 'string', 'max:50', 'alpha_dash:ascii', Rule::unique('spmb_kode_diskon', 'kode')->ignore($this->route('id'))],
        ]);
    }
}
