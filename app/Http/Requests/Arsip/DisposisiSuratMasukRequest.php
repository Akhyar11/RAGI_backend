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
            'disposisi_pegawai_ids' => ['required_without:disposisi_pegawai_id', 'array', 'min:1'],
            'disposisi_pegawai_ids.*' => ['integer', 'distinct', 'exists:simpeg_pegawai,id'],
            'disposisi_pegawai_id' => ['nullable', 'required_without:disposisi_pegawai_ids', 'integer', 'exists:simpeg_pegawai,id'],
            'disposisi_catatan' => ['nullable', 'string', 'max:2000'],
            'disposisi_catatan_lain' => ['nullable', 'string', 'max:2000'],
            'disposisi_ttd_signature' => ['nullable', 'string', 'max:3000000', 'regex:/^data:image\/(png|jpeg|jpg);base64,[A-Za-z0-9+\/=]+$/'],
            'disposisi_ttd_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
            'clear_disposisi_ttd' => ['nullable', 'boolean'],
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
            'disposisi_pegawai_ids.required_without' => 'Silakan pilih minimal 1 pegawai/dosen penerima disposisi.',
            'disposisi_pegawai_ids.min' => 'Silakan pilih minimal 1 pegawai/dosen penerima disposisi.',
            'disposisi_pegawai_ids.*.exists' => 'Pegawai penerima disposisi tidak ditemukan di SIMPEG.',
            'disposisi_pegawai_id.required_without' => 'Silakan pilih minimal 1 pegawai/dosen penerima disposisi.',
            'disposisi_pegawai_id.exists' => 'Pegawai penerima disposisi tidak ditemukan di SIMPEG.',
            'disposisi_catatan.max' => 'Catatan disposisi maksimal 2000 karakter.',
            'disposisi_catatan_lain.max' => 'Catatan lain maksimal 2000 karakter.',
            'disposisi_ttd_signature.regex' => 'Format tanda tangan digital tidak valid (harus PNG/JPG base64).',
            'disposisi_ttd_signature.max' => 'Ukuran data tanda tangan terlalu besar.',
            'disposisi_ttd_file.mimes' => 'File tanda tangan harus berformat PNG, JPG, atau JPEG.',
            'disposisi_ttd_file.max' => 'Ukuran file tanda tangan maksimal 2 MB.',
            'tanggal_acara.date' => 'Format tanggal acara tidak valid.',
            'jam_mulai_acara.regex' => 'Format jam mulai acara harus JJ:MM.',
            'jam_selesai_acara.regex' => 'Format jam selesai acara harus JJ:MM.',
        ];
    }
}
