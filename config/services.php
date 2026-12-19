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

    'paystack'=>[
        'base_url'=> getenv('PAYSTACK_BASE_URL'),
        'pk'=> getenv('PAYSTACK_PK'),
        'sk'=> getenv('PAYSTACK_SK'),
        'call_back' => getenv('PAYSTACK_CALLBACK'),
        'webhook_secret' => getenv('PAYSTACK_WEBHOOK_SECRET'),
        'timeout' => 60
    ],


    'dojah' => [
        'base_url' => env('DOJAH_BASE_URL', 'https://your-bvn-service-url.com'),
        'app_id' => env('DOJAH_APP_ID'),
        'secret_key' => env('DOJAH_SEC_KEY'),
        'public_key' => env('DOJAH_PUB_KEY'),
    ],

    'smileid' => [
        'base_url' => env('SMILEID_BASE_URL', 'https://testapi.smileidentity.com'),
        'partner_id' => env('SMILEID_PARTNER_ID'),
        'api_key' => env('SMILEID_API_KEY'),
        'callback_url' => env('SMILEID_CALLBACK_URL'),
        'privacy_policy_url' => env('SMILEID_PRIVACY_POLICY_URL'),
        'mode' => env('SMILEID_MODE', 'sandbox'),
        'timeout' => env('SMILEID_TIMEOUT', 30),
    ],


    'betting_site' => [
        'secret_key' => env('NC_SECRET_KEY'),
        'pin' => env('NC_PIN'),
        'base_url' =>  env('NC_BASE_URL')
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

    'korapay' => [
        'base_url'     => env('KORAPAY_BASE_URL', 'https://api.korapay.com/merchant/api/v1'),
        'secret_key'   => env('KORAPAY_SECRET_KEY'),
        'public_key'   => env('KORAPAY_PUBLIC_KEY'),
        'callback_url' => env('KORAPAY_CALLBACK_URL'),
    ],

    'ziropay' => [
        'base_url'    => env('ZIROPAY_BASE_URL', 'https://ziiropay.com/api'),
        'secret'      => env('ZIROPAY_PRIVATE_KEY'),
        'public_key'  => env('ZIROPAY_PUBLIC_KEY'),
        'webhook_url' => env('ZIROPAY_WEBHOOK_URL'),
        'webhook_secret' => env('STROWALLET_WEBHOOK_SECRET'),
        'vip_key'    => env('ZIROPAY_VIP_KEY'),
        'mode' => env('STROWALLET_MODE', 'live'),
    ],


    'strollwallet' => [
        'base_url'            => env('STROLLWALLET_BASE_URL', 'https://strowallet.com/api'),
        'secret'              => env('STROLLWALLET_PRIVATE_KEY'),
        'public_key'          => env('STROLLWALLET_PUBLIC_KEY'),
        'mode'                => env('STROWALLET_MODE', 'live'),
        'naira_card_provider' => env('STROWALLET_NAIRA_CARD_PROVIDER', 'black'),
        'webhook_url'         => env('STROWALLET_WEBHOOK_URL', env('ZIROPAY_WEBHOOK_URL')),
    ],

    'vtpass' => [
        'base_url'    => env('VTPASS_BASE_URL', 'https://vtpass.com/api/'),
    ],



    'wakanow' => [
        'base_url' => env('WAKANOW_BASE_URL'),
        'username' => env('WAKANOW_USERNAME'),
        'password' => env('WAKANOW_PASSWORD'),
    ],



    'quidax' => [
        'base_url' => env('QUIDAX_BASE_URL','https://openapi.quidax.io/exchange-open-api/api/v1/'),
        'secret_key' => env('QUIDAX_SECRET_KEY'),
        'api_key' => env('QUIDAX_API_KEY'),
        'webhook_secret' => env('QUIDAX_WEBHOOK_SECRET', env('QUIDAX_WEBHOOK_SECET')),
        'master_user_id' => env(
            'QUIDAX_MASTER_USER_ID',
            'me'
        ),
    ],


    'ncwallet' => [
        'public_key' => env('NC_WALLET_PUBLIC_KEY'),
        'secret_key' => env('NC_WALLET_SECRET_KEY'),
        'pin'        => env('NC_WALLET_PIN'),
        'base_url'   => env('NC_BASE_URL', 'https://ncwallet.africa/api/v1'),
    ],


    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'reloadly' => [
        'client_id'     => env('RELOADLY_CLIENT_ID'),
        'client_secret' => env('RELOADLY_CLIENT_SECRET'),
    ],

    'sugo' => [
        'secret_key' => env('SOGO_SECRET_KEY'),
        'public_key' => env('SOGO_PUBLIC_KEY'),
        'signature' => env('SOGO_SIGNATURE'),
        'base_url'   => env('SOGO_BASE_URL', 'https://api.sogo.africa/v1/'),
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
        'api_key'    => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
    ],

    'firebase' => [
        'credentials'          => env('FIREBASE_CREDENTIALS', config_path('firebase.json')),
        'service_account_path' => env('FIREBASE_CREDENTIALS', config_path('firebase.json')),
        'credentials_base64'   => env('FIREBASE_CREDENTIALS_BASE64'),
    ],
];
