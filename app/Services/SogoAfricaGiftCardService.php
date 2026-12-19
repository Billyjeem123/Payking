<?php

namespace App\Services;

use App\Helpers\GiftCardLogger;
use App\Models\BuyGiftCardProfit;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\Wallet;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SogoAfricaGiftCardService
{
    protected ?string $baseUrl = null;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.sugo.base_url', 'https://api.sogo.africa/v1'), '/');
    }

    /**
     * Lazy getter for Base URL to prevent uninitialized property errors
     */
    protected function getBaseUrl(): string
    {
        if (empty($this->baseUrl)) {
            $this->baseUrl = rtrim(config('services.sugo.base_url', 'https://api.sogo.africa/v1'), '/');
        }

        return $this->baseUrl;
    }

    /**
     * List sellable cards catalog from Sogo.
     */
    public function listSellableCards(array $filters = []): JsonResponse
    {
        try {
            $url = $this->getBaseUrl() . '/gift-cards/sell/catalog';
            $responseString = self::sendApiRequest($url, [], 'GET');
            $responseArray = is_array($responseString) ? $responseString : json_decode($responseString, true);

            if (is_string($responseArray)) {
                $responseArray = json_decode($responseArray, true);
            }

            if (isset($responseArray['data']) && is_array($responseArray['data'])) {
                $rawCatalog = $responseArray['data'];

                $formattedCards = array_map(function ($card) {
                    return [
                        'id' => $card['slug'],
                        'name' => strtoupper($card['name']),
                        'slug' => $card['slug'],
                        'logo_path' => $card['logo_url'] ?? null,
                        'logo_url' => $card['logo_url'] ?? null,
                        'status' => 'active',
                        'min_amount' => $card['min_amount'] ?? 1,
                        'max_amount' => $card['max_amount'] ?? 1000,
                    ];
                }, $rawCatalog);

                return response()->json([
                    'status' => true,
                    'data' => $formattedCards,
                ], 200);
            }

            # Handle 503 / Provider unavailable error cleanly
            $errorMessage = $responseArray['error']['message']
                ?? $responseArray['message']
                ?? 'Gift card service is currently unavailable from the provider.';

            return response()->json([
                'status' => false,
                'message' => $errorMessage,
            ], 400);

        } catch (\Throwable $e) {
            GiftCardLogger::error('Sogo Gift Card Catalog Exception', ['error' => $e->getMessage()]);
            return response()->json(['status' => false, 'message' => 'Service temporarily unavailable'], 500);
        }
    }


    /**
     * Get rates/sub-categories for a specific gift card slug.
     */


    public function getSubCategoriesByCategory($slug): JsonResponse
    {
        try {
            $url = $this->getBaseUrl() . "/gift-cards/sell/rates";
            $responseString = self::sendApiRequest($url, ['slug' => $slug], 'GET');
            $responseArray = is_array($responseString) ? $responseString : json_decode($responseString, true);

            if (is_string($responseArray)) {
                $responseArray = json_decode($responseArray, true);
            }

            if (isset($responseArray['data']) && is_array($responseArray['data'])) {
                $flattenedData = [];
                $autoIncrementId = 1;

                foreach ($responseArray['data'] as $card) {
                    $cardName = $card['name'] ?? ucfirst($slug);
                    $rates = $card['rates'] ?? [];

                    foreach ($rates as $currency => $types) {
                        foreach ($types as $type => $targetCurrencies) {

                            $countryCode = $this->getCountryFromCurrency($currency);

                            #   Handle "ecode" structure
                            if ($type === 'ecode') {
                                foreach ($targetCurrencies as $payoutCurrency => $rate) {
                                    $flattenedData[] = [
                                        'id' => $autoIncrementId++,
                                        'name' => "{$currency} {$cardName} E-code ({$payoutCurrency})",
                                        'description' => "E-code redemption for {$currency}",
                                        'rate' => $this->formatRate($rate),
                                        'currency' => $currency,
                                        'payout_currency' => $payoutCurrency,
                                        'country' => $countryCode,
                                        'card_type' => 'ecode',
                                        'sub_type' => null,
                                        'logo_path' => null,
                                        'status' => 'active',
                                        'created_at' => now()->toISOString(),
                                        'updated_at' => now()->toISOString(),
                                        'category_id' => 2,
                                        'logo_url' => null,
                                    ];
                                }
                            } #   Handle "physical" structure
                            elseif ($type === 'physical') {
                                foreach ($targetCurrencies as $payoutCurrency => $receipts) {
                                    if (is_array($receipts)) {
                                        foreach ($receipts as $receiptType => $rate) {
                                            $receiptLabel = ucwords(str_replace('_', ' ', $receiptType));

                                            $flattenedData[] = [
                                                'id' => $autoIncrementId++,
                                                'name' => "{$currency} {$cardName} Physical {$receiptLabel} ({$payoutCurrency})",
                                                'description' => "Physical card with {$receiptLabel}",
                                                'rate' => $this->formatRate($rate),
                                                'currency' => $currency,
                                                'country' => $countryCode,
                                                'payout_currency' => $payoutCurrency,
                                                'card_type' => 'physical',
                                                'sub_type' => $receiptType,
                                                'logo_path' => null,
                                                'status' => 'active',
                                                'created_at' => now()->toISOString(),
                                                'updated_at' => now()->toISOString(),
                                                'category_id' => 2,
                                                'logo_url' => null,
                                            ];
                                        }
                                    }
                                }
                            }

                        }
                    }
                }

                return response()->json([
                    'status' => true,
                    'data' => $flattenedData,
                ], 200);
            }

            return response()->json([
                'status' => false,
                'message' => $responseArray['error']['message'] ?? $responseArray['message'] ?? 'Unable to fetch card rates',
            ], 400);

        } catch (\Throwable $e) {
            GiftCardLogger::error('Sogo Gift Card Rates Exception', ['error' => $e->getMessage()]);
            return response()->json(['status' => false, 'message' => 'Service temporarily unavailable'], 500);
        }
    }


    /**
     * Map Currency Code to Default ISO-2 Country Code.
     */
    private function getCountryFromCurrency(string $currency): string
    {
        return match (strtoupper($currency)) {
            'AUD' => 'AU',
            'CAD' => 'CA',
            'EUR' => 'EU',
            'GBP' => 'GB',
            'USD' => 'US',
            'JPY' => 'JP',
            'BRL' => 'BR',
            'CHF' => 'CH',
            'DKK' => 'DK',
            'NOK' => 'NO',
            'SEK' => 'SE',
            'SGD' => 'SG',
            'TRY' => 'TR',
            'NZD' => 'NZ',
            'PLN' => 'PL',
            default => 'US',
        };
    }

    /**
     * Format rate string without losing decimal precision for GHS/JPY.
     */
    private function formatRate($rate): string
    {
        $floatVal = $rate;

        #   If integer or whole number, format to 2 decimals (e.g. 410.00)
        if (floor($floatVal) == $floatVal && $floatVal >= 10) {
            return number_format($floatVal, 2, '.', '');
        }

        #   Preserve up to 4 decimal places, trimming trailing zeros (e.g. 3.362, 0.0336)
        return rtrim(rtrim(number_format($floatVal, 4, '.', ''), '0'), '.');
    }


    /**
     * Submit Gift Card Sell Order to Sogo Africa.
     */
    public function sellGiftCard(array $data, $user): JsonResponse
    {
        try {
            $url = $this->getBaseUrl() . '/gift-cards/sell';
            $idempotencyKey = request()->attributes->get('idempotency_key');

            $hasImage = isset($data['image']) && $data['image'] instanceof \Illuminate\Http\UploadedFile && $data['image']->isValid();
            $cardType = strtolower($data['card_type'] ?? ($hasImage ? 'physical' : 'ecode'));
            $country = strtoupper($data['country'] ?? 'US');
            $code = $data['code'] ?? null;

            #   1. Strict Sogo Pre-Validation Rules
            if ($cardType === 'ecode' && (empty($code) || strlen($code) < 10)) {
                return response()->json([
                    'status' => false,
                    'message' => 'The gift card code must be at least 10 characters long for e-codes.',
                ], 422);
            }

            if ($country === 'EU' && empty($data['specific_country'])) {
                return response()->json([
                    'status' => false,
                    'message' => 'Specific country is required for European (EU) gift cards.',
                ], 422);
            }

            #   2. Base parameters matching Sogo API spec directly
            $params = [
                'slug' => strtolower($data['slug'] ?? $data['type_id'] ?? ''),
                'card_country' => $country,
                'card_type' => $cardType,
                'card_currency' => strtoupper($data['currency'] ?? 'USD'),
                'card_amount' => (string)$data['amount'],
                'payout_currency' => strtoupper($user->currency ?? 'NGN'),
                'additional_info' => $code,
                'sub_type' => $data['sub_type'] ?? null,
                'specific_country' => $data['specific_country'] ?? null,
            ];

            #   3. Build multipart form payload
            $multipart = [];
            foreach ($params as $key => $value) {
                if ($value !== null && $value !== '') {
                    $multipart[] = [
                        'name' => $key,
                        'contents' => (string)$value,
                    ];
                }
            }

            #   Attach image for physical cards
            if ($hasImage) {
                $multipart[] = [
                    'name' => 'images[0]',
                    'contents' => fopen($data['image']->getRealPath(), 'r'),
                    'filename' => $data['image']->getClientOriginalName(),
                ];
            }

            #   Send request
            $responseString = self::sendApiRequest($url, ['multipart' => $multipart], 'POST', $idempotencyKey);

            $responseData = is_array($responseString) ? $responseString : json_decode($responseString, true);
            if (is_string($responseData)) {
                $responseData = json_decode($responseData, true);
            }

            #   4. Handle Response & DB Storage
            if (isset($responseData['data']) && is_array($responseData['data'])) {
                $tradeData = $responseData['data'];
                $txData = $tradeData['transaction'] ?? [];

                $reference = $tradeData['reference'] ?? $txData['reference'] ?? $idempotencyKey;
                $payoutAmount = $tradeData['payout_amount']['raw'] ?? 0.00;
                $imagePath = $data['image_path'] ?? ($hasImage ? $data['image']->getClientOriginalName() : null);

                TransactionLog::create([
                    'user_id' => $user->id,
                    'wallet_id' => $data['wallet_id'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'type' => 'credit',
                    'category' => 'giftcard_sell',
                    'amount' => $payoutAmount,
                    'transaction_reference' => $reference,
                    'service_type' => 'giftcard',
                    'status' => 'pending',
                    'provider' => 'sogo',
                    'channel' => 'api',
                    'currency' => 'NGN',
                    'image' => $imagePath,
                    'description' => "Gift Card Sell - " . ($tradeData['card_name'] ?? 'Gift Card') . " ({$tradeData['card_amount']} {$tradeData['card_currency']})",
                    'provider_response' => $responseData,
                    'payload' => $data,
                ]);

                return response()->json([
                    'status' => true,
                    'message' => $responseData['message'] ?? 'Your gift card trade has been submitted.',
                    'data' => [
                        'id' => $tradeData['id'] ?? null,
                        'user_id' => $user->id,
                        'type_id' => $data['type_id'] ?? ($tradeData['card_name'] ?? null),
                        'country' => $tradeData['card_country'] ?? $data['country'],
                        'initial_value' => (string)($tradeData['card_amount'] ?? $data['amount']),
                        'current_value' => (string)($tradeData['card_amount'] ?? $data['amount']),
                        'evaluated_value' => $payoutAmount,
                        'code' => $data['code'] ?? null,
                        'image_path' => $imagePath,
                        'currency' => $tradeData['card_currency'] ?? 'USD',
                        'status' => 'pending',
                        'created_at' => $tradeData['created_at'] ?? now()->toISOString(),
                        'updated_at' => $tradeData['created_at'] ?? now()->toISOString(),
                        'sogo_reference' => $reference,
                    ],
                ], 201);
            }

            $errorMessage = $responseData['error']['message'] ?? $responseData['message'] ?? 'Failed to submit gift card for trade.';

            return response()->json([
                'status' => false,
                'message' => $errorMessage,
            ], 400);

        } catch (\Throwable $e) {
            GiftCardLogger::error('Sogo Gift Card Sell Exception', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => false,
                'message' => 'An error occurred while processing gift card trade.',
            ], 500);
        }
    }

    public static function sendApiRequest(string $url, array $data = [], string $method = 'GET', ?string $idempotencyKey = null): string
    {
        try {
            $client = new Client([
                'timeout' => 30,
                'connect_timeout' => 10,
            ]);

            $headers = [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . config('services.sugo.secret_key'),
            ];

            if (!empty($idempotencyKey)) {
                $headers['Idempotency-Key'] = $idempotencyKey;
            }

            $options = ['headers' => $headers];

            if ($method === 'GET' && !empty($data)) {
                $url .= '?' . http_build_query($data);
            } elseif ($method === 'POST' && !empty($data)) {
                if (isset($data['multipart'])) {
                    $options['multipart'] = $data['multipart'];
                } else {
                    $headers['Content-Type'] = 'application/json';
                    $options['headers'] = $headers;
                    $options['json'] = $data;
                }
            }

            $response = $client->request($method, $url, $options);
            return $response->getBody()->getContents();

        } catch (RequestException $e) {
            GiftCardLogger::error("SOGO AFRICA NETWORK ERROR", ['url' => $url, 'message' => $e->getMessage()]);

            if ($e->hasResponse()) {
                return $e->getResponse()->getBody()->getContents();
            }

            return json_encode([
                'statusCode' => 500,
                'message' => 'Network connection error or API timeout.',
                'data' => []
            ]);
        } catch (\Exception $e) {
            GiftCardLogger::error("SOGO AFRICA UNEXPECTED ERROR", ['url' => $url, 'message' => $e->getMessage()]);

            return json_encode([
                'statusCode' => 500,
                'message' => 'Unable to process transaction at this time.',
                'data' => []
            ]);
        }
    }


    /**
     * List available gift card countries from Sogo Africa.
     *
     * @param array $filters
     * @return JsonResponse
     */
    public function getSupportedCountries(array $filters = []): JsonResponse
    {
        try {
            #   Endpoint for Sogo Gift Cards Countries
            $url = $this->getBaseUrl() . '/gift-cards/buy/countries';
            $responseString = self::sendApiRequest($url, [], 'GET');
            $responseArray = is_array($responseString) ? $responseString : json_decode($responseString, true);

            if (is_string($responseArray)) {
                $responseArray = json_decode($responseArray, true);
            }

            #   Extract raw array whether it comes wrapped in 'data' or directly
            $rawCatalog = isset($responseArray['data']) && is_array($responseArray['data'])
                ? $responseArray['data']
                : (is_array($responseArray) ? $responseArray : []);

            if (!empty($rawCatalog) && isset($rawCatalog[0]['country_code'])) {
                $formattedCountries = array_map(function ($item) {
                    return [
                        'country_code' => $item['country_code'] ?? '',
                        'country_name' => $item['country_name'] ?? '',
                        'country_flag_url' => $item['country_flag_url'] ?? '',
                        'currency_code' => $item['currency_code'] ?? 'USD',
                    ];
                }, $rawCatalog);

                return response()->json([
                    'status' => true,
                    'data' => $formattedCountries,
                ], 200);
            }

            #   Handle error responses cleanly
            $errorMessage = $responseArray['error']['message']
                ?? $responseArray['message']
                ?? 'Gift card country service is currently unavailable from Sogo.';

            return response()->json([
                'status' => false,
                'message' => $errorMessage,
            ], 400);

        } catch (\Throwable $e) {
            GiftCardLogger::error('Sogo Gift Card Countries Exception', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => false,
                'message' => 'Service temporarily unavailable'
            ], 500);
        }
    }


    /**
     * List available gift card products by country code from Sogo Africa.
     *
     * @param array|string $filters Array containing 'country_code' or string country code
     * @return JsonResponse
     */
    public function getProductsByCountry($filters = []): JsonResponse
    {
        try {
            #   Extract country code from array filter or string parameter (defaults to 'US')
            $countryCode = is_array($filters) ? ($filters['country_code'] ?? 'US') : (string)$filters;
            $countryCode = strtoupper(trim($countryCode ?: 'US'));

            #   Endpoint for Sogo Gift Card Products by Country
            $url = $this->getBaseUrl() . '/gift-cards/buy/products?country_code=' . urlencode($countryCode);
            $responseString = self::sendApiRequest($url, [], 'GET');
            $responseArray = is_array($responseString) ? $responseString : json_decode($responseString, true);

            if (is_string($responseArray)) {
                $responseArray = json_decode($responseArray, true);
            }

            #   Extract raw array whether it comes wrapped in 'data' or directly
            $rawProducts = isset($responseArray['data']) && is_array($responseArray['data'])
                ? $responseArray['data']
                : (is_array($responseArray) ? $responseArray : []);

            if (!empty($rawProducts)) {
                $formattedProducts = array_map(function ($item) {
                    return [
                        'product_id' => $item['product_id'] ?? $item['id'] ?? null,
                        'product_name' => $item['product_name'] ?? $item['title'] ?? 'UNKNOWN',
                        'global' => (bool)($item['global'] ?? false),
                        'denomination_type' => strtoupper($item['denomination_type'] ?? 'FIXED'),
                        'min_recipient_denomination' => isset($item['min_recipient_denomination'])
                            ? $item['min_recipient_denomination']
                            : null,
                        'max_recipient_denomination' => isset($item['max_recipient_denomination'])
                            ? $item['max_recipient_denomination']
                            : null,
                        'fixed_recipient_denominations' => array_map('floatval', $item['fixed_recipient_denominations'] ?? []),
                        'currency_code' => strtoupper($item['currency_code'] ?? $item['currency'] ?? 'USD'),
                        'brand_name' => $item['brand_name'] ?? $item['brand']['name'] ?? $item['product_name'] ?? '',
                        'category_name' => $item['category_name'] ?? $item['category'] ?? 'Shopping',
                        'logo_urls' => (array)($item['logo_urls'] ?? (empty($item['logo_url']) ? [] : [$item['logo_url']])),
                        'country_code' => strtoupper($item['country_code'] ?? $item['country']['iso_code'] ?? ''),
                        'country_name' => $item['country_name'] ?? $item['country']['name'] ?? '',
                        'country_flag_url' => $item['country_flag_url'] ?? $item['country']['flag_url'] ?? null,
                        'redeem_instruction' => [
                            'concise' => $item['redeem_instruction']['concise'] ?? $item['redemption_instructions'] ?? '',
                            'verbose' => $item['redeem_instruction']['verbose'] ?? $item['terms_and_conditions'] ?? '',
                        ],
                    ];
                }, $rawProducts);

                return response()->json([
                    'status' => true,
                    'data' => $formattedProducts,
                ], 200);
            }

            #   Handle error responses cleanly
            $errorMessage = $responseArray['error']['message']
                ?? $responseArray['message']
                ?? 'Gift card products service is currently unavailable from Sogo.';

            return response()->json([
                'status' => false,
                'message' => $errorMessage,
            ], 400);

        } catch (\Throwable $e) {
            GiftCardLogger::error('Sogo Gift Card Products Exception', [
                'country_code' => $countryCode ?? null,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Service temporarily unavailable'
            ], 500);
        }
    }


    /**
     * Calculate the NGN purchase price for buying a gift card product including platform markup.
     *
     * @param array $data Input payload containing product_id, amount, and optional quantity
     * @return JsonResponse
     */
    public function calculatePrice(array $data): JsonResponse
    {
        try {
            if (empty($data['product_id']) || empty($data['amount'])) {
                return response()->json([
                    'status' => false,
                    'message' => 'Product ID and amount are required to calculate price.',
                ], 422);
            }

            $payload = [
                'product_id' => (int)$data['product_id'],
                'amount' => $data['amount'],
                'quantity' => isset($data['quantity']) ? (int)$data['quantity'] : 1,
            ];

            #   Endpoint for Sogo Gift Cards Price Calculation
            $url = $this->getBaseUrl() . '/gift-cards/buy/calculate';
            $responseString = self::sendApiRequest($url, $payload, 'POST');
            $responseArray = is_array($responseString) ? $responseString : json_decode($responseString, true);

            if (is_string($responseArray)) {
                $responseArray = json_decode($responseArray, true);
            }

            $status = strtolower($responseArray['status'] ?? '');
            if (($status === 'success' || !empty($responseArray['status'])) && isset($responseArray['data'])) {
                $resData = $responseArray['data'];

                #   1. Raw provider base prices
                $providerUnitPrice = ($resData['unit_price_ngn'] ?? 0);
                $providerTotalPrice = ($resData['total_price_ngn'] ?? 0);

                #   2. Fetch platform markup percentage (Default to 2.0% or load from Settings)
                $markupPercentage = Settings::get('buy_giftcard_markup_price', 0.0);
                $markupMultiplier = 1 + ($markupPercentage / 100);

                #   3. Apply markup to unit and total prices
                $finalUnitPrice = round($providerUnitPrice * $markupMultiplier, 2);
                $finalTotalPrice = round($providerTotalPrice * $markupMultiplier, 2);

                $baseUnitPrice = $resData['exact_unit_price_ngn'] ?? $providerUnitPrice;
                $unitMarkupNgn = round($finalUnitPrice - $baseUnitPrice, 2);
                $quantity = (int)($resData['quantity'] ?? $payload['quantity']);


                $calculatedData = [
                    'unit_price_ngn'       => $finalUnitPrice,
                    'exact_unit_price_ngn' => round($baseUnitPrice * $markupMultiplier, 2),
                    'total_price_ngn'      => $finalTotalPrice,
                    'quantity'             => $quantity,
                    'markup_percentage'    => $markupPercentage,
                    'unit_markup_ngn'      => $unitMarkupNgn,                       // Flat NGN markup added per unit
                    'total_markup_ngn'     => round($unitMarkupNgn * $quantity, 2),  // Total NGN markup added across all units
                ];

                return response()->json([
                    'status' => true,
                    'data' => $calculatedData,
                ], 200);
            }

            $errorMessage = $responseArray['message']
                ?? $responseArray['error']['message']
                ?? 'Failed to retrieve live rates.';

            return response()->json([
                'status' => false,
                'message' => $errorMessage,
            ], 400);

        } catch (\Throwable $e) {
            GiftCardLogger::error('Sogo Gift Card Price Calculation Exception', [
                'payload' => $data,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Service temporarily unavailable',
            ], 500);
        }
    }


    /**
     * Submit Gift Card Purchase Order to Sogo Africa.
     * Handles Idempotency, Database Transactions, Balance Locking, and Automatic Refund on Failure.
     *
     * @param array $data Input payload (product_id, amount, quantity, expected_amount_ngn, etc.)
     * @param object $user User model executing the purchase
     * @return JsonResponse
     */


    public function buyGiftCard(array $data, $user): JsonResponse
    {
        $idempotencyKey = request()->attributes->get('idempotency_key')
            ?? request()->header('Idempotency-Key')
            ?? ('GC_BUY_' . strtoupper(uniqid()) . '_' . time());

        $productId = (int) $data['product_id'];
        $amount    =  $data['amount'];
        $product_name    =  $data['product_name'];
        $image    =  $data['image'];
        $quantity  = isset($data['quantity']) ? (int) $data['quantity'] : 1;

        # 1. Rate & Markup Calculation
        $calcResponse = $this->calculatePrice([
            'product_id' => $productId,
            'amount'     => $amount,
            'quantity'   => $quantity,
        ]);

        $calcData = $calcResponse->getData(true);
        if (empty($calcData['status']) || empty($calcData['data']['total_price_ngn'])) {
            return response()->json([
                'status'  => false,
                'message' => $calcData['message'] ?? 'Could not calculate purchase price for this card.',
            ], 400);
        }

        $totalChargedNgn  =  $calcData['data']['total_price_ngn'];
        $markupPercentage =  ($calcData['data']['markup_percentage']);
        $markupPercentageAmount =  ($calcData['data']['total_markup_ngn']);

        # Raw Sogo NGN cost (respects server calculation or sandbox override if passed)
        $expectedAmountNgn = isset($data['expected_amount_ngn'])
            ?  $data['expected_amount_ngn']
            :  ($calcData['data']['exact_unit_price_ngn'] ?? $calcData['data']['unit_price_ngn']);

        $profitNgn = round($totalChargedNgn - $expectedAmountNgn, 2);

        # 2. DB Transaction & Wallet Lock
        DB::beginTransaction();

        try {
            # Lock NGN Wallet row for update
            $wallet = Wallet::where('user_id', $user->id)
                ->where('currency', 'NGN')
                ->lockForUpdate()
                ->first();

            if (!$wallet || $wallet->status !== 'active') {
                DB::rollBack();
                return response()->json([
                    'status'  => false,
                    'message' => 'Your NGN wallet is inactive or suspended.',
                ], 400);
            }

            if ($wallet->amount < $totalChargedNgn) {
                DB::rollBack();
                return response()->json([
                    'status'  => false,
                    'message' => 'Insufficient NGN wallet balance for this purchase.',
                ], 400);
            }

            # Deduct from wallet.amount
            $wallet->decrement('amount', $totalChargedNgn);

            # Create Debit Log
            $txLog = TransactionLog::create([
                'user_id'               => $user->id,
                'wallet_id'             => $wallet->id, # Linked directly to wallets table
                'idempotency_key'       => $idempotencyKey,
                'image'               => $image,
                'type'                  => 'debit',
                'charges'              => $markupPercentageAmount,
                'category'              => 'giftcard_buy',
                'amount'                => $totalChargedNgn,
                'transaction_reference' => $idempotencyKey,
                'service_type'          => 'giftcard',
                'status'                => 'processing',
                'provider'              => 'sogo',
                'channel'               => 'api',
                'currency'              => 'NGN',
                'description'           => "{$product_name} Card Purchase -({$quantity}x)",
                'payload'               => $data,
            ]);

            # Create Profit Record
            $profitRecord = BuyGiftCardProfit::create([
                'user_id'               => $user->id,
                'transaction_log_id'    => $txLog->id,
                'transaction_reference' => $idempotencyKey,
                'provider_reference'    => null,
                'provider_name'         => 'sogo',
                'product_id'            => $productId,
                'product_name'          => $product_name ?? 'Gift Card',
                'face_value'            => $amount,
                'currency_code'         => strtoupper($data['currency_code'] ?? 'USD'),
                'quantity'              => $quantity,
                'provider_cost_ngn'     => $expectedAmountNgn,
                'user_charged_ngn'      => $totalChargedNgn,
                'markup_percentage'     => $markupPercentage,
                'profit_ngn'            => $markupPercentageAmount,
                'status'                => 'processing',
            ]);

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();
            GiftCardLogger::error('Gift Card Wallet Deduction Error', ['error' => $e->getMessage()]);
            return response()->json([
                'status'  => false,
                'message' => 'Failed to process wallet transaction.',
            ], 500);
        }

        # 3. Dispatch Order to Sogo API
        try {
            $url = $this->getBaseUrl() . '/gift-cards/buy';

            $sogoPayload = [
                'product_id'          => $productId,
                'amount'              => $amount,
                'quantity'            => $quantity,
                'expected_amount_ngn' => $expectedAmountNgn,
            ];

            $responseString = self::sendApiRequest($url, $sogoPayload, 'POST', $idempotencyKey);
            $responseData = is_array($responseString) ? $responseString : json_decode($responseString, true);

            if (is_string($responseData)) {
                $responseData = json_decode($responseData, true);
            }


            $status = strtolower($responseData['status'] ?? '');
            $isProcessingOrSuccess = ($status === 'processing' || $status === 'success' || !empty($resData['reference']));

            if ($isProcessingOrSuccess) {
                $providerReference = $responseData['transaction']['reference'] ;

                $txLog->update([
                    'transaction_reference' => $providerReference,
                    'provider_response'  => $responseData,
                ]);

                $profitRecord->update([
                    'provider_reference' => $providerReference,
                ]);

                return response()->json([
                    'status'  => true,
                    'message' => $responseData['message'] ?? 'Gift card purchase order submitted successfully.',
                    'data'    => [
                        'transaction_reference' => $idempotencyKey,
                        'provider_reference'    => $providerReference,
                        'provider_name'         => 'sogo_africa',
                        'product_id'            => $productId,
                        'product_name'          => $resData['product_name'] ?? ($data['product_name'] ?? 'Gift Card'),
                        'face_value'            => $amount,
                        'quantity'              => $quantity,
                        'currency_code'         => strtoupper($resData['currency_code'] ?? 'USD'),
                        'total_charged_ngn'     => $totalChargedNgn,
                        'status'                => 'PROCESSING',
                        'purchased_at'          => now()->toISOString(),
                    ],
                ], 201);
            }

            # Provider API Failure -> Trigger Refund
            $this->refundFailedPurchase($txLog, $wallet, $user->id, $totalChargedNgn, $responseData);

            $errorMessage = $responseData['error']['message']
                ?? $responseData['message']
                ?? 'Gift card purchase failed from provider.';

            return response()->json([
                'status'  => false,
                'message' => $errorMessage,
            ], 400);

        } catch (\Throwable $e) {
            $this->refundFailedPurchase($txLog, $wallet, $user->id, $totalChargedNgn, ['exception' => $e->getMessage()]);

            GiftCardLogger::error('Sogo Gift Card Buy Exception', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => false,
                'message' => 'An error occurred while purchasing the gift card. Your balance has been refunded.',
            ], 500);
        }
    }


    private function refundFailedPurchase(TransactionLog $txLog, Wallet $wallet, int $userId, float $amount, array $providerData): void
    {
        DB::transaction(function () use ($txLog, $wallet, $userId, $amount, $providerData) {
            # Increment wallet.amount directly
            Wallet::where('id', $wallet->id)->increment('amount', $amount);

            # Update Debit Log
            $txLog->update([
                'status'            => 'refunded',
                'provider_response' => $providerData,
                'description'       => $txLog->description . ' [FAILED - REFUNDED]',
            ]);

            # Zero out Profit Entry
            BuyGiftCardProfit::where('transaction_reference', $txLog->transaction_reference)
                ->update([
                    'status'     => 'refunded',
                    'profit_ngn' => 0.00,
                ]);

            # Audit Trail Credit Entry
            TransactionLog::create([
                'user_id'               => $userId,
                'wallet_id'             => $wallet->id,
                'idempotency_key'       => 'REFUND_' . $txLog->idempotency_key,
                'type'                  => 'credit',
                'image'                 =>($txLog->paylode->image),
                'category'              => 'giftcard_buy_refund',
                'amount'                => $amount,
                'transaction_reference' => 'REF_' . $txLog->transaction_reference,
                'service_type'          => 'giftcard',
                'status'                => 'completed',
                'provider'              => 'system',
                'channel'               => 'api',
                'currency'              => 'NGN',
                'description'           => "Refund for ({$txLog->paylode->product_name}) purchase",
                'payload'               => $providerData,
            ]);
        });
    }


    /**
     * Retrieve transaction details (including card code & pin) from Sogo.
     */
    public function getSogoTransactionDetails(string $reference): array
    {
        try {
            $url = $this->getBaseUrl() . '/transactions/' . $reference;
            $responseString = self::sendApiRequest($url, [], 'GET');

            $responseData = is_array($responseString) ? $responseString : json_decode($responseString, true);

            GiftCardLogger::log("Sogo gift card details retrieved", is_array($responseData) ? $responseData : []);

            return is_array($responseData) ? $responseData : [];

        } catch (\Throwable $e) {
            $isNotFound = str_contains($e->getMessage(), '404') || str_contains($e->getMessage(), 'not_found');
            $isSandbox  = str_contains($this->getBaseUrl(), 'sandbox');

            // Handle Sogo Sandbox Non-Persisted 404 Exception Gracefully
            if ($isNotFound && $isSandbox) {
                GiftCardLogger::log("Sogo Sandbox Notice: Transaction non-persisted (Returning Sandbox Mock Data)", [
                    'reference' => $reference,
                ]);

                return [
                    'status' => 'success',
                    'data'   => [
                        'reference' => $reference,
                        'cards'     => [
                            [
                                'code'      => 'SBX-MOCK-CARD-CODE-99812',
                                'pin'       => '1234',
                                'claim_url' => 'https://sandbox.sogo.africa/redeem',
                            ]
                        ],
                        'metadata'  => [
                            'code'      => 'SBX-MOCK-CARD-CODE-99812',
                            'pin'       => '1234',
                            'claim_url' => 'https://sandbox.sogo.africa/redeem',
                        ]
                    ]
                ];
            }

            GiftCardLogger::error('Failed to fetch Sogo transaction details', [
                'reference' => $reference,
                'error'     => $e->getMessage(),
            ]);

            return [];
        }
    }
}
