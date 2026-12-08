<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Siakad\ProgramStudi;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCbtCalonPesertaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.read');
    }

    /** Query string mengirim boolean sebagai teks "true"/"false". */
    protected function prepareForValidation(): void
    {
        foreach (['has_attempt', 'is_invited'] as $field) {
            if (in_array($this->input($field), ['true', 'false'], true)) {
                $this->merge([$field => $this->input($field) === 'true']);
            }
        }
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'has_attempt' => ['nullable', 'boolean'],
            'is_invited' => ['nullable', 'boolean'],
            'status' => ['nullable', 'string', Rule::in(PendaftaranCalonMhs::STATUSES)],
            'gelombang_id' => ['nullable', 'integer', Rule::exists(GelombangPenerimaan::class, 'id')],
            'program_studi_id' => ['nullable', 'integer', Rule::exists(ProgramStudi::class, 'id')->whereNull('deleted_at')],
            'sort_by' => ['nullable', 'string', 'in:no_pendaftaran,nama_lengkap,status,created_at'],
            'sort_order' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
