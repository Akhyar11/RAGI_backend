<?php

namespace Tests\Unit;

use App\Support\HtmlEntityDecoder;
use PHPUnit\Framework\TestCase;

class HtmlEntityDecoderTest extends TestCase
{
    public function test_decodes_multi_encoded_entities_and_strips_wrapping_quotes(): void
    {
        $raw = "&amp;amp;amp;quot;1. Pengantar UX dalam Pengembangan Web\n\n2. Teknik Dasar Identifikasi Kebutuhan Pengguna&amp;amp;amp;quot;";

        $this->assertSame(
            "1. Pengantar UX dalam Pengembangan Web\n\n2. Teknik Dasar Identifikasi Kebutuhan Pengguna",
            HtmlEntityDecoder::decodePlainText($raw)
        );
    }

    public function test_strips_unmatched_trailing_quote_from_encoded_quot(): void
    {
        $raw = "1. Mahasiswa memahami pentingnya kebutuhan pengguna\n\n2. Metode identifikasi kebutuhan&amp;amp;amp;quot;";

        $this->assertSame(
            "1. Mahasiswa memahami pentingnya kebutuhan pengguna\n\n2. Metode identifikasi kebutuhan",
            HtmlEntityDecoder::decodePlainText($raw)
        );
    }

    public function test_preserves_legitimate_ampersand_apostrophe_and_inner_quotes(): void
    {
        $this->assertSame('Laundry bag & laundry net', HtmlEntityDecoder::decodePlainText('Laundry bag &amp;amp;amp;amp; laundry net'));
        $this->assertSame("It's Unit 1 & 2", HtmlEntityDecoder::decodePlainText('It&#039;s Unit 1 &amp; 2'));
        $this->assertSame('Konsep "UX" dalam Web', HtmlEntityDecoder::decodePlainText('Konsep "UX" dalam Web'));
        $this->assertNull(HtmlEntityDecoder::decodePlainText(null));
    }
}
