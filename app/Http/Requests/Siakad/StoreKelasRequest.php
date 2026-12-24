<?php

namespace App\Http\Requests\Siakad;

use App\Models\Siakad\Kelas;
use App\Rules\MasterReferensiExists;
use App\Services\Siakad\KelasSumberService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;

class StoreKelasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('siakad.kelas.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'mata_kuliah_id' => 'required|exists:siakad_mata_kuliah,id',
            'tahun_akademik_id' => 'required|exists:siakad_tahun_akademik,id',
            'program_studi_id' => 'required|exists:siakad_program_studi,id',
            'ruangan_id' => 'nullable|exists:sinapra_ruangan,id',
            'dosen_id' => 'nullable|exists:siakad_dosen,id',
            'team_teaching_dosen_ids' => 'nullable|array',
            'team_teaching_dosen_ids.*' => 'exists:siakad_dosen,id',
            // Mengikuti indeks unik tabel (termasuk kelas yang sudah dihapus), agar dobel ditolak 422, bukan galat server.
            'kode_kelas' => ['required', 'string', 'max:20', Rule::unique('siakad_jadwal_kelas', 'kode_kelas')
                ->where('mata_kuliah_id', $this->input('mata_kuliah_id'))
                ->where('tahun_akademik_id', $this->input('tahun_akademik_id'))],
            'nama_kelas' => 'required|string|max:255',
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

    /** Mata kuliah dan rombel harus sesuai Distribusi Mengajar semester tersebut. */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $prodi = array_merge([(int) $this->input('program_studi_id')], $this->boolean('is_gabungan') ? (array) $this->input('gabungan_program_studi_ids', []) : []);
            $luar = app(KelasSumberService::class)->rombelDiLuarDistribusi(
                (int) $this->input('mata_kuliah_id'), (int) $this->input('tahun_akademik_id'), $prodi, $this->input('rombel_ids')
            );
            if ($luar) {
                $validator->errors()->add('rombel_ids', 'Rombel tidak ada pada Distribusi Mata Kuliah semester ini.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'hari.required' => 'Hari perkuliahan wajib dipilih.',
            'kode_kelas.unique' => 'Kelas dengan rombel ini sudah ada untuk mata kuliah dan semester tersebut.',
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'rombel_ids.required' => 'Rombel wajib dipilih.',
            'rombel_ids.min' => 'Rombel wajib dipilih.',
            'gabungan_program_studi_ids.*.exists' => 'Salah satu prodi gabungan tidak valid.',
        ];
    }
}
