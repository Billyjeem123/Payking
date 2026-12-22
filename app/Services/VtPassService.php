<?php

namespace App\Services;

use App\Events\PushNotificationEvent;
use App\Helpers\BillLogger;
use App\Helpers\Utility;
use App\Models\PaymentServiceCharges;
use App\Models\PlatformRevenue;
use App\Models\TransactionLog;
use App\Models\UserActivityLog;
use GuzzleHttp\Client;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VtPassService {
    private array $dataAirtimeList = [];
    private array $cableList = [];
    private array $electricityList = [];
    private array $waecServices = [];
    private array $jambServices = [];
    private array $broadBandServices = [];
    private string $base_url;

    private static $notificationSent = false;

    public function __construct()
    {
        $this->base_url = config('services.vtpass.base_url');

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
            ['name' => 'Ikeja Electric - IKEDC', 'img' => url('assets/images/electricity/ikeja.png'), 'serviceID' => "ikeja-electric", 'convenience_fee' => 0],
            ['name' => 'Eko Electric - EKEDC', 'img' => url('assets/images/electricity/ekedc.jpg'), 'serviceID' => "eko-electric", 'convenience_fee' => 0],
            ['name' => 'Kano Electric - KEDCO', 'img' => url('assets/images/electricity/kano.png'), 'serviceID' => "kano-electric", 'convenience_fee' => 0],
            ['name' => 'Port Harcourt Electric - PHED', 'img' => url('assets/images/electricity/ph.jpeg'), 'serviceID' => "portharcourt-electric", 'convenience_fee' => 0],
            ['name' => 'Jos Electric - JED', 'img' => url('assets/images/electricity/jos.jpeg'), 'serviceID' => "jos-electric", 'convenience_fee' => 0],
            ['name' => 'Ibadan Electric - IBEDC', 'img' => url('assets/images/electricity/ibd.png'), 'serviceID' => "ibadan-electric", 'convenience_fee' => 0],
            ['name' => 'Kaduna Electric - KAEDCO', 'img' => url('assets/images/electricity/kaduna.jpeg'), 'serviceID' => "kaduna-electric", 'convenience_fee' => 0],
            ['name' => 'Abuja Electric - AEDC', 'img' => url('assets/images/electricity/abuja.jpeg'), 'serviceID' => "abuja-electric", 'convenience_fee' => 0],
            ['name' => 'Enugu Electric - EEDC', 'img' => url('assets/images/electricity/enugu.png'), 'serviceID' => "enugu-electric", 'convenience_fee' => 0],
            ['name' => 'Benin Electric - BEDC', 'img' => url('assets/images/electricity/benin.jpeg'), 'serviceID' => "benin-electric", 'convenience_fee' => 0],
        ];

        $this->waecServices = [
            ['name' => 'WAEC Result Checker', 'serviceID' => "waec", 'convenience_fee' => 0],
            ['name' => 'WAEC Registration', 'serviceID' => "waec-registration", 'convenience_fee' => 0],
        ];
        $this->broadBandServices = [
            ['name' => 'Simile Data', 'serviceID' => "smile-direct  ", 'convenience_fee' => 0],
            ['name' => 'Spectranet', 'serviceID' => "spectranet", 'convenience_fee' => 0],
        ];
        $this->jambServices = [
            ['name' => 'Jamb Pin', 'serviceID' => "jamb", 'convenience_fee' => 0],
        ];
    }


    private static function process_response(string $response, $data): JsonResponse
    {

        $response_array = json_decode($response, true);
        self::recordVtpassProfit($response_array, $data);
        $charges =  self::getServiceCharges($data);
        $amount = $data['amount'] ?? 0;
        $total = $amount + $charges;
        $user = Auth::user();


        if (($response_array['response_code'] ?? null) === '999') {
            return response()->json([
                'status' => false,
                'message' => $response_array['response_description']
            ], 400);
        }

        if (is_null($response_array)) {
            # Handle malformed response - this is a provider issue
            self::handleFailedTransaction($data['transaction_id'], $data, "Invalid or malformed provider response", $response_array['requestId']);

            return response()->json([
                'status' => false,
                'message' => 'Invalid or malformed provider response. Please try again later.'
            ], 400);
        }

        # Get transaction status from response
        $transaction_status = $response_array['content']['transactions']['status'] ?? null;

        # Process different response scenarios
        if ($response_array['code'] == '000' && $transaction_status == 'delivered') {
            # Successful transaction
            $update_data = [
                'status' => 'successful',
                'image' => request()->image,
                'provider_response' => $response,
                'response_code' => $response_array['requestId'] ?? $response_array['content']['transactions']['transactionId']
            ];

            TransactionLog::update_info($data['transaction_id'], $update_data);

            # Handle different service types
            if ($data['service_type'] === 'electricity') {
                $message = $response_array['response_description'] . " Please Find Attach your " . $response_array['purchased_code'];
            } elseif ($data['service_type'] === 'jamb') {
                $message = $response_array['response_description'] . " Please Find Attach your " . $response_array['purchased_code'];
            } else {
                $message = $response_array['response_description'];
            }

            # Handle WAEC with pins
            if ($data['service_type'] == 'waec' && isset($response_array['cards'])) {
                return response()->json([
                    'status' => true,
                    'message' => $message,
                    'pins' => $response_array['cards']
                ]);
            }
            self::sendPushNotification(
                $user,
                'Transaction Successful',
                "Your payment of ₦" . number_format($total, 2) . " was successful."
            );

            return response()->json([
                'status' => true,
                'message' => $message
            ]);

        }
        # Check for pending transactions (code 000 but status pending)
        elseif ($response_array['code'] == '000' && $transaction_status == 'pending') {
            TransactionLog::update_info($data['transaction_id'], [
                'status' => 'pending',
                'provider_response' => $response,
                'transaction_reference' => $response_array['requestId'],
                'response_code' => $response_array['requestId'] ?? $response_array['content']['transactions']['transactionId']
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Transaction is being processed. You will be notified once completed.',
                'pending' => true
            ]);
        }
        # Handle other transaction statuses (failed, reversed, etc.)
        elseif ($response_array['code'] == '000' && in_array($transaction_status, ['failed', 'reversed', 'cancelled'])) {
            self::handleFailedTransaction($data['transaction_id'], $data, $response_array['response_description'], $response_array['requestId']);

            $user = Auth::user();
            self::sendPushNotification(
                $user,
                'Transaction Failed',
                "Your payment of ₦" . number_format($data['amount'], 2) . " failed"
            );

            return response()->json([
                'status' => false,
                'message' => $response_array['response_description'] ?? 'Transaction failed'
            ]);
        }
        # Handle specific failure codes
        elseif (in_array($response_array['code'], [
            '001', '011', '012', '017', '018', '014', '015', '016', '019',
            '020', '021', '022', '023', '035', '083', '024', '010', '025',
            '026', '027', '028', '030', '031', '032', '034', '099', '040'
        ])) {
            self::handleFailedTransaction($data['transaction_id'], $data);

            $user = Auth::user();
            self::sendPushNotification(
                $user,
                'Transaction Failed',
                "Your payment of ₦" . number_format($data['amount'], 2) . " failed"
            );

            return response()->json([
                'status' => false,
                'message' => $response_array['response_description'] ?? 'Transaction failed with code: ' . $response_array['code']
            ]);
        }
        # Handle minimum amount error
        elseif ($response_array['code'] == '013') {
            self::handleFailedTransaction($data['transaction_id'], $data, $response_array['response_description']);

            $user = Auth::user();
            self::sendPushNotification(
                $user,
                'Transaction Failed',
                "Your payment of ₦" . number_format($data['amount'], 2) . " failed"
            );

            return response()->json([
                'status' => false,
                'message' => 'You are attempting to pay an amount lower than the minimum allowed for the service.'
            ]);
        }
        # Default case - treat as pending for unknown codes
        else {
            TransactionLog::update_info($data['transaction_id'], [
                'status' => 'pending',
                'provider_response' => $response,
                'transaction_reference' => $response_array['requestId'],
                'response_code' => $response_array['code'] ?? 'unknown'
            ]);
            return response()->json([
                'status' => true,
                'message' => 'Transaction is being processed. You will be notified once completed.',
                'pending' => true
            ]);
        }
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


    /**
     * Record VTpass transaction profit for successful transactions
     *
     * @param array $response_array  The decoded VTpass API response
     * @param array $data            The original transaction data
     * @return void
     */
    private static function recordVtpassProfit(array $response_array, array $data): void
    {
        try {
            $tx = $response_array['content']['transactions'] ?? [];

            // Ensure transaction is actually successful
            if (
                ($response_array['code'] ?? null) !== '000' ||
                ($tx['status'] ?? null) !== 'delivered'
            ) {
                return; // skip failed or pending transactions
            }

            $commission = (float) ($tx['commission'] ?? 0);
            $amount = (float) ($tx['amount'] ?? 0);

            // 💡 You can adjust profit logic here
            $profit = $commission; // or $commission + markup if applicable

            PlatformRevenue::create([
                'user_id'         => Auth::id(),
                'transaction_id'  => $tx['transactionId'] ?? $data['transaction_id'],
                'product_name'    => $tx['product_name'] ?? '',
                'type'            => $tx['type'] ?? '',
                'status'          => $tx['status'] ?? 'unknown',
                'amount'          => $amount,
                'unit_price'      => (float) ($tx['unit_price'] ?? 0),
                'commission'      => $commission,
                'profit'          => $profit,
                'platform'        => 'vtpass',
                'platform_charges' => request()->charges ?? 0,
                'unique_element'  => $tx['unique_element'] ?? null,
                'channel'         => $tx['channel'] ?? null,
                'response_code'   => $response_array['code'] ?? null,
                'transaction_date'=> $response_array['transaction_date'] ?? now(),
                'raw_response'    => $response_array
            ]);

        } catch (\Exception $e) {
            BillLogger::error("Error recording VTpass profit", ['error' => $e->getMessage()]);

        }
    }




    public static function requeryTransaction(string $request_id): array
    {
        $url = rtrim((string) config('services.vtpass.base_url', 'https://vtpass.com/api/'), '/') . '/requery';

        $data = ['request_id' => $request_id];
        $response = self::sendApiRequest($url, $data, 'POST');

        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : [];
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

            // Idempotency guard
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

        self::trackBillPaymentEvent('bill_payment_failed', $data);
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

    public function getAirtimeList(): JsonResponse
    {
        $airtimeList = array_map(function($service) {
            unset($service['data_code']);
            return $service;
        }, $this->dataAirtimeList);
        return response()->json([
            'status' => true,
            'message' => "Airtime list retrieved successfully",
            'airtime_list' => array_values($airtimeList) // Renaming the key
        ], 200);
    }
    public function getCableList(): JsonResponse
    {
        $cableList = $this->cableList;
        return response()->json([
            'status' => true,
            'message' => "Cable list retrieved successfully",
            'cable_list' =>$cableList
        ], 200);
    }

    public function getWaecList(): JsonResponse
    {
        $waec = $this->waecServices;
        return response()->json([
            'status' => true,
            'message' => "Waec list retrieved successfully",
            'cable_list' =>$waec
        ], 200);
    }
    public function getBroadbandLists(): JsonResponse
    {
        $broadnand = $this->broadBandServices;
        return response()->json([
            'status' => true,
            'message' => "Broadband list retrieved successfully",
            'broadband_lists' =>$broadnand
        ], 200);
    }
    public function getInternationalCountries(): JsonResponse
    {
        $host = $this->base_url."get-international-airtime-countries";
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Countries list retrieved successfully",
                'data' => $response_array['content']['countries']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function jambServices(): JsonResponse
    {
        $jamb = $this->jambServices;
        return response()->json([
            'status' => true,
            'message' => "Jamb list retrieved successfully",
            'jamb_list' =>$jamb
        ], 200);
    }
    public function getElectricityList(): JsonResponse
    {
        $electricityList = $this->electricityList;
        return response()->json([
            'status' => true,
            'message' => "Electricity list retrieved successfully",
            'electricity_list' =>$electricityList
        ], 200);
    }

    public function getDataList(): JsonResponse
    {
        $airtimeList = array_map(function($service) {
            unset($service['airtime_code']);
            return $service;
        }, $this->dataAirtimeList);
        return response()->json([
            'status' => true,
            'message' => "Data list retrieved successfully",
            'airtime_list' => array_values($airtimeList)
        ], 200);
    }



    public function getDataSubOption():JsonResponse
    {
        $sub_code = request('data_code');
        $host = $this->base_url."service-variations?serviceID=".$sub_code;
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Data list retrieved successfully",
                'data' => $response_array['content']['variations']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function getBroadbandListsOption($type): JsonResponse
    {
        $host = $this->base_url . "service-variations?serviceID=" . $type;
        $response = self::sendApiRequest($host, [], 'GET');
        $response_array = json_decode($response, true);

        // Validate response
        if (!is_array($response_array)) {
            return response()->json([
                'status'  => false,
                'message' => "Invalid response format",
                'data'    => []
            ], 500);
        }

        // When API returns something like {"code":"011","content":{"errors":"Service is Not Valid"}}
        if (isset($response_array['code']) && $response_array['code'] !== "000") {
            return response()->json([
                'status'  => false,
                'message' => $response_array['content']['errors'] ?? "Unable to retrieve data",
                'data'    => []
            ], 400);
        }

        if (
            isset($response_array['response_description']) &&
            $response_array['response_description'] === '000'
        ) {
            return response()->json([
                'status'  => true,
                'message' => "Broadband list retrieved successfully",
                'data'    => $response_array['content']['variations'] ?? []
            ]);
        }

        // Fallback error
        return response()->json([
            'status'  => false,
            'message' => "Unable to retrieve data",
            'data'    => []
        ]);
    }

    public function getCableSubOption($type):JsonResponse
    {
        $host = $this->base_url."service-variations?serviceID=".$type;
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Data list retrieved successfully",
                'data' => $response_array['content']['variations']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function getInternationalAirtimeProductTypes($type):JsonResponse
    {
        $host = $this->base_url."get-international-airtime-product-types?code=".$type;
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Data list retrieved successfully",
                'data' => $response_array['content']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function getInternationalAirtimeOperators($data):JsonResponse
    {
        $host = $this->base_url."get-international-airtime-operators?code=".$data['code']."&product_type_id=".$data['product_type'];
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Operator list retrieved successfully",
                'data' => $response_array['content']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function getInternationalAirtimeVariation($data):JsonResponse
    {
        $host = $this->base_url."service-variations?serviceID=foreign-airtime&operator_id=".$data['operator_id']."&product_type_id=".$data['product_type_id'];
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Variation list retrieved successfully",
                'data' => $response_array['content']['variations']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function getWaecSubOption($type):JsonResponse
    {
        $host = $this->base_url."service-variations?serviceID=".$type;
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Data list retrieved successfully",
                'data' => $response_array['content']['variations']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }

    public function getJambSubOption($type): JsonResponse
    {
        $host = $this->base_url . "service-variations?serviceID=" . $type;
        $response = self::sendApiRequest($host, [], 'GET');
        $response_array = json_decode($response, true);

        if (!empty($response_array['content']['errors'])) {
            return response()->json([
                'status' => false,
                'code' => $response_array['code'] ?? 'unknown',
                'message' => $response_array['content']['errors']
            ]);
        }

        if (!empty($response_array['response_description']) && $response_array['response_description'] === '000') {
            return response()->json([
                'status' => true,
                'message' => "Jamb list retrieved successfully",
                'data' => $response_array['content']['variations'] ?? []
            ]);
        }

        // Fallback for unknown responses
        return response()->json([
            'status' => false,
            'message' => $response_array['response_description'] ?? 'Unable to retrieve data',
        ]);
    }



    public function getElectricitySubOption($type):JsonResponse
    {
        $host = $this->base_url."service-variations?serviceID=".$type;
        $response = self::sendApiRequest($host, [],'GET');
        $response_array = json_decode($response, true);
        if ($response_array['response_description'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Electricity list retrieved successfully",
                'data' => $response_array['content']['variations']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to retrieve data",
            ]);
        }

    }
    public function verifyCable($data):JsonResponse
    {
        $host = $this->base_url."merchant-verify";
        $data_to_send  = [
            'billersCode' =>  $data['smart_card'],
            'serviceID' => $data['type']
        ];
        $response = self::sendApiRequest($host, $data_to_send,'POST');
        $response_array = json_decode($response, true);
        if ($response_array['code'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Verification successfully",
                'data' => $response_array['content']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to verify data",
            ]);
        }

    }
    public function verifyJamb($data):JsonResponse
    {
        $host = $this->base_url."merchant-verify";
        $data_to_send  = [
            'billersCode' =>  $data['jamb_id'],
            'serviceID' => $data['type'],
            'type' => $data['variation_code']
        ];
        $response = self::sendApiRequest($host, $data_to_send,'POST');
        $response_array = json_decode($response, true);
        if ($response_array['code'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Verification successfully",
                'data' => $response_array['content']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to verify data",
            ]);
        }

    }
    public function verifyElectricity($data): JsonResponse
    {
        $host = $this->base_url . "merchant-verify";

        $data_to_send = [
            'billersCode' => $data['meter_number'],
            'serviceID' => $data['type'],
            'type' => $data['payment_type']
        ];

        $response = self::sendApiRequest($host, $data_to_send, 'POST');

        // If API returns array directly, use it; otherwise decode
        $response_array = is_array($response) ? $response : json_decode($response, true);

        if (!is_array($response_array)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid API response",
            ], 500);
        }

        // Get response code
        $code = $response_array['code'] ?? $response_array['response_code'] ?? null;

        // Get the API message safely
        $api_error = $response_array['content']['error'] ?? $response_array['response_description'] ?? "Verification complete";

        if ($code === '000') {
            // Success from API
            return response()->json([
                'status' => true,
                'message' => $api_error,
                'data' => $response_array['content'] ?? []
            ]);
        } else {
            // API returned an error; pass the API's error message directly
            return response()->json([
                'status' => true, // keep true if you want like VTASS example
                'message' => $api_error,
                'data' => [
                    'error' => $api_error,
                    'WrongBillersCode' => true
                ]
            ]);
        }
    }


    public function verifyBroadbandSmile($data):JsonResponse
    {
        $host = $this->base_url."merchant-verify";
        $data_to_send  = [
            'billersCode' =>  $data,
            'serviceID' => 'smile-direct',
        ];
        $response = self::sendApiRequest($host, $data_to_send,'POST');
        $response_array = json_decode($response, true);
        if ($response_array['code'] == '000') {
            return response()->json([
                'status' => true,
                'message' => "Verification successfully",
                'data' => $response_array['content']
            ]);
        }else{
            return response()->json([
                'status' => false,
                'message' => "Unable to verify data",
            ]);
        }

    }

    public function buyAirtime($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => $data['product_code'],
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
            ];
            $url =  $this->base_url.'pay';


            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){
              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'error' => Utility::getExceptionDetails($e)
            ]);

        }
    }




    public function buyData($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => $data['product_code'],
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'billersCode'  => $data['phone_number'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyCable($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => $data['cable_type'],
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'billersCode'  => $data['smartcard'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){
              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyJamb($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => $data['jamb_type'],
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'billersCode'  => $data['jamb_id'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyWaecDirect($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => $data['waec_type'],
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'quantity'  => $data['quantity'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyElectricity($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => $data['electricity_type'],
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'billersCode'  => $data['meter_number'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyBroadbandSpectranent($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => 'spectranet',
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'quantity'  => $data['quantity'],
                'billersCode'  => $data['phone_number'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyBroadbandSmile($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => 'smile-direct',
                'amount'  => $data['amount'],
                'phone'  => $data['phone_number'],
                'billersCode'  => $data['account_id'],
                'variation_code'  => $data['variation_code'],
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }
    public function buyInternationalAirtime($data):JsonResponse
    {
        try{
            $data_to_send = [
                'request_id' => self::generateRequestId(),
                'serviceID'  => "foreign-airtime",
                'amount'  => $data['amount'],
                'billersCode'  => $data['phone_number'],
                'operator_id'  => $data['operator_id'],
                'country_code'  => $data['country_code'],
                'product_type_id'  => $data['product_type_id'],
                'phone'  => $data['phone_number'],
                'variation_code'  => $data['variation_code'],
                "email" =>        auth()->user()->email
            ];
            $url =  $this->base_url.'pay';
            $response = self::sendApiRequest($url, $data_to_send,  'POST');
            return self::process_response($response, $data);
        }catch (\Throwable $e){

              self::handleFailedTransaction($data['transaction_id'], $data);
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ]);

        }
    }



    public static function sendApiRequest(string $url, array $data = [], string $method = 'GET'): string
    {
        try {
            $client = new Client([
                'timeout' => 30,            // Total timeout
                'connect_timeout' => 10     // Faster failure on bad network
            ]);

            $headers = [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Basic ' . base64_encode(config('services.vtpass.username') . ':' . config('services.vtpass.password')),
            ];

            $options = ['headers' => $headers];

            if ($method === 'GET' && !empty($data)) {
                $url .= '?' . http_build_query($data);
            } elseif ($method === 'POST' && !empty($data)) {
                $options['json'] = $data;
            }

            $response = $client->request($method, $url, $options);

            return $response->getBody()->getContents();

        } catch (RequestException $e) {

            // ✔ Detect timeout specifically
            if ($e->getHandlerContext()['errno'] ?? 0 === 28) {
                // Optionally log full message
                BillLogger::error("VTPASS TIMEOUT", ['url' => $url, 'message' => $e->getMessage()]);

                return json_encode([
                    'response_code' => '999',
                    'response_description' => 'Request timed out. Please try again.',
                    'content' => []
                ]);
            }

            // ✔ Other RequestException (500, 400, DNS failure etc.)
            return json_encode([
                'response_code' => '999',
                'response_description' => 'Network error occurred. Please try again.',
                'content' => []
            ]);

        } catch (\Exception $e) {

            // ✔ Any other unexpected error
            return json_encode([
                'response_code' => '999',
                'response_description' => 'Unable to process request. Try again later.',
                'content' => []
            ]);
        }
    }



    public static function generateRequestId(): string
    {
        $timestamp = Carbon::now('Africa/Lagos')->format('YmdHisv');
        $randomString = Str::upper(Str::random(6));
        return $timestamp . $randomString;
    }

    private static function trackBillPaymentEvent(string $activity, array $data): void
    {
        $userId = Auth::id() ?? $data['user_id'] ?? null;

        UserActivityLog::create([
            'user_id'    => $userId,
            'activity'   => $activity,
            'description'=> "Bill payment of ₦{$data['amount']} for  failed and payment refunded successfully.",
            'page_url'   => request()->fullUrl(),
            'properties' => $data,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent() ?? 'Unknown',
        ]);
    }


    /**
     * Send push notification safely
     */





    private static function sendPushNotification($user, string $title, string $message): void
    {
        if (!$user) return;

        try {
            $options = [
                'category' => 'transaction', // This prevents large image
            ];

            event(new PushNotificationEvent($user, $title, $message, $options));
            BillLogger::log("Push notification sent", ['user_id' => $user->id]);
        } catch (\Throwable $e) {
            BillLogger::error("Push notification failed", [
                'error' => Utility::getExceptionDetails($e),

            ]);
        }
    }



}

