<?php

namespace App\Http\Requests\Siakad;

use Illuminate\Foundation\Http\FormRequest;

class StoreKelasGabunganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.kelas.manage');
    }

    public function rules(): array
    {
        return [
            'tahun_akademik_id' => ['required', 'integer', 'exists:siakad_tahun_akademik,id'],
            'kode_grup' => ['required', 'string', 'max:40'],
            'nama_grup' => ['required', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'kelas_ids' => ['required', 'array', 'min:2'],
            'kelas_ids.*' => ['required', 'integer', 'distinct', 'exists:siakad_jadwal_kelas,id'],
            'primary_kelas_id' => ['nullable', 'integer', 'exists:siakad_jadwal_kelas,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'tahun_akademik_id.required' => 'Tahun akademik wajib dipilih.',
            'kode_grup.required' => 'Kode grup kelas gabungan wajib diisi.',
            'nama_grup.required' => 'Nama grup kelas gabungan wajib diisi.',
            'kelas_ids.required' => 'Daftar kelas gabungan wajib diisi.',
            'kelas_ids.min' => 'Pilih minimal 2 kelas untuk digabungkan.',
            'kelas_ids.*.distinct' => 'Daftar kelas tidak boleh berisi duplikat.',
        ];
    }
}
