<?php

namespace Tests\Unit\Sikeu;

use App\Services\Sikeu\PaymentReceiptUrl;
use Tests\TestCase;

class PaymentReceiptUrlTest extends TestCase
{
    public function test_it_builds_a_printable_receipt_link_on_the_configured_sso_portal(): void
    {
        config(['services.student_portal.url' => 'https://sso.example.edu/']);

        $this->assertSame(
            'https://sso.example.edu/validasi-pembayaran/TRX%20123%2FABC',
            PaymentReceiptUrl::forTransaction('TRX 123/ABC'),
        );
    }
}
