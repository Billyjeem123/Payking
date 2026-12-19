<?php
namespace App\Jobs;

use App\Models\TransactionLog;
use App\Models\User;
use App\Notifications\BettingPaymentFailed;
use App\Notifications\BettingPaymenSucessful;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Helpers\BettingLogger;
use Exception;

class ProcessPendingBettingTransaction implements  ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 300;
    public $tries = 3;

    public function handle()
    {
        //RedbillerLogger::log("JOB STARTED: Checking pending betting transactions...");

        // Get pending betting transactions from last 24 hours
        $pendingTransactions = TransactionLog::where('category', 'betting_fund')
            ->whereIn('status', ['pending', 'processing'])
            ->where('created_at', '>', now()->subHours(24))
            ->orderBy('created_at', 'asc')
            ->limit(10)
            ->get();

        if ($pendingTransactions->isEmpty()) {
       //     RedbillerLogger::log("No pending betting transactions found.");
            return;
        }

        BettingLogger::log("Found {$pendingTransactions->count()} pending transactions to process");

        foreach ($pendingTransactions as $transaction) {
            BettingLogger::log("Processing pending betting transaction:", [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->transaction_reference,
                'status' => $transaction->status,
            ]);

            $this->verifyAndUpdateTransaction($transaction);
        }

      //  RedbillerLogger::log("JOB FINISHED: Processed " . $pendingTransactions->count() . " betting transactions.");
    }

    private function verifyAndUpdateTransaction(TransactionLog $transaction): void
    {
        try {
            $transaction->update(['updated_at' => now()]);

            // Call Redbiller Verification API
            $response = Http::timeout(30)
                ->withHeaders([
                    'Private-Key' => config('services.redbiller.private_key'),
                    'Content-Type' => 'application/json',
                ])
                ->post('https://api.redbiller.com/1.4/bills/betting/account/payment/status', [
                    'reference' => $transaction->transaction_reference
                ]);

            BettingLogger::log("Redbiller API response:", [
                'transaction_id' => $transaction->id,
                'status_code' => $response->status(),
                'body' => $response->json(),
            ]);

            if (!$response->successful()) {
                BettingLogger::log("API call failed, will retry later", [
                    'transaction_id' => $transaction->id,
                    'status_code' => $response->status()
                ]);
                return;
            }

            $responseData = $response->json();

            // Check if API call was successful
            if (!isset($responseData['response']) ||
                $responseData['response'] != 200 ||
                !isset($responseData['status']) ||
                $responseData['status'] !== 'true') {

                BettingLogger::log("Invalid API response", [
                    'transaction_id' => $transaction->id,
                    'response' => $responseData
                ]);
                return;
            }

            // Extract status from meta
            $metaStatus = $responseData['meta']['status'] ?? 'Unknown';
            $reportStatus = $responseData['details']['report']['status'] ?? null;
            $reportMessage = $responseData['details']['report']['message'] ?? null;

            BettingLogger::log("Transaction status extracted:", [
                'transaction_id' => $transaction->id,
                'meta_status' => $metaStatus,
                'report_status' => $reportStatus,
                'report_message' => $reportMessage,
            ]);

            // Check if transaction failed
            if (in_array(strtolower($metaStatus), ['failed', 'declined', 'rejected', 'cancelled'])) {
                $this->handleFailedTransaction($transaction, $responseData);
                return;
            }

            // Map meta status to our transaction status
            $newTransactionStatus = $this->mapMetaStatusToTransactionStatus($metaStatus, $reportStatus);

            // If still processing, update and wait for next cron run
            if ($newTransactionStatus === 'processing') {
                $transaction->update([
                    'status' => 'processing',
                    'provider_response' => json_encode($responseData),
                ]);

                BettingLogger::log("Transaction still processing, will check again later", [
                    'transaction_id' => $transaction->id,
                    'meta_status' => $metaStatus,
                    'report_status' => $reportStatus,
                ]);
                return;
            }

            $this->updateTransactionStatus($transaction, $newTransactionStatus, $responseData);

            // Send notification if successful
            if ($newTransactionStatus === 'successful') {

                $transaction->update([
                    'status' => 'successful',
                    'provider_response' => json_encode($responseData),
                ]);
                $transaction->user->notify(new BettingPaymenSucessful($transaction));

                BettingLogger::log('Betting transaction completed successfully', [
                    'transaction_id' => $transaction->id,
                    'reference' => $transaction->transaction_reference,
                    'user_id' => $transaction->user_id
                ]);
            }

        } catch (Exception $e) {
            BettingLogger::log('Error processing betting transaction', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->transaction_reference,
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);
        }
    }

    private function handleFailedTransaction(TransactionLog $transaction, array $responseData): void
    {
        try {
            DB::beginTransaction();

            BettingLogger::log('Betting transaction failed - processing refund:', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->transaction_reference,
                'meta_status' => $responseData['meta']['status'] ?? null,
            ]);

            // Refund the user
            $this->refundFailedTransaction($transaction);

            // Update transaction
            $transaction->update([
                'status' => 'failed',
                'provider_response' => json_encode($responseData),
                'verified_at' => now(),
                'metadata' => json_encode([
                    'refunded' => true,
                    'processed_by_job' => true,
                    'processed_at' => now(),
                    'failure_reason' => $responseData['details']['report']['message'] ?? 'Transaction failed',
                    'meta_status' => $responseData['meta']['status'] ?? null,
                ])
            ]);

            DB::commit();

            // Notify user
            $transaction->user->notify(new BettingPaymentFailed($transaction));

            BettingLogger::log('Betting transaction marked as failed and refunded', [
                'transaction_id' => $transaction->id,
                'reference' => $transaction->transaction_reference,
            ]);

        } catch (Exception $e) {
            DB::rollback();
            BettingLogger::log('Error handling failed transaction', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function updateTransactionStatus(TransactionLog $transaction, string $newStatus, array $responseData): void
    {
        DB::beginTransaction();

        try {
            $oldStatus = $transaction->status;

            // If status changed to failed, refund
            if ($newStatus === 'failed' && $oldStatus !== 'failed') {
                $this->refundFailedTransaction($transaction);
            }

            // Update transaction
            $transaction->update([
                'status' => $newStatus,
                'provider_response' => json_encode($responseData),
                'verified_at' => now(),
                'metadata' => json_encode([
                    'processed_by_job' => true,
                    'processed_at' => now(),
                    'previous_status' => $oldStatus,
                    'meta_status' => $responseData['meta']['status'] ?? null,
                    'report_status' => $responseData['details']['report']['status'] ?? null,
                    'amount' => $responseData['details']['amount'] ?? null,
                    'charge' => $responseData['details']['charge'] ?? null,
                ])
            ]);

            DB::commit();

            BettingLogger::log('Transaction status updated', [
                'transaction_id' => $transaction->id,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'meta_status' => $responseData['meta']['status'] ?? null,
            ]);

        } catch (Exception $e) {
            DB::rollback();
            BettingLogger::log('Error updating transaction status', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function refundFailedTransaction(TransactionLog $transaction): void
    {
        try {
            $user = $transaction->user;
            $wallet = $user->wallet;

            if (!$wallet) {
                BettingLogger::log('Wallet not found for refund', [
                    'transaction_id' => $transaction->id,
                    'user_id' => $user->id,
                ]);
                return;
            }

            $beforeBalance = $wallet->amount;
            $wallet->increment('amount', $transaction->amount);
            $afterBalance = $wallet->fresh()->amount;

            $transaction->update([
                'amount_after' => $afterBalance
            ]);

            BettingLogger::log('Transaction refunded due to failure', [
                'transaction_id' => $transaction->id,
                'user_id' => $user->id,
                'amount_refunded' => $transaction->amount,
                'wallet_before' => $beforeBalance,
                'wallet_after' => $afterBalance,
            ]);

        } catch (Exception $e) {
            BettingLogger::log('Failed to refund transaction', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Map Redbiller status to our transaction status
     * Uses both meta.status and details.report.status
     */
    private function mapMetaStatusToTransactionStatus(string $metaStatus, ?string $reportStatus = null): string
    {
        $metaStatusLower = strtolower($metaStatus);
        $reportStatusLower = $reportStatus ? strtolower($reportStatus) : null;

        // Check meta status first
        switch ($metaStatusLower) {
            case 'approved':
            case 'successful':
            case 'completed':
                // If meta says approved but report says processing, keep as processing
                if ($reportStatusLower === 'processing') {
                    return 'processing';
                }
                return 'successful';

            case 'failed':
            case 'declined':
            case 'rejected':
            case 'cancelled':
                return 'failed';

            case 'pending':
            case 'processing':
            default:
                return 'processing';
        }
    }
}
