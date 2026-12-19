<?php

return [
    'wallets' => [
        // --- Core / Major Cryptos ---
        [
            'name' => 'Bitcoin',
            'img' => 'https://assets.coingecko.com/coins/images/1/large/bitcoin.png',
            'serviceID' => 'btc',
            'network' => 'btc',
        ],
        [
            'name' => 'Ethereum',
            'img' => 'https://assets.coingecko.com/coins/images/279/large/ethereum.png',
            'serviceID' => 'eth',
            'network' => ['erc20', 'bep20', 'base', 'arbitrum'],
        ],
        [
            'name' => 'Binance Coin',
            'img' => 'https://assets.coingecko.com/coins/images/825/large/bnb-icon2_2x.png',
            'serviceID' => 'bnb',
            'network' => 'bep20',
        ],
        [
            'name' => 'Solana',
            'img' => 'https://assets.coingecko.com/coins/images/4128/large/solana.png',
            'serviceID' => 'sol',
            'network' => ['solana', 'bep20'],
        ],
        [
            'name' => 'Tron',
            'img' => 'https://assets.coingecko.com/coins/images/1094/large/tron-logo.png',
            'serviceID' => 'trx',
            'network' => 'trc20',
        ],
        [
            'name' => 'Polygon',
            'img' => 'https://assets.coingecko.com/coins/images/4713/large/polygon.png',
            'serviceID' => 'pol',
            'network' => 'polygon',
        ],
//        [
//            'name' => 'Cardano',
//            'img' => 'https://assets.coingecko.com/coins/images/975/large/cardano.png',
//            'serviceID' => 'ada',
//            'network' => 'cardano',
//        ],
//        [
//            'name' => 'Ripple',
//            'img' => 'https://assets.coingecko.com/coins/images/44/large/xrp-symbol-white-128.png',
//            'serviceID' => 'xrp',
//            'network' => 'xrp',
//        ],
//        [
//            'name' => 'Dogecoin',
//            'img' => 'https://assets.coingecko.com/coins/images/5/large/dogecoin.png',
//            'serviceID' => 'doge',
//            'network' => 'doge',
//        ],
        [
            'name' => 'Shiba Inu',
            'img' => 'https://assets.coingecko.com/coins/images/11939/large/shiba.png',
            'serviceID' => 'shib',
            'network' => ['erc20', 'bep20'],
        ],
//        [
//            'name' => 'Litecoin',
//            'img' => 'https://assets.coingecko.com/coins/images/2/large/litecoin.png',
//            'serviceID' => 'ltc',
//            'network' => 'ltc',
//        ],
        [
            'name' => 'Bitcoin Cash',
            'img' => 'https://assets.coingecko.com/coins/images/780/large/bitcoin-cash-circle.png',
            'serviceID' => 'bch',
            'network' => 'bch',
        ],

        // --- Stablecoins ---
        [
            'name' => 'Tether USD',
            'img' => 'https://assets.coingecko.com/coins/images/325/large/Tether.png',
            'serviceID' => 'usdt',
            'network' => ['bep20', 'erc20', 'trc20', 'polygon', 'solana', 'ton'],
        ],
        [
            'name' => 'USD Coin',
            'img' => 'https://assets.coingecko.com/coins/images/6319/large/usdc.png',
            'serviceID' => 'usdc',
            'network' => ['bep20', 'erc20', 'trc20', 'solana', 'polygon', 'base'],
        ],

        // --- Layer 1 / Layer 2 Ecosystem ---
//        [
//            'name' => 'Sui',
//            'img' => 'https://assets.coingecko.com/coins/images/26375/large/sui.png',
//            'serviceID' => 'sui',
//            'network' => 'sui',
//        ],
//        [
//            'name' => 'TON Network',
//            'img' => 'https://assets.coingecko.com/coins/images/17980/large/ton_symbol.png',
//            'serviceID' => 'ton',
//            'network' => 'ton',
//        ],
//        [
//            'name' => 'Arbitrum',
//            'img' => 'https://assets.coingecko.com/coins/images/16547/large/arbitrum_shield.png',
//            'serviceID' => 'arb',
//            'network' => 'arbitrum',
//        ],
        [
            'name' => 'NEAR Protocol',
            'img' => 'https://assets.coingecko.com/coins/images/10365/large/near.png',
            'serviceID' => 'near',
            'network' => 'near',
        ],
        [
            'name' => 'Polkadot',
            'img' => 'https://assets.coingecko.com/coins/images/12171/large/polkadot.png',
            'serviceID' => 'dot',
            'network' => 'bep20',
        ],
//        [
//            'name' => 'Stellar',
//            'img' => 'https://assets.coingecko.com/coins/images/100/large/Stellar_symbol_black_RGB.png',
//            'serviceID' => 'xlm',
//            'network' => 'stellar',
//        ],
//        [
//            'name' => 'Fantom',
//            'img' => 'https://assets.coingecko.com/coins/images/4001/large/Fantom.png',
//            'serviceID' => 'ftm',
//            'network' => 'bep20',
//        ],

        // --- DeFi & Utility ---
        [
        [
            'name' => 'Chainlink',
            'img' => 'https://assets.coingecko.com/coins/images/877/large/chainlink-new-logo.png',
            'serviceID' => 'link',
            'network' => ['erc20', 'bep20'],
        ],
//        [
//            'name' => 'Aave',
//            'img' => 'https://assets.coingecko.com/coins/images/12645/large/AAVE.png',
//            'serviceID' => 'aave',
//            'network' => 'bep20',
//        ],
        [
            'name' => 'PancakeSwap',
            'img' => 'https://s2.coinmarketcap.com/static/img/coins/200x200/7186.png',
            'serviceID' => 'cake',
            'network' => 'bep20',
        ],
        [
            'name' => 'Worldcoin',
            'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTtIXhX-wcWLox8g5xHsZsWBbOmltcZjWDSyu5PaxoVog&s=10',
            'serviceID' => 'wld',
            'network' => 'optimism',
        ],
        [
            'name' => 'Ethereum Name Service',
            'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSK_itWhpwRsCdwSOg-gxTu9sdqIYBg3NDd384gG8oZwQ&s=10',
            'serviceID' => 'ens',
            'network' => 'erc20',
        ],
//        [
//            'name' => 'Quidax Token',
//            'img' => 'https://assets.coingecko.com/coins/images/15729/large/qdx.png',
//            'serviceID' => 'qdx',
//            'network' => 'bep20',
//        ],

//        // --- Memes & Trending Coins ---
//        [
//            'name' => 'Pepe',
//            'img' => 'https://assets.coingecko.com/coins/images/29850/large/pepe-token.png',
//            'serviceID' => 'pepe',
//            'network' => 'erc20',
//        ],
        [
            'name' => 'Floki',
            'img' => 'https://assets.coingecko.com/coins/images/16746/large/FLOKI.png',
            'serviceID' => 'floki',
            'network' => 'bep20',
        ],
        [
            'name' => 'Baby Doge',
            'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQsNejL_KJJVoZ4YCJEWCxtoICJWXH8xqamnBMGPOPJ4g&s=10',
            'serviceID' => 'babydoge',
            'network' => 'bep20',
        ],
        [
            'name' => 'Memecoin',
            'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRbnozpPh5sgbcJ5K3WeY4QCPQ8TOp69lCNMYDVc9mw_A&s=10',
            'serviceID' => 'meme',
            'network' => ['bep20', 'erc20'],
        ],
//        [
//            'name' => 'MAGA (Trump)',
//            'img' => 'https://assets.coingecko.com/coins/images/31489/large/maga.png',
//            'serviceID' => 'trump',
//            'network' => ['bep20', 'sol'],
//        ],
    ],

    'fiat' => [
        [
            'name' => 'Nigerian Naira',
            'img' => 'https://flagcdn.com/w320/ng.png',
            'serviceID' => 'ngn',
        ],
    ],
],


    ];
















//
//return [
//    'wallets' => [
//    [
//        'name' => 'Bitcoin',
//        'img' => 'https://assets.coingecko.com/coins/images/1/large/bitcoin.png',
//        'serviceID' => 'btc',
//        'network' => 'btc',
//    ],
//    [
//        'name' => 'Tron',
//        'img' => 'https://assets.coingecko.com/coins/images/1094/large/tron-logo.png',
//        'serviceID' => 'trx',
//        'network' => 'trc20',
//    ],
//    [
//        'name' => 'Ethereum',
//        'img' => 'https://assets.coingecko.com/coins/images/279/large/ethereum.png',
//        'serviceID' => 'eth',
//        'network' => 'erc20',
//    ],
//    [
//        'name' => 'Solana',
//        'img' => 'https://assets.coingecko.com/coins/images/4128/large/solana.png',
//        'serviceID' => 'sol',
//        'network' => ['solana', 'bep20'],
//    ],
////    [
////        'name' => 'Fantom',
////        'img' => 'https://assets.coingecko.com/coins/images/4001/large/Fantom.png',
////        'serviceID' => 'ftm',
////        'network' => 'bep20',
////    ],
//    [
//        'name' => 'Baby Doge',
//        'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQsNejL_KJJVoZ4YCJEWCxtoICJWXH8xqamnBMGPOPJ4g&s=10',
//        'serviceID' => 'babydoge',
//        'network' => 'bep20',
//    ],
//    [
//        'name' => 'Binance Coin',
//        'img' => 'https://assets.coingecko.com/coins/images/825/large/bnb-icon2_2x.png',
//        'serviceID' => 'bnb',
//        'network' => 'bep20',
//    ],
//    [
//        'name' => 'USD Coin',
//        'img' => 'https://assets.coingecko.com/coins/images/6319/large/usdc.png',
//        'serviceID' => 'usdc',
//         'network' => ['bep20', 'erc20', 'trc20']
//    ],
//    [
//        'name' => 'Memecoin',
//        'img' => config('app.url') . '/assets/images/memecoin.png',
//        'serviceID' => 'meme',
//        'network' => 'bep20',
//    ],
//    [
//        'name' => 'Sui',
//        'img' => 'https://assets.coingecko.com/coins/images/26375/large/sui.png',
//        'serviceID' => 'sui',
//        'network' => 'bep20',
//    ],
//    [
//        'name' => 'Tether USD',
//        'img' => 'https://assets.coingecko.com/coins/images/325/large/Tether.png',
//        'serviceID' => 'usdt',
//        'network' => ['bep20', 'erc20', 'trc20']
//    ],
//    [
//        'name' => 'MAGA (Trump)',
//        'img' => 'https://assets.coingecko.com/coins/images/31489/large/maga.png',
//        'serviceID' => 'trump',
//        'network' => 'bep20',
//    ],
//    [
//        'name' => 'Dogecoin',
//        'img' => 'https://assets.coingecko.com/coins/images/5/large/dogecoin.png',
//        'serviceID' => 'doge',
//        'network' => 'bep20',
//    ],
//
//
//
//
//        ],
//
//    'fiat' => [
//
//        [
//            'name' => 'Nigerian Naira',
//            'img' => "https://flagcdn.com/w320/ng.png",
//            'serviceID' => 'ngn',
//        ],
//
//    ],
//
//
//
//
//
//];


