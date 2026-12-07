<?php

namespace App\Http\Requests\Siakad;

use Illuminate\Foundation\Http\FormRequest;

class UpdateKelasGabunganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.kelas.manage');
    }

    public function rules(): array
    {
        return [
            'tahun_akademik_id' => ['sometimes', 'integer', 'exists:siakad_tahun_akademik,id'],
            'kode_grup' => ['sometimes', 'string', 'max:40'],
            'nama_grup' => ['sometimes', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'kelas_ids' => ['sometimes', 'array', 'min:2'],
            'kelas_ids.*' => ['required', 'integer', 'distinct', 'exists:siakad_jadwal_kelas,id'],
            'primary_kelas_id' => ['nullable', 'integer', 'exists:siakad_jadwal_kelas,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'kelas_ids.min' => 'Grup kelas gabungan minimal memiliki 2 kelas.',
            'kelas_ids.*.distinct' => 'Daftar kelas tidak boleh berisi duplikat.',
        ];
    }
}
