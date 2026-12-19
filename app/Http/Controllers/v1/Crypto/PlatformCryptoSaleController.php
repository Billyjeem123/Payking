<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Http\Controllers\Controller;
use App\Http\Requests\CryptoSaleQuoteRequest;
use App\Models\Wallet;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\QuidaxTransaction;
use App\Models\CryptoTransaction;
use App\Models\CryptoProvider;
use App\Services\QuidaxService;
use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PlatformCryptoSaleController extends Controller
{
    private const SCALE = 8;
    private QuidaxService $quidaxService;

    public function __construct(QuidaxService $quidaxService)
    {
        $this->quidaxService = $quidaxService;
    }

    /**
     * Execute crypto-to-fiat sale: reserve crypto + pending ledger rows first,
     * submit withdrawal to Quidax, and let withdraw.successful/withdraw.rejected
     * webhooks finalize NGN credit or crypto refund.
     */
    public function processSale(CryptoSaleQuoteRequest $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();
        $user      = Auth::user();
        $validated = $request->validated();

        $cryptoCurrency      = strtolower((string) $validated['service_id']);
        $quoteReferenceToken = (string) ($validated['swap_id'] ?? '');
        $quoteCacheKey       = "platform_trade_quote:{$user->id}:{$quoteReferenceToken}";
        $storedQuote         = $quoteReferenceToken !== '' ? Cache::get($quoteCacheKey) : null;

        // 1. Verify Server-Side Quote Binding (Never trust client-supplied payout amounts)
        if (
            !$storedQuote
            || ($storedQuote['trade_type'] ?? null) !== 'SELL_CRYPTO'
            || strtolower((string) ($storedQuote['service_id'] ?? '')) !== $cryptoCurrency
        ) {
            return Utility::outputData(false, 'Sale quote has expired or is invalid. Please refresh your price preview.', [], 422);
        }

        $clientCryptoAmount = $this->decimal($validated['input_crypto_amount'] ?? null);
        $clientNetNgn       = $this->decimal($validated['total_fiat_user_receives'] ?? null);

        $cryptoAmount       = $this->decimal($storedQuote['input_crypto_amount'] ?? null);
        $quidaxRawFiat      = $this->decimal($storedQuote['quidax_raw_fiat_generated'] ?? null);
        $platformProfitFiat = $this->decimal($storedQuote['your_platform_profit_fiat'] ?? '0') ?? '0.00000000';
        $netNgnToCredit     = $this->decimal($storedQuote['total_fiat_user_receives'] ?? null);

        if (
            !$cryptoAmount || !$netNgnToCredit || !$quidaxRawFiat
            || bccomp($cryptoAmount, '0', self::SCALE) <= 0
            || bccomp($netNgnToCredit, '0', self::SCALE) <= 0
        ) {
            return Utility::outputData(false, 'Invalid numeric payload amounts supplied.', [], 422);
        }

        if (
            !$clientCryptoAmount || !$clientNetNgn
            || bccomp($clientCryptoAmount, $cryptoAmount, self::SCALE) !== 0
            || bccomp($clientNetNgn, $netNgnToCredit, 2) !== 0
        ) {
            Web3Logger::error('[SECURITY] Platform sale quote tampering detected.', [
                'user_id' => $user->id,
                'swap_id' => $quoteReferenceToken,
            ]);

            return Utility::outputData(false, 'Submitted sale amounts do not match the active quote. Please refresh and try again.', [], 422);
        }

        $idempotencyKey = request()->attributes->get('idempotency_key') ?? request()->header('X-Idempotency-Key');
        $reference      = Utility::txRef('sale');

        // 2. Atomic Cache Lock to stop concurrent duplicate execution
        $lockKey = $idempotencyKey ? "crypto_sale_lock:{$idempotencyKey}" : "crypto_sale_lock_user:{$user->id}:{$cryptoCurrency}";
        $lock    = Cache::lock($lockKey, 15);

        if (!$lock->get()) {
            return Utility::outputData(false, 'Transaction processing in progress. Please wait.', [], 429);
        }

        $quoteUsedKey = "platform_trade_quote_used:{$user->id}:{$quoteReferenceToken}";

        try {
            // 3. Provider & Account Configuration Check
            $provider = CryptoProvider::where('service_id', $cryptoCurrency)->first();
            if (!$provider || empty($provider->wallet_address)) {
                return Utility::outputData(false, "Crypto asset tier [{$cryptoCurrency}] is unconfigured.", [], 422);
            }

            if (!$user->quidaxAccount || empty($user->quidaxAccount->quidax_user_id)) {
                return Utility::outputData(false, 'Your account is not linked to the liquidity provider.', [], 422);
            }

            $paymentAddress = $user->quidaxPaymentAddressByCurrency($cryptoCurrency);
            $network        = strtolower((string) ($paymentAddress->network ?? $storedQuote['network'] ?? 'default'));

            // 4. Idempotency Check
            if ($idempotencyKey) {
                $duplicate = TransactionLog::where('idempotency_key', $idempotencyKey)->first();
                if ($duplicate) {
                    return Utility::outputData(true, 'Sale transaction already initiated.', ['reference' => $duplicate->transaction_reference, 'status' => $duplicate->status], 200);
                }
            }

            // Atomically claim this single-use quote to prevent concurrent replay across different Idempotency-Keys
            if (!Cache::add($quoteUsedKey, true, now()->addMinutes(5))) {
                return Utility::outputData(false, 'This sale quote has already been used. Please refresh your price preview.', [], 422);
            }

            // 5. STEP 1: Reserve local crypto funds & write PENDING audit records BEFORE calling Quidax
            $reservation = DB::transaction(function () use (
                $validated, $user, $cryptoCurrency, $cryptoAmount, $reference, $idempotencyKey,
                $quidaxRawFiat, $platformProfitFiat, $netNgnToCredit, $quoteReferenceToken, $network
            ) {
                $cryptoWallet = QuidaxWallet::where('user_id', $user->id)
                    ->where('currency', $cryptoCurrency)
                    ->lockForUpdate()
                    ->first();

                $currentCryptoBalance = $this->decimal($cryptoWallet?->amount ?? '0');

                if (!$cryptoWallet || bccomp($currentCryptoBalance, $cryptoAmount, self::SCALE) < 0) {
                    return ['success' => false, 'message' => 'Insufficient crypto assets available to complete conversion.'];
                }

                // Confirm user has an NGN wallet to receive settlement on webhook finality
                $ngnWallet = Wallet::where('user_id', $user->id)
                    ->where(DB::raw('LOWER(currency)'), 'ngn')
                    ->lockForUpdate()
                    ->first();

                if (!$ngnWallet) {
                    return ['success' => false, 'message' => 'Platform NGN destination wallet is missing.'];
                }

                $newBalance = bcsub($currentCryptoBalance, $cryptoAmount, self::SCALE);
                $cryptoWallet->forceFill(['amount' => $newBalance])->save();

                $debitLog = TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => null, // transaction_logs.wallet_id FK references fiat wallets.id, not quidax_wallets.id
                    'type'                  => 'debit',
                    'category'              => 'crypto_sale',
                    'image'                 => Utility::getCryptoIcon($cryptoCurrency),
                    'charges'               => '0.00000000',
                    'amount'                => $cryptoAmount,
                    'amount_before'         => $currentCryptoBalance,
                    'amount_after'          => $newBalance,
                    'transaction_reference' => $reference,
                    'service_type'          => 'crypto_wallet',
                    'status'                => 'pending',
                    'provider'              => 'quidax',
                    'payload'               => $validated,
                    'channel'               => 'Internal',
                    'currency'              => strtoupper($cryptoCurrency),
                    'network'               => strtoupper($network),
                    'description'           => strtoupper($cryptoCurrency) . ' Sale',
                    'idempotency_key'       => $idempotencyKey,
                ]);

                $quidaxTransaction = QuidaxTransaction::create([
                    'transaction_log_id' => $debitLog->id,
                    'reference'          => $reference,
                    'type'               => 'sell',
                    'amount'             => $cryptoAmount,
                    'currency'           => $cryptoCurrency,
                    'network'            => $network,
                    'status'             => 'pending',
                    'from_currency'      => $cryptoCurrency,
                    'to_currency'        => 'ngn',
                ]);

                $rateAtTime = bccomp($cryptoAmount, '0', self::SCALE) > 0
                    ? bcdiv($quidaxRawFiat, $cryptoAmount, self::SCALE)
                    : '0.00000000';

                $cryptoTransaction = CryptoTransaction::create([
                    'user_id'               => $user->id,
                    'quidax_transaction_id' => $quidaxTransaction->id,
                    'service_id'            => $cryptoCurrency,
                    'crypto_amount'         => $cryptoAmount,
                    'rate_at_time'          => $rateAtTime,
                    'total_naira'           => $quidaxRawFiat,
                    'fee_charged'           => $platformProfitFiat,
                    'type'                  => 'sell',
                    'status'                => 'pending',
                    'pricing_metadata'      => json_encode([
                        'crypto_currency'       => $cryptoCurrency,
                        'crypto_amount'         => $cryptoAmount,
                        'quidax_raw_fiat'       => $quidaxRawFiat,
                        'platform_profit_fiat'  => $platformProfitFiat,
                        'net_ngn_to_credit'     => $netNgnToCredit,
                        'quote_reference_token' => $quoteReferenceToken,
                    ]),
                ]);

                return [
                    'success'            => true,
                    'debit_log'          => $debitLog,
                    'quidax_transaction' => $quidaxTransaction,
                    'crypto_transaction' => $cryptoTransaction,
                    'ngn_balance_before' => $this->decimal($ngnWallet->amount) ?? '0.00000000',
                ];
            }, 3);

            if (!$reservation['success']) {
                Cache::forget($quoteUsedKey);
                return Utility::outputData(false, $reservation['message'], [], 422);
            }

            // Consume single-use quote after local reservation succeeds
            Cache::forget($quoteCacheKey);

            /** @var TransactionLog $debitLog */
            $debitLog = $reservation['debit_log'];
            /** @var QuidaxTransaction $quidaxTransaction */
            $quidaxTransaction = $reservation['quidax_transaction'];
            /** @var CryptoTransaction $cryptoTransaction */
            $cryptoTransaction = $reservation['crypto_transaction'];

            // 6. STEP 2: Execute External Network Transfer OUTSIDE Database Transaction
            $quidaxTransferParams = [
                'currency'  => $cryptoCurrency,
                'amount'    => $cryptoAmount,
                'fund_uid'  => $provider->wallet_address,
                'narration' => 'Platform Crypto Sale Settlement Quote: ' . $quoteReferenceToken,
                'reference' => $reference,
                'network'   => $network,
            ];

            $quidaxResponse = $this->quidaxService->executeTransfer(
                $quidaxTransferParams,
                $user->quidaxAccount->quidax_user_id
            );

            Web3Logger::log('Quidax sale Response', ['reference' => $reference, 'success' => $quidaxResponse['success'] ?? null]);

            // 7. STEP 3a: Handle Provider Transfer Failure
            // Only refund immediately on deterministic 4xx rejections; timeouts / 5xx stay processing for webhook reconciliation.
            if (!$quidaxResponse || (isset($quidaxResponse['success']) && $quidaxResponse['success'] === false)) {
                $errorData           = $quidaxResponse ?? ['message' => 'No active delivery confirmation fetched from crypto cluster nodes.'];
                $providerStatusCode  = (int) ($quidaxResponse['status_code'] ?? 0);
                $isDefiniteRejection = is_array($quidaxResponse) && $providerStatusCode >= 400 && $providerStatusCode < 500;

                if ($isDefiniteRejection) {
                    Web3Logger::error('[SALE-QUIDAX-DEBIT-FAILED] Provider rejected crypto transfer ref: ' . $reference, ['status_code' => $providerStatusCode]);

                    DB::transaction(function () use ($user, $cryptoCurrency, $cryptoAmount, $debitLog, $quidaxTransaction, $cryptoTransaction, $errorData) {
                        $lockedLog = TransactionLog::where('id', $debitLog->id)->lockForUpdate()->first();
                        if ($lockedLog && in_array($lockedLog->status, ['pending', 'processing'], true)) {
                            $wallet = QuidaxWallet::where('user_id', $user->id)
                                ->where('currency', $cryptoCurrency)
                                ->lockForUpdate()
                                ->first();

                            if ($wallet) {
                                $current = $this->decimal($wallet->amount) ?? '0.00000000';
                                $wallet->forceFill(['amount' => bcadd($current, $cryptoAmount, self::SCALE)])->save();
                            }

                            $lockedLog->update(['status' => 'failed', 'provider_response' => $errorData]);
                            $quidaxTransaction->update(['status' => 'failed', 'payload' => $errorData, 'provider_response' => $errorData]);
                            $cryptoTransaction->update(['status' => 'failed']);
                        }
                    });

                    $userFacingMessage = $this->quidaxService->cleanQuidaxErrorMessage($errorData);
                    return Utility::outputData(false, $userFacingMessage, [], 400);
                }

                Web3Logger::error('[SALE-RECONCILE-AMBIGUOUS-TIMEOUT] Ambiguous provider response; keeping processing without refund.', [
                    'reference'   => $reference,
                    'status_code' => $providerStatusCode,
                ]);

                DB::transaction(function () use ($debitLog, $quidaxTransaction, $cryptoTransaction, $errorData) {
                    $debitLog->update(['status' => 'processing', 'provider_response' => $errorData]);
                    $quidaxTransaction->update(['status' => 'processing', 'payload' => $errorData, 'provider_response' => $errorData]);
                    $cryptoTransaction->update(['status' => 'processing']);
                });

                $ngnBefore = $reservation['ngn_balance_before'];

                return Utility::outputData(true, 'Crypto sale is being processed and awaiting provider confirmation.', [
                    'reference'      => $reference,
                    'status'         => 'processing',
                    'crypto_sold'    => "{$cryptoAmount} " . strtoupper($cryptoCurrency),
                    'ngn_expected'   => 'NGN ' . number_format((float) $netNgnToCredit, 2),
                    'ngn_credited'   => 'NGN 0.00',
                    'balance_before' => 'NGN ' . number_format((float) $ngnBefore, 2),
                    'balance_after'  => 'NGN ' . number_format((float) $ngnBefore, 2),
                ], 200);
            }

            // 8. STEP 3b: Mark Processing (NGN credit happens atomically on withdraw.successful webhook)
            $quidaxWithdrawalId = $quidaxResponse['data']['id'] ?? null;

            DB::transaction(function () use ($debitLog, $quidaxTransaction, $cryptoTransaction, $quidaxResponse, $quidaxWithdrawalId) {
                $debitLog->update([
                    'status'            => 'processing',
                    'provider_response' => $quidaxResponse,
                ]);

                $quidaxTransaction->update([
                    'status'                => 'processing',
                    'quidax_transaction_id' => $quidaxWithdrawalId,
                    'payload'               => $quidaxResponse,
                    'provider_response'     => $quidaxResponse,
                ]);

                $cryptoTransaction->update(['status' => 'processing']);
            });

            $ngnBefore = $reservation['ngn_balance_before'];

            return Utility::outputData(true, 'Crypto sale initiated and awaiting network confirmation.', [
                'reference'      => $reference,
                'status'         => 'processing',
                'crypto_sold'    => "{$cryptoAmount} " . strtoupper($cryptoCurrency),
                'ngn_expected'   => 'NGN ' . number_format((float) $netNgnToCredit, 2),
                'ngn_credited'   => 'NGN 0.00',
                'balance_before' => 'NGN ' . number_format((float) $ngnBefore, 2),
                'balance_after'  => 'NGN ' . number_format((float) $ngnBefore, 2),
            ], 200);

        } catch (\Throwable $e) {
            Web3Logger::error('[QUIDAX-SALE-FATAL] Engine crash: ' . $e->getMessage(), ['reference' => $reference]);
            return Utility::outputData(false, 'Internal engine reconciliation runtime exception error.', [], 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * Strict arbitrary-precision decimal string parser.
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
}
