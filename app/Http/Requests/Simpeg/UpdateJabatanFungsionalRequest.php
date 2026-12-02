<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJabatanFungsionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->hasPermission('simpeg.jabatan.update')
            || $user->hasPermission('simpeg.jabatan.manage')
            || $user->hasPermission('simpeg.update');
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'nama' => [
                'sometimes',
                'required',
                'string',
                Rule::unique('simpeg_jabatan_fungsional_akademik', 'nama')->ignore($id),
            ],
            'angka_kredit_min' => 'sometimes|nullable|integer|min:0',
            'angka_kredit_max' => 'sometimes|nullable|integer|min:0',
            'golongan' => 'sometimes|required|string|exists:simpeg_master_golongan_pangkat,kode',
            'golongan_pangkat_id' => 'nullable|integer|exists:simpeg_master_golongan_pangkat,id',
            'urutan' => 'sometimes|required|integer|min:0',
            'tunjangan_nominal' => 'nullable|numeric|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama jabatan fungsional wajib diisi.',
            'nama.unique' => 'Nama jabatan fungsional sudah digunakan.',
            'golongan.required' => 'Golongan jabatan fungsional wajib diisi.',
            'golongan.exists' => 'Golongan jabatan fungsional yang dipilih tidak valid.',
            'urutan.required' => 'Nomor urut wajib diisi.',
            'urutan.integer' => 'Nomor urut harus berupa bilangan bulat.',
            'urutan.min' => 'Nomor urut minimal 0.',
        ];
    }
}
