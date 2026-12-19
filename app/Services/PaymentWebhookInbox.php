<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Events\PushNotificationEvent;
use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Models\NombaTransaction;
use App\Models\PlatformFee;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Settings;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use App\Notifications\NombaFundedWallet;
use App\Notifications\NombaPaymentFailed;
use App\Notifications\NombaPaymentReversed;
use App\Notifications\NombaPayoutFailed;
use App\Notifications\NombaPayoutRefunded;
use App\Notifications\NombaTransferSuccessful;
use App\Notifications\NombaVirtualAccountDepositNotification;
use App\Services\ActivityTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ───────────────────────────────────────────────────────────────────────────────────────────
 *  ONE-TIME SETUP: run this once. The table is provider-agnostic (other providers can reuse it).
 * ───────────────────────────────────────────────────────────────────────────────────────────
 *
 *  CREATE TABLE `payment_webhook_events` (
 *    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 *    `provider` VARCHAR(32) NOT NULL,
 *    `event_key` VARCHAR(191) NOT NULL,
 *    `event_type` VARCHAR(64) NOT NULL,
 *    `reference` VARCHAR(191) NULL,
 *    `request_id` VARCHAR(191) NULL,
 *    `payload` LONGTEXT NOT NULL,
 *    `status` VARCHAR(32) NOT NULL DEFAULT 'received',   -- received | processed | needs_review | failed | dead
 *    `result` VARCHAR(64) NULL,
 *    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
 *    `last_error` TEXT NULL,
 *    `last_attempt_at` TIMESTAMP NULL,
 *    `next_retry_at` TIMESTAMP NULL,
 *    `processed_at` TIMESTAMP NULL,
 *    `alerted_at` TIMESTAMP NULL,
 *    `created_at` TIMESTAMP NULL,
 *    `updated_at` TIMESTAMP NULL,
 *    PRIMARY KEY (`id`),
 *    UNIQUE KEY `uq_pwe_provider_event_key` (`provider`, `event_key`),
 *    KEY `idx_pwe_status_retry` (`status`, `next_retry_at`),
 *    KEY `idx_pwe_provider_reference` (`provider`, `reference`)
 *  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
 *
 *  STRONGLY RECOMMENDED (check for existing duplicates first). Last line of defence against a double credit:
 *  ALTER TABLE transaction_logs ADD UNIQUE KEY uq_txlog_provider_ref (provider, transaction_reference);
 *
 *  OPTIONAL SCHEDULER (routes/console.php or Console\Kernel). Covers what Nomba's ~95 min retry window cannot:
 *    Schedule::call(fn () => app(\App\Http\Controllers\v1\Webhook\NombaWebhookController::class)->reprocessStuck())
 *        ->everyMinute()->name('nomba-webhook-reprocess')->withoutOverlapping();
 *  Manual replay of a dead / needs_review event after you fix the cause (php artisan tinker):
 *    app(\App\Http\Controllers\v1\Webhook\NombaWebhookController::class)->replayEvent(123);
 *
 * ───────────────────────────────────────────────────────────────────────────────────────────
 *  HOW IT WORKS
 *   verify signature -> store event (unique provider+event_key) -> ONE db transaction { lock inbox row ->
 *   lock transaction row -> lock wallet row -> move money -> mark processed } -> post-commit notifications -> ack.
 *   Failures roll back, are recorded, and return 500/503 so Nomba retries (the old code returned 200 and lost them).
 * ───────────────────────────────────────────────────────────────────────────────────────────
 */
class NombaWebhookController extends Controller
{
    private const SUPPORTED_EVENTS = [
        'payment_success',
        'payout_success',
        'payment_failed',
        'payment_reversal',
        'payout_failed',
        'payout_refund'
    ];

    private const STATUS_MAP = [
        'payment_success' => 'success',
        'payout_success' => 'success',
        'payment_failed' => 'failed',
        'payment_reversal' => 'reversed',
        'payout_failed' => 'failed',
        'payout_refund' => 'refunded',
    ];

    const SIGNATURE_HEADER = 'nomba-signature';
    const TIMESTAMP_HEADER = 'nomba-timestamp';

    private const PROVIDER = 'nomba';
    private const INBOX_TABLE = 'payment_webhook_events';
    private const MAX_ATTEMPTS = 8;
    private const SCALE = 2;
    private const OPEN_STATES = ['pending', 'processing'];
    /** Exception code meaning "a prerequisite is not there yet: respond 503 so Nomba retries". */
    private const RETRY_LATER = 503;
    /** Inbox rows in these states are never auto-processed again. */
    private const SETTLED_STATES = ['processed', 'needs_review', 'dead'];


    public function __construct(private ActivityTracker $tracker)
    {
    }

    /* ================================================================== *
     |  ENTRY POINT
     * ================================================================== */

    /**
     * Handle Nomba webhook: verify -> store -> process -> ack
     */
    public function nombaWebhook(Request $request): Response
    {
        # 1. Authenticate BEFORE trusting or storing anything from the body
        if (!self::verifyNombaSignature($request)) {
            PaymentLogger::warning('Invalid Nomba webhook signature', [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            return response('Unauthorized', 401);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return response('Invalid payload structure', 400);
        }

        $eventType = $payload['event_type'] ?? null;
        $txId = data_get($payload, 'data.transaction.transactionId');

        PaymentLogger::log('Nomba webhook received', ['event_type' => $eventType, 'transaction_id' => $txId]);

        # 2. Signed but unusable: ack (a non-2xx would only make Nomba retry pointlessly)
        if (!in_array($eventType, self::SUPPORTED_EVENTS, true)) {
            PaymentLogger::log('Unsupported webhook event', ['event' => $eventType]);
            return response('Event not supported', 200);
        }

        if (!$txId) {
            PaymentLogger::error('Nomba webhook without transactionId', ['event' => $eventType]);
            return response('Missing transaction id', 200);
        }

        try {
            # 3. Durable store. Idempotency key = event_type + transactionId (NOT requestId: it is not documented
            #    whether requestId survives Nomba's retries).
            $eventId = $this->ingestEvent($eventType, "{$eventType}:{$txId}", $payload);

            # 4. Process. Failure => 500/503 so Nomba retries.
            $result = $this->processInboxEvent($eventId);

            return response($result['status'], $result['http']);

        } catch (Throwable $e) {
            PaymentLogger::error('Nomba webhook failed before processing', ['error' => $e->getMessage()]);
            return response('Internal server error', 500);
        }
    }

    /* ================================================================== *
     |  INBOX (idempotency, atomicity, retries)
     * ================================================================== */

    private function ingestEvent(string $eventType, string $eventKey, array $payload): int
    {
        DB::table(self::INBOX_TABLE)->insertOrIgnore([
            'provider' => self::PROVIDER,
            'event_key' => $eventKey,
            'event_type' => $eventType,
            'reference' => $this->getTransactionReference($payload),
            'request_id' => $payload['requestId'] ?? null,
            'payload' => json_encode($payload),
            'status' => 'received',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int)DB::table(self::INBOX_TABLE)
            ->where('provider', self::PROVIDER)
            ->where('event_key', $eventKey)
            ->value('id');
    }

    /**
     * Money movement and the "processed" mark commit together or not at all.
     *
     * @return array{http:int,status:string}
     */
    private function processInboxEvent(int $eventId): array
    {
        try {
            $work = DB::transaction(function () use ($eventId) {
                $row = DB::table(self::INBOX_TABLE)->where('id', $eventId)->lockForUpdate()->first();

                if (!$row) {
                    throw new \RuntimeException("Webhook inbox row {$eventId} not found");
                }

                # Duplicate / retried delivery: serialised by the row lock above, so this is race-free
                if (in_array($row->status, self::SETTLED_STATES, true)) {
                    return ['status' => 'duplicate_ignored', '_settled' => true];
                }

                $payload = json_decode($row->payload, true) ?: [];
                $work = $this->routeEvent($row->event_type, $payload);
                $review = ($work['status'] ?? '') === 'manual_review_required';

                DB::table(self::INBOX_TABLE)->where('id', $eventId)->update([
                    'status' => $review ? 'needs_review' : 'processed',
                    'result' => $work['status'] ?? 'success',
                    'attempts' => DB::raw('attempts + 1'),
                    'last_error' => null,
                    'next_retry_at' => null,
                    'last_attempt_at' => now(),
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

                return $work;
            }, 3); # re-runs the closure on deadlock; the closure is safe to re-run

        } catch (Throwable $e) {
            return $this->recordInboxFailure($eventId, $e);
        }

        if (!empty($work['_settled'])) {
            return ['http' => 200, 'status' => 'duplicate_ignored'];
        }

        # Side effects only AFTER the money is committed. A failure here never undoes or re-runs the credit.
        if (isset($work['after']) && is_callable($work['after'])) {
            try {
                ($work['after'])();
            } catch (Throwable $e) {
                PaymentLogger::error('Nomba post-commit side effect failed', [
                    'event_id' => $eventId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['http' => 200, 'status' => (string)($work['status'] ?? 'success')];
    }

    /** Runs AFTER rollback so the failure record itself survives. */
    private function recordInboxFailure(int $eventId, Throwable $e): array
    {
        $attempts = (int)DB::table(self::INBOX_TABLE)->where('id', $eventId)->value('attempts') + 1;
        $dead = $attempts >= self::MAX_ATTEMPTS;

        DB::table(self::INBOX_TABLE)->where('id', $eventId)->update([
            'status' => $dead ? 'dead' : 'failed',
            'attempts' => $attempts,
            'last_error' => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 500),
            'last_attempt_at' => now(),
            'next_retry_at' => $dead ? null : now()->addSeconds(min(30 * (2 ** $attempts), 3600)),
            'updated_at' => now(),
        ]);

        PaymentLogger::error($dead ? 'Nomba webhook event is DEAD and needs manual attention' : 'Nomba webhook event failed, will retry', [
            'event_id' => $eventId,
            'attempts' => $attempts,
            'error' => $e->getMessage(),
        ]);

        return [
            'http' => $e->getCode() === self::RETRY_LATER ? 503 : 500,
            'status' => $dead ? 'dead' : 'retry_later',
        ];
    }

    /**
     * Retry failed/stuck events and alert on dead/needs_review ones. Schedule it every minute (see top of file).
     * Covers Nomba's retry window running out, and a crash between "stored" and "processed".
     */
    public function reprocessStuck(int $limit = 200): int
    {
        $rows = DB::table(self::INBOX_TABLE)
            ->where('provider', self::PROVIDER)
            ->whereIn('status', ['received', 'failed'])
            ->where(fn($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now()))
            ->where('updated_at', '<', now()->subMinute())  # do not race a live request
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($rows as $id) {
            $this->processInboxEvent((int)$id);
        }

        $stuck = DB::table(self::INBOX_TABLE)
            ->where('provider', self::PROVIDER)
            ->whereIn('status', ['needs_review', 'dead'])
            ->whereNull('alerted_at')
            ->get();

        foreach ($stuck as $row) {
            PaymentLogger::error('Nomba webhook needs attention', [
                'event_id' => $row->id, 'type' => $row->event_type, 'reference' => $row->reference,
                'status' => $row->status, 'result' => $row->result, 'error' => $row->last_error,
            ]); # <- hook Slack / mail alerts here
            DB::table(self::INBOX_TABLE)->where('id', $row->id)->update(['alerted_at' => now()]);
        }

        return $rows->count();
    }

    /** Force-replay one event (e.g. a dead / needs_review one) after you fixed the cause. */
    public function replayEvent(int $eventId): array
    {
        DB::table(self::INBOX_TABLE)->where('id', $eventId)->where('provider', self::PROVIDER)->update([
            'status' => 'failed', 'attempts' => 0, 'next_retry_at' => null, 'alerted_at' => null, 'updated_at' => now(),
        ]);

        return $this->processInboxEvent($eventId);
    }

    /* ================================================================== *
     |  ROUTING  (runs inside the DB transaction, inbox row locked)
     *
     |  Rules enforced by every handler below:
     |   - Lock order is always: transaction row -> wallet row.
     |   - Wallet changes only while its row is locked, via atomic delta, before/after read under that lock.
     |   - Status only moves forward. Late / out-of-order events are ignored, never applied backwards.
     |   - Customers are refunded ONLY on payout_refund (Nomba's rule). payout_failed never moves money.
     |   - Refund / reversal amounts come from OUR recorded amount; the webhook amount is only cross-checked
     |     (Nomba's signature does not cover the amount).
     |   - Notifications go in 'after' closures (post-commit).
     |  Handlers return ['status' => string, 'after' => ?callable]. 'manual_review_required' parks the event.
     * ================================================================== */

    private function routeEvent(string $eventType, array $data): array
    {
        $reference = $this->getTransactionReference($data);

        if (!$reference) {
            PaymentLogger::log('No reference found in webhook payload', ['event' => $eventType]);
            return ['status' => 'ignored_invalid_payload'];
        }

        # Lock the business transaction first. Candidates cover orderReference / merchantTxRef / transactionId.
        $transaction = TransactionLog::whereIn('transaction_reference', $this->candidateReferences($data))
            ->where('provider', 'nomba')
            ->lockForUpdate()
            ->first();

        if (!$transaction) {
            if ($eventType === 'payment_success' && $this->isVirtualAccountFunding($data)) {
                return $this->handleVirtualAccountFunding($data, $reference);
            }

            # The local row may not be committed yet: 503 => Nomba retries, cron retries, then 'dead' + alert.
            throw new \RuntimeException("Nomba {$eventType}: no local transaction for {$reference} yet", self::RETRY_LATER);
        }

        return match ($eventType) {
            'payment_success' => $this->handlePaymentSuccess($transaction, $data),
            'payment_failed' => $this->handlePaymentFailed($transaction, $data),
            'payment_reversal' => $this->handlePaymentReversal($transaction, $data),
            'payout_success' => $this->handlePayoutSuccess($transaction, $data),
            'payout_failed' => $this->handlePayoutFailed($transaction, $data),
            'payout_refund' => $this->handlePayoutRefund($transaction, $data),
            default => ['status' => 'ignored_unsupported_event'],
        };
    }

    /* ================================================================== *
     |  COLLECTIONS (money IN)
     * ================================================================== */

    private function handlePaymentSuccess(TransactionLog $txn, array $data): array
    {
        if ($txn->status === 'successful') {
            return ['status' => 'duplicate_ignored'];
        }

        # open or failed (a failed card attempt can be followed by a successful one) may be credited.
        # reversed / refunded are LATER states: a late payment_success must NOT re-credit.
        if (!in_array($txn->status, [...self::OPEN_STATES, 'failed'], true)) {
            return ['status' => 'stale_ignored'];
        }

        $amount = $this->dec($this->getTransactionAmount($data));

        if (bccomp($amount, $this->dec($txn->amount), self::SCALE) !== 0) {
            PaymentLogger::error('Nomba payment_success amount differs from recorded amount', [
                'transaction_id' => $txn->id, 'recorded' => $txn->amount, 'webhook' => $amount,
            ]);
            return ['status' => 'manual_review_required'];
        }

        if ($txn->type === 'credit') {
            $wallet = $this->lockWallet($txn->wallet_id);
            if (!$wallet) {
                # never mark paid without crediting
                throw new \RuntimeException("Wallet missing for transaction {$txn->id}", self::RETRY_LATER);
            }

            [$old, $new] = $this->applyDelta($wallet, $amount);
            $txn->amount_before = $old;
            $txn->amount_after = $new;

            PaymentLogger::log('Wallet credited', [
                'wallet_id' => $wallet->id, 'amount' => $amount, 'old_balance' => $old, 'new_balance' => $new,
            ]);
        }

        $txn->status = 'successful';
        $txn->paid_at = $this->paidAt($data);
        $txn->provider_response = json_encode($data);
        $txn->save();

        $this->syncNombaTransaction($txn, $data, 'success');
        $this->processFeeTransaction($txn, $this->calculateTransactionFee('nomba', 'deposit', (float)$amount), 'nomba');

        return [
            'status' => 'success',
            'after' => function () use ($txn, $data, $amount) {
                $this->sendNotifications($txn->user, $txn, $data, 'wallet_funding_completed');
                $this->sendPushNotification(
                    $txn->user,
                    'Transaction Notification',
                    "Your account has been credited with ₦" . number_format((float)$amount, 2)
                );
            },
        ];
    }

    private function handlePaymentFailed(TransactionLog $txn, array $data): array
    {
        if ($txn->status === 'failed') {
            return ['status' => 'duplicate_ignored'];
        }

        # Only an open attempt can fail. Already successful / reversed => this event is late: ignore.
        if (!in_array($txn->status, self::OPEN_STATES, true)) {
            return ['status' => 'stale_ignored'];
        }

        $txn->update([
            'status' => 'failed',
            'provider_response' => json_encode($data),
            'reason' => $data['data']['transaction']['failureReason'] ?? 'Payment failed',
        ]);
        $this->syncNombaTransaction($txn, $data, 'failed');

        # A failed collection moved no wallet money, so there is nothing to refund
        # (the old refund branch checked status === 'pending' right after setting it to 'failed': dead code).
        return [
            'status' => 'success',
            'after' => function () use ($txn, $data) {
                $this->sendNotifications($txn->user, $txn, $data, 'payment_failed');
                $this->sendPushNotification(
                    $txn->user,
                    'Transaction Failed',
                    "Your payment of ₦" . number_format((float)$txn->amount, 2) . " could not be processed"
                );
            },
        ];
    }

    private function handlePaymentReversal(TransactionLog $txn, array $data): array
    {
        if ($txn->status === 'reversed') {
            return ['status' => 'duplicate_ignored'];
        }
        if ($txn->status === 'refunded') {
            return ['status' => 'stale_ignored'];
        }

        $amount = $this->dec($this->getTransactionAmount($data));

        # Money was credited -> take it back. Never reverse a different amount than we credited.
        if ($txn->status === 'successful' && $txn->type === 'credit') {
            $recorded = $this->dec($txn->amount);

            if (bccomp($amount, $recorded, self::SCALE) !== 0) {
                return ['status' => 'manual_review_required'];
            }

            $wallet = $this->lockWallet($txn->wallet_id);
            if (!$wallet) {
                throw new \RuntimeException("Wallet missing for reversal on transaction {$txn->id}", self::RETRY_LATER);
            }

            # The old code skipped the debit when the balance was short but still marked the payment reversed:
            # a permanent balance discrepancy. Now it parks for a human instead.
            if (bccomp($this->dec($wallet->amount), $recorded, self::SCALE) < 0) {
                PaymentLogger::error('Insufficient balance for reversal', [
                    'transaction_id' => $txn->id,
                    'wallet_balance' => $wallet->amount,
                    'reversal_amount' => $recorded,
                ]);
                return ['status' => 'manual_review_required'];
            }

            [$old, $new] = $this->applyDelta($wallet, '-' . $recorded);
            $this->recordAdjustment($txn, $wallet, 'debit', 'payment_reversal', $recorded, $old, $new, 'reversed payment');
        }
        # pending / failed => nothing was credited: just close it (a late payment_success is then ignored).

        $txn->update([
            'status' => 'reversed',
            'provider_response' => json_encode($data),
            'reason' => $data['data']['transaction']['reversalReason'] ?? 'Payment reversed',
        ]);
        $this->syncNombaTransaction($txn, $data, 'reversed');

        return [
            'status' => 'success',
            'after' => function () use ($txn, $data, $amount) {
                $this->sendNotifications($txn->user, $txn, $data, 'payment_reversed');
                $this->sendPushNotification(
                    $txn->user,
                    'Payment Reversed',
                    "Your payment of ₦" . number_format((float)$amount, 2) . " has been reversed"
                );
            },
        ];
    }

    /* ================================================================== *
     |  PAYOUTS (money OUT). The wallet was already debited when the payout was initiated.
     * ================================================================== */

    private function handlePayoutSuccess(TransactionLog $txn, array $data): array
    {
        if ($txn->status === 'successful') {
            return ['status' => 'duplicate_ignored'];
        }
        if ($txn->status === 'refunded') {
            return ['status' => 'stale_ignored']; # refund already returned the money; a late success must not undo it
        }

        # open or failed -> successful (a payout_failed followed by success means the money really left)
        $txn->update([
            'status' => 'successful',
            'paid_at' => $this->paidAt($data),
            'provider_response' => json_encode($data),
        ]);
        $this->syncNombaTransaction($txn, $data, 'success');

        return [
            'status' => 'success',
            'after' => function () use ($txn, $data) {
                $this->sendNotifications($txn->user, $txn, $data, 'external_bank_transfer_completed');

                $amount = number_format((float)$txn->amount, 2);
                $recipient = $data['data']['customer']['recipientName'] ?? 'recipient';
                $this->sendPushNotification(
                    $txn->user,
                    'Transaction Notification',
                    "₦{$amount} successfully sent to {$recipient}"
                );
            },
        ];
    }

    private function handlePayoutFailed(TransactionLog $txn, array $data): array
    {
        if ($txn->status === 'failed') {
            return ['status' => 'duplicate_ignored'];
        }
        if (!in_array($txn->status, self::OPEN_STATES, true)) {
            return ['status' => 'stale_ignored']; # already successful / refunded
        }

        # NO WALLET MOVEMENT. Nomba: refund customers only on payout_refund. The old code refunded here AND again
        # on payout_refund (double credit).
        $txn->update([
            'status' => 'failed',
            'provider_response' => json_encode($data),
            'reason' => $data['data']['transaction']['failureReason'] ?? 'Payout failed',
        ]);
        $this->syncNombaTransaction($txn, $data, 'failed');

        return [
            'status' => 'success',
            'after' => function () use ($txn, $data) {
                $this->sendNotifications($txn->user, $txn, $data, 'payout_failed');
                $this->sendPushNotification(
                    $txn->user,
                    'Transfer Failed',
                    "Your transfer of ₦" . number_format((float)$txn->amount, 2) . " could not be processed. Your refund is being processed."
                );
            },
        ];
    }

    private function handlePayoutRefund(TransactionLog $txn, array $data): array
    {
        # This guard was missing before: a refund could be credited twice.
        if ($txn->status === 'refunded') {
            return ['status' => 'duplicate_ignored'];
        }

        if ($txn->type !== 'debit') {
            return ['status' => 'manual_review_required'];
        }

        $refund = $this->dec($txn->amount); # OUR recorded amount, never the (unsigned) webhook amount

        if (bccomp($this->dec($this->getTransactionAmount($data)), $refund, self::SCALE) !== 0) {
            PaymentLogger::error('Nomba payout_refund amount differs from recorded amount', [
                'transaction_id' => $txn->id,
                'recorded' => $refund,
                'webhook' => $this->getTransactionAmount($data),
            ]);
            return ['status' => 'manual_review_required'];
        }

        $wallet = $this->lockWallet($txn->wallet_id);
        if (!$wallet) {
            throw new \RuntimeException("Wallet missing for payout refund on transaction {$txn->id}", self::RETRY_LATER);
        }

        [$old, $new] = $this->applyDelta($wallet, $refund);

        # allowed from pending / failed / successful (success followed by a bank return is legitimate)
        $txn->update([
            'status' => 'refunded',
            'provider_response' => json_encode($data),
            'reason' => $data['data']['transaction']['refundReason'] ?? 'Payout refunded',
        ]);
        $this->syncNombaTransaction($txn, $data, 'refunded');
        $this->recordAdjustment($txn, $wallet, 'credit', 'payout_refund', $refund, $old, $new, 'payout refund');

        return [
            'status' => 'success',
            'after' => function () use ($txn, $data, $refund) {
                $this->sendNotifications($txn->user, $txn, $data, 'payout_refunded');
                $this->sendPushNotification(
                    $txn->user,
                    'Transfer Refunded',
                    "Your transfer of ₦" . number_format((float)$refund, 2) . " has been refunded to your wallet"
                );
            },
        ];
    }

    /* ================================================================== *
     |  VIRTUAL ACCOUNT FUNDING (no local transaction yet)
     * ================================================================== */

    private function handleVirtualAccountFunding(array $data, string $reference): array
    {
        $amount = $this->dec($this->getTransactionAmount($data));
        if (bccomp($amount, '0', self::SCALE) <= 0) {
            return ['status' => 'ignored_invalid_payload'];
        }

        $customerEmail = $data['data']['order']['customerEmail'] ?? null;
        $alias = $data['data']['transaction']['aliasAccountNumber'] ?? null;
        $user = null;

        if (!$customerEmail && $alias) {
            # Find user by virtual account number
            $user = VirtualAccount::where('account_number', $alias)->first()?->user;
        } elseif ($customerEmail) {
            $user = User::where('email', $customerEmail)->first();
        }

        if (!$user || !$user->wallet) {
            # Money arrived at Nomba but cannot be attributed. Park + alert; do not loop on 404s.
            PaymentLogger::error('Nomba virtual account deposit cannot be attributed to a user/wallet', [
                'alias' => $alias,
                'customer_email' => $customerEmail,
                'reference' => $reference,
                'amount' => $amount,
            ]);
            return ['status' => 'manual_review_required'];
        }

        # Lock the wallet; helpers below then read the locked, fresh row.
        $wallet = $this->lockWallet($user->wallet->id);
        $user->setRelation('wallet', $wallet);

        $feeCalculation = $this->calculateTransactionFee('nomba', 'deposit', (float)$amount);

        # Check wallet tier limit before processing (for logging purposes only)
        $tierCheck = $this->checkWalletTierLimit($user, (float)$amount);

        [$old, $new] = $this->applyDelta($wallet, $amount);

        $transaction = TransactionLog::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'amount' => $amount,
            'amount_before' => $old,
            'amount_after' => $new,
            'currency' => $this->getCurrency($data),
            'description' => 'Received from ' . ($data['data']['customer']['senderName'] ?? 'External source'),
            'status' => 'successful',
            'type' => 'credit',
            'category' => 'external_bank_deposit',
            'service_type' => 'external_bank_deposit',
            'purpose' => 'wallet_funding',
            'payable_type' => 'App\\Models\\Wallet',
            'payable_id' => $wallet->id,
            'provider' => 'nomba',
            'image' => Utility::getBankLogoByCode($data['data']['customer']['bankCode'] ?? null),
            'transaction_reference' => $reference,
            'channel' => $this->getPaymentMethod($data),
            'paid_at' => now(),
            'provider_response' => json_encode([
                'data' => $data,
                'tier_check_result' => $tierCheck,
            ]),
        ]);

        $this->createNombaTransaction($transaction, $data);

        $wallet->refresh();
        $postCreditTierCheck = $this->checkWalletTierLimit($user, 0);

        PaymentLogger::log('Virtual account funded successfully', [
            'transaction_id' => $transaction->id,
            'user_id' => $user->id,
            'amount' => $amount,
            'pre_credit_tier_check' => $tierCheck,
            'post_credit_tier_check' => $postCreditTierCheck,
        ]);

        $this->processFeeTransaction($transaction, $feeCalculation, 'nomba');

        if (Settings::get('referral_status', 'inactive') === 'active') {
            $this->processReferralReward($user, $transaction, (float)$amount);
        }

        $sender = $data['data']['customer']['senderName'] ?? $data['data']['customer']['billerId'] ?? 'Someone';

        return [
            'status' => 'success',
            'after' => function () use ($user, $transaction, $data, $sender, $amount) {
                $this->sendNotifications($user, $transaction, $data, 'virtual_account_funding_completed');
                $this->sendPushNotification(
                    $user,
                    'Transaction Notification',
                    "{$sender} just sent you ₦" . number_format((float)$amount, 2)
                );
            },
        ];
    }

    /* ================================================================== *
     |  MONEY + RECORD HELPERS (the parts that make races impossible)
     * ================================================================== */

    private function lockWallet($walletId): ?Wallet
    {
        return $walletId ? Wallet::where('id', $walletId)->lockForUpdate()->first() : null;
    }

    /**
     * Atomic delta on a wallet row THIS transaction already holds locked. Returns [old, new] read under the lock,
     * so amount_before / amount_after in the ledger are always truthful.
     */
    private function applyDelta(Wallet $wallet, string $delta): array
    {
        $old = $this->dec(Wallet::where('id', $wallet->id)->value('amount'));
        Wallet::where('id', $wallet->id)->increment('amount', $delta);
        $new = $this->dec(Wallet::where('id', $wallet->id)->value('amount'));

        return [$old, $new];
    }

    /** Normalise any amount to a 2-dp decimal string (bcmath, no float drift). */
    private function dec(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '0.00';
        }
        if (is_int($v) || is_float($v)) {
            $v = number_format((float)$v, self::SCALE, '.', '');
        }
        $v = (string)$v;

        return preg_match('/^-?\d+(\.\d+)?$/', $v) ? bcadd($v, '0', self::SCALE) : '0.00';
    }

    private function paidAt(array $data): Carbon
    {
        $time = data_get($data, 'data.transaction.time');
        return $time ? Carbon::parse($time) : now();
    }

    /**
     * Records a refund (credit) or reversal (debit) in the ledger. Deterministic reference => with the unique index
     * on transaction_logs a second row is physically impossible. Replaces recordRefundTransaction().
     */
    private function recordAdjustment(
        TransactionLog $original,
        Wallet         $wallet,
        string         $type,
        string         $serviceType,
        string         $amount,
        string         $old,
        string         $new,
        string         $description
    ): void {
        TransactionLog::create([
            'user_id' => $original->user_id,
            'wallet_id' => $wallet->id,
            'type' => $type,
            # NOTE: make sure 'reversal' is an allowed category in your schema/enum.
            'category' => $type === 'credit' ? 'refund' : 'reversal',
            'amount' => $amount,
            'transaction_reference' => "{$serviceType}:{$original->transaction_reference}",
            'service_type' => $serviceType,
            'amount_before' => $old,
            'amount_after' => $new,
            'status' => 'successful',
            'provider' => 'system',
            'channel' => 'internal',
            'currency' => 'NGN',
            'description' => $description,
            'payload' => json_encode([
                'source' => 'nomba_webhook',
                'original_transaction_id' => $original->id,
                'provider' => 'system',
                'channel' => 'internal',
            ]),
        ]);
    }

    /**
     * Mirror the event into nomba_transactions. Called only by handlers that actually APPLIED the event
     * (the old code flipped this status BEFORE deciding, even for stale events). Replaces findOrCreateNombaTransaction().
     */
    private function syncNombaTransaction(TransactionLog $txn, array $data, string $status): NombaTransaction
    {
        $row = NombaTransaction::where('reference', $this->getTransactionReference($data))
            ->orWhere('transaction_id', $data['data']['transaction']['transactionId'] ?? null)
            ->lockForUpdate()
            ->first();

        if (!$row) {
            return $this->createNombaTransaction($txn, $data);
        }

        $row->update([
            'status' => $status,
            'event_type' => $data['event_type'],
            'request_id' => $data['requestId'] ?? $row->request_id, # old code read data.requestId (wrong path)
            'metadata' => json_encode($data),
        ]);

        return $row;
    }

    /** Keys the local TransactionLog may be stored under. */
    private function candidateReferences(array $data): array
    {
        return array_values(array_unique(array_filter([
            $data['data']['order']['orderReference'] ?? null,
            $data['data']['transaction']['merchantTxRef'] ?? null,
            $data['data']['transaction']['transactionId'] ?? null,
        ])));
    }

    /* ================================================================== *
     |  PAYLOAD HELPERS (unchanged apart from a duplicate ?? line removed)
     * ================================================================== */

    /**
     * Get transaction reference based on event type
     */
    private function getTransactionReference(array $data): ?string
    {
        return match ($data['event_type'] ?? null) {
            'payment_success' => $data['data']['order']['orderReference']
                ?? $data['data']['transaction']['merchantTxRef']
                ?? $data['data']['transaction']['transactionId'] ?? null,
            'payout_success' => $data['data']['transaction']['merchantTxRef']
                ?? $data['data']['transaction']['transactionId']
                ?? null,
            default => $data['data']['transaction']['transactionId']
                ?? $data['data']['transaction']['merchantTxRef']
                ?? null
        };
    }

    /**
     * Get order ID based on event type
     */
    private function getOrderId(array $data): ?string
    {
        return match ($data['event_type']) {
            'payment_success' => $data['data']['order']['orderId']
                ?? $data['data']['transaction']['transactionId']  // ✅ Fallback for VA transfers
                ?? null,

            'payout_success', 'payout_refund' => $data['data']['transaction']['transactionId'] ?? null,
            default => $data['data']['order']['orderId']
                ?? $data['data']['transaction']['transactionId']
                ?? $data['data']['id']
                ?? null
        };
    }

    /**
     * Get transaction amount from payload
     */
    private function getTransactionAmount(array $data): float
    {
        return $data['data']['transaction']['transactionAmount'] ??
            $data['data']['order']['amount']
            ?? 0;
    }

    /**
     * Get currency from payload
     */
    private function getCurrency(array $data): string
    {
        return $data['data']['order']['currency']
            ?? $data['data']['order']['cardCurrency']
            ?? 'NGN';
    }

    /**
     * Get payment method from payload
     */
    private function getPaymentMethod(array $data): ?string
    {
        if (isset($data['data']['order']['paymentMethod'])) {
            return $data['data']['order']['paymentMethod'];
        }

        # Handle different transaction types when no order object exists
        if (isset($data['data']['transaction']['type'])) {
            return match ($data['data']['transaction']['type']) {
                'vact_transfer' => 'virtual_account',
                'transfer' => 'bank_transfer',
                'online_checkout' => 'card_payment',
                default => $data['data']['transaction']['type']
            };
        }

        return $data['event_type'] === 'payout_success' ? 'bank_transfer' : null;
    }

    /**
     * Check if this is virtual account funding
     */
    private function isVirtualAccountFunding(array $data): bool
    {
        return $data['event_type'] === 'payment_success' && (
                #  Traditional virtual account funding (has order object)
                (isset($data['data']['order']['paymentMethod'])
                    && $data['data']['order']['paymentMethod'] === 'card_payment')
                ||
                #  New virtual account transfer (no order object, check transaction type)
                (isset($data['data']['transaction']['type'])
                    && $data['data']['transaction']['type'] === 'vact_transfer'
                    && !isset($data['data']['order']))
            );
    }

    /**
     * Create NombaTransaction record
     */
    private function createNombaTransaction(TransactionLog $transaction, array $data): NombaTransaction
    {
        return NombaTransaction::create([
            'transaction_id' => $data['data']['transaction']['transactionId'],
            'event_type' => $data['event_type'],
            'request_id' => $data['requestId'],
            'reference' => $this->getTransactionReference($data),
            'order_id' => $this->getOrderId($data),
            'merchant_tx_ref' => $data['data']['transaction']['merchantTxRef'] ?? null,
            'amount' => $this->getTransactionAmount($data),
            'fee' => $data['data']['transaction']['fee'] ?? 0,
            'currency' => $this->getCurrency($data),
            'payment_method' => $this->getPaymentMethod($data),
            'channel' => $data['data']['transaction']['originatingFrom'] ?? 'web',
            'transaction_type' => $data['data']['transaction']['type'],
            'status' => self::STATUS_MAP[$data['event_type']] ?? 'pending',
            'paid_at' => isset($data['data']['transaction']['time'])
                ? Carbon::parse($data['data']['transaction']['time']) : now(),
            'card_type' => $data['data']['tokenizedCardData']['cardType'] ?? null,
            'card_last4' => $data['data']['order']['cardLast4Digits']
                ?? substr($data['data']['tokenizedCardData']['cardPan'] ?? '', -4)
                    ?? null,
            'card_issuer' => $data['data']['transaction']['cardIssuer'] ?? null,
            'tokenized_card_data' => isset($data['data']['tokenizedCardData'])
                ? json_encode($data['data']['tokenizedCardData']) : null,
            'wallet_id' => $data['data']['merchant']['walletId'] ?? null,
            'merchant_user_id' => $data['data']['merchant']['userId'] ?? null,
            'wallet_balance' => $data['data']['merchant']['walletBalance'] ?? null,
            'customer_email' => $data['data']['order']['customerEmail'] ?? null,
            'customer_id' => $data['data']['order']['customerId']
                ?? $data['data']['customer']['accountNumber'] ?? null,
            'customer_data' => isset($data['data']['customer'])
                ? json_encode($data['data']['customer']) : null,
            'metadata' => json_encode($data),
            'user_id' => $transaction->user_id,
        ]);
    }

    /* ================================================================== *
     |  NOTIFICATIONS / TRACKING (unchanged; now only ever called post-commit)
     * ================================================================== */

    /**
     * Send notifications (push and in-app)
     */
    private function sendNotifications($user, TransactionLog $transaction, array $data, string $eventType): void
    {
        if (!$user) return;

        try {
            # Send in-app notification based on event type
            match ($eventType) {
                'wallet_funding_completed' => $user->notify(new NombaFundedWallet($transaction, $data)),
                'virtual_account_funding_completed' => $user->notify(new NombaVirtualAccountDepositNotification($transaction, $data)),
                'external_bank_transfer_completed' => $user->notify(new NombaTransferSuccessful($transaction, $data)),
                'payment_failed' => $user->notify(new NombaPaymentFailed($transaction, $data)),
                'payment_reversed' => $user->notify(new NombaPaymentReversed($transaction, $data)),
                'payout_failed' => $user->notify(new NombaPayoutFailed($transaction, $data)),
                'payout_refunded' => $user->notify(new NombaPayoutRefunded($transaction, $data)),
                default => null
            };

            # Track the event
            $this->trackWebhookEvent($eventType, $transaction, $data);
        } catch (\Exception $e) {
            PaymentLogger::error('Nomba webhook Notification sending failed', [
                'error' => Utility::getExceptionDetails($e)
            ]);
        }
    }

    /**
     * Send push notification safely
     */
    private function sendPushNotification($user, string $title, string $message): void
    {
        if (!$user) return;

        try {
            $options = [
                'category' => 'transaction',
            ];

            event(new PushNotificationEvent($user, $title, $message, $options));
            PaymentLogger::log("Push notification sent", ['user_id' => $user->id]);
        } catch (\Throwable $e) {
            PaymentLogger::error("Push notification failed", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Track webhook events
     */
    private function trackWebhookEvent(string $eventType, TransactionLog $transaction, array $webhookData): void
    {
        try {
            $trackingData = [
                'user_id' => $transaction->user_id,
                'transaction_id' => $transaction->id,
                'amount' => $transaction->amount,
                'provider' => 'nomba',
                'reference' => $this->getTransactionReference($webhookData),
                'status' => $transaction->status,
                'webhook_event' => $webhookData['event_type'],
                'processed_at' => now()->toISOString(),
            ];

            $description = $this->getEventDescription($eventType, $transaction, $webhookData);
            $this->tracker->track($eventType, $description, $trackingData);
        } catch (\Exception $e) {
            PaymentLogger::error('Event tracking failed', [
                'error' => $e->getMessage(),
                'transaction_id' => $transaction->id,
                'event_type' => $eventType,
            ]);
        }
    }

    /**
     * Get event description for tracking
     */
    private function getEventDescription(string $eventType, TransactionLog $transaction, array $webhookData): string
    {
        $amount = number_format($transaction->amount, 2);

        return match ($eventType) {
            'wallet_funding_completed' => "Wallet deposit of ₦{$amount} completed successfully",
            'virtual_account_funding_completed' => "Received ₦{$amount} via virtual account",
            'external_bank_transfer_completed' => "Bank transfer of ₦{$amount} completed successfully",
            default => "Transaction of ₦{$amount} processed"
        };
    }

    /* ================================================================== *
     |  FEES / TIER LIMIT / REFERRAL (unchanged: callers now hold the wallet row lock)
     * ================================================================== */

    /**
     * Create completed fee transaction record (reusable for all providers)
     */
    private function processFeeTransaction($transaction, $feeCalculation, $provider)
    {
        if (!$feeCalculation['success'] || $feeCalculation['fee'] <= 0) {
            return null;
        }

        $wallet = $transaction->user->wallet;

        # Actually deduct the fee from wallet
        $feeOldBalance = $wallet->fresh()->amount;
        $wallet->decrement('amount', $feeCalculation['fee']);
        $feeNewBalance = $wallet->fresh()->amount;

        $feeTransaction = $this->createCompletedFeeTransaction(
            $transaction->user,
            $transaction,
            $feeCalculation['fee'],
            $transaction->transaction_reference,
            $feeCalculation,
            $provider,
            $feeOldBalance,
            $feeNewBalance
        );

        PaymentLogger::log('Fee deducted and transaction created', [
            'fee_transaction_id' => $feeTransaction->id,
            'parent_transaction_id' => $transaction->id,
            'fee_amount' => $feeCalculation['fee'],
            'fee_percentage' => $feeCalculation['fee_percentage'],
            'wallet_balance_before_fee' => $feeOldBalance,
            'wallet_balance_after_fee' => $feeNewBalance
        ]);

        return $feeTransaction;
    }

    /**
     * Create completed fee transaction record (reusable for all providers)
     */
    private function createCompletedFeeTransaction($user, $mainTransaction, $feeAmount, $reference, $feeCalculation, $provider, $balanceBefore, $balanceAfter)
    {
        $feeTransaction = TransactionLog::create([
            'user_id' => $user->id,
            'wallet_id' => $user->wallet->id,
            'type' => 'debit', # Fee is a debit from user's perspective
            'amount' => $feeAmount,
            'category' => 'charges',
            'transaction_reference' => $reference,
            'service_type' => 'transaction_fee',
            'amount_before' => $balanceBefore, // Balance before fee deduction
            'amount_after' => $balanceAfter,   // Balance after fee deduction
            'status' => 'successful', # Created as successful since payment confirmed
            'provider' => $provider,
            'channel' => $provider,
            'currency' => "NGN",
            'description' => "Charges",
            'paid_at' => now(),
            'payload' => json_encode([
                'parent_transaction_id' => $mainTransaction->id,
                'fee_calculation' => $feeCalculation,
                'processed_at' => now(),
            ]),
        ]);

        # Also create record in PlatformFees table for better analytics
        PlatformFee::create([
            'transaction_id' => $mainTransaction->id,
            'user_id' => $user->id,
            'fee_amount' => $feeAmount,
            'fee_percentage' => $feeCalculation['fee_percentage'] ?? 0,
            'provider' => $provider,
            'transaction_type' => $this->getTransactionType($mainTransaction), // deposit, transfer, etc.
        ]);

        return $feeTransaction;
    }

    /**
     * Get transaction type for platform fees
     */
    private function getTransactionType($transaction): string
    {
        // Map transaction categories to platform fee types
        $typeMapping = [
            'deposit' => 'deposit',
            'transfer' => 'transfer',
            'withdrawal' => 'withdrawal',
            'payment' => 'payment',
        ];

        return $typeMapping[$transaction->category] ?? 'other';
    }

    /**
     * Calculate transaction fee based on provider, type, and amount (reusable)
     */
    private function calculateTransactionFee($provider, $type, $amount): array
    {
        try {
            $feeRule = TransactionFee::where('provider', $provider)
                ->where('type', $type)
                ->where('min', '<=', $amount)
                ->where('max', '>=', $amount)
                ->first();

            if (!$feeRule) {
                // No fee structure found - continue with zero fee
                return [
                    'success' => true,
                    'message' => "No fee structure configured for {$provider} {$type} - proceeding with zero fee",
                    'fee' => 0,
                    'fee_percentage' => 0,
                    'fee_rule_id' => null,
                ];
            }

            $fee = $feeRule->fee;

            return [
                'success' => true,
                'message' => 'Fee calculated successfully',
                'fee' => (float)$fee,
                'fee_percentage' => $feeRule->fee,
                'fee_rule_id' => $feeRule->id,
                'amount_range' => [
                    'min' => $feeRule->min,
                    'max' => $feeRule->max,
                ],
            ];
        } catch (\Exception $e) {
            # Even on error, continue with zero fee instead of stopping transaction
            PaymentLogger::error('Fee calculation error - proceeding with zero fee', [
                'provider' => $provider,
                'type' => $type,
                'amount' => $amount,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => true,
                'message' => 'Fee calculation failed - proceeding with zero fee',
                'fee' => 0,
                'fee_percentage' => 0,
                'fee_rule_id' => null,
            ];
        }
    }

    /**
     * Check if user's wallet balance exceeds their tier limit and lock wallet if necessary
     *
     * @param User $user
     * @param float $newAmount The new amount that will be added to wallet
     * @return array
     */
    private function checkWalletTierLimit($user, $newAmount = 0)
    {
        try {
            #  Get user's wallet
            $wallet = $user->wallet;
            if (!$wallet) {
                return [
                    'success' => false,
                    'message' => 'User wallet not found',
                    'wallet_locked' => false
                ];
            }

            #  Get user's tier
            $tier = $user->tier;
            if (!$tier) {
                return [
                    'success' => false,
                    'message' => 'User tier not found',
                    'wallet_locked' => false
                ];
            }

            #  Calculate potential new wallet balance
            $currentBalance = (float)$wallet->amount;
            $potentialBalance = $currentBalance + (float)$newAmount;
            $tierWalletLimit = $tier->wallet_balance !== null ? (float)$tier->wallet_balance : null;

            #  If tier has no wallet limit set, allow transaction
            if (is_null($tierWalletLimit)) {
                return [
                    'success' => true,
                    'message' => 'No wallet limit set for tier',
                    'wallet_locked' => false,
                    'current_balance' => $currentBalance,
                    'potential_balance' => $potentialBalance,
                    'tier_limit' => null
                ];
            }

            #  Check if potential balance exceeds tier limit
            if ($potentialBalance > $tierWalletLimit) {
                #  Lock the wallet
                $wallet->update([
                    'status' => 'locked',
                    'has_exceeded_limit' => true
                ]);

                PaymentLogger::log('Wallet locked due to tier limit exceeded', [
                    'user_id' => $user->id,
                    'wallet_id' => $wallet->id,
                    'tier_name' => $tier->name,
                    'tier_limit' => $tierWalletLimit,
                    'current_balance' => $currentBalance,
                    'potential_balance' => $potentialBalance,
                    'excess_amount' => $potentialBalance - $tierWalletLimit
                ]);

                return [
                    'success' => false,
                    'message' => "Wallet locked: Balance exceeds {$tier->name} tier limit of ₦" . number_format($tierWalletLimit, 2),
                    'wallet_locked' => true,
                    'current_balance' => $currentBalance,
                    'potential_balance' => $potentialBalance,
                    'tier_limit' => $tierWalletLimit,
                    'excess_amount' => $potentialBalance - $tierWalletLimit
                ];
            }

            #  Balance is within tier limit
            return [
                'success' => true,
                'message' => 'Wallet balance within tier limit',
                'wallet_locked' => false,
                'current_balance' => $currentBalance,
                'potential_balance' => $potentialBalance,
                'tier_limit' => $tierWalletLimit,
                'remaining_limit' => $tierWalletLimit - $potentialBalance
            ];

        } catch (\Exception $e) {
            PaymentLogger::log('Error checking wallet tier limit', [
                'user_id' => $user->id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => 'Error checking wallet tier limit: ' . $e->getMessage(),
                'wallet_locked' => false
            ];
        }
    }

    private function processReferralReward(User $referee, TransactionLog $transaction, float $amount): void
    {
        $referralFee = Settings::get('referral_fee', 0);
        $minimumDeposit = Settings::get('referral_minimum_deposit_amount', 0);

        try {
            # Check minimum deposit requirement
            if ($amount < $minimumDeposit) {
                PaymentLogger::log('Deposit below minimum for referral reward', [
                    'referee_id' => $referee->id,
                    'amount' => $amount,
                    'minimum_required' => $minimumDeposit
                ]);
                return;
            }

            # Check if user was referred
            $referral = Referral::where('referred_id', $referee->id)->first();

            if (!$referral) {
                PaymentLogger::log('User was not referred by anyone', [
                    'referee_id' => $referee->id
                ]);
                return;
            }

            # ✅ Use database transaction with locks to prevent race conditions
            DB::transaction(function () use ($referral, $referee, $transaction, $amount, $referralFee) {

                # Lock the referral row to prevent concurrent processing
                $lockedReferral = Referral::where('id', $referral->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedReferral) {
                    PaymentLogger::log('Referral not found during lock', [
                        'referral_id' => $referral->id
                    ]);
                    return;
                }

                # ✅ Check for existing reward with lock to prevent duplicates
                $existingReward = ReferralReward::where('referral_id', $lockedReferral->id)
                    ->lockForUpdate()
                    ->first();

                if ($existingReward) {
                    PaymentLogger::log('Referral reward already paid - skipping duplicate payment', [
                        'referral_id' => $lockedReferral->id,
                        'referee_id' => $referee->id,
                        'existing_reward_id' => $existingReward->id,
                        'already_paid_at' => $existingReward->rewarded_at,
                        'current_transaction_id' => $transaction->id,
                        'current_amount' => $amount
                    ]);
                    return;
                }

                # ✅ Additional check: ensure this specific transaction hasn't triggered a reward
                $transactionReward = ReferralReward::where('transaction_id', $transaction->id)
                    ->lockForUpdate()
                    ->first();

                if ($transactionReward) {
                    PaymentLogger::log('Transaction already processed for referral reward', [
                        'transaction_id' => $transaction->id,
                        'existing_reward_id' => $transactionReward->id
                    ]);
                    return;
                }

                # Get referrer
                $referrer = User::find($lockedReferral->referrer_id);

                if (!$referrer || !$referrer->wallet) {
                    PaymentLogger::log('Referrer or wallet not found', [
                        'referrer_id' => $lockedReferral->referrer_id,
                        'referral_id' => $lockedReferral->id
                    ]);
                    return;
                }

                # ✅ Lock the referrer's wallet to prevent concurrent balance updates
                $referrerWallet = Wallet::where('id', $referrer->wallet->id)
                    ->lockForUpdate()
                    ->first();

                if (!$referrerWallet) {
                    PaymentLogger::log('Referrer wallet not found during lock', [
                        'wallet_id' => $referrer->wallet->id
                    ]);
                    return;
                }

                $oldBalance = $referrerWallet->amount;

                # Create reward transaction
                $rewardTransaction = TransactionLog::create([
                    'user_id' => $referrer->id,
                    'wallet_id' => $referrerWallet->id,
                    'amount' => $referralFee,
                    'amount_before' => $oldBalance,
                    'amount_after' => $oldBalance + $referralFee,
                    'currency' => 'NGN',
                    'description' => "Referral bonus for {$referee->first_name} {$referee->last_name}'s first deposit",
                    'status' => 'successful',
                    'type' => 'credit',
                    'category' => 'referral_reward',
                    'service_type' => 'referral_bonus',
                    'purpose' => 'referral_reward',
                    'payable_type' => 'App\\Models\\Wallet',
                    'payable_id' => $referrerWallet->id,
                    'provider' => 'system',
                    'transaction_reference' => Utility::txRef("referral", "system"),
                    'channel' => 'referral_program',
                    'paid_at' => now(),
                    'provider_response' => json_encode([
                        'referral_id' => $lockedReferral->id,
                        'referee_transaction_id' => $transaction->id,
                        'referee_deposit_amount' => $amount,
                        'note' => 'First eligible deposit reward'
                    ])
                ]);

                # ✅ Credit the wallet
                $referrerWallet->increment('amount', $referralFee);

                #/ Create referral reward record (this should have unique constraint on referral_id)
                try {
                    $referralReward = ReferralReward::create([
                        'referrer_id' => $referrer->id,
                        'referee_id' => $referee->id,
                        'referral_id' => $lockedReferral->id,
                        'transaction_id' => $transaction->id,
                        'reward_transaction_id' => $rewardTransaction->id,
                        'reward_amount' => $referralFee,
                        'referee_deposit_amount' => $amount,
                        'status' => 'paid',
                        'rewarded_at' => now()
                    ]);

                    PaymentLogger::log('Referral reward paid successfully - FIRST TIME PAYMENT', [
                        'reward_id' => $referralReward->id,
                        'referrer_id' => $referrer->id,
                        'referee_id' => $referee->id,
                        'reward_amount' => $referralFee,
                        'referee_deposit_amount' => $amount,
                        'reward_transaction_id' => $rewardTransaction->id,
                        'referrer_old_balance' => $oldBalance,
                        'referrer_new_balance' => $referrerWallet->fresh()->amount
                    ]);

                    # Send notification to referrer
                    $this->sendPushNotification(
                        $referrer,
                        'Referral Bonus Received! 🎉',
                        "You've earned ₦" . number_format($referralFee, 2) . " referral bonus from {$referee->first_name}'s first deposit!"
                    );

                } catch (\Illuminate\Database\QueryException $e) {
                    # Handle duplicate entry error (if unique constraint exists)
                    if ($e->errorInfo[1] == 1062 || str_contains($e->getMessage(), 'Duplicate entry')) {
                        PaymentLogger::log('Referral reward already paid (caught by unique constraint)', [
                            'referral_id' => $lockedReferral->id,
                            'transaction_id' => $transaction->id,
                            'error' => $e->getMessage()
                        ]);

                        # Rollback the wallet increment since reward creation failed
                        $referrerWallet->decrement('amount', $referralFee);

                        # Mark the transaction as failed
                        $rewardTransaction->update([
                            'status' => 'failed',
                            'reason' => 'Duplicate referral reward detected'
                        ]);

                        return;
                    }

                    throw $e;
                }
            });

        } catch (\Exception $e) {
            PaymentLogger::error('Error processing referral reward', [
                'error' => $e->getMessage(),
                'referee_id' => $referee->id,
                'transaction_id' => $transaction->id
            ]);
        }
    }

    /* ================================================================== *
     |  SIGNATURE VERIFICATION
     * ================================================================== */

    /**
     * Verify a Nomba webhook request.
     * Nomba signs a colon-joined string of 8 payload fields + the nomba-timestamp header (NOT the raw body).
     * NOTE: transactionAmount / fee / customer are NOT part of the signed string, which is why handlers above
     * cross-check amounts against our own recorded amounts.
     *
     * @param Request $request
     * @return bool
     */
    public static function verifyNombaSignature(Request $request): bool
    {
        try {
            // 1. Get signature from header
            $receivedSignature = $request->header(self::SIGNATURE_HEADER);
            if (!$receivedSignature) {
                PaymentLogger::warning('Nomba webhook missing signature header');
                return false;
            }

            // 2. Get timestamp from header
            $timestamp = $request->header(self::TIMESTAMP_HEADER);
            if (!$timestamp) {
                PaymentLogger::warning('Nomba webhook missing timestamp header');
                return false;
            }

            // 3. Get webhook secret key from config
            $secretKey = config('services.nomba.webhook_secret');
            if (!$secretKey) {
                PaymentLogger::error('Nomba webhook secret not configured');
                return false;
            }

            // 4. Decode payload into array
            $data = json_decode($request->getContent(), true);
            if (!$data) {
                PaymentLogger::warning('Nomba webhook payload is not valid JSON');
                return false;
            }

            // 5. Build the string to hash according to Nomba spec
            $transactionResponseCode = $data['data']['transaction']['responseCode'] ?? '';

            // If responseCode is "null", treat as empty string
            if ($transactionResponseCode === "null") {
                $transactionResponseCode = '';
            }

            $hashingPayload = sprintf(
                "%s:%s:%s:%s:%s:%s:%s:%s:%s",
                $data['event_type'] ?? '',
                $data['requestId'] ?? '',
                $data['data']['merchant']['userId'] ?? '',
                $data['data']['merchant']['walletId'] ?? '',
                $data['data']['transaction']['transactionId'] ?? '',
                $data['data']['transaction']['type'] ?? '',
                $data['data']['transaction']['time'] ?? '',
                $transactionResponseCode,
                $timestamp
            );

            // 6. Generate HMAC-SHA256 and encode in Base64
            $calculatedSignature = base64_encode(
                hash_hmac('sha256', $hashingPayload, $secretKey, true)
            );

            // 7. Timing-safe comparison
            $isValid = hash_equals($calculatedSignature, $receivedSignature);

            if (!$isValid) {
                # Never log the computed signature or the string being hashed: that helps an attacker forge one.
                PaymentLogger::warning('Nomba webhook signature mismatch');
            }

            return $isValid;

        } catch (\Exception $e) {
            PaymentLogger::error('Error verifying Nomba webhook signature', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }
}
