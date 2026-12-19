<?php


namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class  GiftCardLogger
{

    public static function log(string $message, array $context = []): void
    {
        Log::channel('giftcard')->info($message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        Log::channel('giftcard')->error($message, $context);
    }

    public static function debug(string $message, array $context = []): void
    {
        Log::channel('giftcard')->debug($message, $context);
    }

}
