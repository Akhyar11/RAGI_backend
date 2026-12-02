<?php

namespace App\Http\Requests\Simpeg\Concerns;

use Carbon\Carbon;
use Illuminate\Validation\Validator;

trait ValidatesMasaBerlakuTerbit
{
    /**
     * Pastikan masa_berlaku >= tanggal_terbit, termasuk saat update parsial.
     */
    protected function validateMasaBerlakuAgainstTerbit(
        Validator $validator,
        ?string $existingTerbit,
        ?string $existingMasaBerlaku
    ): void {
        if ($validator->errors()->has('tanggal_terbit') || $validator->errors()->has('masa_berlaku')) {
            return;
        }

        $terbit = $this->filled('tanggal_terbit') ? (string) $this->input('tanggal_terbit') : $existingTerbit;
        $masaBerlaku = $this->filled('masa_berlaku') ? (string) $this->input('masa_berlaku') : $existingMasaBerlaku;

        if ($terbit && $masaBerlaku && Carbon::parse($masaBerlaku)->lt(Carbon::parse($terbit))) {
            $validator->errors()->add('masa_berlaku', 'Masa berlaku hingga harus sama atau setelah tanggal terbit.');
        }
    }
}
