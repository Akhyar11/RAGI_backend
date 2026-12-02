<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePelaporanSuratTugasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->hasPermission('simpeg.surat_tugas.update')
            || $user->hasPermission('simpeg.surat_tugas.manage')
            || $user->isAdmin();
    }

    public function rules(): array
    {
        return [
            'pegawai_id' => 'sometimes|required|exists:simpeg_pegawai,id',
            'kategori_kegiatan_id' => 'sometimes|required|exists:simpeg_master_kategori_kegiatan_tugas,id',
            'nomor_surat' => 'sometimes|required|string|max:100',
            'nama_kegiatan' => 'sometimes|required|string|max:255',
            'penyelenggara' => 'nullable|string|max:255',
            'lokasi_tujuan' => 'sometimes|required|string|max:255',
            'tanggal_mulai' => 'sometimes|required|date',
            'tanggal_selesai' => 'sometimes|required|date|after_or_equal:tanggal_mulai',
            'laporan_kegiatan' => 'sometimes|required|string|min:10',
            'keterangan' => 'nullable|string|max:1000',
            'file_surat_tugas' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'file_lpj' => 'nullable|file|mimes:pdf|max:10240',
            'anggota' => 'nullable|array',
            'anggota.*.pegawai_id' => 'required_with:anggota|exists:simpeg_pegawai,id|distinct',
            'anggota.*.peran' => 'nullable|string|max:100',
            'anggota.*.keterangan' => 'nullable|string|max:255',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $ketuaId = (int) $this->input('pegawai_id');
            $anggota = $this->input('anggota', []);

            if (is_array($anggota) && $ketuaId > 0) {
                foreach ($anggota as $idx => $item) {
                    if ((int) ($item['pegawai_id'] ?? 0) === $ketuaId) {
                        $validator->errors()->add("anggota.{$idx}.pegawai_id", 'Pelapor utama tidak perlu dimasukkan lagi sebagai anggota tim.');
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'kategori_kegiatan_id.exists' => 'Kategori kegiatan tidak ditemukan di master data.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'laporan_kegiatan.min' => 'Ringkasan laporan kegiatan minimal 10 karakter.',
            'file_surat_tugas.mimes' => 'Scan surat tugas harus berformat PDF, JPG, JPEG, atau PNG.',
            'file_surat_tugas.max' => 'Ukuran berkas scan surat tugas maksimal 10MB.',
            'file_lpj.mimes' => 'Berkas LPJ wajib berformat PDF.',
            'file_lpj.max' => 'Ukuran berkas LPJ maksimal 10MB.',
            'anggota.*.pegawai_id.distinct' => 'Anggota tim tidak boleh dipilih lebih dari satu kali.',
            'anggota.*.pegawai_id.exists' => 'Data pegawai anggota tim tidak valid.',
        ];
    }
}
