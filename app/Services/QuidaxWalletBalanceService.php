<?php

namespace App\Services;

use App\Helpers\Web3Logger;
use App\Jobs\SendLowBalanceAlertJob;
use App\Models\Settings;
use Illuminate\Support\Facades\Cache;

final class QuidaxWalletBalanceService
{
    /**
     * Fetch balance for a specific currency wallet from Quidax.
     *
     * @param string $currency (e.g., 'btc', 'usdt', 'ngn')
     * @return array
     */
    public static function getBalance(string $currency): array
    {
        $provider = app(QuidaxService::class);
        $endpoint = "users/me/wallets/{$currency}";

        $response = $provider->makeApiCall(
            $endpoint,
            [],
            'GET'
        );

        if (!data_get($response, 'success', false)) {
            return [
                'success' => false,
                'message' => data_get($response, 'message', 'Failed to fetch balance'),
                'status_code' => data_get($response, 'status_code', 500),
            ];
        }

        // Quidax wraps the wallet object inside ['data']['data']['balance']
        $balance = data_get($response, 'data.data.balance', 0.00);

        return [
            'success' => true,
            'balance' => (float) $balance,
            'raw_wallet' => data_get($response, 'data.data'),
        ];
    }

    /**
     * Check if the platform wallet has sufficient balance for a currency
     * and dispatch a low balance alert job if it falls below the threshold.
     */
    public function ensureSufficientBalance(string $currency, float $requiredAmount): array
    {
        $response = self::getBalance($currency);

        Web3Logger::log("Currency Info", ['balance' => $response, 'requiredAmount' => $requiredAmount, 'currency' => $currency]);

        if (!data_get($response, 'success', false)) {
            Web3Logger::log(
                "Failed to fetch {$currency} balance: " . json_encode($response)
            );

            return [
                'success' => false,
                'message' => 'Unable to process request. Please try again later.',
                'data' => $response,
                'status_code' => $response['status_code'] ?? 400,
            ];
        }

        $currentBalance = (float) data_get($response, 'balance', 0.00);

        $lowBalanceThreshold = (float) Settings::get(
            'low_balance_threshold',
            10.00
        );

        $insufficientBalance = $currentBalance < $requiredAmount;
        $isLowBalance = $currentBalance < $lowBalanceThreshold;

        if ($insufficientBalance || $isLowBalance) {
            $lockKey = "quidax_low_balance_alert_{$currency}_cooldown";

            $alertAllowed = Cache::add(
                $lockKey,
                now()->toIso8601String(),
                now()->addHours(4)
            );

            if ($alertAllowed) {
                try {
                    SendLowBalanceAlertJob::dispatch($currentBalance, $currency,"quidax");

                    Web3Logger::log(
                        "Low balance alert dispatched for {$currency}. Balance: {$currentBalance}"
                    );
                } catch (\Throwable $e) {
                    Cache::forget($lockKey);

                    Web3Logger::log(
                        'Failed to dispatch low balance alert: ' . $e->getMessage()
                    );
                }
            } else {
                Web3Logger::log(
                    "Low balance alert suppressed by cooldown for {$currency}. Balance: {$currentBalance}"
                );
            }
        }

        if ($insufficientBalance) {
            Web3Logger::log(
                "Master wallet ({$currency}) too low to complete request. Current: {$currentBalance}, Required: {$requiredAmount}"
            );

            return [
                'success' => false,
                'message' => 'This service is temporarily unavailable. Please try again shortly',
                'data' => $response,
                'status_code' => 404,
            ];
        }

        return [
            'success' => true,
            'balance' => $currentBalance,
        ];
    }
}
