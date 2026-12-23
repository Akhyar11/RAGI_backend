<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class StoreHibahPublikasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'publikasi_id' => ['required', 'integer', 'exists:sippm_publikasi_ilmiah,id'],
            'dokumen_pendukung' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'catatan_pengusul' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'publikasi_id.required' => 'Silakan pilih publikasi ilmiah yang sudah terverifikasi UPPM.',
            'publikasi_id.exists' => 'Data publikasi ilmiah tidak ditemukan.',
            'dokumen_pendukung.required' => 'Dokumen pendukung wajib diunggah.',
            'dokumen_pendukung.file' => 'Dokumen pendukung harus berupa berkas yang valid.',
            'dokumen_pendukung.mimes' => 'Format dokumen pendukung harus PDF, JPG, JPEG, PNG, DOC, atau DOCX.',
            'dokumen_pendukung.max' => 'Ukuran dokumen pendukung maksimal 10 MB.',
            'catatan_pengusul.max' => 'Catatan pengusul maksimal 2000 karakter.',
        ];
    }
}
