<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCbtUjianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'kode_ujian' => ['sometimes', 'nullable', 'string', 'max:60', Rule::unique('spmb_cbt_ujian', 'kode_ujian')->ignore($id)],
            'judul' => ['sometimes', 'required', 'string', 'max:255'],
            'deskripsi' => ['sometimes', 'nullable', 'string'],
            'gelombang_id' => ['sometimes', 'nullable', 'integer', 'exists:spmb_gelombang_penerimaan,id'],
            'jalur_masuk_id' => ['sometimes', 'nullable', 'integer', 'exists:spmb_jalur_masuk,id'],
            'program_studi_id' => ['sometimes', 'nullable', 'integer', 'exists:siakad_program_studi,id'],
            'tahun_akademik_id' => ['sometimes', 'nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'dibuka_at' => ['sometimes', 'nullable', 'date'],
            'ditutup_at' => ['sometimes', 'nullable', 'date', 'after:dibuka_at'],
            'durasi_menit' => ['sometimes', 'required', 'integer', 'min:5', 'max:600'],
            'maks_percobaan' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10'],
            'acak_soal' => ['sometimes', 'boolean'],
            'acak_opsi' => ['sometimes', 'boolean'],
            'tampilkan_hasil_ke_peserta' => ['sometimes', 'boolean'],
            'mode_peserta' => ['sometimes', 'required', 'string', Rule::in(CbtUjian::MODE_PESERTA)],
            'syarat_status_pendaftaran' => ['sometimes', 'nullable', 'string', Rule::in(PendaftaranCalonMhs::STATUSES)],
            'wajib_lunas_pendaftaran' => ['sometimes', 'boolean'],
            'nilai_ambang_lulus' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'nilai_ambang_beasiswa' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(CbtUjian::STATUSES)],
        ];
    }
}
