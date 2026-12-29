<?php

namespace App\Http\Requests\Sikeu;

use App\Services\Sikeu\PembayaranLoketService;
use Illuminate\Foundation\Http\FormRequest;

class BatchDeletePembayaranLoketRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer', 'distinct', 'exists:sikeu_pembayaran,id'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
            'auditor_catatan' => ['nullable', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => 'Pilih minimal 1 transaksi pembayaran loket.',
            'ids.max' => 'Maksimal 50 transaksi pembayaran loket dapat dibatalkan sekaligus.',
            'alasan.required' => 'Alasan penghapusan/pembatalan transaksi wajib diisi.',
            'alasan.min' => 'Alasan penghapusan minimal 5 karakter.',
            'auditor_catatan.min' => 'Catatan konfirmasi auditor minimal 5 karakter.',
        ];
    }
}
