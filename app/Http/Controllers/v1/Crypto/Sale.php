<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Http\Controllers\Controller;
use App\Http\Requests\CryptoSaleQuoteRequest;
use App\Http\Requests\CryptoSaleExecuteRequest;
use App\Models\Wallet;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\QuidaxTransaction;
use App\Models\CryptoTransaction;
use App\Models\CryptoProvider;
use App\Services\QuidaxService;
use App\Services\KorapayService;
use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Sale extends Controller
{

    private const SCALE = 8;
    private QuidaxService $quidaxService;

    public function __construct(QuidaxService $quidaxService)
    {
        $this->quidaxService = $quidaxService;
    }
    /**
     * Execute a crypto-to-NGN sale.
     *
     * Order of operations:
     *   1. Validate against the server-side quote (single use).
     *   2. TX 1: debit user's crypto + create a PENDING ledger row (so the sale
     *      is always traceable, whatever happens next).
     *   3. Move the crypto on Quidax (outside any DB transaction).
     *   4. Definite failure  -> refund crypto, mark failed.
     *      Unknown result    -> keep crypto debited, mark pending_review (no refund,
     *                           the transfer may really have happened).
     *      Success           -> TX 2: credit NGN, finalise records.
     */
    public function processSale(CryptoSaleQuoteRequest $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();
        $user = Auth::user();
        $validated = $request->validated();

        $cryptoCurrency = strtolower((string)$validated['service_id']);
        $clientAmount = $this->decimal($validated['input_crypto_amount'] ?? null);
        $quoteToken = $validated['swap_id'] ?? null;

        if (!$quoteToken || !$clientAmount || bccomp($clientAmount, '0', self::SCALE) <= 0) {
            return Utility::outputData(false, 'Invalid sale request.', [], 422);
        }

        $quidaxUserId = $user->quidaxAccount->quidax_user_id ?? null;
        if (!$quidaxUserId) {
            return Utility::outputData(false, 'Quidax account mapping not found.', [], 400);
        }

        $idempotencyKey = request()->attributes->get('idempotency_key') ?? request()->header('X-Idempotency-Key');
        $reference = Utility::txRef('sale');

        // Stop concurrent duplicate execution
        $lockKey = $idempotencyKey
            ? "crypto_sale_lock:{$idempotencyKey}"
            : "crypto_sale_lock_user:{$user->id}:{$cryptoCurrency}";
        $lock = Cache::lock($lockKey, 30);

        if (!$lock->get()) {
            return Utility::outputData(false, 'Transaction processing in progress. Please wait.', [], 429);
        }

        $txLogId = null; // set once the pending ledger row exists

        try {
            // 1. Provider configuration
            $provider = CryptoProvider::where('service_id', $cryptoCurrency)->first();
            if (!$provider) {
                return Utility::outputData(false, 'This currency is not available for sale right now.', [], 422);
            }



            // 3. Server-side quote: ownership, currency and amount must match
            $quoteKey = "crypto_sale_quote:{$quoteToken}";
            $quote = Cache::get($quoteKey);

            if (
                !$quote
                || (int)($quote['user_id'] ?? 0) !== (int)$user->id
                || strtolower((string)($quote['service_id'] ?? '')) !== $cryptoCurrency
            ) {
                return Utility::outputData(false, 'This quote has expired. Please request a new quote.', [], 422);
            }

            $cryptoAmount = $this->decimal($quote['crypto_amount'] ?? null);
            $quidaxRawFiat = $this->decimal($quote['quidax_raw_fiat'] ?? null);
            $platformProfitFiat = $this->decimal($quote['platform_profit_fiat'] ?? '0');
            $netNgnToCredit = $this->decimal($quote['net_ngn_to_credit'] ?? null);

            if (
                !$cryptoAmount || !$quidaxRawFiat || !$netNgnToCredit
                || bccomp($cryptoAmount, '0', self::SCALE) <= 0
                || bccomp($netNgnToCredit, '0', self::SCALE) <= 0
            ) {
                return Utility::outputData(false, 'Invalid quote data. Please request a new quote.', [], 422);
            }

            if (bccomp($cryptoAmount, $clientAmount, self::SCALE) !== 0) {
                return Utility::outputData(false, 'The amount does not match your quote. Please request a new quote.', [], 422);
            }

            $paymentAddress = $user->quidaxPaymentAddressByCurrency($cryptoCurrency);
            $network = strtolower($paymentAddress->network ?? 'default');

            // 4. TX 1: debit crypto + create PENDING ledger row
            $reservation = DB::transaction(function () use (
                $user, $cryptoCurrency, $cryptoAmount, $netNgnToCredit, $platformProfitFiat,
                $reference, $idempotencyKey, $quote, $quoteToken, $paymentAddress
            ) {
                // Check the NGN wallet BEFORE debiting anything
                $ngnWallet = Wallet::where('user_id', $user->id)->where('currency', 'NGN')->first();
                if (!$ngnWallet) {
                    return ['success' => false, 'message' => 'Your NGN wallet could not be found. Please contact support.'];
                }

                $cryptoWallet = QuidaxWallet::where('user_id', $user->id)
                    ->where('currency', $cryptoCurrency)
                    ->lockForUpdate()
                    ->first();

                $cryptoBefore = $this->decimal($cryptoWallet?->amount ?? '0') ?? '0';

                if (!$cryptoWallet || bccomp($cryptoBefore, $cryptoAmount, self::SCALE) < 0) {
                    return ['success' => false, 'message' => 'Insufficient ' . strtoupper($cryptoCurrency) . ' balance to complete this sale.'];
                }

                $cryptoAfter = bcsub($cryptoBefore, $cryptoAmount, self::SCALE);
                $cryptoWallet->forceFill(['amount' => $cryptoAfter])->save();

                $ngnNow = $this->decimal($ngnWallet->amount) ?? '0';

                $txLog = TransactionLog::create([
                    'user_id' => $user->id,
                    'wallet_id' => $ngnWallet->id,
                    'type' => 'credit',
                    'category' => 'crypto_sale',
                    'image' => $paymentAddress->img ?? null,
                    'charges' => $platformProfitFiat,
                    'amount' => $netNgnToCredit,
                    'amount_before' => $ngnNow, // updated when NGN is credited
                    'amount_after' => $ngnNow,
                    'transaction_reference' => $reference,
                    'service_type' => 'fiat_wallet',
                    'status' => 'pending',
                    'provider' => 'quidax',
                    'payload' => [
                        'quote_token' => $quoteToken,
                        'quote' => $quote,
                        'crypto_before' => $cryptoBefore, // crypto side of the ledger
                        'crypto_after' => $cryptoAfter,
                    ],
                    'channel' => 'Internal Swap',
                    'currency' => 'NGN',
                    'description' => 'Crypto Sale',
                    'idempotency_key' => $idempotencyKey,
                ]);

                return ['success' => true, 'tx_log_id' => $txLog->id];
            }, 3);

            if (!$reservation['success']) {
                return Utility::outputData(false, $reservation['message'], [], 422);
            }

            $txLogId = $reservation['tx_log_id'];
            Cache::forget($quoteKey); // quote is single use from here on

            // 5. Move the crypto on Quidax (outside any DB transaction)
            $quidaxResponse = null;
            $outcome = 'unknown';

            try {
                $quidaxResponse = $this->quidaxService->executeTransfer([
                    'currency' => $cryptoCurrency,
                    'amount' => bcadd($cryptoAmount, '0', 8), // no float conversion
                    'fund_uid' => $provider->wallet_address,
                    'narration' => 'Platform Crypto Sale Settlement Quote: ' . $quoteToken,
                    'reference' => $reference,
                    'network' => $network,
                ], $quidaxUserId);

                $outcome = $this->classifyTransferResult($quidaxResponse);
            } catch (\Throwable $e) {
                // Timeout or network error: the transfer may or may not have happened
                Web3Logger::error('[SALE-QUIDAX-EXCEPTION] ' . $e->getMessage(), ['reference' => $reference]);
                $outcome = 'unknown';
            }

            Web3Logger::log('Quidax sale response', ['reference' => $reference, 'outcome' => $outcome, 'data' => $quidaxResponse]);

            // 6a. Quidax definitely rejected it: safe to give the crypto back
            if ($outcome === 'failed') {
                $this->refundCryptoReservation($user->id, $cryptoCurrency, $cryptoAmount);

                TransactionLog::find($txLogId)?->update([
                    'status' => 'failed',
                    'provider_response' => $quidaxResponse,
                    'description' => 'Crypto Sale [FAILED - CRYPTO RETURNED]',
                ]);

                return Utility::outputData(false, $this->quidaxService->cleanQuidaxErrorMessage($quidaxResponse), [], 400);
            }

            // 6b. Result unknown: do NOT refund, the transfer may have gone through
            if ($outcome === 'unknown') {
                $this->flagForReview($txLogId, $reference, $quidaxResponse, 'Quidax transfer result unknown');

                return Utility::outputData(true, 'Your sale is being processed. We will update you shortly.', [
                    'reference' => $reference,
                    'status' => 'pending_review',
                ], 202);
            }

            // 7. TX 2: credit NGN and finalise records
            $quidaxTransferId = $quidaxResponse['data']['id'] ?? $quidaxResponse['id'] ?? null;

            try {
                $result = DB::transaction(function () use (
                    $user, $txLogId, $cryptoCurrency, $cryptoAmount, $quidaxRawFiat, $platformProfitFiat,
                    $netNgnToCredit, $quoteToken, $quidaxResponse, $quidaxTransferId, $reference, $network
                ) {
                    $ngnWallet = Wallet::where('user_id', $user->id)
                        ->where('currency', 'NGN')
                        ->lockForUpdate()
                        ->first();

                    if (!$ngnWallet) {
                        throw new \RuntimeException('NGN wallet missing at settlement.');
                    }

                    $ngnBefore = $this->decimal($ngnWallet->amount) ?? '0';
                    $ngnAfter = bcadd($ngnBefore, $netNgnToCredit, self::SCALE);
                    $ngnWallet->forceFill(['amount' => $ngnAfter])->save();

                    $txLog = TransactionLog::lockForUpdate()->findOrFail($txLogId);
                    $txLog->update([
                        'status' => 'successful',
                        'amount_before' => $ngnBefore,
                        'amount_after' => $ngnAfter,
                        'provider_response' => $quidaxResponse,
                    ]);

                    $quidaxTransaction = QuidaxTransaction::create([
                        'transaction_log_id' => $txLog->id,
                        'reference' => $reference,
                        'quidax_transaction_id' => $quidaxTransferId ?? $reference, // Quidax's ID, not ours
                        'type' => 'sell',
                        'amount' => $cryptoAmount,
                        'currency' => $cryptoCurrency,
                        'network' => $network,
                        'status' => 'successful',
                        'from_currency' => $cryptoCurrency,
                        'to_currency' => 'ngn',
                        'payload' => $quidaxResponse,
                    ]);

                    $rateAtTime = bcdiv($quidaxRawFiat, $cryptoAmount, self::SCALE);

                    CryptoTransaction::create([
                        'user_id' => $user->id,
                        'quidax_transaction_id' => $quidaxTransaction->id,
                        'service_id' => $cryptoCurrency,
                        'crypto_amount' => $cryptoAmount,
                        'rate_at_time' => $rateAtTime,
                        'total_naira' => $quidaxRawFiat,
                        'fee_charged' => $platformProfitFiat,
                        'type' => 'sell',
                        'status' => 'successful',
                        'pricing_metadata' => json_encode([
                            'crypto_currency' => $cryptoCurrency,
                            'crypto_amount' => $cryptoAmount,
                            'crypto_before' => $txLog->payload['crypto_before'] ?? null,
                            'crypto_after' => $txLog->payload['crypto_after'] ?? null,
                            'quidax_raw_fiat' => $quidaxRawFiat,
                            'platform_profit_fiat' => $platformProfitFiat,
                            'net_ngn_to_credit' => $netNgnToCredit,
                            'quote_reference_token' => $quoteToken,
                        ]),
                    ]);

                    return [
                        'reference' => $reference,
                        'crypto_sold' => "{$cryptoAmount} " . strtoupper($cryptoCurrency),
                        'ngn_credited' => 'NGN ' . number_format((float)$netNgnToCredit, 2),
                        'balance_before' => 'NGN ' . number_format((float)$ngnBefore, 2),
                        'balance_after' => 'NGN ' . number_format((float)$ngnAfter, 2),
                    ];
                }, 3);

                return Utility::outputData(true, 'Crypto sold successfully. Your NGN wallet has been credited.', $result, 200);

            } catch (\Throwable $e) {
                // Crypto has left the user's account but NGN was not credited: needs a human
                Web3Logger::error('[SALE-SETTLEMENT-FAILED] CRITICAL ref ' . $reference . ': ' . $e->getMessage());
                $this->flagForReview($txLogId, $reference, $quidaxResponse, 'NGN credit failed after successful crypto transfer');

                return Utility::outputData(true, 'Your sale is being processed. We will update you shortly.', [
                    'reference' => $reference,
                    'status' => 'pending_review',
                ], 202);
            }

        } catch (\Throwable $e) {
            Web3Logger::error('[QUIDAX-SALE-FATAL] ' . $e->getMessage(), ['reference' => $reference, 'tx_log_id' => $txLogId]);

            // If the crypto was already debited, never leave it untracked
            if ($txLogId) {
                $this->flagForReview($txLogId, $reference, null, 'Unexpected error after crypto reservation');

                return Utility::outputData(true, 'Your sale is being processed. We will update you shortly.', [
                    'reference' => $reference,
                    'status' => 'pending_review',
                ], 202);
            }

            return Utility::outputData(false, 'We could not complete your sale right now. Please try again.', [], 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * success  = Quidax accepted the transfer
     * failed   = Quidax definitely rejected it (4xx), safe to refund
     * unknown  = null / 5xx / anything unclear, do NOT refund
     */
    private function classifyTransferResult(?array $response): string
    {
        if ($response === null) {
            return 'unknown';
        }

        $failed = ($response['success'] ?? null) === false
            || strtolower((string)($response['status'] ?? '')) === 'error';

        if ($failed) {
            $code = (int)($response['status_code'] ?? 0);

            return ($code >= 400 && $code < 500) ? 'failed' : 'unknown';
        }

        return 'success';
    }

    /**
     * Give the crypto back to the user's local wallet after a definite Quidax rejection.
     */
    private function refundCryptoReservation(int $userId, string $currency, string $amount): void
    {
        DB::transaction(function () use ($userId, $currency, $amount) {
            $wallet = QuidaxWallet::where('user_id', $userId)
                ->where('currency', $currency)
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                Web3Logger::error('[SALE-REFUND-FAILED] Crypto wallet missing for refund', [
                    'user_id' => $userId, 'currency' => $currency, 'amount' => $amount,
                ]);

                return;
            }

            $current = $this->decimal($wallet->amount) ?? '0';
            $wallet->forceFill(['amount' => bcadd($current, $amount, self::SCALE)])->save();
        }, 3);
    }

    /**
     * Mark a sale for manual/automatic reconciliation. Never throws.
     */
    private function flagForReview(int $txLogId, string $reference, mixed $providerResponse, string $reason): void
    {
        try {
            TransactionLog::find($txLogId)?->update([
                'status' => 'pending_review',
                'provider_response' => $providerResponse,
                'description' => "Crypto Sale [REVIEW: {$reason}]",
            ]);
        } catch (\Throwable $e) {
            Web3Logger::error('[SALE-FLAG-FAILED] ' . $e->getMessage(), ['reference' => $reference]);
        }

        Web3Logger::error("[SALE-NEEDS-REVIEW] {$reason}", ['reference' => $reference, 'tx_log_id' => $txLogId]);
    }


}
