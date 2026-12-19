<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateDepositIntentRequest;
use App\Http\Requests\GenerateDepositAddressRequest;
use App\Http\Requests\GetCryptoRateRequest;
use App\Http\Requests\SimulateCryptoDepositRequest;
use App\Models\Settings;
use App\Services\CryptoVendingService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CryptoToCashController extends Controller
{

    private CryptoVendingService $cryptoVendingService;

    public function __construct(CryptoVendingService $cryptoVendingService)
    {
        $this->cryptoVendingService = $cryptoVendingService;
    }
    /**
     * Get list of supported crypto assets and their networks
     *
     * @return JsonResponse
     */
    public function getAssets(): JsonResponse
    {
        try {
            $response = $this->cryptoVendingService->getCryptoAssets();

            if (isset($response['statusCode']) && $response['statusCode'] !== 200) {
                return response()->json([
                    'status'  => false,
                    'message' => $response['message'] ?? 'Failed to retrieve crypto assets',
                    'data'    => []
                ], $response['statusCode']);
            }

            return response()->json([
                'status'  => true,
                'message' => $response['message'] ?? 'Crypto assets retrieved successfully',
                'data'    => $response['data'] ?? $response
            ], 200);

        } catch (\Exception $e) {
            Web3Logger::error('Crypto Assets Fetch Error: ' . $e->getMessage());

            return response()->json([
                'status'  => false,
                'message' => 'An error occurred while fetching crypto assets.',
                'data'    => []
            ], 500);
        }

}


    /**
     * Get live exchange rate and payout calculation for a crypto asset
     *
     * @param GetCryptoRateRequest $request
     * @param string $asset
     * @return JsonResponse
     */
    public function getRate(GetCryptoRateRequest $request, string $asset): JsonResponse
    {
        try {
            $validated = $request->validated();
            $amount = isset($validated['amount']) ? (float)$validated['amount'] : null;

            $response = $this->cryptoVendingService->getCryptoAssetRate($validated['asset'], $amount);

            if (isset($response['statusCode']) && $response['statusCode'] !== 200) {
                return response()->json([
                    'status'  => false,
                    'message' => $response['message'] ?? 'Failed to fetch asset rate',
                    'data'    => []
                ], $response['statusCode']);
            }

            return response()->json([
                'status'  => true,
                'message' => $response['message'] ?? 'Crypto rate retrieved successfully',
                'data'    => $response['data'] ?? $response
            ], 200);

        } catch (\Exception $e) {
            Web3Logger::error("Crypto Rate Fetch Error [Asset: {$asset}]: " . $e->getMessage());

            return response()->json([
                'status'  => false,
                'message' => 'An error occurred while fetching crypto rate.',
                'data'    => []
            ], 500);
        }
    }


    /**
     * Controller calls service to retrieve or generate deposit address
     */
    public function generateDepositAddress(GenerateDepositAddressRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();

            $depositAddress = $this->cryptoVendingService->generateDepositAddress(
                $validated['asset'],
                $validated['network'] ?? null
            );

            return response()->json([
                'status'  => true,
                'message' => 'Deposit address retrieved successfully',
                'data'    => [
                    'asset'           => $depositAddress->asset,
                    'network'         => $depositAddress->network,
                    'address'         => $depositAddress->address,
                    'destination_tag' => $depositAddress->destination_tag,
                    'is_active'       => $depositAddress->is_active,
                    'created_at'      => $depositAddress->created_at->toIso8601String(),
                ]
            ], 200);

        } catch (RequestException $e) {
            Web3Logger::error("SOGO DEPOSIT ADDRESS HTTP ERROR", ['payload' => $request->all(), 'message' => $e->getMessage()]);

            $rawError = $e->hasResponse() ? json_decode($e->getResponse()->getBody()->getContents(), true) : null;

            return response()->json([
                'status'  => false,
                'message' => $rawError['message'] ?? 'Failed to provision deposit address from provider.',
                'data'    => []
            ], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);

        } catch (\Throwable $e) {
            Web3Logger::error("SOGO DEPOSIT ADDRESS UNEXPECTED ERROR", ['payload' => $request->all(), 'message' => $e->getMessage()]);

            return response()->json([
                'status'  => false,
                'message' => $e->getMessage() ?: 'An unexpected error occurred while processing deposit address.',
                'data'    => []
            ], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);
        }
    }


    /**
     * Trigger simulated sandbox crypto deposit (Testing Environment Only)
     */
    public function simulateTestDeposit(SimulateCryptoDepositRequest $request): JsonResponse
    {

        try {
            $validated = $request->validated();

            $response = $this->cryptoVendingService->simulateCryptoDeposit(
                $validated['asset'],
                (float) $validated['crypto_amount'],
                $validated['test_reference'],
                $validated['network'] ?? null
            );

            return response()->json([
                'status'  => true,
                'message' => $response['message'] ?? 'Simulated deposit processed successfully.',
                'data'    => $response['data'] ?? $response
            ], 201);

        } catch (RequestException $e) {
            Web3Logger::error("SOGO CRYPTO TEST DEPOSIT HTTP ERROR", ['payload' => $request->all(), 'message' => $e->getMessage()]);

            $rawError = $e->hasResponse() ? json_decode($e->getResponse()->getBody()->getContents(), true) : null;

            return response()->json([
                'status'  => false,
                'message' => $rawError['message'] ?? 'Failed to execute simulated deposit on provider.',
                'data'    => []
            ], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);

        } catch (\Throwable $e) {
            Web3Logger::error("SOGO CRYPTO TEST DEPOSIT UNEXPECTED ERROR", ['payload' => $request->all(), 'message' => $e->getMessage()]);

            return response()->json([
                'status'  => false,
                'message' => 'An unexpected error occurred while executing simulated deposit.',
                'data'    => []
            ], 500);
        }
    }

    public function PlatformRate(): JsonResponse
    {
        return response()->json([
            'status'  => true,
            'message' => 'Platform rate retrieved successfully',
            'data'    => [
                'crypto_to_cash_percentage' => (string) Settings::get('crypto_to_cash_percentage', '0.5'),
                'dollar_rate'               => (float) Settings::get('dollar_conversion_rate', 0),
            ],
        ], 200);
    }

    /**
     * Return the currently active crypto-to-cash provider and flow capabilities
     * so mobile clients stay in sync when admin switches providers.
     */
    public function getActiveProvider(): JsonResponse
    {
        $provider = $this->cryptoVendingService->preferredCryptoProvider();
        $isBreet  = $provider === CryptoVendingService::PROVIDER_BREET;

        return response()->json([
            'status'  => true,
            'message' => 'Active crypto-to-cash provider retrieved successfully',
            'data'    => [
                'provider'               => $provider,
                'uses_deposit_intent'    => !$isBreet,
                'uses_permanent_address' => $isBreet,
            ],
        ], 200);
    }
    /**
     * Prepare deposit instructions for the configured provider.
     */
    public function prepareSaleDeposit(CreateDepositIntentRequest $request): JsonResponse
    {
        if ($this->cryptoVendingService->preferredCryptoProvider() !== CryptoVendingService::PROVIDER_BREET) {
            return $this->createDepositIntent($request);
        }

        $validated = $request->validated();

        try {
            $address = $this->cryptoVendingService->generateDepositAddress($validated['asset'], $validated['network'] ?? null);

            return response()->json([
                'status' => true,
                'data' => [
                    'asset' => $address->asset,
                    'network' => $address->network,
                    'expires_at' => null,
                    'address_details' => [
                        'address' => $address->address,
                        'destination_tag' => $address->destination_tag,
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            Web3Logger::error('Crypto sale deposit address unavailable', ['message' => $e->getMessage()]);

            return response()->json(['status' => false, 'message' => 'Could not prepare a deposit address.'], 502);
        }
    }

    /** Initialize a user deposit intent for pooled deposit addresses. */
    public function createDepositIntent(CreateDepositIntentRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $user      = $request->user();

            $intentData = $this->cryptoVendingService->createDepositIntent(
                $user->id,
                $validated['asset'],
                $validated['network'] ?? null,
                (string) $validated['amount']
            );

            return response()->json([
                'status'  => true,
                'message' => 'Deposit intent created successfully',
                'data'    => [
                    'intent_id'       => $intentData['intent']->id,
                    'asset'           => $intentData['intent']->asset,
                    'network'         => $intentData['intent']->network,
                    'expected_amount' => (string) $intentData['intent']->expected_amount,
                    'status'          => strtoupper($intentData['intent']->status),
                    'expires_at'      => $intentData['intent']->expires_at->toIso8601String(),
                    'address_details' => [
                        'address'         => $intentData['address']->address,
                        'destination_tag' => $intentData['address']->destination_tag,
                    ],
                ]
            ], 201);

        } catch (RequestException $e) {
            Web3Logger::error("SOGO DEPOSIT INTENT HTTP ERROR", ['payload' => $request->all(), 'message' => $e->getMessage()]);

            $rawError = $e->hasResponse() ? json_decode($e->getResponse()->getBody()->getContents(), true) : null;

            return response()->json([
                'status'  => false,
                'message' => $rawError['message'] ?? 'Failed to provision deposit details from provider.',
                'data'    => []
            ], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);

        } catch (\Throwable $e) {
            Web3Logger::error("SOGO DEPOSIT INTENT UNEXPECTED ERROR", ['payload' => $request->all(), 'message' => $e->getMessage()]);

            return response()->json([
                'status'  => false,
                'message' => $e->getMessage() ?: 'An unexpected error occurred while creating deposit intent.',
                'data'    => []
            ], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);
        }
    }
}
