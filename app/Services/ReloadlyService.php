<?php


namespace App\Services;

use App\Models\PaymentServiceCharges;
use App\Models\TransactionLog;
use App\Models\Wallet;
use App\Helpers\Utility;
use App\Helpers\BillLogger;
use App\Events\PushNotificationEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReloadlyService
{
    private $authUrl;
    private $giftcardBaseUrl;
    private $topupBaseUrl;
    private $clientId;
    private $clientSecret;
    private $accessToken;

    public function __construct()
    {
        $this->clientId     = config('services.reloadly.client_id');
        $this->clientSecret = config('services.reloadly.client_secret');
        $this->authUrl      = 'https://auth.reloadly.com/oauth/token';

        $this->giftcardBaseUrl = "https://giftcards.reloadly.com";

        $this->topupBaseUrl = "https://topups.reloadly.com";
        $this->accessToken = null;

    }

    /**
     * Get or refresh OAuth 2.0 Access Token based on Target Service Audience
     */
    private function getAccessToken(string $audience): string
    {
        try {
            $body = [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'grant_type' => 'client_credentials',
                'audience' => $audience
            ];

            $response = $this->makeCurlRequest($this->authUrl, 'POST', [], $body);
            return $response['access_token'] ?? '';
        } catch (\Exception $e) {
            BillLogger::error("Reloadly Token Generation Error: " . $e->getMessage());
            return '';
        }
    }

    /* =========================================================================
     |  AIRTIME & DATA BUNDLE SERVICES
     | ========================================================================= */

    /**
     * 1. Get List of Supported International Topup Countries
     */
    public function getSupportedCountries(): \Illuminate\Http\JsonResponse
    {
        $token = $this->getAccessToken($this->topupBaseUrl);
        $url = "{$this->topupBaseUrl}/countries";

        $headers = [
            "Authorization: Bearer {$token}",
            "Accept: application/com.reloadly.topups-v1+json"
        ];

        $data = $this->makeCurlRequest($url, 'GET', $headers);

        return response()->json([
            'status' => true,
            'message' => 'Supported countries retrieved successfully',
            'data' => $data
        ]);
    }
    /**
     * 2. Auto-Detect Operator Details by Phone Number & ISO Country Code
     */
    public function getOperatorByPhone($data): JsonResponse
    {
        $token = $this->getAccessToken($this->topupBaseUrl);


        $cleanPhone = preg_replace('/[^0-9]/', '', $data['phone']);
        $countryCode = strtoupper(trim($data['code']));

        $url = "{$this->topupBaseUrl}/operators/auto-detect/phone/{$cleanPhone}/countries/{$countryCode}";

        $headers = [
            "Authorization: Bearer {$token}",
            "Accept: application/com.reloadly.topups-v1+json"
        ];

        $data = $this->makeCurlRequest($url, 'GET', $headers);

        return response()->json([
            'status' => true,
            'message' => 'Supported countries retrieved successfully',
            'data' => $data
        ]);
    }



    /**
     * Fetch available data bundles/options for an international number
     */
    public function getOperatorDataBundles(array $data): \Illuminate\Http\JsonResponse
    {
        $token = $this->getAccessToken($this->topupBaseUrl);

        $cleanPhone = preg_replace('/[^0-9]/', '', $data['phone']);
        $countryCode = strtoupper(trim($data['code']));

        $url = "{$this->topupBaseUrl}/operators/auto-detect/phone/{$cleanPhone}/countries/{$countryCode}";

        $headers = [
            "Authorization: Bearer {$token}",
            "Accept: application/com.reloadly.topups-v1+json"
        ];

        $operator = $this->makeCurlRequest($url, 'GET', $headers);


        return response()->json([
            'status' => true,
            'message' => 'Data bundles retrieved successfully',
            'data' => [
                'operator_id' => $operator['id'],
                'operator_name' => $operator['name'],
                'supports_data' => !empty($dataBundles),
                'bundles' => $operator
            ]
        ]);
    }

    /**
     * 3. Purchase International Airtime or Data Bundle
     * @throws \Exception
     */

    public function purchaseAirtimeOrData(array $data): \Illuminate\Http\JsonResponse
    {
        try {
            $token = $this->getAccessToken($this->topupBaseUrl);
            $url = "{$this->topupBaseUrl}/topups";

            $headers = [
                "Authorization: Bearer {$token}",
                "Accept: application/com.reloadly.topups-v1+json"
            ];

            $body = [
                'operatorId' => $data['operator_id'],
                'amount' => $data['amount'],
                'useLocalAmount' => true,
                'customIdentifier' => Utility::token() ,
                'recipientPhone' => [
                    'countryCode' => strtoupper($data['code']),
                    'number' => preg_replace('/[^0-9]/', '', $data['phone'])
                ]
            ];

            $response = $this->makeCurlRequest($url, 'POST', $headers, $body);
            return self::processTopupResponse($response, $data);

        } catch (\Exception $e) {
            return self::processTopupResponse([
                'status' => 'FAILED',
                'message' => $e->getMessage()
            ], $data);
        }
    }


    private static function processTopupResponse($response, array $data): JsonResponse
    {
       # Parse response string/array safely
        $response_array = is_array($response) ? $response : json_decode($response, true);
        $response_string = is_string($response) ? $response : json_encode($response);

        $charges = self::getServiceCharges($data);
        $amount = $data['amount'] ?? 0;
        $total = $amount + $charges;
        $user = Auth::user();

       # 1. Handle malformed or empty response
        if (is_null($response_array) || !is_array($response_array)) {
            self::handleFailedTransaction(
                $data['transaction_id'],
                $data,
                "Invalid or malformed provider response",
                $data['transaction_id']
            );

            return response()->json([
                'status' => false,
                'message' => 'Invalid or malformed provider response. Please try again later.'
            ], 400);
        }

       # Safely extract Reloadly transaction status & identifier with fallbacks to internal $data
        $status = strtoupper($response_array['status'] ?? '');
        $reloadlyTxId = $response_array['transactionId']
            ?? $response_array['id']
            ?? $response_array['customIdentifier']
            ?? $data['transaction_id'];

       # 2. Successful Top-up Transaction
        if ($status === 'SUCCESSFUL') {
            $update_data = [
                'status' => 'successful',
                'image' => request()->image ?? null,
                'provider_response' => $response_string,
                'transaction_reference' => $reloadlyTxId,
                'provider_transaction_id' => $reloadlyTxId,
                'response_code' => $reloadlyTxId
            ];

            TransactionLog::update_info($data['transaction_id'], $update_data);

            $message = "International top-up of ₦" . number_format($total, 2) . " was successful.";

            if ($user) {
                self::sendSafePushNotification(
                    $user,
                    'Transaction Successful',
                    "Your payment of ₦" . number_format($total, 2) . " was successful."
                );
            }

            return response()->json([
                'status' => true,
                'message' => $message
            ]);
        }

       # 3. Pending / Processing Transaction
        if (in_array($status, ['PROCESSING', 'PENDING'])) {
            TransactionLog::update_info($data['transaction_id'], [
                'status' => 'pending',
                'provider_response' => $response_string,
                'transaction_reference' => $reloadlyTxId,
                'provider_transaction_id' => $reloadlyTxId,
                'response_code' => $reloadlyTxId
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Transaction is being processed. You will be notified once completed.',
                'pending' => true
            ]);
        }

       # 4. Explicit Failure Scenarios (REFUNDED, EXPIRED, FAILED)
        if (in_array($status, ['REFUNDED', 'EXPIRED', 'FAILED'])) {
            $failureReason = $response_array['message'] ?? $response_array['description'] ?? 'Transaction failed';

            self::handleFailedTransaction(
                $data['transaction_id'],
                $data,
                $failureReason,
                $reloadlyTxId
            );

            if ($user) {
                self::sendSafePushNotification(
                    $user,
                    'Transaction Failed',
                    "Your payment of ₦" . number_format($data['amount'], 2) . " failed"
                );
            }

            return response()->json([
                'status' => false,
                'message' => $failureReason
            ], 400);
        }

       # 5. API Key / Auth Error or Unhandled HTTP Errors
        if (isset($response_array['errorCode']) || isset($response_array['error'])) {
            $errorMessage = $response_array['message'] ?? $response_array['error'] ?? 'Provider error occurred';

            self::handleFailedTransaction($data['transaction_id'], $data, $errorMessage, $reloadlyTxId);

            if ($user) {
                self::sendSafePushNotification(
                    $user,
                    'Transaction Failed',
                    "Your payment of ₦" . number_format($data['amount'], 2) . " failed"
                );
            }

            return response()->json([
                'status' => false,
                'message' => $errorMessage
            ], 400);
        }

       # 6. Default Fallback Case
        TransactionLog::update_info($data['transaction_id'], [
            'status' => 'pending',
            'provider_response' => $response_string,
            'transaction_reference' => $reloadlyTxId,
            'provider_transaction_id' => $reloadlyTxId,
            'response_code' => $reloadlyTxId
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Transaction is being processed. You will be notified once completed.',
            'pending' => true
        ]);
    }

    private function getInternationalAirtimeResponse(): array
    {
        return [
            'transactionId' => 178231,
            'status' => 'FAILED',
            'operatorTransactionId' => null,
            'customIdentifier' => '687308',
            'recipientPhone' => '2348117283226',
            'recipientEmail' => null,
            'senderPhone' => null,
            'countryCode' => 'NG',
            'operatorId' => 344,
            'operatorName' => 'Glo Nigeria',
            'discount' => 0,
            'discountCurrencyCode' => 'USD',
            'requestedAmount' => 50,
            'requestedAmountCurrencyCode' => 'NGN',
            'deliveredAmount' => 50,
            'deliveredAmountCurrencyCode' => 'NGN',
            'transactionDate' => '2026-08-20 13:04:18',
            'pinDetail' => null,
            'fee' => 0,
            'balanceInfo' => [
                'oldBalance' => 0.79978,
                'newBalance' => 0.75832,
                'cost' => 0.04146,
                'currencyCode' => 'USD',
                'currencyName' => 'US Dollar',
                'updatedAt' => '2026-08-20 13:01:06',
            ],
        ];
    }


    /* =========================================================================
     |  GIFTCARD SERVICES
     | ========================================================================= */

    public function buyGiftcard($data): JsonResponse
    {
        try {
            $token = $this->getAccessToken($this->giftcardBaseUrl);

            $url = "{$this->giftcardBaseUrl}/orders";
            $headers = [
                "Authorization: Bearer {$token}"
            ];
            $body = [
                'unitPrice' => $data['amount'],
                'quantity' => $data['quantity'],
                'useLocalAmount' => true,
                'productId' => $data['product_id'],
                'countryCode' => $data['recipient_country_code'],
                'senderName' => Auth::user()->first_name . ' ' . Auth::user()->last_name,
                'recipientPhoneDetails' => [
                    'countryCode' => $data['recipient_country_code'],
                    'phoneNumber' => $data['recipient_phone']
                ]
            ];

            $response = $this->makeCurlRequest($url, 'POST', $headers, $body);
            return self::process_response($response, $data);

        } catch (\Exception $e) {
            TransactionLog::update_info($data['transaction_id'], [
                'status' => 'failed',
                'provider_response' => $e->getMessage(),
                'amount_after' => $data['amount_after'] + $data['amount']
            ]);
            Wallet::add_to_wallet($data['amount']);
            return response()->json([
                'status' => false,
                'message' => 'Transaction Failed',
            ], 400);
        }
    }

    public function giftcardFxRate($data)
    {
        try {
            $token = $this->getAccessToken($this->giftcardBaseUrl);

            $url = "{$this->giftcardBaseUrl}/fx-rate?currencyCode={$data['currencyCode']}&amount={$data['amount']}";
            $headers = ["Authorization: Bearer {$token}"];

            $res = $this->makeCurlRequest($url, 'GET', $headers);

            return [
                'sender_currency' => $res['senderCurrency'],
                'sender_amount' => $res['senderAmount'],
                'recipient_currency' => $res['recipientCurrency'],
                'recipient_amount' => $res['recipientAmount']
            ];

        } catch (\Exception $e) {
            return null;
        }
    }

    public function getGiftcardList(): JsonResponse
    {
        try {
            $token = $this->getAccessToken($this->giftcardBaseUrl);
            $url = "{$this->giftcardBaseUrl}/products";
            $headers = ["Authorization: Bearer {$token}"];

            $data = $this->makeCurlRequest($url, 'GET', $headers);

            return response()->json([
                'status' => true,
                'message' => "Gift cards retrieved successfully",
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => "Gift cards could not be retrieved",
            ], 400);
        }
    }


    /* =========================================================================
     |  HELPERS & UTILITIES
     | ========================================================================= */



    private function makeCurlRequest($url, $method = 'GET', $headers = [], $body = null)
    {
        try {
            $ch = curl_init();

            $defaultHeaders = [
                'Content-Type: application/json'
            ];
            $finalHeaders = array_merge($defaultHeaders, $headers);

            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                if ($body !== null) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? json_encode($body) : $body);
                }
            }

            curl_setopt($ch, CURLOPT_HTTPHEADER, $finalHeaders);

            $response = curl_exec($ch);
            $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if (curl_errno($ch)) {
                $error = curl_error($ch);
                curl_close($ch);
                throw new \Exception("cURL Error: $error");
            }

            curl_close($ch);

            if ($httpcode >= 400) {
                // Log full error response internally for debugging
                BillLogger::error("Reloadly API HTTP {$httpcode} Error", [
                    'url'      => $url,
                    'method'   => $method,
                    'response' => $response,
                ]);

                // Check if error response contains provider balance errors
                if (
                    stripos($response, 'INSUFFICIENT_BALANCE') !== false ||
                    stripos($response, 'Insufficient funds') !== false
                ) {
                    throw new HttpException(400, "Service temporarily unavailable, please try again later.");
                }

                throw new HttpException(400, "Service temporarily unavailable, please try again later.");
            }

            return json_decode($response, true);

        } catch (HttpException $e) {
            // Rethrow already formatted HttpExceptions directly
            throw $e;
        } catch (\Throwable $e) {
            // Log unexpected PHP/cURL errors
            BillLogger::error("Reloadly Exception", [
                'url'     => $url,
                'message' => $e->getMessage(),
                'line'    => $e->getLine(),
            ]);

            // Throw an explicit 400 Bad Request HTTP exception
            throw new HttpException(400, "Service temporarily unavailable, please try again later.");
        }
    }
    private static function process_response($response, $data): JsonResponse
    {
        $response_array = is_array($response) ? $response : json_decode($response, true);
        if (($response_array['status'] ?? '') === 'SUCCESSFUL') {
            TransactionLog::update_info($data['transaction_id'], [
                'status' => 'successful',
                'provider_response' => $response
            ]);

            return response()->json([
                'status' => true,
                'message' => "You have successfully purchased giftcard"
            ]);
        } else {
            TransactionLog::update_info($data['transaction_id'], [
                'status' => 'failed',
                'provider_response' => $response,
                'amount_after' => $data['amount_after'] + $data['amount']
            ]);
            Wallet::add_to_wallet($data['amount']);
            return response()->json([
                'status' => false,
                'message' => $response_array['response_description'] ?? 'Gift card purchase failed.'
            ], 400);
        }
    }

    private static function handleFailedTransaction($transactionId, $data, $reason = null, $requestId=null): void
    {
        DB::transaction(function () use ($transactionId, $data, $reason, $requestId) {

            $transaction = TransactionLog::with(['user', 'wallet'])
                ->lockForUpdate()
                ->find($transactionId);

            if (!$transaction) {
                BillLogger::error('Transaction not found for reversal', [
                    'transaction_id' => $transactionId
                ]);
                return;
            }

           # Idempotency guard
            if (in_array($transaction->status, ['failed', 'refunded', 'successful'])) {
                return;
            }

            $wallet = $transaction->wallet;
            $user   = $transaction->user;
            $amount = (float) $data['amount'];

            if (!$wallet || !$user) {
                throw new \Exception('Wallet or user missing during reversal');
            }

            $balanceBefore = $wallet->amount;

            self::creditUserWallet($user, $amount, $transaction);

            $balanceAfter = $wallet->fresh()->amount;
            $transaction->update([
                'status'         => 'failed',
                'amount_before'  => $balanceBefore,
                'amount_after'   => $balanceAfter,
                'provider_response' => $reason,
            ]);

            BillLogger::log('Vending transaction refunded', [
                'transaction_id' => $transaction->id,
                'refund_amount'  => $amount,
            ]);
        });

    }


    private static function sendSafePushNotification($user, string $title, string $message): void
    {
        try {
            event(new PushNotificationEvent($user, $title, $message));
        } catch (\Throwable $e) {
            BillLogger::error("Push notification event failed", [
                'user_id' => $user->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private static function creditUserWallet($user, $amount, $transaction): void
    {
        $wallet = $transaction->wallet;
        $wallet->increment('amount', $amount);

        BillLogger::log('User wallet credited', [
            'user_id' => $user->id,
            'amount' => $amount,
            'transaction_id' => $transaction->id
        ]);
    }



    private static  function getServiceCharges($data)
    {
        $map = [
            'electricity_type' => 'electricity',
            'cable_type'       => 'tv',
            'waec_type'        => 'epin_waec',
            'jamb_type'        => 'epin_jamb',
            'giftcard'          => 'giftcard'
        ];

        foreach ($map as $requestKey => $chargeKey) {
            if (isset($data[$requestKey])) {
                return PaymentServiceCharges::get($chargeKey, 0);
            }
        }

        return request()->charges;
    }
}
