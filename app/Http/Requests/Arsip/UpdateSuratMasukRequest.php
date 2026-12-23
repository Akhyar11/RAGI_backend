<?php

namespace App\Http\Requests\Arsip;

use App\Models\Arsip\SuratMasuk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSuratMasukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nomor_surat_asal' => ['sometimes', 'required', 'string', 'max:150'],
            'asal_surat' => ['sometimes', 'required', 'string', 'max:200'],
            'tanggal_surat' => ['sometimes', 'required', 'date'],
            'tanggal_terima' => ['sometimes', 'required', 'date'],
            'perihal' => ['sometimes', 'required', 'string', 'max:255'],
            'nama_acara' => ['nullable', 'string', 'max:255'],
            'tanggal_acara' => ['nullable', 'date'],
            'jam_mulai_acara' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'jam_selesai_acara' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'lokasi_acara' => ['nullable', 'string', 'max:255'],
            'sifat_surat' => ['nullable', 'string', Rule::in(SuratMasuk::SIFAT_VALUES)],
            'isi_ringkas' => ['nullable', 'string'],
            'disposisi_pegawai_id' => ['nullable', 'integer', 'exists:simpeg_pegawai,id'],
            'disposisi_catatan' => ['nullable', 'string'],
            'disposisi_catatan_lain' => ['nullable', 'string', 'max:2000'],
            'file_surat' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'nomor_surat_asal.required' => 'Nomor surat asli dari pengirim wajib diisi.',
            'asal_surat.required' => 'Asal instansi/pengirim surat wajib diisi.',
            'tanggal_surat.required' => 'Tanggal surat wajib diisi.',
            'tanggal_terima.required' => 'Tanggal terima surat wajib diisi.',
            'perihal.required' => 'Perihal surat wajib diisi.',
            'sifat_surat.in' => 'Sifat surat harus berupa biasa, rutin, penting, segera, atau rahasia.',
            'disposisi_pegawai_id.exists' => 'Pegawai penerima disposisi tidak ditemukan di SIMPEG.',
            'file_surat.mimes' => 'Format berkas scan surat harus berupa PDF, JPG, JPEG, atau PNG.',
            'file_surat.max' => 'Ukuran berkas scan surat maksimal 10 MB.',
        ];
    }
}
