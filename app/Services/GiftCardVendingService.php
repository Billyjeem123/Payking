<?php

namespace App\Services;

use App\Models\Settings;
use App\Services\GiftCardService;
use Illuminate\Http\JsonResponse;

class GiftCardVendingService
{
    private const GIFTCARD_SERVICES = [
        'manual'      => GiftCardService::class,
        'sugo_africa' => SogoAfricaGiftCardService::class,
        'reloadly'    => ReloadlyService::class,
    ];

    /**
     * Fetch list of sellable gift cards catalog (SELL action).
     */
    public function listSellableCards(array $filters = []): JsonResponse
    {
        return $this->processVendingList('sell', 'listSellableCards', $filters);
    }

    /**
     * Get sub-categories or rates for a selected card category/slug (SELL action).
     */
    public function getSubCategoriesByCategory($categoryIdentifier): JsonResponse
    {
        return $this->processVendingList('sell', 'getSubCategoriesByCategory', $categoryIdentifier);
    }



    public function getGiftCardProductByCountry(array $all): JsonResponse
    {
        return $this->processVendingList('buy', 'getProductsByCountry', $all);

    }


    /**
     * Calculate purchase rate/price for a gift card (BUY action).
     */
    public function calculatePrice(array $data): JsonResponse
    {
        return $this->processVendingList('buy', 'calculatePrice', $data);
    }

    /**
     * Submit a gift card for sale (SELL action).
     */
    public function sellGiftCard(array $data, $user): JsonResponse
    {
        return $this->processVendingList('sell', 'sellGiftCard', ['data' => $data, 'user' => $user]);
    }

    /**
     * Get available countries for purchasing gift cards (BUY action).
     */
    public function getBuyGiftCardAvailableContries(array $all): JsonResponse
    {
        return $this->processVendingList('buy', 'getSupportedCountries', $all);
    }

    /**
     * Buy a gift card (BUY action).
     */
    public function buyGiftCard(array $data, $user): JsonResponse
    {
        return $this->processVendingList('buy', 'buyGiftCard', ['data' => $data, 'user' => $user]);
    }

    /**
     * Dynamically execute a method on the active gift card provider service.
     *
     * @param string $actionType  'buy' or 'sell'
     * @param string $method      Method to execute on the underlying provider service
     * @param mixed  $param
     */
    private function processVendingList(string $actionType, string $method, $param = null): JsonResponse
    {
        $activeProvider = $this->preferredBillProvider($actionType);
        $service = $this->resolveVendingService($activeProvider);


        if (!$service || !method_exists($service, $method)) {
            return response()->json([
                'status'  => false,
                'message' => "Invalid {$actionType} gift card provider or method [{$method}] on [{$activeProvider}]"
            ], 400);
        }

        $reflection = new \ReflectionMethod($service, $method);
        if ($reflection->getNumberOfParameters() > 0 && $param !== null) {
            if (is_array($param) && isset($param['data'], $param['user'])) {
                return $service->$method($param['data'], $param['user']);
            }
            return $service->$method($param);
        }

        return $service->$method();
    }

    /**
     * Determine the active preferred provider dynamically based on the action type.
     *
     * @param string $actionType  'buy' or 'sell'
     */
    public function preferredBillProvider(string $actionType = 'sell'): string
    {
        $settingKey = ($actionType === 'buy') ? 'buy_giftcard_provider' : 'sell_giftcard_provider';
         $provider = Settings::get($settingKey, 'manual');

        $supportedProviders = array_keys(self::GIFTCARD_SERVICES);

        return in_array($provider, $supportedProviders, true) ? $provider : 'manual';
    }

    /**
     * Lazily instantiate only the required vending service using Laravel Container.
     */
    private function resolveVendingService(string $providerKey): ?object
    {
        $class = self::GIFTCARD_SERVICES[$providerKey] ?? null;

        return $class ? app($class) : null;
    }


}
