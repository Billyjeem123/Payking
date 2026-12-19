<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Events\PushNotificationEvent;
use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Models\KoraPayTransaction;
use App\Models\PlatformFee;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Settings;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use App\Notifications\KoraPayTransferReversed;
use App\Notifications\KoraPayTransferSuccessful;
use App\Notifications\KoraPayVirtualAccountDepositNotification;
use App\Services\ActivityTracker;
use App\Services\KoraPayService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;


class KoraPayWebhookController extends Controller
{
    private const SUPPORTED_EVENTS = [
        'transfer.success',
        'transfer.failed',
        'charge.success',
    ];

    private const STATUS_MAP = [
        'Completed' => 'success',
        'Pending' => 'pending',
        'Failed' => 'failed',
        'Reversed' => 'reversed',
    ];

    private KoraPayService $service;

    private ActivityTracker $tracker;

    public function __construct( KoraPayService $service, ActivityTracker $tracker)
    {
        $this->service = $service;
        $this->tracker = $tracker;
    }


    /**
     * Handle Korapay webhook
     */
    public function KoraPayWebhook(Request $request): Response
    {
        try {
            $payload = $request->all();

            if (empty($payload)) {
                $payload = json_decode($request->getContent(), true);
            }

            PaymentLogger::log("KoraPay webhook received", $payload ?? []);

            if (!is_array($payload) || empty($payload)) {
                PaymentLogger::error('KoraPay webhook invalid payload');
                return response('Invalid payload', 400);
            }

            #  CRITICAL: Verify KoraPay webhook signature FIRST (fail-closed)
            if (!self::verifyKorapaySignature($request)) {
                PaymentLogger::warning('Unauthorized KoraPay webhook attempt.');
                return response('Invalid signature', 401);
            }

            $validatedData = $this->validateWebhookPayload($payload);

            if (!$validatedData) {
                return response('Invalid payload structure', 400);
            }

            if (!in_array($validatedData['event'], self::SUPPORTED_EVENTS)) {
                return response('Event not supported', 200);
            }

            $result = DB::transaction(fn() => $this->processWebhook($validatedData));

            return response(
                $result['message'],
                $result['success'] ? 200 : ($result['status_code'] ?? 500)
            );

        } catch (\Exception $e) {

            PaymentLogger::error('Korapay webhook processing failed', [
                'error' => $e->getMessage()
            ]);

            return response('Internal server error', 200);
        }
    }


    /**
     * Get transaction reference based on event type
     */
    private function getTransactionReference(array $data): ?string
    {
        return $data['data']['reference']
            ?? null;
    }

    /**
     * Get transaction ID
     */
    private function getTransactionId(array $data): ?string
    {
        return $data['data']['reference'] ?? null;
    }

    /**
     * Get transaction amount from payload
     */
    private function getTransactionAmount(array $data): float
    {
        return (float)($data['data']['amount'] ?? 0);
    }

    /**
     * Get payment method from payload
     */
    private function getPaymentMethod(array $data): string
    {
        if ($data['type'] === 'virtualAccount.transfer') {
            return 'virtual_account';
        }

        return match ($data['data']['providerChannel'] ?? '') {
            'NIP' => 'bank_transfer_nip',
            'TRANSFER' => 'bank_transfer',
            'IBS' => 'internal_transfer',
            default => 'bank_transfer'
        };
    }

    /**
     * Validate webhook payload structure
     */
    private function validateWebhookPayload(array $input): ?array
    {
        if (!isset($input['event'])) {
            PaymentLogger::error('KoraPay webhook missing required fields', [
                'payload' => $input
            ]);
            return null;
        }

        PaymentLogger::log('KoraPay webhook payload validated', [
            'type'           => $input['event'],
            'transaction_id' => $input['data']['reference'] ?? 'unknown'
        ]);

        return $input;
    }


    /**
     * Process webhook based on event type
     * @throws \Exception
     */
    private function processWebhook(array $data): array
    {

        $reference = $this->getTransactionReference($data);
        $transactionId = $this->getTransactionId($data);
        $type = $data['event'];


        if (!$reference && !$transactionId) {
            PaymentLogger::error('No reference or transaction ID found in webhook', ['event' => $eventType]);
            return ['success' => false, 'message' => 'No transaction reference found', 'status_code' => 400];
        }

        # Check for idempotency using Korapay transaction ID
        if ($this->isAlreadyProcessed($transactionId)) {
            PaymentLogger::log('Webhook already processed', [
                'transaction_id' => $transactionId,
                'reference' => $reference,
                'event' => $type
            ]);
            return ['success' => true, 'message' => 'Already processed'];
        }

        # Route to appropriate handler based on event type
        return match ($type) {
            'transfer.failed' => $this->handleReversal($data),
            'account.credit'          => $this->handleRevenueCredit($data),
            'transfer.success' => $this->processOutboundDebit($data),
            'charge.success'  => $this->handleVirtualAccountTransfer($data),
            default => ['success' => false, 'message' => 'Unhandled event type', 'status_code' => 400]
        };
    }

    /**
     * Check if webhook has already been processed
     */
    private function isAlreadyProcessed(string $transactionId): bool
    {
        return KoraPayTransaction::where('merchant_reference', $transactionId)
            ->where('status', 'processing')
            ->exists();
    }


    private function handleVirtualAccountTransfer(array $data, $type = 'regular'): array
    {
        $amount = (float) ($data['data']['amount'] ?? 0);
        $reference = $data['data']['reference'] ?? null;
        $transactionId = $data['data']['reference'] ?? null;

        $virtualAccountDetails = $data['data']['virtual_bank_account_details']['virtual_bank_account'] ?? [];
        $creditAccountNumber = $virtualAccountDetails['account_number'] ?? null;
        $payerDetails = $data['data']['virtual_bank_account_details']['payer_bank_account'] ?? [];
        $payerName = $payerDetails['account_name'] ?? 'External source';

        if (($data['data']['status'] ?? '') !== 'success') {
            PaymentLogger::log('Korapay virtual account transfer not successful yet', [
                'status'    => $data['data']['status'] ?? 'unknown',
                'reference' => $reference
            ]);
            return ['success' => true, 'message' => 'Transaction status not successful'];
        }

        if ($amount <= 0 || !$reference) {
            PaymentLogger::error('Invalid Korapay deposit payload', ['amount' => $amount, 'reference' => $reference]);
            return ['success' => false, 'message' => 'Invalid transaction payload', 'status_code' => 400];
        }

        $virtualAccount = VirtualAccount::where('account_number', $creditAccountNumber)->first();

        if (!$virtualAccount || !$virtualAccount->user) {
            PaymentLogger::error('Korapay virtual account or user not found', [
                'credit_account_number' => $creditAccountNumber,
                'reference'             => $reference
            ]);
            return ['success' => false, 'message' => 'Virtual account or user not found', 'status_code' => 404];
        }

        $user = $virtualAccount->user;

        if (!$user->wallet) {
            PaymentLogger::error('User wallet not found for Korapay funding', [
                'user_id'   => $user->id,
                'reference' => $reference
            ]);
            return ['success' => false, 'message' => 'User wallet not found', 'status_code' => 404];
        }

        $lockKey = "wallet_lock_user_{$user->id}";
        $lock = Cache::lock($lockKey, 30);

        if (!$lock->block(5)) {
            PaymentLogger::warning('Could not acquire wallet lock for Korapay virtual account funding', [
                'user_id'        => $user->id,
                'transaction_id' => $transactionId,
                'reference'      => $reference,
            ]);
            return ['success' => false, 'message' => 'Another transaction is in progress. Please wait and try again.'];
        }

        try {
            return DB::transaction(function () use ($user, $amount, $reference, $payerName, $data, $type) {

                # 1. Idempotency check inside DB transaction lock
                $existing = TransactionLog::where('transaction_reference', $reference)->first();
                if ($existing) {
                    PaymentLogger::log('Duplicate Korapay webhook ignored', ['reference' => $reference]);
                    return ['success' => true, 'message' => 'Transaction already processed'];
                }

                # 2. Lock MySQL wallet row exclusively
                $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

                $feeCalculation = $this->calculateTransactionFee('korapay', 'deposit', $amount);
                $feeAmount = (float) ($feeCalculation['fee'] ?? 0);
                $tierCheck = $this->checkWalletTierLimit($user, $amount);

                # 3. Pre-calculate deterministic ledger snapshots
                $startingBalance = (float) $wallet->amount;
                $balanceAfterCredit = $startingBalance + $amount;
                $finalBalance = $balanceAfterCredit - $feeAmount;

                # 4. Perform atomic net credit
                $netAmountToAdd = $amount - $feeAmount;
                Wallet::where('id', $wallet->id)->update([
                    'amount' => DB::raw('amount + ' . $netAmountToAdd)
                ]);

                # 5. Create Main Deposit TransactionLog
                $transaction = TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => $wallet->id,
                    'amount'                => $amount,
                    'amount_before'         => $startingBalance,
                    'amount_after'          => $balanceAfterCredit,
                    'currency'              => 'NGN',
                    'description'           => 'Received from ' . $payerName,
                    'status'                => 'successful',
                    'type'                  => 'credit',
                    'category'              => 'external_bank_deposit',
                    'service_type'          => 'external_bank_deposit',
                    'purpose'               => 'wallet_funding',
                    'payable_type'          => Wallet::class,
                    'payable_id'            => $wallet->id,
                    'provider'              => 'korapay',
                    'image'                 => null,
                    'transaction_reference' => $reference,
                    'channel'               => 'bank_transfer',
                    'paid_at'               => isset($data['data']['transaction_date'])
                        ? \Carbon\Carbon::parse($data['data']['transaction_date'])
                        : now(),
                    'provider_response'     => [
                        'data'              => $data,
                        'tier_check_result' => $tierCheck
                    ]
                ]);

                $this->createKorapayTransaction($transaction, $data);

                # 6. Record Fee Log (if fee > 0)
                if ($feeAmount > 0) {
                    $this->processFeeTransactionOnly(
                        $transaction,
                        $feeCalculation,
                        'korapay',
                        $balanceAfterCredit, # fee amount_before
                        $finalBalance        # fee amount_after
                    );
                }

                PaymentLogger::log('Korapay virtual account funded successfully', [
                    'transaction_id' => $transaction->id,
                    'type'           => $type,
                    'user_id'        => $user->id,
                    'gross_amount'   => $amount,
                    'fee'            => $feeAmount,
                    'net_amount'     => $netAmountToAdd,
                    'reference'      => $reference,
                ]);

                # Process referral if active
                $isActivated = Settings::get('referral_status', 'inactive');
                if ($isActivated === 'active') {
                    $this->processReferralReward($user, $transaction, $amount);
                }

                # Notifications
                $this->sendNotifications($user, $transaction, $data, 'virtual_account_funding_completed');
                $this->sendPushNotification(
                    $user,
                    'Transaction Notification',
                    "{$payerName} just sent you ₦" . number_format($amount, 2)
                );

                return ['success' => true, 'type' => $type, 'message' => 'Virtual account funded successfully'];
            });

        } catch (\Throwable $e) {
            PaymentLogger::error('Exception during Korapay virtual account funding engine execution', [
                'user_id'   => $user->id,
                'reference' => $reference,
                'error'     => $e->getMessage(),
            ]);
            throw $e;

        } finally {
            $lock->release();
        }
    }
    /**
     * Isolated logic strictly for handling Outbound transfers/debits
     */
    private function processOutboundDebit(array $data): array
    {
        $amount = $this->getTransactionAmount($data);
        $reference = $this->getTransactionReference($data);
        $transactionId = $this->getTransactionId($data);

        if (!$reference) {
            PaymentLogger::error('Korapay outbound debit webhook missing reference');
            return ['success' => false, 'message' => 'No reference found', 'status_code' => 400];
        }

        $lockKey = "korapay_debit_{$reference}";

        return Cache::lock($lockKey, 60)->block(10, function () use ($data, $reference, $transactionId, $amount) {

            # 1. Locate the original transaction log
            $transaction = TransactionLog::where('transaction_reference', $reference)
                ->where('provider', 'korapay')
                ->first();

            if (!$transaction) {
                PaymentLogger::error('Transaction log not found for outbound transfer webhook', [
                    'reference'      => $reference,
                    'transaction_id' => $transactionId
                ]);
                return ['success' => false, 'message' => 'Transaction not found', 'status_code' => 404];
            }

            # 2. Strict Idempotency Check (handles both 'success' and 'successful')
            if (in_array(strtolower($transaction->status), ['success', 'successful'])) {
                PaymentLogger::log('Outbound transfer already processed, skipping', ['reference' => $reference]);
                return ['success' => true, 'message' => 'Transfer already processed'];
            }

            # 3. Commit state updates
            $transaction->update([
                'status'            => 'success',
                'paid_at'           => now(),
                'provider_response' => $data
            ]);

            # 4. Synchronize Korapay tracking table
            $korapayTransaction = $this->findOrCreateKorapayTransaction($transaction, $data);
            $korapayTransaction->update(['status' => 'success']);

            # 5. Disseminate alerts
            $this->sendNotifications($transaction->user, $transaction, $data, 'external_bank_transfer_completed');

            $recipientName = $data['data']['destination']['customer']['name']
                ?? $data['data']['destination']['account_name']
                ?? 'recipient';

            $this->sendPushNotification(
                $transaction->user,
                'Debit Notification',
                "₦" . number_format($amount, 2) . " successfully sent to {$recipientName}"
            );

            PaymentLogger::log('Outbound transfer webhook processed successfully', [
                'transaction_id' => $transaction->id,
                'amount'         => $amount,
                'reference'      => $reference
            ]);

            return ['success' => true, 'message' => 'Transfer completed successfully'];
        });
    }

    /**
     * Handle payment reversal
     */

    private function handleReversal(array $data): array
    {
        $amount = (float) $this->getTransactionAmount($data);
        $reference = $this->getTransactionReference($data);
        $transactionId = $this->getTransactionId($data);

        if (!$reference) {
            PaymentLogger::error('Korapay reversal webhook missing reference');
            return ['success' => false, 'message' => 'No reference found', 'status_code' => 400];
        }

        $lockKey = "korapay_reversal_{$reference}";

        return Cache::lock($lockKey, 60)->block(10, function () use ($data, $reference, $transactionId, $amount) {

            return DB::transaction(function () use ($data, $reference, $transactionId, $amount) {

                # 1. Locate the original transaction
                $transaction = TransactionLog::where('transaction_reference', $reference)
                    ->where('provider', 'korapay')
                    ->first();

                if (!$transaction) {
                    PaymentLogger::error('Original transaction not found for reversal', [
                        'reference'      => $reference,
                        'transaction_id' => $transactionId
                    ]);
                    return ['success' => false, 'message' => 'Original transaction not found', 'status_code' => 404];
                }

                # 2. Strict Idempotency Check
                if (in_array(strtolower($transaction->status), ['reversed', 'refunded', 'failed'])) {
                    PaymentLogger::log('Reversal already processed, skipping', [
                        'reference'      => $reference,
                        'transaction_id' => $transaction->id
                    ]);
                    return ['success' => true, 'message' => 'Reversal already processed'];
                }

                # 3. Update main transaction log status
                $transaction->update([
                    'status'            => 'reversed',
                    'provider_response' => $data,
                ]);

                # 4. Update Korapay audit record safely
                $korapayTx = KoraPayTransaction::where('merchant_reference', $reference);
                if ($transactionId) {
                    $korapayTx->orWhere('korapay_reference', $transactionId);
                }
                $korapayTransaction = $korapayTx->first();

                if ($korapayTransaction) {
                    $korapayTransaction->update(['status' => 'reversed']);
                }

                # 5. Lock MySQL wallet row exclusively for atomic refund
                if ($transaction->type === 'debit') {
                    $wallet = Wallet::where('id', $transaction->wallet_id)->lockForUpdate()->first();

                    if ($wallet) {
                        $refundAmount = $amount > 0 ? $amount : (float) $transaction->amount;
                        $startingBalance = (float) $wallet->amount;
                        $endingBalance = $startingBalance + $refundAmount;

                        # Atomically credit principal back to user's wallet
                        Wallet::where('id', $wallet->id)->update([
                            'amount' => DB::raw('amount + ' . $refundAmount)
                        ]);

                        # Record Refund Log with explicit sequential snapshot
                        $this->recordRefundTransaction(
                            $transaction,
                            $wallet,
                            'payment_reversal',
                            $refundAmount,
                            $startingBalance,
                            $endingBalance,
                            $data
                        );

                        PaymentLogger::log('Wallet balance safely refunded following Korapay reversal', [
                            'transaction_id' => $transaction->id,
                            'refund_amount'  => $refundAmount,
                            'starting_bal'   => $startingBalance,
                            'ending_bal'     => $endingBalance
                        ]);
                    }
                }

                # 6. Notifications
                $this->sendNotifications($transaction->user, $transaction, $data, 'payment_reversed');
                $this->sendPushNotification(
                    $transaction->user,
                    'Payment Reversed',
                    "Your payment of ₦" . number_format($amount, 2) . " has been reversed"
                );

                PaymentLogger::log('Payment reversal processed successfully', [
                    'transaction_id' => $transaction->id,
                    'amount'         => $amount
                ]);

                return ['success' => true, 'message' => 'Payment reversal processed'];
            });
        });
    }


    /**
     * Find or create KorapayTransaction record atomically
     */

    private function findOrCreateKorapayTransaction(TransactionLog $transaction, array $data): KoraPayTransaction
    {
        $merchantRef = $this->getTransactionId($data);
        $korapayRef  = $data['data']['reference'] ?? null;

        try {
            return KoraPayTransaction::updateOrCreate(
                [
                    'merchant_reference' => $merchantRef,
                ],
                [
                    'user_id'              => $transaction->user_id,
                    'transaction_log_id'   => $transaction->id,
                    'merchant_reference'   => $merchantRef,
                    'korapay_reference'    => $korapayRef,
                    'amount'               => $this->getTransactionAmount($data),
                    'fee'                  => $data['data']['fee'] ?? 0.00,
                    'total_amount'         => $data['data']['amount_expected'] ?? $this->getTransactionAmount($data),
                    'currency'             => $data['data']['currency'] ?? 'NGN',
                    'type'                         => $data['data']['type'] ?? 'pay_in', // pay_in or payout
                    'status'               => self::STATUS_MAP[$data['data']['status']] ?? 'pending',
                    'account_number'       => $data['data']['counterparty']['account_number'] ?? null, // Map according to your payload
                    'account_name'         => $data['data']['counterparty']['account_name'] ?? null,
                    'bank_code'            => $data['data']['counterparty']['bank_code'] ?? null,
                    'bank_name'            => $data['data']['counterparty']['bank_name'] ?? null,
                    'narration'            => $data['data']['narration'] ?? null,
                    'failure_reason'       => $data['data']['failure_reason'] ?? null,
                    'raw_webhook_payload'  => json_encode($data),
                ]
            );
        } catch (\Illuminate\Database\QueryException $e) {
            // Handle 1062 Duplicate entry concurrency exception
            if ($e->errorInfo[1] == 1062) {
                $existing = KoraPayTransaction::where('merchant_reference', $merchantRef)
                    ->when($korapayRef, function ($query, $korapayRef) {
                        return $query->orWhere('korapay_reference', $korapayRef);
                    })
                    ->first();

                return $existing ?? new KoraPayTransaction();
            }
            throw $e;
        }
    }



    /**
     * Create Quidax transaction record inside the tracking table based on Quidax payload format
     */
    private function createKorapayTransaction(TransactionLog $transaction, array $data): KoraPayTransaction
    {
        $amount = (float) ($data['data']['amount'] ?? 0);
        $fee = (float) ($data['data']['fee'] ?? 0);
        $reference = $data['data']['reference'] ?? null;

        // Safely pull deeply nested virtual account data from the Quidax JSON structure
        $payerBank = $data['data']['virtual_bank_account_details']['payer_bank_account'] ?? [];
        $virtualBank = $data['data']['virtual_bank_account_details']['virtual_bank_account'] ?? [];

        return KoraPayTransaction::create([
            'user_id'              => $transaction->user_id,
            'transaction_log_id'   => $transaction->id,
            'merchant_reference'   => $reference, // Quidax unique transaction ID key
            'korapay_reference'    => $reference, // Saving here as well since Quidax references act as the provider tracking hash
            'amount'               => $amount,
            'fee'                  => $fee,
            'total_amount'         => $amount + $fee,
            'currency'             => $data['data']['currency'] ?? 'NGN',
            'type'                 => 'pay_in', // Since this is a charge.success webhook, it's explicitly a collection/deposit
            'status'               => ($data['data']['status'] ?? '') === 'success' ? 'successful' : 'failed',

            // Correctly maps the Quidax bank data layout into your DB structure
            'account_number'       => $virtualBank['account_number'] ?? null, // Our assigned account that got credited
            'account_name'         => $virtualBank['account_name'] ?? null,
            'bank_code'            => null, // Quidax doesn't provide the raw bank code in this payload segment
            'bank_name'            => $virtualBank['bank_name'] ?? null, // e.g., "Wema Bank"
            'narration'            => 'Received from ' . ($payerBank['account_name'] ?? 'External source'),
            'failure_reason'       => null,

            'raw_webhook_payload'  => json_encode($data),
        ]);
    }
    /**
     * Record refund transaction
     */
    private function recordRefundTransaction(
        TransactionLog $originalTransaction,
                       $wallet,
        string         $serviceType,
        float          $oldBalance,
        float          $newBalance
    ): void
    {
        $reference = Utility::txRef("reverse", "system");

        $description = match ($serviceType) {
            'payment_reversal' => 'reversed payment refund',
            default => 'transfer refund',
        };

        TransactionLog::create([
            'user_id' => $originalTransaction->user->id,
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'amount' => $originalTransaction->amount,
            'category' => 'refund',
            'transaction_reference' => $reference,
            'service_type' => $serviceType,
            'amount_before' => $oldBalance,
            'amount_after' => $newBalance,
            'status' => 'successful',
            'provider' => 'korapay',
            'channel' => 'internal',
            'currency' => 'NGN',
            'description' => $description,
            'payload' => ([
                'source' => 'webhook_refund',
                'original_transaction_id' => $originalTransaction->id,
                'provider' => 'korapay',
                'channel' => 'internal',
            ])
        ]);
    }

    /**
     * Send notifications (push and in-app)
     */
    private function sendNotifications($user, TransactionLog $transaction, array $data, string $eventType): void
    {
        if (!$user) return;

        try {
            match ($eventType) {
                'virtual_account_funding_completed' => $user->notify(new KoraPayVirtualAccountDepositNotification($transaction, $data)),
                'external_bank_transfer_completed' => $user->notify(new KoraPayTransferSuccessful($transaction)),
                'payment_reversed' => $user->notify(new KoraPayTransferReversed($transaction)),
                default => null
            };

        } catch (\Exception $e) {
            PaymentLogger::error('Korapay webhook notification sending failed', [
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
            $options = ['category' => 'transaction'];
            event(new PushNotificationEvent($user, $title, $message, $options));
            PaymentLogger::log("Push notification sent", ['user_id' => $user->id]);
        } catch (\Throwable $e) {
            PaymentLogger::error("Push notification failed", ['error' => $e->getMessage()]);
        }
    }




    /**
     * @throws \Exception
     */
    private function handleRevenueCredit(array $data): array
    {
        $creditAccountNumber = $data['data']['creditAccountNumber'] ?? null;

        PaymentLogger::log('Revenue account credited', [
            'transaction_id' => $data['data']['_id'] ?? null,
            'amount' => $data['data']['amount'] ?? null,
            'credited_account_number' => $creditAccountNumber,
        ]);

        return [
            'success' => true,
            'message' => 'Revenue credit acknowledged'
        ];

    }

    /**
     * Process fee transaction
     */
    private function processFeeTransaction($transaction, $feeCalculation, $provider): void
    {
        if (!$feeCalculation['success'] || $feeCalculation['fee'] <= 0) {
            return;
        }

        $wallet = $transaction->user->wallet;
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

    }

    /**
     * Create completed fee transaction record
     */
    private function createCompletedFeeTransaction(
        $user,
        $mainTransaction,
        $feeAmount,
        $reference,
        $feeCalculation,
        $provider,
        $balanceBefore,
        $balanceAfter
    )
    {
        $feeTransaction = TransactionLog::create([
            'user_id' => $user->id,
            'wallet_id' => $user->wallet->id,
            'type' => 'debit',
            'amount' => $feeAmount,
            'image' => Utility::getAppLogo(),
            'category' => 'charges',
            'transaction_reference' => $reference,
            'service_type' => 'transaction_fee',
            'amount_before' => $balanceBefore,
            'amount_after' => $balanceAfter,
            'status' => 'successful',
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

        PlatformFee::create([
            'transaction_id' => $mainTransaction->id,
            'user_id' => $user->id,
            'fee_amount' => $feeAmount,
            'fee_percentage' => $feeCalculation['fee_percentage'] ?? 0,
            'provider' => $provider,
            'transaction_type' => $this->getTransactionType($mainTransaction),
        ]);

        return $feeTransaction;
    }

    /**
     * Get transaction type for platform fees
     */
    private function getTransactionType($transaction): string
    {
        $typeMapping = [
            'deposit' => 'deposit',
            'transfer' => 'transfer',
            'withdrawal' => 'withdrawal',
            'payment' => 'payment',
        ];

        return $typeMapping[$transaction->category] ?? 'other';
    }

    /**
     * Calculate transaction fee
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
            $currentBalance = (float) $wallet->amount;
            $potentialBalance = $currentBalance + (float) $newAmount;
            $tierWalletLimit = $tier->wallet_balance !== null ? (float) $tier->wallet_balance : null;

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

            #  Use database transaction with locks to prevent race conditions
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

                #  Check for existing reward with lock to prevent duplicates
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

                #  Additional check: ensure this specific transaction hasn't triggered a reward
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

                #  Lock the referrer's wallet to prevent concurrent balance updates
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

                #  Credit the wallet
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
                'trace' => $e->getTraceAsString(),
                'referee_id' => $referee->id,
                'transaction_id' => $transaction->id
            ]);
        }
    }


    public static function verifyKorapaySignature(Request $request): bool
    {
        $receivedSignature = (string) $request->header('X-Korapay-Signature', '');
        $secretKey         = (string) config('services.korapay.secret_key', '');

        if ($secretKey === '' || $receivedSignature === '') {
            PaymentLogger::warning('KoraPay Webhook Denied: Missing Secret or Signature', [
                'ip' => $request->ip(),
            ]);

            return false;
        }

        // KoraPay signs only the "data" object
        $expectedSignature = hash_hmac(
            'sha256',
            json_encode($request->input('data'), JSON_UNESCAPED_SLASHES),
            $secretKey
        );

        if (!hash_equals($expectedSignature, $receivedSignature)) {
            PaymentLogger::warning('KoraPay Webhook Denied: Invalid Signature', [
                'ip' => $request->ip(),
                'received' => substr($receivedSignature, 0, 12) . '...',
            ]);

            return false;
        }

        return true;
    }


}

