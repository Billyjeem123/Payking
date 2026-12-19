<?php

return [
    // Flip to true in .env when you're ready to support NGN/fiat swaps
    'fiat_swaps_enabled' => env('SWAP_FIAT_ENABLED', true),

    // Fiat currencies listed in the Quidax Instant Swap docs
    'fiat_currencies' => ['ngn'],

    // How long (seconds) we keep the quote locally for ownership checks at confirm
    'quote_cache_ttl' => 60,
];
