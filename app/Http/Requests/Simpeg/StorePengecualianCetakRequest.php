<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;

class StorePengecualianCetakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('simpeg.presensi.pengajaran.manage');
    }

    public function rules(): array
    {
        return [
            'tahun_akademik_id' => ['required', 'integer', 'exists:siakad_tahun_akademik,id'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'kelas_id' => ['nullable', 'integer', 'exists:siakad_jadwal_kelas,id'],
            'mata_kuliah_id' => ['nullable', 'integer', 'exists:siakad_mata_kuliah,id'],
            'keterangan' => ['required', 'string', 'max:255'],
        ];
    }
}
