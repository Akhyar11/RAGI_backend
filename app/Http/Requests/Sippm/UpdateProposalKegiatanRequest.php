<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProposalKegiatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sippm.proposal.update');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('periode_hibah_id') && ! $this->has('periode_id')) {
            $merge['periode_id'] = $this->input('periode_hibah_id');
        }
        if ($this->has('skema_kegiatan_id') && ! $this->has('skema_id')) {
            $merge['skema_id'] = $this->input('skema_kegiatan_id');
        }
        if ($this->has('dana_diusulkan') && ! $this->has('anggaran_diajukan')) {
            $merge['anggaran_diajukan'] = $this->input('dana_diusulkan');
        }
        if ($this->has('dana_disetujui') && ! $this->has('anggaran_disetujui')) {
            $merge['anggaran_disetujui'] = $this->input('dana_disetujui');
        }

        foreach (['anggota', 'mitra', 'target_luaran', 'sumber_dana', 'mata_kuliah_integrasi', 'sdg_goals'] as $arrayKey) {
            $val = $this->input($arrayKey);
            if (is_string($val)) {
                $decoded = json_decode($val, true);
                if (is_array($decoded)) {
                    $merge[$arrayKey] = $decoded;
                }
            }
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'periode_id' => ['sometimes', 'integer', 'exists:sippm_periode_hibah,id'],
            'jenis_kegiatan' => ['sometimes', 'in:penelitian,pengabdian'],
            'skema_id' => ['nullable', 'integer', 'exists:sippm_skema_kegiatan,id'],
            'ketua_pegawai_id' => ['sometimes', 'integer', 'exists:simpeg_pegawai,id'],
            'program_studi_id' => ['nullable', 'integer', 'exists:siakad_program_studi,id'],
            'mitra_kerjasama_id' => ['nullable', 'integer'],
            'mata_kuliah_id' => ['nullable', 'integer'],
            'judul' => ['sometimes', 'string', 'min:5'],
            'abstrak' => ['sometimes', 'string', 'min:20'],
            'rumpun_ilmu' => ['nullable', 'string', 'max:150'],
            'kelompok_ilmu' => ['nullable', 'in:sains,soshum'],
            'sdg_goals' => ['nullable', 'array'],
            'sdg_goals.*' => ['integer', 'min:1', 'max:17'],
            'target_tkt' => ['nullable', 'integer', 'min:1', 'max:9'],
            'anggaran_diajukan' => ['sometimes', 'numeric', 'min:0'],
            'anggaran_disetujui' => ['nullable', 'numeric', 'min:0'],
            'tgl_mulai' => ['nullable', 'date'],
            'tgl_selesai' => ['nullable', 'date', 'after_or_equal:tgl_mulai'],
            'tempat_pengabdian' => ['nullable', 'string', 'max:255'],
            'alamat_pengabdian' => ['nullable', 'string'],
            'provinsi' => ['nullable', 'string', 'max:120'],
            'kabupaten_kota' => ['nullable', 'string', 'max:120'],
            'kecamatan' => ['nullable', 'string', 'max:120'],
            'kelurahan_desa' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:50'],
            'file_proposal' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

            'anggota' => ['nullable', 'array'],
            'anggota.*.jenis_tim' => ['required', 'string', 'in:dosen,tendik,mahasiswa,alumni,dosen_eksternal,eksternal'],
            'anggota.*.pegawai_id' => ['nullable', 'integer', 'exists:simpeg_pegawai,id'],
            'anggota.*.mahasiswa_id' => ['nullable', 'integer'],
            'anggota.*.nim_mahasiswa' => ['nullable', 'string', 'max:50'],
            'anggota.*.nama_mahasiswa' => ['nullable', 'string', 'max:255'],
            'anggota.*.program_studi_id' => ['nullable', 'integer'],
            'anggota.*.mata_kuliah_id' => ['nullable', 'integer'],
            'anggota.*.nama_eksternal' => ['nullable', 'string', 'max:255'],
            'anggota.*.instansi_eksternal' => ['nullable', 'string', 'max:255'],
            'anggota.*.nidn_eksternal' => ['nullable', 'string', 'max:50'],
            'anggota.*.nik_eksternal' => ['nullable', 'string', 'max:50'],
            'anggota.*.alamat_eksternal' => ['nullable', 'string'],
            'anggota.*.email_eksternal' => ['nullable', 'email', 'max:150'],
            'anggota.*.telepon_eksternal' => ['nullable', 'string', 'max:30'],
            'anggota.*.whatsapp_eksternal' => ['nullable', 'string', 'max:30'],
            'anggota.*.file_ktm_path' => ['nullable', 'string', 'max:255'],
            'anggota.*.peran_dalam_tim' => ['nullable', 'string', 'max:100'],
            'anggota.*.tugas_kegiatan' => ['nullable', 'string'],
            'anggota_ktm_files.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],

            'mitra' => ['nullable', 'array'],
            'mitra.*.tipe_mitra_id' => ['required', 'integer', 'exists:sippm_master_tipe_mitra,id'],
            'mitra.*.jenis_mitra_id' => ['required', 'integer', 'exists:sippm_master_jenis_mitra,id'],
            'mitra.*.nama_mitra' => ['required', 'string', 'max:255'],
            'mitra.*.nama_pimpinan' => ['nullable', 'string', 'max:255'],
            'mitra.*.jabatan_pimpinan' => ['nullable', 'string', 'max:150'],
            'mitra.*.alamat_mitra' => ['nullable', 'string'],
            'mitra.*.jarak_mitra_pt' => ['nullable', 'numeric', 'min:0'],
            'mitra.*.kontribusi_pendanaan' => ['nullable', 'string', 'max:255'],
            'mitra.*.bidang_masalah' => ['nullable', 'string'],
            'mitra.*.file_surat_permintaan_path' => ['nullable', 'string', 'max:255'],
            'mitra.*.file_surat_pernyataan_path' => ['nullable', 'string', 'max:255'],
            'mitra_surat_permintaan_files.*' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120'],
            'mitra_surat_pernyataan_files.*' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120'],

            'target_luaran' => ['nullable', 'array'],
            'target_luaran.*.kategori_luaran_id' => ['required', 'integer', 'exists:sippm_master_kategori_luaran,id'],
            'target_luaran.*.jenis_luaran_id' => ['nullable', 'integer', 'exists:sippm_master_jenis_luaran,id'],
            'target_luaran.*.deskripsi' => ['required', 'string'],

            'sumber_dana' => ['nullable', 'array'],
            'sumber_dana.*.sumber_dana_id' => ['required', 'integer', 'exists:sippm_master_sumber_dana,id'],
            'sumber_dana.*.jumlah' => ['required', 'numeric', 'min:0'],
            'sumber_dana.*.keterangan' => ['nullable', 'string', 'max:255'],

            'mata_kuliah_integrasi' => ['nullable', 'array'],
            'mata_kuliah_integrasi.*.mata_kuliah_id' => ['nullable', 'integer'],
            'mata_kuliah_integrasi.*.program_studi_id' => ['nullable', 'integer'],
            'mata_kuliah_integrasi.*.kode_mata_kuliah' => ['nullable', 'string', 'max:50'],
            'mata_kuliah_integrasi.*.nama_mata_kuliah' => ['nullable', 'string', 'max:255'],
            'mata_kuliah_integrasi.*.deskripsi' => ['nullable', 'string'],
        ];
    }
}
