<?php

namespace App\Http\Requests\Simpeg;

use App\Http\Requests\Simpeg\Concerns\ValidatesMasaBerlakuTerbit;
use App\Models\Simpeg\SertifikasiDosen;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSertifikasiDosenRequest extends FormRequest
{
    use ValidatesMasaBerlakuTerbit;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pegawai_id' => 'sometimes|required|exists:simpeg_pegawai,id',
            'jenis_sertifikasi_id' => 'sometimes|required|exists:simpeg_master_jenis_sertifikasi,id',
            'nama_sertifikat' => 'sometimes|required|string|max:255',
            'bidang_studi' => 'sometimes|required|string|max:150',
            'nomor_registrasi' => 'nullable|string|max:100',
            'nomor_sk' => 'nullable|string|max:100',
            'tahun_sertifikasi' => 'sometimes|required|integer|min:1970|max:' . (date('Y') + 1),
            'tanggal_terbit' => 'sometimes|required|date',
            'masa_berlaku' => 'sometimes|required|date',
            'penyelenggara' => 'sometimes|required|string|max:200',
            'tautan' => 'nullable|url|max:255',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $id = $this->route('id');
            $existing = $id ? SertifikasiDosen::find($id) : null;
            $this->validateMasaBerlakuAgainstTerbit(
                $validator,
                $existing?->tanggal_terbit?->format('Y-m-d'),
                $existing?->masa_berlaku?->format('Y-m-d')
            );
        });
    }

    public function messages(): array
    {
        return [
            'jenis_sertifikasi_id.exists' => 'Jenis sertifikasi tidak ditemukan di master data.',
            'tanggal_terbit.required' => 'Tanggal terbit wajib diisi.',
            'tanggal_terbit.date' => 'Format tanggal terbit tidak valid.',
            'masa_berlaku.required' => 'Masa berlaku hingga wajib diisi.',
            'masa_berlaku.date' => 'Format masa berlaku hingga tidak valid.',
            'file.max' => 'Ukuran berkas sertifikat maksimal 10MB.',
            'file.mimes' => 'Format berkas harus berupa PDF, JPG, JPEG, atau PNG.',
        ];
    }
}
