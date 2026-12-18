<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Spmb\CbtSoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCbtSoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'kategori_id' => ['nullable', 'integer', 'exists:spmb_cbt_kategori,id'],
            'tipe_soal' => ['required', 'string', Rule::in(CbtSoal::TIPE)],
            'tingkat_kesulitan' => ['nullable', 'string', Rule::in(CbtSoal::TINGKAT)],
            'bobot' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pertanyaan' => ['required', 'string'],
            'gambar_path' => CbtSoal::GAMBAR_PATH_RULES,
            'kunci_jawaban' => ['nullable', 'string'],
            'pembahasan' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'opsi' => ['nullable', 'array'],
            'opsi.*.teks' => ['nullable', 'string', 'required_without:opsi.*.gambar_path'],
            'opsi.*.gambar_path' => CbtSoal::GAMBAR_PATH_RULES,
            'opsi.*.is_benar' => ['required_with:opsi', 'boolean'],
            'opsi.*.urutan' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipe_soal.required' => 'Tipe soal wajib dipilih.',
            'tipe_soal.in' => 'Tipe soal tidak valid.',
            'pertanyaan.required' => 'Pertanyaan soal wajib diisi.',
        ];
    }
}
