<?php

namespace App\Services;

use App\Helpers\CryptoToCash;
use App\Helpers\Web3Logger;
use App\Models\Settings;
use App\Models\User;
use App\Models\TransferRecipient;
use Exception;
use Illuminate\Support\Facades\Http;

class CryptoPayoutService
{
    public function __construct(
        private readonly SafeHavenApiService $safeHavenApiService
    ) {}

    /**
     * Executes external bank transfer via active provider.
     * Returns array on API success, or NULL on failure/unsupported provider.
     */
    public function executeBankPayout(User $user, array $bankDetails, float $amount, string $reference): ?array
    {
        $provider = Settings::get('preferred_provider', 'korpay');

        cryptoToCash::log("[CRYPTO-PAYOUT] Initiating off-ramp bank payout", [
            'user_id'        => $user->id,
            'provider'       => $provider,
            'amount'         => $amount,
            'account_number' => $bankDetails['account_number'],
            'bank_code'      => $bankDetails['bank_code'],
            'reference'      => $reference,
        ]);

        return match (strtolower($provider)) {
            'safehaven' => $this->disburseViaSafeHaven($user, $bankDetails, $amount, $reference),
            'paystack'  => $this->disburseViaPaystack($user, $bankDetails, $amount, $reference),
            default     => $this->handleUnsupportedProvider($provider, $user, $amount, $reference),
        };
    }

    private function disburseViaSafeHaven(User $user, array $bankDetails, float $amount, string $reference): ?array
    {
        try {
            $nameEnquiryResult = $this->safeHavenApiService->nameEnquiry(
                $bankDetails['account_number'],
                $bankDetails['bank_code']
            );

            if (!$nameEnquiryResult || !isset($nameEnquiryResult['data']['sessionId'])) {
                cryptoToCash::error('[CRYPTO-PAYOUT-SAFEHAVEN] Destination account enquiry failed', [
                    'user_id'        => $user->id,
                    'account_number' => $bankDetails['account_number'],
                    'bank_code'      => $bankDetails['bank_code'],
                ]);
                return null;
            }

            $sessionId = $nameEnquiryResult['data']['sessionId'];
            $merchantAccount = Settings::get('safehaven_revenue_account');

            $transferParams = [
                'session_id'           => $sessionId,
                'debit_account_number' => $merchantAccount,
                'account_number'       => $bankDetails['account_number'],
                'bank_code'            => $bankDetails['bank_code'],
                'amount'               => number_format($amount, 2, '.', ''),
                'narration'            => "Crypto Offramp Payout - {$reference}",
                'payment_reference'    => "CRYPTO-{$reference}",
                'save_beneficiary'     => false,
            ];

            $response = $this->safeHavenApiService->executeTransfer($transferParams);

            if (!$response || !isset($response['statusCode']) || $response['statusCode'] != 200) {
                cryptoToCash::error('[CRYPTO-PAYOUT-SAFEHAVEN] Transfer API call failed', [
                    'user_id'   => $user->id,
                    'reference' => $reference,
                    'response'  => $response ?? 'No response',
                ]);
                return null;
            }

            return [
                'status'    => true,
                'provider'  => 'safehaven',
                'reference' => "CRYPTO-{$reference}",
                'raw'       => $response,
            ];

        } catch (Exception $e) {
            cryptoToCash::error('[CRYPTO-PAYOUT-SAFEHAVEN] Exception during transfer', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function disburseViaPaystack(User $user, array $bankDetails, float $amount, string $reference): ?array
    {
        try {
            $secretKey = config('services.paystack.sk');
            $baseUrl   = 'https://api.paystack.co';

            // Create or fetch recipient code
            $recipientResponse = Http::withHeaders([
                'Authorization' => 'Bearer ' . $secretKey,
                'Content-Type'  => 'application/json',
            ])->post($baseUrl . '/transferrecipient', [
                'type'           => 'nuban',
                'name'           => $bankDetails['account_name'] ?? ($user->first_name . ' ' . $user->last_name),
                'account_number' => $bankDetails['account_number'],
                'bank_code'      => $bankDetails['bank_code'],
                'currency'       => 'NGN',
            ]);

            $recData = $recipientResponse->json();

            if (!$recipientResponse->successful() || !($recData['status'] ?? false)) {
                cryptoToCash::error('[CRYPTO-PAYOUT-PAYSTACK] Failed to create recipient', [
                    'user_id'  => $user->id,
                    'response' => $recData,
                ]);
                return null;
            }

            $recipientCode = $recData['data']['recipient_code'];

            // Execute transfer
            $transferResponse = Http::withHeaders([
                'Authorization' => 'Bearer ' . $secretKey,
                'Content-Type'  => 'application/json',
            ])->post($baseUrl . '/transfer', [
                'source'    => 'balance',
                'amount'    => (int) round($amount * 100),
                'recipient' => $recipientCode,
                'reason'    => "Crypto Offramp Payout - {$reference}",
                'reference' => "CRYPTO-{$reference}",
            ]);

            $resData = $transferResponse->json();

            if (!$transferResponse->successful() || !($resData['status'] ?? false)) {
                cryptoToCash::error('[CRYPTO-PAYOUT-PAYSTACK] Transfer execution failed', [
                    'user_id'   => $user->id,
                    'reference' => $reference,
                    'response'  => $resData,
                ]);
                return null;
            }

            return [
                'status'    => true,
                'provider'  => 'paystack',
                'reference' => "CRYPTO-{$reference}",
                'raw'       => $resData,
            ];

        } catch (Exception $e) {
            cryptoToCash::error('[CRYPTO-PAYOUT-PAYSTACK] Exception during transfer', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function handleUnsupportedProvider(string $provider, User $user, float $amount, string $reference): null
    {
        cryptoToCash::error("[CRYPTO-PAYOUT] Provider '{$provider}' does not support auto-disbursal. Falling back to in-app credit.", [
            'user_id'   => $user->id,
            'amount'    => $amount,
            'reference' => $reference,
        ]);

        return null;
    }
}
