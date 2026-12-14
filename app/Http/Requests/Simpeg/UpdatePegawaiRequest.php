<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePegawaiRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $pegawaiId = $this->route('id') ?? $this->route('pegawai');
        $pegawai = \App\Models\Simpeg\Pegawai::find($pegawaiId);

        $user = $this->user();
        if (!$user) {
            return false;
        }

        $isManager = $user->isAdmin() || $user->hasPermission('simpeg.pegawai.update') || $user->hasPermission('simpeg.pegawai.manage');

        // Jika bukan pengelola kepegawaian, hanya izinkan jika mengedit datanya sendiri
        if (!$isManager) {
            if (!$pegawai || $pegawai->user_id !== $user->id) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $id = $this->route('id') ?? $this->route('pegawai');
        $user = $this->user();
        $isManager = $user && ($user->isAdmin() || $user->hasPermission('simpeg.pegawai.update') || $user->hasPermission('simpeg.pegawai.manage'));

        // Jika bukan manajer / admin SDM, batasi pada data mandiri (termasuk nama kapital, gelar, & tanggal masuk)
        if (!$isManager) {
            return [
                'nama_lengkap' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:255',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (is_string($value) && $value !== mb_strtoupper($value, 'UTF-8')) {
                            $fail('Nama lengkap harus menggunakan huruf KAPITAL semua.');
                        }
                    },
                ],
                'gelar_depan' => 'nullable|string|max:50',
                'gelar_belakang' => 'nullable|string|max:50',
                'tanggal_masuk' => 'nullable|date',
                'telepon' => 'nullable|string|max:30',
                'alamat' => 'nullable|string',
                'nama_bank' => 'nullable|string|max:50',
                'bank_nama' => 'nullable|string|max:50',
                'nomor_rekening' => 'nullable|string|max:50',
                'nama_rekening' => 'nullable|string|max:100',
                'tempat_lahir' => 'nullable|string|max:100',
                'tanggal_lahir' => 'nullable|date',
                'jenis_kelamin' => 'sometimes|string|max:10',
                'agama' => 'nullable|string|max:50',
                'program_studi_id' => 'nullable|integer|exists:siakad_program_studi,id',
            ];
        }

        return [
            'user_id' => 'nullable|exists:core_users,id|unique:simpeg_pegawai,user_id,' . $id,
            'unit_kerja_id' => 'nullable|exists:simpeg_unit_kerja,id',
            'program_studi_id' => 'nullable|integer|exists:siakad_program_studi,id',
            'jabatan_fungsional_id' => 'nullable|exists:simpeg_jabatan_fungsional_akademik,id',
            'nip' => 'nullable|string|unique:simpeg_pegawai,nip,' . $id,
            'nidn' => 'nullable|string|unique:simpeg_pegawai,nidn,' . $id,
            'nuptk' => 'nullable|string|unique:simpeg_pegawai,nuptk,' . $id,
            'sister_id_sdm' => 'nullable|string|max:64|unique:simpeg_pegawai,sister_id_sdm,' . $id,
            'nik' => 'nullable|string|unique:simpeg_pegawai,nik,' . $id,
            'nama_lengkap' => 'sometimes|string|max:255',
            'gelar_depan' => 'nullable|string|max:50',
            'gelar_belakang' => 'nullable|string|max:50',
            'tanggal_lahir' => 'nullable|date',
            'tempat_lahir' => 'nullable|string|max:100',
            'jenis_kelamin' => 'sometimes|string|max:10',
            'agama' => 'nullable|string|max:50',
            'role_ids' => 'sometimes|array',
            'role_ids.*' => 'exists:core_roles,id',
            'jenis_pegawai' => 'nullable|string',
            'status_kepegawaian' => 'sometimes|string|max:50',
            'tanggal_masuk' => 'nullable|date',
            'status' => 'sometimes|string|max:50',
            'telepon' => 'nullable|string|max:30',
            'nama_bank' => 'nullable|string|max:50',
            'bank_nama' => 'nullable|string|max:50',
            'nomor_rekening' => 'nullable|string|max:50',
            'nama_rekening' => 'nullable|string|max:100',
            'alamat' => 'nullable|string',
            'shift_template_id' => 'nullable|exists:simpeg_shift_templates,id',
            'office_location_id' => 'nullable|exists:simpeg_office_locations,id',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'nip' => 'NIP',
            'nidn' => 'NIDN',
            'nuptk' => 'NUPTK',
            'nama_lengkap' => 'Nama Lengkap',
            'program_studi_id' => 'Program Studi (Homebase)',
            'jabatan_fungsional_id' => 'Jabatan Fungsional Akademik',
            'shift_template_id' => 'Shift Kerja (Jadwal Presensi)',
        ];
    }
}
