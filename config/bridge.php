<?php

return [
    'enabled' => false,
    'onboarding_enabled' => false,
    'receiving_enabled' => false,
    'payouts_enabled' => false,
    'environment' => 'sandbox',
    'api_key' => env('BRIDGE_API_KEY'),
    'timeout' => 20,
    'chain' => 'solana',
    'asset' => 'usdc',
    'redirect_uri' => null,
    'webhook_public_key' => null,
    'webhook_tolerance_seconds' => 600,
    'quote_ttl_seconds' => 300,
    // Payout funding source: 'customer_wallet' (each customer's own Bridge wallet), 'treasury_wallet'
    // (the platform's own Bridge wallet below) or 'prefunded' (a Bridge prefunded account).
    // Payouts always debit the internal ledger.
    'payout_funding' => 'customer_wallet',
    'prefunded_account_id' => null,
    'treasury_wallet_id' => null,
    // Stablecoin the treasury wallet pays out in (e.g. usdt on tron). Null = the settlement 'asset'.
    'treasury_wallet_asset' => null,
    // External on-chain treasury address for pay-ins (payin_destination = treasury_address), on treasury_chain
    // in treasury_asset. Never the address of a standard Bridge wallet.
    'treasury_address' => null,
    // Where virtual-account pay-ins settle: 'customer_wallet', 'treasury_address' (external on-chain
    // address) or 'treasury_wallet' (the prefunded wallet in treasury_wallet_id, by Bridge wallet ID).
    // Null keeps the earlier behaviour: the treasury address when set, otherwise the customer wallet.
    'payin_destination' => null,
    'treasury_chain' => null,
    'treasury_asset' => null,
    // Internal multi-currency ledger conversions at admin-set rates (see fx_rates).
    'fx_enabled' => false,
    'fx_quote_ttl_seconds' => 60,
    // A rate change larger than this percentage must be explicitly confirmed by the admin.
    'fx_max_change_percent' => '10',
    'routes' => [
        'usd' => ['rail' => 'ach', 'account_type' => 'us', 'endorsement' => 'base', 'enabled' => false, 'rails' => [
            'ach' => ['enabled' => false, 'fixed_fee' => '0.00', 'percent_fee' => '0.00'],
            'ach_same_day' => ['enabled' => false, 'fixed_fee' => '0.00', 'percent_fee' => '0.00'],
            'wire' => ['enabled' => false, 'fixed_fee' => '0.00', 'percent_fee' => '0.00'],
        ]],
        'eur' => ['rail' => 'sepa', 'account_type' => 'iban', 'endorsement' => 'sepa', 'enabled' => false, 'rails' => [
            'sepa' => ['enabled' => false, 'fixed_fee' => '0.00', 'percent_fee' => '0.00'],
        ]],
        'gbp' => ['rail' => 'faster_payments', 'account_type' => 'gb', 'endorsement' => 'faster_payments', 'enabled' => false, 'rails' => [
            'faster_payments' => ['enabled' => false, 'fixed_fee' => '0.00', 'percent_fee' => '0.00'],
        ]],
    ],
    // Amount is denominated in USD for the supported USD-pegged source assets.
    'minimum_amount' => '10.00',
    'maximum_amount' => '1000.00',
    'daily_limit' => '2000.00',
    'developer_fee' => '0.00',
];
