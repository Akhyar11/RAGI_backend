<?php

namespace Tests\Unit;

use App\Support\ImageWhitespaceTrimmer;
use PHPUnit\Framework\TestCase;

class ImageWhitespaceTrimmerTest extends TestCase
{
    private function dataUri(callable $draw, int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        $draw($im);
        ob_start();
        imagepng($im);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    private function dimensions(string $uri): array
    {
        $info = getimagesizefromstring((string) base64_decode(substr($uri, strpos($uri, ',') + 1)));

        return [$info[0], $info[1]];
    }

    public function test_white_margins_are_trimmed_with_padding(): void
    {
        $uri = $this->dataUri(fn ($im) => imagefilledrectangle($im, 100, 50, 299, 99, imagecolorallocate($im, 0, 0, 0)), 400, 200);

        [$w, $h] = $this->dimensions(ImageWhitespaceTrimmer::trimDataUri($uri, 4));

        $this->assertSame(208, $w); // 200 isi + 2x4 padding
        $this->assertSame(58, $h);  // 50 isi + 2x4 padding
    }

    public function test_image_without_margins_or_blank_or_invalid_is_returned_unchanged(): void
    {
        $full = $this->dataUri(fn ($im) => imagefilledrectangle($im, 0, 0, 39, 19, imagecolorallocate($im, 0, 0, 0)), 40, 20);
        $blank = $this->dataUri(fn ($im) => null, 40, 20);

        $this->assertSame($full, ImageWhitespaceTrimmer::trimDataUri($full));
        $this->assertSame($blank, ImageWhitespaceTrimmer::trimDataUri($blank));
        $this->assertSame('bukan-data-uri', ImageWhitespaceTrimmer::trimDataUri('bukan-data-uri'));
    }
}
