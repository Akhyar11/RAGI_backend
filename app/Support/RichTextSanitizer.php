<?php

namespace App\Support;

use DOMDocument;
use DOMNode;

/**
 * Menyaring HTML dari editor WYSIWYG (mis. pertanyaan soal CBT) ke daftar putih tag tanpa atribut.
 * Daftar yang sama dipakai frontend (lib/rich-text.ts) sehingga tampilan editor, data tersimpan,
 * dan layar ujian konsisten, serta skrip/atribut berbahaya tidak pernah tersimpan.
 * Teks biasa (tanpa tag, data lama) dikembalikan apa adanya.
 */
class RichTextSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = [
        'p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'sub', 'sup',
        'ul', 'ol', 'li', 'blockquote', 'span', 'code', 'pre',
    ];

    /** Tag untuk teks satu baris (mis. opsi jawaban): format huruf saja, tanpa paragraf/daftar. @var list<string> */
    private const INLINE_TAGS = ['b', 'strong', 'i', 'em', 'u', 's', 'sub', 'sup', 'br'];

    /** Dibuang beserta isinya. @var list<string> */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math',
        'link', 'meta', 'form', 'textarea', 'select', 'button',
    ];

    /** Versi sempit untuk teks pendek: hanya format huruf (tebal, miring, garis bawah, coret, sub/superskrip). */
    public static function cleanInline(?string $html): string
    {
        return self::clean($html, self::INLINE_TAGS);
    }

    /**
     * @param  list<string>|null  $allowed  daftar tag yang boleh; null memakai daftar penuh
     */
    public static function clean(?string $html, ?array $allowed = null): string
    {
        $html = (string) $html;
        if ($html === '' || ! preg_match('/<\/?[a-z][\s\S]*>/i', $html)) {
            return $html;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }

        $out = '';
        foreach (iterator_to_array($body->childNodes) as $child) {
            $out .= self::render($child, $allowed ?? self::ALLOWED_TAGS);
        }

        return trim($out);
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function render(DOMNode $node, array $allowed): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            return htmlspecialchars((string) $node->nodeValue, ENT_QUOTES, 'UTF-8');
        }
        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
            return '';
        }

        $inner = '';
        foreach (iterator_to_array($node->childNodes) as $child) {
            $inner .= self::render($child, $allowed);
        }

        if (! in_array($tag, $allowed, true)) {
            return $inner; // buka bungkus, pertahankan isi
        }
        if ($tag === 'br') {
            return '<br>';
        }

        return "<{$tag}>{$inner}</{$tag}>";
    }
}
