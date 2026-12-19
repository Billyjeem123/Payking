<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuidaxExecuteSwapRequest;
use App\Http\Requests\QuidaxSwapRequest;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\Wallet;
use App\Services\QuidaxService;
use App\Services\QuidaxWalletBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class QuidaxSwapController extends Controller
{
    private const SCALE = 18;#  Matches DECIMAL(36, 18) columns
    private const DEFAULT_QUOTE_TTL = 15;

    private QuidaxService $service;

    public function __construct(QuidaxService $service)
    {
        $this->service = $service;
    }

    /**
     * STAGE 1: Fetch a live conversion quote from Quidax.
     */
    public function InitiateSwapTransaction(QuidaxSwapRequest $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();
        $user = Auth::user();
        $validated = $request->validated();

        $fromCurrency = strtolower(trim($validated['from_currency']));
        $toCurrency   = strtolower(trim($validated['to_currency']));
        $fromAmount   = $this->decimal($validated['from_amount']);

       #  1. Block prohibited trading pairs before any API/DB action
        try {
            $this->service->assertSwapAllowed($fromCurrency, $toCurrency);
        } catch (\DomainException $e) {
            return Utility::outputData(false, $e->getMessage(), [], 422);
        }

       #  2. Prevent same-currency swaps
        if ($fromCurrency === $toCurrency) {
            return Utility::outputData(false, 'You cannot swap a currency to itself.', [], 422);
        }

       #  3. Amount validation check
        if (!$fromAmount || bccomp($fromAmount, '0', self::SCALE) <= 0) {
            return Utility::outputData(false, 'Invalid swap amount specified.', [], 422);
        }

       #  4. Preliminary non-locking balance check (Fiat vs Crypto)
        $check = $this->validateSufficientBalance($user->id, $fromCurrency, $fromAmount);
        if ($check !== true) {
            return $check;
        }

       #  5. Check platform NGN master float before hitting Quidax
        if ($liquidityError = $this->validatePlatformLiquidity($fromCurrency, $fromAmount)) {
            return $liquidityError;
        }

        try {
            $quidaxUserId = $user->quidaxAccount->quidax_user_id ?? null;
            if (!$quidaxUserId) {
                return Utility::outputData(false, 'Quidax account mapping not found.', [], 400);
            }

           #  6. Request quotation from Quidax provider
            $response = $this->service->createSwapQuote($quidaxUserId, $fromCurrency, $toCurrency, $fromAmount);
            Web3Logger::log('Create swap quote response', ['message' => $response]);

            if (!$response || !isset($response['success']) || $response['success'] !== true) {
                $error = $this->friendlyQuoteError($response, $fromCurrency);
                return Utility::outputData(false, $error['message'], [], $error['status']);
            }

            $quoteData    = $response['data']['data'] ?? [];
            $quidaxSwapId = $quoteData['id'] ?? null;

            if (!$quidaxSwapId) {
                return Utility::outputData(false, 'Invalid quote payload returned from provider.', [], 400);
            }

           #  7. Dynamic expiry calculation
            $expiresIn = 0;
            if (!empty($quoteData['expires_at'])) {
                $expiresIn = max(0, Carbon::parse($quoteData['expires_at'])->timestamp - now()->timestamp);
            }

            $resolvedFromAmount = $this->decimal($quoteData['from_amount'] ?? $fromAmount) ?? $fromAmount;
            $minCacheTtl = (int) config('swap.quote_cache_ttl', 60);
            $ttl = max($minCacheTtl, $expiresIn + 45);

           #  8. Store quotation verification token in Redis/Cache (retained longer than 15s quote expiry so requote works)
            Cache::put(
                "swap_quote:{$quidaxSwapId}",
                [
                    'user_id'       => $user->id,
                    'from_currency' => $fromCurrency,
                    'to_currency'   => $toCurrency,
                    'from_amount'   => $resolvedFromAmount,
                    'to_amount'     => $quoteData['to_amount'] ?? null,
                    'expires_at'    => $quoteData['expires_at'] ?? null,
                ],
                now()->addSeconds($ttl)
            );

            $clientPayload = [
                'swap_id'         => $quidaxSwapId,
                'from_currency'   => strtoupper($fromCurrency),
                'to_currency'     => strtoupper($toCurrency),
                'from_amount'     => $resolvedFromAmount,
                'to_amount'       => $quoteData['to_amount'] ?? '0',
                'rate'            => $quoteData['quoted_price'] ?? null,
                'quoted_currency' => isset($quoteData['quoted_currency']) ? strtoupper($quoteData['quoted_currency']) : null,
                'expires_in'      => $expiresIn,
            ];

            return Utility::outputData(true, 'Swap quote generated successfully.', $clientPayload, 200);

        } catch (\DomainException $e) {
            return Utility::outputData(false, $e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            Web3Logger::error('[SWAP-QUOTE-EXCEPTION] ' . $e->getMessage());
            return Utility::outputData(false, 'Internal quote configuration failure', [], 500);
        }
    }

    /**
     * Turn raw provider errors into messages that are safe and useful for users.
     */
    private function friendlyQuoteError(?array $response, string $fromCurrency): array
    {
        $raw = strtolower(
            $response['data']['data']['message']
            ?? $response['data']['message']
            ?? $response['message']
            ?? ''
        );

        if (str_contains($raw, 'minimum swap amount')) {
            return [
                'message' => 'The amount you entered is too low to swap. Please increase the amount and try again.',
                'code'    => 'AMOUNT_TOO_LOW',
                'status'  => 422,
            ];
        }

        if (str_contains($raw, 'insufficient balance')) {
            return [
                'message' => 'You do not have enough ' . strtoupper($fromCurrency) . ' to complete this swap.',
                'code'    => 'INSUFFICIENT_BALANCE',
                'status'  => 422,
            ];
        }

        return [
            'message' => 'We could not generate a swap quote right now. Please try again.',
            'code'    => 'QUOTE_FAILED',
            'status'  => 400,
        ];
    }

    /**
     * STAGE 1b: Refresh an expired swap quotation.
     */
    public function requoteSwapTransaction(Request $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();
        $user = Auth::user();

        $validated = $request->validate([
            'swap_id' => ['required', 'string'],
        ]);
        $swapId = $validated['swap_id'];

       #  1. Ownership & existence check
        $cacheKey = "swap_quote:{$swapId}";
        $quote = Cache::get($cacheKey);

        if (!$quote || (int) $quote['user_id'] !== (int) $user->id) {
            return Utility::outputData(false, 'Swap quotation not found. Please start a new swap.', [], 404);
        }

       #  2. Use cached original params
        $fromCurrency = strtolower(trim($quote['from_currency']));
        $toCurrency   = strtolower(trim($quote['to_currency']));
        $fromAmount   = $this->decimal($quote['from_amount']);

        if (!$fromAmount || bccomp($fromAmount, '0', self::SCALE) <= 0) {
            return Utility::outputData(false, 'Invalid swap amount specified.', [], 422);
        }

       #  3. Balance verification
        $check = $this->validateSufficientBalance($user->id, $fromCurrency, $fromAmount);
        if ($check !== true) {
            return $check;
        }

       #  4. Re-validate platform NGN master float on requote
        if ($liquidityError = $this->validatePlatformLiquidity($fromCurrency, $fromAmount)) {
            return $liquidityError;
        }

        try {
            $quidaxUserId = $user->quidaxAccount->quidax_user_id ?? null;
            if (!$quidaxUserId) {
                return Utility::outputData(false, 'Quidax account mapping not found.', [], 400);
            }

            $response = $this->service->reQuoteSwapTransaction($swapId, $fromCurrency, $toCurrency, $fromAmount, $quidaxUserId);
            Web3Logger::log('Requote swap response', ['message' => $response]);

            if (!$response || !isset($response['success']) || $response['success'] !== true) {
                return Utility::outputData(false, $response['message'] ?? 'Failed to refresh quotation', [], 400);
            }

            $quoteData = $response['data']['data'] ?? [];
            $newSwapId = $quoteData['id'] ?? $swapId;

            $expiresIn = 0;
            if (!empty($quoteData['expires_at'])) {
                $expiresIn = max(0, Carbon::parse($quoteData['expires_at'])->timestamp - now()->timestamp);
            }

            $resolvedFromAmount = $this->decimal($quoteData['from_amount'] ?? $fromAmount) ?? $fromAmount;
            $minCacheTtl = (int) config('swap.quote_cache_ttl', 60);
            $ttl = max($minCacheTtl, $expiresIn + 45);

            $updated = [
                'user_id'       => $user->id,
                'from_currency' => $fromCurrency,
                'to_currency'   => $toCurrency,
                'from_amount'   => $resolvedFromAmount,
                'to_amount'     => $quoteData['to_amount'] ?? null,
                'expires_at'    => $quoteData['expires_at'] ?? null,
            ];

            if ($newSwapId !== $swapId) {
                Cache::forget($cacheKey);
            }
            Cache::put("swap_quote:{$newSwapId}", $updated, now()->addSeconds($ttl));

            $clientPayload = [
                'swap_id'         => $newSwapId,
                'from_currency'   => strtoupper($fromCurrency),
                'to_currency'     => strtoupper($toCurrency),
                'from_amount'     => $resolvedFromAmount,
                'to_amount'       => $quoteData['to_amount'] ?? '0',
                'rate'            => $quoteData['quoted_price'] ?? null,
                'quoted_currency' => isset($quoteData['quoted_currency']) ? strtoupper($quoteData['quoted_currency']) : null,
                'expires_in'      => $expiresIn,
            ];

            return Utility::outputData(true, 'Swap quote refreshed successfully.', $clientPayload, 200);

        } catch (\DomainException $e) {
            return Utility::outputData(false, $e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            Web3Logger::error('[SWAP-REQUOTE-EXCEPTION] ' . $e->getMessage());
            return Utility::outputData(false, 'Internal quote configuration failure', [], 500);
        }
    }

    /**
     * STAGE 2: Execute and finalize asset swap balances atomically.
     */
    public function executeSwap(QuidaxExecuteSwapRequest $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();

        $validated = $request->validated();
        $user = Auth::user();
        $swapId = $validated['swap_id'];
        $idempotencyKey = request()->attributes->get('idempotency_key') ?? request()->header('X-Idempotency-Key');

       #  Cache Lock to prevent concurrent execution of the same swap_id
        $lockKey = "execute_swap_lock:{$swapId}";
        $lock = Cache::lock($lockKey, 15);

        if (!$lock->get()) {
            return Utility::outputData(false, 'Swap execution is already in progress. Please wait.', [], 429);
        }

        $providerConfirmed = false;
        $response = null;
        $reference = Utility::txRef('swap');

        try {
           #  STEP 0a: Verify cached quote existence and ownership
            $cacheKey = "swap_quote:{$swapId}";
            $cachedQuote = Cache::get($cacheKey);

            if (!$cachedQuote || (int) ($cachedQuote['user_id'] ?? 0) !== (int) $user->id) {
                return Utility::outputData(
                    false,
                    'Swap quotation expired or not found. Please request a new quote.',
                    [],
                    404
                );
            }

            // Enforce Quidax's 15-second quote execution window (cache is retained longer only for /swap/requote)
            if (!empty($cachedQuote['expires_at']) && now()->isAfter(Carbon::parse($cachedQuote['expires_at']))) {
                return Utility::outputData(
                    false,
                    'Swap quotation expired after 15 seconds. Please refresh the quote and try again.',
                    [],
                    422
                );
            }

            $expectedFromCurrency = strtolower(trim($cachedQuote['from_currency']));
            $expectedToCurrency   = strtolower(trim($cachedQuote['to_currency']));
            $expectedFromAmount   = $this->decimal($cachedQuote['from_amount']);

            if (!$expectedFromAmount || bccomp($expectedFromAmount, '0', self::SCALE) <= 0) {
                return Utility::outputData(false, 'Invalid cached swap amount.', [], 422);
            }

           #  Re-verify trading pair & platform NGN liquidity right before execution
            try {
                $this->service->assertSwapAllowed($expectedFromCurrency, $expectedToCurrency);
            } catch (\DomainException $e) {
                return Utility::outputData(false, $e->getMessage(), [], 422);
            }

            if ($liquidityError = $this->validatePlatformLiquidity($expectedFromCurrency, $expectedFromAmount)) {
                return $liquidityError;
            }

            $quidaxUserId = $user->quidaxAccount->quidax_user_id ?? null;
            if (!$quidaxUserId) {
                return Utility::outputData(false, 'Quidax account mapping not found.', [], 400);
            }

           #  STEP 0b: Reserve source balance & create PENDING ledger rows BEFORE calling Quidax confirmSwap
            $reservation = DB::transaction(function () use (
                $user, $swapId, $reference, $expectedFromCurrency, $expectedToCurrency, $expectedFromAmount, $idempotencyKey
            ) {
                $existingTx = QuidaxTransaction::where('type', 'swap')
                    ->where('quidax_transaction_id', $swapId)
                    ->lockForUpdate()
                    ->first();

                if ($existingTx) {
                    return [
                        'success' => false,
                        'message' => 'This swap transaction has already been processed.',
                        'code'    => 400,
                    ];
                }

                $sourceResolved      = $this->resolveAndLockWallet($user->id, $expectedFromCurrency);
                $sourceWallet        = $sourceResolved['wallet'];
                $sourceBalanceBefore = $this->decimal($sourceWallet?->amount ?? '0');

                if (!$sourceWallet || bccomp($sourceBalanceBefore, $expectedFromAmount, self::SCALE) < 0) {
                    return [
                        'success' => false,
                        'message' => 'Insufficient local balances found during execution checks.',
                        'code'    => 422,
                    ];
                }

                $sourceBalanceAfter = bcsub($sourceBalanceBefore, $expectedFromAmount, self::SCALE);
                $sourceWallet->forceFill(['amount' => $sourceBalanceAfter])->save();

                $fromAsset = Utility::getCryptoIcon($expectedFromCurrency);

                $debitLog = TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => $sourceWallet instanceof Wallet ? $sourceWallet->id : null,
                    'type'                  => 'debit',
                    'category'              => 'crypto_swap',
                    'amount'                => $expectedFromAmount,
                    'amount_before'         => $sourceBalanceBefore,
                    'amount_after'          => $sourceBalanceAfter,
                    'transaction_reference' => $reference,
                    'service_type'          => $sourceResolved['service_type'],
                    'status'                => 'pending',
                    'provider'              => 'quidax',
                    'channel'               => 'Internal',
                    'image'                 => $fromAsset,
                    'currency'              => strtoupper($expectedFromCurrency),
                    'description'           => 'Swap ' . strtoupper($expectedFromCurrency) . ' to ' . strtoupper($expectedToCurrency),
                    'idempotency_key'       => $idempotencyKey ? "{$idempotencyKey}_debit" : null,
                ]);

                $quidaxTx = QuidaxTransaction::create([
                    'transaction_log_id'    => $debitLog->id,
                    'reference'             => $reference,
                    'quidax_transaction_id' => $swapId,
                    'type'                  => 'swap',
                    'amount'                => $expectedFromAmount,
                    'currency'              => $expectedFromCurrency,
                    'network'               => 'internal',
                    'status'                => 'pending',
                    'from_currency'         => $expectedFromCurrency,
                    'to_currency'           => $expectedToCurrency,
                ]);

                return [
                    'success'   => true,
                    'debit_log' => $debitLog,
                    'quidax_tx' => $quidaxTx,
                ];
            }, 3);

            if (!($reservation['success'] ?? false)) {
                return Utility::outputData(false, $reservation['message'], [], $reservation['code'] ?? 422);
            }

            /** @var TransactionLog $debitLog */
            $debitLog = $reservation['debit_log'];
            /** @var QuidaxTransaction $quidaxTx */
            $quidaxTx = $reservation['quidax_tx'];

           #  STEP 1: Execute Provider API confirmation OUTSIDE DB transaction (using getUserPath for NGN -> 'me')
            Web3Logger::log('Confirming swap quotation with provider', ['swap_id' => $swapId]);

            $response = $this->service->confirmSwap($swapId, $quidaxUserId, $expectedFromCurrency);
            Web3Logger::log('Swap provider response received', ['swap_id' => $swapId, 'success' => $response['success'] ?? null]);

            $quidaxPayload = $response['data'] ?? [];
            if (!$response || ($quidaxPayload['status'] ?? null) !== 'success') {
                $providerStatusCode  = (int) ($response['status_code'] ?? 0);
                $isDefiniteRejection = is_array($response) && $providerStatusCode >= 400 && $providerStatusCode < 500;

                if ($isDefiniteRejection) {
                    // Synchronously rejected before execution: refund reserved source balance atomically
                    DB::transaction(function () use ($user, $expectedFromCurrency, $expectedFromAmount, $debitLog, $quidaxTx, $response) {
                        $lockedLog = TransactionLog::where('id', $debitLog->id)->lockForUpdate()->first();
                        if ($lockedLog && in_array($lockedLog->status, ['pending', 'processing'], true)) {
                            $sourceResolved = $this->resolveAndLockWallet($user->id, $expectedFromCurrency);
                            $sourceWallet   = $sourceResolved['wallet'];
                            $current        = $this->decimal($sourceWallet->amount) ?? '0.000000000000000000';
                            $restored       = bcadd($current, $expectedFromAmount, self::SCALE);
                            $sourceWallet->forceFill(['amount' => $restored])->save();

                            $lockedLog->update([
                                'status'            => 'failed',
                                'amount_after'      => $restored,
                                'provider_response' => $response,
                            ]);
                            $quidaxTx->update(['status' => 'failed', 'payload' => $response, 'provider_response' => $response]);
                        }
                    }, 3);

                    return Utility::outputData(
                        false,
                        $quidaxPayload['message'] ?? 'Swap confirmation window elapsed. Please re-quote.',
                        [],
                        400
                    );
                }

                // Timeout / 5xx / ambiguous response: NEVER auto-refund (provider may have executed the swap)
                Web3Logger::error('[SWAP-RECONCILE-AMBIGUOUS-TIMEOUT] Ambiguous confirmSwap response; keeping processing without refund.', [
                    'swap_id'     => $swapId,
                    'reference'   => $reference,
                    'status_code' => $providerStatusCode,
                ]);

                DB::transaction(function () use ($debitLog, $quidaxTx, $response) {
                    $debitLog->update(['status' => 'processing', 'provider_response' => $response]);
                    $quidaxTx->update(['status' => 'processing', 'payload' => $response, 'provider_response' => $response]);
                }, 3);

                return Utility::outputData(true, 'Swap is being processed and awaiting provider confirmation.', [
                    'reference'    => $reference,
                    'status'       => 'processing',
                    'swapped_from' => $this->formatDisplayAmount($expectedFromAmount) . ' ' . strtoupper($expectedFromCurrency),
                    'received_to'  => $this->formatDisplayAmount((string) ($cachedQuote['to_amount'] ?? '0')) . ' ' . strtoupper($expectedToCurrency),
                ], 200);
            }

            $providerConfirmed = true;
            Cache::forget($cacheKey);

            $swapData       = $quidaxPayload['data'] ?? [];
            $fromCurrency   = strtolower(trim($swapData['from_currency'] ?? $expectedFromCurrency));
            $toCurrency     = strtolower(trim($swapData['to_currency'] ?? $expectedToCurrency));
            $fromAmount     = $this->decimal($swapData['from_amount'] ?? $expectedFromAmount);
            $providerStatus = strtolower((string) ($swapData['status'] ?? 'initiated'));
            $rawToAmount    = $swapData['received_amount']
                ?? ($providerStatus !== 'completed'
                    ? ($swapData['swap_quotation']['to_amount'] ?? ($cachedQuote['to_amount'] ?? null))
                    : null);
            $toAmount       = $this->decimal($rawToAmount);
            $quidaxTxId     = (string) ($swapData['id'] ?? $swapId);

            if (
                !$fromAmount || !$toAmount
                || bccomp($fromAmount, '0', self::SCALE) <= 0
                || bccomp($toAmount, '0', self::SCALE) <= 0
                || $fromCurrency !== $expectedFromCurrency
                || $toCurrency !== $expectedToCurrency
            ) {
                Web3Logger::error('[QUIDAX-SWAP-MISMATCH] Provider confirmed payload did not match quote', [
                    'swap_id'   => $swapId,
                    'reference' => $reference,
                    'expected'  => $cachedQuote,
                    'actual'    => $swapData,
                ]);

                return Utility::outputData(false, 'Malformed financial values returned from provider.', [], 400);
            }

           #  STEP 2: Finalize or mark processing under row lock (webhook-safe, no double-credit)
            $result = DB::transaction(function () use (
                $user, $debitLog, $quidaxTx, $quidaxTxId, $reference, $fromCurrency, $toCurrency,
                $fromAmount, $toAmount, $idempotencyKey, $response, $providerStatus
            ) {
                $lockedTx  = QuidaxTransaction::where('id', $quidaxTx->id)->lockForUpdate()->first();
                $lockedLog = TransactionLog::where('id', $debitLog->id)->lockForUpdate()->first();

                // Always persist the provider's swap transaction ID so webhooks can match it
                $lockedTx->update([
                    'quidax_transaction_id' => $quidaxTxId,
                    'payload'               => $response,
                    'provider_response'     => $response,
                ]);

                // If webhook already finalized this swap while we waited, return cleanly without double-crediting
                if ($lockedLog->status === 'successful') {
                    return [
                        'success' => true,
                        'message' => 'Asset exchange executed successfully.',
                        'data'    => [
                            'reference'    => $reference,
                            'status'       => 'successful',
                            'swapped_from' => $this->formatDisplayAmount($fromAmount) . ' ' . strtoupper($fromCurrency),
                            'received_to'  => $this->formatDisplayAmount($toAmount) . ' ' . strtoupper($toCurrency),
                        ],
                    ];
                }

                // If provider already completed synchronously, settle destination once under lock;
                // otherwise mark 'processing' and let swap_transaction.completed/failed webhook finalize.
                if ($providerStatus === 'completed') {
                    $destResolved      = $this->resolveAndLockWallet($user->id, $toCurrency);
                    $destWallet        = $destResolved['wallet'];
                    $destBalanceBefore = $this->decimal($destWallet?->amount ?? '0');
                    $destBalanceAfter  = bcadd($destBalanceBefore, $toAmount, self::SCALE);
                    $destWallet->forceFill(['amount' => $destBalanceAfter])->save();

                    $lockedLog->update([
                        'status'            => 'successful',
                        'provider_response' => $response,
                    ]);
                    $lockedTx->update(['status' => 'successful']);

                    $toAsset = Utility::getCryptoIcon($toCurrency);

                    TransactionLog::create([
                        'user_id'               => $user->id,
                        'wallet_id'             => $destWallet instanceof Wallet ? $destWallet->id : null,
                        'type'                  => 'credit',
                        'category'              => 'crypto_swap_credit',
                        'amount'                => $toAmount,
                        'amount_before'         => $destBalanceBefore,
                        'amount_after'          => $destBalanceAfter,
                        'transaction_reference' => Utility::txRef('crypto_swap_in', 'quidax'),
                        'service_type'          => $destResolved['service_type'],
                        'status'                => 'successful',
                        'provider'              => 'quidax',
                        'channel'               => 'Internal',
                        'image'                 => $toAsset,
                        'currency'              => strtoupper($toCurrency),
                        'description'           => 'Swap ' . strtoupper($fromCurrency) . ' to ' . strtoupper($toCurrency),
                        'idempotency_key'       => $idempotencyKey ? "{$idempotencyKey}_credit" : null,
                        'provider_response'     => $response,
                    ]);

                    return [
                        'success' => true,
                        'message' => 'Asset exchange executed successfully.',
                        'data'    => [
                            'reference'    => $reference,
                            'status'       => 'successful',
                            'swapped_from' => $this->formatDisplayAmount($fromAmount) . ' ' . strtoupper($fromCurrency),
                            'received_to'  => $this->formatDisplayAmount($toAmount) . ' ' . strtoupper($toCurrency),
                        ],
                        'notify_push' => true,
                    ];
                }

                $lockedLog->update([
                    'status'            => 'processing',
                    'provider_response' => $response,
                ]);
                $lockedTx->update(['status' => 'processing']);

                return [
                    'success' => true,
                    'message' => 'Asset exchange initiated and awaiting confirmation.',
                    'data'    => [
                        'reference'    => $reference,
                        'status'       => 'processing',
                        'swapped_from' => $this->formatDisplayAmount($fromAmount) . ' ' . strtoupper($fromCurrency),
                        'received_to'  => $this->formatDisplayAmount($toAmount) . ' ' . strtoupper($toCurrency),
                    ],
                ];
            }, 3);

            if (!$result['success']) {
               #  Provider already executed the swap, but local ledger settlement failed
                Web3Logger::error('[QUIDAX-SWAP-RECONCILE-REQUIRED] Provider confirmed swap but local settlement rejected', [
                    'user_id'   => $user->id,
                    'swap_id'   => $swapId,
                    'reference' => $reference,
                    'reason'    => $result['message'],
                    'response'  => $response,
                ]);

                return Utility::outputData(false, $result['message'], [], $result['code'] ?? 400);
            }

            if (!empty($result['notify_push'])) {
                try {
                    $cleanFrom = $this->formatDisplayAmount((string) $fromAmount);
                    $cleanTo   = $this->formatDisplayAmount((string) $toAmount);
                    event(new \App\Events\PushNotificationEvent(
                        $user,
                        'Swap Successful',
                        "Swapped {$cleanFrom} " . strtoupper($fromCurrency) . " to {$cleanTo} " . strtoupper($toCurrency) . '.',
                        ['category' => 'transaction', 'reference' => $reference, 'type' => 'crypto_swap']
                    ));
                } catch (\Throwable $e) {
                    Web3Logger::error('Swap push notification failed: ' . $e->getMessage());
                }
            }

            return Utility::outputData(true, $result['message'], $result['data'], 200);

        } catch (\Throwable $e) {
            Web3Logger::error(
                $providerConfirmed
                    ? '[QUIDAX-SWAP-CRITICAL-RECONCILE] Provider confirmed swap before local DB exception'
                    : '[QUIDAX-SWAP-FATAL] Execution crash',
                [
                    'error'              => $e->getMessage(),
                    'user_id'            => $user->id ?? null,
                    'swap_id'            => $swapId ?? null,
                    'reference'          => $reference,
                    'provider_confirmed' => $providerConfirmed,
                    'provider_response'  => $providerConfirmed ? $response : null,
                ]
            );

            return Utility::outputData(false, 'Internal wallet processing engine failed, please try again later', [], 400);
        } finally {
            $lock->release();
        }
    }

    /**
     * Non-locking preliminary balance check for quotation generation.
     */
    private function validateSufficientBalance(int $userId, string $fromCurrency, string $amount)
    {
        $currency = strtolower(trim($fromCurrency));

        $wallet = $currency === 'ngn'
            ? Wallet::where('user_id', $userId)->where(DB::raw('LOWER(currency)'), 'ngn')->first()
            : QuidaxWallet::where('user_id', $userId)->where('currency', $currency)->first();

        $currentBalance = $this->decimal($wallet?->amount ?? '0');

        if (!$wallet || bccomp($currentBalance, $amount, self::SCALE) < 0) {
            return Utility::outputData(
                false,
                'You do not have enough funds to perform this transaction',
                [],
                422
            );
        }

        return true;
    }

    /**
     * Strict decimal-string parser for arbitrary-precision arithmetic.
     */
    private function decimal(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_float($v)) {
            $v = number_format($v, self::SCALE, '.', '');
        }
        if (!is_string($v) && !is_int($v)) {
            return null;
        }
        $v = (string) $v;

        return preg_match('/^\d+(\.\d{1,18})?$/', $v) ? bcadd($v, '0', self::SCALE) : null;
    }

    /**
     * Format a decimal string cleanly without unnecessary trailing zeros (e.g. 150000.000000000000000000 -> 150000).
     */
    private function formatDisplayAmount(string $amount): string
    {
        if (!str_contains($amount, '.')) {
            return $amount;
        }

        $trimmed = rtrim(rtrim($amount, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    /**
     * Dynamically retrieve and lock the target wallet instance (Fiat vs Crypto).
     *
     * @param int $userId
     * @param string $currency
     * @return array{wallet: \Illuminate\Database\Eloquent\Model, service_type: string}
     */
    private function resolveAndLockWallet(int $userId, string $currency): array
    {
        $currency = strtolower(trim($currency));

        if ($currency === 'ngn') {
            $wallet = Wallet::where('user_id', $userId)
                ->where(DB::raw('LOWER(currency)'), 'ngn')
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                throw new \Exception("Platform NGN wallet record missing for user {$userId}.");
            }

            return [
                'wallet'       => $wallet,
                'service_type' => 'fiat_wallet',
            ];
        }

        $wallet = QuidaxWallet::firstOrCreate(
            [
                'user_id'  => $userId,
                'currency' => $currency,
            ],
            [
                'amount'        => '0.000000000000000000',
                'locked_amount' => '0.000000000000000000',
                'status'        => 'active',
            ]
        );

        $lockedWallet = QuidaxWallet::where('id', $wallet->id)
            ->where('currency', $currency)
            ->lockForUpdate()
            ->first();

        return [
            'wallet'       => $lockedWallet,
            'service_type' => 'crypto_wallet',
        ];
    }

    /**
     * Validate platform NGN liquidity for fiat-to-crypto swap requests.
     */
    protected function validatePlatformLiquidity(string $fromCurrency, string $fromAmount): ?JsonResponse
    {
        $currency = strtolower(trim($fromCurrency));

       #  Only validate platform master float when swapping from NGN
        if ($currency !== 'ngn') {
            return null;
        }

        $normalizedAmount = $this->decimal($fromAmount);
        if (!$normalizedAmount || bccomp($normalizedAmount, '0', self::SCALE) <= 0) {
            return Utility::outputData(false, 'Invalid swap amount specified.', [], 422);
        }

        $balanceCheck = app(QuidaxWalletBalanceService::class)->ensureSufficientBalance(
            'ngn',
            $normalizedAmount
        );

        if (!data_get($balanceCheck, 'success')) {
            return Utility::outputData(
                false,
                'This service is temporarily unavailable. Please try again shortly',
                [],
                422
            );
        }

        return null;
    }
}
