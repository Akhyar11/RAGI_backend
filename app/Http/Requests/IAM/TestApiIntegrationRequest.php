<?php

namespace App\Http\Requests\IAM;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TestApiIntegrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source_type' => 'sometimes|required|in:pddikti,custom_api,sister',
            'url_api' => 'nullable|url|max:1000',
            'token' => 'nullable|string|max:4000',
            'sister_id_pengguna' => 'nullable|string|max:255',
            'sister_username' => 'nullable|string|max:1000',
            'sister_password' => 'nullable|string|max:1000',
            'auth_type' => 'nullable|in:bearer,header_key',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $idPengguna = trim((string) $this->input('sister_id_pengguna', ''));
            $username = trim((string) $this->input('sister_username', ''));
            $password = trim((string) $this->input('sister_password', ''));

            $filledCount = count(array_filter([$idPengguna, $username, $password], fn (string $v) => $v !== ''));
            if ($filledCount > 0 && $filledCount < 3) {
                $validator->errors()->add('sister_id_pengguna', 'ID Pengguna, Username, dan Password SISTER harus diisi lengkap untuk menguji kredensial baru.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'source_type.in' => 'Tipe sumber integrasi harus pddikti, custom_api, atau sister.',
            'url_api.url' => 'Format URL API tidak valid.',
            'auth_type.in' => 'Tipe autentikasi harus berupa bearer atau header_key.',
        ];
    }
}
