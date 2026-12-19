<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Exceptions\RetryWebhookLater;
use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Models\CryptoTransaction;
use App\Models\QuidaxAccount;
use App\Models\QuidaxPaymentAddress;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\Wallet;
use App\Notifications\QuidaxDepositOnHold;
use App\Notifications\QuidaxDepositSuccessful;
use App\Notifications\QuidaxSwapFailed;
use App\Notifications\QuidaxSwapSuccessful;
use App\Notifications\QuidaxWithdrawalRejected;
use App\Notifications\QuidaxWithdrawalSuccessful;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// + your existing imports: Web3Logger, Utility, QuidaxAccount, QuidaxPaymentAddress, QuidaxWallet,
//   QuidaxTransaction, TransactionLog and the Quidax* notification classes.

/**
 * Route MUST be behind VerifyQuidaxSignature middleware (+ throttle).
 *
 * Money-safety rules enforced here:
 *  1. Every event is processed exactly once and has a tracked lifecycle in quidax_webhook_events
 *     (received -> processed | failed | pending_reconciliation). The row is registered OUTSIDE the
 *     money transaction (so failures stay visible), then locked and flipped to 'processed' INSIDE the
 *     same transaction as the balance change (so they commit or roll back together). Failures are
 *     recorded after the rollback; the quidax:reconcile-webhooks command retries them and alerts humans.
 *  2. State machine on ledger rows: money only moves on a pending -> final transition.
 *  3. Row locks always taken in the same order: event row -> quidax_transactions -> transaction_logs -> wallet.
 *  4. Balances are changed by delta (never overwritten from provider-reported balance), using bcmath strings.
 *  5. Refunds use OUR recorded amounts, never numbers from the webhook payload.
 *  6. Contradictory events (success after refund, etc.) never auto-move money: they alert for manual review.
 *  7. Notifications run after commit and can never turn a processed event into a 500.
 */
class QuidaxWebhookController extends Controller
{
    private const SCALE = 8;                          // match your DECIMAL(x, 8) columns
    private const OPEN_STATES = ['pending', 'processing'];


    public function processQuidax(Request $request): JsonResponse
    {
        Web3Logger::log('QUIDAX-WEBHOOK: Incoming request received', [
            'ip'           => $request->ip(),
            'method'       => $request->method(),
            'content_type' => $request->header('Content-Type'),
            'event'        => $request->input('event'),
            'data'        =>  $request->input('data'),
            'received_at'  => now()->toDateTimeString(),
        ]);

        $event   = $request->input('event');
        $payload = $request->input('data');

        if (!is_string($event) || !is_array($payload)) {
            Log::warning('QUIDAX-WEBHOOK: Malformed payload', [
                'event_type'   => gettype($event),
                'payload_type' => gettype($payload),
            ]);

            return response()->json(['error' => 'malformed_payload'], 400);
        }

        Web3Logger::log('Quidax webhook received', [
            'event' => $event,
            'id'    => $payload['id'] ?? null,
        ]);

        Web3Logger::log('QUIDAX-WEBHOOK: Dispatching event', [
            'event' => $event,
            'id'    => $payload['id'] ?? null,
        ]);

        return $this->dispatchEvent($event, $payload);
    }

    /** Single routing point. Also used by the reconciler to replay stored events. */
    public function dispatchEvent(string $event, array $payload): JsonResponse
    {
        $normalized = strtolower(trim($event));

        return match ($normalized) {
            'wallet.address.generated'     => $this->processAddressGeneration($payload),
            'deposit.successful'           => $this->processSuccessfulDeposit($payload),
            'wallet.updated'               => $this->processWalletUpdated($payload),
            'withdraw.successful'          => $this->processSuccessfulWithdrawal($payload),
            'withdraw.rejected'            => $this->processRejectedWithdrawal($payload),
            'swap_transaction.completed'   => $this->processSuccessfulSwap($payload),
            'swap_transaction.failed',
            'swap_transaction.reversed'    => $this->processFailedSwap($payload),
            'deposit.failed',
            'deposit.rejected',
            'deposit.on_hold'              => $this->handleDepositIssues($normalized, $payload),
            default                        => response()->json(['status' => 'acknowledged'], 200),
        };
    }

    /* ------------------------------------------------------------------ *
     |  Core: exactly-once wrapper
     * ------------------------------------------------------------------ */

    /**
     * $work runs inside the transaction and returns ['status' => string, 'after' => ?callable].
     * Throw RetryWebhookLater to roll back and ask the provider (or the reconciler) to retry.
     * Return status 'manual_review_required' to park the event as pending_reconciliation.
     */
    private function handle(string $eventKey, string $eventType, array $payload, callable $work): JsonResponse
    {
        // Phase 1: register OUTSIDE the money transaction so the record survives rollbacks.
        DB::table('quidax_webhook_events')->insertOrIgnore([
            'event_key'  => $eventKey,
            'event_type' => $eventType,
            'payload'    => json_encode($payload),
            'status'     => 'received',
            'attempts'   => 0,
            'created_at' => now(),
        ]);
        $eventId = DB::table('quidax_webhook_events')->where('event_key', $eventKey)->value('id');

        try {
            $result = DB::transaction(function () use ($eventId, $work) {
                // Phase 2: lock the event row. Concurrent duplicates queue here, then see the final status.
                $row = DB::table('quidax_webhook_events')->where('id', $eventId)->lockForUpdate()->first();

                if (in_array($row->status, ['processed', 'pending_reconciliation'], true)) {
                    return ['status' => 'duplicate_ignored'];
                }

                $result = $work();

                // Same transaction as the balance change: they commit together or not at all.
                DB::table('quidax_webhook_events')->where('id', $eventId)->update([
                    'status'          => ($result['status'] ?? '') === 'manual_review_required'
                        ? 'pending_reconciliation'
                        : 'processed',
                    'processed_at'    => now(),
                    'last_attempt_at' => now(),
                    'last_error'      => null,
                ]);

                return $result;
            }, 3); // retries only on deadlock
        } catch (\Throwable $e) {
            // Phase 3: runs AFTER the rollback, so this write sticks.
            DB::table('quidax_webhook_events')->where('id', $eventId)->update([
                'status'          => 'failed',
                'attempts'        => DB::raw('attempts + 1'),
                'last_error'      => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 500),
                'last_attempt_at' => now(),
            ]);

            Web3Logger::error("Quidax webhook {$eventKey} failed: " . $e->getMessage());

            // Never leak internals to the caller.
            return $e instanceof RetryWebhookLater
                ? response()->json(['status' => 'retry_later'], 503)
                : response()->json(['error' => 'internal_error'], 500);
        }

        // Post-commit side effects. Failure here must not cause a retry of money logic.
        if (isset($result['after']) && is_callable($result['after'])) {
            try {
                ($result['after'])();
            } catch (\Throwable $e) {
                Web3Logger::error("Post-commit notification failed for {$eventKey}: " . $e->getMessage());
            }
        }

        return response()->json(['status' => $result['status']], 200);
    }

    /* ------------------------------------------------------------------ *
     |  wallet.address.generated
     * ------------------------------------------------------------------ */


    protected function processAddressGeneration(array $data): JsonResponse
    {
        $quidaxUserId   = $data['user']['id'] ?? null;
        $addressId      = $data['id'] ?? null;
        $currency       = strtolower((string) ($data['currency'] ?? ''));
        $address        = $data['address'] ?? null;
        $network        = !empty($data['network']) ? strtolower((string) $data['network']) : null;
        $destinationTag = $data['destinationTag'] ?? null;

        if (!$quidaxUserId || !is_string($address) || $address === '' || !$this->supportedCurrency($currency)) {
            Web3Logger::error('Quidax address webhook: malformed payload.');
            return response()->json(['error' => 'malformed_payload'], 400);
        }

        return $this->handle(
            'wallet.address.generated:' . ($addressId ?? $address),
            'wallet.address.generated',
            $data,
            function () use ($quidaxUserId, $addressId, $currency, $address, $network, $destinationTag, $data) {

                $account = QuidaxAccount::where('quidax_user_id', $quidaxUserId)->first();
                if (!$account) {
                    throw new RetryWebhookLater("No account mapping yet for Quidax user {$quidaxUserId}");
                }

                // 1. Find existing record matching network OR null placeholder
                $existing = QuidaxPaymentAddress::where('user_id', $account->user_id)
                    ->where('currency', $currency)
                    ->where(function ($query) use ($network) {
                        $query->where('network', $network)
                            ->orWhereNull('network');
                    })
                    ->lockForUpdate()
                    ->first();

                if ($existing && $existing->address !== $address && !str_starts_with($existing->address, 'PENDING_')) {
                    Web3Logger::error("WARNING: deposit address changed for user #{$account->user_id} {$currency}/{$network}");
                }

                // 2. Update existing placeholder, or create new if none exists
                $attributes = [
                    'quidax_account_id' => $account->id,
                    'address'           => $address,
                    'network'           => $network, // Populate actual network string
                    'quidax_address_id' => $addressId,
                    'destination_tag'   => $destinationTag,
                    'status'            => 'ready',
                    'quidax_user_id'    => $quidaxUserId,
                    'provider_response' => $data,
                ];

                if ($existing) {
                    $existing->update($attributes);
                } else {
                    QuidaxPaymentAddress::create(array_merge([
                        'user_id'  => $account->user_id,
                        'currency' => $currency,
                    ], $attributes));
                }

                $this->lockedWallet($account->user_id, $currency);

                return ['status' => 'success'];
            }
        );
    }


    /* ------------------------------------------------------------------ *
     |  deposit.successful
     * ------------------------------------------------------------------ */

    protected function processSuccessfulDeposit(array $p): JsonResponse
    {
        $depositId    = $p['id'] ?? null;                       // provider object id = idempotency anchor
        $quidaxUserId = $p['user']['id'] ?? null;
        $currency     = strtolower((string) ($p['currency'] ?? ''));
        $amount       = $this->decimal($p['amount'] ?? null);
        $network      = strtolower((string) ($p['payment_address']['network'] ?? 'internal'));
        $address      = $p['payment_address']['address'] ?? null;
        $txHash       = $p['txid'] ?? null;

        // Acknowledge master treasury deposits (including fiat NGN top-ups) before crypto-only validation
        $masterUserId = (string) config('services.quidax.master_user_id', '');
        if ($depositId && $quidaxUserId && $masterUserId !== '' && hash_equals($masterUserId, (string) $quidaxUserId)) {
            Web3Logger::log('Quidax master treasury deposit acknowledged.', [
                'deposit_id' => $depositId,
                'currency'   => $currency,
                'amount'     => $amount,
                'type'       => $p['type'] ?? null,
            ]);

            return response()->json(['status' => 'treasury_deposit_acknowledged'], 200);
        }

        if (
            !$depositId || !$quidaxUserId || $amount === null
            || bccomp($amount, '0', self::SCALE) <= 0
            || !$this->supportedCurrency($currency)
            || ($network !== 'internal' && !$txHash)
        ) {
            Web3Logger::error('Quidax deposit webhook: malformed payload.');
            return response()->json(['error' => 'malformed_payload'], 400);
        }

        return $this->handle(
            "deposit.successful:{$depositId}",
            'deposit.successful',
            $p,
            function () use ($depositId, $quidaxUserId, $currency, $amount, $network, $address, $txHash, $p) {
                // Strict resolution by Quidax user id only (no address fallback -> no mis-crediting).
                $account = QuidaxAccount::where('quidax_user_id', $quidaxUserId)->first();
                if (!$account) {
                    Web3Logger::error("CRITICAL: deposit {$depositId} received for unmapped Quidax user {$quidaxUserId}");
                    throw new RetryWebhookLater('Unmapped Quidax user');
                }

                $quidaxTx = QuidaxTransaction::where('type', 'deposit')
                    ->where('quidax_transaction_id', $depositId)
                    ->lockForUpdate()
                    ->first();
                $log = $quidaxTx?->transactionLog()->lockForUpdate()->first();

                // Second line of defence (the first is the event key + unique indexes)
                if ($log && $log->status === 'successful') {
                    return ['status' => 'duplicate_ignored'];
                }

                // An earlier on_hold/failed record for the same deposit is UPGRADED, not duplicated.
                $wallet = $this->lockedWallet($account->user_id, $currency);
                $before = $this->decimal($wallet->amount) ?? '0.00000000';
                $after  = bcadd($before, $amount, self::SCALE);
                $providerBalance = $this->decimal($p['wallet']['balance'] ?? null);

                $walletUpdate = ['amount' => $after];
                if ($providerBalance !== null) {
                    $walletUpdate['provider_reported_balance'] = $providerBalance;
                    $walletUpdate['provider_synced_at']        = now();
                }
                $wallet->forceFill($walletUpdate)->save();

                $log = $this->writeDepositRecords(
                    $log, $quidaxTx, $account->user_id, (string) $depositId, $currency, $network,
                    $address, $txHash, $amount, $before, $after, 'successful',
                    strtoupper($currency) . ' Deposit', $p
                );

                // Reconcile any matching processing Platform Buy now that the user's crypto is actually credited
                $this->reconcileMatchingPlatformBuy($account->user_id, $currency, $amount, $address, $txHash, $p);

                Web3Logger::log("Deposit completed successful for trnx");

                $user = $account->user;
                $cleanAmount = $this->formatDisplayAmount($amount);
                return [
                    'status' => 'success',
                    'after'  => function () use ($user, $log, $p, $cleanAmount, $currency) {
                        $user?->notify(new QuidaxDepositSuccessful($log, $p));
                        if ($user) {
                            event(new \App\Events\PushNotificationEvent(
                                $user,
                                'Crypto Deposit Received',
                                "You received {$cleanAmount} " . strtoupper($currency) . ' in your wallet.',
                                ['category' => 'transaction', 'reference' => (string) $log->transaction_reference, 'type' => 'crypto_deposit']
                            ));
                        }
                    },
                ];
            }
        );
    }

    /* ------------------------------------------------------------------ *
     |  deposit.failed / deposit.on_hold  (never moves balance)
     * ------------------------------------------------------------------ */

    protected function handleDepositIssues(string $event, array $p): JsonResponse
    {
        $depositId    = $p['id'] ?? null;
        $quidaxUserId = $p['user']['id'] ?? null;
        $currency     = strtolower((string) ($p['currency'] ?? ''));
        $amount       = $this->decimal($p['amount'] ?? null);
        $network      = strtolower((string) ($p['payment_address']['network'] ?? 'internal'));
        $address      = $p['payment_address']['address'] ?? null;
        $txHash       = $p['txid'] ?? null;

        if (!$depositId || !$quidaxUserId || $amount === null || bccomp($amount, '0', self::SCALE) <= 0) {
            return response()->json(['error' => 'malformed_payload'], 400);
        }

        $status = $event === 'deposit.on_hold' ? 'on_hold' : 'failed'; // check your status enum/column

        return $this->handle(
            "{$event}:{$depositId}",
            $event,
            $p,
            function () use ($depositId, $quidaxUserId, $currency, $amount, $network, $address, $txHash, $status, $p) {

                $account = QuidaxAccount::where('quidax_user_id', $quidaxUserId)->first();
                if (!$account) {
                    throw new RetryWebhookLater('Unmapped Quidax user');
                }

                $quidaxTx = QuidaxTransaction::where('type', 'deposit')
                    ->where('quidax_transaction_id', $depositId)
                    ->lockForUpdate()
                    ->first();
                $log = $quidaxTx?->transactionLog()->lockForUpdate()->first();

                // Never downgrade a credited deposit
                if ($log && $log->status === 'successful') {
                    return ['status' => 'ignored_already_successful'];
                }

                $balance = $this->decimal(
                    QuidaxWallet::where('user_id', $account->user_id)->where('currency', $currency)->value('amount')
                ) ?? '0.00000000';

                $reason = $this->safeText($p['reason'] ?? null);
                $log = $this->writeDepositRecords(
                    $log, $quidaxTx, $account->user_id, (string) $depositId, $currency, $network,
                    $address, $txHash, $amount, $balance, $balance, $status,
                    'Inbound ' . strtoupper($currency) . " deposit {$status}" . ($reason ? " ({$reason})" : ''), $p
                );

                $user = $account->user;
                return [
                    'status' => 'success',
                    'after'  => fn () => $user->notify(new QuidaxDepositOnHold($log, $p)),
                ];
            }
        );
    }

    /* ------------------------------------------------------------------ *
     |  swap_transaction.completed
     * ------------------------------------------------------------------ */

    /**
     * ASSUMPTION (confirm against your initiation service): initiation debits the source wallet and
     * creates a PENDING log + quidax_transactions(type=swap) row. The destination credit happens
     * exactly once, on the pending -> successful transition, whichever path (HTTP or webhook) gets
     * there first under the row lock. If your HTTP path credits the destination but leaves the log
     * pending, REMOVE the credit block below or you will double-credit.
     */
    protected function processSuccessfulSwap(array $p): JsonResponse
    {
        $swapId     = $p['id'] ?? null;
        $toCurrency = strtolower((string) ($p['to_currency'] ?? ''));
        $received   = $this->decimal($p['received_amount'] ?? null);

        if (!$swapId || $received === null || bccomp($received, '0', self::SCALE) <= 0 || !$this->supportedCurrency($toCurrency, true)) {
            return response()->json(['error' => 'malformed_payload'], 400);
        }

        return $this->handle(
            "swap_transaction.completed:{$swapId}",
            'swap_transaction.completed',
            $p,
            function () use ($swapId, $toCurrency, $received, $p) {

                [$quidaxTx, $log] = $this->lockSwap(
                    (string) $swapId,
                    isset($p['swap_quotation']['id']) ? (string) $p['swap_quotation']['id'] : null
                );

                if ($log->status === 'successful') {
                    return ['status' => 'duplicate_ignored'];
                }
                if (!in_array($log->status, self::OPEN_STATES, true)) {
                    Web3Logger::error("CRITICAL: swap completed webhook {$swapId} but local status is {$log->status}. Manual review.");
                    return ['status' => 'manual_review_required'];
                }

                $fromCurrency = strtolower((string) ($quidaxTx->from_currency ?: $quidaxTx->currency));

                $destResolved = $this->resolveAndLockAccountWallet($log->user_id, $toCurrency);
                $dest         = $destResolved['wallet'];
                $before       = $this->decimal($dest->amount) ?? '0.00000000';
                $after        = bcadd($before, $received, self::SCALE);
                $dest->forceFill(['amount' => $after])->save();

                // Preserve the original source post-debit amount_after recorded at initiation
                $log->update([
                    'status'            => 'successful',
                    'provider_response' => $p,
                ]);
                $quidaxTx->update(['status' => 'successful', 'payload' => $p, 'provider_response' => $p]);

                TransactionLog::create([
                    'user_id'               => $log->user_id,
                    'wallet_id'             => $destResolved['wallet_id'],
                    'type'                  => 'credit',
                    'category'              => 'crypto_swap_credit',
                    'image'                 => Utility::getCryptoIcon($toCurrency),
                    'amount'                => $received,
                    'amount_before'         => $before,
                    'amount_after'          => $after,
                    'transaction_reference' => Utility::txRef('crypto_swap_in', 'quidax'),
                    'service_type'          => $destResolved['service_type'],
                    'status'                => 'successful',
                    'provider'              => 'quidax',
                    'channel'               => 'Blockchain',
                    'currency'              => strtoupper($toCurrency),
                    'description'           => 'Swap ' . strtoupper($fromCurrency) . ' to ' . strtoupper($toCurrency),
                    'provider_response'     => $p,
                ]);

                $user = $log->user;
                $fromAmount = ($p['from_amount'] ?? 0);
                $cleanFrom  = $this->formatDisplayAmount($fromAmount);
                $cleanTo    = $this->formatDisplayAmount($received);
                return [
                    'status' => 'success',
                    'after'  => function () use ($user, $log, $fromCurrency, $toCurrency, $fromAmount, $received, $cleanFrom, $cleanTo) {
                        $user?->notify(new QuidaxSwapSuccessful($log, $fromCurrency, $toCurrency, $fromAmount, $received));
                        if ($user) {
                            event(new \App\Events\PushNotificationEvent(
                                $user,
                                'Swap Successful',
                                "Swapped {$cleanFrom} " . strtoupper($fromCurrency) . " to {$cleanTo} " . strtoupper($toCurrency) . '.',
                                ['category' => 'transaction', 'reference' => (string) $log->transaction_reference, 'type' => 'crypto_swap']
                            ));
                        }
                    },
                ];
            }
        );
    }

    /* ------------------------------------------------------------------ *
     |  swap_transaction.failed
     * ------------------------------------------------------------------ */

    protected function processFailedSwap(array $p): JsonResponse
    {
        $swapId = $p['id'] ?? null;
        if (!$swapId) {
            return response()->json(['error' => 'malformed_payload'], 400);
        }

        return $this->handle(
            "swap_transaction.failed:{$swapId}",
            'swap_transaction.failed',
            $p,
            function () use ($swapId, $p) {

                [$quidaxTx, $log] = $this->lockSwap(
                    (string) $swapId,
                    isset($p['swap_quotation']['id']) ? (string) $p['swap_quotation']['id'] : null
                );

                if ($log->status === 'failed') {
                    return ['status' => 'duplicate_ignored'];
                }

                // The old code "reversed" a successful swap by refunding the source but KEPT the destination
                // credit = free money for the user. Never auto-reverse a settled swap: alert a human.
                if ($log->status === 'successful') {
                    Web3Logger::error("CRITICAL: swap failed webhook {$swapId} but swap already settled locally. Manual review.");
                    return ['status' => 'manual_review_required'];
                }
                if (!in_array($log->status, self::OPEN_STATES, true)) {
                    return ['status' => 'ignored'];
                }

                // Refund exactly what WE debited at initiation (local record), not payload numbers.
                $currency = strtolower((string) ($quidaxTx->from_currency ?: $quidaxTx->currency));
                $refund   = $this->decimal($log->amount) ?? '0.00000000';

                $walletResolved = $this->resolveAndLockAccountWallet($log->user_id, $currency);
                $wallet         = $walletResolved['wallet'];
                $before         = $this->decimal($wallet->amount) ?? '0.00000000';
                $after          = bcadd($before, $refund, self::SCALE);
                $wallet->forceFill(['amount' => $after])->save();

                $log->update(['status' => 'failed', 'amount_after' => $after, 'provider_response' => $p]);
                $quidaxTx->update(['status' => 'failed', 'payload' => $p, 'provider_response' => $p]);

                $this->writeReversal(
                    $log->user_id,
                    $currency,
                    $refund,
                    $before,
                    $after,
                    'Swap Refund · ' . strtoupper($currency),
                    $p,
                    $walletResolved['service_type'],
                    $walletResolved['wallet_id']
                );

                $user = $log->user;
                $toCurrency = strtolower((string) ($p['to_currency'] ?? ''));
                return [
                    'status' => 'success',
                    'after'  => fn () => $user->notify(new QuidaxSwapFailed($log, $currency, $toCurrency,  $refund)),
                ];
            }
        );
    }

    /* ------------------------------------------------------------------ *
     |  withdraw.successful
     * ------------------------------------------------------------------ */

    protected function processSuccessfulWithdrawal(array $d): JsonResponse
    {
        $reference = $d['reference'] ?? null;
        if (!is_string($reference) || $reference === '') {
            return response()->json(['error' => 'malformed_payload'], 400);
        }
        $txHash = $d['txid'] ?? null;

        return $this->handle(
            "withdraw.successful:{$reference}",
            'withdraw.successful',
            $d,
            function () use ($reference, $txHash, $d) {

                $log      = $this->lockWithdrawalLog($reference);
                $quidaxTx = QuidaxTransaction::where('reference', $reference)->lockForUpdate()->first();
                $cryptoTx = $quidaxTx?->cryptoTransaction()->lockForUpdate()->first();

                if ($log->status === 'successful') {
                    return ['status' => 'duplicate_ignored'];
                }

                // success AFTER a refund/failure = user already got money back and funds also left. Do not paper over it.
                if (!in_array($log->status, self::OPEN_STATES, true)) {
                    Web3Logger::error("CRITICAL: withdraw.successful for {$reference} but local status is {$log->status}. Manual reconciliation.");
                    return ['status' => 'manual_review_required'];
                }

                $user = $log->user;
                $isPlatformFeeSweep = $log->category === 'platform_fee_sweep';
                $isPlatformBuy      = $log->category === 'crypto_purchase' || $log->service_type === 'crypto_purchase';
                $isPlatformSale     = $log->category === 'crypto_sale' || ($quidaxTx && $quidaxTx->type === 'sell');

                if ($isPlatformFeeSweep) {
                    $providerBalance = $this->decimal($d['wallet']['balance'] ?? null);
                    $cryptoCurrency  = strtolower((string) ($d['currency'] ?? $log->currency ?? ''));
                    if ($providerBalance !== null && $cryptoCurrency !== '' && $this->supportedCurrency($cryptoCurrency)) {
                        $cw = $this->lockedWallet($log->user_id, $cryptoCurrency);
                        $cw->forceFill([
                            'provider_reported_balance' => $providerBalance,
                            'provider_synced_at'        => now(),
                        ])->save();
                    }

                    $log->update([
                        'status'            => 'successful',
                        'tx_hash'           => $txHash,
                        'provider_response' => $d,
                    ]);

                    Web3Logger::log('Quidax platform fee sweep confirmed via webhook.', [
                        'reference' => $reference,
                        'user_id'   => $log->user_id,
                        'currency'  => $cryptoCurrency,
                        'amount'    => $log->amount,
                    ]);

                    return ['status' => 'success'];
                }

                if ($isPlatformBuy) {
                    // Platform Buy withdraws from master account ('me') to user's sub-account deposit address.
                    // Keep the purchase in 'processing' until deposit.successful actually credits the user's
                    // QuidaxWallet, so a buy is never marked completed before the customer has their crypto.
                    $log->update([
                        'status'            => 'processing',
                        'tx_hash'           => $txHash ? $txHash . '-out' : $log->tx_hash,
                        'provider_response' => $d,
                    ]);
                    $quidaxTx?->update([
                        'status'            => 'processing',
                        'payload'           => $d,
                        'provider_response' => $d,
                    ]);
                    $cryptoTx?->update(['status' => 'processing']);

                    return [
                        'status' => 'awaiting_deposit_confirmation',
                    ];
                }

                // Update provider audit snapshot on user's crypto wallet without ever overwriting spendable amount.
                $providerBalance = $this->decimal($d['wallet']['balance'] ?? null);
                $cryptoCurrency  = strtolower((string) ($d['currency'] ?? $quidaxTx?->currency ?? $log->currency ?? ''));
                if ($providerBalance !== null && $cryptoCurrency !== '' && $cryptoCurrency !== 'ngn') {
                    $cryptoWallet = $this->lockedWallet($log->user_id, $cryptoCurrency);
                    $cryptoWallet->forceFill([
                        'provider_reported_balance' => $providerBalance,
                        'provider_synced_at'        => now(),
                    ])->save();
                }

                if ($isPlatformSale) {
                    $pricingMeta = [];
                    if ($cryptoTx && !empty($cryptoTx->pricing_metadata)) {
                        $pricingMeta = is_array($cryptoTx->pricing_metadata)
                            ? $cryptoTx->pricing_metadata
                            : (json_decode((string) $cryptoTx->pricing_metadata, true) ?: []);
                    }

                    $netNgnToCredit     = $this->decimal($pricingMeta['net_ngn_to_credit'] ?? null);
                    $platformProfitFiat = $this->decimal($pricingMeta['platform_profit_fiat'] ?? '0') ?? '0.00000000';

                    if (!$netNgnToCredit || bccomp($netNgnToCredit, '0', self::SCALE) <= 0) {
                        Web3Logger::error("CRITICAL: Platform sale {$reference} missing server-side net_ngn_to_credit metadata.");
                        return ['status' => 'manual_review_required'];
                    }

                    $ngnCreditRef = "sale_ngn_{$reference}";
                    $alreadyCredited = TransactionLog::where('transaction_reference', $ngnCreditRef)
                        ->where('category', 'crypto_sale_credit')
                        ->lockForUpdate()
                        ->exists();

                    if (!$alreadyCredited) {
                        $ngnWallet = $this->lockedFiatWallet($log->user_id, 'ngn');
                        $ngnBefore = $this->decimal($ngnWallet->amount) ?? '0.00000000';
                        $ngnAfter  = bcadd($ngnBefore, $netNgnToCredit, self::SCALE);

                        $ngnWallet->forceFill(['amount' => $ngnAfter])->save();

                        TransactionLog::create([
                            'user_id'               => $log->user_id,
                            'wallet_id'             => $ngnWallet->id,
                            'type'                  => 'credit',
                            'category'              => 'crypto_sale_credit',
                            'image'                 => Utility::getCryptoIcon('ngn'),
                            'charges'               => $platformProfitFiat,
                            'amount'                => $netNgnToCredit,
                            'amount_before'         => $ngnBefore,
                            'amount_after'          => $ngnAfter,
                            'transaction_reference' => $ngnCreditRef,
                            'service_type'          => 'fiat_wallet',
                            'status'                => 'successful',
                            'provider'              => 'quidax',
                            'channel'               => 'Internal',
                            'currency'              => 'NGN',
                            'description'           => strtoupper($cryptoCurrency) . ' Sale Credit',
                            'idempotency_key'       => $log->idempotency_key ? "{$log->idempotency_key}_ngn" : null,
                            'provider_response'     => $d,
                        ]);
                    }
                }

                $log->update([
                    'status'            => 'successful',
                    'tx_hash'           => $txHash ? $txHash . '-out' : $log->tx_hash,
                    'provider_response' => $d,
                ]);
                $quidaxTx?->update(['status' => 'successful', 'payload' => $d, 'provider_response' => $d]);
                $cryptoTx?->update(['status' => 'successful']);

                $saleCreditedNgn = $isPlatformSale ? ($netNgnToCredit ?? null) : null;

                return [
                    'status' => 'success',
                    'after'  => function () use ($user, $log, $d, $isPlatformSale, $saleCreditedNgn, $cryptoCurrency) {
                        $user?->notify(new QuidaxWithdrawalSuccessful($log, $d));
                        if ($user) {
                            if ($isPlatformSale && $saleCreditedNgn) {
                                $title = 'Crypto Sale Credited';
                                $body  = 'Your ' . strtoupper($cryptoCurrency) . ' sale of ₦' . number_format((float) $saleCreditedNgn, 2) . ' has been credited to your wallet.';
                                $type  = 'crypto_sale';
                            } else {
                                $cleanAmt = $this->formatDisplayAmount($d['amount'] ?? $log->amount);
                                $title    = 'Crypto Withdrawal Successful';
                                $body     = "Your withdrawal of {$cleanAmt} " . strtoupper($cryptoCurrency) . ' is complete.';
                                $type     = 'crypto_withdrawal';
                            }
                            event(new \App\Events\PushNotificationEvent(
                                $user,
                                $title,
                                $body,
                                ['category' => 'transaction', 'reference' => (string) $log->transaction_reference, 'type' => $type]
                            ));
                        }
                    },
                ];
            }
        );
    }

    /* ------------------------------------------------------------------ *
     |  withdraw.rejected
     * ------------------------------------------------------------------ */

    protected function processRejectedWithdrawal(array $d): JsonResponse
    {
        $reference = $d['reference'] ?? null;
        if (!is_string($reference) || $reference === '') {
            return response()->json(['error' => 'malformed_payload'], 400);
        }
        // Sanitised: this ends up in DB descriptions, emails and admin panels.
        $reason = $this->safeText($d['reason'] ?? null) ?: 'Transaction rejected by provider.';

        return $this->handle(
            "withdraw.rejected:{$reference}",
            'withdraw.rejected',
            $d,
            function () use ($reference, $reason, $d) {

                // Idempotency check is now INSIDE the lock (the old one ran outside = double refund race).
                $log      = $this->lockWithdrawalLog($reference);
                $quidaxTx = QuidaxTransaction::where('reference', $reference)->lockForUpdate()->first();
                $cryptoTx = $quidaxTx?->cryptoTransaction()->lockForUpdate()->first();

                if ($log->status === 'failed') {
                    return ['status' => 'duplicate_ignored'];
                }
                if (!in_array($log->status, self::OPEN_STATES, true)) {
                    // e.g. already 'successful': funds left the platform, refunding would create money.
                    Web3Logger::error("CRITICAL: withdraw.rejected for {$reference} but local status is {$log->status}. Manual review.");
                    return ['status' => 'manual_review_required'];
                }

                // Internal platform fee sweep rejection: restore unswept_platform_fees ONLY (never credit user spendable balance).
                if ($log->category === 'platform_fee_sweep') {
                    $sweepAmount = $this->decimal($log->amount) ?? '0.00000000';
                    $currency    = strtolower((string) $log->currency);
                    if ($currency !== '' && $this->supportedCurrency($currency)) {
                        $wallet  = $this->lockedWallet($log->user_id, $currency);
                        $unswept = $this->decimal($wallet->unswept_platform_fees ?? '0') ?? '0.00000000';
                        $wallet->forceFill([
                            'unswept_platform_fees' => bcadd($unswept, $sweepAmount, self::SCALE),
                        ])->save();
                    }

                    $log->update([
                        'status'            => 'failed',
                        'description'       => $log->description . " (Rejected: {$reason})",
                        'provider_response' => $d,
                    ]);

                    Web3Logger::error('Quidax platform fee sweep rejected — restored unswept_platform_fees.', [
                        'reference' => $reference,
                        'user_id'   => $log->user_id,
                        'currency'  => $currency,
                        'amount'    => $sweepAmount,
                        'reason'    => $reason,
                    ]);

                    return ['status' => 'success'];
                }

                // Refund the exact total amount WE debited at initiation (already includes fees), never payload numbers.
                $refund   = $this->decimal($log->amount) ?? '0.00000000';
                $currency = strtolower((string) $log->currency);
                $isFiat   = $currency === 'ngn' || $log->service_type === 'crypto_purchase';

                if ($isFiat) {
                    $wallet     = $this->lockedFiatWallet($log->user_id, $currency ?: 'ngn');
                    $before     = $this->decimal($wallet->amount) ?? '0.00000000';
                    $after      = bcadd($before, $refund, self::SCALE);
                    $wallet->forceFill(['amount' => $after])->save();
                    $serviceType = 'fiat_wallet';
                    $walletId    = $wallet->id;
                } else {
                    $wallet = $this->lockedWallet($log->user_id, $currency);
                    $before = $this->decimal($wallet->amount) ?? '0.00000000';
                    $after  = bcadd($before, $refund, self::SCALE);

                    $walletUpdate = ['amount' => $after];
                    $locked = $this->decimal($wallet->locked_amount) ?? '0.00000000';
                    if (bccomp($locked, '0', self::SCALE) > 0) {
                        $walletUpdate['locked_amount'] = bccomp($locked, $refund, self::SCALE) >= 0
                            ? bcsub($locked, $refund, self::SCALE)
                            : '0.00000000';
                    }

                    // Roll back unswept platform withdrawal fee if this was a user crypto withdrawal
                    if ($log->category === 'crypto_withdrawal') {
                        $platformFee = $this->decimal($log->charges ?? '0') ?? '0.00000000';
                        $unswept     = $this->decimal($wallet->unswept_platform_fees ?? '0') ?? '0.00000000';
                        if (bccomp($platformFee, '0', self::SCALE) > 0 && bccomp($unswept, '0', self::SCALE) > 0) {
                            $walletUpdate['unswept_platform_fees'] = bccomp($unswept, $platformFee, self::SCALE) >= 0
                                ? bcsub($unswept, $platformFee, self::SCALE)
                                : '0.00000000';
                        }
                    }

                    $wallet->forceFill($walletUpdate)->save();
                    $serviceType = 'crypto_wallet';
                    $walletId    = null; // transaction_logs.wallet_id FK references fiat wallets.id, not quidax_wallets.id
                }

                $log->update([
                    'status'            => 'failed',
                    'description'       => $log->description . " (Rejected: {$reason})",
                    'provider_response' => $d,
                ]);
                $quidaxTx?->update(['status' => 'failed', 'payload' => $d, 'provider_response' => $d]);
                $cryptoTx?->update(['status' => 'failed']);

                $this->writeReversal(
                    $log->user_id,
                    $currency,
                    $refund,
                    $before,
                    $after,
                    "Reversal of rejected withdrawal {$reference}",
                    $d,
                    $serviceType,
                    $walletId
                );

                $user = $log->user;
                return [
                    'status' => 'success',
                    'after'  => fn () => $user?->notify(new QuidaxWithdrawalRejected($log, $d, $reason)),
                ];
            }
        );
    }

    /* ------------------------------------------------------------------ *
     |  Helpers
     * ------------------------------------------------------------------ */

    /** Create-if-missing, then lock. Needs UNIQUE(user_id, currency). Fixes null-wallet fatal on first deposit. */
    private function lockedWallet(int $userId, string $currency): QuidaxWallet
    {
        $currency = strtolower(trim($currency));

        QuidaxWallet::firstOrCreate(
            [
                'user_id'  => $userId,
                'currency' => $currency,
            ],
            [
                'amount'        => '0.00000000',
                'locked_amount' => '0.00000000',
                'status'        => 'active',
            ]
        );

        return QuidaxWallet::where('user_id', $userId)
            ->where('currency', $currency)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockedFiatWallet(int $userId, string $currency = 'ngn'): Wallet
    {
        $currency = strtolower(trim($currency));

        return Wallet::where('user_id', $userId)
            ->where(DB::raw('LOWER(currency)'), $currency)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** @return array{wallet: Wallet|QuidaxWallet, service_type: string, wallet_id: int} */
    private function resolveAndLockAccountWallet(int $userId, string $currency): array
    {
        $currency = strtolower(trim($currency));

        if ($currency === 'ngn') {
            $wallet = $this->lockedFiatWallet($userId, 'ngn');

            return [
                'wallet'       => $wallet,
                'service_type' => 'fiat_wallet',
                'wallet_id'    => $wallet->id,
            ];
        }

        $wallet = $this->lockedWallet($userId, $currency);

        return [
            'wallet'       => $wallet,
            'service_type' => 'crypto_wallet',
            'wallet_id'    => null, // transaction_logs.wallet_id FK references fiat wallets.id, not quidax_wallets.id
        ];
    }

    /**
     * Transition a matching processing Platform Buy to 'successful' ONLY once the corresponding
     * deposit.successful webhook has credited the user's QuidaxWallet.
     */
    private function reconcileMatchingPlatformBuy(
        int $userId,
        string $currency,
        string $depositAmount,
        ?string $address,
        ?string $txHash,
        array $depositPayload
    ): void {
        $buyLog = null;

        // 1. Strongest match: exact tx_hash recorded by master withdraw.successful
        if (is_string($txHash) && $txHash !== '') {
            $buyLog = TransactionLog::where('user_id', $userId)
                ->where('category', 'crypto_purchase')
                ->where('provider', 'quidax')
                ->whereIn('status', self::OPEN_STATES)
                ->where('tx_hash', $txHash . '-out')
                ->lockForUpdate()
                ->first();
        }

        // 2. Fallback (e.g. deposit.successful arrived BEFORE withdraw.successful): match by user + currency + amount
        if (!$buyLog) {
            $candidateCryptoTx = CryptoTransaction::where('user_id', $userId)
                ->where('type', 'buy')
                ->where('service_id', strtolower($currency))
                ->whereIn('status', self::OPEN_STATES)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->first(function (CryptoTransaction $ct) use ($depositAmount) {
                    $expected = $this->decimal($ct->crypto_amount);
                    return $expected !== null && bccomp($expected, $depositAmount, self::SCALE) === 0;
                });

            if ($candidateCryptoTx && $candidateCryptoTx->quidax_transaction_id) {
                $candidateQtx = QuidaxTransaction::where('id', $candidateCryptoTx->quidax_transaction_id)
                    ->when($address, fn ($q) => $q->where(function ($inner) use ($address) {
                        $inner->where('destination_address', $address)->orWhereNull('destination_address');
                    }))
                    ->lockForUpdate()
                    ->first();

                if ($candidateQtx && $candidateQtx->transaction_log_id) {
                    $buyLog = TransactionLog::where('id', $candidateQtx->transaction_log_id)
                        ->whereIn('status', self::OPEN_STATES)
                        ->lockForUpdate()
                        ->first();
                }
            }
        }

        if (!$buyLog) {
            return;
        }

        $buyQtx = QuidaxTransaction::where('transaction_log_id', $buyLog->id)->lockForUpdate()->first();
        $buyCryptoTx = $buyQtx?->cryptoTransaction()->lockForUpdate()->first();

        $buyLog->update([
            'status'            => 'successful',
            'tx_hash'           => $buyLog->tx_hash ?: ($txHash ? $txHash . '-buy' : null),
            'provider_response' => $depositPayload,
        ]);
        $buyQtx?->update([
            'status'            => 'successful',
            'provider_response' => $depositPayload,
        ]);
        $buyCryptoTx?->update(['status' => 'successful']);
    }

    private function lockWithdrawalLog(string $reference): TransactionLog
    {
        $log = TransactionLog::where('transaction_reference', $reference)
            ->where('provider', 'quidax')
//            ->whereIn('service_type', ['crypto_wallet', 'crypto_purchase'])   // scoped: can't be used to flip fiat/other ledger rows
            ->lockForUpdate()
            ->first();

        if (!$log) {
            // Webhook can beat our own commit. Roll back the event key and let the provider retry.
            throw new RetryWebhookLater("Withdrawal reference {$reference} not found yet");
        }

        return $log;
    }


    /* ------------------------------------------------------------------ *
 |  wallet.updated
- ------------------------------------------------------------------ */


    protected function processWalletUpdated(array $p): JsonResponse
    {
        $quidaxUserId = $p['user']['id'] ?? null;
        $walletId     = $p['id'] ?? null;
        $currency     = strtolower((string) ($p['currency'] ?? ''));
        $balance      = $this->decimal($p['balance'] ?? null);
        $updatedAt    = (string) ($p['updated_at'] ?? '');

        $masterUserId = config('services.quidax.master_user_id');

        Web3Logger::log('Quidax wallet.updated: webhook received.', [
            'quidax_user_id'   => $quidaxUserId,
            'quidax_wallet_id' => $walletId,
            'currency'         => $currency,
            'has_user'         => isset($p['user']),
            'has_balance'      => array_key_exists('balance', $p),
        ]);

        if (
            !is_string($quidaxUserId)
            || $quidaxUserId === ''
            || !is_string($walletId)
            || $walletId === ''
            || $currency === ''
            || $balance === null
        ) {
            Web3Logger::error('Quidax wallet.updated: malformed payload.', [
                'quidax_user_id'   => $quidaxUserId,
                'quidax_wallet_id' => $walletId,
                'currency'         => $currency,
                'balance_is_valid' => $balance !== null,
            ]);

            return response()->json([
                'error' => 'malformed_payload',
            ], 400);
        }

        // Unique per wallet state snapshot so subsequent balance changes are not dropped as duplicates
        $eventKey = "wallet.updated:{$walletId}:{$updatedAt}:{$balance}";

        $isMasterAccount = is_string($masterUserId)
            && $masterUserId !== ''
            && hash_equals($masterUserId, $quidaxUserId);

        /*
         * 1. Master-account wallets (monitoring snapshot only — supports crypto & fiat NGN)
         */
        if ($isMasterAccount) {
            if (!$this->supportedCurrency($currency, true)) {
                Web3Logger::log('Quidax master wallet.updated: ignoring unsupported currency.', [
                    'quidax_user_id'   => $quidaxUserId,
                    'quidax_wallet_id' => $walletId,
                    'currency'         => $currency,
                ]);

                return response()->json(['status' => 'acknowledged'], 200);
            }

            return $this->handle(
                $eventKey,
                'wallet.updated',
                $p,
                function () use ($quidaxUserId, $walletId, $currency, $balance) {
                    $masterWallet = \App\Models\QuidaxMasterWallet::query()
                        ->where('quidax_wallet_id', $walletId)
                        ->where('quidax_user_id', $quidaxUserId)
                        ->lockForUpdate()
                        ->first();

                    if (!$masterWallet) {
                        // Master fiat wallets (e.g. NGN) may not have a synced snapshot row — acknowledge cleanly
                        if (!$this->supportedCurrency($currency)) {
                            Web3Logger::log('Quidax master wallet.updated: fiat wallet acknowledged (no snapshot row).', [
                                'quidax_user_id'   => $quidaxUserId,
                                'quidax_wallet_id' => $walletId,
                                'currency'         => $currency,
                                'balance'          => $balance,
                            ]);

                            return ['status' => 'acknowledged'];
                        }

                        Web3Logger::error('Quidax master wallet.updated: wallet snapshot not found.', [
                            'quidax_user_id'   => $quidaxUserId,
                            'quidax_wallet_id' => $walletId,
                            'currency'         => $currency,
                        ]);

                        throw new RetryWebhookLater(
                            "No synchronized master wallet snapshot for Quidax wallet {$walletId}"
                        );
                    }

                    if (strtolower((string) $masterWallet->currency) !== $currency) {
                        throw new \RuntimeException(
                            'Quidax master wallet currency does not match its synchronized snapshot.'
                        );
                    }

                    $masterWallet->forceFill([
                        'balance'             => $balance,
                        'provider_updated_at' => now(),
                    ])->save();

                    return ['status' => 'success'];
                }
            );
        }

        // Customer sub-account non-crypto wallets (e.g. NGN fiat) are tracked locally in `wallets`, not `quidax_wallets`
        if (!$this->supportedCurrency($currency)) {
            Web3Logger::log('Quidax wallet.updated: ignoring non-crypto customer wallet update.', [
                'quidax_user_id'   => $quidaxUserId,
                'quidax_wallet_id' => $walletId,
                'currency'         => $currency,
            ]);

            return response()->json(['status' => 'acknowledged'], 200);
        }

        /*
         * 2. Customer wallets (snapshot + drift audit ONLY — never mutates spendable `amount`)
         */
        return $this->handle(
            $eventKey,
            'wallet.updated',
            $p,
            function () use ($quidaxUserId, $walletId, $currency, $balance) {
                $account = QuidaxAccount::where('quidax_user_id', $quidaxUserId)->first();

                if (!$account) {
                    Web3Logger::log('Quidax wallet.updated: local account mapping not found.', [
                        'quidax_user_id'   => $quidaxUserId,
                        'quidax_wallet_id' => $walletId,
                        'currency'         => $currency,
                    ]);

                    throw new RetryWebhookLater(
                        "No account mapping yet for Quidax user {$quidaxUserId}"
                    );
                }

                $wallet = $this->lockedWallet($account->user_id, $currency);

                // Only update provider audit columns — leave $wallet->amount untouched
                $wallet->forceFill([
                    'provider_reported_balance' => $balance,
                    'provider_synced_at'        => now(),
                ])->save();

                $localBalance = $this->decimal($wallet->amount) ?? '0.00000000';
                $diff         = bcsub($localBalance, $balance, self::SCALE);

                if (bccomp($diff, '0', self::SCALE) !== 0) {
                    Web3Logger::error('Quidax wallet.updated: BALANCE DRIFT DETECTED.', [
                        'local_user_id'    => $account->user_id,
                        'local_wallet_id'  => $wallet->id,
                        'currency'         => $currency,
                        'local_balance'    => $localBalance,
                        'provider_balance' => $balance,
                        'difference'       => $diff,
                    ]);
                } else {
                    Web3Logger::log('Quidax wallet.updated: local and provider balances match.', [
                        'local_user_id'   => $account->user_id,
                        'local_wallet_id' => $wallet->id,
                        'currency'        => $currency,
                    ]);
                }

                return ['status' => 'success'];
            }
        );
    }


    /** @return array{0: QuidaxTransaction, 1: TransactionLog} */
    private function lockSwap(string $swapId, ?string $quotationId = null): array
    {
        $ids = array_values(array_unique(array_filter([$swapId, $quotationId])));

        $tx = QuidaxTransaction::where('type', 'swap')
            ->whereIn('quidax_transaction_id', $ids)
            ->lockForUpdate()
            ->first();

        if (!$tx) {
            throw new RetryWebhookLater("Swap {$swapId} not recorded locally yet");
        }

        $log = $tx->transactionLog()->lockForUpdate()->first();
        if (!$log) {
            throw new \LogicException("Swap {$swapId} has no ledger row");
        }

        return [$tx, $log];
    }

    private function writeDepositRecords(
        ?TransactionLog $log, ?QuidaxTransaction $tx, int $userId, string $depositId, string $currency,
        string $network, ?string $address, ?string $txHash, string $amount, string $before, string $after,
        string $status, string $description, array $p, ?int $walletId = null
    ): TransactionLog {
        $logData = [
            'status'            => $status,
            'amount'            => $amount,
            'amount_before'     => $before,
            'amount_after'      => $after,
            'tx_hash'           => ($txHash ?? $depositId) . '-in',
            'description'       => $description,
            'payload'           => $p,
            'provider_response' => $p,
        ];

        if ($walletId !== null) {
            $logData['wallet_id'] = $walletId;
        }

        if ($log && $tx) {
            $log->update($logData);
            $tx->update([
                'status' => $status, 'payload' => $p, 'provider_response' => $p, 'narration' => $description,
            ]);
            return $log;
        }

        $log = TransactionLog::create($logData + [
                'user_id'               => $userId,
                'wallet_id'             => $walletId,
                'type'                  => 'credit',
                'category'              => 'crypto_deposit',
                'image'                 =>  Utility::getCryptoIcon($currency),
                'transaction_reference' => Utility::txRef('crypto', 'quidax'),
                'service_type'          => 'crypto_wallet',
                'provider'              => 'quidax',
                'channel'               => 'Blockchain',
                'currency'              => strtoupper($currency),
                'network'               => strtoupper($network),
            ]);

        QuidaxTransaction::create([
            'transaction_log_id'    => $log->id,
            'reference'             => $log->transaction_reference,
            'quidax_transaction_id' => $depositId,
            'type'                  => 'deposit',
            'amount'                => $amount,
            'currency'              => $currency,
            'network'               => strtolower($network),
            'destination_address'   => $address,
            'status'                => $status,
            'narration'             => $description,
            'payload'               => $p,
        ]);

        return $log;
    }

    private function writeReversal(
        int $userId,
        string $currency,
        string $amount,
        string $before,
        string $after,
        string $description,
        array $p,
        string $serviceType = 'crypto_wallet',
        ?int $walletId = null
    ): void {
        TransactionLog::create([
            'user_id'               => $userId,
            'wallet_id'             => $walletId,
            'type'                  => 'credit',
            'category'              => 'crypto_reversal',
            'amount'                => $amount,
            'amount_before'         => $before,
            'amount_after'          => $after,
            'transaction_reference' => Utility::txRef('crypto_rev', 'quidax'),
            'service_type'          => $serviceType,
            'image'                 => Utility::getCryptoIcon($currency),
            'status'                => 'successful',
            'provider'              => 'quidax',
            'channel'               => $serviceType === 'fiat_wallet' ? 'Internal Wallet' : 'Blockchain',
            'currency'              => strtoupper($currency),
            'description'           => $description,
            'provider_response'     => $p,
        ]);
    }

    /** Strict decimal-string parser. Returns null for anything that isn't a plain positive-format number. */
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

    /** config/crypto.php => ['wallets' => [...], 'fiat' => [...]]. Empty list = reject everything (fail closed). */
    private function supportedCurrency(string $currency, bool $allowFiat = false): bool
    {
        if ($currency === '') {
            return false;
        }

        $wallets = (array) config('crypto.wallets', []);
        $supportedServiceIds = array_map('strtolower', array_column($wallets, 'serviceID'));

        if ($allowFiat) {
            $fiat = (array) config('crypto.fiat', []);
            $supportedServiceIds = array_merge(
                $supportedServiceIds,
                array_map('strtolower', array_column($fiat, 'serviceID'))
            );
        }

        return in_array(strtolower($currency), $supportedServiceIds, true);
    }

    private function formatDisplayAmount(mixed $v): string
    {
        $str = trim((string) $v);
        if ($str === '') {
            return '0';
        }
        if (!str_contains($str, '.')) {
            return $str;
        }
        $trimmed = rtrim(rtrim($str, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    private function safeText(mixed $v, int $max = 255): ?string
    {
        if (!is_string($v) || $v === '') {
            return null;
        }
        return mb_substr(trim(strip_tags($v)), 0, $max);
    }
}
