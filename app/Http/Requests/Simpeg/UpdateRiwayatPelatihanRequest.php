<?php

namespace App\Http\Requests\Simpeg;

use App\Http\Requests\Simpeg\Concerns\ValidatesMasaBerlakuTerbit;
use App\Models\Simpeg\RiwayatPelatihan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateRiwayatPelatihanRequest extends FormRequest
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
            'nama_kegiatan' => 'sometimes|required|string|max:255',
            'jenis_pelatihan_id' => 'nullable|exists:simpeg_master_jenis_pelatihan,id',
            'peran_id' => 'sometimes|required|exists:simpeg_master_peran_pelatihan,id',
            'tingkat_id' => 'nullable|exists:simpeg_master_tingkat_kegiatan,id',
            'tanggal_mulai' => 'sometimes|required|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'tanggal_terbit' => 'sometimes|required|date',
            'masa_berlaku' => 'sometimes|required|date',
            'jumlah_jam' => 'nullable|integer|min:1',
            'penyelenggara' => 'sometimes|required|string|max:200',
            'tempat' => 'nullable|string|max:200',
            'nomor_sertifikat' => 'nullable|string|max:100',
            'tautan' => 'nullable|url|max:255',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $id = $this->route('id');
            $existing = $id ? RiwayatPelatihan::find($id) : null;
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
            'peran_id.exists' => 'Peran tidak ditemukan di master data.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'tanggal_terbit.required' => 'Tanggal terbit wajib diisi.',
            'tanggal_terbit.date' => 'Format tanggal terbit tidak valid.',
            'masa_berlaku.required' => 'Masa berlaku hingga wajib diisi.',
            'masa_berlaku.date' => 'Format masa berlaku hingga tidak valid.',
            'file.max' => 'Ukuran berkas sertifikat maksimal 10MB.',
            'file.mimes' => 'Format berkas harus berupa PDF, JPG, JPEG, atau PNG.',
        ];
    }
}
