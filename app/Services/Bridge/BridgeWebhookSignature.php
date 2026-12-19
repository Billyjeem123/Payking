<?php

namespace App\Services\Bridge;

class BridgeWebhookSignature
{
    public function valid(string $rawBody, string $header, string $publicKey, int $nowMs, int $toleranceSeconds): bool
    {
        if ($publicKey === '' || !preg_match('/^t=(\d{13}),v0=([A-Za-z0-9+\/=]+)$/D', $header, $parts)) {
            return false;
        }
        if (abs($nowMs - (int) $parts[1]) > $toleranceSeconds * 1000) {
            return false;
        }
        $signature = base64_decode($parts[2], true);
        $key = openssl_pkey_get_public(str_replace('\\n', "\n", $publicKey));
        if ($signature === false || $key === false) {
            return false;
        }
        // Bridge's orchestration guide verifies RSA/SHA256 over the SHA256 digest bytes.
        $digest = hash('sha256', $parts[1].'.'.$rawBody, true);
        return openssl_verify($digest, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }
}
