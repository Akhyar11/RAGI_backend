<?php

namespace App\Http\Requests\Arsip;

use Illuminate\Foundation\Http\FormRequest;

class DisposisiSuratMasukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'disposisi_pegawai_id' => ['required', 'integer', 'exists:simpeg_pegawai,id'],
            'disposisi_catatan' => ['nullable', 'string', 'max:2000'],
            'nama_acara' => ['nullable', 'string', 'max:255'],
            'tanggal_acara' => ['nullable', 'date'],
            'jam_mulai_acara' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'jam_selesai_acara' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'lokasi_acara' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'disposisi_pegawai_id.required' => 'Silakan pilih 1 pegawai/dosen penerima disposisi.',
            'disposisi_pegawai_id.exists' => 'Pegawai penerima disposisi tidak ditemukan di SIMPEG.',
            'disposisi_catatan.max' => 'Catatan disposisi maksimal 2000 karakter.',
            'tanggal_acara.date' => 'Format tanggal acara tidak valid.',
            'jam_mulai_acara.regex' => 'Format jam mulai acara harus JJ:MM.',
            'jam_selesai_acara.regex' => 'Format jam selesai acara harus JJ:MM.',
        ];
    }
}
