<?php

namespace App\Http\Requests\Spmb;

use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Foundation\Http\FormRequest;

class BatalkanTagihanPendaftaranRequest extends FormRequest
{
    /** Hanya pemilik pendaftaran yang dapat membatalkan tagihannya sendiri. */
    public function authorize(): bool
    {
        return $this->user() !== null
            && PendaftaranCalonMhs::query()->where('user_id', $this->user()->id)->exists();
    }

    public function rules(): array
    {
        return [];
    }
}
