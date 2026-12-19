<?php

namespace App\Console\Commands;

use App\Services\QuidaxMasterWalletSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncQuidaxMasterWallets extends Command
{
    protected $signature = 'quidax:sync-master-wallets';

    protected $description =
        'Fetch and synchronize wallets belonging to the Quidax master account';

    public function handle(
        QuidaxMasterWalletSyncService $syncService
    ): int {
        try {
            $count = $syncService->sync();

            $this->info(
                "Successfully synchronized {$count} Quidax master wallets."
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);

            $this->error(
                'Quidax master wallet synchronization failed: '
                . $exception->getMessage()
            );

            return self::FAILURE;
        }
    }
}
