<?php

namespace App\Services;


use App\Http\Controllers\v1\Payment\KoraPayController;
use App\Http\Controllers\v1\Payment\KoraPayTransferController;
use App\Http\Controllers\v1\Payment\NinePaymentController;
use App\Http\Controllers\v1\Payment\NinePsbTransferController;
use App\Http\Controllers\v1\Payment\NombaController;
use App\Http\Controllers\v1\Payment\NombaTransferController;
use App\Http\Controllers\v1\Payment\PaystackController;
use App\Http\Controllers\v1\Payment\PaystackTransferController;
use App\Http\Controllers\v1\Payment\SafeHavenController;
use App\Http\Controllers\v1\Payment\SafeHavenTransferController;
use App\Models\Settings;
use Illuminate\Http\JsonResponse;


class PaymentVendingService
{
    use \App\Traits\Measurable;

    /**
     * Map of provider key => vending controller class (not instantiated here).
     */
    private const VENDING_SERVICES = [
        'paystack'  => PaystackController::class,
        'nomba'     => NombaController::class,
        'korapay'   => KoraPayController::class,
    ];

    /**
     * Map of provider key => transfer controller class (not instantiated here).
     */
    private const TRANSFER_SERVICES = [
        'nomba'     => NombaTransferController::class,
        'korapay'   => KorapayTransferController::class,
        'paystack'  => PaystackTransferController::class,
    ];

    public function __construct()
    {
        // Nothing to resolve eagerly anymore.
        // Providers are instantiated on demand, only when a method actually needs them.
    }

    public function getBanks()
    {
        return $this->processVendingList(
            'allbanks',
            'getBanks'
        );

//        return $this->measure(
//            fn() => $this->processVendingList('allbanks', 'getBanks'),
//            'getBanks'
//        );
    }

    public function resolveAccount($data)
    {
        return $this->processVendingList(
            'resolveAccount',
            'resolveAccount',
            $data
        );
    }

    public function TransferMoney($data)
    {
        return $this->processTransferVending($data);
    }

    public function processTransferVending($data)
    {
        $provider = $this->preferredPaymentProvider();

        $service = $this->resolveTransferService($provider);

        $method = 'transferToBank';

        if (!$service || !method_exists($service, $method)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid transfer provider"
            ], 400);
        }

        $reflection = new \ReflectionMethod($service, $method);

        if ($reflection->getNumberOfParameters() > 0) {
            return $service->$method($data);
        }

        return $service->$method();
    }

    /**
     * Lazily instantiate only the transfer service actually needed.
     */
    private function resolveTransferService(string $providerKey): ?object
    {
        $class = self::TRANSFER_SERVICES[$providerKey] ?? null;

        return $class ? app($class) : null;
    }

    private function processVendingList(string $type, string $method, $param = null)
    {
        $active_vending = $this->preferredPaymentProvider();
        $service = $this->resolveVendingService($active_vending);

        if (!$service || !method_exists($service, $method)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid {$type} vending provider or method"
            ], 400);
        }

        $reflection = new \ReflectionMethod($service, $method);
        if ($reflection->getNumberOfParameters() > 0 && $param !== null) {
            return $service->$method($param);
        }

        return $service->$method();
    }

    public function preferredPaymentProvider(): string
    {
        $provider = Settings::get('preferred_provider');

        $supportedProviders = array_keys(self::VENDING_SERVICES);


        return in_array($provider, $supportedProviders, true)
            ? $provider
            : 'redbiller';
    }

    /**
     * Lazily instantiate only the vending service actually needed.
     */
    private function resolveVendingService(string $providerKey): ?object
    {
        $class = self::VENDING_SERVICES[$providerKey] ?? null;

        return $class ? app($class) : null;
    }
}
