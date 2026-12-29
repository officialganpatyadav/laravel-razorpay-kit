<?php

namespace RazorpayKit;

use RazorpayKit\Exceptions\RazorpayException;

class Signature
{
    public static function sign(string $payload, #[\SensitiveParameter] ?string $secret): string
    {
        // An empty key would let anyone forge a signature.
        if (! $secret) {
            throw new RazorpayException('Cannot check a Razorpay signature: the secret is empty.');
        }

        return hash_hmac('sha256', $payload, $secret);
    }

    public static function valid(string $payload, mixed $signature, #[\SensitiveParameter] ?string $secret): bool
    {
        return hash_equals(self::sign($payload, $secret), is_string($signature) ? $signature : '');
    }
}
