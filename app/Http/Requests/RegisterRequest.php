<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    /**
     * Registrasi akun bersifat publik.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'phone' => \App\Support\PhoneNumber::normalize($this->input('phone')),
        ]);
    }

    public function rules(): array
    {
        return [
            'username' => 'required|string|unique:core_users',
            'email' => 'required|string|email|unique:core_users,email',
            'password' => 'required|string|min:8|confirmed',
            'phone' => 'nullable|string|max:30|unique:core_users,phone',
            'referral_code' => 'nullable|string|max:50',
        ];
    }
}
