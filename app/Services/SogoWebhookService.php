<?php

namespace App\Services;

use App\Events\CryptoBankPayoutRequested;
use App\Exceptions\RetryWebhookLater;
use App\Helpers\BillLogger;
use App\Helpers\CryptoToCash;
use App\Helpers\GiftCardLogger;
use App\Helpers\Utility;
use App\Models\BuyGiftCardProfit;
use App\Models\CryptoDepositIntent;
use App\Models\CryptoToCashDepositAddress;
use App\Models\CryptoToCashRecoveryCases;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\UnallocatedCryptoDeposit;
use App\Models\Wallet;
use App\Notifications\CryptoToCashNotification;
use App\Notifications\GiftCardPurchaseNotification;
use App\Notifications\SogoTransactionNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;


class SogoWebhookService
{
    private const SCALE = 2;
    private const OPEN_STATES = ['pending', 'processing'];
    protected ActivityTracker $tracker;

    public function __construct(ActivityTracker $tracker)
    {
        $this->tracker = $tracker;
    }

    /**
     * Entry Point: Wraps all webhook processing inside the Dual-Phase Inbox Pattern.
     */
    public function dispatchAndHandle(array $payload): JsonResponse
    {
        $event = (string) ($payload['event'] ?? 'unknown_event');
        $data  = $payload['data'] ?? [];

        $type = is_array($data['type'] ?? null)
            ? ($data['type']['value'] ?? null)
            : ($data['type'] ?? null);

        $reference = $data['reference']
            ?? $data['transaction_reference']
            ?? $data['tx_hash']
            ?? $data['id']
            ?? null;

        $logContext = [
            'event'     => $event,
            'type'      => $type,
            'reference' => $reference,
            'sogo_id'   => $data['id'] ?? $data['transaction_id'] ?? null,
            'payload'   => $payload,
        ];

        $this->log($event, 'Sogo Webhook Received & Processing Started', $logContext);

        if (!$reference) {
            $this->log($event, 'Sogo Webhook Rejected: Missing Reference or ID', $logContext);
            return response()->json(['error' => 'missing_reference'], 400);
        }

        $eventKey = "sogo:{$event}:{$reference}";

       #  PHASE 1: Register inbox row OUTSIDE money transaction block
        DB::table('sugo_webhook_events')->insertOrIgnore([
            'event_key'  => $eventKey,
            'event_type' => $event,
            'payload'    => json_encode($payload),
            'status'     => 'received',
            'attempts'   => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventId = DB::table('sugo_webhook_events')->where('event_key', $eventKey)->value('id');

        try {
            $result = DB::transaction(function () use ($eventId, $event, $type, $data, $payload, $logContext) {
               #  PHASE 2: Lock inbox row inside transaction
                $inboxRow = DB::table('sugo_webhook_events')
                    ->where('id', $eventId)
                    ->lockForUpdate()
                    ->first();

                if (in_array($inboxRow->status, ['processed', 'pending_reconciliation'], true)) {
                    $this->log($event, 'Sogo Webhook Ignored: Already Processed in Inbox', $logContext);
                    return ['status' => 'duplicate_ignored'];
                }

                $this->log($event, 'Sogo Webhook Routing Execution', $logContext);
                $workResult = $this->routeEventProcessing($event, $type, $data, $payload, $logContext);

               #  Commit event status in the exact same transaction as money movement
                DB::table('sugo_webhook_events')->where('id', $eventId)->update([
                    'status'          => ($workResult['status'] ?? '') === 'manual_review_required'
                        ? 'pending_reconciliation'
                        : 'processed',
                    'processed_at'    => now(),
                    'last_attempt_at' => now(),
                    'last_error'      => null,
                    'updated_at'      => now(),
                ]);

                return $workResult;
            }, 3);

        } catch (Throwable $e) {
           #  PHASE 3: Runs AFTER rollback to persist failure details
            DB::table('sugo_webhook_events')->where('id', $eventId)->update([
                'status'          => 'failed',
                'attempts'        => DB::raw('attempts + 1'),
                'last_error'      => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 500),
                'last_attempt_at' => now(),
                'updated_at'      => now(),
            ]);

            $logContext['error'] = $e->getMessage();
            $this->log($event, "Sogo Webhook Processing Failed: {$e->getMessage()}", $logContext);

            return $e instanceof RetryWebhookLater
                ? response()->json(['status' => 'retry_later'], 503)
                : response()->json(['error' => 'internal_error'], 500);
        }

       #  Post-commit side effects execute only after successful commit
        if (isset($result['after']) && is_callable($result['after'])) {
            try {
                ($result['after'])();
            } catch (Throwable $e) {
                $logContext['error'] = $e->getMessage();
                $this->log($event, "Post-Commit Notification Exception Caught: {$e->getMessage()}", $logContext);
            }
        }

        $this->log($event, 'Sogo Webhook Processing Successfully Completed', $logContext);

        return response()->json(['status' => $result['status']], 200);
    }

    /**
     * Internal Router executed under the DB transaction and inbox lock.
     */
    private function routeEventProcessing(string $event, ?string $type, array $data, array $payload, array $logContext): array
    {
        if ($event === 'crypto.deposit' || $event === 'crypto.transaction.completed' || ($event === 'transaction.completed' && $type === 'crypto_sell')) {
            return $this->processCryptoDeposit($data, $logContext);
        }

        if (in_array($event, ['transaction.completed', 'transaction.failed', 'transaction.refunded'], true) && $type === 'gift_card_buy') {
            return $this->processGiftCardBuy($event, $data, $logContext);
        }

        return match ($event) {
            'transaction.completed' => $this->processTransactionCompleted($data, $logContext),
            'transaction.failed'    => $this->processTransactionFailed($data, $logContext),
            'transaction.refunded'  => $this->processTransactionRefunded($data, $logContext),
            'transaction.cancelled'  => $this->processTransactionCancelled($data, $logContext,$payload),
            default                 => ['status' => 'ignored_unsupported_event'],
        };
    }




    private function processCryptoDeposit(array $data, array $logContext): array
    {
       #  $data is ALREADY $payload['data'] passed directly from routeEventProcessing
        $metadata = $data['metadata'] ?? [];
        $eventId  = $data['id'] ?? null;

        $txHash = $metadata['deposit_tx_hash']
            ?? $data['reference']
            ?? $data['tx_hash']
            ?? $eventId
            ?? null;

       #  Extract Sogo's actual net NGN settlement figure
        $netReceivedNgn = $this->decimal(
            $data['net_amount']['raw']
            ?? $data['amount']['raw']
            ?? 0
        );

        $rawCryptoAmount = $metadata['crypto_amount'] ?? $data['crypto_amount'] ?? 0;

       #  Normalize "5.0000000000000000" to "5.00000000" to match database scale
        $cryptoAmount = sprintf('%.8f', (float) $rawCryptoAmount);

        $asset   = strtolower((string) ($metadata['crypto_type'] ?? $data['asset'] ?? $data['symbol'] ?? ''));
        $network = strtolower((string) ($metadata['network'] ?? $data['network'] ?? ''));

        if (!$txHash || !$network || !$asset || bccomp((string)$netReceivedNgn, '0', self::SCALE) <= 0 || bccomp((string)$cryptoAmount, '0', 8) <= 0) {
            $this->log('crypto.deposit', 'Crypto Webhook Ignored: Invalid Payout Amount, Network, Asset or Hash', $logContext);
            return ['status' => 'ignored_invalid_payload'];
        }

        try {
           #  1. Deduplication Check under pessimistic lock
            $existingTx = TransactionLog::where('transaction_reference', $txHash)
                ->orWhere('vtpass_transaction_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($existingTx && in_array($existingTx->status, ['successful', 'completed', 'pending'], true)) {
                $this->log('crypto.deposit', 'Crypto Webhook Ignored: Already Settled locally', $logContext);
                return ['status' => 'duplicate_ignored'];
            }

           #  2. Match Active Open Intents (Aligned 5-minute grace window)
            $matchingIntents = CryptoDepositIntent::where('asset', $asset)
                ->where('network', $network)
                ->where('expected_amount', $cryptoAmount)
                ->where('status', 'open')
                ->where('expires_at', '>=', now()->subMinutes(5))
                ->lockForUpdate()
                ->get();

           #  3. Fallback to Unallocated Queue if 0 or >1 matches found
            if ($matchingIntents->count() !== 1) {
                $reason = $matchingIntents->isEmpty() ? 'NO_MATCHING_INTENT' : 'MULTIPLE_INTENT_MATCHES';

                UnallocatedCryptoDeposit::updateOrCreate(
                    ['event_id' => $eventId ?: $txHash],
                    [
                        'deposit_tx_hash' => $txHash,
                        'asset'           => $asset,
                        'network'         => $network,
                        'crypto_amount'   => $cryptoAmount,
                        'ngn_amount'      => $netReceivedNgn,
                        'reason'          => $reason,
                        'raw_payload'     => $data,
                        'status'          => 'pending_review',
                    ]
                );

                $this->log('crypto.deposit', "Unallocated Deposit Queued. Reason: {$reason}", array_merge($logContext, [
                    'asset'         => $asset,
                    'network'       => $network,
                    'crypto_amount' => $cryptoAmount,
                    'matches'        => $matchingIntents->count(),
                ]));

                return ['status' => 'unallocated_queued'];
            }

           #  4. Single Valid Intent Match
            /** @var CryptoDepositIntent $intent */
            $intent = $matchingIntents->first();
            $user   = $intent->user;

            if (!$user) {
                throw new RetryWebhookLater("User record missing for intent #{$intent->id}");
            }

           #  Mark intent as completed so it cannot be matched again
            $intent->update(['status' => 'completed']);

           #  Calculate fee deductions from Sogo's actual net settlement NGN
            $financials     = $this->calculateCryptoToCashDeduction($netReceivedNgn);
            $netPayoutNgn   = $financials['net_user_amount'];
            $platformCharge = $financials['platform_charge'];
            $feePercentage  = $financials['fee_percentage'];

            $setting = $user->cryptoSetting;
            $wantsBankPayout = $setting
                && $setting->settlement_destination === 'external_bank'
                && !empty($setting->account_number)
                && !empty($setting->bank_code);

            $payloadData = [
                'intent_id'       => $intent->id,
                'asset'           => $asset,
                'crypto_amount'   => $cryptoAmount,
                'gross_amount'    => $netReceivedNgn,
                'platform_charge' => $platformCharge,
                'fee_percentage'  => $feePercentage,
                'network'         => $network,
                'tx_hash'         => $txHash,
            ];

           #  --- BANK PAYOUT PATH ---
            if ($wantsBankPayout) {
                $payloadData['bank_details'] = $setting->toArray();

                $transactionLog = TransactionLog::create([
                    'transaction_reference' => $txHash,
                    'user_id'               => $user->id,
                    'wallet_id'             => null,
                    'type'                  => 'debit',
                    'category'              => 'crypto_offramp_bank',
                    'image'                 => \App\Helpers\Utility::getBankLogo($setting?->bank_code, $setting?->bank_name),
                    'amount'                => $netPayoutNgn,
                    'charges'               => $platformCharge,
                    'vtpass_transaction_id' => $eventId ?: $txHash,
                    'service_type'          => 'crypto_deposit',
                    'status'                => 'pending',
                    'provider'              => 'sogo',
                    'channel'               => 'bank_transfer',
                    'currency'              => 'NGN',
                    'description'           => "Bank payout for {$cryptoAmount} " . strtoupper($asset) . " to {$setting->account_number}",
                    'provider_response'     => $data,
                    'payload'               => $payloadData
                ]);

                return [
                    'status' => 'success',
                    'after'  => function () use ($user, $transactionLog, $setting, $netPayoutNgn, $cryptoAmount, $asset, $logContext) {
                        CryptoBankPayoutRequested::dispatch(
                            $user,
                            $transactionLog,
                            [
                                'bank_code'      => $setting->bank_code,
                                'bank_name'      => $setting->bank_name,
                                'account_number' => $setting->account_number,
                                'account_name'   => $setting->account_name,
                            ],
                            $netPayoutNgn
                        );

                        $this->sendNotifications($user, "Your deposit of {$cryptoAmount} " . strtoupper($asset) . " was processed for ₦" . number_format((float)$netPayoutNgn, 2) . " and sent to your bank account.", $logContext);
                    }
                ];
            }

           #  --- IN-APP WALLET CREDIT PATH ---
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
            if (!$wallet) {
                throw new RetryWebhookLater("Wallet missing for user #{$user->id}");
            }

            $oldBalance = $this->decimal($wallet->amount) ?? '0.00';
            $newBalance = bcadd($oldBalance, $netPayoutNgn, self::SCALE);

            $wallet->forceFill(['amount' => $newBalance])->save();

            $creditLog = TransactionLog::create([
                'transaction_reference' => $txHash,
                'user_id'               => $user->id,
                'wallet_id'             => $wallet->id,
                'type'                  => 'credit',
                'category'              => 'crypto_offramp',
                'image'                 => \App\Helpers\Utility::getAppLogo(),
                'amount'                => $netPayoutNgn,
                'charges'               => $platformCharge,
                'vtpass_transaction_id' => $eventId ?: $txHash,
                'service_type'          => 'crypto_deposit',
                'amount_before'         => $oldBalance,
                'amount_after'          => $newBalance,
                'status'                => 'successful',
                'provider'              => 'sogo',
                'channel'               => 'crypto',
                'currency'              => 'NGN',
                'description'           => "Sold " . (str_contains((string) $cryptoAmount, '.') ? (rtrim(rtrim((string) $cryptoAmount, '0'), '.') ?: '0') : (string) $cryptoAmount) . " " . strtoupper($asset),
                'provider_response'     => $data,
                'payload'               => $payloadData
            ]);

            return [
                'status' => 'success',
                'after'  => function () use ($user, $cryptoAmount, $asset, $netPayoutNgn, $creditLog, $data, $logContext) {
                    $this->sendNotifications($user, "Your deposit of {$cryptoAmount} " . strtoupper($asset) . " was successfully converted to ₦" . number_format((float)$netPayoutNgn, 2) . " and credited to your wallet.", $logContext);
                    $user->notify(new CryptoToCashNotification($creditLog, 'success', $data));
                }
            ];

        } catch (UniqueConstraintViolationException $e) {
            $this->log('crypto.deposit', 'Crypto Webhook Duplicate Caught via DB Constraint', $logContext);
            return ['status' => 'duplicate_ignored'];
        }
    }


    /* ------------------------------------------------------------------ *
     |  General Bill Payment Handlers
     * ------------------------------------------------------------------ */

    private function processTransactionCompleted(array $data, array $logContext): array
    {
        $reference = $data['reference'] ?? null;
        $sogoId    = $data['id'] ?? null;

        $transaction = TransactionLog::where('transaction_reference', $reference)
            ->orWhere('vtpass_transaction_id', $sogoId)
            ->lockForUpdate()
            ->first();

        if (!$transaction) {
            throw new RetryWebhookLater("Bill transaction {$reference} not recorded locally yet");
        }

        if ($transaction->status === 'successful') {
            $this->log('transaction.completed', 'Bill Webhook Ignored: Already Successful', $logContext);
            return ['status' => 'duplicate_ignored'];
        }

        if (!in_array($transaction->status, self::OPEN_STATES, true)) {
            $this->log('transaction.completed', "CRITICAL: Bill completion requested for {$reference} but status is {$transaction->status}", $logContext);
            return ['status' => 'manual_review_required'];
        }

        $transaction->update([
            'status'            => 'successful',
            'provider_response' => $data,
            'response_code'     => $sogoId
        ]);

        $this->log('transaction.completed', 'Bill Payment Updated to Successful', $logContext);

        $token = $data['metadata']['electricity_token'] ?? null;

        return [
            'status' => 'success',
            'after'  => function () use ($transaction, $token, $data, $logContext) {
                $this->trackBillPaymentEvent('bill_payment_completed_and_verified', $transaction, [
                    'product_name' => $transaction->service_type,
                    'provider'     => 'sogo',
                ], $logContext);

                if ($user = $transaction->user) {
                    $msg = "Your payment for {$transaction->description} was successful." . ($token ? " Token: {$token}" : '');
                    $this->sendNotifications($user, $msg, $logContext);
                    $user->notify(new SogoTransactionNotification($transaction, 'success', $data));
                }
            }
        ];
    }

    private function processTransactionFailed(array $data, array $logContext): array
    {
        $reference     = $data['reference'] ?? null;
        $failureReason = $this->safeText($data['failure_reason'] ?? null) ?: 'Transaction failed on provider network.';

        return $this->executeReversalByReference($reference, $data, $failureReason, $logContext);
    }

    private function processTransactionRefunded(array $data, array $logContext): array
    {
        $reference = $data['transaction_reference'] ?? $data['reference'] ?? null;
        $reason    = $this->safeText($data['reason'] ?? null) ?: 'Automatic refund by provider.';

        return $this->executeReversalByReference($reference, $data, $reason, $logContext);
    }

    private function executeReversalByReference(?string $reference, array $webhookData, string $reason, array $logContext): array
    {
        if (!$reference) {
            return ['status' => 'ignored_invalid_payload'];
        }

        $transaction = TransactionLog::where('transaction_reference', $reference)
            ->orWhere('tx_hash', $reference)
            ->lockForUpdate()
            ->first();

        if (!$transaction) {
            throw new RetryWebhookLater("Transaction reference {$reference} not found yet");
        }

        if (in_array($transaction->status, ['failed', 'refunded'], true)) {
            $this->log('transaction.reversal', 'Reversal Ignored: Already Failed/Refunded', $logContext);
            return ['status' => 'duplicate_ignored'];
        }

       #  Guard against refunding already-settled transactions
        if (!in_array($transaction->status, self::OPEN_STATES, true)) {
            $this->log('transaction.reversal', "CRITICAL: Reversal requested for {$reference} but status is {$transaction->status}", $logContext);
            return ['status' => 'manual_review_required'];
        }

        $transaction->update([
            'status'            => 'failed',
            'provider_response' => $webhookData,
        ]);

       #  Refund derived strictly from internal recorded amounts
        $reversalAmount = $this->decimal($transaction->amount) ?? '0.00';
        $user           = $transaction->user;

        if ($user && bccomp($reversalAmount, '0', self::SCALE) > 0) {
            $wallet = Wallet::where('id', $transaction->wallet_id)->lockForUpdate()->first();

            if (!$wallet) {
                throw new RetryWebhookLater("Wallet ID {$transaction->wallet_id} missing during reversal");
            }

            $oldBalance = $this->decimal($wallet->amount) ?? '0.00';
            $newBalance = bcadd($oldBalance, $reversalAmount, self::SCALE);

            $wallet->forceFill(['amount' => $newBalance])->save();

            $referenceId = Utility::txRef("reverse", "system", false);

            TransactionLog::create([
                'user_id'               => $user->id,
                'wallet_id'             => $wallet->id,
                'type'                  => 'credit',
                'category'              => 'refund',
                'amount'                => $reversalAmount,
                'transaction_reference' => $referenceId,
                'service_type'          => $transaction->service_type,
                'amount_before'         => $oldBalance,
                'amount_after'          => $newBalance,
                'status'                => 'successful',
                'provider'              => 'sogo',
                'channel'               => 'internal',
                'currency'              => 'NGN',
                'description'           => "Refund for failed payment: " . $transaction->description,
                'provider_response'     => $webhookData,
                'payload'               => ['refund_status' => 'refunded', 'reason' => $reason, 'provider' => 'sogo'],
            ]);

            $this->log('transaction.reversal', 'Reversal Executed & Wallet Refunded', array_merge($logContext, ['reversal_amount' => $reversalAmount, 'new_balance' => $newBalance]));
        }

        return [
            'status' => 'success',
            'after'  => function () use ($transaction, $reason, $webhookData, $logContext) {
                $this->trackBillPaymentEvent('bill_payment_reversed', $transaction, [
                    'product_name'    => $transaction->service_type,
                    'provider'        => 'sogo',
                    'reversal_reason' => $reason,
                ], $logContext);

                if ($user = $transaction->user) {
                    $this->sendNotifications($user, "Payment for {$transaction->description} failed. ₦" . number_format((float)$transaction->amount, 2) . " has been refunded to your wallet.", $logContext);
                    $user->notify(new SogoTransactionNotification($transaction, 'failed', $webhookData));
                }
            }
        ];
    }

    /* ------------------------------------------------------------------ *
     |  Gift Card Buy Processing
     * ------------------------------------------------------------------ */

    private function processGiftCardBuy(string $event, array $data, array $logContext): array
    {
        $providerRef = $data['reference'] ?? $data['id'] ?? null;
        if (!$providerRef) {
            return ['status' => 'ignored_invalid_payload'];
        }

        $txLog = TransactionLog::where('transaction_reference', $providerRef)
            ->orWhere('idempotency_key', $providerRef)
            ->lockForUpdate()
            ->first();

        if (!$txLog) {
            throw new RetryWebhookLater("Gift card transaction {$providerRef} not found yet");
        }

        $user = $txLog->user;
        if (!$user) {
            throw new RetryWebhookLater("User missing for gift card transaction {$txLog->id}");
        }

        $giftcardDetails = app(SogoAfricaGiftCardService::class)->getSogoTransactionDetails($txLog->transaction_reference);

        if ($event === 'transaction.completed') {
            if (in_array($txLog->status, ['completed', 'successful'], true)) {
                $this->log($event, 'Gift Card Webhook Ignored: Already Completed', $logContext);
                return ['status' => 'duplicate_ignored'];
            }

            if (!in_array($txLog->status, self::OPEN_STATES, true)) {
                return ['status' => 'manual_review_required'];
            }

            $txLog->update([
                'status'            => 'completed',
                'provider_response' => array_merge($data, ['giftcard_details' => $giftcardDetails]),
            ]);

            BuyGiftCardProfit::where('provider_reference', $txLog->transaction_reference)->update(['status' => 'completed']);
            $this->log($event, 'Gift Card Purchase Marked Completed', $logContext);

            return [
                'status' => 'success',
                'after'  => function () use ($giftcardDetails, $user, $txLog, $data, $logContext) {
                    $user->notify(new GiftCardPurchaseNotification($txLog, 'success', $giftcardDetails));
                    $this->sendNotifications($user, "Your gift card order ({$txLog->transaction_reference}) has been completed!", $logContext);
                }
            ];
        }

        if (in_array($event, ['transaction.failed', 'transaction.refunded'], true)) {
            if (in_array($txLog->status, ['refunded', 'failed'], true)) {
                $this->log($event, 'Gift Card Webhook Ignored: Already Refunded', $logContext);
                return ['status' => 'duplicate_ignored'];
            }

            if (!in_array($txLog->status, self::OPEN_STATES, true)) {
                return ['status' => 'manual_review_required'];
            }

            $refundAmount = $this->decimal($txLog->amount) ?? '0.00';
            $wallet       = Wallet::where('user_id', $user->id)->where('currency', 'NGN')->lockForUpdate()->first();

            $oldBalance = '0.00';
            $newBalance = '0.00';

            if ($wallet) {
                $oldBalance = $this->decimal($wallet->amount) ?? '0.00';
                $newBalance = bcadd($oldBalance, $refundAmount, self::SCALE);

                $wallet->forceFill(['amount' => $newBalance])->save();
            }

            $txLog->update([
                'status'            => 'refunded',
                'provider_response' => $data,
                'description'       => $txLog->description . ' [FAILED - REFUNDED VIA WEBHOOK]',
            ]);

            BuyGiftCardProfit::where('provider_reference', $txLog->transaction_reference)->update(['status' => 'refunded', 'profit_ngn' => 0.00]);

            TransactionLog::create([
                'user_id'               => $user->id,
                'wallet_id'             => $wallet->id ?? null,
                'type'                  => 'credit',
                'category'              => 'giftcard_buy_refund',
                'amount'                => $refundAmount,
                'transaction_reference' => 'WH_REF_' . $txLog->transaction_reference,
                'service_type'          => 'giftcard',
                'image'                 =>($txLog->payload->image) ?? "",
                'amount_before'         => $oldBalance,
                'amount_after'          => $newBalance,
                'status'                => 'successful',
                'provider'              => 'system',
                'channel'               => 'webhook',
                'currency'              => 'NGN',
                'description' => 'Refund for (' . ($txLog->payload->product_name ?? 'giftcard') . ') purchase',
                'payload'               => $data
            ]);

            $this->log($event, 'Gift Card Purchase Refunded to User Wallet', array_merge($logContext, ['refund_amount' => $refundAmount, 'new_balance' => $newBalance]));

            return [
                'status' => 'success',
                'after'  => function () use ($user, $txLog, $data, $logContext) {
                    $user->notify(new GiftCardPurchaseNotification($txLog, 'failed', $data));
                    $this->sendNotifications($user, "Your gift card purchase could not be fulfilled. ₦" . number_format((float)$txLog->amount, 2) . " has been credited back to your wallet.", $logContext);
                }
            ];
        }

        return ['status' => 'ignored_unsupported_event'];
    }

    /* ------------------------------------------------------------------ *
     |  Helpers, Logging & Calculations
     * ------------------------------------------------------------------ */

    private function calculateCryptoToCashDeduction(string $grossAmountNgn): array
    {
        $percentageRate = (string) Settings::get('crypto_to_cash_percentage', '0.00');

        if (bccomp($percentageRate, '0', 4) <= 0 || bccomp($grossAmountNgn, '0', 4) <= 0) {
            return [
                'gross_amount'    => $grossAmountNgn,
                'fee_percentage'  => '0.00',
                'platform_charge' => '0.00',
                'net_user_amount' => $grossAmountNgn,
            ];
        }

        $percentageFactor = bcdiv($percentageRate, '100', 8);
        $platformCharge   = bcmul($grossAmountNgn, $percentageFactor, self::SCALE);
        $netUserAmount    = bcsub($grossAmountNgn, $platformCharge, self::SCALE);

        return [
            'gross_amount'    => $grossAmountNgn,
            'fee_percentage'  => $percentageRate,
            'platform_charge' => $platformCharge,
            'net_user_amount' => $netUserAmount,
        ];
    }

    private function sendNotifications($user, string $message, array $logContext = [], string $title = 'Transaction Successful'): void
    {
        if (!$user) return;
        try {
            event(new \App\Events\PushNotificationEvent($user, $title, $message, [
                'category'  => 'transaction',
                'reference' => (string) ($logContext['reference'] ?? $logContext['sogo_id'] ?? ''),
            ]));
            $this->log('notification', "Push notification dispatched to User #{$user->id}: {$message}", $logContext);
        } catch (Throwable $e) {
            $this->log('notification', "Push Notification Exception: " . $e->getMessage(), $logContext);
        }
    }

    private function trackBillPaymentEvent(string $eventType, TransactionLog $transaction, array $customData = [], array $logContext = []): void
    {
        try {
            $trackingData = array_merge([
                'user_id'        => $transaction->user_id,
                'transaction_id' => $transaction->id ?? null,
                'amount'         => $transaction->amount,
                'service_type'   => $transaction->service_type,
                'provider'       => 'sogo',
                'reference'      => $transaction->transaction_reference,
                'status'         => $transaction->status,
                'processed_at'   => now()->toISOString(),
            ], $customData);

            $this->tracker->track($eventType, "Event {$eventType}", $trackingData);
            $this->log($eventType, "Tracked event {$eventType} successfully", $logContext);
        } catch (Throwable $e) {
            $this->log($eventType, "Tracking Exception: " . $e->getMessage(), $logContext);
        }
    }



    /**
     * Dynamically resolve logger based on payload type/event.
     */
    private function log(string $type, string $message, array $context = []): void
    {
        $payloadType = $context['payload']['data']['type']['value']
            ?? $context['payload']['data']['type']
            ?? $context['type']['value']
            ?? $context['type']
            ?? '';

        $payloadType = strtolower((string) $payloadType);
        $logType = strtolower($type);

        $isCrypto = str_contains($logType, 'crypto')
            || str_contains($payloadType, 'crypto');

        $isGiftCard = str_contains($logType, 'gift_card')
            || str_contains($logType, 'giftcard')
            || str_contains($payloadType, 'gift_card')
            || str_contains($payloadType, 'giftcard');

        if ($isCrypto) {
            CryptoToCash::log($message, $context);
        } elseif ($isGiftCard) {
            GiftCardLogger::log($message, $context);
        } else {
            BillLogger::log($message, $context);
        }
    }

    private function decimal(mixed $v): ?string
    {
        if ($v === null || $v === '') return null;
        if (is_float($v)) $v = number_format($v, self::SCALE, '.', '');
        if (!is_string($v) && !is_int($v)) return null;
        $v = (string) $v;

        return preg_match('/^\d+(\.\d{1,18})?$/', $v) ? bcadd($v, '0', self::SCALE) : null;
    }

    private function safeText(mixed $v, int $max = 255): ?string
    {
        if (!is_string($v) || $v === '') return null;
        return mb_substr(trim(strip_tags($v)), 0, $max);
    }




    /**
     * Handle Sogo transaction cancellation.
     *
     * Cancellation does not prove that deposited crypto was refunded.
     * Never credit NGN or initiate a crypto refund from this event alone.
     */
    private function processTransactionCancelled(array $data, array $logContext): array
    {
        $reference = $data['reference'] ?? $logContext['reference'] ?? null;
        $sogoId = $data['id'] ?? $logContext['sogo_id'] ?? null;

        $typeValue = $data['type']['value']
            ?? (is_string($data['type'] ?? null) ? $data['type'] : null)
            ?? $logContext['type']
            ?? null;

        $cancellationReason = $data['cancellation_reason']
            ?? 'Sogo cancelled the transaction. Refund status has not been confirmed.';

        /*
         * Crypto-to-cash cancellations need a recovery case.
         * Do not require a TransactionLog record for this flow.
         */
        if ($typeValue === 'crypto_sell') {
            if (!$sogoId) {
                $this->log(
                    'transaction.cancelled',
                    'Crypto sell cancellation is missing the Sogo transaction ID; recovery case requires manual review',
                    $logContext
                );

                return [
                    'status' => 'manual_review_required',
                    'recovery_required' => true,
                    'reference' => $reference,
                    'reason' => 'Missing Sogo transaction ID.',
                ];
            }

            $metadata = is_array($data['metadata'] ?? null)
                ? $data['metadata']
                : [];

            $description = $data['description'] ?? '';

            $cryptoAsset = strtoupper(
                (string) ($metadata['crypto_type'] ?? '')
            );

            $network = strtoupper(
                (string) ($metadata['network'] ?? '')
            );

            $cryptoAmount = $metadata['crypto_amount'] ?? null;

            /*
             * Fall back to the description if metadata was stripped
             * before this method received $data.
             *
             * Example:
             * Crypto Sell: 2.0000000000000000 TRX (TRC20)
             */
            if (
                (!$cryptoAsset || !$network || !is_numeric($cryptoAmount))
                && preg_match(
                    '/Crypto Sell:\s*([0-9]+(?:\.[0-9]+)?)\s+([A-Z0-9]+)\s*\(([^)]+)\)/i',
                    $description,
                    $matches
                )
            ) {
                $cryptoAmount = is_numeric($cryptoAmount)
                    ? $cryptoAmount
                    : $matches[1];

                $cryptoAsset = $cryptoAsset ?: strtoupper($matches[2]);
                $network = $network ?: strtoupper($matches[3]);
            }

            if (
                !$cryptoAsset
                || !$network
                || !is_numeric($cryptoAmount)
                || (float) $cryptoAmount <= 0
            ) {
                $this->log(
                    'transaction.cancelled',
                    'Crypto sell cancellation has incomplete asset, network, or amount details; manual recovery review required',
                    $logContext
                );

                return [
                    'status' => 'manual_review_required',
                    'recovery_required' => true,
                    'reference' => $reference,
                    'sogo_id' => $sogoId,
                    'reason' => 'Incomplete crypto deposit details.',
                ];
            }

            $case = CryptoToCashRecoveryCases::firstOrCreate(
                [
                    'provider_transaction_id' => $sogoId,
                ],
                [
                    'provider' => 'sogo',
                    'provider_reference' => $reference,
                    'user_id' => null,
                    'crypto_asset' => $cryptoAsset,
                    'network' => $network,
                    'crypto_amount' => $cryptoAmount,
                    'deposit_address' => $metadata['deposit_address'] ?? null,
                    'deposit_tx_hash' => $metadata['deposit_tx_hash'] ?? null,
                    'status' => CryptoToCashRecoveryCases::STATUS_PENDING_REVIEW,
                    'cancellation_reason' => $cancellationReason,
                    'provider_payload' => $data,
                ]
            );

            if (!$case->wasRecentlyCreated) {
                $this->log(
                    'transaction.cancelled',
                    'Duplicate crypto sell cancellation received; existing recovery case preserved',
                    array_merge($logContext, [
                        'recovery_case_id' => $case->id,
                        'recovery_status' => $case->status,
                    ])
                );

                return [
                    'status' => 'duplicate_ignored',
                    'recovery_required' => true,
                    'recovery_case_id' => $case->id,
                    'reference' => $reference,
                ];
            }

            $this->log(
                'transaction.cancelled',
                'Crypto sell cancellation recorded as a recovery case; no refund or NGN credit initiated',
                array_merge($logContext, [
                    'recovery_case_id' => $case->id,
                    'crypto_asset' => $cryptoAsset,
                    'network' => $network,
                    'crypto_amount' => $cryptoAmount,
                ])
            );

            return [
                'status' => 'cancelled',
                'recovery_required' => true,
                'recovery_case_id' => $case->id,
                'reference' => $reference,
                'reason' => $cancellationReason,
            ];
        }

        /*
         * Preserve the existing cancellation flow for non-crypto-sell
         * transactions.
         */
        if (!$reference && !$sogoId) {
            $this->log(
                'transaction.cancelled',
                'Cancellation webhook missing transaction reference and Sogo ID',
                $logContext
            );

            return ['status' => 'manual_review_required'];
        }

        $transaction = TransactionLog::where(function ($query) use ($reference, $sogoId) {
            if ($reference) {
                $query->where('transaction_reference', $reference);
            }

            if ($sogoId) {
                if ($reference) {
                    $query->orWhere('vtpass_transaction_id', $sogoId);
                } else {
                    $query->where('vtpass_transaction_id', $sogoId);
                }
            }
        })
            ->lockForUpdate()
            ->first();

        if (!$transaction) {
            throw new RetryWebhookLater(
                "Sogo cancelled transaction {$reference} not recorded locally yet"
            );
        }

        if ($transaction->status === 'successful') {
            $this->log(
                'transaction.cancelled',
                "CRITICAL: Sogo cancellation received for already successful transaction {$reference}; manual review required",
                $logContext
            );

            return ['status' => 'manual_review_required'];
        }

        if ($transaction->status === 'cancelled') {
            $this->log(
                'transaction.cancelled',
                'Cancellation ignored: transaction already cancelled',
                $logContext
            );

            return ['status' => 'duplicate_ignored'];
        }

        if (!in_array($transaction->status, self::OPEN_STATES, true)) {
            $this->log(
                'transaction.cancelled',
                "Cancellation requires manual review for {$reference}; current status is {$transaction->status}",
                $logContext
            );

            return ['status' => 'manual_review_required'];
        }

        $transaction->update([
            'status' => 'cancelled',
            'provider_response' => $data,
            'response_code' => $sogoId,
        ]);

        $this->log(
            'transaction.cancelled',
            'Sogo transaction marked cancelled; refund not assumed',
            $logContext
        );

        return [
            'status' => 'cancelled',
            'reason' => $cancellationReason,
            'recovery_required' => false,

            'after' => function () use (
                $transaction,
                $reference,
                $cancellationReason,
                $logContext
            ) {
                if ($user = $transaction->user) {
                    $message = 'Your transaction was cancelled by the provider.';

                    if ($cancellationReason) {
                        $message .= ' Reason: ' . $cancellationReason;
                    }

                    $message .= ' Please contact support if you need assistance.';

                    $this->sendNotifications($user, $message, $logContext);

                    $user->notify(
                        new SogoTransactionNotification(
                            $transaction,
                            'cancelled',
                            [
                                'reference' => $reference,
                                'cancellation_reason' => $cancellationReason,
                                'recovery_required' => false,
                            ]
                        )
                    );
                }
            },
        ];
    }public function replayEvent(int $eventId, int $maxAttempts = 10): JsonResponse
    {
        $event = DB::table('sugo_webhook_events')
            ->where('id', $eventId)
            ->first();

        if (!$event) {
            $this->log('error', 'Sogo webhook replay failed: event not found', [
                'event_id' => $eventId,
            ]);

            return response()->json([
                'message' => 'Webhook event not found',
            ], 404);
        }

        $payload = json_decode((string) $event->payload, true);

        $context = [
            'event_id' => $eventId,
            'event_name' => $event->event_name ?? null,
            'event_key' => $event->event_key ?? null,
            'reference' => $event->reference ?? null,
            'status' => $event->status,
            'attempts' => (int) $event->attempts,
            'max_attempts' => $maxAttempts,
            'payload' => is_array($payload) ? $payload : [],
        ];

        if (!in_array($event->status, ['failed', 'received'], true)) {
            $this->log('warning', 'Sogo webhook replay skipped: event is not eligible', $context);

            return response()->json([
                'message' => 'Webhook event is not eligible for replay',
                'status' => $event->status,
            ], 409);
        }

        if ((int) $event->attempts >= $maxAttempts) {
            DB::table('sugo_webhook_events')
                ->where('id', $eventId)
                ->whereIn('status', ['failed', 'received'])
                ->update([
                    'status' => 'pending_reconciliation',
                    'updated_at' => now(),
                ]);

            $this->log('error', 'Sogo webhook replay stopped: maximum attempts reached', $context);

            return response()->json([
                'message' => 'Maximum replay attempts reached. Manual reconciliation required.',
            ], 409);
        }

        if (!is_array($payload)) {
            DB::table('sugo_webhook_events')
                ->where('id', $eventId)
                ->update([
                    'status' => 'failed',
                    'last_error' => 'Stored payload is not valid JSON',
                    'last_attempt_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->log('error', 'Sogo webhook replay failed: stored payload is invalid JSON', $context);

            return response()->json([
                'message' => 'Stored webhook payload is invalid',
            ], 422);
        }

        $this->log('info', 'Sogo webhook replay started', $context);

        try {
            $response = $this->dispatchAndHandle($payload);

            $this->log(
                $response->getStatusCode() >= 400 ? 'warning' : 'info',
                'Sogo webhook replay finished',
                array_merge($context, [
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $response->getData(true),
                ])
            );

            return $response;
        } catch (\Throwable $e) {
            $this->log('error', 'Sogo webhook replay threw an exception', array_merge($context, [
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]));

            throw $e;
        }
    }


}
