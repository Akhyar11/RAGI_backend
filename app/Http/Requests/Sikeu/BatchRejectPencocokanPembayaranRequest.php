<?php

namespace App\Http\Requests\Sikeu;

class BatchRejectPencocokanPembayaranRequest extends BatchPencocokanPembayaranRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'catatan_keputusan' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
    }
}
