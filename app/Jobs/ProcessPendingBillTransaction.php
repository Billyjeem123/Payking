<?php

namespace App\Jobs;

use App\Events\PushNotificationEvent;
use App\Helpers\BillLogger;
use App\Helpers\Utility;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Services\NinePSBBILLService;
use App\Services\VtPassService;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;


class ProcessPendingBillTransaction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 300;
    public $tries = 3;

    public function handle(): void
    {
        $provider =  "vtpass";

        $pendingTransactions = TransactionLog::where('provider', $provider)
            ->whereIn('status', ['pending', 'processing'])
            ->where('created_at', '>', now()->subHours(24))
            ->orderBy('created_at', 'asc')
            ->limit(10)
            ->get();

        if ($pendingTransactions->isEmpty()) {
            return;
        }

        BillLogger::log("Found {$pendingTransactions->count()} pending transactions to process");

        foreach ($pendingTransactions as $transaction) {
            BillLogger::log("Processing pending {$provider} transaction:", [
                'transaction_id' => $transaction->id,
                'reference'      => $transaction->transaction_reference,
                'status'         => $transaction->status,
            ]);

            // ✅ Pass $provider through
            $this->verifyAndUpdateTransaction($transaction, $provider);
        }
    }

    private function verifyAndUpdateTransaction(TransactionLog $transaction, string $provider): void
    {
        try {
            $transaction->touch();

            // ------------------------------------------------------------------
            // Query the correct provider and normalize into a unified shape:
            // [
            //   'status'   => 'delivered' | 'failed' | 'pending' | 'processing' | 'unknown',
            //   'raw'      => <original full response array>,
            //   'metadata' => <key fields to persist>,
            // ]
            // ------------------------------------------------------------------
            [$normalizedStatus, $rawResponse, $metaFields] =
                $this->requeryAndNormalize($transaction->transaction_reference, $provider);

            BillLogger::log("Provider requery result", [
                'transaction_id'    => $transaction->id,
                'reference'         => $transaction->transaction_reference,
                'provider'          => $provider,
                'normalized_status' => $normalizedStatus,
            ]);

            // ------------------------------------------------------------------
            // Handle: DELIVERED / SUCCESSFUL
            // ------------------------------------------------------------------
            if ($normalizedStatus === 'delivered') {
                DB::beginTransaction();
                try {
                    $transaction->update([
                        'status'            => 'successful',
                        'provider_response' => json_encode($rawResponse),
                        'verified_at'       => now(),
                        'metadata'          => json_encode(array_merge([
                            'processed_by_job' => true,
                            'processed_at'     => now()->toDateTimeString(),
                            'provider_status'  => $normalizedStatus,
                        ], $metaFields)),
                    ]);
                    DB::commit();
                } catch (Exception $e) {
                    DB::rollBack();
                    throw $e;
                }

                self::sendPushNotification(
                    $transaction->user,
                    'Transaction Successful',
                    "Your payment of ₦" . number_format($transaction->amount, 2) . " was successful."
                );

                BillLogger::log('Transaction completed successfully', [
                    'transaction_id' => $transaction->id,
                    'reference'      => $transaction->transaction_reference,
                    'user_id'        => $transaction->user_id,
                ]);

                return;
            }

            // ------------------------------------------------------------------
            // Handle: FAILED / DECLINED / REJECTED / CANCELLED
            // ------------------------------------------------------------------
            if (in_array($normalizedStatus, ['failed', 'declined', 'rejected', 'cancelled'])) {
                $this->handleFailedTransaction($transaction, $rawResponse, $normalizedStatus);
                return;
            }

            // ------------------------------------------------------------------
            // Handle: PENDING / PROCESSING — check again next run
            // ------------------------------------------------------------------
            if (in_array($normalizedStatus, ['pending', 'processing'])) {
                $transaction->update([
                    'status'            => 'processing',
                    'provider_response' => json_encode($rawResponse),
                ]);

                BillLogger::log("Transaction still processing — will check again on next run", [
                    'transaction_id'    => $transaction->id,
                    'normalized_status' => $normalizedStatus,
                ]);

                return;
            }

            // ------------------------------------------------------------------
            // Unknown status
            // ------------------------------------------------------------------
            BillLogger::log("Unknown provider status received — no action taken", [
                'transaction_id'    => $transaction->id,
                'normalized_status' => $normalizedStatus,
            ]);

        } catch (Exception $e) {
            BillLogger::log('Error processing transaction', [
                'transaction_id' => $transaction->id,
                'reference'      => $transaction->transaction_reference,
                'error'          => $e->getMessage(),
                'line'           => $e->getLine(),
                'file'           => $e->getFile(),
            ]);
        }
    }

    /**
     * Call the correct provider's requery endpoint and normalize the response
     * into a consistent [status, rawResponse, metaFields] tuple.
     *
     * Normalized statuses: delivered | failed | declined | rejected | cancelled | pending | processing | unknown
     *
     * @return array{0: string, 1: array, 2: array}
     */
    private function requeryAndNormalize(string $reference, string $provider): array
    {
        if ($provider === 'vtpass') {
            return $this->normalizeVtpass(
                VtPassService::requeryTransaction($reference)
            );
        }

        if ($provider === '9psb') {
            return $this->normalize9psb(
                NinePSBBILLService::verifyTransactionStatus($reference)
            );
        }

        // Unknown provider — treat as unknown so the job skips gracefully
        BillLogger::log("Unknown provider configured — skipping requery", [
            'provider' => $provider,
        ]);

        return ['unknown', [], []];
    }

    /**
     * Normalize a VTpass requery response.
     *
     * VTpass response shape:
     * {
     *   "code": "000",
     *   "content": { "transactions": { "status": "delivered", ... } },
     *   "amount": 20
     * }
     */
    private function normalizeVtpass(array $raw): array
    {
        $txData = $raw['content']['transactions'] ?? null;

        if (!$txData) {
            BillLogger::log("Unexpected VTpass requery response structure", ['response' => $raw]);
            return ['unknown', $raw, []];
        }

        $status = strtolower(trim($txData['status'] ?? ''));

        $meta = [
            'amount'        => $txData['amount']        ?? null,
            'commission'    => $txData['commission']    ?? null,
            'total_amount'  => $txData['total_amount']  ?? null,
            'product_name'  => $txData['product_name']  ?? null,
            'transactionId' => $txData['transactionId'] ?? null,
        ];

        // Normalise empty string to 'processing' so the pending branch catches it
        if ($status === '') {
            $status = 'processing';
        }

        return [$status, $raw, $meta];
    }

    /**
     * Normalize a 9PSB verifyTransactionStatus response.
     *
     * 9PSB response shape (already pre-processed by the service method):
     * {
     *   'status'            => true|false,
     *   'message'           => '...',
     *   'transactionStatus' => 'success' | 'failed' | 'pending' | 'unknown'
     * }
     *
     * Map to unified statuses:
     *   success  → delivered
     *   failed   → failed
     *   pending  → pending
     *   unknown  → unknown
     */
    private function normalize9psb(array $raw): array
    {
        $txStatus = strtolower(trim($raw['transactionStatus'] ?? 'unknown'));

        $statusMap = [
            'success'    => 'delivered',
            'failed'     => 'failed',
            'pending'    => 'pending',
            'processing' => 'processing',
        ];

        $normalized = $statusMap[$txStatus] ?? 'unknown';

        $meta = [
            'message'           => $raw['message']           ?? null,
            'transactionStatus' => $raw['transactionStatus'] ?? null,
        ];

        return [$normalized, $raw, $meta];
    }

    // -------------------------------------------------------------------------
    // Everything below is unchanged
    // -------------------------------------------------------------------------

    private function handleFailedTransaction(
        TransactionLog $transaction,
        array $providerResponse,
        string $providerStatus
    ): void {
        try {
            DB::beginTransaction();

            BillLogger::log('Transaction failed — processing refund', [
                'transaction_id'  => $transaction->id,
                'reference'       => $transaction->transaction_reference,
                'provider_status' => $providerStatus,
            ]);

            $afterBalance = $this->refundUserWallet($transaction);

            $txData = $providerResponse['content']['transactions'] ?? [];

            $transaction->update([
                'status'            => 'failed',
                'provider_response' => json_encode($providerResponse),
                'verified_at'       => now(),
                'amount_after'      => $afterBalance,
                'metadata'          => json_encode([
                    'refunded'         => true,
                    'processed_by_job' => true,
                    'processed_at'     => now()->toDateTimeString(),
                    'provider_status'  => $providerStatus,
                    'product_name'     => $txData['product_name'] ?? null,
                    'transactionId'    => $txData['transactionId'] ?? null,
                ]),
            ]);

            DB::commit();

            self::sendPushNotification(
                $transaction->user,
                'Transaction Failed — Refunded',
                "Your transaction of ₦" . number_format($transaction->amount, 2) .
                " failed. ₦" . number_format($transaction->amount, 2) . " has been refunded to your wallet."
            );

            BillLogger::log('Transaction marked as failed and user refunded', [
                'transaction_id'  => $transaction->id,
                'reference'       => $transaction->transaction_reference,
                'amount_refunded' => $transaction->amount,
                'wallet_after'    => $afterBalance,
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            BillLogger::log('Error handling failed transaction', [
                'transaction_id' => $transaction->id,
                'error'          => $e->getMessage(),
                'line'           => $e->getLine(),
                'file'           => $e->getFile(),
            ]);
            throw $e;
        }
    }

    private function refundUserWallet(TransactionLog $transaction): float
    {
        $user   = $transaction->user;
        $wallet = $user->wallet;

        if (!$wallet) {
            BillLogger::log('Wallet not found — cannot refund', [
                'transaction_id' => $transaction->id,
                'user_id'        => $user->id,
            ]);
            throw new Exception("Wallet not found for user {$user->id} — refund aborted.");
        }

        $beforeBalance = $wallet->amount;
        $wallet->increment('amount', $transaction->amount);
        $afterBalance = $wallet->fresh()->amount;

        BillLogger::log('User wallet refunded', [
            'transaction_id'  => $transaction->id,
            'user_id'         => $user->id,
            'amount_refunded' => $transaction->amount,
            'wallet_before'   => $beforeBalance,
            'wallet_after'    => $afterBalance,
        ]);

        return $afterBalance;
    }

    private static function sendPushNotification($user, string $title, string $message): void
    {
        if (!$user) return;

        try {
            $options = ['category' => 'transaction'];
            event(new PushNotificationEvent($user, $title, $message, $options));
            BillLogger::log("Push notification sent", ['user_id' => $user->id]);
        } catch (\Throwable $e) {
            BillLogger::error("Push notification failed", [
                'error' => Utility::getExceptionDetails($e),
            ]);
        }
    }
}
