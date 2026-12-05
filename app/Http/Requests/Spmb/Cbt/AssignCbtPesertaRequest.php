<?php

namespace App\Http\Requests\Spmb\Cbt;

use Illuminate\Foundation\Http\FormRequest;

class AssignCbtPesertaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'pendaftaran_ids' => ['required', 'array', 'min:1'],
            'pendaftaran_ids.*' => ['required', 'integer', 'exists:spmb_pendaftaran_calon_mhs,id'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'pendaftaran_ids.required' => 'Pilih minimal satu peserta pendaftar.',
            'pendaftaran_ids.min' => 'Pilih minimal satu peserta pendaftar.',
        ];
    }
}
