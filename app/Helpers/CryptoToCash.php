<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class CryptoToCash
{
    public  static function log(string $message, array $context = []): void
    {
        Log::channel('cryptoToCash')->info($message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        Log::channel('cryptoToCash')->error($message, $context);
    }

    public static  function debug(string $message, array $context = []): void
    {
        Log::channel('cryptoToCash')->debug($message, $context);
    }
}
