<?php


namespace App\Helpers;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class WalletLocking
{
    /**
     * Executes a wallet operation safely within a distributed lock.
     *
     * @throws Throwable
     */
    public static function executeWithWalletLock(callable $callback, string $operationType, ?string $correlationId): array
    {
        $user = Auth::user();
        if (!$user) {
            return [
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => [],
                'code' => 401,
            ];
        }

       #  1. Rate Limiting (5 ops per minute)
        $rateLimitKey = "wallet_op_{$user->id}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            FraudLogger::log("[{$operationType}] Rate limit exceeded for user {$user->id}", [
                'correlation_id' => $correlationId,
                'retry_after' => $seconds,
            ]);

            return [
                'success' => false,
                'message' => "Too many requests. Please wait {$seconds} seconds before retrying.",
                'data' => [],
                'code' => 429,
            ];
        }

       #  2. Redis Distributed Lock Key
        $lockKey = "wallet_lock_{$user->id}";
        $lock = Cache::lock($lockKey, 15);

        $acquired = false;

        try {
            $acquired = $lock->block(3);

            RateLimiter::hit($rateLimitKey, 60);

            FraudLogger::log("[{$operationType}] Lock acquired for user {$user->id}", [
                'correlation_id' => $correlationId,
            ]);

            return $callback();

        } catch (LockTimeoutException $e) {
            FraudLogger::log("[{$operationType}] Lock timeout for user {$user->id}", [
                'correlation_id' => $correlationId,
            ]);

            throw new HttpException(429, 'Wallet is busy processing another operation. Please try again shortly.');

        } catch (Throwable $e) {
            FraudLogger::error("[{$operationType}] Operation failed for user {$user->id}", [
                'error' => $e->getMessage(),
                'correlation_id' => $correlationId,
            ]);

            throw $e;

        } finally {
            if ($acquired && method_exists($lock, 'release')) {
                try {
                    $lock->release();
                } catch (Throwable $releaseEx) {
                    FraudLogger::error("[{$operationType}] Failed to release lock for user {$user->id}", [
                        'error' => $releaseEx->getMessage(),
                        'correlation_id' => $correlationId,
                    ]);
                }
            }
        }
    }
}
