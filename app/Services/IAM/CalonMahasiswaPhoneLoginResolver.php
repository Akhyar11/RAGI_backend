<?php

namespace App\Services\IAM;

use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;

/**
 * Mencari akun calon mahasiswa baru dari nomor HP yang diinput pada pendaftaran.
 *
 * Nomor HP tidak unik, jadi akun hanya dikembalikan bila nomor itu milik tepat satu akun.
 * Bila dipakai beberapa akun, hasilnya null agar login tidak masuk ke akun orang lain.
 */
class CalonMahasiswaPhoneLoginResolver
{
    /** Panjang nomor nasional tanpa awalan 0/62 (08xx + 8 digit = 9 digit dengan nol). */
    private const MIN_DIGITS_TANPA_NOL = 8;

    private const MAX_DIGITS_TANPA_NOL = 14;

    public function resolve(string $identifier): ?User
    {
        $variants = $this->variants($identifier);
        if ($variants === []) {
            return null;
        }

        $userIds = PendaftaranCalonMhs::query()
            ->whereNotNull('user_id')
            ->whereIn(\DB::raw($this->normalizedColumn('no_hp')), $variants)
            ->distinct()
            ->pluck('user_id');

        if ($userIds->count() !== 1) {
            return null;
        }

        return User::query()->whereKey($userIds->first())->where('is_active', true)->first();
    }

    /** Bentuk 08xx, 628xx, dan 8xx dari nomor yang sama. Kosong bila input bukan nomor telepon. */
    public function variants(string $identifier): array
    {
        $raw = trim($identifier);
        if ($raw === '' || ! preg_match('/^\+?[\d\s\-().]+$/', $raw)) {
            return [];
        }

        $digits = preg_replace('/\D/', '', $raw);
        if (str_starts_with($digits, '62')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) < self::MIN_DIGITS_TANPA_NOL || strlen($digits) > self::MAX_DIGITS_TANPA_NOL) {
            return [];
        }

        return ['0'.$digits, '62'.$digits, $digits];
    }

    /** Ekspresi SQL yang membuang pemisah umum pada nomor tersimpan. */
    private function normalizedColumn(string $column): string
    {
        $expression = $column;
        foreach (['-', ' ', '+', '(', ')', '.'] as $char) {
            $expression = "REPLACE({$expression}, '{$char}', '')";
        }

        return $expression;
    }
}
