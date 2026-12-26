<?php

namespace App\Http\Requests\Sikeu;

use App\Models\Sikeu\Pembayaran;
use App\Services\Sikeu\PembayaranLoketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideAuditorVoidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PembayaranLoketService::hasAuditorOverride($this->user());
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(Pembayaran::AUDITOR_DECISIONS)],
            'auditor_catatan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'decision.required' => 'Keputusan auditor (approve/reject) wajib dipilih.',
            'decision.in' => 'Keputusan auditor harus berupa approve atau reject.',
            'auditor_catatan.required' => 'Catatan konfirmasi Auditor Keuangan wajib diisi.',
            'auditor_catatan.min' => 'Catatan konfirmasi Auditor Keuangan minimal 5 karakter.',
        ];
    }
}
