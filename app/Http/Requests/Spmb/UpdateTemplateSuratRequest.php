<?php

namespace App\Http\Requests\Spmb;

use App\Models\Arsip\RequestNomorSurat;
use Illuminate\Foundation\Http\FormRequest;
use App\Models\Simpeg\Pegawai;
use Illuminate\Validation\Rule;

class UpdateTemplateSuratRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.manage');
    }

    public function rules(): array
    {
        $template = $this->route('templateSurat');
        $id = is_object($template) ? $template->id : $template;
        $activeTemplate = filter_var($this->input('is_active', true), FILTER_VALIDATE_BOOLEAN);
        // Templat tanpa nomor SK tidak memakai Arsip, sehingga referensi Arsip tidak wajib.
        $memakaiArsip = filter_var($this->input('tampilkan_nomor_sk', true), FILTER_VALIDATE_BOOLEAN);
        $issuanceRequirement = ($activeTemplate && $memakaiArsip) ? 'required' : 'nullable';

        return [
            'kode' => [
                'required',
                'string',
                'max:50',
                Rule::unique('spmb_template_surat', 'kode')->ignore($id),
            ],
            'nama' => 'required|string|max:150',
            'jenis_surat' => 'required|string|max:50',
            'hasil' => 'nullable|string|in:diterima,ditolak',
            'label_keputusan' => 'nullable|string|max:150',
            'teks_pernyataan' => 'nullable|string',
            'teks_prodi' => 'nullable|string|max:255',
            'teks_penutup' => 'nullable|string',
            'judul_petunjuk' => 'nullable|string|max:150',
            'module_id' => [
                $issuanceRequirement,
                'integer',
                Rule::exists('core_modules', 'id')->where('code', RequestNomorSurat::MODULE_ORIGIN_SPMB),
            ],
            'klasifikasi_surat_id' => [
                $issuanceRequirement,
                'integer',
                Rule::exists('core_arsip_klasifikasi', 'id')->where('kategori', 'klasifikasi'),
            ],
            'unit_surat_id' => [
                $issuanceRequirement,
                'integer',
                Rule::exists('core_arsip_klasifikasi', 'id')->where('kategori', 'unit')->where('is_active', true),
            ],
            'jalur_masuk_id' => 'nullable|integer|exists:spmb_jalur_masuk,id',
            'gelombang_id' => 'nullable|integer|exists:spmb_gelombang_penerimaan,id',
            'is_active' => 'nullable|boolean',
            'tampilkan_nomor_sk' => 'nullable|boolean',
            'kop_nama_institusi' => 'nullable|string|max:255',
            'kop_nama_sub' => 'nullable|string|max:255',
            'kop_alamat_kontak' => 'nullable|string',
            'format_nomor_surat' => 'nullable|string|max:150',
            'judul_surat' => 'nullable|string|max:255',
            'teks_pembuka' => 'nullable|string',
            'teks_keputusan' => 'nullable|string',
            'petunjuk_daftar_ulang' => 'nullable|string',
            'kota_penetapan' => 'nullable|string|max:100',
            'nama_penandatangan' => 'nullable|string|max:255',
            'jabatan_penandatangan' => 'nullable|string|max:255',
            'nip_penandatangan' => 'nullable|string|max:100',
            'penandatangan_pegawai_id' => ['nullable', 'integer', Rule::exists('simpeg_pegawai', 'id')->where('status', Pegawai::STATUS_AKTIF)->whereNull('deleted_at')],
            'catatan_kaki' => 'nullable|string',
            'tanda_tangan_gambar' => [
                'bail',
                'nullable',
                'string',
                'max:300000',
                'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $biner = base64_decode(substr($value, strlen('data:image/png;base64,')), true);
                    $info = $biner === false ? false : @getimagesizefromstring($biner);
                    if ($info === false || ($info[2] ?? null) !== IMAGETYPE_PNG) {
                        $fail('Tanda tangan harus berupa gambar PNG yang valid.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'module_id.required' => 'Pilih modul pemohon untuk template yang aktif.',
            'module_id.exists' => 'Asal permohonan template SK harus menggunakan modul SPMB.',
            'klasifikasi_surat_id.required' => 'Pilih klasifikasi surat dari master Arsip.',
            'klasifikasi_surat_id.exists' => 'Klasifikasi surat harus berasal dari master klasifikasi Arsip.',
            'unit_surat_id.required' => 'Pilih unit penerbit dari master Arsip.',
            'unit_surat_id.exists' => 'Unit penerbit harus berasal dari master unit Arsip yang aktif.',
            'tanda_tangan_gambar.regex' => 'Tanda tangan harus berupa gambar PNG (data URI).',
            'tanda_tangan_gambar.max' => 'Gambar tanda tangan terlalu besar.',
            'penandatangan_pegawai_id.exists' => 'Penandatangan harus pegawai SIMPEG yang berstatus aktif.',
        ];
    }
}
