<?php

return [
    'wallets' => [
    [
        'name' => 'Bitcoin',
        'img' => 'https://assets.coingecko.com/coins/images/1/large/bitcoin.png',
        'serviceID' => 'btc',
        'network' => 'btc',
    ],
    [
        'name' => 'Tron',
        'img' => 'https://assets.coingecko.com/coins/images/1094/large/tron-logo.png',
        'serviceID' => 'trx',
        'network' => 'itc',
    ],
    [
        'name' => 'Ethereum',
        'img' => 'https://assets.coingecko.com/coins/images/279/large/ethereum.png',
        'serviceID' => 'eth',
        'network' => 'erc20',
    ],
    [
        'name' => 'Solana',
        'img' => 'https://assets.coingecko.com/coins/images/4128/large/solana.png',
        'serviceID' => 'sol',
        'network' => 'bep20',
    ],
    [
        'name' => 'Fantom',
        'img' => 'https://assets.coingecko.com/coins/images/4001/large/Fantom.png',
        'serviceID' => 'ftm',
        'network' => 'bep20',
    ],
    [
        'name' => 'Baby Doge',
        'img' => 'https://assets.coingecko.com/coins/images/16125/large/baby_doge.png',
        'serviceID' => 'babydoge',
        'network' => 'bep20',
    ],
    [
        'name' => 'Binance Coin',
        'img' => 'https://assets.coingecko.com/coins/images/825/large/bnb-icon2_2x.png',
        'serviceID' => 'bnb',
        'network' => 'bep20',
    ],
    [
        'name' => 'USD Coin',
        'img' => 'https://assets.coingecko.com/coins/images/6319/large/usdc.png',
        'serviceID' => 'usdc',
         'network' => ['bep20', 'erc20', 'trc20']
    ],
    [
        'name' => 'Memecoin',
        'img' => config('app.url') . '/assets/images/memecoin.png',
        'serviceID' => 'meme',
        'network' => 'bep20',
    ],
    [
        'name' => 'Sui',
        'img' => 'https://assets.coingecko.com/coins/images/26375/large/sui.png',
        'serviceID' => 'sui',
        'network' => 'bep20',
    ],
    [
        'name' => 'Tether USD',
        'img' => 'https://assets.coingecko.com/coins/images/325/large/Tether.png',
        'serviceID' => 'usdt',
        'network' => ['bep20', 'erc20', 'trc20']
    ],
    [
        'name' => 'MAGA (Trump)',
        'img' => 'https://assets.coingecko.com/coins/images/31489/large/maga.png',
        'serviceID' => 'trump',
        'network' => 'bep20',
    ],
    [
        'name' => 'Dogecoin',
        'img' => 'https://assets.coingecko.com/coins/images/5/large/dogecoin.png',
        'serviceID' => 'doge',
        'network' => 'bep20',
    ],




        ],

    'fiat' => [

        [
            'name' => 'Naira',
            'img' => "https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSSW_wLIEHCw7F_QiOMcn8vbep3U83rYTWOiT_XnsMOQA&s=10",
            'serviceID' => 'ngn',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Quidax Unswept Platform Fee Bulk Sweep Thresholds
    |--------------------------------------------------------------------------
    | Minimum accumulated platform withdrawal markup fees per user sub-account
    | before the scheduled bulk sweep transfers them to the ReonCash master wallet.
    */
    'fee_sweep_thresholds' => [
        'trx'      => '15',
        'usdt'     => '5',
        'usdc'     => '5',
        'btc'      => '0.0005',
        'eth'      => '0.005',
        'sol'      => '0.1',
        'bnb'      => '0.01',
        'doge'     => '50',
        'sui'      => '5',
        'ftm'      => '20',
        'meme'     => '500',
        'trump'    => '1',
        'babydoge' => '1000000000',
        'default'  => '10',
    ],

];
