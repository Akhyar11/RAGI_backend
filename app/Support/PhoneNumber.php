<?php

namespace App\Support;

/**
 * Menyeragamkan format nomor HP agar pengecekan unik tidak lolos hanya karena beda format
 * (mis. "0812-3456-7890", "+62 812 3456 7890", dan "6281234567890" adalah nomor yang sama).
 */
class PhoneNumber
{
    /** Hasil: hanya digit, diawali 0 untuk nomor Indonesia. Kosong menjadi null. */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (! str_starts_with($digits, '0')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
}
