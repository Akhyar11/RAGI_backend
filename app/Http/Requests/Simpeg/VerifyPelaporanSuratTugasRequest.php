<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;

class VerifyPelaporanSuratTugasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->hasPermission('simpeg.surat_tugas.approve')
            || $user->hasPermission('simpeg.surat_tugas.manage')
            || $user->isAdmin();
    }

    public function rules(): array
    {
        return [
            'status' => 'required|in:selesai,ditolak',
            'catatan_approval' => 'required_if:status,ditolak|nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Keputusan verifikasi wajib dipilih.',
            'status.in' => 'Keputusan verifikasi hanya boleh selesai (disetujui) atau ditolak.',
            'catatan_approval.required_if' => 'Catatan alasan penolakan wajib diisi agar pelapor dapat memperbaiki LPJ.',
        ];
    }
}
