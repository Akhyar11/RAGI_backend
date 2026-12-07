<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Spmb\CbtUjian;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCbtUjianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'kode_ujian' => ['nullable', 'string', 'max:60', 'unique:spmb_cbt_ujian,kode_ujian'],
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'gelombang_id' => ['nullable', 'integer', 'exists:spmb_gelombang_penerimaan,id'],
            'jalur_masuk_id' => ['nullable', 'integer', 'exists:spmb_jalur_masuk,id'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'dibuka_at' => ['nullable', 'date'],
            'ditutup_at' => ['nullable', 'date', 'after:dibuka_at'],
            'durasi_menit' => ['required', 'integer', 'min:5', 'max:600'],
            'maks_percobaan' => ['nullable', 'integer', 'min:1', 'max:10'],
            'acak_soal' => ['nullable', 'boolean'],
            'acak_opsi' => ['nullable', 'boolean'],
            'tampilkan_hasil_ke_peserta' => ['nullable', 'boolean'],
            'mode_peserta' => ['required', 'string', Rule::in(CbtUjian::MODE_PESERTA)],
            'syarat_status_pendaftaran' => ['nullable', 'string', Rule::in(PendaftaranCalonMhs::STATUSES)],
            'wajib_lunas_pendaftaran' => ['nullable', 'boolean'],
            'nilai_ambang_lulus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'nilai_ambang_beasiswa' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(CbtUjian::STATUSES)],
        ];
    }

    public function messages(): array
    {
        return [
            'judul.required' => 'Judul ujian CBT wajib diisi.',
            'ditutup_at.after' => 'Waktu penutupan harus setelah waktu pembukaan.',
            'durasi_menit.required' => 'Durasi pengerjaan wajib diisi.',
            'durasi_menit.min' => 'Durasi minimal 5 menit.',
            'mode_peserta.required' => 'Mode target peserta wajib dipilih.',
        ];
    }
}
