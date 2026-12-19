<?php

namespace App\Services;

use App\Models\Settings;
use Illuminate\Http\JsonResponse;

/**
 * KYC provider dispatcher — same "double provider" pattern as
 * VendingService / BettingVendingService / GiftCardVendingService.
 *
 * Admin switches the backend via Settings key `kyc_provider` (dojah|smileid)
 * from the "KYC Verification" card (dashboard/providers/index.blade.php).
 * Frontend routes and payloads stay identical; only this class decides which
 * service class serves the request.
 */
class KycVerificationService
{
    /**
     * Map of provider key => KYC service class.
     * Classes are NOT instantiated on boot — resolved lazily via IoC Container.
     */
    private const KYC_SERVICES = [
        'dojah' => DojahService::class,
        'smileid' => SmileIdService::class,
    ];

    /**
     * Verify BVN + selfie. Returns entity array, ['error' => ...],
     * or ['pending' => true, 'job_id' => ...] (SmileID async — webhook reconciles).
     */
    public function verifyBvn(string $bvn, string $selfieBase64, array $userDetails = []): ?array
    {
        return $this->dispatch('verifyBvnWithSelfie', [$bvn, $selfieBase64, $userDetails]);
    }

    /**
     * Verify NIN + selfie. Returns entity array, ['error' => ...],
     * or ['pending' => true, 'job_id' => ...] (SmileID async — webhook reconciles).
     */
    public function verifyNin(
        string $nin,
        string $selfieBase64,
        ?string $firstName = null,
        ?string $lastName = null,
        array $userDetails = []
    ): ?array {
        return $this->dispatch('verifyNinWithSelfie', [$nin, $selfieBase64, $firstName, $lastName, $userDetails]);
    }

    /**
     * Verify Driver's License number (no selfie).
     */
    public function verifyDriverLicense(string $licenseNumber, array $userDetails = []): ?array
    {
        return $this->dispatch('lookupDriverLicense', [$licenseNumber, $userDetails]);
    }

    public function lookupNin(string $nin): ?array
    {
        return $this->dispatch('lookupNinAdvance', [$nin]);
    }

    public function lookupBvn(string $bvn): ?array
    {
        return $this->dispatch('lookupBVNAdvance', [$bvn]);
    }

    /**
     * Active provider key for responses/logs.
     */
    public function activeProvider(): string
    {
        return $this->preferredKycProvider();
    }

    public static function availableProviders(): array
    {
        return array_keys(self::KYC_SERVICES);
    }

    /**
     * Determine the active provider from database/settings.
     */
    public function preferredKycProvider(): string
    {
        $provider = Settings::get('kyc_provider', 'dojah');

        return in_array($provider, self::availableProviders(), true) ? $provider : 'dojah';
    }

    /**
     * Dispatch a verification call onto the active provider service.
     */
    private function dispatch(string $method, array $args): ?array
    {
        $providerKey = $this->preferredKycProvider();
        $service = $this->resolveKycService($providerKey);

        if (!$service || !method_exists($service, $method)) {
            return [
                'error' => "Invalid KYC provider [{$providerKey}] or method [{$method}]",
            ];
        }

        return $service->$method(...$args);
    }

    /**
     * Dispatch a listing/query style call and wrap mismatches as JSON
     * (parity with VendingService::processVendingList for future GET routes).
     */
    public function processKyc(string $method, mixed $param = null): JsonResponse|array
    {
        $providerKey = $this->preferredKycProvider();
        $service = $this->resolveKycService($providerKey);

        if (!$service || !method_exists($service, $method)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid KYC provider or method [{$method}] on [{$providerKey}]",
            ], 400);
        }

        $reflection = new \ReflectionMethod($service, $method);
        if ($reflection->getNumberOfParameters() > 0 && $param !== null) {
            return $service->$method($param);
        }

        return $service->$method();
    }

    /**
     * Lazily instantiate only the required KYC service via Laravel Container.
     */
    private function resolveKycService(string $providerKey): ?object
    {
        $class = self::KYC_SERVICES[$providerKey] ?? null;

        return $class ? app($class) : null;
    }
}
