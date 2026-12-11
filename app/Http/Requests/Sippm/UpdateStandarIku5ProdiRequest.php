<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStandarIku5ProdiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.iku5.update');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if ($this->has('prodi_id') && ! $this->has('program_studi_id') && ! $this->has('unit_kerja_id')) {
            $merge['program_studi_id'] = (int) $this->input('prodi_id');
        }
        if ($this->has('target_scopus') && ! $this->has('target_publikasi_scopus')) {
            $merge['target_publikasi_scopus'] = (int) $this->input('target_scopus');
        }
        if ($this->has('target_sinta') && ! $this->has('target_publikasi_sinta')) {
            $merge['target_publikasi_sinta'] = (int) $this->input('target_sinta');
        }
        if ($this->has('target_hki') && ! $this->has('target_hki_paten')) {
            $merge['target_hki_paten'] = (int) $this->input('target_hki');
        }
        if ($this->has('target_dikti') && ! $this->has('target_hibah_dikti')) {
            $merge['target_hibah_dikti'] = (int) $this->input('target_dikti');
        }
        if ($this->has('target_internal') && ! $this->has('target_hibah_internal')) {
            $merge['target_hibah_internal'] = (int) $this->input('target_internal');
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'bundle_id' => 'sometimes|nullable|integer|exists:sippm_iku5_bundles,id',
            'program_studi_id' => 'sometimes|nullable|integer|exists:siakad_program_studi,id',
            'unit_kerja_id' => 'sometimes|nullable|integer|exists:simpeg_unit_kerja,id',
            'tahun_akademik' => 'sometimes|required|string|max:15',
            'target_publikasi_scopus' => 'sometimes|required|integer|min:0|max:9999',
            'target_publikasi_sinta' => 'sometimes|required|integer|min:0|max:9999',
            'target_hki_paten' => 'sometimes|required|integer|min:0|max:9999',
            'target_buku_isbn' => 'sometimes|required|integer|min:0|max:9999',
            'target_hibah_dikti' => 'sometimes|nullable|integer|min:0|max:9999',
            'target_hibah_internal' => 'sometimes|nullable|integer|min:0|max:9999',
            'min_capaian_iku' => 'sometimes|nullable|integer|min:50|max:200',
        ];
    }
}
