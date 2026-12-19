<?php
namespace App\Console\Commands;

use App\Helpers\CryptoToCash;
use App\Models\CryptoDepositIntent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireCryptoDepositIntents extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crypto:expire-intents {--days-old=30 : Number of days after which expired intents are deleted}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire past-due crypto deposit intents in chunks and prune old historical records.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting crypto deposit intent cleanup cycle...');

        // 1. Mark stale 'open' intents as 'expired' using chunkById
        $expiredCount = 0;

        CryptoDepositIntent::where('status', 'open')
            ->where('expires_at', '<', now())
            ->chunkById(200, function ($intents) use (&$expiredCount) {
                $intentIds = $intents->pluck('id');

                $updated = CryptoDepositIntent::whereIn('id', $intentIds)
                    ->update(['status' => 'expired']);

                $expiredCount += $updated;
            });

        $this->info("Successfully expired {$expiredCount} stale deposit intent(s).");

        // 2. Prune old 'expired' and 'cancelled' records older than designated days
        $daysOld = (int) $this->option('days-old');
        $prunedCount = 0;

        CryptoDepositIntent::whereIn('status', ['expired', 'cancelled'])
            ->where('updated_at', '<', now()->subDays($daysOld))
            ->chunkById(500, function ($intents) use (&$prunedCount) {
                $intentIds = $intents->pluck('id');

                $deleted = CryptoDepositIntent::whereIn('id', $intentIds)->delete();

                $prunedCount += $deleted;
            });

        $this->info("Successfully pruned {$prunedCount} old deposit intent record(s) older than {$daysOld} days.");

       CryptoToCash::log('[CRYPTO-INTENT-CLEANUP] Scheduled cleanup execution complete.', [
            'expired_count' => $expiredCount,
            'pruned_count'  => $prunedCount,
            'prune_days'    => $daysOld,
        ]);

        return Command::SUCCESS;
    }
}
