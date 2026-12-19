<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\UserInvestment;
use App\Notifications\AdminInvestmentsDueNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class CheckDueInvestments extends Command
{
    protected $signature = 'investments:check-due';

    protected $description = 'Flag matured active investments as due for manual payout approval and send a single admin digest.';

    private const CHUNK_SIZE = 100;
    private const PREVIEW_LIMIT = 15;

    public function handle(): int
    {
        $cutoff = now();
        $batchKey = 'due-digest-' . $cutoff->format('YmdHi') . '-' . Str::uuid();

        $totalCount = 0;
        $totalCapital = '0.00';
        $totalExpectedPayout = '0.00';
        $previewItems = [];
        $failedChunks = 0;

        try {
            UserInvestment::query()
                ->select([
                    'id',
                    'user_id',
                    'investment_plan_id',
                    'reference',
                    'amount',
                    'expected_total_return',
                    'maturity_date',
                ])
                ->where('status', 'active')
                ->whereNotNull('maturity_date')
                ->where('maturity_date', '<=', $cutoff)
                ->chunkById(self::CHUNK_SIZE, function ($chunk) use (
                    $cutoff,
                    &$totalCount,
                    &$totalCapital,
                    &$totalExpectedPayout,
                    &$previewItems,
                    &$failedChunks
                ) {
                    try {
                        DB::transaction(function () use (
                            $chunk,
                            $cutoff,
                            &$totalCount,
                            &$totalCapital,
                            &$totalExpectedPayout,
                            &$previewItems
                        ) {
                            $candidateIds = $chunk->pluck('id')->all();

                            // Lock only still-active rows in this chunk so overlapping runs cannot double-count
                            $lockedRows = UserInvestment::query()
                                ->select([
                                    'id',
                                    'user_id',
                                    'investment_plan_id',
                                    'reference',
                                    'amount',
                                    'expected_total_return',
                                    'maturity_date',
                                ])
                                ->whereIn('id', $candidateIds)
                                ->where('status', 'active')
                                ->lockForUpdate()
                                ->get();

                            if ($lockedRows->isEmpty()) {
                                return;
                            }

                            $idsToFlag = $lockedRows->pluck('id')->all();

                            // Financial boundary: ONLY flag status as 'due' (never credit wallets or alter balances here)
                            UserInvestment::query()
                                ->whereIn('id', $idsToFlag)
                                ->update([
                                    'status'      => 'due',
                                    'admin_notes' => 'Flagged as due for manual payout by automated check on ' . $cutoff->format('Y-m-d H:i'),
                                    'updated_at'  => $cutoff,
                                ]);

                            // Accumulate scalar totals in O(1) memory
                            foreach ($lockedRows as $row) {
                                $totalCount++;
                                $totalCapital = bcadd($totalCapital, (string) ($row->amount ?? '0'), 2);
                                $totalExpectedPayout = bcadd($totalExpectedPayout, (string) ($row->expected_total_return ?? '0'), 2);
                            }

                            // Lazy-load relations ONLY for the first 15 preview rows
                            $remainingSlots = self::PREVIEW_LIMIT - count($previewItems);
                            if ($remainingSlots > 0) {
                                $previewSlice = $lockedRows->take($remainingSlots);
                                $previewSlice->load([
                                    'user:id,first_name,last_name,name',
                                    'plan:id,name',
                                ]);

                                foreach ($previewSlice as $inv) {
                                    $investorName = trim(($inv->user->first_name ?? '') . ' ' . ($inv->user->last_name ?? ''))
                                        ?: ($inv->user->name ?? 'N/A');

                                    $previewItems[] = [
                                        'reference'     => $inv->reference,
                                        'investor_name' => $investorName,
                                        'plan_name'     => $inv->plan->name ?? 'N/A',
                                        'amount'        => (float) $inv->amount,
                                        'payout'        => (float) $inv->expected_total_return,
                                        'maturity_date' => $inv->maturity_date ? $inv->maturity_date->format('Y-m-d H:i') : 'N/A',
                                    ];
                                }
                            }
                        });
                    } catch (\Throwable $chunkException) {
                        $failedChunks++;
                        Log::error('CheckDueInvestments: chunk transition failed', [
                            'first_id'  => $chunk->first()?->id,
                            'last_id'   => $chunk->last()?->id,
                            'error'     => $chunkException->getMessage(),
                        ]);
                    }
                });
        } catch (\Throwable $e) {
            Log::critical('CheckDueInvestments: fatal command failure', [
                'batch_key'   => $batchKey,
                'flagged_qty' => $totalCount,
                'error'       => $e->getMessage(),
            ]);

            $this->error('Fatal error checking due investments: ' . $e->getMessage());
            return self::FAILURE;
        }

        if ($totalCount === 0 && $failedChunks === 0) {
            $this->info('No investments due for payout today.');
            return self::SUCCESS;
        }

        if ($totalCount > 0) {
            $this->info("Flagged {$totalCount} investment(s) as due for manual payout approval.");
            $this->dispatchDigestNotification(
                batchKey: $batchKey,
                totalCount: $totalCount,
                totalCapital: $totalCapital,
                totalExpectedPayout: $totalExpectedPayout,
                previewItems: $previewItems
            );
        }

        if ($failedChunks > 0) {
            $this->warn("{$failedChunks} chunk(s) failed and will be retried on the next scheduled run.");
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function dispatchDigestNotification(
        string $batchKey,
        int $totalCount,
        string $totalCapital,
        string $totalExpectedPayout,
        array $previewItems
    ): void {
        try {
            $admins = Admin::getSuperAdmin();


            if ($admins->isEmpty()) {
                Log::warning('CheckDueInvestments: no super admins found to receive due digest', [
                    'batch_key'   => $batchKey,
                    'total_count' => $totalCount,
                ]);
                return;
            }

            Notification::send(
                $admins,
                new AdminInvestmentsDueNotification(
                    batchKey: $batchKey,
                    totalCount: $totalCount,
                    totalCapital: $totalCapital,
                    totalExpectedPayout: $totalExpectedPayout,
                    previewItems: $previewItems
                )
            );
        } catch (\Throwable $e) {
            // Investments are already safely flagged 'due' in DB; log failure without rolling back DB state
            Log::error('CheckDueInvestments: failed to enqueue admin digest notification', [
                'batch_key'   => $batchKey,
                'total_count' => $totalCount,
                'error'       => $e->getMessage(),
            ]);
        }
    }
}
