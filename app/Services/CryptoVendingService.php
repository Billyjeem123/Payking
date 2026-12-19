<?php

namespace App\Services;

use App\Models\CryptoToCashDepositAddress;
use App\Models\Settings;

class CryptoVendingService
{
    public const PROVIDER_SOGO  = 'sugo_africa';
    public const PROVIDER_BREET = 'breet';

    /**
     * Map of provider key => crypto-to-cash service class.
     * Classes are NOT instantiated on boot — resolved lazily on demand.
     */
    private const CRYPTO_SERVICES = [
        self::PROVIDER_SOGO  => SogoAfricaService::class,
        'sogo'               => SogoAfricaService::class,
        self::PROVIDER_BREET => BreetService::class,
    ];

    public function __construct()
    {
        // Zero eager instantiation.
        // Providers are resolved from the Laravel container only when requested.
    }

    /**
     * Fetch supported crypto assets and networks from the active provider.
     */
    public function getCryptoAssets(): array
    {
        $service = $this->resolveActiveService();

        return $service->getCryptoAssets();
    }

    /**
     * Fetch live exchange rate and payout estimate from the active provider.
     */
    public function getCryptoAssetRate(string $asset, ?float $amount = null): array
    {
        $service = $this->resolveActiveService();

        return $service->getCryptoAssetRate($asset, $amount);
    }

    /**
     * Retrieve or generate a deposit address from the active provider.
     */
    public function generateDepositAddress(string $asset, ?string $network = null): CryptoToCashDepositAddress
    {
        $service = $this->resolveActiveService();

        return $service->generateDepositAddress($asset, $network);
    }

    /**
     * Trigger a simulated sandbox deposit on the active provider.
     */
    public function simulateCryptoDeposit(string $asset, float $cryptoAmount, string $testReference, ?string $network = null): array
    {
        $service  = $this->resolveActiveService();
        $response = $service->simulateCryptoDeposit($asset, $cryptoAmount, $testReference, $network);

        if (is_string($response)) {
            $decoded = json_decode($response, true);

            return is_array($decoded) ? $decoded : ['message' => $response];
        }

        return is_array($response) ? $response : ['data' => $response];
    }

    /**
     * Create a user deposit intent and return deposit address details from the active provider.
     * Note: Deposit intents are only used by providers with pooled deposit addresses (e.g. Sogo Africa).
     */
    public function createDepositIntent(int $userId, string $asset, ?string $network, string|float $amount): array
    {
        $providerKey = $this->preferredCryptoProvider();
        $service     = $this->resolveActiveService();

        if (!method_exists($service, 'createDepositIntent')) {
            throw new \RuntimeException(
                "Deposit intents are not used for crypto provider [{$providerKey}]. Generate a deposit address instead.",
                422
            );
        }

        return $service->createDepositIntent($userId, $asset, $network, (string) $amount);
    }

    /**
     * Determine the active crypto-to-cash provider from database settings.
     * Defaults to Sogo Africa for backward compatibility.
     */
    public function preferredCryptoProvider(): string
    {
        $configured = strtolower(trim((string) Settings::get('crypto_to_cash_provider', self::PROVIDER_SOGO)));

        if ($configured === 'sogo') {
            return self::PROVIDER_SOGO;
        }

        return array_key_exists($configured, self::CRYPTO_SERVICES)
            ? $configured
            : self::PROVIDER_SOGO;
    }

    /**
     * Lazily instantiate only the selected provider service via Laravel container.
     */
    private function resolveVendingService(string $providerKey): ?object
    {
        $class = self::CRYPTO_SERVICES[$providerKey] ?? null;

        return $class ? app($class) : null;
    }

    /**
     * Resolve the currently active crypto provider or throw if misconfigured.
     */
    private function resolveActiveService(): object
    {
        $providerKey = $this->preferredCryptoProvider();
        $service     = $this->resolveVendingService($providerKey);

        if (!$service) {
            throw new \RuntimeException("Invalid crypto-to-cash provider [{$providerKey}].", 400);
        }

        return $service;
    }
}
