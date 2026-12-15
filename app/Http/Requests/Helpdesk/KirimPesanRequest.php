<?php

namespace App\Http\Requests\Helpdesk;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class KirimPesanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'isi' => ['nullable', 'required_without:lampiran', 'string', 'max:4000'],
            'lampiran' => ['nullable', 'file', 'mimes:'.implode(',', config('helpdesk.tipe_lampiran')), 'max:'.config('helpdesk.maks_lampiran_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'isi.required_without' => 'Tulis pesan atau pilih lampiran.',
            'isi.max' => 'Pesan maksimal 4000 karakter.',
            'lampiran.uploaded' => 'Lampiran gagal diunggah; ukurannya melebihi batas server.',
            'lampiran.mimes' => 'Lampiran harus berupa gambar atau dokumen (PDF, Word, Excel, PowerPoint, TXT).',
            'lampiran.max' => 'Ukuran lampiran maksimal '.round(config('helpdesk.maks_lampiran_kb') / 1024).' MB.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
