<?php

namespace App\Http\Requests\Sikeu;

use App\Models\Sikeu\H2hRequestLog;
use App\Models\Sikeu\PaymentGatewayConfig;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

class H2hBankRequest extends FormRequest
{
    private string $authorizationFailureCode = '30';

    public function authorize(): bool
    {
        $action = strtolower((string) $this->input('action'));
        if ($this->input('kodeBank') !== \App\Services\Sikeu\H2hBankService::API_BANK || ! in_array($action, ['inquiry', 'payment', 'reversal'], true)) {
            return true;
        }

        $checksumFields = ['nomorPembayaran', 'tanggalTransaksi', 'checksum'];
        if ($action !== 'inquiry') {
            $checksumFields[] = 'totalNominal';
            $checksumFields[] = 'nomorJurnalPembukuan';
        }
        foreach ($checksumFields as $field) {
            $value = $this->input($field);
            if (! is_scalar($value) || (string) $value === '') {
                return true;
            }
        }

        $secret = $this->resolveSecretKey();
        if ($secret === null) {
            $this->authorizationFailureCode = '91';

            return false;
        }

        $nomorPembayaran = (string) $this->input('nomorPembayaran');
        $tanggalTransaksi = (string) $this->input('tanggalTransaksi');
        $expectedChecksum = $action === 'inquiry'
            ? sha1($nomorPembayaran.$secret.$tanggalTransaksi)
            : sha1(
                $nomorPembayaran
                .$secret
                .$tanggalTransaksi
                .(string) $this->input('totalNominal')
                .(string) $this->input('nomorJurnalPembukuan')
            );

        if (! hash_equals($expectedChecksum, (string) $this->input('checksum'))) {
            Log::warning('H2H BTNS checksum invalid', [
                'action' => $action,
                'id_transaksi' => $this->input('idTransaksi'),
            ]);

            return false;
        }

        return true;
    }

    protected function failedAuthorization(): void
    {
        $message = $this->authorizationFailureCode === '91'
            ? 'Secret key BTN Syariah belum dikonfigurasi'
            : 'Checksum invalid';
        $status = $this->authorizationFailureCode === '91' ? 500 : 400;
        $responseBody = [
            'status' => 'error',
            'message' => $message,
            'rc' => $this->authorizationFailureCode,
            'msg' => $message,
        ];

        Log::warning('H2H BTNS authorization failed', [
            'action' => $this->input('action'),
            'nomor_pembayaran' => $this->input('nomorPembayaran'),
            'id_transaksi' => $this->input('idTransaksi'),
            'rc' => $this->authorizationFailureCode,
            'ip' => $this->ip(),
        ]);
        H2hRequestLog::recordFromHttp($this, $responseBody, $status, H2hRequestLog::OUTCOME_AUTH_ERROR);

        throw new HttpResponseException(response()->json($responseBody, $status));
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('kodeChannel') && is_scalar($this->input('kodeChannel'))) {
            $updates['kodeChannel'] = trim((string) $this->input('kodeChannel'));
        }

        if (! $this->filled('tanggalTransaksiAsal')) {
            foreach ($this->all() as $key => $value) {
                if (is_string($key) && strcasecmp($key, 'tanggalTransaksiAsal') === 0 && is_scalar($value) && trim((string) $value) !== '') {
                    $updates['tanggalTransaksiAsal'] = trim((string) $value);
                    break;
                }
            }
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    public function rules(): array
    {
        $rules = [
            'action' => 'required|string|in:inquiry,payment,reversal,INQUIRY,PAYMENT,REVERSAL',
            'kodeBank' => 'required|string',
            'nomorPembayaran' => 'required|string|max:40',
            'tanggalTransaksi' => ['required', 'string', 'regex:/^\d{14}$/'],
            'idTransaksi' => 'required|string|max:100',
            'checksum' => ['required', 'string', 'size:40', 'regex:/^[a-fA-F0-9]{40}$/'],
        ];

        $action = strtolower((string) $this->input('action'));
        if (in_array($action, ['inquiry', 'payment', 'reversal'], true)) {
            $rules += [
                'kodeBiller' => 'required|string',
                'kodeChannel' => 'required|string|max:50',
                'kodeTerminal' => 'required|string',
            ];
        }

        if ($action === 'inquiry') {
            $rules['totalNominal'] = ['nullable', 'numeric', 'min:0', 'regex:/^\d+$/'];
        } elseif (in_array($action, ['payment', 'reversal'], true)) {
            $rules += [
                'idTagihan' => 'required|string|max:30',
                'totalNominal' => ['required', 'numeric', 'gt:0', 'regex:/^\d+$/'],
                'nomorJurnalPembukuan' => 'required|string|max:100',
            ];
        }

        if ($action === 'reversal') {
            $rules['tanggalTransaksiAsal'] = ['required', 'string', 'regex:/^\d{14}$/'];
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator)
    {
        $responseBody = [
            'status' => 'error',
            'message' => 'Salah format message',
            'errors' => $validator->errors(),
            'rc' => '30',
            'msg' => 'Salah format message',
        ];

        Log::warning('H2H BTNS validation failed', [
            'action' => $this->input('action'),
            'kode_bank' => $this->input('kodeBank'),
            'kode_channel' => $this->input('kodeChannel'),
            'nomor_pembayaran' => $this->input('nomorPembayaran'),
            'id_transaksi' => $this->input('idTransaksi'),
            'errors' => $validator->errors()->toArray(),
            'ip' => $this->ip(),
        ]);
        H2hRequestLog::recordFromHttp($this, $responseBody, 422, H2hRequestLog::OUTCOME_VALIDATION_ERROR);

        throw new HttpResponseException(response()->json($responseBody, 422));
    }

    private function resolveSecretKey(): ?string
    {
        $config = PaymentGatewayConfig::where('gateway_name', PaymentGatewayConfig::H2H)->first();
        if ($config && $config->webhook_token_encrypted) {
            return (string) $config->webhook_token_encrypted;
        }

        $secret = config('services.sikeu.btns_secret_key');
        if ($secret) {
            return (string) $secret;
        }

        return app()->environment(['local', 'testing']) ? 'test-btns-secret-key' : null;
    }

    public function messages(): array
    {
        return [
            'action.required' => 'Field action wajib diisi (inquiry/payment/reversal).',
            'kodeBank.required' => 'Field kodeBank wajib diisi.',
            'nomorPembayaran.required' => 'Field nomorPembayaran wajib diisi.',
            'tanggalTransaksi.required' => 'Field tanggalTransaksi wajib diisi.',
            'checksum.required' => 'Field checksum wajib diisi.',
        ];
    }
}
