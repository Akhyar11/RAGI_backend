<?php

namespace App\Http\Requests\Sippm;

use App\Models\Sippm\SippmPeriodeAkademik;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateSippmPeriodeAkademikRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['sippm.master.update', 'sippm.proposal.finalize']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tahun_akademik' => ['sometimes', 'required', 'string', 'max:20'],
            'semester' => ['sometimes', 'required', 'string', Rule::in(SippmPeriodeAkademik::SEMESTER_VALUES)],
            'nama_periode' => ['sometimes', 'nullable', 'string', 'max:150'],
            'tanggal_mulai' => ['sometimes', 'required', 'date'],
            'tanggal_selesai' => ['sometimes', 'required', 'date', 'after_or_equal:tanggal_mulai'],
            'is_active' => ['sometimes', 'boolean'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tahun_akademik.required' => 'Tahun akademik wajib dipilih.',
            'semester.in' => 'Jenis periode hanya boleh bernilai tahunan, ganjil, atau genap.',
            'tanggal_mulai.date' => 'Format tanggal mulai tidak valid.',
            'tanggal_selesai.date' => 'Format tanggal selesai tidak valid.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
        ];
    }
}
