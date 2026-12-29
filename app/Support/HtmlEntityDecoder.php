<?php

namespace App\Support;

/**
 * Membersihkan entitas HTML yang ter-encode berulang (mis. "&amp;amp;amp;quot;")
 * dari data teks polos hasil sinkronisasi/impor sistem lama.
 */
final class HtmlEntityDecoder
{
    private const MAX_DECODE_PASSES = 6;

    /**
     * Dekode entitas HTML berulang menjadi teks polos dan buang tanda kutip
     * pembungkus atau sisa tanda kutip tunggal di tepi teks.
     */
    public static function decodePlainText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $decoded = $value;
        for ($i = 0; $i < self::MAX_DECODE_PASSES; $i++) {
            $next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        // Non-breaking space hasil &nbsp; dinormalisasi menjadi spasi biasa.
        $decoded = str_replace("\u{00A0}", ' ', $decoded);
        $decoded = trim($decoded);

        // Buang pasangan kutip lurus yang membungkus keseluruhan teks.
        while (strlen($decoded) >= 2 && str_starts_with($decoded, '"') && str_ends_with($decoded, '"')) {
            $decoded = trim(substr($decoded, 1, -1));
        }

        // Buang sisa satu kutip lurus di tepi teks (mis. "...kebutuhan&quot;").
        if (substr_count($decoded, '"') % 2 === 1) {
            if (str_ends_with($decoded, '"')) {
                $decoded = rtrim(substr($decoded, 0, -1));
            } elseif (str_starts_with($decoded, '"')) {
                $decoded = ltrim(substr($decoded, 1));
            }
        }

        return $decoded;
    }
}
