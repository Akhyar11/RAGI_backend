<?php

namespace App\Http\Requests\Siakad;

use App\Models\Siakad\Kelas;
use App\Rules\MasterReferensiExists;
use App\Services\Siakad\KelasSumberService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;

class UpdateKelasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('siakad.kelas.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'nama_kelas' => 'required|string|max:255',
            'ruangan_id' => 'nullable|exists:sinapra_ruangan,id',
            'dosen_id' => 'nullable|exists:siakad_dosen,id',
            'team_teaching_dosen_ids' => 'nullable|array',
            'team_teaching_dosen_ids.*' => 'exists:siakad_dosen,id',
            'kapasitas' => 'required|integer|min:1',
            'kuota_krs' => 'required|integer|min:1',
            'hari' => ['required', 'string', new MasterReferensiExists('hari_kuliah')],
            'jam_mulai' => 'required|string',
            'jam_selesai' => 'required|string|after:jam_mulai',
            'is_gabungan' => 'nullable|boolean',
            'gabungan_program_studi_ids' => 'nullable|array',
            'gabungan_program_studi_ids.*' => 'exists:siakad_program_studi,id',
            'parent_kelas_id' => 'nullable|exists:siakad_jadwal_kelas,id',
            'tipe_sesi' => ['nullable', Rule::in(Kelas::TIPE_SESI)],
            'rombel_ids' => 'required|array|min:1',
            'rombel_ids.*' => 'exists:siakad_master_kelas,id',
        ];
    }

    /** Rombel yang baru ditambahkan harus sesuai Distribusi Mengajar; rombel lama tetap boleh disimpan. */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $kelas = Kelas::with(['rombels', 'programStudis'])->find($this->route('id'));
            if ($validator->errors()->isNotEmpty() || ! $kelas) {
                return;
            }
            $baru = array_diff(array_map('intval', $this->input('rombel_ids')), $kelas->rombels->modelKeys());
            $gabungan = $this->boolean('is_gabungan', (bool) $kelas->is_gabungan)
                ? (array) $this->input('gabungan_program_studi_ids', $kelas->programStudis->modelKeys())
                : [];
            if ($baru && app(KelasSumberService::class)->rombelDiLuarDistribusi(
                (int) $kelas->mata_kuliah_id, (int) $kelas->tahun_akademik_id, array_merge([(int) $kelas->program_studi_id], $gabungan), $baru
            )) {
                $validator->errors()->add('rombel_ids', 'Rombel tidak ada pada Distribusi Mata Kuliah semester ini.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'hari.required' => 'Hari perkuliahan wajib dipilih.',
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'rombel_ids.required' => 'Rombel wajib dipilih.',
            'rombel_ids.min' => 'Rombel wajib dipilih.',
        ];
    }
}
