<?php

namespace App\Http\Requests\Siakad\Lms;

use Illuminate\Foundation\Http\FormRequest;

class CopyMateriPertemuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.kelas.manage');
    }

    public function rules(): array
    {
        return [
            'sumber_pertemuan_id' => ['required', 'integer', 'exists:siakad_pertemuan,id'],
            'materi_ids'          => ['nullable', 'array', 'max:100'],
            'materi_ids.*'        => ['integer', 'exists:lms_materi_pertemuan,id'],
            'copy_deskripsi'      => ['nullable', 'boolean'],
            'copy_files'          => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'sumber_pertemuan_id.required' => 'Pertemuan sumber wajib dipilih.',
            'sumber_pertemuan_id.exists'   => 'Pertemuan sumber tidak ditemukan.',
            'materi_ids.array'             => 'Daftar materi harus berupa array.',
            'materi_ids.*.exists'          => 'Salah satu materi yang dipilih tidak ditemukan.',
        ];
    }
}
