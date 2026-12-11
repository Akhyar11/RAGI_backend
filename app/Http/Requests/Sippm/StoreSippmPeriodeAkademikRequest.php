<?php

namespace App\Http\Requests\Sippm;

use App\Models\Sippm\SippmPeriodeAkademik;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreSippmPeriodeAkademikRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['sippm.master.create', 'sippm.proposal.finalize']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tahun_akademik' => ['required', 'string', 'max:20'],
            'semester' => ['required', 'string', Rule::in(SippmPeriodeAkademik::SEMESTER_VALUES)],
            'nama_periode' => ['nullable', 'string', 'max:150'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'is_active' => ['nullable', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tahun_akademik.required' => 'Tahun akademik wajib dipilih.',
            'semester.required' => 'Jenis periode/semester wajib dipilih.',
            'semester.in' => 'Jenis periode hanya boleh bernilai tahunan, ganjil, atau genap.',
            'tanggal_mulai.required' => 'Tanggal mulai periode wajib diisi.',
            'tanggal_mulai.date' => 'Format tanggal mulai tidak valid.',
            'tanggal_selesai.required' => 'Tanggal selesai periode wajib diisi.',
            'tanggal_selesai.date' => 'Format tanggal selesai tidak valid.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
        ];
    }
}
