<?php

namespace App\Http\Requests\Spmb;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\Spmb\SpmbKodeDiskon;

class StoreSpmbKodeDiskonRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('kode')) {
            $this->merge(['kode' => Str::upper(trim((string) $this->input('kode')))]);
        }
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.manage');
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:50', 'alpha_dash:ascii', Rule::unique('spmb_kode_diskon', 'kode')],
            'nama' => ['required', 'string', 'max:150'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.komponen_biaya_id' => ['required', 'integer', 'distinct', Rule::exists('spmb_master_komponen_biaya', 'id')->whereNull('deleted_at')],
            'items.*.tipe_diskon' => ['required', Rule::in(SpmbKodeDiskon::TIPE_DISKON)],
            'items.*.nilai' => ['required', 'numeric', 'min:0'],
            'items.*.maksimum_potongan' => ['nullable', 'numeric', 'gt:0'],
            'jalur_masuk_ids' => ['sometimes', 'array'],
            'jalur_masuk_ids.*' => ['required', 'integer', 'distinct', 'exists:spmb_jalur_masuk,id'],
            'program_studi_ids' => ['sometimes', 'array'],
            'program_studi_ids.*' => ['required', 'integer', 'distinct', Rule::exists('siakad_program_studi', 'id')->whereNull('deleted_at')],
            'master_tipe_jalur_ids' => ['prohibited'],
            'batas_penggunaan' => ['nullable', 'integer', 'gt:0'],
            'berlaku_mulai' => ['nullable', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_mulai'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach ((array) $this->input('items', []) as $index => $item) {
                $tipe = $item['tipe_diskon'] ?? null;
                $nilai = (float) ($item['nilai'] ?? 0);

                if ($tipe !== SpmbKodeDiskon::TIPE_TOTAL_TETAP && $nilai <= 0) {
                    $validator->errors()->add("items.{$index}.nilai", 'Nilai diskon harus lebih besar dari 0.');
                }
                if ($tipe === SpmbKodeDiskon::TIPE_PERSEN && $nilai > 100) {
                    $validator->errors()->add("items.{$index}.nilai", 'Diskon persentase tidak boleh melebihi 100%.');
                }
                if ($tipe === SpmbKodeDiskon::TIPE_TOTAL_TETAP && ! empty($item['maksimum_potongan'])) {
                    $validator->errors()->add("items.{$index}.maksimum_potongan", 'Maksimum potongan tidak berlaku untuk target total.');
                }
            }
        });
    }
}
