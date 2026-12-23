<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class VerifyHibahPublikasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:setujui,tolak'],
            'nominal_disetujui' => ['required_if:action,setujui', 'nullable', 'numeric', 'min:1'],
            'catatan_verifikasi' => ['required_if:action,tolak', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'action.required' => 'Keputusan verifikasi wajib dipilih.',
            'action.in' => 'Keputusan verifikasi harus berupa setujui atau tolak.',
            'nominal_disetujui.required_if' => 'Nominal hibah yang disetujui wajib diisi.',
            'nominal_disetujui.numeric' => 'Nominal hibah harus berupa angka.',
            'nominal_disetujui.min' => 'Nominal hibah yang disetujui minimal Rp 1.',
            'catatan_verifikasi.required_if' => 'Alasan penolakan wajib diisi jika pengajuan ditolak.',
            'catatan_verifikasi.max' => 'Catatan verifikasi maksimal 2000 karakter.',
        ];
    }
}
