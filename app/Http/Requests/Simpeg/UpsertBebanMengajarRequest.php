<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;

class UpsertBebanMengajarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('simpeg.presensi.pengajaran.manage');
    }

    public function rules(): array
    {
        $isUpdate = $this->route('id') !== null;

        return [
            'dosen_id' => [$isUpdate ? 'sometimes' : 'required', 'integer', 'exists:siakad_dosen,id'],
            'beban_sks_wajib' => ['required', 'numeric', 'min:0', 'max:40'],
            'tarif_sks_pagi' => ['required', 'numeric', 'min:0'],
            'tarif_sks_petang' => ['required', 'numeric', 'min:0'],
            'tarif_sks_pagi_gabungan' => ['nullable', 'numeric', 'min:0'],
            'tarif_sks_petang_gabungan' => ['nullable', 'numeric', 'min:0'],
            'tarif_sks_praktikum' => ['nullable', 'numeric', 'min:0'],
            'tarif_transport_harian' => ['nullable', 'numeric', 'min:0'],
            'tunjangan_tambahan' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
