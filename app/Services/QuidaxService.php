<?php

namespace App\Services;

use App\Exceptions\APIException;
use App\Helpers\Web3Logger;
use App\Models\CryptoProvider;
use App\Models\QuidaxPaymentAddress;
use App\Models\QuidaxAccount;
use App\Models\QuidaxWallet;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class QuidaxService
{
    protected string $baseUrl;
    protected string $secretKey;
    /**
     * @var array|array[]
     */
    private array $wallets;
    /**
     * @var \Illuminate\Config\Repository|\Illuminate\Contracts\Foundation\Application|\Illuminate\Foundation\Application|mixed|object|null
     */
    private mixed $fiatWallets;


    public function __construct()
    {
        #   Quidax production API base URL is https:#  www.quidax.com/api/v1
        $this->baseUrl = rtrim(config('services.quidax.base_url'), '/');
        $this->secretKey = config('services.quidax.secret_key');
        $this->api_key = config('services.quidax.api_key');

        $this->wallets =  config('crypto.wallets');
        $this->fiatWallets   = config('crypto.fiat');
    }

    /**
     * Send an authenticated API request to Quidax.
     *
     * @param string $endpoint The endpoint path (e.g., '/users' or '/users/me/wallets')
     * @param array $data Request body parameters
     * @param string $method HTTP Method (GET, POST, PUT, PATCH)
     * @return array
     */

    public function makeApiCall(string $endpoint, array $data = [], string $method = 'POST'): array
    {
        try {
            $method = strtoupper($method);

            $headers = [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Accept'        => 'application/json',
            ];

            if ($method !== 'GET') {
                $headers['Content-Type'] = 'application/json';
            }

            $http = Http::timeout(20)->connectTimeout(5)->withHeaders($headers);

            $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');

            $response = match ($method) {
                'POST'  => $http->post($url, $data),
                'PATCH' => $http->patch($url, $data),
                'PUT'   => $http->put($url, $data),
                'GET'   => empty($data) ? $http->get($url) : $http->get($url, $data),
                default => throw new APIException("Unsupported HTTP method: {$method}")
            };

            $json = $response->json();

            if ($response->successful()) {
                return [
                    'success'     => true,
                    'data'        => $json,
                    'status_code' => $response->status(),
                ];
            }

            if (!is_array($json)) {
                Web3Logger::log("Quidax non-JSON error ({$response->status()}) on {$url}: " . substr($response->body(), 0, 500));
            }

            return [
                'success'     => false,
                'message'     => data_get($json, 'message', 'Unable to process request, try again later'),
                'data'        => $json,
                'status_code' => $response->status(),
            ];

        } catch (\Exception $e) {
            Web3Logger::log('Quidax API call failed: ' . $e->getMessage());

            return [
                'success'     => false,
                'message'     => 'Unable to connect, try again later',
                'status_code' => 500,
            ];
        }
    }

    /**
     * Call Quidax API to provision the Sub-account profile.
     */
    public function createQuidaxSubAccount(User $user): array
    {
        return $this->makeApiCall('/users', [
            'email'      => $this->convertToBusinessEmail($user->email),
            'first_name' => $user->first_name,
            'last_name'  => $user->last_name,
        ], 'POST');
    }


    /**
     * Convert any email to use the reoncash.app domain.
     *
     * Example:
     * john@gmail.com -> john@reoncash.app
     * jane@yahoo.com -> jane@reoncash.app
     */
    private function convertToBusinessEmail(string $email): string
    {
        $username = strstr($email, '@', true);

        return $username . '@reoncash.app';
    }

    /**
     * Persist Quidax unique identifiers to local storage.
     */
    public function saveQuidaxData(array $quidaxData, User $user): void
    {
        $data = $quidaxData['data']['data'];

        QuidaxAccount::create([
            'user_id' => $user->id,
            'quidax_user_id' => $data['id'],
            'sn' => $data['sn'] ?? null,
            'status' => 'active',
            'provider_response' => $quidaxData,
        ]);
    }

    public function fetchWallets(): array
    {
        return [
            'crypto' => config('crypto.wallets'),
            'fiat'   => config('crypto.fiat'),
        ];
    }


    public function getOrCreateWallet(string $serviceId): ?array
    {
        $provider = collect($this->wallets)->firstWhere('serviceID', $serviceId);
        if (!$provider) {
            throw new \InvalidArgumentException("Unsupported cryptocurrency asset: {$serviceId}");
        }

        $user = Auth::user()->load('quidaxAccount');

        if (!$user->quidaxAccount) {
            throw new \RuntimeException("User has no Quidax sub-account mapping.");
        }

        // 1. Check if the payment address already exists
        $paymentAddress = QuidaxPaymentAddress::where('user_id', $user->id)
            ->where('currency', $serviceId)
            ->first();

        if ($paymentAddress && $paymentAddress->status === 'ready') {
            return array_merge($provider, [
                'address_status'  => 'ready',
                'deposit_address' => $paymentAddress->address,
                'network'         => strtoupper((string) $paymentAddress->network),
            ]);
        }

        // 2. Request wallet address from Quidax if not generated
        if (!$paymentAddress) {
            $response = $this->requestWalletAddress($user->quidaxAccount->quidax_user_id, $serviceId);

            // Capture provider-level failure directly
            if (!($response['success'] ?? false) || isset($response['data']['error']) || isset($response['error'])) {
                $providerError = $response['message']
                    ?? $response['data']['message']
                    ?? $response['error']
                    ?? 'Failed requesting wallet address from provider.';

                // Throw exception containing the provider's exact error string
                throw new \RuntimeException($providerError);
            }

            $walletData = $response['data']['data'] ?? [];
            $network    = !empty($walletData['network']) ? strtolower((string) $walletData['network']) : null;
            $address    = $walletData['address'] ?? null;

            $paymentAddress = QuidaxPaymentAddress::updateOrCreate(
                [
                    'user_id'  => $user->id,
                    'currency' => $serviceId,
                    'network'  => $network,
                ],
                [
                    'quidax_user_id' => $user->quidaxAccount->quidax_user_id,
                    'name'           => $provider['name'],
                    'img'            => $provider['img'],
                    'status'         => $address ? 'ready' : 'generating',
                    'address'        => $address ?? ('PENDING_' . Str::uuid()),
                ]
            );
        }

        return array_merge($provider, [
            'address_status'  => $paymentAddress->status ?? 'generating',
            'deposit_address' => $paymentAddress->status === 'ready' ? $paymentAddress->address : null,
            'message'         => $paymentAddress->status === 'ready'
                ? 'Wallet ready'
                : 'Generating your personalized address on the blockchain. Pull down to refresh.'
        ]);
    }


    /**
     * Handles a failed "create wallet" response from Quidax.
     * If the failure is because the address already exists, fetches and
     * persists the existing address. Returns null if the response was
     * actually successful (caller should continue with the normal flow).
     *
     * @throws \Exception
     */
    private function resolveExistingWalletAddress(
        array $response,
              $user,
        string $quidaxUserId,
        string $serviceId,
        array $provider
    ): ?array {
        if ($response['success']) {
            return null;
        }

        $message = strtolower($response['message'] ?? '');

        if (!str_contains($message, 'address already generated')) {
            throw new \Exception($response['message'] ?? 'Unable to generate wallet address.');
        }

        $existingAddressResponse = $this->getWalletAddress($quidaxUserId, $serviceId);
        if (!$existingAddressResponse['success']) {
            throw new \Exception($existingAddressResponse['message']);
        }
        $data = $existingAddressResponse['data']['data'] ?? [];

        if (empty($data['address'])) {
            throw new \Exception('Quidax returned an existing wallet without an address.');
        }

        $paymentAddress = QuidaxPaymentAddress::updateOrCreate(
            [
                'user_id'  => $user->id,
                'currency' => $serviceId,
            ],
            [
                'quidax_account_id' => $user->quidaxAccount->id,
                'address'           => $data['address'],
                'quidax_address_id' => $data['id'] ?? null,
                'destination_tag'   => $data['destination_tag'] ?? null,
                'status'            => 'ready',
                'quidax_user_id'    => $quidaxUserId,
                'network'           => $data['network'] ?? null,
                'provider_response' => $data,
                'name'              => $provider['name'],
                'img'               => $provider['img'],
            ]
        );

        return array_merge($provider, [
            'address_status'  => 'ready',
            'deposit_address' => $paymentAddress->address,
            'network'         => strtoupper($paymentAddress->network),
        ]);
    }


    /**
     * Fetch an existing wallet address from Quidax.
     */
    public function getWalletAddress(
        string $quidaxUserId,
        string $currency
    ): array {
        $endpoint = "users/{$quidaxUserId}/wallets/{$currency}/address";

        return $this->makeApiCall(
            $endpoint,
            [],
            'GET'
        );
    }

    /**
     * Request an address generation sequence for a sub-account.
     * * @param string $quidaxUserId The 'usr_...' string stored in your DB
     * @param string $currency e.g., 'usdt', 'btc'
     * @param string|null $network Optional network constraint (e.g., 'erc20', 'trc20')
     */
    public function requestWalletAddress(string $quidaxUserId, string $currency, ?string $network = null): array
    {
        $endpoint = "users/{$quidaxUserId}/wallets/{$currency}/addresses";

        $query = [];
        if ($network) {
            $query['network'] = $network;
        }

        return $this->makeApiCall($endpoint, $query, 'POST');
    }



    /**
     * Resolves live fee calculation models from the Quidax Fee Engine
     */
    public function calculateWithdrawalFee(string $currency,  $amount, string $network): array
    {
        $currencyKey = strtolower($currency);
        $networkKey  = strtolower($network);

        $provider = CryptoProvider::where('service_id', $currencyKey)->firstOrFail();

        $response = $this->makeApiCall(
            "/fee?",
            [
                'currency' => $currencyKey,
                'amount'   => $amount,
                'network'  => $networkKey
            ],
            'GET'
        );

        if (isset($response['success']) && $response['success'] === false) {
            return [
                'success'    => false,
                'message'    => $response['message'] ?? 'Currency configuration not found',
                'error_code' => $response['data']['data']['code'] ?? '110112'
            ];
        }

        if (($response['success'] ?? false) && ($response['data']['status'] ?? null) === 'success') {

            # Quidax's fixed blockchain/network fee
            $quidaxFee = (float) ($response['data']['data']['fee'] ?? 0);

            # Your platform percentage fee
            $platformFeePercentage = (float) ($provider->withdrawal_fee ?? 0);

            # Percentage fee on withdrawal amount
            $platformFee = $amount * ($platformFeePercentage / 100);

            # Combined fee
            $totalFee = $quidaxFee + $platformFee;

            return [
                'success'                  => true,
                'currency'                 => strtoupper($currencyKey),
                'network'                  => strtoupper($networkKey),
                'requested_amount'         => number_format($amount, 8, '.', ''),
                'quidax_network_fee'       => number_format($quidaxFee, 8, '.', ''),
                'platform_fee_percentage'  => $platformFeePercentage,
                'platform_withdrawal_fee'  => number_format($platformFee, 8, '.', ''),
                'total_withdrawal_fee'     => number_format($totalFee, 8, '.', ''),
                'fee_type'                 => $response['data']['data']['type'] ?? 'fixed',
                'total_deduction'          => number_format($amount + $totalFee, 8, '.', ''),
                'user_receives'            => number_format($amount, 8, '.', ''),
            ];
        }

        return [
            'success'    => false,
            'message'    => 'Unable to determine fee validation rules from provider.',
            'error_code' => 'UNKNOWN_FEE_ERROR'
        ];
    }

    public function getUserWalletAddresses()
    {
        $userId = Auth::id();

        #  STEP 1: Fetch and normalize rates (CACHED FOR 1 MINUTE)
        $priceMatrix = Cache::remember('quidax_market_prices', 60, function () {
            $normalizedPrices = ['usdt' => 1.00000000];
            $usdtNgnPrice = 0;

            $tickersResponse = $this->getMarketsTickers();

            if (isset($tickersResponse['success']) && $tickersResponse['success'] === true) {
                $liveRates = $tickersResponse['data']['data'] ?? [];

                # USDT -> NGN conversion rate
                $usdtNgnPrice = (float) ($liveRates['usdtngn']['ticker']['last'] ?? 0);

                foreach ($liveRates as $marketKey => $marketData) {
                    $lastPrice = (float) ($marketData['ticker']['last'] ?? 0);

                    if ($lastPrice <= 0) continue;

                    # Direct USDT markets
                    if (str_ends_with($marketKey, 'usdt')) {
                        $ticker = str_replace('usdt', '', $marketKey);
                        $normalizedPrices[$ticker] = $lastPrice;
                    }
                    # NGN markets
                    elseif (str_ends_with($marketKey, 'ngn') && $usdtNgnPrice > 0) {
                        $ticker = str_replace('ngn', '', $marketKey);

                        if (!isset($normalizedPrices[$ticker])) {
                            $normalizedPrices[$ticker] = $lastPrice / $usdtNgnPrice;
                        }
                    }
                }
            }

            # Return both structures combined inside the cache container
            return [
                'rates' => $normalizedPrices,
                'usdt_ngn' => $usdtNgnPrice
            ];
        });

        $normalizedPrices = $priceMatrix['rates'] ?? ['usdt' => 1.00000000];
        $usdtNgnPrice     = $priceMatrix['usdt_ngn'] ?? 0;

        #  STEP 2: Load wallets (LIVE - NEVER CACHED)
        $wallets = QuidaxWallet::where('user_id', $userId)
            ->select(['currency', 'amount'])
            ->get()
            ->keyBy(fn($wallet) => strtoupper($wallet->currency));

        #  STEP 3: Load addresses (LIVE - NEVER CACHED)
        $addresses = QuidaxPaymentAddress::where('user_id', $userId)
            ->where('status', 'ready')
            ->select(['id', 'name', 'img', 'currency', 'network', 'address', 'status'])
            ->latest()
            ->get();

        # STEP 4: Attach live wallet profile + cached pricing metrics
        foreach ($addresses as $address) {
            $currencyUpper = strtoupper($address->currency);
            $currencyLower = strtolower($address->currency);

            $address->wallet = $wallets[$currencyUpper] ?? null;

            $usdRate = (float) ($normalizedPrices[$currencyLower] ?? 0);
            $address->live_usd_rate = round($usdRate, 8);

            $address->live_ngn_rate = $usdtNgnPrice > 0
                ? round($usdRate * $usdtNgnPrice, 2)
                : 0;
        }

        return $addresses;
    }



    /**
     * Resolves the live exchange rate of a specific crypto coin in NGN.
     *
     * @param string $cryptoCoin e.g., 'trx', 'usdt', 'btc'
     * @return float
     */
    public function getLiveNgnRateOfCrypto(string $cryptoCoin): float
    {
        $coinLower = strtolower($cryptoCoin);

        // If the asset is NGN itself, the exchange rate is obviously 1.0
        if ($coinLower === 'ngn') {
            return 1.0;
        }

        // Pull price matrix structure using your existing cache logic
        $priceMatrix = Cache::remember('quidax_market_prices', 60, function () {
            $normalizedPrices = ['usdt' => 1.00000000];
            $usdtNgnPrice = 0;

            $tickersResponse = $this->getMarketsTickers();

            if (isset($tickersResponse['success']) && $tickersResponse['success'] === true) {
                $liveRates = $tickersResponse['data']['data'] ?? [];

                // Fetch USDT -> NGN conversion rate
                $usdtNgnPrice = (float) ($liveRates['usdtngn']['ticker']['last'] ?? 0);

                foreach ($liveRates as $marketKey => $marketData) {
                    $lastPrice = (float) ($marketData['ticker']['last'] ?? 0);

                    if ($lastPrice <= 0) continue;

                    // Direct USDT markets
                    if (str_ends_with($marketKey, 'usdt')) {
                        $ticker = str_replace('usdt', '', $marketKey);
                        $normalizedPrices[$ticker] = $lastPrice;
                    }
                    // NGN markets
                    elseif (str_ends_with($marketKey, 'ngn') && $usdtNgnPrice > 0) {
                        $ticker = str_replace('ngn', '', $marketKey);

                        if (!isset($normalizedPrices[$ticker])) {
                            $normalizedPrices[$ticker] = $lastPrice / $usdtNgnPrice;
                        }
                    }
                }
            }

            return [
                'rates' => $normalizedPrices,
                'usdt_ngn' => $usdtNgnPrice
            ];
        });

        $normalizedPrices = $priceMatrix['rates'] ?? ['usdt' => 1.00000000];
        $usdtNgnPrice     = $priceMatrix['usdt_ngn'] ?? 0;

        // Calculate coin value: USD value of the coin * NGN value of 1 USD
        $usdRate = (float) ($normalizedPrices[$coinLower] ?? 0);

        return $usdtNgnPrice > 0 ? ($usdRate * $usdtNgnPrice) : 0.0;
    }



    /**
     * Pull live balances for a sub-account directly from Quidax servers.
     * @param string $quidaxUserId
     */
    public function fetchSubAccountBalances(string $quidaxUserId): array
    {
        # Hitting: GET /v1/users/{user_id}/wallets
        return $this->makeApiCall("users/{$quidaxUserId}/wallets", [], 'GET');
    }

    /**
     * Fetches real-time price tickers across all available liquidity markets from Quidax.
     * Hitting: GET /v1/markets/tickers
     */
    public function getMarketsTickers(): array
    {
        return $this->makeApiCall("markets/tickers", [], 'GET');
    }


    public function executeTransfer(array $params, string $quidax_user_id): ?array
    {
        $data = [
            'currency'         => $params['currency'],
            'amount'           => $params['amount'],
            'fund_uid'         => $params['fund_uid'],
            'transaction_note' => $params['transaction_note'] ?? $params['narration'] ?? null,
            'reference'        => $params['reference'],
            'network'          => $params['network'],
        ];

        Web3Logger::log('Quidax Transfer', [$data]);

        $response = $this->makeApiCall(
            "/users/{$quidax_user_id}/withdraws",
            $data,
            'POST'
        );

        if (($response['success'] ?? false) === true) {
            return $response['data'];
        }

        Web3Logger::error('Quidax Transfer failed', [
            'params'   => $params,
            'response' => $response,
        ]);

        return $response;
    }





    public function createBuyAndSellSwapQuote(string $quidaxUserId, string $from, string $to, float $amount): array
    {
        $fromCurrency = strtolower($from);
        $userPath     = $this->getUserPath($fromCurrency, $quidaxUserId);

        $body = [
            'from_currency' => $fromCurrency,
            'to_currency'   => strtolower($to),
            'from_amount'   => (string) $amount,
        ];

        // Dynamically targets /users/me/swap_quotation (for NGN) OR /users/{quidax_user_id}/swap_quotation
        return $this->makeApiCall("/users/{$userPath}/swap_quotation", $body, 'POST');
    }






    public function isFiatCurrency(string $currency): bool
    {
        return in_array(strtolower($currency), config('swap.fiat_currencies', []), true);
    }

    /**
     * Throws if the swap involves fiat while fiat swaps are disabled.
     */
    public function assertSwapAllowed(string $from, string $to): void
    {
        if (config('swap.fiat_swaps_enabled')) {
            return;
        }

        if ($this->isFiatCurrency($from) || $this->isFiatCurrency($to)) {
            throw new \DomainException(
                'Swaps involving cash currencies are not available yet. You can swap between cryptocurrencies.'
            );
        }
    }

    public function createSwapQuote(string $quidaxUserId, string $from, string $to, $amount): array
    {
        $fromCurrency = strtolower(trim($from));
        $toCurrency   = strtolower(trim($to));

        // Resolve user path: 'me' for NGN source, $quidaxUserId for Crypto source
        $userPath = $this->getUserPath($fromCurrency, $quidaxUserId);

        $body = [
            'from_currency' => $fromCurrency,
            'to_currency'   => $toCurrency,
            'from_amount'   => (string) $amount,
        ];

        // Hits /users/me/swap_quotation OR /users/{quidax_user_id}/swap_quotation
        return $this->makeApiCall("users/{$userPath}/swap_quotation", $body, 'POST');
    }

    public function reQuoteSwapTransaction(string $swapId, string $from, string $to, $amount, string $quidaxUserId): array
    {
        $from = strtolower($from);
        $to   = strtolower($to);

       // $this->assertSwapAllowed($from, $to);

        $targetUserPath = $this->getUserPath($from, $quidaxUserId);

        $body = [
            'from_currency' => $from,
            'to_currency'   => $to,
            'from_amount'   => (string) $amount, // exactly one amount
        ];

        return $this->makeApiCall("/users/{$targetUserPath}/swap_quotation/{$swapId}/refresh", $body, 'POST');
    }

    /**
     * Determine which user path should be used for Quidax requests.
     */
    protected function getUserPath(string $from, string $quidaxUserId): string
    {
        # 1. Fiat -> Crypto (ngn -> trx)   => Use 'me' (Money comes from merchant float)
        # 2. Crypto -> Crypto (trx -> usdt) => Use $quidaxUserId (Swapping user's own tokens)
        # 3. Crypto -> Fiat (trx -> ngn)   => Use $quidaxUserId (Selling user's own tokens)
        return strtolower($from) === 'ngn'
            ? 'me'
            : $quidaxUserId;
    }

    /**
     * Step 2: Confirm and instantly execute the swap prior to the 15-second expiration threshold
     */
    public function confirmSwap(string $swapId, string $quidaxUserId, ?string $fromCurrency = null): array
    {
        $targetUserPath = $fromCurrency !== null
            ? $this->getUserPath($fromCurrency, $quidaxUserId)
            : $quidaxUserId;

        return $this->makeApiCall("users/{$targetUserPath}/swap_quotation/{$swapId}/confirm", [], 'POST');
    }


    /**
     * Clean up nested Quidax validation errors into a user-friendly string.
     *
     * @param array $errorData
     * @return string
     */

    public function cleanQuidaxErrorMessage(array $errorData): string
    {
        // 1. Initialize with a generic fallback message
        $rawMessage = 'Crypto asset distribution was rejected by liquidity networks.';

        // 2. Safely traverse down the nested keys only if they are valid arrays
        if (isset($errorData['data']) && is_array($errorData['data'])) {
            if (isset($errorData['data']['data']) && is_array($errorData['data']['data'])) {
                $rawMessage = $errorData['data']['data']['message'] ?? $rawMessage;
            } else {
                $rawMessage = $errorData['data']['message'] ?? $rawMessage;
            }
        } elseif (isset($errorData['message'])) {
            $rawMessage = $errorData['message'];
        }

        // 3. Strip away the "Validation failed: " prefix
        if (str_contains($rawMessage, 'Validation failed: ')) {
            $parts = explode('Validation failed: ', $rawMessage);
            $rawMessage = end($parts); // Grabs "Sorry, your withdrawal request cannot..."
        } elseif (str_contains($rawMessage, 'Reason: ')) {
            // Fallback split for "Reason: " if "Validation failed: " isn't present
            $parts = explode('Reason: ', $rawMessage);
            $rawMessage = end($parts);
        }

        return ucfirst(trim($rawMessage));
    }


    public function getUserWallet(array $params, string $quidax_user_id): ?array
    {
        $response = $this->makeApiCall(
            "/users/{$quidax_user_id}/wallets",
            $params,
            'GET'
        );

        if (($response['success'] ?? false) === true) {
            return $response['data'];
        }

        Web3Logger::error('Quidax Transfer failed', [
            'params'   => $params,
            'response' => $response,
        ]);

        return $response;
    }



}
