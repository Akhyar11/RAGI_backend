<?php

namespace App\Http\Requests\Siakad\Lms;

use Illuminate\Foundation\Http\FormRequest;

class ImportQuizSoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.kelas.manage');
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'rps_id' => ['nullable', 'exists:siakad_rps,id'],
            'rps_mingguan_id' => ['nullable', 'exists:siakad_rps_mingguan,id'],
            'sub_cpmk_id' => ['nullable', 'exists:siakad_sub_cpmk,id'],
            'kategori_id' => ['nullable', 'exists:siakad_bank_soal_kategori,id'],
            'tingkat_kesulitan' => ['nullable', 'in:mudah,sedang,sukar'],
            'poin_default' => ['nullable', 'numeric', 'min:0.1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'File import soal wajib diunggah.',
            'file.mimes' => 'Format file harus XLSX, XLS, CSV, atau TXT (Aiken).',
            'file.max' => 'Ukuran file import maksimal 10 MB.',
            'rps_id.exists' => 'RPS tujuan tidak valid.',
            'poin_default.numeric' => 'Poin default harus berupa angka.',
            'poin_default.min' => 'Poin default minimal 0.1.',
            'poin_default.max' => 'Poin default maksimal 100.',
        ];
    }
}
