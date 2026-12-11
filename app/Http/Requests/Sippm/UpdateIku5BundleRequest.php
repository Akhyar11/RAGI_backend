<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIku5BundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.iku5.update');
    }

    public function rules(): array
    {
        $bundleId = (int) $this->route('id');

        return [
            'tahun_akademik' => [
                'sometimes',
                'required',
                'string',
                'max:15',
                Rule::unique('sippm_iku5_bundles', 'tahun_akademik')->ignore($bundleId),
            ],
            'nama_bundle' => 'sometimes|required|string|max:150',
            'keterangan' => 'nullable|string|max:1000',
        ];
    }
}
