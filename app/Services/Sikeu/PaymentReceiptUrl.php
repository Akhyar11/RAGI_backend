<?php

namespace App\Services\Sikeu;

class PaymentReceiptUrl
{
    public static function forTransaction(string $kodeTransaksi): string
    {
        $portalUrl = rtrim(
            (string) config('services.student_portal.url', 'https://sso.poltekindonusa.ac.id'),
            '/',
        );

        return $portalUrl . '/validasi-pembayaran/' . rawurlencode($kodeTransaksi);
    }
}
