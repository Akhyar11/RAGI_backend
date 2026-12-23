<?php

namespace App\Http\Requests\Sinapra;

use App\Models\Sinapra\MasterAsalPengadaan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MasterAsalPengadaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $routeParam = $this->route('asal_pengadaan') ?? $this->route('id');
        $id = $routeParam instanceof MasterAsalPengadaan ? $routeParam->id : $routeParam;

        return [
            'kode' => [
                'required',
                'string',
                'max:50',
                Rule::unique('sinapra_master_asal_pengadaan', 'kode')->ignore($id)->whereNull('deleted_at'),
            ],
            'nama' => 'required|string|max:150',
            'keterangan' => 'nullable|string',
            'is_active' => 'boolean',
            'urutan' => 'integer|min:0',
        ];
    }
}
