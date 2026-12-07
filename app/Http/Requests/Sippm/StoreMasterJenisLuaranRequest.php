<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class StoreMasterJenisLuaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.master.create');
    }

    public function rules(): array
    {
        return [
            'kategori_luaran_id' => ['required', 'integer', 'exists:sippm_master_kategori_luaran,id'],
            'kode' => ['nullable', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
