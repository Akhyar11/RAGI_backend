<?php

namespace App\Http\Requests\IAM;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateApiIntegrationRequest extends FormRequest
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
            'auth_type' => 'required|in:bearer,header_key',
            'is_active' => 'required|boolean',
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
                if ($idPengguna === '') {
                    $validator->errors()->add('sister_id_pengguna', 'ID Pengguna SISTER wajib diisi jika mengganti kredensial SISTER.');
                }
                if ($username === '') {
                    $validator->errors()->add('sister_username', 'Username WS SISTER wajib diisi jika mengganti kredensial SISTER.');
                }
                if ($password === '') {
                    $validator->errors()->add('sister_password', 'Password WS SISTER wajib diisi jika mengganti kredensial SISTER.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'source_type.in' => 'Tipe sumber integrasi harus pddikti, custom_api, atau sister.',
            'url_api.url' => 'Format URL API tidak valid.',
            'url_api.max' => 'URL API maksimal 1000 karakter.',
            'auth_type.in' => 'Tipe autentikasi harus berupa bearer atau header_key.',
            'is_active.required' => 'Status aktif wajib ditentukan.',
            'is_active.boolean' => 'Status aktif harus bernilai boolean.',
        ];
    }
}
