<?php

namespace App\Http\Requests\Spmb;

/** Otorisasi sama dengan daftar tagihan SPMB; data selalu dibatasi ke akun yang login. */
class SpmbPaymentHistoryRequest extends SpmbPaymentListRequest
{
    public function rules(): array
    {
        return [
            'search' => 'nullable|string|max:200',
            'tahap' => 'nullable|in:pendaftaran,daftar_ulang',
            'status' => 'nullable|in:success,pending,failed,reversed,rejected,menunggu,expired',
            'metode' => 'nullable|string|max:100',
            'tanggal_dari' => 'nullable|date_format:Y-m-d', 'tanggal_sampai' => 'nullable|date_format:Y-m-d',
            'nominal_min' => 'nullable|numeric|min:0', 'nominal_max' => 'nullable|numeric|min:0',
            'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1',
            'sort_by' => 'nullable|in:waktu,nominal', 'sort_order' => 'nullable|in:asc,desc',
        ];
    }
}
