<?php

namespace App\Http\Requests\Simpeg;

use App\Http\Requests\Simpeg\Concerns\ValidatesMasaBerlakuTerbit;
use App\Models\Simpeg\RiwayatTes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateRiwayatTesRequest extends FormRequest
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
            'jenis_tes_id' => 'sometimes|required|exists:simpeg_master_jenis_tes,id',
            'nama_tes' => 'sometimes|required|string|max:200',
            'penyelenggara' => 'sometimes|required|string|max:200',
            'tahun' => 'sometimes|required|integer|min:1970|max:' . (date('Y') + 1),
            'skor' => 'sometimes|required|numeric|min:0',
            'tanggal_terbit' => 'sometimes|required|date',
            'masa_berlaku' => 'sometimes|required|date',
            'tautan' => 'nullable|url|max:255',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $id = $this->route('id');
            $existing = $id ? RiwayatTes::find($id) : null;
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
            'jenis_tes_id.exists' => 'Jenis tes tidak ditemukan di master data.',
            'tanggal_terbit.required' => 'Tanggal terbit wajib diisi.',
            'tanggal_terbit.date' => 'Format tanggal terbit tidak valid.',
            'masa_berlaku.required' => 'Masa berlaku hingga wajib diisi.',
            'masa_berlaku.date' => 'Format masa berlaku hingga tidak valid.',
            'file.max' => 'Ukuran berkas sertifikat tes maksimal 10MB.',
            'file.mimes' => 'Format berkas harus berupa PDF, JPG, JPEG, atau PNG.',
        ];
    }
}
