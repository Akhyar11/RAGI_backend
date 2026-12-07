<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreSippmAdminProdiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['sippm.master.create', 'sippm.proposal.finalize']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:core_users,id'],
            'program_studi_id' => ['required', 'integer', 'exists:siakad_program_studi,id'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Akun user Admin SIPPM Prodi wajib dipilih.',
            'user_id.exists' => 'Akun user tidak ditemukan.',
            'program_studi_id.required' => 'Program Studi wajib dipilih.',
            'program_studi_id.exists' => 'Program Studi tidak ditemukan.',
        ];
    }
}
