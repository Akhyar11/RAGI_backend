<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class StoreStandarIku5ProdiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.iku5.create');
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
            'bundle_id' => 'nullable|integer|exists:sippm_iku5_bundles,id',
            'program_studi_id' => 'required_without:unit_kerja_id|nullable|integer|exists:siakad_program_studi,id',
            'unit_kerja_id' => 'required_without:program_studi_id|nullable|integer|exists:simpeg_unit_kerja,id',
            'tahun_akademik' => 'required_without:bundle_id|nullable|string|max:15',
            'target_publikasi_scopus' => 'required|integer|min:0|max:9999',
            'target_publikasi_sinta' => 'required|integer|min:0|max:9999',
            'target_hki_paten' => 'required|integer|min:0|max:9999',
            'target_buku_isbn' => 'required|integer|min:0|max:9999',
            'target_hibah_dikti' => 'nullable|integer|min:0|max:9999',
            'target_hibah_internal' => 'nullable|integer|min:0|max:9999',
            'min_capaian_iku' => 'nullable|integer|min:50|max:200',
        ];
    }
}
