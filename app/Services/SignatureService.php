<?php

namespace App\Services;

class SignatureService
{
    public function sign(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public function verify(string $secret, string $timestamp, string $body, string $signature): bool
    {
        $expected = $this->sign($secret, $timestamp, $body);

        return hash_equals($expected, $signature);
    }
}
