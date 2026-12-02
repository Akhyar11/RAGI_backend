<?php

namespace App\Http\Requests\Spmb;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ValidateSpmbKodeDiskonRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('kode')) {
            $this->merge(['kode' => Str::upper(trim((string) $this->input('kode')))]);
        }
    }

    /** Calon mahasiswa yang sedang mendaftar, atau pemegang izin pendaftaran. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->hasPermission('spmb.manage') || $user->hasPermission('spmb.pendaftaran.create') || $user->hasRole(Role::SLUG_CALON_MAHASISWA));
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:50'],
            'jalur_masuk_id' => ['required', 'integer', 'exists:spmb_jalur_masuk,id'],
            'program_studi_id' => ['required', 'integer', 'exists:siakad_program_studi,id'],
            'gelombang_id' => ['required', 'integer', 'exists:spmb_gelombang_penerimaan,id'],
        ];
    }
}
