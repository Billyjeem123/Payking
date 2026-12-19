<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Helpers\NairaCardLogger;
use App\Helpers\UsdtLogger;
use App\Helpers\VirtualLogger;
use App\Http\Controllers\Controller;
use App\Models\TransactionLog;
use App\Models\UsdtTransaction;
use App\Models\UsdtWallet;
use App\Models\User;
use App\Models\UserVirtualCard;
use App\Models\VirtualCard;
use App\Models\Wallet;
use App\Notifications\UsdtWalletCredited;
use App\Notifications\VirtualCardAccoutCreatedSucessfully;
use App\Notifications\VirtualCardTerminatedNotification;
use App\Notifications\VirtualCardTopupSuccessfulNotification;
use App\Notifications\VirtualCardWithdrawalFailedNotification;
use App\Notifications\VirtualCardWithdrawalSuccessfulNotification;
use App\Services\CardWebhookService;
use App\Services\StrollWalletSettlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StrollWalletWebhookController extends Controller
{
    protected CardWebhookService $cardWebhookService;

    public function __construct(CardWebhookService $cardWebhookService)
    {
        $this->cardWebhookService = $cardWebhookService;
    }

    public function handle(Request $request)
    {
        $payload = $request->all();
        VirtualLogger::log('Webhook received:', $payload);

        if (isset($payload['type']) && isset($payload['action']) && $payload['action'] === 'receive_usdt') {
            return $this->handleStrowalletWebhook($payload);
        }

        if (isset($payload['authorization.request'])) {
            return $this->handleNairaAuthorization($payload);
        }
        if (isset($payload['transaction.created'])) {
            return $this->handleNairaTransactionCreated($payload);
        }
        if (isset($payload['transaction.refund'])) {
            return $this->handleNairaTransactionRefund($payload);
        }
        if (isset($payload['card.balance'])) {
            return $this->handleNairaBalanceInquiry($payload);
        }

        $event = $payload['event'] ?? null;
        switch ($event) {
            case 'virtualcard.created.success':
            case 'virtualcard.created.complete':
                $this->handleCardCreated($payload);
                break;
            case 'virtualcard.topup.complete':
            case 'virtualcard.topup.success':
                $this->handleCardTopupSuccess($payload);
                break;

            case 'virtualcard.withdrawal.success':
                $this->handleWithdrawalSuccess($payload);
                break;
            case 'virtualcard.withdrawal.declined':
            case 'virtualcard.withdrawal.failed':
                $this->handleWithdrawalFailed($payload);
                break;
            case 'virtualcard.transaction.declined':
                $this->handleTransactionDeclined($payload);
                break;
            case 'virtualcard.transaction.crossborder':
                $this->handleCrossBorder($payload);
                break;
            case 'virtualcard.transaction.declined.terminated':
                $this->handleCardTerminated($payload);
                break;
            default:
                VirtualLogger::log("Unhandled event type", ['event' => $event, 'payload' => $payload]);
                break;
        }

        return response()->json(['status' => 'received'], 200);
    }

    /**
     * Handle Strowallet webhook for USDT transactions
     */
    private function handleStrowalletWebhook(array $payload)
    {
        UsdtLogger::log('Processing Strowallet Webhook:', $payload);

        if (($payload['type'] ?? null) !== 'credit') {
            return response()->json(['success' => false, 'message' => 'Not a credit transaction'], 200);
        }

        $address = $payload['address'] ?? null;
        $amount = $payload['amount'] ?? null;
        $hash = $payload['hash'] ?? null;
        $reference = $payload['reference'] ?? null;

        if (!$address || !$amount || !$hash) {
            return response()->json(['success' => false, 'message' => 'Invalid payload: missing address, amount, or hash'], 400);
        }

        try {
            return DB::transaction(function () use ($address, $amount, $hash, $reference, $payload) {
                # Idempotency Check: See if this transaction has already been processed.
                $existingTransaction = UsdtTransaction::where('hash', $hash)
                    ->orWhere(function ($query) use ($reference) {
                        if ($reference) {
                            $query->where('reference', $reference);
                        }
                    })
                    ->lockForUpdate()# Lock to prevent race conditions on check
                    ->first();

                if ($existingTransaction) {
                    UsdtLogger::log('Duplicate webhook skipped:', ['hash' => $hash, 'reference' => $reference]);
                    return response()->json(['success' => true, 'message' => 'Duplicate transaction ignored']);
                }

                $wallet = UsdtWallet::where('address', $address)->lockForUpdate()->first();

                if (!$wallet) {
                    UsdtLogger::log('Wallet not found for address:', ['address' => $address]);
                    return response()->json(['success' => false, 'message' => 'Wallet not found'], 404);
                }

                # Proceed with crediting the wallet
                $oldBalance = $wallet->balance;
                $wallet->balance = bcadd($wallet->balance, $amount, 8);
                $wallet->last_synced_at = now();
                $wallet->save();

                # Log the new transaction
                UsdtTransaction::create([
                    'usdt_wallet_id' => $wallet->id,
                    'hash'           => $hash,
                    'reference'      => $reference,
                    'type'           => $payload['type'],
                    'action'         => $payload['action'] ?? null,
                    'chain'          => $payload['chain'] ?? null,
                    'amount'         => $amount,
                    'amount_before'  => $oldBalance,
                    'amount_after'   => $wallet->balance,
                    'fees'           => $payload['fees'] ?? 0,
                    'channel'        => $payload['channel'] ?? null,
                    'description'    => $payload['description'] ?? null,
                    'confirmations'  => $payload['confirmations'] ?? null,
                ]);

                # Notify the user
                $this->notifyUserOfCredit($wallet->user, $amount, $oldBalance, $wallet->balance);

                return response()->json([
                    'success' => true,
                    'message' => 'Wallet credited successfully',
                    'data' => [
                        'wallet_id' => $wallet->id,
                        'new_balance' => $wallet->balance,
                    ]
                ], 200);

            });
        } catch (\Throwable $e) {
            VirtualLogger::error('Strowallet webhook processing failed', [
                'error' => $e->getMessage(),
                'payload' => $payload,
            ]);
            # Return a server error to signal the webhook provider to retry
            return response()->json(['success' => false, 'message' => 'An internal error occurred.'], 500);
        }
    }

    /**
     * Notify user of USDT wallet credit
     */
    private function notifyUserOfCredit($user, $amount, $oldBalance, $newBalance)
    {
        try {
            $user->notify(new UsdtWalletCredited([
                'amount' => $amount,
                'old_balance' => $oldBalance,
                'new_balance' => $newBalance,
                'currency' => 'USDT',
            ]));

            UsdtLogger::log('User notification sent', [
                'user_id' => $user->id,
                'amount' => $amount,
                'new_balance' => $newBalance,
            ]);
        } catch (\Exception $e) {
            VirtualLogger::error('Failed to send USDT credit notification', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function handleNairaAuthorization(array $payload)
    {
        try {
            NairaCardLogger::log('Naira Card Authorization Request', ['payload' => $payload]);

            $result = $this->cardWebhookService->handleAuthorization($payload);
            NairaCardLogger::log('Naira Card Authorization Decision', ['card_id' => $payload['card_Id'] ?? null, 'result' => $result]);
            return response()->json($result, 200);
        } catch (\Exception $e) {
            NairaCardLogger::error('Naira Card Authorization Error', [
                'error' => $e->getMessage(),
                'payload' => $payload
            ]);
            return response()->json(['APPROVE' => 'NO', 'reason' => 'System error'], 200);
        }
    }

    protected function handleNairaTransactionCreated(array $payload)
    {
        try {
            NairaCardLogger::log('Naira Transaction Created', ['payload' => $payload]);

            $result = $this->cardWebhookService->handleTransactionCreated($payload);
            NairaCardLogger::log('Naira Transaction Created Result', ['transaction_id' => $payload['transaction.created'] ?? null, 'result' => $result]);
            return response()->json($result, 200);
        } catch (\Exception $e) {
            NairaCardLogger::error('Naira Transaction Created Error', [
                'error' => $e->getMessage(),
                'payload' => $payload
            ]);
            return response()->json(['success' => false, 'message' => 'Error processing transaction'], 200);
        }
    }

    protected function handleNairaTransactionRefund(array $payload)
    {
        try {
            NairaCardLogger::log('Naira Transaction Refund', ['payload' => $payload]);

            $result = $this->cardWebhookService->handleTransactionRefund($payload);
            NairaCardLogger::log('Naira Transaction Refund Result', ['transaction_id' => $payload['transaction.refund'] ?? null, 'result' => $result]);
            return response()->json($result, 200);
        } catch (\Exception $e) {
            NairaCardLogger::error('Naira Transaction Refund Error', [
                'error' => $e->getMessage(),
                'payload' => $payload
            ]);
            return response()->json(['success' => false, 'message' => 'Error processing refund'], 200);
        }
    }

    protected function handleNairaBalanceInquiry(array $payload)
    {
        try {
            NairaCardLogger::log('Naira Card Balance Inquiry', ['payload' => $payload]);

            $result = $this->cardWebhookService->handleBalanceInquiry($payload);
            return response()->json($result, 200);
        } catch (\Exception $e) {
            NairaCardLogger::error('Naira Card Balance Inquiry Error', [
                'error' => $e->getMessage(),
                'payload' => $payload
            ]);
            return response()->json(['balance' => 0.0], 200);
        }
    }
    protected function handleCardCreated(array $data): void
    {
        try {
            VirtualLogger::log('Virtual Card activation  verified successfully:', $data);
            $virtualCard = UserVirtualCard::where('card_id', $data['cardId'])->first();
            if (!$virtualCard) {
                VirtualLogger::log('Virtual card not found:', ['cardId' => $data['cardId']]);
                return;
            }
            $virtualCard->update([
                'status' =>  'successful',
                'reference'        => $data['reference'] ?? null,
                'card_status' => 'active',
                'api_response' => $data,
            ]);

            VirtualLogger::log('Virtual card updated successfully:', [
                'id' => $virtualCard->id,
                'status' => $virtualCard->status
            ]);
            $user = $virtualCard->user;
            if ($user) {
                $user->notify(new VirtualCardAccoutCreatedSucessfully($virtualCard));
                VirtualLogger::log('Notification sent to user:', ['user_id' => $user->id]);
            } else {
                VirtualLogger::log('No user found for virtual card:', [
                    'cardId' => $data['cardId'],
                    'virtual_card_id' => $virtualCard->id
                ]);
            }
        } catch (\Exception $e) {
            VirtualLogger::log('Error handling card created webhook:', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
                'data' => $data
            ]);
        }
    }




    protected function handleCardTopupSuccess(array $data): void
    {
        try {
            VirtualLogger::log('Virtual Card top-up successful:', $data);
            $virtualCard = UserVirtualCard::where('card_id', $data['cardId'])->first();
            if (!$virtualCard) {
                VirtualLogger::log('Virtual card not found during top-up:', [
                    'cardId' => $data['cardId']
                ]);
                return;
            }

            # 2️ Update transaction log status from "pending" to "success"
            $transaction = TransactionLog::where('transaction_reference', $data['reference'])
                ->where('user_id', $virtualCard->user_id)
                ->first();

            if ($transaction) {
                $transaction->update([
                    'status' => 'successful',# Change from "pending" to "success"
                    'metadata' => json_encode([
                        'webhook_id' => $data['id'] ?? null,
                        'completed_at' => now(),
                        'narrative' => $data['narrative'] ?? null,
                    ]),
                ]);


                # 3️ Idempotency check: skip if this transaction was already processed
                if ($transaction->status === 'successful') {
                    VirtualLogger::log('Top-up already processed, skipping duplicate webhook:', [
                        'transaction_id' => $transaction->id,
                        'reference' => $data['reference'],
                        'cardId' => $data['cardId'],
                    ]);
                    return;
                }

                VirtualLogger::log('Transaction log updated to success:', [
                    'transaction_id' => $transaction->id,
                    'reference' => $data['reference'],
                    'amount' => $data['amount'],
                ]);
            } else {
                VirtualLogger::log('Transaction log not found for reference:', [
                    'reference' => $data['reference'],
                    'cardId' => $data['cardId'],
                ]);
            }

            VirtualLogger::log('Virtual card top-up record updated successfully:', [
                'id' => $virtualCard->id,
                'status' => $virtualCard->status,
                'amount' => $data['amount'] ?? null,
            ]);

            $user = $virtualCard->user;

            if ($user) {
                $user->notify(new VirtualCardTopupSuccessfulNotification($virtualCard, $data['amount']));
                VirtualLogger::log('Top-up notification sent to user:', [
                    'user_id' => $user->id,
                    'card_id' => $virtualCard->card_id,
                    'amount' => $data['amount']
                ]);
            } else {
                VirtualLogger::log('No user found for virtual card during top-up:', [
                    'cardId' => $data['cardId'],
                    'virtual_card_id' => $virtualCard->id
                ]);
            }

        } catch (\Exception $e) {
            VirtualLogger::log('Error handling virtual card top-up webhook:', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
                'data' => $data
            ]);
        }
    }


    protected function handleWithdrawalSuccess(array $data): void
    {
        VirtualLogger::log('Virtual Card withdrawal successful:', $data);

        $reference = $data['reference'] ?? null;
        if (!$reference) {
            VirtualLogger::log('Webhook missing reference:', $data);
            return;
        }

        DB::transaction(function () use ($data, $reference) {
            $transaction = TransactionLog::where('transaction_reference', $reference)
                ->where('category', 'virtual_card_withdrawal')
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                VirtualLogger::log('Transaction not found or already processed:', ['reference' => $reference]);
                return;
            }

            $user        = User::find($transaction->user_id);
            $grossAmount = (string) $transaction->amount;
            $fee         = (string) ($transaction->charges ?? '0');
            $currency    = strtoupper(trim((string) $transaction->currency));

            if ($currency === 'NGN') {
                $ngnWallet = Wallet::where('user_id', $transaction->user_id)
                    ->lockForUpdate()
                    ->first();

                if (!$ngnWallet) {
                    throw new \RuntimeException("NGN Wallet not found for user {$transaction->user_id}");
                }

                $netAmount = bcsub($grossAmount, $fee, 2);

                if (bccomp($netAmount, '0', 2) <= 0) {
                    throw new \RuntimeException("Invalid NGN net credit amount ({$netAmount}) for {$reference}");
                }

                $before = (string) $ngnWallet->amount;
                $after  = bcadd($before, $netAmount, 2);

                $ngnWallet->amount = $after;
                $ngnWallet->save();

                $walletType = 'NGN';
            } else {
                $netAmount = bcsub($grossAmount, $fee, 8);

                if (bccomp($netAmount, '0', 8) <= 0) {
                    throw new \RuntimeException("Invalid USD net credit amount ({$netAmount}) for {$reference}");
                }

                $credit     = UsdtWallet::credit($transaction->user_id, $netAmount);
                $before     = $credit['before'];
                $after      = $credit['after'];
                $walletType = 'USDT';
            }

            $existingProviderResponse = is_array($transaction->provider_response)
                ? $transaction->provider_response
                : (json_decode((string) ($transaction->provider_response ?? '[]'), true) ?: []);

            $transaction->update([
                'status'            => 'successful',
                'amount_before'     => $before,
                'amount_after'      => $after,
                'provider_response' => array_merge($existingProviderResponse, [
                    'webhook' => [
                        'webhook_id'        => $data['id'] ?? null,
                        'completed_at'      => now()->toDateTimeString(),
                        'gross_amount'      => $grossAmount,
                        'charges'           => $fee,
                        'net_credited'      => $netAmount,
                        'provider_credited' => $data['credited'] ?? null,
                        'provider_fee'      => $data['fee'] ?? null,
                        'raw'               => $data,
                    ],
                ]),
            ]);

            if ($user) {
                DB::afterCommit(function () use ($user, $grossAmount, $netAmount, $fee, $reference, $after, $currency, $walletType) {
                    try {
                        $user->notify(new VirtualCardWithdrawalSuccessfulNotification([
                            'amount'          => $grossAmount,
                            'amount_credited' => $netAmount,
                            'fee'             => $fee,
                            'reference'       => $reference,
                            'new_balance'     => $after,
                            'currency'        => $currency,
                            'wallet_type'     => $walletType,
                        ]));
                    } catch (\Throwable $notificationError) {
                        VirtualLogger::log('Notification failed:', ['error' => $notificationError->getMessage()]);
                    }
                });
            }
        });
    }


    protected function handleWithdrawalFailed(array $data): void
    {
        try {
            VirtualLogger::log('Virtual Card withdrawal failed:', $data);

            # Find the pending transaction
            $transaction = TransactionLog::where('transaction_reference', $data['reference'])
                ->where('category', 'virtual_card_withdrawal')
                ->where('status', 'pending')
                ->first();

            if (!$transaction) {
                VirtualLogger::log('Transaction not found for failed withdrawal webhook:', [
                    'reference' => $data['reference'] ?? 'N/A',
                ]);
                return;
            }

            # Update transaction to failed
            $transaction->update([
                'status' => 'failed',
                'metadata' => json_encode([
                    'webhook_id' => $data['id'] ?? null,
                    'failed_at' => now(),
                    'failure_reason' => $data['message'] ?? 'Withdrawal failed',
                ]),
            ]);

            VirtualLogger::log('Transaction marked as failed:', [
                'transaction_id' => $transaction->id,
                'reference' => $data['reference'],
            ]);

            # Notify user of failure
            $user = User::find($transaction->user_id);
            if ($user) {
                $user->notify(new VirtualCardWithdrawalFailedNotification([
                    'amount' => $data['amount'] ?? 0,
                    'reference' => $data['reference'],
                    'reason' => $data['message'] ?? 'Withdrawal failed',
                ]));
            }

        } catch (\Exception $e) {
            VirtualLogger::log('Error handling withdrawal failed webhook:', [
                'error' => $e->getMessage(),
                'data' => $data
            ]);
        }
    }

    protected function handleTransactionDeclined(array $data)
    {
        # Handle declined transaction
    }

    protected function handleCrossBorder(array $data)
    {
        # Log or sync fee-related data
    }

    protected function handleCardTerminated(array $data): void
    {
        try {
            VirtualLogger::log('Virtual Card termination webhook received:', $data);

            $virtualCard = UserVirtualCard::where('card_id', $data['cardId'])->first();

            if (!$virtualCard) {
                VirtualLogger::log('Virtual card not found during termination:', [
                    'cardId' => $data['cardId']
                ]);
                return;
            }

            # 1️⃣ Update the virtual card record as terminated
            $virtualCard->update([
                'status' => 'terminated',
                'balance' => $data['balanceBeforeTermination'] ?? $virtualCard->balance,
                'terminated_at' => now(),
            ]);

            VirtualLogger::log('Virtual card marked as terminated:', [
                'id' => $virtualCard->id,
                'card_id' => $virtualCard->card_id,
                'balance_before_termination' => $data['balanceBeforeTermination'] ?? null,
            ]);

            # 2️⃣ Update related transaction log, if one exists
            $transaction = TransactionLog::where('transaction_reference', $data['transactionReference'] ?? $data['reference'])
                ->where('user_id', $virtualCard->user_id)
                ->first();

            if ($transaction) {
                $transaction->update([
                    'status' => 'terminated',
                    'metadata' => json_encode([
                        'webhook_id' => $data['id'] ?? null,
                        'event' => $data['event'] ?? null,
                        'completed_at' => now(),
                        'balance_before_termination' => $data['balanceBeforeTermination'] ?? null,
                    ]),
                ]);

                VirtualLogger::log('Transaction log updated to terminated:', [
                    'transaction_id' => $transaction->id,
                    'reference' => $data['reference'] ?? null,
                    'transactionReference' => $data['transactionReference'] ?? null,
                ]);
            } else {
                VirtualLogger::log('Transaction log not found for termination reference:', [
                    'reference' => $data['reference'] ?? null,
                    'transactionReference' => $data['transactionReference'] ?? null,
                    'cardId' => $data['cardId'],
                ]);
            }

            # 3️⃣ Notify the user
            $user = $virtualCard->user;

            if ($user) {
                $user->notify(new VirtualCardTerminatedNotification($virtualCard, $data['balanceBeforeTermination'] ?? 0));

                VirtualLogger::log('Termination notification sent to user:', [
                    'user_id' => $user->id,
                    'card_id' => $virtualCard->card_id,
                    'balance_before_termination' => $data['balanceBeforeTermination'] ?? null,
                ]);
            } else {
                VirtualLogger::log('No user found for virtual card during termination:', [
                    'cardId' => $data['cardId'],
                    'virtual_card_id' => $virtualCard->id,
                ]);
            }
        } catch (\Exception $e) {
            VirtualLogger::log('Error handling virtual card termination webhook:', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
                'data' => $data,
            ]);
        }
    }
}
