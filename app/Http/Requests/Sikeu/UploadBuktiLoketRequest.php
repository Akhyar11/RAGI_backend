<?php

namespace App\Http\Requests\Sikeu;

use App\Services\Sikeu\PembayaranLoketService;
use Illuminate\Foundation\Http\FormRequest;

class UploadBuktiLoketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PembayaranLoketService::canManageLoket($this->user());
    }

    public function rules(): array
    {
        return [
            'bukti_transfer' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'bukti_transfer.required' => 'Berkas bukti transfer bank wajib diunggah.',
            'bukti_transfer.mimes' => 'Format bukti transfer harus berupa PDF, JPG, JPEG, atau PNG.',
            'bukti_transfer.max' => 'Ukuran berkas bukti transfer maksimal 5 MB.',
        ];
    }
}
