<?php

namespace App\Http\Requests\Simpeg;

use Illuminate\Foundation\Http\FormRequest;

class PresensiPengajaranIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('simpeg.presensi.pengajaran.read');
    }

    public function rules(): array
    {
        return [
            'periode' => ['required_without_all:tanggal_awal,tanggal_akhir', 'nullable', 'date_format:Y-m'],
            'tanggal_awal' => ['nullable', 'date'],
            'tanggal_akhir' => ['nullable', 'date', 'after_or_equal:tanggal_awal'],
            'search' => ['nullable', 'string', 'max:150'],
            'sort_by' => ['nullable', 'in:nama_lengkap,nidn'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
