<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogUdpHandler;

return [

    'default' => env('LOG_CHANNEL', 'stack'),

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => false,
    ],

    'channels' => [
        'stack' => [
            'driver' => 'stack',
            'channels' => ['single'],
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 14,
        ],

        'slack' => [
            'driver' => 'slack',
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            'username' => 'PayKing Log',
            'emoji' => ':boom:',
            'level' => env('LOG_LEVEL', 'critical'),
        ],

        'papertrail' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => env('LOG_PAPERTRAIL_HANDLER', SyslogUdpHandler::class),
            'handler_with' => [
                'host' => env('PAPERTRAIL_URL'),
                'port' => env('PAPERTRAIL_PORT'),
                'connectionString' => 'tls://'.env('PAPERTRAIL_URL').':'.env('PAPERTRAIL_PORT'),
            ],
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
        ],

        'syslog' => [
            'driver' => 'syslog',
            'level' => env('LOG_LEVEL', 'debug'),
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => env('LOG_LEVEL', 'debug'),
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

        'payment' => [
            'driver' => 'daily',
            'path' => storage_path('logs/payment.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'bills' => [
            'driver' => 'daily',
            'path' => storage_path('logs/bills.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'fraud' => [
            'driver' => 'daily',
            'path' => storage_path('logs/fraud.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'kyc' => [
            'driver' => 'daily',
            'path' => storage_path('logs/kyc.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'account_manager' => [
            'driver' => 'daily',
            'path' => storage_path('logs/account.log'),
            'level' => 'info',
        ],

        'web3Logger' => [
            'driver' => 'daily',
            'path' => storage_path('logs/web3Logger.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'cryptoToCash' => [
            'driver' => 'daily',
            'path' => storage_path('logs/crypto-to-cash.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'giftcard' => [
            'driver' => 'daily',
            'path' => storage_path('logs/giftcards.log'),
            'level' => 'info',
            'days' => 30,
        ],

        'reconcile' => [
            'driver' => 'daily',
            'path' => storage_path('logs/reconcile.log'),
            'level' => 'info',
            'days' => 30,
        ],
    ],

];
