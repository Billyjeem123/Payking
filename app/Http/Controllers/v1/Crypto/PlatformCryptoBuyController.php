<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformCryptoBuyRequest;
use App\Models\CryptoProvider;
use App\Models\CryptoTransaction;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use App\Services\QuidaxPlatformWithdrawalService;
use App\Services\QuidaxService;
use App\Services\QuidaxWalletBalanceService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;


class PlatformCryptoBuyController extends Controller
{
    private const SCALE = 8;
    private QuidaxService $service;
    private QuidaxPlatformWithdrawalService $withdrawalService;

    public function __construct(QuidaxService $service, QuidaxPlatformWithdrawalService $withdrawalService)
    {
        $this->service = $service;
        $this->withdrawalService = $withdrawalService;
    }

    public function processTransfer(PlatformCryptoBuyRequest $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();

        $validated = $request->validated();
        $result = $this->processBuyTransaction($validated);

        if ($result['success'] ?? false) {
            return response()->json([
                'success' => true,
                'message' => 'Transfer initiated successfully',
                'data'    => $result['data'] ?? null,
            ], 200);
        }

        return response()->json($result, $result['code'] ?? 400);
    }

    public function processBuyTransaction(array $data): array
    {
        $user           = Auth::user();
        $idempotencyKey = request()->attributes->get('idempotency_key');

        // 1. Check Idempotency First
        $authCheck = $this->verifyTransactionAuthenticity($user, $data, $idempotencyKey);
        if ($authCheck) {
            return $authCheck;
        }

        // 2. Verify Server-Side Quote Binding (Never trust client-supplied prices or amounts)
        $targetCryptoAsset   = strtolower((string) ($data['service_id'] ?? ''));
        $fiatCurrencyType    = strtoupper((string) ($data['currency'] ?? 'NGN'));
        $quoteReferenceToken = (string) ($data['swap_id'] ?? '');
        $quoteCacheKey       = "platform_trade_quote:{$user->id}:{$quoteReferenceToken}";
        $storedQuote         = $quoteReferenceToken !== '' ? Cache::get($quoteCacheKey) : null;

        if (
            !$storedQuote
            || ($storedQuote['trade_type'] ?? null) !== 'BUY_CRYPTO'
            || strtolower((string) ($storedQuote['service_id'] ?? '')) !== $targetCryptoAsset
        ) {
            return [
                'success' => false,
                'message' => 'Quote has expired or is invalid. Please refresh your price preview and try again.',
                'code'    => 422,
            ];
        }

        $clientPaysFiat     = $this->decimal($data['user_pays_fiat_total'] ?? null);
        $clientCryptoAmount = $this->decimal($data['total_crypto_user_receives'] ?? null);

        $userPaysFiatTotal   = $this->decimal($storedQuote['user_pays_fiat_total'] ?? null);
        $netFiatToPurchase   = $this->decimal($storedQuote['net_fiat_sent_to_quidax'] ?? null);
        $platformProfitFiat  = $this->decimal($storedQuote['your_platform_profit_fiat'] ?? '0') ?? '0.00000000';
        $cryptoToDeliver     = $this->decimal($storedQuote['total_crypto_user_receives'] ?? null);
        $networkGasFeeFiat   = $this->decimal($storedQuote['network_gas_fee_fiat'] ?? '0') ?? '0.00000000';
        $networkGasFeeCrypto = $this->decimal($storedQuote['network_gas_fee_crypto'] ?? '0') ?? '0.00000000';

        if (
            !$userPaysFiatTotal || !$cryptoToDeliver
            || bccomp($userPaysFiatTotal, '0', self::SCALE) <= 0
            || bccomp($cryptoToDeliver, '0', self::SCALE) <= 0
        ) {
            return ['success' => false, 'message' => 'Invalid monetary payload values supplied.', 'code' => 422];
        }

        if (
            !$clientPaysFiat || !$clientCryptoAmount
            || bccomp($clientPaysFiat, $userPaysFiatTotal, 2) !== 0
            || bccomp($clientCryptoAmount, $cryptoToDeliver, self::SCALE) !== 0
        ) {
            Web3Logger::error('[SECURITY] Platform buy quote tampering detected.', [
                'user_id' => $user->id,
                'swap_id' => $quoteReferenceToken,
            ]);

            return [
                'success' => false,
                'message' => 'Submitted purchase amounts do not match the active quote. Please refresh and try again.',
                'code'    => 422,
            ];
        }

        // user_pays_fiat_total already includes platform fee + network gas fee (do NOT double-charge gas).
        $actualDebitTotal = $userPaysFiatTotal;

        // Enforce account tier & daily transaction limits BEFORE claiming single-use quote
        $limitCheck = TransactionLog::checkLimits($user, (float) $actualDebitTotal);
        if (isset($limitCheck['status']) && $limitCheck['status'] === false) {
            return [
                'success' => false,
                'message' => $limitCheck['message'] ?? 'Transaction exceeds your account tier limit.',
                'code'    => 422,
            ];
        }

        $getPlatformBalance = app(QuidaxWalletBalanceService::class)->ensureSufficientBalance($targetCryptoAsset, (float) $cryptoToDeliver);
        // If balance is insufficient or API call failed
        if (!data_get($getPlatformBalance, 'success')) {
            return [
                'success' => false,
                'message' => data_get($getPlatformBalance, 'message', 'Service unavailable. Please try again later.'),
                'code'    => 422,
            ];
        }

        // Atomically claim this single-use quote to prevent concurrent replay across different Idempotency-Keys
        $quoteUsedKey = "platform_trade_quote_used:{$user->id}:{$quoteReferenceToken}";
        if (!Cache::add($quoteUsedKey, true, now()->addMinutes(5))) {
            return [
                'success' => false,
                'message' => 'This quote has already been used. Please request a fresh price preview.',
                'code'    => 422,
            ];
        }

        $reference = Utility::txRef("crypto");

        // 3. Redis Distributed Lock to prevent duplicate fast-clicks
        $lockKey = $idempotencyKey ? "crypto_buy_lock:{$idempotencyKey}" : "crypto_buy_lock_user:{$user->id}:{$targetCryptoAsset}";
        $lock    = Cache::lock($lockKey, 15);

        if (!$lock->get()) {
            return ['success' => false, 'message' => "Transaction processing in progress. Please wait.", 'code' => 429];
        }

        try {
            // 4. STEP A: Reserve Local Fiat Funds (Fast, Local DB Transaction)
            $reservation = DB::transaction(function () use (
                $user, $reference, $idempotencyKey, $targetCryptoAsset,
                $userPaysFiatTotal, $netFiatToPurchase, $platformProfitFiat,
                $cryptoToDeliver, $fiatCurrencyType, $quoteReferenceToken,
                $networkGasFeeFiat, $networkGasFeeCrypto, $actualDebitTotal, $data
            ) {
                $wallet = Wallet::where('user_id', $user->id)
                    ->where('currency', $fiatCurrencyType)
                    ->lockForUpdate()
                    ->first();

                $currentFiatBalance = $this->decimal($wallet?->amount ?? '0');

                if (!$wallet || bccomp($currentFiatBalance, $actualDebitTotal, self::SCALE) < 0) {
                    return [
                        'success' => false,
                        'message' => "Insufficient wallet balance to cover purchase and network gas fees.",
                        'code'    => 422,
                    ];
                }

                $paymentAddress = $user->quidaxPaymentAddressByCurrency($targetCryptoAsset);
                if (!$paymentAddress || empty($paymentAddress->address)) {
                    return [
                        'success' => false,
                        'message' => 'Please generate a ' . strtoupper($targetCryptoAsset) . ' deposit wallet address before purchasing.',
                        'code'    => 422,
                    ];
                }

                // Debit NGN balance immediately in local database
                $newFiatBalance = bcsub($currentFiatBalance, $actualDebitTotal, self::SCALE);
                $wallet->forceFill(['amount' => $newFiatBalance])->save();

                $transaction = TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => $wallet->id,
                    'type'                  => 'debit',
                    'category'              => 'crypto_purchase',
                    'image'                 => $paymentAddress->img ?: Utility::getCryptoIcon($targetCryptoAsset),
                    'charges'               => bcadd($platformProfitFiat, $networkGasFeeFiat, self::SCALE),
                    'amount'                => $actualDebitTotal,
                    'amount_before'         => $currentFiatBalance,
                    'amount_after'          => $newFiatBalance,
                    'transaction_reference' => $reference,
                    'service_type'          => 'crypto_purchase',
                    'status'                => 'pending',
                    'provider'              => 'quidax',
                    'payload'               => $data,
                    'channel'               => 'Internal Wallet',
                    'currency'              => $fiatCurrencyType,
                    'network'               => $paymentAddress->network ?? 'Internal',
//                    'description'           => "Crypto purchase",
                    'description' => strtoupper($targetCryptoAsset) . ' Purchase',
                    'idempotency_key'       => $idempotencyKey,
                ]);

                $quidaxTx = QuidaxTransaction::create([
                    'transaction_log_id'  => $transaction->id,
                    'reference'           => $reference,
                    'type'                => 'buy',
                    'amount'              => $actualDebitTotal,
                    'currency'            => strtolower($targetCryptoAsset),
                    'network'             => strtolower($paymentAddress->network ?? 'default'),
                    'destination_address' => $paymentAddress->address,
                    'status'              => 'pending',
                    'narration'           => $data['narration'] ?? "Automated Purchase Settlement Token: " . $quoteReferenceToken,
                ]);

                $rateAtTime = bccomp($cryptoToDeliver, '0', self::SCALE) > 0
                    ? bcdiv($netFiatToPurchase, $cryptoToDeliver, self::SCALE)
                    : '0.00000000';

                $cryptoTx = CryptoTransaction::create([
                    'user_id'               => $user->id,
                    'quidax_transaction_id' => $quidaxTx->id,
                    'service_id'            => $targetCryptoAsset,
                    'crypto_amount'         => $cryptoToDeliver,
                    'rate_at_time'          => $rateAtTime,
                    'total_naira'           => $userPaysFiatTotal,
                    'fee_charged'           => $platformProfitFiat,
                    'type'                  => 'buy',
                    'status'                => 'pending',
                    'pricing_metadata'      => json_encode([
                        'target_crypto_asset'     => $targetCryptoAsset,
                        'user_pays_fiat_total'    => $userPaysFiatTotal,
                        'net_fiat_sent_to_quidax' => $netFiatToPurchase,
                        'platform_profit_fiat'    => $platformProfitFiat,
                        'crypto_to_deliver'       => $cryptoToDeliver,
                        'fiat_currency_type'      => $fiatCurrencyType,
                        'quote_reference_token'   => $quoteReferenceToken,
                        'network_gas_fee_fiat'    => $networkGasFeeFiat,
                        'network_gas_fee_crypto'  => $networkGasFeeCrypto,
                    ]),
                ]);

                return [
                    'success'        => true,
                    'transaction'    => $transaction,
                    'quidax_tx'      => $quidaxTx,
                    'crypto_tx'      => $cryptoTx,
                    'payment_address'=> $paymentAddress,
                ];
            }, 3);

            if (!($reservation['success'] ?? false)) {
                Cache::forget($quoteUsedKey);
                return $reservation;
            }

            // Consume single-use quote after local reservation succeeds
            Cache::forget($quoteCacheKey);

            /** @var TransactionLog $transaction */
            $transaction    = $reservation['transaction'];
            /** @var QuidaxTransaction $quidaxTx */
            $quidaxTx       = $reservation['quidax_tx'];
            /** @var CryptoTransaction $cryptoTx */
            $cryptoTx       = $reservation['crypto_tx'];
            $paymentAddress = $reservation['payment_address'];

            // 5. STEP B: Execute Network Call OUTSIDE the Database Transaction
            $cleanCryptoAmount = number_format((float) $cryptoToDeliver, 8, '.', '');
            $transferParams    = [
                'currency'         => $targetCryptoAsset,
                'amount'           => $cleanCryptoAmount,
                'fund_uid'         => $paymentAddress->address,
                'transaction_note' => $data['narration'] ?? 'Platform Purchase Settlement',
                'reference'        => $reference,
                'network'          => strtolower($paymentAddress->network),
            ];

            $response = $this->withdrawalService->executeTransfer($transferParams);
            Web3Logger::log("Quidax Buy Response", ['data' => $response]);

            // 6. STEP C1: Handle Provider Failure
            // Only refund immediately on deterministic 4xx provider rejections.
            // On timeouts / 5xx / ambiguous responses, NEVER auto-refund (provider may have accepted);
            // leave in 'processing' so webhooks or reconciliation settle safely.
            if (!$response || (isset($response['success']) && $response['success'] === false)) {
                $errorData           = $response ?? ['message' => 'No active delivery confirmation fetched from crypto cluster nodes.'];
                $providerStatusCode  = (int) ($response['status_code'] ?? 0);
                $isDefiniteRejection = is_array($response) && $providerStatusCode >= 400 && $providerStatusCode < 500;

                if ($isDefiniteRejection) {
                    DB::transaction(function () use ($user, $fiatCurrencyType, $actualDebitTotal, $transaction, $quidaxTx, $cryptoTx, $errorData) {
                        $lockedTx = TransactionLog::where('id', $transaction->id)->lockForUpdate()->first();
                        if ($lockedTx && in_array($lockedTx->status, ['pending', 'processing'], true)) {
                            $wallet = Wallet::where('user_id', $user->id)
                                ->where('currency', $fiatCurrencyType)
                                ->lockForUpdate()
                                ->first();

                            if ($wallet) {
                                $current = $this->decimal($wallet->amount) ?? '0.00000000';
                                $wallet->forceFill(['amount' => bcadd($current, $actualDebitTotal, self::SCALE)])->save();
                            }

                            $lockedTx->update(['status' => 'failed', 'provider_response' => $errorData]);
                            $quidaxTx->update(['status' => 'failed', 'payload' => $errorData]);
                            $cryptoTx->update(['status' => 'failed']);
                        }
                    });

                    $userFacingMessage = $this->service->cleanQuidaxErrorMessage($errorData);

                    return [
                        'success' => false,
                        'message' => $userFacingMessage,
                        'data'    => [],
                        'code'    => 400,
                    ];
                }

                Web3Logger::error('[BUY-RECONCILE-AMBIGUOUS-TIMEOUT] Ambiguous provider response; keeping processing without refund.', [
                    'reference'   => $reference,
                    'status_code' => $providerStatusCode,
                ]);

                DB::transaction(function () use ($transaction, $quidaxTx, $cryptoTx, $errorData) {
                    $transaction->update(['status' => 'processing', 'provider_response' => $errorData]);
                    $quidaxTx->update(['status' => 'processing', 'payload' => $errorData, 'provider_response' => $errorData]);
                    $cryptoTx->update(['status' => 'processing']);
                });

                return [
                    'success' => true,
                    'message' => 'Crypto purchase is being processed and awaiting provider confirmation.',
                    'data'    => [
                        'reference'           => $reference,
                        'status'              => 'processing',
                        'amount_debited'      => number_format((float) $actualDebitTotal, 2) . ' ' . $fiatCurrencyType,
                        'crypto_credited'     => number_format((float) $cryptoToDeliver, 8) . ' ' . strtoupper($targetCryptoAsset),
                        'destination_address' => $paymentAddress->address,
                    ],
                ];
            }

            // 7. STEP C2: Finalize Ledger State Atomically
            $quidaxWithdrawalId = $response['data']['id'] ?? null;

            DB::transaction(function () use ($transaction, $quidaxTx, $cryptoTx, $response, $quidaxWithdrawalId) {
                $transaction->update([
                    'status'            => 'processing',
                    'provider_response' => $response,
                ]);

                $quidaxTx->update([
                    'status'                => 'processing',
                    'quidax_transaction_id' => $quidaxWithdrawalId,
                    'payload'               => $response,
                    'provider_response'     => $response,
                ]);

                $cryptoTx->update(['status' => 'processing']);
            });

            return [
                'success' => true,
                'message' => 'Crypto purchase executed successfully',
                'data'    => [
                    'reference'            => $reference,
                    'amount_debited'       => number_format((float) $actualDebitTotal, 2) . " " . $fiatCurrencyType,
                    'crypto_credited'      => number_format((float) $cryptoToDeliver, 8) . " " . strtoupper($targetCryptoAsset),
                    'destination_address'  => $paymentAddress->address,
                    'quidax_withdrawal_id' => $quidaxWithdrawalId,
                ],
            ];

        } catch (Throwable $e) {
            Web3Logger::error('[PLATFORM-PURCHASE-TRANSFER-EXCEPTION] Fatal transaction dropout: ' . $e->getMessage(), [
                'reference' => $reference,
                'user_id'   => $user->id,
            ]);

            return [
                'success' => false,
                'message' => 'An internal transaction runtime exception occurred.',
                'data'    => [],
                'code'    => 500,
            ];
        } finally {
            $lock->release();
        }
    }

    protected function verifyTransactionAuthenticity(User $user, array $data, ?string $idempotencyKey): ?array
    {
        if ($idempotencyKey) {
            $existingTransaction = TransactionLog::where('idempotency_key', $idempotencyKey)->first();

            if ($existingTransaction) {
                return [
                    'success' => true,
                    'message' => 'Transaction already processed successfully',
                    'data'    => [
                        'transaction_reference' => $existingTransaction->transaction_reference,
                        'status'                => $existingTransaction->status,
                        'amount'                => $existingTransaction->amount,
                        'category'              => $existingTransaction->category,
                    ],
                ];
            }
        }

        return null;
    }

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
}
