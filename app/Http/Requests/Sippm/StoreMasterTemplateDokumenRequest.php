<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class StoreMasterTemplateDokumenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.master.create');
    }

    public function rules(): array
    {
        return [
            'jenis_kegiatan' => ['required', 'in:penelitian,pengabdian'],
            'tipe_dokumen' => ['nullable', 'in:proposal,laporan'],
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
