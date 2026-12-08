<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Spmb\CbtKategori;
use App\Models\Spmb\CbtSoal;
use App\Models\Spmb\CbtUjian;
use App\Services\Spmb\SpmbCbtSoalService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCbtSoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.read');
    }

    /** Query string mengirim boolean sebagai teks "true"/"false". */
    protected function prepareForValidation(): void
    {
        foreach (['is_active'] as $field) {
            if (in_array($this->input($field), ['true', 'false'], true)) {
                $this->merge([$field => $this->input($field) === 'true']);
            }
        }
    }

    public function rules(): array
    {
        return [
            'kategori_id' => ['nullable', 'integer', Rule::exists(CbtKategori::class, 'id')->whereNull('deleted_at')],
            'tipe_soal' => ['nullable', 'string', Rule::in(CbtSoal::TIPE)],
            'tingkat_kesulitan' => ['nullable', 'string', Rule::in(CbtSoal::TINGKAT)],
            'is_active' => ['nullable', 'boolean'],
            'cbt_ujian_id' => [
                'nullable',
                'integer',
                Rule::exists(CbtUjian::class, 'id')->whereNull('deleted_at'),
                'required_with:status_periode',
            ],
            'status_periode' => ['nullable', 'string', Rule::in(SpmbCbtSoalService::STATUS_PERIODE)],
            'search' => ['nullable', 'string', 'max:100'],
            'sort_by' => ['nullable', 'string', Rule::in(SpmbCbtSoalService::SORT_SOAL)],
            'sort_order' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
