<?php

namespace App\Support;

/**
 * Memotong tepi putih/transparan pada gambar (mis. kop surat yang punya ruang kosong di sekelilingnya)
 * supaya mengisi lebar dokumen secara proporsional. Aman: bila GD tidak ada atau gambar tidak bisa
 * diproses, data URI asli dikembalikan apa adanya.
 */
class ImageWhitespaceTrimmer
{
    /**
     * @param  string  $dataUri  `data:image/...;base64,...`
     * @param  int  $padding  sisa ruang (px) di sekeliling hasil potongan
     */
    public static function trimDataUri(string $dataUri, int $padding = 4): string
    {
        if (! function_exists('imagecreatefromstring') || ! str_contains($dataUri, ',')) {
            return $dataUri;
        }

        $binary = base64_decode(substr($dataUri, strpos($dataUri, ',') + 1), true);
        $source = $binary === false ? false : @imagecreatefromstring($binary);
        if ($source === false) {
            return $dataUri;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $minX = $width;
        $minY = $height;
        $maxX = -1;
        $maxY = -1;

        // Piksel "berisi" = tidak transparan dan tidak (hampir) putih.
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgba = imagecolorat($source, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                if ($alpha < 100 && ($r < 245 || $g < 245 || $b < 245)) {
                    $minX = min($minX, $x);
                    $maxX = max($maxX, $x);
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                }
            }
        }

        if ($maxX < 0) {
            return $dataUri; // gambar kosong
        }

        $minX = max(0, $minX - $padding);
        $minY = max(0, $minY - $padding);
        $cropWidth = min($width, $maxX + $padding + 1) - $minX;
        $cropHeight = min($height, $maxY + $padding + 1) - $minY;
        if ($cropWidth >= $width && $cropHeight >= $height) {
            return $dataUri;
        }

        $cropped = imagecrop($source, ['x' => $minX, 'y' => $minY, 'width' => $cropWidth, 'height' => $cropHeight]);
        if ($cropped === false) {
            return $dataUri;
        }

        imagesavealpha($cropped, true);
        ob_start();
        imagepng($cropped);
        $png = (string) ob_get_clean();

        return 'data:image/png;base64,' . base64_encode($png);
    }
}
