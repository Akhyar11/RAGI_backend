<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOfficeLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && (
            $user->isAdmin()
            || $user->hasPermission('simpeg.presensi.manage')
            || $user->hasPermission('simpeg.master.manage')
        );
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_meters' => 'nullable|integer|min:10|max:5000',
            'is_active' => 'required|boolean',
            'is_allow_all' => 'nullable|boolean',
            'allowed_pegawai_ids' => 'nullable|array',
            'allowed_pegawai_ids.*' => 'integer|exists:simpeg_pegawai,id',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lokasi kantor wajib diisi.',
            'latitude.required' => 'Latitude wajib diisi.',
            'longitude.required' => 'Longitude wajib diisi.',
            'is_active.required' => 'Status aktif lokasi wajib diisi.',
            'allowed_pegawai_ids.*.exists' => 'Data pegawai yang dipilih tidak valid.',
        ];
    }
}
