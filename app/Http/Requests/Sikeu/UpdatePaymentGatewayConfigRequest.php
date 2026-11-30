<?php

namespace App\Http\Requests\Sikeu;

use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\TagihanMahasiswa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePaymentGatewayConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sikeu.paymentgateway.manage');
    }

    /**
     * Aturan validasi dibedakan per gateway:
     * - bsn_h2h: koneksi bridge H2H BTN Syariah (URL API + lokasi server + DB bridge).
     * - lainnya (xendit/duitku): kredensial API seperti sebelumnya.
     */
    public function rules(): array
    {
        $gateway = strtolower((string) $this->route('gatewayName'));

        $base = [
            'environment' => 'required|in:sandbox,production',
            'is_active' => 'required|boolean',
            'is_default' => 'nullable|boolean',
        ];

        if ($gateway === 'bsn_h2h') {
            return $base + [
                'base_url' => 'required|url|max:255',
                'server_location' => 'nullable|string|max:255',
                'api_key' => 'nullable|string',
                'public_key' => 'nullable|string',
                'webhook_token' => 'nullable|string',
                'db_host' => 'nullable|string|max:100',
                'db_port' => 'nullable|integer|min:1|max:65535',
                'db_name' => 'nullable|string|max:100',
                'db_username' => 'nullable|string|max:100',
                'db_password' => 'nullable|string',
                'auto_disbursement_enabled' => 'nullable|boolean',
                'account_validation_enabled' => 'nullable|boolean',
                'max_disbursement_limit' => 'nullable|numeric|min:0',
                'va_fee' => 'nullable|numeric|min:0',
                'vat_percent' => 'nullable|numeric|min:0|max:100',
                'charge_fee_to_payer' => 'nullable|boolean',
            ];
        }

        return $base + [
            'api_key' => 'required|string',
            'public_key' => 'nullable|string',
            'webhook_token' => 'nullable|string',
            'auto_disbursement_enabled' => 'nullable|boolean',
            'account_validation_enabled' => 'nullable|boolean',
            'max_disbursement_limit' => 'nullable|numeric|min:0',
            'va_fee' => 'nullable|numeric|min:0',
            'vat_percent' => 'nullable|numeric|min:0|max:100',
            'charge_fee_to_payer' => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'base_url.required' => 'URL API bridge H2H wajib diisi.',
            'base_url.url' => 'URL API bridge H2H tidak valid (contoh: http://192.168.1.10:3002).',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->boolean('is_default') && ! $this->boolean('is_active')) {
                $validator->errors()->add('is_default', 'Kanal default harus dalam keadaan aktif.');
            }
            $gateway = PaymentGatewayConfig::where('gateway_name', $this->route('gatewayName'))->first();
            if ($gateway && $gateway->environment !== $this->input('environment')
                && TagihanMahasiswa::where('payment_gateway_config_id', $gateway->id)->where('status', '!=', 'lunas')->exists()) {
                $validator->errors()->add('environment', 'Lingkungan pembayaran tidak dapat diubah selama ada tagihan kanal ini yang belum lunas.');
            }
        }];
    }
}
