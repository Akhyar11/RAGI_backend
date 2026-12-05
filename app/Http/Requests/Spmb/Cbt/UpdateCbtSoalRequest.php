<?php

namespace App\Http\Requests\Spmb\Cbt;

class UpdateCbtSoalRequest extends StoreCbtSoalRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['tipe_soal'] = ['sometimes', 'string', \Illuminate\Validation\Rule::in(\App\Models\Spmb\CbtSoal::TIPE)];
        $rules['pertanyaan'] = ['sometimes', 'string'];

        return $rules;
    }
}
