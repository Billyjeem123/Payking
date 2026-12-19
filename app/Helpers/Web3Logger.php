<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class Web3Logger
{
    public  static function log(string $message, array $context = []): void
    {
        Log::channel('web3Logger')->info($message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        Log::channel('web3Logger')->error($message, $context);
    }

    public static  function debug(string $message, array $context = []): void
    {
        Log::channel('web3Logger')->debug($message, $context);
    }
}
