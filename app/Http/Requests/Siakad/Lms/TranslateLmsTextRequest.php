<?php

namespace App\Http\Requests\Siakad\Lms;

use Illuminate\Foundation\Http\FormRequest;

class TranslateLmsTextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('siakad.kelas.read');
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:8000'],
            'target_lang' => ['required', 'string', 'in:id,en'],
            'source_lang' => ['nullable', 'string', 'in:id,en,auto'],
            'mode' => ['nullable', 'string', 'in:formal,standard'],
            'context' => ['nullable', 'string', 'in:ui,content,material,forum,general'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.required' => 'Teks yang akan diterjemahkan wajib diisi.',
            'text.max' => 'Panjang teks maksimal 8000 karakter.',
            'target_lang.required' => 'Bahasa tujuan wajib dipilih.',
            'target_lang.in' => 'Bahasa tujuan harus id atau en.',
            'source_lang.in' => 'Bahasa sumber harus id, en, atau auto.',
            'mode.in' => 'Mode translasi harus formal atau standard.',
        ];
    }
}
