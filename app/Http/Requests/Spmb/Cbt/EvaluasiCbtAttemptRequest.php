<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Spmb\CbtAttempt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EvaluasiCbtAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'koreksi' => ['nullable', 'array'],
            'koreksi.*.jawaban_id' => ['required_with:koreksi', 'integer', 'exists:spmb_cbt_jawaban,id'],
            'koreksi.*.skor_diperoleh' => ['required_with:koreksi', 'numeric', 'min:0', 'max:100'],
            'koreksi.*.is_benar' => ['nullable', 'boolean'],
            'koreksi.*.catatan_koreksi' => ['nullable', 'string', 'max:1000'],
            'rekomendasi_hasil' => ['nullable', 'string', Rule::in(CbtAttempt::REKOMENDASI)],
            'catatan_panitia' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
