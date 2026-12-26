<?php

namespace App\Http\Requests\Sikeu;

use App\Services\Sikeu\PembayaranLoketService;
use Illuminate\Foundation\Http\FormRequest;

class DeletePembayaranLoketRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return PembayaranLoketService::canManageLoket($user)
            || PembayaranLoketService::hasAuditorOverride($user);
    }

    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
            'auditor_catatan' => ['nullable', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan penghapusan/pembatalan transaksi wajib diisi.',
            'alasan.min' => 'Alasan penghapusan minimal 5 karakter.',
            'auditor_catatan.min' => 'Catatan konfirmasi auditor minimal 5 karakter.',
        ];
    }
}
