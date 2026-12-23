<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Helpers\BillLogger;
use App\Models\TransactionLog;
use App\Services\SafeHavenSettlementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class ProcessSafeHavenVtPassSettlementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Max retry attempts for worker failures.
     */
    public int $tries = 3;

    /**
     * Create a new job instance.
     * SECURE: We pass ONLY the transaction ID, never raw payloads or raw floats.
     */
    public function __construct(
        protected int|string $transactionId,
        protected string $serviceType = 'bill'
    ) {}

    /**
     * Execute the job for bill vending settlement (supports both Sugo and VTpass).
     */
    public function handle(SafeHavenSettlementService $settlementService): void
    {
        # 1. Fetch fresh, trusted transaction record directly from the database
        $tx = TransactionLog::find($this->transactionId);

        if (!$tx) {
            BillLogger::error("[BILL-SETTLEMENT-JOB] Aborted: Transaction #{$this->transactionId} not found.");
            return;
        }

        $provider = strtolower((string) ($tx->provider ?? 'sugo_africa'));

        # 2. Strict Idempotency Check
        if ($tx->fee_sweep_status === 'completed') {
            BillLogger::log("[BILL-SETTLEMENT-JOB] Skipping: Transaction #{$tx->id} ({$provider}) already swept.");
            return;
        }

        # 3. Calculate full debited vending total (amount + charges) using bcmath
        $amount = (string) ($tx->amount ?? '0');
        $charges = (string) ($tx->charges ?? '0');
        $sweepAmount = bcadd($amount, $charges, 2);

        if (bccomp($sweepAmount, '0.00', 2) <= 0) {
            $tx->update(['fee_sweep_status' => 'skipped_no_fee']);
            return;
        }

        # 4. Reconstruct clean context array safely from trusted database fields
        $data = [
            'transaction_id' => $tx->id,
            'user_id'        => $tx->user_id,
            'service_type'   => $this->serviceType,
            'provider'       => $provider,
        ];

        # 5. Invoke the provider-agnostic SafeHaven settlement service
        #    (respects Settings::get('should_sweep') automatically)
        $result = $settlementService->settle($data, $sweepAmount);

        # 6. Throw an exception if settlement fails so Laravel Queue knows to retry
        if (empty($result['success'])) {
            throw new \Exception(
                "SafeHaven bill settlement failed for Txn #{$tx->id} ({$provider}): " . ($result['message'] ?? 'Unknown Error')
            );
        }
    }

    /**
     * Handle permanent job failure after max retries.
     */
    public function failed(Throwable $exception): void
    {
        BillLogger::error("[BILL-SETTLEMENT-JOB] Permanent Failure for Txn #{$this->transactionId}: " . $exception->getMessage());

        $tx = TransactionLog::find($this->transactionId);
        if ($tx && $tx->fee_sweep_status !== 'completed') {
            $tx->update([
                'fee_sweep_status' => 'failed_job',
                'fee_sweep_error'  => 'Job failed permanently: ' . $exception->getMessage(),
            ]);
        }
    }
}
