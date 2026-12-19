<?php

namespace App\Services;

use App\Helpers\Web3Logger;
use App\Models\CryptoToCashDepositAddress;
use App\Models\Settings;
use App\Models\User;
use App\Models\UserCryptoSetting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BreetService
{
    public const PROVIDER = 'breet';

    /**
     * Human-readable coin display names matching Sogo Africa's /crypto/assets schema.
     */
    private const ASSET_DISPLAY_NAMES = [
        'btc'   => 'Bitcoin',
        'eth'   => 'Ethereum',
        'usdt'  => 'Tether',
        'usdc'  => 'USD Coin',
        'bnb'   => 'BNB',
        'sol'   => 'Solana',
        'trx'   => 'Tron',
        'ltc'   => 'Litecoin',
        'bch'   => 'Bitcoin Cash',
        'doge'  => 'Dogecoin',
        'ton'   => 'Toncoin',
        'xrp'   => 'XRP',
        'avax'  => 'Avalanche',
        'pyusd' => 'PayPal USD',
    ];

    /**
     * Preferred default network per asset (matches Sogo Africa's default_network conventions).
     */
    private const PREFERRED_DEFAULT_NETWORKS = [
        'btc'   => 'bitcoin',
        'eth'   => 'erc20',
        'usdt'  => 'trc20',
        'usdc'  => 'erc20',
        'bnb'   => 'bep20',
        'sol'   => 'solana',
        'trx'   => 'trc20',
        'ltc'   => 'litecoin',
        'bch'   => 'bitcoin_cash',
        'doge'  => 'dogecoin',
        'ton'   => 'ton',
        'xrp'   => 'ripple',
        'avax'  => 'avalanche',
        'pyusd' => 'erc20',
    ];

    /**
     * Default native network for single-chain coins when network is omitted.
     */
    private const DEFAULT_NATIVE_NETWORKS = [
        'btc'  => 'bitcoin',
        'eth'  => 'ethereum',
        'sol'  => 'solana',
        'trx'  => 'tron',
        'bnb'  => 'bsc',
        'avax' => 'avalanche',
        'ltc'  => 'litecoin',
        'bch'  => 'bitcoin_cash',
        'doge' => 'dogecoin',
        'ton'  => 'ton',
        'xrp'  => 'ripple',
    ];

    /**
     * Mainnet deposit asset identifiers from docs/Crypto/supported-asset.md.
     */
    private const PRODUCTION_ASSET_MAP = [
        'btc'   => ['bitcoin' => 'BTC'],
        'eth'   => ['ethereum' => 'ETH', 'erc20' => 'ETH'],
        'sol'   => ['solana' => 'SOL'],
        'trx'   => ['tron' => 'TRX', 'trc20' => 'TRX'],
        'bnb'   => ['bsc' => 'BNB_BSC', 'bep20' => 'BNB_BSC'],
        'avax'  => ['avalanche' => 'AVAX'],
        'ltc'   => ['litecoin' => 'LTC'],
        'bch'   => ['bitcoin_cash' => 'BCH'],
        'doge'  => ['dogecoin' => 'DOGE'],
        'ton'   => ['ton' => 'TON'],
        'xrp'   => ['ripple' => 'XRP'],
        'usdt'  => [
            'trc20'   => 'TRX_USDT_S2UZ',
            'erc20'   => 'USDT_ERC20',
            'solana'  => 'SOL_USDT_EWAY',
            'bep20'   => 'USDT_BSC',
            'polygon' => 'USDT_POLYGON',
            'ton'     => 'USDT_TON',
        ],
        'usdc'  => [
            'erc20'    => 'USDC',
            'solana'   => 'SOL_USDC_PTHX',
            'arbitrum' => 'USDC_ARB_3SBJ',
            'base'     => 'USDC_BASECHAIN_ETH_5I5C',
            'polygon'  => 'USDC_POLYGON_NXTB',
        ],
        'pyusd' => [
            'erc20'  => 'PYUSD_ETH',
            'solana' => 'PYUSD_SOL',
        ],
    ];

    /**
     * Sandbox (testnet) deposit asset identifiers from docs/Crypto/supported-asset.md.
     */
    private const SANDBOX_ASSET_MAP = [
        'btc'   => ['bitcoin' => 'BTC_TEST'],
        'eth'   => ['ethereum' => 'ETH_TEST5', 'erc20' => 'ETH_TEST5'],
        'sol'   => ['solana' => 'SOL_TEST'],
        'trx'   => ['tron' => 'TRX_TEST', 'trc20' => 'TRX_TEST'],
        'bnb'   => ['bsc' => 'BNB_TEST', 'bep20' => 'BNB_TEST'],
        'avax'  => ['avalanche' => 'AVAXTEST'],
        'ltc'   => ['litecoin' => 'LTC_TEST'],
        'bch'   => ['bitcoin_cash' => 'BCH_TEST'],
        'doge'  => ['dogecoin' => 'DOGE_TEST'],
        'ton'   => ['ton' => 'TON_TEST'],
        'xrp'   => ['ripple' => 'XRP_TEST'],
        'usdt'  => [
            'trc20'   => 'USDT_TRX_TEST2',
            'erc20'   => 'USDT_ETH_TEST5_WFZR',
            'solana'  => 'USDT_B7ZDHS8D_TOR7',
            'bep20'   => 'USDT_BSC_TEST',
            'polygon' => 'USD_POLYGON_TEST_MUMBAI_QFXA',
            'ton'     => 'USDTTT_TON_TEST',
        ],
        'usdc'  => [
            'erc20'    => 'USDC_ETH_TEST5_0GER',
            'solana'   => 'SOL_USDC_JKVK',
            'arbitrum' => 'USDC_ARB_SEPOLIA_V84S',
            'base'     => 'USDC_BASECHAIN_ETH_TEST5_8SH8',
            'polygon'  => 'USDC_AMOY_POLYGON_TEST_7WWV',
        ],
        'pyusd' => [
            'erc20'  => 'PYUSD_ETH_TEST5_ERQB',
            'solana' => 'PYUSD_SOL_TEST',
        ],
    ];

    /**
     * Common Nigerian NIP bank codes mapped to Breet bank slugs (from GET /payments/banks?currency=ngn).
     */
    private const NIP_CODE_TO_BREET_SLUG = [
        '044'    => 'access-bank',
        '023'    => 'citibank-nigeria',
        '050'    => 'ecobank-nigeria',
        '070'    => 'fidelity-bank',
        '011'    => 'first-bank-of-nigeria',
        '214'    => 'first-city-monument-bank',
        '058'    => 'guaranty-trust-bank',
        '030'    => 'heritage-bank',
        '301'    => 'jaiz-bank',
        '082'    => 'keystone-bank',
        '50211'  => 'kuda-bank',
        '50515'  => 'moniepoint-mfb',
        '999992' => 'paycom',
        '999991' => 'palmpay',
        '076'    => 'polaris-bank',
        '101'    => 'providus-bank',
        '221'    => 'stanbic-ibtc-bank',
        '068'    => 'standard-chartered-bank',
        '232'    => 'sterling-bank',
        '100'    => 'suntrust-bank',
        '032'    => 'union-bank-of-nigeria',
        '033'    => 'united-bank-for-africa',
        '215'    => 'unity-bank',
        '566'    => 'vfd',
        '035'    => 'wema-bank',
        '057'    => 'zenith-bank',
        '565'    => 'carbon',
    ];

    /**
     * Common bank name aliases mapped to Breet bank slugs.
     */
    private const BANK_NAME_ALIASES = [
        'gtbank'        => 'guaranty-trust-bank',
        'gtb'           => 'guaranty-trust-bank',
        'guarantytrust' => 'guaranty-trust-bank',
        'uba'           => 'united-bank-for-africa',
        'fcmb'          => 'first-city-monument-bank',
        'firstbank'     => 'first-bank-of-nigeria',
        'opay'          => 'paycom',
        'paycom'        => 'paycom',
        'palmpay'       => 'palmpay',
        'kuda'          => 'kuda-bank',
        'moniepoint'    => 'moniepoint-mfb',
        'access'        => 'access-bank',
        'zenith'        => 'zenith-bank',
        'stanbic'       => 'stanbic-ibtc-bank',
        'wema'          => 'wema-bank',
        'sterling'      => 'sterling-bank',
        'fidelity'      => 'fidelity-bank',
        'unionbank'     => 'union-bank-of-nigeria',
        'polaris'       => 'polaris-bank',
        'ecobank'       => 'ecobank-nigeria',
        'keystone'      => 'keystone-bank',
        'unitybank'     => 'unity-bank',
        'providus'      => 'providus-bank',
        'jaiz'          => 'jaiz-bank',
        'vfd'           => 'vfd',
        'carbon'        => 'carbon',
    ];

    private string $baseUrl;
    private string $appId;
    private string $appSecret;
    private string $environment;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl     = rtrim((string) config('services.breet.base_url', 'https://api.breet.io/v1/'), '/');
        $this->appId       = (string) config('services.breet.app_id', '');
        $this->appSecret   = (string) config('services.breet.app_secret', '');
        $this->environment = strtolower((string) config('services.breet.env', 'sandbox')) === 'production'
            ? 'production'
            : 'sandbox';
        $this->timeout     = (int) config('services.breet.timeout', 30);
    }

    /**
     * Fetch supported deposit assets from Breet (GET /trades/assets)
     * and normalize to Sogo Africa's exact /available/networks response schema
     * so mobile clients require zero changes when switching providers.
     */
    public function getCryptoAssets(): array
    {
        $response = $this->sendRequest('GET', '/trades/assets');

        if (!$response['ok']) {
            return [
                'statusCode' => $response['statusCode'],
                'message'    => $response['body']['message'] ?? 'Failed to retrieve crypto assets',
                'data'       => [],
            ];
        }

        $rawAssets     = $this->extractListData($response['body']);
        $feePercentage = (float) Settings::get('crypto_to_cash_percentage', '0.5');
        $feeRate       = round($feePercentage / 100, 6);
        $grouped       = [];

        foreach ($rawAssets as $item) {
            if (!is_array($item)) {
                continue;
            }

            if (array_key_exists('isActive', $item) && !$item['isActive']) {
                continue;
            }

            $parsed  = $this->parseCatalogAssetItem($item);
            $asset   = strtolower(trim((string) $parsed['asset']));
            $network = $this->normalizeClientNetwork((string) $parsed['network']);

            if ($asset === '') {
                continue;
            }

            $minUsd = isset($item['minimum']) && is_numeric($item['minimum'])
                ? (float) $item['minimum']
                : null;

            if (!isset($grouped[$asset])) {
                $grouped[$asset] = [
                    'symbol'          => $asset,
                    'name'            => self::ASSET_DISPLAY_NAMES[$asset] ?? strtoupper($asset),
                    'logo_url'        => $item['icon'] ?? null,
                    'networks'        => [],
                    'default_network' => null,
                    'min_deposit_usd' => $minUsd,
                    'min_fee_enabled' => false,
                    'min_fee_ngn'     => null,
                    'fee_tiers'       => [
                        [
                            'min_usd'     => 0,
                            'max_usd'     => null,
                            'fee_rate'    => $feeRate,
                            'fee_percent' => $feePercentage,
                        ],
                    ],
                ];
            }

            if (empty($grouped[$asset]['logo_url']) && !empty($item['icon'])) {
                $grouped[$asset]['logo_url'] = $item['icon'];
            }

            if ($minUsd !== null) {
                if ($grouped[$asset]['min_deposit_usd'] === null || $minUsd < $grouped[$asset]['min_deposit_usd']) {
                    $grouped[$asset]['min_deposit_usd'] = $minUsd;
                }
            }

            if ($network !== '' && !in_array($network, $grouped[$asset]['networks'], true)) {
                $grouped[$asset]['networks'][] = $network;
            }
        }

        foreach ($grouped as $asset => &$entry) {
            $preferred = self::PREFERRED_DEFAULT_NETWORKS[$asset] ?? null;
            if ($preferred !== null && in_array($preferred, $entry['networks'], true)) {
                $entry['default_network'] = $preferred;
            } else {
                $entry['default_network'] = $entry['networks'][0] ?? null;
            }
        }
        unset($entry);

        return [
            'statusCode' => 200,
            'message'    => 'Crypto assets retrieved successfully',
            'data'       => array_values($grouped),
        ];
    }

    /**
     * Normalize Breet network slugs to match Sogo Africa's network slugs (e.g. bsc -> bep20, ethereum -> erc20).
     */
    private function normalizeClientNetwork(string $network): string
    {
        $n = strtolower(trim($network));

        return match ($n) {
            'bsc'      => 'bep20',
            'ethereum' => 'erc20',
            'tron'     => 'trc20',
            default    => $n,
        };
    }

    /**
     * Fetch live exchange rate and NGN payout calculation using Breet's
     * POST /trades/sell/rate-calculator/{assetId} endpoint.
     */
    public function getCryptoAssetRate(string $asset, ?float $amount = null): array
    {
        $normalizedAsset = strtolower(trim($asset));
        $catalogAsset    = $this->findCatalogAsset($normalizedAsset, null);

        if (!$catalogAsset) {
            return [
                'statusCode' => 404,
                'message'    => "Asset '{$normalizedAsset}' is not supported or currently inactive.",
                'data'       => [],
            ];
        }

        $assetObjectId = (string) $catalogAsset['id'];
        $calcResponse  = $this->sendRequest(
            'POST',
            "/trades/sell/rate-calculator/{$assetObjectId}",
            [
                'amountInUSD' => 1,
                'currency'    => 'ngn',
            ]
        );

        if (!$calcResponse['ok']) {
            return [
                'statusCode' => $calcResponse['statusCode'],
                'message'    => $calcResponse['body']['message'] ?? 'Failed to fetch asset rate',
                'data'       => [],
            ];
        }

        $calcData     = is_array($calcResponse['body']['data'] ?? null) ? $calcResponse['body']['data'] : [];
        $ngnPerUsd    = isset($calcData['rate']) && is_numeric($calcData['rate']) ? (float) $calcData['rate']
            : (isset($calcData['NGNAmount']) && is_numeric($calcData['NGNAmount']) ? (float) $calcData['NGNAmount'] : 0.0);
        $cryptoPerUsd = isset($calcData['cryptoAmount']) && is_numeric($calcData['cryptoAmount'])
            ? (float) $calcData['cryptoAmount']
            : 0.0;

        if ($ngnPerUsd <= 0 || $cryptoPerUsd <= 0) {
            return [
                'statusCode' => 502,
                'message'    => 'Invalid rate calculation returned by provider.',
                'data'       => [],
            ];
        }

        // 1 USD = $cryptoPerUsd units of crypto => 1 unit of crypto = (1 / $cryptoPerUsd) USD
        $usdPricePerUnit = 1 / $cryptoPerUsd;
        $ngnRatePerUnit  = round($usdPricePerUnit * $ngnPerUsd, 2);
        $feePercentage   = (float) Settings::get('crypto_to_cash_percentage', '0.5');
        $feeRate         = round($feePercentage / 100, 6);

        // Matches Sogo Africa's exact /crypto/assets/{asset}/rate response schema
        $data = [
            'asset'        => $normalizedAsset,
            'rate'         => (string) $ngnRatePerUnit,
            'usd_ngn_rate' => $ngnPerUsd,
            'fee_rate'     => $feeRate,
            'fee_percent'  => $feePercentage,
        ];

        if ($amount !== null && $amount > 0) {
            $usdValue  = $amount * $usdPricePerUnit;
            $grossNgn  = round($usdValue * $ngnPerUsd, 2);
            $feeNgn    = round($grossNgn * ($feePercentage / 100), 2);
            $netPayout = round($grossNgn - $feeNgn, 2);

            $data['crypto_amount']     = (string) $amount;
            $data['estimated_ngn']     = $grossNgn;
            $data['fee_ngn']           = $feeNgn;
            $data['user_receives_ngn'] = $netPayout;
        }

        return [
            'statusCode' => 200,
            'message'    => 'Crypto rate retrieved successfully',
            'data'       => $data,
        ];
    }

    /**
     * Retrieve or generate a permanent user-specific Breet deposit address.
     *
     * Uses the asset's MongoDB `id` returned by GET /trades/assets in
     * POST /trades/sell/assets/{id}/generate-address.
     */
    public function generateDepositAddress(string $asset, ?string $network = null, ?int $userId = null): CryptoToCashDepositAddress
    {
        $userId = $userId ?? Auth::id();
        if (!$userId) {
            throw new \RuntimeException('Authenticated user is required to generate a deposit address.', 401);
        }

        $preNormAsset   = strtolower(trim($asset));
        $preNormNetwork = $this->normalizeNetwork($network, $preNormAsset);

        // 1. Fast-path reuse of existing active Breet address for this user (zero external API calls)
        if ($preNormAsset !== '' && $preNormNetwork !== '') {
            $existingFast = $this->findActiveUserAddress($userId, $preNormAsset, $preNormNetwork);
            if ($existingFast) {
                return $existingFast;
            }
        }

        $catalogAsset    = $this->findCatalogAsset($asset, $network);
        $parsed          = $catalogAsset
            ? $this->parseCatalogAssetItem($catalogAsset)
            : $this->resolveStaticAssetFallback($asset, $network);

        $normAsset       = $parsed['asset'];
        $normNetwork     = $parsed['network'];
        $assetObjectId   = $catalogAsset ? (string) $catalogAsset['id'] : $parsed['breet_asset_id'];
        $assetIdentifier = $catalogAsset ? (string) ($catalogAsset['identifier'] ?? $assetObjectId) : $parsed['breet_asset_id'];
        $label           = $this->buildUserLabel($userId);

        Web3Logger::log('[BREET-DEPOSIT-ADDRESS-INIT] Looking up user deposit address.', [
            'user_id'          => $userId,
            'asset'            => $normAsset,
            'network'          => $normNetwork,
            'breet_asset_id'   => $assetObjectId,
            'breet_identifier' => $assetIdentifier,
        ]);

        // Secondary DB check in case network was inferred from catalog
        $existing = $this->findActiveUserAddress($userId, $normAsset, $normNetwork);
        if ($existing) {
            return $existing;
        }

        // 2. Atomic lock per (user, asset, network) to prevent concurrent double generation
        $lockKey = "breet:deposit-address:{$userId}:{$normAsset}:{$normNetwork}";

        return Cache::lock($lockKey, 15)->block(10, function () use (
            $userId,
            $normAsset,
            $normNetwork,
            $assetObjectId,
            $assetIdentifier,
            $label
        ) {
            $existingInsideLock = $this->findActiveUserAddress($userId, $normAsset, $normNetwork);
            if ($existingInsideLock) {
                return $existingInsideLock;
            }

            $generatePayload = ['label' => $label];
            $autoSettlementEnabled = false;
            $linkedBankId = null;

            $userSetting = UserCryptoSetting::where('user_id', $userId)->first();
            if ($this->wantsExternalBankAutoSettlement($userSetting)) {
                $linkedBankId = $this->resolveBreetBankId($userSetting->bank_code, $userSetting->bank_name);

                if (!$linkedBankId) {
                    throw new \RuntimeException(
                        'Unable to match your saved bank account to a Breet-supported bank for auto-settlement.',
                        422
                    );
                }

                $generatePayload['bankId']         = $linkedBankId;
                $generatePayload['accountNumber']  = (string) $userSetting->account_number;
                $generatePayload['narration']      = $this->buildSettlementNarration();
                $generatePayload['autoSettlement'] = true;
                $autoSettlementEnabled             = true;
            } else {
                $generatePayload['autoSettlement'] = false;
            }

            $response = $this->sendRequest(
                'POST',
                "/trades/sell/assets/{$assetObjectId}/generate-address",
                $generatePayload
            );

            $body         = $response['body'];
            $responseData = is_array($body['data'] ?? null) ? $body['data'] : $body;
            $address      = $responseData['address'] ?? $responseData['walletAddress'] ?? null;

            if (!$response['ok'] || !is_string($address) || trim($address) === '') {
                $errorMessage = $body['message'] ?? 'Unable to generate deposit address from Breet.';

                Web3Logger::error('[BREET-DEPOSIT-ADDRESS-FAILED] Provider did not return a valid address.', [
                    'user_id'        => $userId,
                    'asset'          => $normAsset,
                    'network'        => $normNetwork,
                    'breet_asset_id' => $assetObjectId,
                    'status_code'    => $response['statusCode'],
                    'message'        => $errorMessage,
                ]);

                $code = ($response['statusCode'] >= 400 && $response['statusCode'] < 600)
                    ? $response['statusCode']
                    : 400;

                throw new \RuntimeException($errorMessage, $code);
            }

            $address = trim($address);

            // 3. Cross-user ownership guard: never assign an address already belonging to another user
            $conflictingOwner = CryptoToCashDepositAddress::where('provider', self::PROVIDER)
                ->where('address', $address)
                ->where('user_id', '!=', $userId)
                ->first();

            if ($conflictingOwner) {
                Web3Logger::error('[BREET-DEPOSIT-ADDRESS-CONFLICT] Provider returned an address owned by another user.', [
                    'requesting_user_id' => $userId,
                    'existing_user_id'   => $conflictingOwner->user_id,
                    'asset'              => $normAsset,
                    'network'            => $normNetwork,
                ]);

                throw new \RuntimeException('Deposit address ownership conflict detected.', 409);
            }

            $providerWalletId = isset($responseData['id']) ? (string) $responseData['id']
                : (isset($responseData['_id']) ? (string) $responseData['_id'] : null);
            $destinationTag   = $responseData['destinationTag']
                ?? $responseData['destination_tag']
                ?? $responseData['memo']
                ?? $responseData['tag']
                ?? null;

            try {
                return DB::transaction(function () use (
                    $userId,
                    $normAsset,
                    $normNetwork,
                    $assetIdentifier,
                    $assetObjectId,
                    $providerWalletId,
                    $address,
                    $destinationTag,
                    $label,
                    $responseData,
                    $autoSettlementEnabled,
                    $linkedBankId
                ) {
                    return CryptoToCashDepositAddress::updateOrCreate(
                        [
                            'provider' => self::PROVIDER,
                            'user_id'  => $userId,
                            'asset'    => $normAsset,
                            'network'  => $normNetwork,
                        ],
                        [
                            'provider_wallet_id' => $providerWalletId,
                            'provider_asset_id'  => $assetIdentifier,
                            'address'            => $address,
                            'destination_tag'    => $destinationTag !== null ? (string) $destinationTag : null,
                            'label'              => $label,
                            'idempotency_key'    => Str::uuid()->toString(),
                            'is_active'          => true,
                            'raw_response'       => array_merge($responseData, [
                                'breet_asset_object_id'   => $assetObjectId,
                                'breet_identifier'        => $assetIdentifier,
                                'auto_settlement_enabled' => $autoSettlementEnabled,
                                'breet_bank_id'           => $linkedBankId,
                            ]),
                        ]
                    );
                });
            } catch (UniqueConstraintViolationException $e) {
                $existingAfterRace = $this->findActiveUserAddress($userId, $normAsset, $normNetwork);
                if ($existingAfterRace) {
                    return $existingAfterRace;
                }

                throw $e;
            }
        });
    }

    /**
     * Simulate an incoming sandbox deposit using POST /trades/sell/mock-trade.
     * Only available when X-Breet-Env is 'sandbox'.
     */
    public function simulateCryptoDeposit(
        string $asset,
        float $cryptoAmount,
        string $testReference,
        ?string $network = null,
        ?string $scenario = null
    ): array {
        if ($this->environment !== 'sandbox') {
            throw new \RuntimeException('Mock trade is only allowed in the Breet sandbox environment.', 403);
        }

        $userId = Auth::id();
        if (!$userId) {
            throw new \RuntimeException('Authenticated user is required to simulate a deposit.', 401);
        }

        // Ensure the user has a Breet deposit address for this asset/network
        $depositAddress = $this->generateDepositAddress($asset, $network, $userId);
        $identifier     = $depositAddress->provider_asset_id;

        if (!$identifier) {
            $catalog    = $this->findCatalogAsset($asset, $network);
            $identifier = $catalog['identifier'] ?? null;
        }

        if (!$identifier) {
            throw new \RuntimeException('Unable to resolve Breet asset identifier for mock deposit.', 422);
        }

        // Estimate amountInUSD from rate calculator (fallback to cryptoAmount for stablecoins)
        $amountInUsd = $this->estimateUsdAmount($asset, $cryptoAmount);

        $payload = [
            'walletAddress'  => $depositAddress->address,
            'asset'          => $identifier,
            'amountInUSD'    => $amountInUsd,
            'cryptoReceived' => $cryptoAmount,
            'reference'      => $testReference,
            'txHash'         => '0xmock' . md5($testReference . ':' . $depositAddress->address),
        ];

        if ($scenario !== null && $scenario !== '') {
            $payload['scenario'] = $scenario;
        }

        $response = $this->sendRequest('POST', '/trades/sell/mock-trade', $payload);

        if (!$response['ok']) {
            $code = ($response['statusCode'] >= 400 && $response['statusCode'] < 600)
                ? $response['statusCode']
                : 400;

            throw new \RuntimeException(
                $response['body']['message'] ?? 'Failed to initiate Breet mock deposit.',
                $code
            );
        }

        return [
            'statusCode' => $response['statusCode'],
            'message'    => $response['body']['message'] ?? 'Mock trade initiated',
            'data'       => [
                'wallet_address' => $depositAddress->address,
                'asset'          => $depositAddress->asset,
                'network'        => $depositAddress->network,
                'crypto_amount'  => $cryptoAmount,
                'amount_in_usd'  => $amountInUsd,
                'reference'      => $testReference,
                'tx_hash'        => $payload['txHash'],
            ],
        ];
    }

    /**
     * Fetch a single deposit transaction by ID (GET /trades/transactions/{id}).
     * Used for defence-in-depth webhook verification and reconciliation.
     */
    public function fetchTransactionById(string $tradeId): ?array
    {
        $response = $this->sendRequest('GET', '/trades/transactions/' . urlencode($tradeId));

        if (!$response['ok']) {
            return null;
        }

        $body = $response['body'];

        return is_array($body['data'] ?? null) ? $body['data'] : $body;
    }

    /**
     * Fetch Breet-supported banks (GET /payments/banks?currency=ngn).
     */
    public function fetchBanks(string $currency = 'ngn'): array
    {
        $response = $this->sendRequest('GET', '/payments/banks', [
            'currency' => strtolower($currency),
        ]);

        if (!$response['ok']) {
            return [];
        }

        return $this->extractListData($response['body']);
    }

    /**
     * Resolve a local bank_code / bank_name to Breet's bank ID from GET /payments/banks.
     */
    public function resolveBreetBankId(?string $bankCode, ?string $bankName = null, string $currency = 'ngn'): ?string
    {
        $banks = $this->fetchBanks($currency);
        if (empty($banks)) {
            return null;
        }

        $cleanCode = trim((string) $bankCode);
        $cleanName = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $bankName));

        // 1. Direct Breet bank ID match
        if ($cleanCode !== '') {
            foreach ($banks as $bank) {
                if (isset($bank['id']) && (string) $bank['id'] === $cleanCode) {
                    return (string) $bank['id'];
                }
            }
        }

        // 2. Match via NIP code -> Breet slug map
        $targetSlug = self::NIP_CODE_TO_BREET_SLUG[$cleanCode]
            ?? self::BANK_NAME_ALIASES[$cleanName]
            ?? null;

        if ($targetSlug !== null) {
            foreach ($banks as $bank) {
                if (isset($bank['slug']) && strtolower((string) $bank['slug']) === $targetSlug) {
                    return (string) $bank['id'];
                }
            }
        }

        // 3. Match by normalized bank name or slug
        if ($cleanName !== '') {
            foreach ($banks as $bank) {
                $candidateName = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($bank['name'] ?? '')));
                $candidateSlug = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($bank['slug'] ?? '')));

                if ($candidateName === $cleanName || $candidateSlug === $cleanName) {
                    return (string) $bank['id'];
                }
            }
        }

        return null;
    }

    /**
     * Update linked bank and auto-settlement flag for an existing Breet wallet
     * (PUT /trades/wallets/{id}/bank).
     */
    public function updateWalletBank(string $walletId, string $bankId, string $accountNumber, bool $autoSettlement = true, ?string $narration = null): array
    {
        $response = $this->sendRequest('PUT', '/trades/wallets/' . urlencode($walletId) . '/bank', [
            'id'             => $bankId,
            'accountNumber'  => $accountNumber,
            'narration'      => mb_substr($narration ?: $this->buildSettlementNarration(), 0, 32),
            'autoSettlement' => $autoSettlement,
        ]);

        return [
            'ok'         => $response['ok'],
            'statusCode' => $response['statusCode'],
            'message'    => $response['body']['message'] ?? '',
            'data'       => $response['body']['data'] ?? [],
        ];
    }

    /**
     * Enable or disable auto-settlement on an existing Breet wallet
     * (PUT /trades/wallets/{id}/auto-settlement).
     */
    public function setWalletAutoSettlement(string $walletId, bool $enabled): array
    {
        $response = $this->sendRequest('PUT', '/trades/wallets/' . urlencode($walletId) . '/auto-settlement', [
            'autoSettlement' => $enabled,
        ]);

        return [
            'ok'         => $response['ok'],
            'statusCode' => $response['statusCode'],
            'message'    => $response['body']['message'] ?? '',
            'data'       => $response['body']['data'] ?? [],
        ];
    }

    /**
     * Sync a user's crypto settlement preference (in_app vs external_bank)
     * across all of their active Breet deposit wallet addresses.
     */
    public function syncUserAutoSettlement(User $user, UserCryptoSetting $setting): void
    {
        $wallets = CryptoToCashDepositAddress::where('provider', self::PROVIDER)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereNotNull('provider_wallet_id')
            ->get();

        if ($wallets->isEmpty()) {
            return;
        }

        $wantsBank = $this->wantsExternalBankAutoSettlement($setting);
        $bankId    = null;

        if ($wantsBank) {
            $bankId = $this->resolveBreetBankId($setting->bank_code, $setting->bank_name);
            if (!$bankId) {
                throw new \RuntimeException(
                    'Unable to match selected bank to a Breet-supported bank for auto-settlement.',
                    422
                );
            }
        }

        foreach ($wallets as $wallet) {
            $walletId = (string) $wallet->provider_wallet_id;

            if ($wantsBank) {
                $res = $this->updateWalletBank(
                    $walletId,
                    $bankId,
                    (string) $setting->account_number,
                    true
                );
            } else {
                $res = $this->setWalletAutoSettlement($walletId, false);
            }

            if (!$res['ok']) {
                Web3Logger::error('[BREET-AUTO-SETTLEMENT-SYNC-FAILED] Failed to sync wallet auto-settlement.', [
                    'user_id'     => $user->id,
                    'wallet_id'   => $walletId,
                    'wants_bank'  => $wantsBank,
                    'status_code' => $res['statusCode'],
                    'message'     => $res['message'],
                ]);

                throw new \RuntimeException(
                    $res['message'] ?: 'Failed to sync Breet auto-settlement settings.',
                    $res['statusCode'] >= 400 && $res['statusCode'] < 600 ? $res['statusCode'] : 502
                );
            }

            $raw = is_array($wallet->raw_response) ? $wallet->raw_response : [];
            $wallet->update([
                'raw_response' => array_merge($raw, [
                    'auto_settlement_enabled' => $wantsBank,
                    'breet_bank_id'           => $wantsBank ? $bankId : null,
                ]),
            ]);
        }
    }

    private function wantsExternalBankAutoSettlement(?UserCryptoSetting $setting): bool
    {
        return $setting !== null
            && $setting->settlement_destination === 'external_bank'
            && !empty($setting->account_number)
            && (!empty($setting->bank_code) || !empty($setting->bank_name));
    }

    private function buildSettlementNarration(): string
    {
        return mb_substr((string) config('app.name', 'ReonCash') . ' crypto payout', 0, 32);
    }

    /**
     * Resolve a below-minimum flagged deposit by paying the resolution fee
     * (POST /trades/sells/sell/{id}/complete).
     */
    public function completeFlaggedDeposit(string $tradeId): array
    {
        $response = $this->sendRequest('POST', '/trades/sells/sell/' . urlencode($tradeId) . '/complete');

        return [
            'statusCode' => $response['statusCode'],
            'success'    => $response['ok'],
            'message'    => $response['body']['message'] ?? ($response['ok'] ? 'Sell completed successfully' : 'Failed to complete flagged deposit'),
            'data'       => $response['body']['data'] ?? [],
        ];
    }

    /**
     * Build the deterministic Breet wallet label for a user.
     */
    public function buildUserLabel(int $userId): string
    {
        return "user-{$userId}";
    }

    /**
     * Parse a user ID from a Breet wallet label (e.g. "user-12345" or Breet's
     * partner-prefixed format "Partner_B-4C1HHSM5_user-12345").
     */
    public function parseUserIdFromLabel(?string $label): ?int
    {
        if (!$label) {
            return null;
        }

        if (preg_match('/(?:^|_)user-(\d+)$/', trim($label), $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * Reverse-map a Breet asset identifier (mainnet or testnet) to normalized [asset, network].
     *
     * @return array{asset: string, network: string}
     */
    public function parseBreetAsset(string $breetAssetIdentifier, ?string $symbol = null, ?string $name = null, ?string $rawNetwork = null, ?string $rawType = null): array
    {
        $upperId = strtoupper(trim($breetAssetIdentifier));

        foreach ([self::PRODUCTION_ASSET_MAP, self::SANDBOX_ASSET_MAP] as $map) {
            foreach ($map as $asset => $networks) {
                foreach ($networks as $network => $mappedId) {
                    if (strtoupper($mappedId) === $upperId) {
                        return ['asset' => $asset, 'network' => $network];
                    }
                }
            }
        }

        $fallbackAsset = strtolower(trim((string) ($symbol ?: explode('_', $upperId)[0])));

        if ($rawType && in_array(strtoupper($rawType), ['ERC20', 'TRC20', 'BEP20'], true)) {
            return [
                'asset'   => $fallbackAsset,
                'network' => strtolower($rawType),
            ];
        }

        if ($rawNetwork) {
            return [
                'asset'   => $fallbackAsset,
                'network' => $this->normalizeNetwork($rawNetwork, $fallbackAsset),
            ];
        }

        return [
            'asset'   => $fallbackAsset,
            'network' => $this->inferNetworkFromNameOrId($fallbackAsset, $upperId, $name),
        ];
    }

    /**
     * Look up an active asset object (including its MongoDB `id` and `identifier`)
     * from Breet's GET /trades/assets catalog.
     */
    private function findCatalogAsset(string $asset, ?string $network): ?array
    {
        $normAsset   = strtolower(trim($asset));
        $normNetwork = $this->normalizeNetwork($network, $normAsset);

        $response = $this->sendRequest('GET', '/trades/assets');
        if (!$response['ok']) {
            return null;
        }

        $rawAssets = $this->extractListData($response['body']);
        $firstMatchForAsset = null;

        foreach ($rawAssets as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }
            if (array_key_exists('isActive', $item) && !$item['isActive']) {
                continue;
            }

            $parsed = $this->parseCatalogAssetItem($item);
            if ($parsed['asset'] !== $normAsset) {
                continue;
            }

            if ($firstMatchForAsset === null) {
                $firstMatchForAsset = $item;
            }

            if ($normNetwork === '' || $parsed['network'] === $normNetwork) {
                return $item;
            }
        }

        // If caller omitted network, fall back to the first active catalog match for the asset
        if ($network === null || trim($network) === '') {
            return $firstMatchForAsset;
        }

        return null;
    }

    private function parseCatalogAssetItem(array $item): array
    {
        $identifier = (string) ($item['identifier'] ?? $item['id'] ?? '');

        return $this->parseBreetAsset(
            $identifier,
            $item['symbol'] ?? null,
            $item['name'] ?? null,
            $item['network'] ?? null,
            $item['type'] ?? null
        );
    }

    /**
     * Fallback asset resolution when GET /trades/assets is unavailable.
     *
     * @return array{asset: string, network: string, breet_asset_id: string}
     */
    private function resolveStaticAssetFallback(string $asset, ?string $network = null): array
    {
        $normAsset   = strtolower(trim($asset));
        $normNetwork = $this->normalizeNetwork($network, $normAsset);

        $map = $this->environment === 'production'
            ? self::PRODUCTION_ASSET_MAP
            : self::SANDBOX_ASSET_MAP;

        if (isset($map[$normAsset][$normNetwork])) {
            return [
                'asset'          => $normAsset,
                'network'        => $normNetwork,
                'breet_asset_id' => $map[$normAsset][$normNetwork],
            ];
        }

        if (isset($map[$normAsset]) && count($map[$normAsset]) === 1) {
            $onlyNetwork = array_key_first($map[$normAsset]);

            return [
                'asset'          => $normAsset,
                'network'        => $onlyNetwork,
                'breet_asset_id' => $map[$normAsset][$onlyNetwork],
            ];
        }

        $supportedNetworks = isset($map[$normAsset]) ? implode(', ', array_keys($map[$normAsset])) : 'none';

        throw new \InvalidArgumentException(
            "Unsupported Breet asset/network combination: {$normAsset}" . ($normNetwork ? " ({$normNetwork})" : '') . ". Supported networks: {$supportedNetworks}.",
            422
        );
    }

    private function estimateUsdAmount(string $asset, float $cryptoAmount): float
    {
        $normAsset = strtolower(trim($asset));
        if (in_array($normAsset, ['usdt', 'usdc', 'pyusd'], true)) {
            return round($cryptoAmount, 2);
        }

        $rateRes = $this->getCryptoAssetRate($normAsset, $cryptoAmount);
        if (($rateRes['statusCode'] ?? 0) === 200 && !empty($rateRes['data']['usd_amount'])) {
            return (float) $rateRes['data']['usd_amount'];
        }

        return round(max($cryptoAmount, 1.0), 2);
    }

    private function findActiveUserAddress(int $userId, string $asset, string $network): ?CryptoToCashDepositAddress
    {
        return CryptoToCashDepositAddress::where('provider', self::PROVIDER)
            ->where('user_id', $userId)
            ->where('asset', $asset)
            ->where('network', $network)
            ->where('is_active', true)
            ->first();
    }

    private function normalizeNetwork(?string $network, string $asset): string
    {
        $raw = strtolower(trim((string) $network));

        if ($raw === '') {
            return self::DEFAULT_NATIVE_NETWORKS[$asset] ?? '';
        }

        $isToken = in_array($asset, ['usdt', 'usdc', 'pyusd'], true);

        return match ($raw) {
            'trc20', 'trc-20', 'tron', 'trx'                     => $isToken ? 'trc20' : 'tron',
            'erc20', 'erc-20', 'ethereum', 'eth'                 => $isToken ? 'erc20' : 'ethereum',
            'bep20', 'bep-20', 'bsc', 'bnb', 'bnb_bsc'           => $isToken ? 'bep20' : 'bsc',
            'sol', 'solana'                                      => 'solana',
            'matic', 'polygon', 'pol'                            => 'polygon',
            'arb', 'arbitrum'                                    => 'arbitrum',
            'base', 'basechain'                                  => 'base',
            'ton'                                                => 'ton',
            'btc', 'bitcoin'                                     => 'bitcoin',
            'ltc', 'litecoin'                                    => 'litecoin',
            'bch', 'bitcoin_cash', 'bitcoincash', 'bitcoin-cash' => 'bitcoin_cash',
            'doge', 'dogecoin'                                   => 'dogecoin',
            'xrp', 'ripple'                                      => 'ripple',
            'avax', 'avalanche'                                  => 'avalanche',
            default                                              => $raw,
        };
    }

    private function inferNetworkFromNameOrId(string $asset, string $upperId, ?string $name): string
    {
        $haystack = strtoupper($upperId . ' ' . ($name ?? ''));

        if (str_contains($haystack, 'TRC20') || str_contains($haystack, 'TRX') || str_contains($haystack, 'TRON')) {
            return in_array($asset, ['usdt', 'usdc', 'pyusd'], true) ? 'trc20' : 'tron';
        }
        if (str_contains($haystack, 'ERC20') || str_contains($haystack, 'ETH')) {
            return in_array($asset, ['usdt', 'usdc', 'pyusd'], true) ? 'erc20' : 'ethereum';
        }
        if (str_contains($haystack, 'BSC') || str_contains($haystack, 'BEP20') || str_contains($haystack, 'BNB')) {
            return in_array($asset, ['usdt', 'usdc', 'pyusd'], true) ? 'bep20' : 'bsc';
        }
        if (str_contains($haystack, 'SOL')) {
            return 'solana';
        }
        if (str_contains($haystack, 'POLYGON') || str_contains($haystack, 'MATIC')) {
            return 'polygon';
        }
        if (str_contains($haystack, 'ARB')) {
            return 'arbitrum';
        }
        if (str_contains($haystack, 'BASE')) {
            return 'base';
        }
        if (str_contains($haystack, 'TON')) {
            return 'ton';
        }

        return self::DEFAULT_NATIVE_NETWORKS[$asset] ?? $asset;
    }

    private function extractListData(array $body): array
    {
        if (isset($body['data']) && is_array($body['data'])) {
            return array_is_list($body['data']) ? $body['data'] : ($body['data']['assets'] ?? []);
        }

        return array_is_list($body) ? $body : [];
    }

    /**
     * Execute an authenticated HTTP request against the Breet API.
     *
     * @return array{ok: bool, statusCode: int, body: array}
     */
    private function sendRequest(string $method, string $path, array $payload = []): array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');

        try {
            $request = Http::timeout($this->timeout)
                ->acceptJson()
                ->asJson()
                ->withHeaders([
                    'x-app-id'     => $this->appId,
                    'x-app-secret' => $this->appSecret,
                    'X-Breet-Env'  => $this->environment,
                ]);

            $response = match (strtoupper($method)) {
                'GET'   => $request->get($url, $payload),
                'POST'  => $request->post($url, $payload),
                'PUT'   => $request->put($url, $payload),
                default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
            };

            $decoded = $response->json();

            return [
                'ok'         => $response->successful(),
                'statusCode' => $response->status(),
                'body'       => is_array($decoded) ? $decoded : [],
            ];
        } catch (\Throwable $e) {
            Web3Logger::error('[BREET-API-ERROR] HTTP request failed.', [
                'method'  => $method,
                'path'    => $path,
                'message' => $e->getMessage(),
            ]);

            return [
                'ok'         => false,
                'statusCode' => 502,
                'body'       => ['message' => 'Unable to reach Breet service at this time.'],
            ];
        }
    }
}
