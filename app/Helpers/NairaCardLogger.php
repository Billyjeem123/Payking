<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class NairaCardLogger
{
    private const SENSITIVE_KEYS = [
        'old_pin',
        'new_pin',
        'pin',
        'cvv',
        'nin',
        'number',
        'public_key',
        'secret',
        'password',
        'security_code',
    ];

    public static function log(string $message, array $context = []): void
    {
        Log::channel('naira_card')->info($message, self::redact($context));
    }

    public static function warning(string $message, array $context = []): void
    {
        Log::channel('naira_card')->warning($message, self::redact($context));
    }

    public static function error(string $message, array $context = []): void
    {
        Log::channel('naira_card')->error($message, self::redact($context));
    }

    public static function debug(string $message, array $context = []): void
    {
        Log::channel('naira_card')->debug($message, self::redact($context));
    }

    private static function redact(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = self::redact($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
