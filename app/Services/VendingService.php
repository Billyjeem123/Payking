<?php

namespace App\Services;

use App\Exceptions\APIException;
use App\Helpers\BillLogger;
use App\Helpers\Utility;
use App\Models\PaymentServiceCharges;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


class VendingService
{
    protected ActivityTracker $tracker;

    /**
     * Map of provider key => Vending service class.
     * Classes are NOT instantiated on boot — resolved lazily on demand via IoC Container.
     */
    private const VENDING_SERVICES = [
        'vtpass'      => VtPassService::class,
        'reloadly'    => ReloadlyService::class,
        '9psb'        => NinePSBBILLService::class,
        'safehaven'   => SafeHavenBillService::class,
        'sugo_africa' => SogoAfricaService::class,
    ];

    public function __construct()
    {
        $this->tracker = app(ActivityTracker::class);
    }

    // --- LISTING ENDPOINTS ---

    public function getAirtimeList(): JsonResponse
    {
        $this->tracker->track('airtime_plan', "viewed available airtime plan", ["effective" => true]);
        return $this->processVendingList('ACTIVE_AIRTIME_VENDING', 'airtime', 'getAirtimeList');
    }

    public function getDataList(): JsonResponse
    {
        $this->tracker->track('data_plan', "viewed available data plan", ["effective" => true]);
        return $this->processVendingList('ACTIVE_DATA_VENDING', 'data', 'getDataList');
    }

    public function getBroadbandLists(): JsonResponse
    {
        $this->tracker->track('broad_band_list', "viewed available broad band list plan", ["effective" => true]);
        return $this->processVendingList('ACTIVE_BROADBAND_VENDING', 'broadband', 'getBroadbandLists');
    }

    public function getCableList(): JsonResponse
    {
        $this->tracker->track('cable_list', "viewed available cable plan", ["effective" => true]);
        return $this->processVendingList('ACTIVE_CABLE_VENDING', 'cable', 'getCableList');
    }

    public function getWaecList(): JsonResponse
    {
        $this->tracker->track('waec_list', "viewed waec services", ["effective" => true]);
        return $this->processVendingList('ACTIVE_WAEC_VENDING', 'waec', 'getWaecList');
    }

    public function getGiftcardList(): JsonResponse
    {
        $this->tracker->track('giftcard_list', "viewed gift card list", ["effective" => true]);
        return $this->processVendingList('ACTIVE_GIFTCARD_VENDING', 'giftcard', 'getGiftcardList');
    }

    public function get_international_countries(): JsonResponse
    {
        $this->tracker->track('international_countries_airtime', "viewed list of international countries airtime", ["effective" => true]);
        $active_vending = Settings::get('international_airtime_provider', 'vtpass');
        return $this->processVendingList($active_vending, 'international_airtime', 'getInternationalCountries');
    }

    public function jambServices(): JsonResponse
    {
        $this->tracker->track('jamb_list', "viewed list of jamb services", ["effective" => true]);
        return $this->processVendingList('ACTIVE_JAMB_VENDING', 'jamb', 'jambServices');
    }

    public function getElectricityList(): JsonResponse
    {
        return $this->processVendingList('ACTIVE_ELECTRICITY_VENDING', 'electricity', 'getElectricityList');
    }

    // --- OPTION & VERIFICATION ENDPOINTS ---

    public function getDataSubOption(): JsonResponse
    {
        return $this->processVendingList('ACTIVE_DATA_VENDING', 'data', 'getDataSubOption');
    }

    public function getCableSubOption($type = null): JsonResponse
    {
        $dataCode = $type ?? request()->input('type');
        $this->tracker->track('cable_sub_options', "viewed cable subscription options for provider: {$dataCode}", [
            "effective" => true,
            "data_code" => $dataCode,
            "provider"  => $dataCode
        ]);
        return $this->processVendingList('ACTIVE_CABLE_VENDING', 'cable', 'getCableSubOption', $type);
    }

    public function getBroadbandListsOption($type = null): JsonResponse
    {
        return $this->processVendingList('ACTIVE_BROADBAND_VENDING', 'broadband', 'getBroadbandListsOption', $type);
    }

    public function getInternationalAirtimeOperators($type = null): JsonResponse
    {
        $operatorType = $type ?? request()->input('type');
        $this->tracker->track('international_airtime_operators', "viewed international airtime operators", [
            "effective"     => true,
            "type"          => $operatorType,
            "operator_type" => $operatorType,
            "action"        => "view_operators"
        ]);
        return $this->processVendingList('ACTIVE_INTERNATIONAL_AIRTIME', 'international_airtime', 'getInternationalAirtimeOperators', $type);
    }

    public function getInternationalAirtimeVariation($type = null): JsonResponse
    {
        return $this->processVendingList('ACTIVE_INTERNATIONAL_AIRTIME', 'international_airtime', 'getInternationalAirtimeVariation', $type);
    }

    public function getInternationalAirtimeProductTypes($type = null): JsonResponse
    {
        $productType = $type ?? request()->input('type');
        $this->tracker->track('international_airtime_product_types', "viewed international airtime product types for type: " . ($productType ?? 'all'), [
            "effective"    => true,
            "type"         => $productType,
            "product_type" => $productType,
            "action"       => "view_product_types"
        ]);
        return $this->processVendingList('ACTIVE_INTERNATIONAL_AIRTIME', 'international_airtime', 'getInternationalAirtimeProductTypes', $type);
    }

    public function getJambSubOption($type = null): JsonResponse
    {
        $jambType = $type ?? request()->input('type');
        $this->tracker->track('jamb_subscription_options', "viewed JAMB subscription options for type: " . ($jambType ?? 'all'), [
            "effective" => true,
            "type"      => $jambType,
            "jamb_type" => $jambType,
            "action"    => "view_jamb_options"
        ]);
        return $this->processVendingList('ACTIVE_JAMB_VENDING', 'jamb', 'getJambSubOption', $type);
    }

    public function getWaecSubOption($type = null): JsonResponse
    {
        $waec = $type ?? request()->input('type');
        $this->tracker->track('waec_subscription_options', "viewed WAEC subscription options for type: " . ($waec ?? 'all'), [
            "effective" => true,
            "type"      => $waec,
            "jamb_type" => $waec,
            "action"    => "view_jamb_options"
        ]);
        return $this->processVendingList('ACTIVE_WAEC_VENDING', 'waec', 'getWaecSubOption', $type);
    }

    public function getElectricitySubOption($type = null): JsonResponse
    {
        return $this->processVendingList('ACTIVE_ELECTRICITY_VENDING', 'electricity', 'getElectricitySubOption', $type);
    }

    public function verifyCable($param = null): JsonResponse
    {
        return $this->processVendingList('ACTIVE_CABLE_VENDING', 'cable', 'verifyCable', $param);
    }

    public function verifyJamb($param = null): JsonResponse
    {
        $this->tracker->track('verify_jamb_data', "Verify JAMB details for: " . (is_array($param) ? json_encode($param) : ($param ?? 'all')), [
            "effective" => true,
            "action"    => "view_jamb_options"
        ]);
        return $this->processVendingList('ACTIVE_JAMB_VENDING', 'jamb', 'verifyJamb', $param);
    }

    public function verifyElectricity($param = null): JsonResponse
    {
        $this->tracker->track('verify_electricity_request', "Verify electricity details for: " . json_encode($param), [
            "effective" => true,
        ]);
        return $this->processVendingList('ACTIVE_ELECTRICITY_VENDING', 'electricity', 'verifyElectricity', $param);
    }

    public function verifyBroadbandSmile($param = null): JsonResponse
    {
        $this->tracker->track('verify_broadband_smile', "Verify broadband details for: " . ($param ?? 'all'), [
            "effective" => true,
        ]);
        return $this->processVendingList('ACTIVE_BROADBAND_VENDING', 'broadband', 'verifyBroadbandSmile', $param);
    }

    // --- PURCHASE / VENDING ENDPOINTS ---

    public function buyAirtime($data): JsonResponse
    {
        return $this->processVendingRequest($data, "airtime", "ACTIVE_AIRTIME_VENDING", "buyAirtime");
    }

    public function buyWaecDirect($data): JsonResponse
    {
        $this->tracker->track('purchase_waec_direct', "processing to purchase WAEC result pin(s) worth ₦" . number_format($data['amount'] ?? 0), [
            "quantity"  => $data['quantity'] ?? 1,
            "effective" => true,
        ]);
        return $this->processVendingRequest($data, "waec", "ACTIVE_WAEC_VENDING", 'buyWaecDirect');
    }

    public function buyCable($data): JsonResponse
    {
        return $this->processVendingRequest($data, "cable", "ACTIVE_CABLE_VENDING", 'buyCable');
    }

    public function buyElectricity($data): JsonResponse
    {
        $this->tracker->track('purchase_electricity', "processing to purchase ₦" . number_format($data['amount'] ?? 0) . " electricity for meter: " . ($data['meter_number'] ?? 'N/A'), [
            "phone"            => $data['phone_number'] ?? null,
            "meter_number"     => $data['meter_number'] ?? null,
            "variation_code"   => $data['variation_code'] ?? null,
            "electricity_type" => $data['electricity_type'] ?? null,
            "effective"        => true,
        ]);
        return $this->processVendingRequest($data, "electricity", "ACTIVE_ELECTRICITY_VENDING", 'buyElectricity');
    }

    public function buyData($data): JsonResponse
    {
        return $this->processVendingRequest($data, "data", "ACTIVE_DATA_VENDING", 'buyData');
    }

    public function buyInternationalAirtime($data): JsonResponse
    {
        return $this->processVendingRequest($data, "international_airtime", "ACTIVE_INTERNATIONAL_AIRTIME", 'buyInternationalAirtime');
    }

    public function buyJamb($data): JsonResponse
    {
        return $this->processVendingRequest($data, "jamb", "ACTIVE_JAMB_VENDING", 'buyJamb');
    }

    public function buyBroadbandSpectranent($data): JsonResponse
    {
        return $this->processVendingRequest($data, "broadband", "ACTIVE_BROADBAND_VENDING", 'buyBroadbandSpectranent');
    }

    public function buyBroadbandSmile($data): JsonResponse
    {
        $this->tracker->track('purchase_broadband_smile', "processing to purchase ₦" . number_format($data['amount'] ?? 0) . " Smile Broadband plan for account: " . ($data['account_id'] ?? 'N/A'), [
            "phone"          => $data['phone_number'] ?? null,
            "account_id"     => $data['account_id'] ?? null,
            "variation_code" => $data['variation_code'] ?? null,
            "effective"      => true,
        ]);
        return $this->processVendingRequest($data, "broadband", "ACTIVE_BROADBAND_VENDING", 'buyBroadbandSmile');
    }

    public function buyGiftcard($data): JsonResponse
    {
         $active_vending = Settings::get('buy_giftcard_provider', 'reloadly');
        return $this->processVendingRequest($data, "buy_giftcard_provider", $active_vending, 'buyGiftcard');
    }

    public function purchaseInternationalAirtimeOrData(array $data): JsonResponse
    {
        $this->tracker->track('buy_international_airtime_data', "buying airtime or data", ["effective" => true]);
        $active_vending = Settings::get('international_airtime_provider', 'reloadly');
        return $this->processVendingRequest($data, 'international_airtime_provider', $active_vending, 'purchaseAirtimeOrData');
    }

    public function getSupportedContries(): JsonResponse
    {
        $this->tracker->track('supported_countries', "viewed airtime supported countries", ["effective" => true]);
        $active_vending = Settings::get('international_airtime_provider', 'reloadly');
        return $this->processVendingList($active_vending, 'international_airtime_provider', 'getSupportedCountries');
    }

    public function getOperatorByPhone($data): JsonResponse
    {
        $this->tracker->track('get_oeprator_by_code', "get operators by phone", ["effective" => true]);
        $active_vending = Settings::get('international_airtime_provider', 'reloadly');
        return $this->processVendingList($active_vending, 'international_airtime_provider', 'getOperatorByPhone', $data);
    }

    public function getOperatorDataBundles($data): JsonResponse
    {
        $this->tracker->track('get_oeprator_data_bundlues', "get operators data bundles", ["effective" => true]);
        $active_vending = Settings::get('international_airtime_provider', 'reloadly');
        return $this->processVendingList($active_vending, 'international_airtime_provider', 'getOperatorDataBundles', $data);
    }

    // --- CORE DISPATCHER & HELPER METHODS ---

    /**
     * Dynamically execute a listing/query method on the active bill provider.
     */
    private function processVendingList(string $envKey, string $type, string $method, $param = null): JsonResponse
    {
        $active_vending = $this->preferredBillProvider($type);
        $service = $this->resolveVendingService($active_vending);


        if (!$service || !method_exists($service, $method)) {
            return response()->json([
                'status'  => false,
                'message' => "Invalid {$type} vending provider [{$active_vending}] or method [{$method}]"
            ], 400);
        }

        $reflection = new \ReflectionMethod($service, $method);
        if ($reflection->getNumberOfParameters() > 0 && $param !== null) {
            return $service->$method($param);
        }

        return $service->$method();
    }

    /**
     * Execute a purchasing vending request after validating payload and debiting wallet balance.
     */
    private function processVendingRequest(array $data, string $type, string $envKey, string $method): JsonResponse
    {
        $active_vending = $this->preferredBillProvider($type);
        $result = self::validateAndProcessVending($data, $type);

        if (!$result['status']) {
            return response()->json($result, 400);
        }

        $validated_payload = $result['data'];
        $service = $this->resolveVendingService($active_vending);

        if ($service && method_exists($service, $method)) {
            return $service->$method($validated_payload);
        }

        return response()->json([
            'status'  => false,
            'message' => "Invalid " . ucfirst($type) . " vending provider [{$active_vending}] or method [{$method}]"
        ], 400);
    }

    /**
     * Resolve active bill provider setting dynamically.
     */
    public function preferredBillProvider(?string $type = null): string
    {
        return match ($type) {
            'international_airtime_provider', 'international_airtime' =>
            Settings::get('international_airtime_provider', 'reloadly'),

            'buy_giftcard_provider', 'giftcard', 'buy_giftcard' =>
            Settings::get('buy_giftcard_provider', 'reloadly'),

            default => $this->getDefaultBillProvider(),
        };
    }

    private function getDefaultBillProvider(): string
    {
        $provider = Settings::get('bill_provider');
        $supportedProviders = array_keys(self::VENDING_SERVICES);
        Log::info('provider', ['data' => $provider, 'supportedProviders' => $supportedProviders]);

        return in_array($provider, $supportedProviders, true) ? $provider : 'vtpass';
    }

    /**
     * Lazily instantiate vending service via Laravel IoC Container.
     */
    private function resolveVendingService(string $providerKey): ?object
    {
        $class = self::VENDING_SERVICES[$providerKey] ?? null;

        return $class ? app($class) : null;
    }

    /**
     * Perform atomic wallet debiting and transaction logging.
     */
    private static function process_vending(array $data): array
    {
        $user = Auth::user();
        $key = request()->attributes->get('idempotency_key');

        return Utility::executeWithWalletLock(function () use ($data, $user, $key) {
            return DB::transaction(function () use ($data, $user, $key) {
                $amountOriginal = $data['amount'] ?? 0;
                $charges = self::getServiceCharges($data);

                if (($data['vending_type'] ?? null) === 'giftcard') {
                    $dollarRate = Utility::getConversionRate();
                    $amountNGN = bcmul((string) $amountOriginal, (string) $dollarRate, 4);
                    $data['amount_giftcard'] = $amountNGN;
                } else {
                    $amountNGN = (string) $amountOriginal;
                }

                $total = bcadd((string) $amountNGN, (string) $charges, 4);

                BillLogger::log("[VENDING] Processing for user {$user->id} - Original: {$amountOriginal}, Charges: {$charges}, Total: {$total}", [
                    'correlation_id' => $key
                ]);

                $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

                if (!$wallet) {
                    return ['status' => false, 'message' => "Wallet not found"];
                }

                $currentBalance = (string) $wallet->amount;

                if (bccomp((string) $total, $currentBalance, 4) === 1) {
                    BillLogger::log("[VENDING] Insufficient balance for user {$user->id}. Required: {$total}, Available: {$currentBalance}", [
                        'correlation_id' => $key
                    ]);
                    return ['status' => false, 'message' => 'Insufficient balance'];
                }

                $wallet->amount = bcsub($currentBalance, (string) $total, 4);
                $wallet->save();

                $data['amount_before'] = $currentBalance;
                $data['amount_after']  = $wallet->amount;
                $data['service_type']  = $data['vending_type'] ?? '';
                $data['provider']      = $data['provider'] ?? '';
                $data['channel']       = 'Internal';
                $data['charges']       = $charges;
                $data['type']          = 'debit';
                $data['wallet_id']     = $wallet->id;
                $data['description']   = self::getDescription($data);

                $transactionData = TransactionLog::create_transaction($data);
                $data['transaction_id'] = $transactionData['transaction_id'];

                return ['status' => true, 'data' => $data];
            });
        }, $data['vending_type'] ?? 'vending', $key);
    }

    private static function validateAndProcessVending(array $data, string $type): array
    {
        $data['vending_type'] = $type;
        $validate_order = self::process_vending($data);

        if (!$validate_order['status']) {
            return ['status' => false, 'message' => $validate_order['message']];
        }

        return ['status' => true, 'data' => $validate_order['data']];
    }

    private static function getServiceCharges($data)
    {
        $vendingMap = [
            'giftcard'              => 'giftcard',
            'international_airtime' => 'international_airtime',
        ];

        if (isset($data['vending_type']) && isset($vendingMap[$data['vending_type']])) {
            return PaymentServiceCharges::get($vendingMap[$data['vending_type']], 0);
        }

        $map = [
            'electricity_type' => 'electricity',
            'cable_type'       => 'tv',
            'waec_type'        => 'epin_waec',
            'jamb_type'        => 'epin_jamb',
        ];

        foreach ($map as $requestKey => $chargeKey) {
            if (isset($data[$requestKey])) {
                return PaymentServiceCharges::get($chargeKey, 0);
            }
        }

        return request()->charges ?? 0;
    }

    private static function getDescription(array $data): string
    {
        $vendingType = $data['vending_type'] ?? '';

        // Helper to turn 'international_airtime_provider' into 'International Airtime Provider'
        $formattedType = ucwords(str_replace('_', ' ', $vendingType));

        return match (strtolower($vendingType)) {
            'airtime' => sprintf(
                'Airtime Top-Up — %s',
                $data['phone_number'] ?? 'N/A'
            ),

            'data' => sprintf(
                'Data Bundle Purchase — %s',
                $data['phone_number'] ?? 'N/A'
            ),

            'waec', 'jamb', 'neco' => sprintf(
                '%s Exam PIN (%d unit%s)',
                strtoupper($data['waec_type'] ?? $vendingType),
                (int) ($data['quantity'] ?? 1),
                ((int) ($data['quantity'] ?? 1)) > 1 ? 's' : ''
            ),

            'giftcard' => sprintf(
                'Gift Card Purchase ($%s)',
                number_format((float) ($data['amount'] ?? 0), 2)
            ),

            default => sprintf(
                'Payment — %s',
                $formattedType ?: 'General Service'
            ),
        };
    }
}
