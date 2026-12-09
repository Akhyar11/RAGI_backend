<?php

namespace App\Exceptions\Sikeu;

use RuntimeException;

class H2hBankException extends RuntimeException
{
    public function __construct(
        string $message,
        public string $responseCode,
        public int $httpStatus = 400,
    ) {
        parent::__construct($message);
    }
}
