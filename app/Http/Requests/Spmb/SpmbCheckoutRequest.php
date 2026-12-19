<?php

namespace App\Http\Requests\Spmb;

use App\Models\Sikeu\TagihanMahasiswa;
use Illuminate\Foundation\Http\FormRequest;

class SpmbCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $bill = TagihanMahasiswa::findOrFail($this->route('id'));
        $user = $this->user();

        return $bill->source_system === 'SPMB' && $user && ($bill->calonMahasiswa?->user_id === $user->id
            || $user->can('sikeu.paymentgateway.manage') || $user->can('sikeu.pembayaran.create'));
    }

    public function rules(): array
    {
        // `nominal` hanya berlaku untuk tagihan daftar ulang; kelayakannya divalidasi di SpmbCheckoutService.
        return ['amount' => 'prohibited', 'nominal' => 'nullable|numeric|min:1', 'payment_gateway_config_id' => 'prohibited'];
    }
}
