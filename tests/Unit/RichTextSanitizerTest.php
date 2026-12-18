<?php

namespace Tests\Unit;

use App\Support\RichTextSanitizer;
use PHPUnit\Framework\TestCase;

class RichTextSanitizerTest extends TestCase
{
    public function test_teks_biasa_tidak_diubah(): void
    {
        $this->assertSame("Hitung 2 < 3 & 5\nbaris dua", RichTextSanitizer::clean("Hitung 2 < 3 & 5\nbaris dua"));
        $this->assertSame('', RichTextSanitizer::clean(null));
    }

    public function test_format_editor_dipertahankan_tanpa_atribut(): void
    {
        $html = '<p style="color:red" class="x">Air <b onclick="x()">H<sub>2</sub>O</b></p><ul><li>satu</li></ul><br>';

        $this->assertSame('<p>Air <b>H<sub>2</sub>O</b></p><ul><li>satu</li></ul><br>', RichTextSanitizer::clean($html));
    }

    public function test_skrip_dan_elemen_berbahaya_dibuang(): void
    {
        $html = '<p>Soal</p><script>alert(1)</script><iframe src="http://x"></iframe><img src=x onerror=alert(1)>'
            .'<a href="javascript:alert(1)">klik</a><style>p{display:none}</style><svg onload=alert(1)></svg>';

        $bersih = RichTextSanitizer::clean($html);

        $this->assertSame('<p>Soal</p>klik', $bersih);
        foreach (['script', 'iframe', 'onerror', 'javascript', 'style', 'svg', '<img', '<a '] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $bersih);
        }
    }

    public function test_karakter_khusus_di_dalam_tag_di_escape(): void
    {
        $this->assertSame('<p>a &lt; b &amp; c</p>', RichTextSanitizer::clean('<p>a &lt; b &amp; c</p>'));
    }

    public function test_inline_hanya_mengizinkan_format_huruf(): void
    {
        $html = '<p>H<sub>2</sub>O <b>tebal</b> <ul><li>x</li></ul></p><script>a()</script><span style="x">s</span>';

        $this->assertSame('H<sub>2</sub>O <b>tebal</b> xs', RichTextSanitizer::cleanInline($html));
    }
}
