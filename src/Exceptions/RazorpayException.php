<?php

namespace RazorpayKit\Exceptions;

use RuntimeException;

class RazorpayException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $errorCode = null, public readonly ?int $httpStatus = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
