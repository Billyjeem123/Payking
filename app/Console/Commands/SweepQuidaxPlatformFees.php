<?php

namespace App\Console\Commands;

use App\Services\QuidaxFeeSweepService;
use Illuminate\Console\Command;

class SweepQuidaxPlatformFees extends Command
{
    protected $signature = 'quidax:sweep-platform-fees
                            {--dry-run : List eligible wallets without executing any Quidax transfers}';

    protected $description = 'Bulk-sweep accumulated Quidax withdrawal platform fees to the ReonCash master wallet once per-currency thresholds are met';

    public function handle(QuidaxFeeSweepService $sweepService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $sweepService->sweepAllEligible($dryRun);

        $this->info(sprintf(
            'Quidax Fee Sweep %s — Eligible: %d | Swept: %d | Failed: %d | Below Threshold: %d',
            $dryRun ? '(DRY RUN)' : 'Complete',
            $summary['eligible'],
            $summary['swept'],
            $summary['failed'],
            $summary['skipped']
        ));

        foreach ($summary['details'] as $item) {
            $this->line(sprintf(
                '  - User #%d [%s]: %s (%s)',
                $item['user_id'] ?? 0,
                $item['currency'] ?? '?',
                $item['status'] ?? (($item['success'] ?? false) ? 'ok' : 'failed'),
                $item['message'] ?? ($item['amount'] ?? '')
            ));
        }

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
