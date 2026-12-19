<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Http\Requests\GetWithdrawalFeeRequest;
use App\Http\Resources\QuidaxWalletGeneratedResource;
use App\Services\QuidaxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class QuidaxController extends Controller
{
    private QuidaxService $service;

    public function __construct(QuidaxService $service){

        $this->service = $service;
    }
    public function Wallets(): JsonResponse
    {
        try {
            $providers = $this->service->fetchWallets();
            return Utility::outputData(true, 'Providers fetched successfully', $providers, 200);
        } catch (\Throwable $e) {
            Web3Logger::error('Error fetching  wallets providers: ' . $e->getMessage());

            return Utility::outputData(false, 'Unable to fetch providers', [], 400);
        }
    }
    public function getOrGenerateWallet(string $serviceID): JsonResponse
    {
        try {
            $wallet = $this->service->getOrCreateWallet($serviceID);
            return Utility::outputData(true, 'Wallet fetched successfully', $wallet, 200);
        } catch (\Throwable $e) {
            Web3Logger::error('Error fetching wallet: ' . $e->getMessage());

            // Return the provider's exact error message to the client
            return Utility::outputData(false, $e->getMessage(), [], 400);
        }
    }

    public function getWalletAddress(): JsonResponse
    {
        try {
            $wallet = $this->service->getUserWalletAddresses();
            return Utility::outputData(true, 'Wallet Addresses fetched successfully', QuidaxWalletGeneratedResource::collection($wallet), 200);
        } catch (\Throwable $e) {
            Web3Logger::error('Error fetching wallet: ' . $e->getMessage());
            return Utility::outputData(false, $e->getMessage(), [], 400);
        }
    }

    /**
     * Fetch dynamic crypto withdrawal fees based on requested transaction parameters
     */
    public function getWithdrawalFee(GetWithdrawalFeeRequest $request): JsonResponse
    {
        $validated = $request->validated();
        try {
            $feeDetails = $this->service->calculateWithdrawalFee($validated['currency'], $validated['amount'], $validated['network']);

            if (isset($feeDetails['success']) && $feeDetails['success'] === false) {
                return Utility::outputData(
                    false,
                    $feeDetails['message'],
                    ['error_code' => $feeDetails['error_code']],
                    400
                );
            }

            return Utility::outputData(true, 'Withdrawal fee rules fetched successfully', $feeDetails, 200);

        } catch (\Throwable $e) {
            Web3Logger::error("Failure resolving fee rules endpoint parameters: " . $e->getMessage());
            return Utility::outputData(false, 'Unable to process fee computation request at this time.', [], 500);
        }
    }

    public function checkLiveBalance(): JsonResponse
    {
        $user = auth()->user();
        $quidaxUserId = $user?->quidaxAccount?->quidax_user_id;

        if (!$quidaxUserId) {
            return Utility::outputData(false, 'Your account is not linked to the liquidity provider.', [], 403);
        }

        $result = $this->service->fetchSubAccountBalances($quidaxUserId);

        if (!($result['success'] ?? false)) {
            return Utility::outputData(false, $result['message'] ?? 'Unable to fetch live balances.', [], 400);
        }

        return Utility::outputData(true, 'Live balances fetched successfully.', $result['data'] ?? [], 200);
    }
}
