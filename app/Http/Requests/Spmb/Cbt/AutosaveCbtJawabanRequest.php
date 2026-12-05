<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class AutosaveCbtJawabanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        return [
            'jawaban' => ['required', 'array', 'min:1'],
            'jawaban.*.cbt_soal_id' => ['required', 'integer', 'exists:spmb_cbt_soal,id'],
            'jawaban.*.opsi_dipilih_id' => ['nullable', 'integer', 'exists:spmb_cbt_soal_opsi,id'],
            'jawaban.*.jawaban_teks' => ['nullable', 'string'],
            'jawaban.*.is_ragu' => ['nullable', 'boolean'],
        ];
    }
}
