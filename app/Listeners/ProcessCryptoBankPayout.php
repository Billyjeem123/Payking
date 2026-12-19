<?php

namespace App\Listeners;

use App\Events\CryptoBankPayoutRequested;
use App\Helpers\CryptoToCash;
use App\Models\TransactionLog;
use App\Models\Wallet;
use App\Services\CryptoPayoutService;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class ProcessCryptoBankPayout
{
    use InteractsWithQueue;

    public function __construct(
        private readonly CryptoPayoutService $cryptoPayoutService
    ) {
    }

    public function handle(CryptoBankPayoutRequested $event): void
    {
        $user      = $event->user;
        $amount    = (string) $event->amount;
        $txLogId   = $event->transactionLog->id;
        $bank      = $event->bankDetails;

        # 1. ATOMIC LOCK & IDEMPOTENCY GUARD ON TRANSACTION LOG
        $txLog = DB::transaction(function () use ($txLogId) {
            return TransactionLog::where('id', $txLogId)
                ->lockForUpdate()
                ->first();
        });

        if (!$txLog) {
            cryptoToCash::error('ProcessCryptoBankPayout Aborted: Transaction Log Not Found', ['tx_id' => $txLogId]);
            return;
        }

        // Abort immediately if already processed by another worker or process
        if ($txLog->status === 'successful') {
            cryptoToCash::log('ProcessCryptoBankPayout Ignored: Transaction Already Successful', [
                'tx_id'   => $txLog->id,
                'tx_hash' => $txLog->transaction_reference
            ]);
            return;
        }

        $payoutResult = null;

        # 2. Attempt External Bank Transfer with Exception Safety
        try {
            $payoutResult = $this->cryptoPayoutService->executeBankPayout(
                $user,
                $bank,
                $amount,
                $txLog->transaction_reference
            );
        } catch (\Throwable $e) {
            cryptoToCash::error('Crypto Bank Payout Threw Exception: Checking status before fallback', [
                'user_id' => $user->id,
                'tx_hash' => $txLog->transaction_reference,
                'error'   => $e->getMessage()
            ]);

            $payoutResult = [
                'status'  => false,
                'message' => 'Exception during payout: ' . $e->getMessage()
            ];
        }

        # 3. SUCCESS PATH: Bank Transfer Succeeded
        if (!empty($payoutResult['status'])) {
            DB::transaction(function () use ($txLog, $payoutResult, $bank) {
                $txLog->update([
                    'status'            => 'successful',
                    'provider'          => $payoutResult['provider'] ?? 'external_bank',
                    'description'       => "Bank payout processed to {$bank['account_number']}",
                    'provider_response' => array_merge((array) $txLog->provider_response, [
                        'payout_result' => $payoutResult,
                    ]),
                ]);
            });

            cryptoToCash::log('Crypto Bank Payout Disbursed Successfully', [
                'user_id'  => $user->id,
                'provider' => $payoutResult['provider'] ?? 'external_bank',
                'amount'   => $amount,
                'tx_hash'  => $txLog->transaction_reference,
            ]);

            return;
        }

        # 4. FALLBACK PATH: Executed only if payout explicitly returned false/failed
        cryptoToCash::error('Executing In-App Wallet Credit Fallback for Crypto Deposit', [
            'user_id' => $user->id,
            'amount'  => $amount,
            'tx_hash' => $txLog->transaction_reference,
        ]);

        DB::transaction(function () use ($user, $amount, $txLog, $payoutResult) {
            // Re-lock the transaction log row inside the fallback transaction
            $lockedTxLog = TransactionLog::where('id', $txLog->id)
                ->lockForUpdate()
                ->first();

            // Double-check idempotency inside the DB transaction lock
            if ($lockedTxLog->status === 'successful') {
                cryptoToCash::log('Fallback Aborted: Transaction was marked successful concurrently', [
                    'tx_id' => $lockedTxLog->id
                ]);
                return;
            }

            // Lock User Wallet Row
            $wallet = Wallet::where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                cryptoToCash::error('Crypto Wallet Deposit Fallback Failed: Wallet Not Found', [
                    'user_id' => $user->id,
                    'tx_hash' => $lockedTxLog->transaction_reference,
                ]);
                throw new \Exception("Wallet for user ID {$user->id} not found during fallback credit.");
            }

            $oldBalance = (string) $wallet->amount;
            $newBalance = bcadd($oldBalance, (string) $amount, 2);

            // Update wallet balance explicitly
            $wallet->amount = $newBalance;
            $wallet->save();

            // Convert pending debit log into successful credit log atomically
            $lockedTxLog->update([
                'wallet_id'     => $wallet->id,
                'type'          => 'credit',
                'category'      => 'crypto_offramp',
                'channel'       => 'crypto',
                'amount_before' => $oldBalance,
                'amount_after'  => $newBalance,
                'status'        => 'successful',
                'description'   => "Crypto liquidation credit (Bank payout failed - credited to wallet)",
                'payload'       => array_merge((array) $lockedTxLog->payload, [
                    'fallback_triggered'    => true,
                    'payout_failure_reason' => $payoutResult['message'] ?? 'Bank transfer provider error',
                ]),
            ]);

            cryptoToCash::log('User Wallet Credited via Crypto Payout Fallback', [
                'user_id'       => $user->id,
                'wallet_id'     => $wallet->id,
                'credit_amount' => $amount,
                'old_balance'   => $oldBalance,
                'new_balance'   => $newBalance,
                'tx_hash'       => $lockedTxLog->transaction_reference,
            ]);
        });
    }
}
