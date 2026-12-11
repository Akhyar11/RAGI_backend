<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class StoreIku5BundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.iku5.create');
    }

    public function rules(): array
    {
        return [
            'tahun_akademik' => 'required|string|max:15|unique:sippm_iku5_bundles,tahun_akademik',
            'nama_bundle' => 'nullable|string|max:150',
            'keterangan' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'tahun_akademik.required' => 'Tahun akademik bundle wajib diisi.',
            'tahun_akademik.unique' => 'Bundle target IKU 5 untuk tahun akademik ini sudah ada.',
        ];
    }
}
