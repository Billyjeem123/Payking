<?php

namespace App\Services;

use App\Events\PushNotificationEvent;
use App\Helpers\BillLogger;
use App\Helpers\BettingLogger;
use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\v1\Crypto\CryptoToCashController;
use App\Models\CryptoDepositIntent;
use App\Models\CryptoToCashDepositAddress;
use App\Models\PaymentServiceCharges;
use App\Models\PlatformRevenue;
use App\Models\TransactionLog;
use App\Models\UserActivityLog;
use App\Models\Wallet;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SogoAfricaService
{
    private array $dataAirtimeList = [];
    private array $cableList = [];
    private array $electricityList = [];
    private array $waecServices = [];
    private array $jambServices = [];
    private array $broadBandServices = [];
    private string $base_url;

    public function __construct()
    {
        $this->base_url = config('services.sugo.base_url', 'https://api.sogo.africa/v1/');

        $this->dataAirtimeList = [
            ['name' => 'Mtn', 'img' => url('assets/images/vtu/mtn.jpg'), 'airtime_code' => "mtn", 'data_code' => "mtn-data"],
            ['name' => '9mobile', 'img' => url('assets/images/vtu/etisalat.jpg'), 'airtime_code' => "etisalat", 'data_code' => "etisalat-data"],
            ['name' => 'Airtel', 'img' => url('assets/images/vtu/airtel.jpg'), 'airtime_code' => "airtel", 'data_code' => "airtel-data"],
            ['name' => 'Glo', 'img' => url('assets/images/vtu/glo.jpg'), 'airtime_code' => "glo", 'data_code' => "glo-data"],
        ];

        $this->cableList = [
            ['name' => 'DSTV', 'img' => url('assets/images/cable/dstv.jpg'), 'serviceID' => "dstv", 'convenience_fee' => 0],
            ['name' => 'GOTv Payment', 'img' => url('assets/images/cable/gotv.jpg'), 'serviceID' => "gotv", 'convenience_fee' => 0],
            ['name' => 'StarTimes Subscription', 'img' => url('assets/images/cable/startimes.jpg'), 'serviceID' => "startimes", 'convenience_fee' => 0],
            ['name' => 'ShowMax', 'img' => url('assets/images/cable/showmax.jpg'), 'serviceID' => "showmax", 'convenience_fee' => 0]
        ];

        $this->electricityList = [
            ['name' => 'Aba Electricity - ABEDC', 'img' => url('assets/images/electricity/aba.png'), 'serviceID' => "abedc", 'convenience_fee' => 0],
            ['name' => 'Abuja Electric - AEDC', 'img' => url('assets/images/electricity/abuja.jpeg'), 'serviceID' => "aedc", 'convenience_fee' => 0],
            ['name' => 'Benin Electric - BEDC', 'img' => url('assets/images/electricity/benin.jpeg'), 'serviceID' => "bedc", 'convenience_fee' => 0],
            ['name' => 'Enugu Electric - EEDC', 'img' => url('assets/images/electricity/enugu.png'), 'serviceID' => "eedc", 'convenience_fee' => 0],
            ['name' => 'Eko Electric - EKEDC', 'img' => url('assets/images/electricity/ekedc.jpg'), 'serviceID' => "ekedc", 'convenience_fee' => 0],
            ['name' => 'Ibadan Electric - IBEDC', 'img' => url('assets/images/electricity/ibd.png'), 'serviceID' => "ibedc", 'convenience_fee' => 0],
            ['name' => 'Ikeja Electric - IKEDC', 'img' => url('assets/images/electricity/ikeja.png'), 'serviceID' => "ikedc", 'convenience_fee' => 0],
            ['name' => 'Jos Electric - JED', 'img' => url('assets/images/electricity/jos.jpeg'), 'serviceID' => "jed", 'convenience_fee' => 0],
            ['name' => 'Kaduna Electric - KAEDCO', 'img' => url('assets/images/electricity/kaduna.jpeg'), 'serviceID' => "kaedco", 'convenience_fee' => 0],
            ['name' => 'Kano Electric - KEDCO', 'img' => url('assets/images/electricity/kano.png'), 'serviceID' => "kedco", 'convenience_fee' => 0],
            ['name' => 'Port Harcourt Electric - PHED', 'img' => url('assets/images/electricity/ph.jpeg'), 'serviceID' => "phed", 'convenience_fee' => 0],
            ['name' => 'Yola Electric - YEDC', 'img' => url('assets/images/electricity/yola.png'), 'serviceID' => "yedc", 'convenience_fee' => 0],
        ];

        $this->waecServices = [
            ['name' => 'WAEC Result Checker', 'serviceID' => "waec", 'convenience_fee' => 0],
            ['name' => 'WAEC Registration', 'serviceID' => "waec-registration", 'convenience_fee' => 0],
        ];

        $this->broadBandServices = [
            ['name' => 'Smile Data', 'serviceID' => "smile-direct", 'convenience_fee' => 0],
            ['name' => 'Spectranet', 'serviceID' => "spectranet", 'convenience_fee' => 0],
        ];

        $this->jambServices = [
            ['name' => 'Jamb Pin', 'serviceID' => "jamb", 'convenience_fee' => 0],
        ];




    }



    private static function process_response($response, array $data): JsonResponse
    {
      # Handle double-encoded or stringified JSON responses
        $response_array = is_string($response) ? json_decode($response, true) : $response;

        if (is_string($response_array)) {
            $response_array = json_decode($response_array, true);
        }

        $user = Auth::user();
        $charges = self::getServiceCharges($data);
        $amount = $data['amount'] ?? 0;
        $total = $amount + $charges;

        if (!is_array($response_array)) {
            self::handleFailedTransaction($data['transaction_id'], $data, "Invalid or malformed provider response");

            return response()->json([
                'status' => false,
                'message' => 'Invalid or malformed provider response. Please try again later.'
            ], 400);
        }

      # 1. Extract transaction data and status string
        $tx = $response_array['transaction'] ?? [];
        $statusValue = strtolower($tx['status']['value'] ?? '');
        $reference = $tx['reference'] ?? $tx['id'] ?? null;
        $message = $response_array['message'] ?? 'Transaction processed successfully.';

      # 2. Successful / Completed
        if (in_array($statusValue, ['completed', 'successful', 'success'])) {
            self::recordSudoProfit($response_array, $data);

            $update_data = [
                'status'            => 'successful',
                'image'             => request()->image,
                'provider_response' => is_array($response) ? json_encode($response) : $response,
                'vtpass_transaction_id'     => $reference
            ];

            TransactionLog::update_info($data['transaction_id'], $update_data);

            self::sendPushNotification(
                $user,
                'Transaction Successful',
                "Your payment of ₦" . number_format($total, 2) . " was successful."
            );

            return response()->json([
                'status'  => true,
                'message' => $message
            ]);
        }

      # 3. Processing / Pending (Matches Sogo's "processing" status)
        elseif (in_array($statusValue, ['processing', 'pending'])) {
            TransactionLog::update_info($data['transaction_id'], [
                'status'                => 'pending',
                'provider_response'     => is_array($response) ? json_encode($response) : $response,
                'transaction_reference' => $reference,
                'vtpass_transaction_id'         => $reference
            ]);

            return response()->json([
                'status'  => true,
                'message' => $message,
                'pending' => true
            ]);
        }

      # 4. Failed or Cancelled
        else {
            $failureReason = $tx['failure_reason'] ?? $message;
            self::handleFailedTransaction($data['transaction_id'], $data, $failureReason);

            self::sendPushNotification(
                $user,
                'Transaction Failed',
                "Your payment of ₦" . number_format($data['amount'], 2) . " failed"
            );

            return response()->json([
                'status'  => false,
                'message' => $failureReason
            ]);
        }
    }
    private static function getServiceCharges(array $data)
    {
        $map = [
            'electricity_type' => 'electricity',
            'cable_type'       => 'tv',
            'waec_type'        => 'epin_waec',
            'jamb_type'        => 'epin_jamb',
            'giftcard'         => 'giftcard'
        ];

        foreach ($map as $requestKey => $chargeKey) {
            if (isset($data[$requestKey])) {
                return PaymentServiceCharges::get($chargeKey, 0);
            }
        }

        return request()->charges ?? 0;
    }

    private static function recordSudoProfit(array $response_array, array $data): void
    {
        try {
            $tx = $response_array['data'] ?? [];
            $amount = (float) ($tx['amount'] ?? $data['amount'] ?? 0);
            $commission = (float) ($tx['commission'] ?? 0);

            PlatformRevenue::create([
                'user_id'          => Auth::id(),
                'transaction_id'   => $tx['_id'] ?? $data['transaction_id'],
                'product_name'     => $tx['biller'] ?? $data['service_type'] ?? 'Sudo Bill',
                'type'             => $data['service_type'] ?? 'bill_payment',
                'status'           => 'successful',
                'amount'           => $amount,
                'unit_price'       => $amount,
                'commission'       => $commission,
                'profit'           => $commission,
                'platform'         => 'sugo_africa',
                'platform'         => 'sugo_africa',
                'platform_charges' => request()->charges ?? 0,
                'channel'          => 'api',
                'response_code'    => $response_array['statusCode'] ?? 200,
                'transaction_date' => now(),
                'raw_response'     => $response_array
            ]);
        } catch (\Exception $e) {
            BillLogger::error("Error recording Sudo profit", ['error' => $e->getMessage()]);
        }
    }

    # --- GETTERS & METADATA OPTIONS ---

    public function getAirtimeList(): JsonResponse
    {
        $airtimeList = array_map(function($service) {
            unset($service['data_code']);
            return $service;
        }, $this->dataAirtimeList);

        return response()->json([
            'status' => true,
            'message' => "Airtime list retrieved successfully",
            'airtime_list' => array_values($airtimeList)
        ], 200);
    }

    public function getDataList(): JsonResponse
    {
        $dataList = array_map(function($service) {
            unset($service['airtime_code']);
            return $service;
        }, $this->dataAirtimeList);

        return response()->json([
            'status' => true,
            'message' => "Data list retrieved successfully",
            'airtime_list' => array_values($dataList)
        ], 200);
    }

    public function getCableList(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => "Cable list retrieved successfully",
            'cable_list' => $this->cableList
        ], 200);
    }

    public function getElectricityList(): JsonResponse
    {

        return response()->json([
            'status' => true,
            'message' => "Electricity list retrieved successfully",
            'electricity_list' => $this->electricityList
        ], 200);
    }

    public function getWaecList(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => "Waec list retrieved successfully",
            'cable_list' => $this->waecServices
        ], 200);
    }

    public function jambServices(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => "Jamb list retrieved successfully",
            'jamb_list' => $this->jambServices
        ], 200);
    }

    public function getBroadbandLists(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => "Broadband list retrieved successfully",
            'broadband_lists' => $this->broadBandServices
        ], 200);
    }

    # --- DYNAMIC CATALOG & VARIATION LOOKUPS ---

    public function getDataSubOption(): JsonResponse
    {
        $network = request('data_code');

        $cleanedNetwork = $this->cleanNetworkCode($network);
        $host = $this->base_url . 'bills/data-plans?network=' . urlencode($cleanedNetwork);

        $response = self::sendApiRequest($host, [], 'GET');
        $responseArray = json_decode($response, true);

        # Check if the response contains data (handles raw array or wrapped response)
        $rawData = $responseArray['data'] ?? (is_array($responseArray) ? $responseArray : []);

        if (!empty($rawData)) {
            # Transform Sogo/Sudo data format to match VTpass schema
            $formattedData = array_map(function ($item) {
                return [
                    'variation_code'   => $item['variation_code'] ?? '',
                    'name'             => $item['name'] ?? '',
                    'variation_amount' => number_format((float) ($item['amount'] ?? 0), 2, '.', ''),
                    'fixedPrice'       => (!empty($item['fixed_price']) && $item['fixed_price'] === true) ? 'Yes' : 'No',
                ];
            }, $rawData);

            return response()->json([
                'status'  => true,
                'message' => 'Data list retrieved successfully',
                'data'    => $formattedData,
            ], 200);
        }

        return response()->json([
            'status'  => false,
            'message' => $responseArray['message'] ?? 'Unable to retrieve data',
            'data'    => [],
        ], $responseArray['statusCode'] ?? 400);
    }
    public function getCableSubOption($type): JsonResponse
    {
        # Clean provider type and build correct query URL
        $provider = strtolower(trim($type));
        $host = $this->base_url . 'bills/cable-packages?provider=' . urlencode($provider);

        $response = self::sendApiRequest($host, [], 'GET');
        $responseArray = json_decode($response, true);

        # Extract package array from data field or root array
        $rawData = $responseArray['data'] ?? (is_array($responseArray) ? $responseArray : []);

        if (!empty($rawData)) {
            # Format packages to match required VTpass schema
            $formattedData = array_map(function ($item) {
                return [
                    'variation_code'   => $item['variation_code'] ?? $item['code'] ?? '',
                    'name'             => $item['name'] ?? '',
                    'variation_amount' => number_format((float) ($item['amount'] ?? $item['price'] ?? 0), 2, '.', ''),
                    'fixedPrice'       => (!empty($item['fixed_price']) && $item['fixed_price'] === true) ? 'Yes' : 'Yes',
                ];
            }, $rawData);

            return response()->json([
                'status'  => true,
                'message' => 'Cable list retrieved successfully',
                'data'    => $formattedData,
            ], 200);
        }

        return response()->json([
            'status'  => false,
            'message' => $responseArray['message'] ?? 'Unable to retrieve data',
            'data'    => [],
        ], $responseArray['statusCode'] ?? 400);
    }


    /**
     * Clean data code to retrieve base network name (e.g., 'mtn-data' -> 'mtn')
     */
    private function cleanNetworkCode(?string $network): string
    {
        if (empty($network)) {
            return '';
        }

        return strtolower(str_replace('-data', '', $network));
    }


    public function getElectricitySubOption($type): JsonResponse
    {
        return response()->json([
            'status'  => true,
            'message' => "Electricity list retrieved successfully",
            'data'    => [
                [
                    'variation_code'   => 'prepaid',
                    'name'             => 'Prepaid',
                    'variation_amount' => '0.00',
                    'fixedPrice'       => 'Yes',
                ],
                [
                    'variation_code'   => 'postpaid',
                    'name'             => 'Postpaid',
                    'variation_amount' => '0.00',
                    'fixedPrice'       => 'Yes',
                ],
            ],
        ], 200);
    }

    # --- VERIFICATION METHODS ---

    public function verifyCable($data): JsonResponse
    {
        $host = $this->base_url . "bills/cable-tv/verify-smartcard";

        $data_to_send = [
            'provider'         => strtolower(trim($data['type'] ?? '')),
            'smartcard_number' => $data['smart_card'] ?? '',
        ];

        $response = self::sendApiRequest($host, $data_to_send, 'POST');
        $responseArray = json_decode($response, true);

        $verification = $responseArray['verification'] ?? [];

        if (!empty($verification['customer_name'])) {

            # Format raw due_date ISO string (e.g., "2026-05-29T00:00:00") into "29-MAY-26"
            $formattedDueDate = !empty($verification['due_date'])
                ? strtoupper(\Carbon\Carbon::parse($verification['due_date'])->format('d-M-y'))
                : 'N/A';

            $formattedData = [
                'Customer_Name'      => $verification['customer_name'],
                'Status'             => strtoupper($verification['status'] ?? 'ACTIVE'),
                'Due_Date'           => $formattedDueDate,
                'Customer_Number'    => $verification['smartcard_number'] ?? ($data['smart_card'] ?? ''),
                'Customer_Type'      => strtoupper($verification['provider'] ?? ($data['type'] ?? 'CABLE')),
                'Current_Bouquet'    => $verification['current_bouquet'] ?? null,
                'Renew_Amount'       => $verification['current_bouquet_price'] ?? null,
                'commission_details' => [
                    'amount'           => null,
                    'rate'             => '1.50',
                    'rate_type'        => 'percent',
                    'computation_type' => 'default'
                ]
            ];

            return response()->json([
                'status'  => true,
                'message' => "Verification successfully",
                'data'    => $formattedData
            ], 200);
        }

        return response()->json([
            'status'  => false,
            'message' => $responseArray['message'] ?? "Unable to verify customer details",
        ], $responseArray['statusCode'] ?? 400);
    }

    public function verifyElectricity($data): JsonResponse
    {
        $host = $this->base_url . "bills/electricity/verify-meter";

        $data_to_send = [
            'disco_slug'   => strtolower(trim((string) ($data['type'] ?? ''))),
            'meter_number' => trim((string) ($data['meter_number'] ?? '')),
            'meter_type'   => $this->normalizeElectricityMeterType($data),
        ];

        $response = self::sendApiRequest($host, $data_to_send, 'POST');
        $responseArray = json_decode($response, true);

        $verification = $responseArray['verification'] ?? [];

        if (!empty($verification['customer_name'])) {
            $minAmount = (float) ($verification['minimum_purchase_amount'] ?? 0);

            $formattedData = [
                'Customer_Name'         => $verification['customer_name'],
                'Address'               => $verification['address'] ?? 'N/A',
                'Meter_Number'          => $verification['meter_number'] ?? ($data['meter_number'] ?? ''),
                'Customer_Arrears'      => (float) ($verification['customer_arrears'] ?? 0),
                'Minimum_Amount'        => $minAmount,
                'Min_Purchase_Amount'   => $minAmount,
                'Meter_Type'            => strtoupper($verification['meter_type'] ?? $data_to_send['meter_type']),
                'Customer_Account_Type' => $verification['account_type'] ?? 'NMD',
                'WrongBillersCode'      => false,
                'Service'               => $data['type'] ?? '',
                'MeterNumber'           => $verification['meter_number'] ?? ($data['meter_number'] ?? ''),
                'Franchise'             => '',
                'Tariff'                => $verification['service_band'] ?? '',
                'commission_details'    => [
                    'amount'           => null,
                    'rate'             => '1.10',
                    'rate_type'        => 'percent',
                    'computation_type' => 'default',
                    'capped_at'        => null,
                ],
            ];

            return response()->json([
                'status'  => true,
                'message' => $responseArray['message'] ?? "Verification complete",
                'data'    => $formattedData
            ], 200);
        }

        return response()->json([
            'status'  => false,
            'message' => $responseArray['message'] ?? "Unable to verify meter number",
            'data'    => ['WrongBillersCode' => true]
        ], $responseArray['statusCode'] ?? 400);
    }

    # --- PURCHASE EXECUTION METHODS ---

    public function buyAirtime($data): JsonResponse
    {
        try {
            $data_to_send = [
                'network'    => $data['product_code'],
                'amount'    =>  $data['amount'],
                'phone'  => $data['phone_number'],
                'currency'  => "NGN"
            ];

            $idempotencyKey = request()->attributes->get('idempotency_key');
            $response = self::sendApiRequest($this->base_url . 'bills/airtime', $data_to_send, 'POST', $idempotencyKey);
            return self::process_response($response, $data);
        } catch (\Throwable $e) {
            self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    public function buyData($data): JsonResponse
    {
        try {
            $data_to_send = [
                'network'    => $this->cleanNetworkCode($data['product_code']),
                'phone'    =>  $data['phone_number'],
                'variation_code'   => $data['variation_code'],
            ];

            $idempotencyKey = request()->attributes->get('idempotency_key');
            $response = self::sendApiRequest($this->base_url . 'bills/data', $data_to_send, 'POST', $idempotencyKey);
            return self::process_response($response, $data);
        } catch (\Throwable $e) {
            self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    public function buyCable($data): JsonResponse
    {
        try {
            $data_to_send = [
                'provider'    => $data['cable_type'],
                'smartcard_number'  => $data['smartcard'],
                'subscription_type' => 'change',
                'variation_code'   => $data['variation_code'],
                'amount'    =>  $data['amount'],
                "quantity" => 1
            ];
            $idempotencyKey = request()->attributes->get('idempotency_key');
            $response = self::sendApiRequest($this->base_url . 'bills/cable-tv', $data_to_send, 'POST', $idempotencyKey);
            return self::process_response($response, $data);
        } catch (\Throwable $e) {
            self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    public function buyElectricity($data): JsonResponse
    {
        try {
            $data_to_send = [
                'disco_slug'   => strtolower(trim((string) ($data['electricity_type'] ?? ''))),
                'amount'       => $data['amount'],
                'meter_number' => trim((string) ($data['meter_number'] ?? '')),
                'meter_type'   => $this->normalizeElectricityMeterType($data),
            ];

            $idempotencyKey = request()->attributes->get('idempotency_key');
            $response = self::sendApiRequest($this->base_url . 'bills/electricity', $data_to_send, 'POST', $idempotencyKey);
            return self::process_response($response, $data);
        } catch (\Throwable $e) {
            self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    private function normalizeElectricityMeterType(array $data): string
    {
        $raw = strtolower(trim((string) (
            $data['variation_code']
            ?? $data['payment_type']
            ?? $data['meter_type']
            ?? 'prepaid'
        )));

        return in_array($raw, ['prepaid', 'postpaid'], true) ? $raw : 'prepaid';
    }

    # --- BASE API HTTP CLIENT ---


    public static function sendApiRequest(string $url, array $data = [], string $method = 'GET', ?string $idempotencyKey = null): string
    {
        try {
            $client = new Client([
                'timeout'         => 30,
                'connect_timeout' => 10,
            ]);

            $headers = [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . config('services.sugo.secret_key'),
            ];

            if (!empty($idempotencyKey)) {
                $headers['Idempotency-Key'] = $idempotencyKey;
            }

            $options = ['headers' => $headers];

            if ($method === 'GET' && !empty($data)) {
                $url .= '?' . http_build_query($data);
            } elseif ($method === 'POST' && !empty($data)) {
                $options['json'] = $data;
            }

            $response = $client->request($method, $url, $options);
            return $response->getBody()->getContents();

        } catch (RequestException $e) {
            BillLogger::error("SOGO AFRICA NETWORK ERROR", ['url' => $url, 'message' => $e->getMessage()]);

          # If Sogo API returned an HTTP error response (4xx / 5xx), return the actual raw body
            if ($e->hasResponse()) {
                return $e->getResponse()->getBody()->getContents();
            }

          # Connection timeout or DNS failure fallback
            return json_encode([
                'statusCode' => 400,
                'message'    => 'Network connection error or API timeout.',
                'data'       => []
            ]);
        } catch (\Exception $e) {
            BillLogger::error("SOGO AFRICA UNEXPECTED ERROR", ['url' => $url, 'message' => $e->getMessage()]);

            return json_encode([
                'statusCode' => 400,
                'message'    => 'Unable to process transaction at this time.',
                'data'       => []
            ]);
        }
    }
    # --- UTILITIES & REVERSAL LOGIC ---

    private static function handleFailedTransaction($transactionId, $data, $reason = null): void
    {
        DB::transaction(function () use ($transactionId, $data, $reason) {
            $transaction = TransactionLog::with(['user', 'wallet'])
                ->lockForUpdate()
                ->find($transactionId);

            if (!$transaction || in_array($transaction->status, ['failed', 'refunded', 'successful'])) {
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
                'status'            => 'failed',
                'amount_before'     => $balanceBefore,
                'amount_after'      => $balanceAfter,
                'provider_response' => $reason,
            ]);

            BillLogger::log('Sudo Africa transaction refunded', [
                'transaction_id' => $transaction->id,
                'refund_amount'  => $amount,
            ]);
        });

        self::trackBillPaymentEvent('bill_payment_failed', $data);
    }

    private static function creditUserWallet($user, $amount, $transaction): void
    {
        $wallet = $transaction->wallet;
        $wallet->increment('amount', $amount);

        BillLogger::log('User wallet credited', [
            'user_id'        => $user->id,
            'amount'         => $amount,
            'transaction_id' => $transaction->id
        ]);
    }



    private static function trackBillPaymentEvent(string $activity, array $data): void
    {
        $userId = Auth::id() ?? $data['user_id'] ?? null;

        UserActivityLog::create([
            'user_id'     => $userId,
            'activity'    => $activity,
            'description' => "Bill payment of ₦{$data['amount']} failed and payment refunded successfully.",
            'page_url'    => request()->fullUrl(),
            'properties'  => $data,
            'ip_address'  => request()->ip(),
            'user_agent'  => request()->userAgent() ?? 'Unknown',
        ]);
    }

    private static function sendPushNotification($user, string $title, string $message): void
    {
        if (!$user) return;

        try {
            event(new PushNotificationEvent($user, $title, $message, ['category' => 'transaction']));
            BillLogger::log("Push notification sent", ['user_id' => $user->id]);
        } catch (\Throwable $e) {
            BillLogger::error("Push notification failed", ['error' => Utility::getExceptionDetails($e)]);
        }
    }



    public function getBetSites(): JsonResponse
    {
        try {
            $sogoProviders = [
                ['slug' => '1xbet',        'name' => '1xBet',        'label' => '1xBet'],
                ['slug' => 'bangbet',      'name' => 'BangBet',      'label' => 'BangBet'],
                ['slug' => 'bet9ja',       'name' => 'Bet9ja',       'label' => 'Bet9ja'],
                ['slug' => 'betking',      'name' => 'BetKing',      'label' => 'BetKing'],
                ['slug' => 'betland',      'name' => 'BetLand',      'label' => 'BetLand'],
                ['slug' => 'betlion',      'name' => 'BetLion',      'label' => 'BetLion'],
                ['slug' => 'betway',       'name' => 'BetWay',       'label' => 'BetWay'],
                ['slug' => 'cloudbet',     'name' => 'CloudBet',     'label' => 'CloudBet'],
                ['slug' => 'livescorebet', 'name' => 'LiveScoreBet', 'label' => 'LiveScoreBet'],
                ['slug' => 'merrybet',     'name' => 'MerryBet',     'label' => 'MerryBet'],
                ['slug' => 'naijabet',     'name' => 'NaijaBet',     'label' => 'NaijaBet'],
                ['slug' => 'nairabet',     'name' => 'NairaBet',     'label' => 'NairaBet'],
                ['slug' => 'sportybet',    'name' => 'SportyBet',    'label' => 'SportyBet'],
                ['slug' => 'supabet',      'name' => 'SupaBet',      'label' => 'SupaBet'],
            ];

            $logoFiles = [
                '1xbet'        => '1xbet.png',
                'bangbet'      => 'bangbet.jpg',
                'bet9ja'       => 'betnaija.jpeg',
                'betking'      => 'betking.jpeg',
                'betland'      => 'betland.jpg',
                'betlion'      => 'betlion.jpg',
                'betway'       => 'betway.png',
                'cloudbet'     => 'cloudbet.jpg',
                'livescorebet' => 'livescorebet.jpg',
                'merrybet'     => 'merrybet.jpeg',
                'naijabet'     => 'naijabet.jpeg',
                'nairabet'     => 'nairabet.jpg',
                'sportybet'    => 'sportybet.png',
                'supabet'      => 'supabet.jpg',
            ];

            $details = array_map(function ($provider) use ($logoFiles) {
                $slug = strtolower($provider['slug']);

                $logoFile = $logoFiles[$slug] ?? 'default.png';

                return [
                    'name'        => strtoupper($provider['name']),
                    'product'     => $slug,
                    'description' => $provider['label'] ?? null,
                    'logo'        => url("assets/images/bet/{$logoFile}"),
                    'active'      => true,
                    'limits'      => [
                        'fixed_price' => false,
                        'min_amount'  => 100,
                        'max_amount'  => 50000,
                    ],
                ];
            }, $sogoProviders);

            return response()->json([
                'status' => 'success',
                'data'   => [
                    'response' => 200,
                    'status'   => 'true',
                    'message'  => 'Successful',
                    'details'  => $details,
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Service temporarily unavailable',
            ], 400);
        }
    }


    /**
     * Verify Customer Betting Account via Sogo Africa
     *
     * @param array $data
     * @return JsonResponse
     */
    public function verifyBettingAccount(array $data): JsonResponse
    {
        BillLogger::log('Verify betting account via Sogo', ['data' => $data]);

        try {
            $baseUrl = rtrim($this->base_url, '/');
            $host = $baseUrl . '/bills/bet-funding/verify-account';

            $dataToSend = [
                'provider'   => strtolower(trim($data['product'] ?? $data['provider'] ?? '')),
                'account_id' => (string) ($data['customer_id'] ?? $data['account_id'] ?? ''),
            ];

            $response = self::sendApiRequest($host, $dataToSend, 'POST');

          # Handle double-encoded string or array response safely
            $responseArray = is_array($response) ? $response : json_decode($response, true);
            if (is_string($responseArray)) {
                $responseArray = json_decode($responseArray, true);
            }

            $validation = $responseArray['validation'] ?? [];
            $customerName = trim($validation['name'] ?? $responseArray['name'] ?? '');

            if (!empty($customerName)) {
              # Split customer full name into first name and surname
                $nameParts = array_filter(explode(' ', $customerName));

                $firstName = !empty($nameParts) ? array_shift($nameParts) : null;
                $surname   = !empty($nameParts) ? implode(' ', $nameParts) : null;

                $product    = $validation['provider'] ?? $dataToSend['provider'];
                $customerId = $validation['account_identifier'] ?? $dataToSend['account_id'];

                return response()->json([
                    'status'  => 'success',
                    'message' => $responseArray['message'] ?? 'Account verification completed',
                    'data'    => [
                        'response' => 200,
                        'status'   => 'true',
                        'message'  => 'Successful',
                        'details'  => [
                            'product'     => ($product),
                            'customer_id' => (string) $customerId,
                            'profile'     => [
                                'first_name' => $firstName ? strtoupper($firstName) : null,
                                'surname'    => $surname ? strtoupper($surname) : null,
                                'username'   => $validation['username'] ?? ($surname ? strtoupper($surname) : null),
                            ],
                        ],
                    ],
                ], 200);
            }

            return response()->json([
                'status'  => 'error',
                'message' => $responseArray['message'] ?? 'Unable to verify customer account details',
                'error'   => $responseArray,
            ], $responseArray['statusCode'] ?? 400);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Validation failed',
                'errors'  => $e->errors(),
            ], 422);

        } catch (\Throwable $e) {
            BillLogger::error('Betting account verification error', [
                'error'   => $e->getMessage(),
                'payload' => $data,
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'Verification service temporarily unavailable',
            ], 400);
        }
    }

    /**
     * Fund Betting Account via Sogo Africa
     *
     * @param array|\Illuminate\Http\Request $data
     * @return JsonResponse
     * @throws LockTimeoutException
     * @throws \Exception
     */
    public function fundBettingAccount($data): JsonResponse
    {
        $validated = $data instanceof \Illuminate\Http\Request ? $data->all() : (array) $data;
        $user = auth()->user();
        $idempotencyKey = request()->attributes->get('idempotency_key')
            ?? $validated['idempotency_key']
            ?? null;

        BillLogger::log('[SOGO-BETTING-FUND] Initiated', [
            'user_id'        => $user->id,
            'correlation_id' => $idempotencyKey,
            'payload'        => $validated
        ]);

        $responsePayload = Utility::executeWithWalletLock(function () use ($validated, $user, $idempotencyKey) {
            $transactionLog = null;
            $walletDebited = false;
            $reference = null;

            try {
                $amount = (float) $validated['amount'];
                $charges = PaymentServiceCharges::get('betting', 0);
                $total = $amount + $charges;

              # 1. Check User Wallet
                $wallet = $user->wallet;
                if (!$wallet) {
                    return [
                        'status'      => 'error',
                        'message'     => 'User wallet not found',
                        'status_code' => 400
                    ];
                }

              # 2. Verify Transaction PIN
                if (!$this->verifyTransactionPin($user, $validated['transaction_pin'])) {
                    return [
                        'status'      => 'error',
                        'message'     => 'Invalid transaction PIN',
                        'status_code' => 400
                    ];
                }

              # 3. Validate Sufficient Balance
                if (!$this->validateSufficientBalance($user, $total)) {
                    return [
                        'status'      => 'error',
                        'message'     => 'Insufficient wallet balance',
                        'error'       => 'Insufficient wallet balance',
                        'status_code' => 400
                    ];
                }

              # 4. Check Transaction Limits
                [$limitOk, $limitMessage] = TransactionLog::checkLimits($user, $total);
                if (!$limitOk) {
                    return [
                        'status'      => 'error',
                        'message'     => $limitMessage,
                        'error'       => $limitMessage,
                        'status_code' => 403
                    ];
                }

              # Generate Unique Transaction Reference
                $reference = 'BILL' . date('YmdHis') . 'S' . rand(10000000, 99999999);

                BillLogger::log("[SOGO-BETTING-FUND-{$reference}] Processing for user {$user->id} - Amount: {$amount}, Charges: {$charges}, Total: {$total}", [
                    'correlation_id' => $idempotencyKey
                ]);

              # 5. Database Transaction Execution
                return DB::transaction(function () use ($validated, $user, $wallet, $amount, $charges, $total, $idempotencyKey, $reference, &$transactionLog, &$walletDebited) {

                  # Lock Wallet for Update
                    $wallet = Wallet::where('id', $wallet->id)
                        ->lockForUpdate()
                        ->first();

                    if (!$wallet) {
                        throw new \Exception('Wallet not found during lock');
                    }

                    $balanceBefore = (float) $wallet->amount;

                    BillLogger::log("[SOGO-BETTING-FUND-{$reference}] Wallet locked - Balance: {$balanceBefore}");

                  # Double Check Balance Inside Lock
                    if ($balanceBefore < $total) {
                        return [
                            'status'      => 'error',
                            'message'     => 'Insufficient wallet balance',
                            'error'       => 'Insufficient wallet balance',
                            'status_code' => 400
                        ];
                    }

                    $providerSlug = strtolower(trim($validated['product'] ?? ''));

                  # Create Pending Transaction Log
                    $transactionLog = TransactionLog::create([
                        'user_id'               => $user->id,
                        'wallet_id'             => $wallet->id,
                        'type'                  => 'debit',
                        'category'              => 'betting_fund',
                        'amount'                => $amount,
                        'charges'               => $charges,
                        'transaction_reference' => $reference,
                        'service_type'          => 'betting-payment',
                        'amount_before'         => $balanceBefore,
                        'amount_after'          => $balanceBefore,
                        'status'                => 'pending',
                        'provider'              => 'sugo',
                        'channel'               => 'api',
                        'currency'              => 'NGN',
                        'idempotency_key'       => $idempotencyKey,
                        'image'                 => request()->image,
                        'description'           => "Betting account funding for " . strtoupper($providerSlug) . " - Customer ID: {$validated['customer_id']}",
                        'provider_response'     => [],
                        'payload'               => [
                            'product'      => $providerSlug,
                            'customer_id'  => $validated['customer_id'],
                            'phone_no'     => $validated['phone_no'] ?? null,
                            'product_code' => $providerSlug,
                            'amount'       => $amount,
                            'reference'    => $reference
                        ],
                    ]);

                  # Debit User's Wallet
                    $wallet->amount -= $total;
                    $wallet->save();
                    $walletDebited = true;
                    $newBalance = (float) $wallet->amount;

                    BillLogger::log("[SOGO-BETTING-FUND-{$reference}] Wallet debited - Before: {$balanceBefore}, After: {$newBalance}");

                  # Update Log with New Balance State
                    $transactionLog->update([
                        'amount_after' => $newBalance,
                        'status'       => 'processing'
                    ]);

                  # 6. Make API Request to Sogo Africa
                    $baseUrl = rtrim($this->base_url, '/');
                    $host = $baseUrl . '/bills/bet-funding';

                    $sogoPayload = [
                        'provider'   => $providerSlug,
                        'account_id' => (string) $validated['customer_id'],
                        'amount'     => $amount,
                    ];

                    $responseString = self::sendApiRequest($host, $sogoPayload, 'POST', $idempotencyKey ?? $reference);
                    $responseData = is_array($responseString) ? $responseString : json_decode($responseString, true);

                    if (is_string($responseData)) {
                        $responseData = json_decode($responseData, true);
                    }

                    $txData = $responseData['transaction'] ?? [];
                    $statusValue = strtolower($txData['status']['value'] ?? $responseData['status'] ?? '');
                    $sogoId = $txData['id'] ?? null;

                  # 7. Evaluate Sogo Response (Supports "completed", "processing", or HTTP 200/201 success)
                    $isSuccess = in_array($statusValue, ['completed', 'successful', 'success', 'processing', 'pending'])
                        || (($responseData['statusCode'] ?? 200) == 200 && isset($responseData['transaction']));

                    if ($isSuccess) {
                        $charge = $txData['fee']['raw'] ?? 0;
                        $isProcessing = in_array($statusValue, ['processing', 'pending']);
                        $finalStatus = $isProcessing ? 'pending' : 'successful';

                        $sogoReference = $txData['reference'] ?? null;

                        $transactionLog->update([
                            'status'                => $finalStatus,
                            'provider_response'     => $responseData,
                            'vtpass_transaction_id'         => $sogoId,
                            'transaction_reference' => $sogoReference ?? $reference,
                            'fee'                   => $charge
                        ]);

                        if (!$isProcessing) {
                            $this->sendPushNotification(
                                $user,
                                'Betting account funding successful',
                                "Your betting account has been funded successfully!"
                            );

                            if (method_exists($this, 'recordBettingCharges')) {
                                $this->recordBettingCharges($responseData, $user, $reference, $amount, $charges);
                            }


                        }

                        BillLogger::log("[SOGO-BETTING-FUND-{$reference}] Request accepted - Status: {$finalStatus}", [
                            'user_id'              => $user->id,
                            'amount'               => $amount,
                            'wallet_balance_after' => $newBalance
                        ]);

                        return [
                            'status'  => 'success',
                            'message' => $responseData['message'] ?? 'Betting account funding initiated successfully',
                            'data'    => [
                                'reference'          => $reference,
                                'amount'             => $amount,
                                'transaction_id'     => $transactionLog->id,
                                'wallet_balance'     => $newBalance,
                                'customer_profile'   => $txData['metadata']['account_name'] ?? null,
                                'transaction_status' => ucfirst($finalStatus),
                                'sogo_response'      => $responseData
                            ],
                            'status_code' => 200
                        ];

                    } else {
                      # 8. Business Logic / HTTP Failure -> Execute Refund
                        $wallet->amount += $total;
                        $wallet->save();

                        $errorMessage = $responseData['message'] ?? $txData['failure_reason'] ?? 'Unknown error from provider';

                        $transactionLog->update([
                            'status'            => 'failed',
                            'provider_response' => array_merge(is_array($responseData) ? $responseData : [], ['refunded' => true]),
                            'amount_after'      => $wallet->amount
                        ]);

                        BillLogger::error("[SOGO-BETTING-FUND-{$reference}] Sogo call failed - Wallet refunded", [
                            'user_id'         => $user->id,
                            'api_message'     => $errorMessage,
                            'amount_refunded' => $total,
                            'correlation_id'  => $idempotencyKey
                        ]);

                        return [
                            'status'      => 'error',
                            'message'     => 'Payment failed - amount refunded to wallet',
                            'error'       => $errorMessage,
                            'status_code' => 400
                        ];
                    }
                });

            } catch (ValidationException $e) {
                BillLogger::error("[SOGO-BETTING-FUND] Validation failed", [
                    'user_id'        => $user->id,
                    'errors'         => $e->errors(),
                    'correlation_id' => $idempotencyKey
                ]);

                return [
                    'status'      => 'error',
                    'message'     => 'Validation failed',
                    'errors'      => $e->errors(),
                    'status_code' => 422
                ];

            } catch (\Exception $e) {
                BillLogger::error("[SOGO-BETTING-FUND] Exception occurred", [
                    'user_id' => $user->id,
                    'error'   => $e->getMessage(),
                    'trace'   => $e->getTraceAsString()
                ]);

                return [
                    'status'      => 'error',
                    'message'     => $e->getMessage() ?: 'An error occurred while processing your request',
                    'status_code' => 500
                ];
            }

        }, 'SOGO-BETTING-FUND', $idempotencyKey);

        return response()->json($responsePayload, $responsePayload['status_code'] ?? 200);
    }

    /**
     * Verify user's transaction PIN
     */
    private function verifyTransactionPin($user, string $pin): bool
    {
        return password_verify($pin, $user->pin);
    }
    /**
     * Validate sender has sufficient balance
     */
    private function validateSufficientBalance($user,  $amount): bool
    {
        $wallet = $user->wallet;
        if (!$wallet) {
            return false;
        }
        return $wallet->amount >= $amount;
    }

    /**
     * Record platform profit/charges for Sogo betting transactions
     */
    private function recordBettingCharges(array $responseData, $user, string $reference, float $amount, float $charges): void
    {
        try {
            $tx = $responseData['transaction'] ?? [];
            $metadata = $tx['metadata'] ?? [];

           #  Extract fee/charge from Sogo payload or fallback to configured charges
            $providerFee = (float) ($tx['fee']['raw'] ?? $charges);
            $profit = $charges;#  Your internal convenience fee charged to the user

            PlatformRevenue::create([
                'user_id'          => $user->id,
                'transaction_id'   => $reference,
                'product_name'     => $tx['description'] ?? 'Sogo Betting Funding',
                'type'             => 'betting_fund',
                'status'           => 'successful',
                'amount'           => $amount,
                'commission'       => $charges,
                'profit'           => $profit,
                'platform'         => 'sugo',
                'platform_charges' => $providerFee,
                'unique_element'   => $metadata['account_identifier'] ?? null,
                'channel'          => 'api',
                'response_code'    => $tx['id'] ?? null,
                'transaction_date' => now(),
                'raw_response'     => $responseData,
            ]);

            BillLogger::log('Betting platform charges recorded', [
                'reference' => $reference,
                'user_id'   => $user->id,
                'amount'    => $amount
            ]);

        } catch (\Exception $e) {
            BillLogger::error('Error recording betting charges', [
                'reference' => $reference,
                'error'     => $e->getMessage(),
            ]);
        }
    }


    /**
     * Fetch supported crypto assets from Sogo API
     * Endpoint: GET /v1/crypto/assets
     *
     * @return array
     */
    public function getCryptoAssets(): array
    {
       # Concatenate base_url with endpoint relative path
        $url = rtrim($this->base_url, '/') . '/crypto/assets';

        $responseString = self::sendApiRequest($url, [], 'GET');

        return json_decode($responseString, true) ?? [];
    }

    /**
     * Get live NGN liquidation rate & payout estimation for a specific crypto asset
     * Endpoint: GET /v1/crypto/assets/{asset}/rate
     *
     * @param string $asset  e.g., 'usdt', 'btc', 'eth'
     * @param float|null $amount  Optional crypto amount to calculate expected NGN payout
     * @return array
     */
    public function getCryptoAssetRate(string $asset, ?float $amount = null): array
    {
        $url = rtrim($this->base_url, '/') . '/crypto/assets/' . strtolower($asset) . '/rate';

        $queryParams = [];
        if ($amount !== null && $amount > 0) {
            $queryParams['amount'] = $amount;
        }

        $responseString = self::sendApiRequest($url, $queryParams, 'GET');

        return json_decode($responseString, true) ?? [];
    }


    /**
     * Handles DB checks, calls Sogo API, and persists the generated deposit address.
     *
     * @param string $asset
     * @param string|null $network
     * @return CryptoToCashDepositAddress
     * @throws \Exception
     */

    public function generateDepositAddress(string $asset, ?string $network = null): CryptoToCashDepositAddress
    {
        $asset   = strtolower(trim($asset));
        $network = $network ? strtolower(trim($network)) : null;
        $userId  = Auth::id();

        Web3Logger::log('[DEPOSIT-ADDRESS-INIT] Initiating deposit address lookup.', [
            'user_id' => $userId,
            'asset'   => $asset,
            'network' => $network,
        ]);

       # 1. Local Determinism Check (Prevents duplicate Sogo calls for this user)
        $existingAddress = CryptoToCashDepositAddress::where('user_id', $userId)
            ->where(fn($query) => $query->where('provider', 'sogo')->orWhereNull('provider'))
            ->where('asset', $asset)
            ->when($network, fn($query) => $query->where('network', $network))
            ->where('is_active', true)
            ->first();

        if ($existingAddress) {
            Web3Logger::log('[DEPOSIT-ADDRESS-CACHE-HIT] Existing active deposit address returned from local DB.', [
                'user_id' => $userId,
                'asset'   => $asset,
                'network' => $network,
                'address' => $existingAddress->address,
            ]);

            return $existingAddress;
        }

       # 2. Format Sogo Payload (asset + network only)
        $payload = ['asset' => $asset];
        if (!empty($network)) {
            $payload['network'] = $network;
        }

       # 3. System Standard Transaction Reference for Idempotency Header
        $idempotencyKey = Utility::txRef("sogo", "address");
        $url = rtrim($this->base_url, '/') . '/crypto/deposit-address';

        Web3Logger::log('[DEPOSIT-ADDRESS-API-DISPATCH] Dispatching request to Sogo.', [
            'user_id'         => $userId,
            'url'             => $url,
            'idempotency_key' => $idempotencyKey,
            'payload'         => $payload,
        ]);

        try {
            $rawResponse = self::sendApiRequest($url, $payload, 'POST', $idempotencyKey);

            $response = is_array($rawResponse) ? $rawResponse : json_decode($rawResponse, true);
            $responseData = $response['data'] ?? [];
            $generatedAddress = $responseData['address'] ?? null;

            Web3Logger::log('[DEPOSIT-ADDRESS-API-RESPONSE] Received provider response from Sogo.', [
                'user_id'  => $userId,
                'asset'    => $asset,
                'network'  => $network,
                'response' => $response,
            ]);

            if (!$generatedAddress) {
                $errorMessage = $response['message']
                    ?? $response['errors']['asset'][0]
                    ?? $response['errors']['network'][0]
                    ?? 'Unable to generate deposit address for this asset.';

                Web3Logger::error('[DEPOSIT-ADDRESS-API-FAILED] Sogo failed to return a valid deposit address.', [
                    'user_id'       => $userId,
                    'asset'         => $asset,
                    'network'       => $network,
                    'error_message' => $errorMessage,
                    'raw_response'  => $response,
                ]);

                throw new \Exception($errorMessage, 400);
            }

           # 4. Save 1:1 mapping in local database per user/asset/network
            $record = DB::transaction(function () use ($userId, $asset, $network, $generatedAddress, $responseData, $idempotencyKey) {
                return CryptoToCashDepositAddress::updateOrCreate(
                    [
                        'provider' => 'sogo',
                        'user_id'  => $userId,
                        'asset'    => $asset,
                        'network'  => $network ?? ($responseData['network'] ?? $asset),
                    ],
                    [
                        'address'         => $generatedAddress,
                        'destination_tag' => $responseData['destination_tag'] ?? null,
                        'idempotency_key' => $idempotencyKey,
                        'is_active'       => true,
                        'raw_response'    => $responseData,
                    ]
                );
            });

            Web3Logger::log('[DEPOSIT-ADDRESS-STORED] Deposit address persisted successfully.', [
                'user_id' => $userId,
                'asset'   => $asset,
                'network' => $record->network,
                'address' => $generatedAddress,
            ]);

            return $record;

        } catch (\Throwable $e) {
            Web3Logger::error('[DEPOSIT-ADDRESS-EXCEPTION] Exception thrown during address generation: ' . $e->getMessage(), [
                'user_id' => $userId,
                'asset'   => $asset,
                'network' => $network,
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);

            throw $e;
        }
    }
    /**
     * Simulate an on-chain crypto deposit (Sandbox Only)
     * Endpoint: POST /v1/crypto/test-deposit
     *
     * @param string $asset          e.g., 'usdt', 'btc'
     * @param float $cryptoAmount    Amount of crypto to deposit
     * @param string $testReference  Custom reference for outcome control (e.g., ending in 0000, 9999, or 1234)
     * @param string|null $network   e.g., 'trc20', 'bitcoin'
     * @return string
     * @throws GuzzleException
     */
    public function simulateCryptoDeposit(string $asset, float $cryptoAmount, string $testReference, ?string $network = null): string
    {
        $url = rtrim($this->base_url, '/') . '/crypto/test-deposit';

        $payload = [
            'asset'          => strtolower($asset),
            'crypto_amount'  => $cryptoAmount,
            'test_reference' => $testReference,
        ];

        if (!empty($network)) {
            $payload['network'] = strtolower($network);
        }

        return self::sendApiRequest($url, $payload, 'POST');
    }

    /**
     * Creates a deposit intent for a user with atomic lock concurrency,
     * precise string math, and network normalization.
     *
     * @param int $userId
     * @param string $asset
     * @param string|null $network
     * @param string $amount String representation of amount (e.g. "50.00000000")
     * @return array{intent: CryptoDepositIntent, address: CryptoToCashDepositAddress}
     * @throws \Exception
     */
    public function createDepositIntent(int $userId, string $asset, ?string $network, string $amount): array
    {
        $asset = strtolower(trim($asset));



       # Fix #3: Ensure amount is formatted as a precise string scale
        $amount = bcadd($amount, '0', 8);

       # Fix #4: Atomic Cache Lock per asset & network to eliminate race conditions
        return Cache::lock("deposit-intent:{$asset}:{$network}", 10)->block(5, function () use ($userId, $asset, $network, $amount) {

            return DB::transaction(function () use ($userId, $asset, $network, $amount) {

                $existingConflict = CryptoDepositIntent::where('asset', $asset)
                    ->where('network', $network)
                    ->where('expected_amount', $amount)
                    ->where('user_id', '!=', $userId)
                    ->where('status', 'open')
                    ->where('expires_at', '>', now()->subMinutes(5))
                    ->exists();

                if ($existingConflict) {
                   # Fix #3: Use bcadd for string-safe incremental amount suggestions
                    $suggestedAmount = bcadd($amount, '0.01', 8);

                    throw new \Exception(
                        "Channel busy for this specific amount. Please adjust the amount slightly (e.g., {$suggestedAmount})",
                        422
                    );
                }

               # Fetch/provision address FIRST before mutating DB states
                $depositAddress = $this->generateDepositAddress($asset, $network);

               # Cancel previous open intents for THIS user on this asset/network
                CryptoDepositIntent::where('user_id', $userId)
                    ->where('asset', $asset)
                    ->where('network', $network)
                    ->where('status', 'open')
                    ->update(['status' => 'cancelled']);

               # Create new Intent (20-minute expiration)
                $intent = CryptoDepositIntent::create([
                    'user_id'         => $userId,
                    'asset'           => $asset,
                    'network'         => $network,
                    'expected_amount' => $amount,
                    'status'          => 'open',
                    'expires_at'      => now()->addMinutes(5),
                ]);

                return [
                    'intent'  => $intent,
                    'address' => $depositAddress,
                ];
            });
        });
    }
}
