<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'dojah' => [
        'base_url' => env('DOJAH_BASE_URL', 'https://api.dojah.io'),
        'app_id' => env('DOJAH_APP_ID'),
        'secret_key' => env('DOJAH_SEC_KEY'),
        'public_key' => env('DOJAH_PUB_KEY'),
        'webhook_secret' => env('DOJAH_WEBHOOK_SECRET'),
    ],

    'fcm' => [
        'key' => env('FCM_SERVER_KEY'),
    ],

    'nomba' => [
        'base_url' => env('NOMBA_BASE_URL'),
        'client_id' => env('NOMBA_CLIENT_ID'),
        'client_secret' => env('NOMBA_CLIENT_SECRET'),
        'account_id' => env('NOMBA_ACCOUNT_ID'),
        'webhook_secret' => env('NOMBA_WEBHOOK_SECRET'),
    ],

    'vtpass' => [
        'base_url' => env('VTPASS_BASE_URL', 'https://vtpass.com/api/'),
        'username' => env('VTPASS_USERNAME'),
        'password' => env('VTPASS_PASSWORD'),
        'api_key' => env('VTPASS_API_KEY'),
        'public_key' => env('VTPASS_PUBLIC_KEY'),
        'secret_key' => env('VTPASS_SECRET_KEY'),
        'webhook_secret' => env('VTPASS_WEBHOOK_SECRET'),
        'webhook_allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('VTPASS_WEBHOOK_ALLOWED_IPS', ''))
        ))),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'sugo' => [
        'secret_key' => env('SOGO_SECRET_KEY'),
        'public_key' => env('SOGO_PUBLIC_KEY'),
        'signature' => env('SOGO_SIGNATURE'),
        'base_url' => env('SOGO_BASE_URL', 'https://api.sogo.africa/v1/'),
    ],

    'breet' => [
        'base_url' => env('BREET_BASE_URL', 'https://api.breet.io/v1/'),
        'app_id' => env('BREET_APP_ID'),
        'app_secret' => env('BREET_APP_SECRET'),
        'env' => env('BREET_ENV', 'sandbox'),
        'timeout' => (int) env('BREET_TIMEOUT', 30),
        'webhook_secret' => env('BREET_WEBHOOK_SECRET'),
        'webhook_verify_ip' => filter_var(env('BREET_WEBHOOK_VERIFY_IP', true), FILTER_VALIDATE_BOOLEAN),
        'webhook_allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'BREET_WEBHOOK_ALLOWED_IPS',
                '46.101.201.155,46.101.225.109,46.101.225.97,46.101.225.251,159.89.20.62'
            ))
        ))),
        'webhook_verify_via_api' => filter_var(env('BREET_WEBHOOK_VERIFY_VIA_API', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS', config_path('firebase.json')),
        'service_account_path' => env('FIREBASE_CREDENTIALS', config_path('firebase.json')),
        'credentials_base64' => env('FIREBASE_CREDENTIALS_BASE64'),
    ],

    'safehaven_api' => [
        'base_url' => env('SAFEHAVEN_BASE_URL'),
        'client_id' => env('SAFEHAVEN_CLIENT_ID'),
        'private_key' => env('SAFEHAVEN_PRIVATE_KEY'),
        'default_account' => env('SAFEHAVEN_DEFAULT_ACCOUNT'),
        'callback_url' => env('SAFEHAVEN_CALLBACK_URL'),
        'webhook_secret' => env('SAFEHAVEN_WEBHOOK_SECRET'),
        'should_sweep' => env('SAFEHAVEN_SWEEP_REVENUE', false),
    ],

];
