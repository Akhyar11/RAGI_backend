<?php

namespace App\Http\Requests\Sinapra;

use Illuminate\Foundation\Http\FormRequest;

class AsetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (!$this->has('harga_perolehan') || $this->input('harga_perolehan') === null || $this->input('harga_perolehan') === '') {
            $this->merge(['harga_perolehan' => 0]);
        }
    }

    public function rules(): array
    {
        $aset = $this->route('aset');
        $asetId = $aset instanceof \App\Models\Aset ? $aset->id : $aset;

        return [
            'kategori_id' => 'required|exists:sinapra_kategori_aset,id',
            'ruangan_id' => 'nullable|exists:sinapra_ruangan,id',
            'program_studi_id' => 'nullable|exists:siakad_program_studi,id',
            'penanggung_jawab_pegawai_id' => 'nullable|exists:simpeg_pegawai,id',
            'kode_aset' => [
                'nullable',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('sinapra_aset', 'kode_aset')->ignore($asetId)->whereNull('deleted_at'),
            ],
            'nomor_urut' => 'nullable|integer|min:1',
            'mode' => 'nullable|string|in:satuan,bulk',
            'jumlah_barang' => 'nullable|integer|min:1|max:100',
            'jumlah' => 'nullable|integer|min:1|max:10000',
            'nama' => 'required|string|max:150',
            'merk' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'nomor_seri' => 'nullable|string|max:100',
            'tanggal_perolehan' => 'nullable|date',
            'tanggal_pengadaan' => 'nullable|date',
            'asal_pengadaan_id' => 'nullable|exists:sinapra_master_asal_pengadaan,id',
            'asal_pengadaan' => 'nullable|string|max:150',
            'vendor_id' => 'nullable|exists:sinapra_master_vendor,id',
            'harga_perolehan' => 'nullable|numeric|min:0',
            'nilai_buku' => 'nullable|numeric|min:0',
            'kondisi' => 'required|in:baik,rusak_ringan,rusak_berat',
            'status' => 'required|in:tersedia,dipinjam,maintenance,disetujui_diapkir,dihapuskan',
            'is_borrowable' => 'nullable|boolean',
            'is_lab_asset' => 'nullable|boolean',
            'spesifikasi' => 'nullable|string',
            'keterangan' => 'nullable|string',
        ];
    }
}
