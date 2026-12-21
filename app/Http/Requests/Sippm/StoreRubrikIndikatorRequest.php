<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class StoreRubrikIndikatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.rubrik.create');
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('tipe_reviewer') === 'tahap1') {
            $this->merge(['tipe_reviewer' => 'kaprodi']);
        }
    }

    public function rules(): array
    {
        return [
            'tipe_reviewer' => 'required|in:kaprodi,tahap1,admin,eksternal',
            'nama_indikator' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'bobot' => 'required|numeric|min:0|max:100',
            'skor_minimal_default' => 'required|numeric|min:0|max:100',
            'is_active' => 'boolean',
        ];
    }
}
