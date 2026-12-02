<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePelaporanSuratTugasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->hasPermission('simpeg.surat_tugas.create')
            || $user->hasPermission('simpeg.surat_tugas.manage')
            || $user->isAdmin();
    }

    public function rules(): array
    {
        return [
            'pegawai_id' => 'required|exists:simpeg_pegawai,id',
            'kategori_kegiatan_id' => 'required|exists:simpeg_master_kategori_kegiatan_tugas,id',
            'nomor_surat' => 'required|string|max:100',
            'nama_kegiatan' => 'required|string|max:255',
            'penyelenggara' => 'nullable|string|max:255',
            'lokasi_tujuan' => 'required|string|max:255',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'laporan_kegiatan' => 'required|string|min:10',
            'keterangan' => 'nullable|string|max:1000',
            'file_surat_tugas' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'file_lpj' => 'required|file|mimes:pdf|max:10240',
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
            'pegawai_id.required' => 'Pelapor / penanggung jawab wajib ditentukan.',
            'pegawai_id.exists' => 'Data pegawai pelapor tidak valid.',
            'kategori_kegiatan_id.required' => 'Kategori kegiatan wajib dipilih.',
            'kategori_kegiatan_id.exists' => 'Kategori kegiatan tidak ditemukan di master data.',
            'nomor_surat.required' => 'Nomor surat tugas wajib diisi.',
            'nama_kegiatan.required' => 'Nama kegiatan wajib diisi.',
            'lokasi_tujuan.required' => 'Lokasi pelaksanaan kegiatan wajib diisi.',
            'tanggal_mulai.required' => 'Tanggal mulai kegiatan wajib diisi.',
            'tanggal_selesai.required' => 'Tanggal selesai kegiatan wajib diisi.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'laporan_kegiatan.required' => 'Ringkasan laporan kegiatan wajib diisi.',
            'laporan_kegiatan.min' => 'Ringkasan laporan kegiatan minimal 10 karakter.',
            'file_surat_tugas.mimes' => 'Scan surat tugas harus berformat PDF, JPG, JPEG, atau PNG.',
            'file_surat_tugas.max' => 'Ukuran berkas scan surat tugas maksimal 10MB.',
            'file_lpj.required' => 'Berkas laporan pertanggungjawaban (LPJ) wajib diunggah.',
            'file_lpj.mimes' => 'Berkas LPJ wajib berformat PDF.',
            'file_lpj.max' => 'Ukuran berkas LPJ maksimal 10MB.',
            'anggota.*.pegawai_id.distinct' => 'Anggota tim tidak boleh dipilih lebih dari satu kali.',
            'anggota.*.pegawai_id.exists' => 'Data pegawai anggota tim tidak valid.',
        ];
    }
}
